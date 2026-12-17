<?php

// Run with: php tests/bulk-labels.php (after composer install).
require dirname(__DIR__) . '/vendor/autoload.php';
require dirname(__DIR__) . '/vendor/yiisoft/yii2/Yii.php';
require dirname(__DIR__) . '/vendor/craftcms/cms/src/Craft.php';

use craft\commerce\elements\Order;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use white\commerce\sendcloud\client\SendcloudClient;
use white\commerce\sendcloud\enums\LabelFormat;
use white\commerce\sendcloud\enums\ParcelStatus;
use white\commerce\sendcloud\exception\SendcloudRequestException;
use white\commerce\sendcloud\exception\SendcloudStateException;
use white\commerce\sendcloud\models\Integration;
use white\commerce\sendcloud\models\OrderSyncStatus;
use white\commerce\sendcloud\services\BulkLabels;
use white\commerce\sendcloud\services\Integrations;
use white\commerce\sendcloud\services\OrderSync;
use white\commerce\sendcloud\services\SendcloudApi;

class TestApplication extends yii\console\Application
{
    public function getMutex(): yii\mutex\Mutex
    {
        return $this->get('mutex');
    }
}

new TestApplication([
    'id' => 'sendcloud-tests',
    'basePath' => __DIR__,
    'components' => [
        'mutex' => ['class' => yii\mutex\FileMutex::class],
        'i18n' => ['translations' => [
            'commerce-sendcloud' => [
                'class' => yii\i18n\PhpMessageSource::class,
                'sourceLanguage' => 'en-US',
                'basePath' => __DIR__,
            ],
        ]],
    ],
]);
Yii::setAlias('@runtime', sys_get_temp_dir());
restore_exception_handler();

function same(mixed $expected, mixed $actual): void
{
    if ($expected !== $actual) {
        throw new RuntimeException('Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

function fails(callable $run, string $class, ?string $message = null): Throwable
{
    try {
        $run();
    } catch (Throwable $exception) {
        if (!$exception instanceof $class || ($message !== null && !str_contains($exception->getMessage(), $message))) {
            throw new RuntimeException('Unexpected exception: ' . $exception, 0, $exception);
        }
        return $exception;
    }
    throw new RuntimeException('Expected exception ' . $class);
}

function jsonResponse(array $data, int $status = 200): Response
{
    return new Response($status, ['Content-Type' => 'application/json'], json_encode($data, JSON_THROW_ON_ERROR));
}

function missingPdf(string $code = 'not_found'): Response
{
    return jsonResponse(['errors' => [['status' => '404', 'code' => $code, 'detail' => 'Not found']]], 404);
}

function shipment(array $readyIds, array $pendingIds = [], array $errors = []): Response
{
    $parcels = [];
    foreach (array_merge($readyIds, $pendingIds) as $id) {
        $parcels[] = ['id' => $id, 'documents' => in_array($id, $readyIds, true)
            ? [['type' => 'label', 'link' => "https://panel.sendcloud.sc/api/v3/parcels/$id/documents/label"]]
            : []];
    }
    return jsonResponse(['data' => [['parcels' => $parcels, 'errors' => $errors]]]);
}

class TestClient extends SendcloudClient
{
    public float $clock = 0;
    public array $history = [];
    public array $waits = [];

    public function __construct(array $responses)
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));
        $this->guzzleClient = new Client(['handler' => $stack, 'base_uri' => 'https://panel.sendcloud.sc/api/v3/']);
    }

    protected function downloadLabelsPdf(array $parcelIds, ?LabelFormat $format = null, ?float $timeout = null): string
    {
        return parent::downloadLabelsPdf($parcelIds, $format ?? LabelFormat::FORMAT_A4, $timeout);
    }

    protected function labelClock(): float
    {
        return $this->clock;
    }

    protected function waitForLabelDocuments(float $seconds): void
    {
        $this->waits[] = $seconds;
        $this->clock += $seconds;
    }
}

class TestStatus extends OrderSyncStatus
{
    public Order $testOrder;

    public function getOrder(): ?Order
    {
        return $this->testOrder;
    }
}

class TestOrder extends Order
{
    public function init(): void
    {
    }
}

class TestOrderSync extends OrderSync
{
    public array $statuses = [];
    public array $saved = [];

    public function init(): void
    {
    }

    public function getOrderSyncStatusByOrderId(int $orderId): ?OrderSyncStatus
    {
        return $this->statuses[$orderId] ?? null;
    }

