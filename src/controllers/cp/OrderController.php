<?php


namespace white\commerce\sendcloud\controllers\cp;

use Craft;
use craft\commerce\Plugin as CommercePlugin;
use craft\errors\MissingComponentException;
use craft\helpers\Queue;
use craft\web\Controller;
use white\commerce\sendcloud\exception\SendcloudRequestException;
use white\commerce\sendcloud\exception\SendcloudStateException;
use white\commerce\sendcloud\queue\jobs\PushOrder;
use white\commerce\sendcloud\SendcloudPlugin;
use white\commerce\sendcloud\services\BulkLabels;
use yii\base\InvalidConfigException;
use yii\web\BadRequestHttpException;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;
use yii\web\Response;

class OrderController extends Controller
{
    /**
     * @return \yii\web\Response
     * @throws BadRequestHttpException
     * @throws ForbiddenHttpException
     * @throws InvalidConfigException
     * @throws MissingComponentException
     * @throws NotFoundHttpException
     */
    public function actionPush(): Response
    {
        $this->requirePostRequest();
        $this->requirePermission('commerce-sendcloud-pushOrders');

        $orderId = Craft::$app->getRequest()->getParam('orderId');

        $order = CommercePlugin::getInstance()->getOrders()->getOrderById($orderId);
        if (!$order || !$order->isCompleted) {
            throw new NotFoundHttpException();
        }

        $success = false;
        try {
            $success = SendcloudPlugin::getInstance()->orderSync->pushOrder($order, true);
        } catch (\Exception $e) {
            SendcloudPlugin::getInstance()->error("Could not push the order to Sendcloud.", $e);
        }

        if ($success) {
            Craft::$app->getSession()->setNotice(Craft::t('commerce-sendcloud', "The order has been successfully pushed to Sendcloud."));
        } else {
            Craft::$app->getSession()->setError(Craft::t('commerce-sendcloud', "Could not push the order to Sendcloud. Please check the error logs for more details."));
        }

        return $this->redirectToPostedUrl();
    }

    /**
     * @return \yii\web\Response
     * @throws BadRequestHttpException
     * @throws ForbiddenHttpException
     * @throws InvalidConfigException
     * @throws MissingComponentException
     */
    public function actionBulkPush()
    {
        $this->requirePostRequest();
        $this->requirePermission('commerce-sendcloud-pushOrders');

        $orderIds = Craft::$app->getRequest()->getParam('orderIds');

        foreach ($orderIds as $orderId) {
            $order = CommercePlugin::getInstance()->getOrders()->getOrderById($orderId);
            if (!$order || !$order->isCompleted) {
                continue;
            }

            $job = new PushOrder([
                'orderId' => $order->getId(),
                'force' => true,
            ]);

            $settings = SendcloudPlugin::getInstance()->getSettings();
            Queue::push($job, $settings->pushOrderJobPriority);
        }

        Craft::$app->getSession()->setNotice(Craft::t('commerce-sendcloud', "Trying to push {count} orders to Sendcloud.", ['count' => count($orderIds)]));

        return $this->redirectToPostedUrl();
    }

    public function actionPrintLabel(): Response
    {
        $this->requirePostRequest();
        $this->requirePermission('commerce-sendcloud-printLabels');

        $orderId = Craft::$app->getRequest()->getRequiredBodyParam('orderId');

        try {
            $order = CommercePlugin::getInstance()->getOrders()->getOrderById($orderId);
            if (!$order || !$order->isCompleted) {
                throw new NotFoundHttpException();
            }

            $status = SendcloudPlugin::getInstance()->orderSync->getOrderSyncStatusByOrderId($orderId);
            if (!$status) {
                Craft::$app->getSession()->setError(Craft::t('commerce-sendcloud', "Order isn't pushed to sendcloud. Please push the order before trying to print the label."));
                return $this->redirectToPostedUrl();
            }
            $label = SendcloudPlugin::getInstance()->orderSync->getLabel($status);
            return Craft::$app->getResponse()->sendContentAsFile(
                $label,
                "sendcloud-label-$order->reference.pdf",
                ['inline' => true, 'mimeType' => 'application/pdf']
            );
        } catch (SendcloudRequestException $e) {
            SendcloudPlugin::getInstance()->error("Could not print label.", $e);
            if ($e->getSendcloudMessage()) {
                $message = $e->getSendcloudMessage() . " " . $e->getPointer();
            } else {
                $message = Craft::t('commerce-sendcloud', "Could not get Sendcloud label. Please check the error logs for more details.");
            }
            Craft::$app->getSession()->setError($message);

            return $this->redirectToPostedUrl();
        }
    }

    public function actionBulkPrintLabels()
    {
        $this->requirePostRequest();
        $this->requirePermission('commerce-sendcloud-printLabels');

        $plugin = SendcloudPlugin::getInstance();
        try {
            $labels = (new BulkLabels(
                $plugin->orderSync,
                $plugin->sendcloudApi,
                $plugin->integrations,
                $plugin->getSettings()->isApplyShippingRules(),
            ))->getPdf(Craft::$app->getRequest()->getRequiredBodyParam('orderIds'));
        } catch (\Exception $e) {
            $message = $e instanceof SendcloudStateException
                ? $e->getMessage()
                : 'Could not get Sendcloud labels. Check the error logs and Sendcloud for details. Accepted parcels will be reused when printing again.';
            Craft::$app->getSession()->setError(Craft::t('commerce-sendcloud', $message));

            return $this->redirectToPostedUrl();
        }

        return Craft::$app->getResponse()->sendContentAsFile(
            $labels,
            'labels.pdf',
            ['inline' => true, 'mimeType' => 'application/pdf']
        );
    }
}
