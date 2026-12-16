<?php

namespace white\commerce\sendcloud\services;

use Craft;
use white\commerce\sendcloud\exception\SendcloudRequestException;
use white\commerce\sendcloud\exception\SendcloudStateException;
use white\commerce\sendcloud\models\Integration;
use white\commerce\sendcloud\models\OrderSyncStatus;
use white\commerce\sendcloud\SendcloudPlugin;

class BulkLabels
{
    public function __construct(
        private OrderSync $orderSync,
        private SendcloudApi $api,
        private Integrations $integrations,
        private bool $applyShippingRules,
    ) {
    }

    /**
     * @param int[] $orderIds
     */
    public function getPdf(array $orderIds): string
    {
        $orderIds = array_values(array_unique(array_map('intval', $orderIds)));
        sort($orderIds);
        $locks = [];
        $parcelIds = [];
        $mutex = Craft::$app->getMutex();
        try {
            $statuses = [];
            $storeId = null;
            foreach ($orderIds as $orderId) {
                $lock = 'sendcloud:createLabel:' . $orderId;
                if (!$mutex->acquire($lock, 5)) {
                    throw new SendcloudStateException('Another label request is running. Please try printing again.');
                }
                $locks[] = $lock;
                // Reload under the same lock used by queued label creation.
                $status = $this->orderSync->getOrderSyncStatusByOrderId($orderId);
                $order = $status?->getOrder();
                if ($order === null) {
                    throw new SendcloudStateException('One or more orders have not been pushed to Sendcloud.');
                }
                if ($storeId !== null && $storeId !== $order->storeId) {
                    throw new SendcloudStateException('Print Sendcloud labels for one store at a time.');
                }
                $storeId = $order->storeId;
                $statuses[$order->number] = $status;
                array_push($parcelIds, ...$status->getLabelParcelIds());
            }
            if ($storeId === null) {
                throw new SendcloudStateException('No orders were selected to print Sendcloud labels.');
            }
            $client = $this->api->getClient($storeId);
            $missing = array_filter($statuses, static fn(OrderSyncStatus $status) => !$status->getLabelParcelIds());
            if (count(array_unique($parcelIds)) + count($missing) > 20) {
                throw new SendcloudStateException('Sendcloud supports at most 20 parcels per label PDF. Print a smaller selection.');
            }
            if ($missing) {
                $integration = $this->integrations->getIntegrationByStoreId($storeId);
                if (!$integration instanceof Integration) {
                    throw new SendcloudStateException('No Sendcloud integration is configured for this store.');
                }
                $orderNumbers = array_map('strval', array_keys($missing));
                $response = $client->createLabels($orderNumbers, $integration->externalId, $this->applyShippingRules);
                $accepted = [];
                foreach ($response['data'] ?? [] as $label) {
                    $number = (string)($label['order_id'] ?? '');
                    if (!in_array($number, $orderNumbers, true)) {
                        continue;
                    }
                    $ids = self::parcelIdsFromResponse($label);
                    if (!$ids) {
                        continue;
                    }
                    $status = $missing[$number];
                    array_push($parcelIds, ...$ids);
                    $this->orderSync->saveLabelParcelIds($status, $ids);
                    $accepted[] = $number;
                }
                // Persist every accepted result before reporting errors or missing results.
                if (!empty($response['errors']) || array_diff($orderNumbers, $accepted)) {
                    throw new SendcloudStateException('Sendcloud could not create every requested label. Check the orders in Sendcloud. Accepted parcels have been saved and will be reused when printing again.');
                }
            }

            $parcelIds = array_values(array_unique($parcelIds));
            if (count($parcelIds) > 20) {
                throw new SendcloudStateException('Sendcloud supports at most 20 parcels per label PDF. Print a smaller selection. Accepted parcels have been saved.');
            }
        } catch (\Exception $exception) {
            $this->logFailure($orderIds, $parcelIds, $exception);
            throw $exception;
        } finally {
            foreach (array_reverse($locks) as $lock) {
                $mutex->release($lock);
            }
        }

        try {
            return $client->getLabelsPdfWhenReady($parcelIds);
        } catch (\Exception $exception) {
            $this->logFailure($orderIds, $parcelIds, $exception);
            throw $exception;
        }
    }

    /**
     * @return int[]
     */
    public static function parcelIdsFromResponse(array $label): array
    {
        // parcel_ids is the documented field; retain compatibility with older responses.
        $ids = $label['parcel_ids'] ?? $label['parcels_ids'] ?? [];
        if (!$ids && isset($label['parcel_id'])) {
            $ids = [$label['parcel_id']];
        }
        if (!is_array($ids)) {
            throw new SendcloudStateException('Invalid Sendcloud parcel references.');
        }
        foreach ($ids as $id) {
            if (filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
                throw new SendcloudStateException('Invalid Sendcloud parcel reference.');
            }
        }
        return array_values(array_unique(array_map('intval', $ids)));
    }

    private function logFailure(array $orderIds, array $parcelIds, \Exception $exception): void
    {
        $http = $exception instanceof SendcloudRequestException ? $exception->getHttpStatusCode() : null;
        SendcloudPlugin::error(sprintf(
            'Could not print Sendcloud labels; order IDs: %s; parcel IDs: %s; exception: %s; HTTP: %s.%s',
            implode(',', $orderIds),
            implode(',', $parcelIds),
            $exception::class,
            $http ?? 'none',
            $exception instanceof SendcloudStateException ? ' ' . $exception->getMessage() : '',
        ));
    }
}