    public function saveLabelParcelIds(OrderSyncStatus $status, array $parcelIds): void
    {
        // Clone on reload to ensure repeat attempts don't depend on the caller's in-memory status.
        $status->parcelId = $parcelIds[0];
        $status->labelParcelIds = $parcelIds;
        $this->statuses[$status->orderId] = clone $status;
        $this->saved[$status->orderId] = $parcelIds;
    }

    public function add(int $orderId, ?int $parcelId = null, ?ParcelStatus $parcelStatus = null): TestStatus
    {
        $status = new TestStatus(['id' => $orderId, 'orderId' => $orderId, 'parcelId' => $parcelId]);
        $status->parcelStatus = $parcelStatus;
        $order = new TestOrder();
        $order->number = 'order-' . $orderId;
        $order->storeId = 1;
        $status->testOrder = $order;
        $this->statuses[$orderId] = $status;
        return $status;
    }
}

class TestApi extends SendcloudApi
{
    public SendcloudClient $client;

    public function init(): void
    {
    }

    public function getClient(?int $storeId = null): SendcloudClient
    {
        return $this->client;
    }
}

class TestIntegrations extends Integrations
{
    public function getIntegrationByStoreId(int $storeId): ?Integration
    {
        return new Integration(['externalId' => 12]);
    }
}

function bulk(TestOrderSync $sync, TestClient $client): BulkLabels
{
    $api = new TestApi();
    $api->client = $client;
    return new BulkLabels($sync, $api, new TestIntegrations(), false);
}

function requests(TestClient $client, string $method): array
{
    return array_values(array_filter($client->history, static fn(array $entry) => $entry['request']->getMethod() === $method));
}

$tests = [];
$tests['temporary PDF 404, pending documents, success'] = function(): void {
    $client = new TestClient([missingPdf(), shipment([], [11]), shipment([11]), new Response(200, [], '%PDF-ok')]);
    same('%PDF-ok', $client->getLabelsPdfWhenReady([11]));
    same([2.0], $client->waits);
    same(4, count($client->history));
    foreach ($client->history as $entry) {
        same(true, $entry['options']['timeout'] > 0 && $entry['options']['timeout'] <= 25);
        same(true, $entry['options']['connect_timeout'] <= 5);
    }
};
$tests['permanent 404 for an unknown parcel is not retried'] = function(): void {
    $client = new TestClient([missingPdf(), jsonResponse(['data' => []])]);
    fails(fn() => $client->getLabelsPdfWhenReady([11]), SendcloudStateException::class, 'could not find');
    same([], $client->waits);
};
$tests['404 with all documents available is not hidden'] = function(): void {
    $client = new TestClient([missingPdf(), shipment([11])]);
    $exception = fails(fn() => $client->getLabelsPdfWhenReady([11]), SendcloudRequestException::class);
    same(404, $exception->getHttpStatusCode());
    same([], $client->waits);
};
$tests['pending documents time out at exactly 25 seconds'] = function(): void {
    $client = new TestClient(array_merge([missingPdf()], array_fill(0, 20, shipment([], [11]))));
    fails(fn() => $client->getLabelsPdfWhenReady([11]), SendcloudStateException::class, '25 seconds');
    same(25.0, $client->clock);
    same(2.0, max($client->waits));
    same(1, count(array_filter($client->history, static fn(array $entry) => str_contains($entry['request']->getUri()->getPath(), 'parcel-documents'))));
};
$tests['carrier announcement error is immediate and does not expose details'] = function(): void {
    $client = new TestClient([missingPdf(), shipment([], [11], [['detail' => 'private-recipient-data']])]);
    $exception = fails(fn() => $client->getLabelsPdfWhenReady([11]), SendcloudStateException::class, 'announcement error');
    same(false, str_contains($exception->getMessage(), 'private-recipient-data'));
    same([], $client->waits);
};
$tests['other HTTP errors and unknown 404 codes are not retried'] = function(): void {
    foreach ([400, 401, 403, 422, 429, 500] as $status) {
        $client = new TestClient([jsonResponse(['errors' => [['code' => 'invalid', 'status' => (string)$status]]], $status)]);
        fails(fn() => $client->getLabelsPdfWhenReady([11]), SendcloudRequestException::class);
        same(1, count($client->history));
    }
    $client = new TestClient([missingPdf('another_error')]);
    fails(fn() => $client->getLabelsPdfWhenReady([11]), SendcloudRequestException::class);
    same(1, count($client->history));
};
$tests['malformed and response-less errors retain their HTTP information'] = function(): void {
    foreach (['<html>Not Found</html>', '{"errors":[{"code":"not_found"}]}'] as $body) {
        $source = new RequestException('request failed', new Request('GET', 'https://example.test'), new Response(404, [], $body));
        $exception = SendcloudRequestException::parseGuzzleException($source, 'failed');
        same(404, $exception->getHttpStatusCode());
        same(404, $exception->getSendcloudCode());
    }
    $source = new RequestException('no response', new Request('GET', 'https://example.test'));
    same(null, SendcloudRequestException::parseGuzzleException($source, 'failed')->getHttpStatusCode());
};
$tests['mixed batch, multiple parcels and NO_LABEL reuse across repeated prints'] = function(): void {
    $sync = new TestOrderSync();
    $sync->add(1, 10, ParcelStatus::NO_LABEL);
    $sync->add(2);
    $client = new TestClient([
        jsonResponse(['data' => [['order_id' => 'order-2', 'parcel_ids' => [20, 21], 'parcel_id' => 20]]], 202),
        missingPdf(),
        shipment([10, 20], [21]),
        shipment([10, 20, 21]),
        new Response(200, [], '%PDF-first'),
        new Response(200, [], '%PDF-again'),
    ]);
    $service = bulk($sync, $client);
    same('%PDF-first', $service->getPdf([1, 2]));
    same([20, 21], $sync->saved[2]);
    $sync->statuses[2]->parcelStatus = ParcelStatus::NO_LABEL;
    $sync->statuses[2]->parcelId = 21; // A webhook may update the primary parcel reference.
    same('%PDF-again', $service->getPdf([2, 1, 2]));
    $posts = requests($client, 'POST');
    same(1, count($posts));
    same(['order-2'], array_column(json_decode((string)$posts[0]['request']->getBody(), true)['orders'], 'order_id'));
    $last = end($client->history);
    same('paper_size=A4&parcels=10&parcels=20&parcels=21', $last['request']->getUri()->getQuery());
};
$tests['timeout followed by manual print never creates labels twice'] = function(): void {
    $sync = new TestOrderSync();
    $sync->add(1);
    $first = new TestClient(array_merge([
        jsonResponse(['data' => [['order_id' => 'order-1', 'parcels_ids' => [10, 11]]]], 202),
        missingPdf(),
    ], array_fill(0, 20, shipment([], [10, 11]))));
    fails(fn() => bulk($sync, $first)->getPdf([1]), SendcloudStateException::class, '25 seconds');
    same([10, 11], $sync->saved[1]);
    $second = new TestClient([new Response(200, [], '%PDF-later')]);
    same('%PDF-later', bulk($sync, $second)->getPdf([1]));
    same(0, count(requests($second, 'POST')));
};
$tests['partial creation failure persists successes before failing'] = function(): void {
    $sync = new TestOrderSync();
    $sync->add(1);
    $sync->add(2);
    $client = new TestClient([jsonResponse([
        'data' => [['order_id' => 'order-1', 'parcel_id' => 10]],
        'errors' => [['status' => '422', 'source' => ['pointer' => '/data/attributes/orders/1']]],
    ], 202)]);
    fails(fn() => bulk($sync, $client)->getPdf([1, 2]), SendcloudStateException::class, 'could not create every');
    same([10], $sync->saved[1]);
    $retry = new TestClient([
        jsonResponse(['data' => [['order_id' => 'order-2', 'parcel_ids' => [20]]]], 202),
        new Response(200, [], '%PDF-complete'),
    ]);
    same('%PDF-complete', bulk($sync, $retry)->getPdf([1, 2]));
    same(['order-2'], array_column(json_decode((string)requests($retry, 'POST')[0]['request']->getBody(), true)['orders'], 'order_id'));
};
$tests['missing creation result is an error, not a partial PDF'] = function(): void {
    $sync = new TestOrderSync();
    $sync->add(1);
    $client = new TestClient([jsonResponse(['data' => []], 202)]);
    fails(fn() => bulk($sync, $client)->getPdf([1]), SendcloudStateException::class, 'could not create every');
    same(1, count($client->history));
};
$tests['single label NO_LABEL with a parcel reference does not announce again'] = function(): void {
    $sync = new TestOrderSync();
    $status = $sync->add(1, 10, ParcelStatus::NO_LABEL);
    same(false, $status->isLabelCreated());
    $client = new TestClient([new Response(200, [], '%PDF-single')]);
    same('%PDF-single', $client->getLabelPdf($status, LabelFormat::FORMAT_A4));
    same('/api/v3/parcels/10/documents/label', $client->history[0]['request']->getUri()->getPath());
    same(0, count(requests($client, 'POST')));
};
$tests['a permanent PDF error after polling is not retried indefinitely'] = function(): void {
    $client = new TestClient([
        missingPdf(), shipment([], [11]), shipment([11]), missingPdf(), shipment([11]),
    ]);
    fails(fn() => $client->getLabelsPdfWhenReady([11]), SendcloudRequestException::class);
    same([2.0], $client->waits);
    same(5, count($client->history));
};
$tests['HTTP time is included in the availability deadline'] = function(): void {
    $client = null;
    $client = new TestClient([
        missingPdf(),
        shipment([], [11]),
        function($request, array $options) use (&$client): Response {
            $client->clock += $options['timeout'];
            throw new ConnectException('Operation timed out', $request);
        },
    ]);
    fails(fn() => $client->getLabelsPdfWhenReady([11]), SendcloudStateException::class, '25 seconds');
    same(25.0, $client->clock);
};
$tests['unbounded PDF method and individual download retain immediate errors'] = function(): void {
    $client = new TestClient([missingPdf()]);
    fails(fn() => $client->getLabelsPdf([11]), SendcloudRequestException::class);
    same(1, count($client->history));
    $sync = new TestOrderSync();
    $status = $sync->add(1, 11);
    $client = new TestClient([missingPdf()]);
    fails(fn() => $client->getLabelPdf($status, LabelFormat::FORMAT_A4), SendcloudRequestException::class);
    same(1, count($client->history));
};
$tests['oversized and cross-store selections fail before creating labels'] = function(): void {
    $sync = new TestOrderSync();
    foreach (range(1, 21) as $id) {
        $sync->add($id);
    }
    $client = new TestClient([]);
    fails(fn() => bulk($sync, $client)->getPdf(range(1, 21)), SendcloudStateException::class, '20 parcels');
    same([], $client->history);
    $sync->statuses[2]->testOrder->storeId = 2;
    fails(fn() => bulk($sync, $client)->getPdf([1, 2]), SendcloudStateException::class, 'one store');
    same([], $client->history);
};
$tests['batch error logs contain references but not API response details'] = function(): void {
    $sync = new TestOrderSync();
    $sync->add(1, 11);
    $client = new TestClient([jsonResponse([
        'errors' => [['code' => 'invalid', 'detail' => 'private-recipient-marker']],
    ], 422)]);
    fails(fn() => bulk($sync, $client)->getPdf([1]), SendcloudRequestException::class);
    $messages = array_column(Craft::getLogger()->messages, 0);
    $last = end($messages);
    same(true, str_contains($last, 'order IDs: 1; parcel IDs: 11;'));
    same(true, str_contains($last, 'HTTP: 422'));
    same(false, str_contains($last, 'private-recipient-marker'));
};
$tests['a create-labels 404 is never treated as a pending PDF'] = function(): void {
    $sync = new TestOrderSync();
    $sync->add(1);
    $client = new TestClient([missingPdf('not_found_requested_orders')]);
    $exception = fails(fn() => bulk($sync, $client)->getPdf([1]), SendcloudRequestException::class);
    same(404, $exception->getHttpStatusCode());
    same(1, count(requests($client, 'POST')));
    same(0, count(requests($client, 'GET')));
    same([], $client->waits);
};
$tests['BEING_ANNOUNCED is not readiness proof and current document_type is supported'] = function(): void {
    $sync = new TestOrderSync();
    $status = $sync->add(1, 11, ParcelStatus::BEING_ANNOUNCED);
    same(true, $status->isLabelCreated());
    $client = new TestClient([
        missingPdf(),
        shipment([], [11]),
        jsonResponse(['data' => [[
            'errors' => [],
            'parcels' => [['id' => 11, 'documents' => [[
                'document_type' => 'label',
                'link' => 'https://panel.sendcloud.sc/api/v3/parcels/11/documents/label',
            ]]]],
        ]]]),
        new Response(200, [], '%PDF-ready'),
    ]);
    same('%PDF-ready', bulk($sync, $client)->getPdf([1]));
    same(0, count(requests($client, 'POST')));
    same([2.0], $client->waits);
};
$tests['cancelled parcels do not cause a processing wait'] = function(): void {
    $client = new TestClient([
        missingPdf(),
        jsonResponse(['data' => [['errors' => [], 'parcels' => [[
            'id' => 11, 'status' => ['code' => 'CANCELLED'], 'documents' => [],
        ]]]]]),
    ]);
    fails(fn() => $client->getLabelsPdfWhenReady([11]), SendcloudStateException::class, 'cancelled');
    same([], $client->waits);
};

foreach ($tests as $name => $test) {
    $test();
    echo "PASS: $name\n";
}
echo count($tests) . " tests passed.\n";
