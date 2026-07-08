<?php
/**
 * DigitalpayeWebhookModuleFrontController
 * URL: index.php?fc=module&module=digitalpaye&controller=webhook
 *
 * Handled events:
 *  - order.paid / transaction.successful / payment_link.paid → mark order as paid
 *  - order.payment_failed / transaction.failed               → mark order as failed
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class DigitalpayeWebhookModuleFrontController extends ModuleFrontController
{
    public function postProcess()
    {
        header('Content-Type: application/json');

        $payload   = Tools::file_get_contents('php://input');
        $signature = isset($_SERVER['HTTP_X_DIGITALPAYE_SIGNATURE']) ? $_SERVER['HTTP_X_DIGITALPAYE_SIGNATURE']
            : (isset($_SERVER['HTTP_X_DP_SIGNATURE']) ? $_SERVER['HTTP_X_DP_SIGNATURE'] : '');

        $secret = Configuration::get('DIGITALPAYE_WEBHOOK_SECRET');

        if (!empty($secret) && !empty($signature)) {
            if (!DigitalpaySDK::verifySignature($payload, $signature, $secret)) {
                http_response_code(401);
                die(json_encode(array('ok' => false, 'message' => 'Invalid signature')));
            }
        }

        $event = json_decode($payload, true);
        if (!$event || !isset($event['event'])) {
            http_response_code(400);
            die(json_encode(array('ok' => false, 'message' => 'Invalid payload')));
        }

        PrestaShopLogger::addLog('[DigitalPaye Webhook] Event received: ' . $event['event'], 1, null, 'Order', 0, true);

        switch ($event['event']) {
            case 'order.paid':
            case 'transaction.successful':
            case 'payment_link.paid':
                $this->handleOrderPaid($event);
                break;

            case 'order.payment_failed':
            case 'transaction.failed':
                $this->handleOrderFailed($event);
                break;

            default:
                PrestaShopLogger::addLog('[DigitalPaye Webhook] Event ignored: ' . $event['event'], 1, null, 'Order', 0, true);
        }

        http_response_code(200);
        die(json_encode(array('ok' => true, 'received' => true)));
    }

    private function findOrder(array $event)
    {
        $data = isset($event['data']) ? $event['data'] : array();

        $dpOrderRef = isset($data['reference']) ? $data['reference']
            : (isset($event['order']['reference']) ? $event['order']['reference'] : '');

        $txRef = isset($data['transaction']['reference']) ? $data['transaction']['reference']
            : (isset($event['transaction']['reference']) ? $event['transaction']['reference']
            : (isset($data['reference']) ? $data['reference'] : ''));

        $idOrder = $dpOrderRef ? $this->module->findOrderIdByReference($dpOrderRef) : 0;

        return array(
            'order'       => $idOrder ? new Order($idOrder) : null,
            'dp_ref'      => $dpOrderRef,
            'tx_ref'      => $txRef,
        );
    }

    private function handleOrderPaid(array $event)
    {
        $found = $this->findOrder($event);
        $order = $found['order'];

        if (!$order || !Validate::isLoadedObject($order)) {
            PrestaShopLogger::addLog(
                '[DigitalPaye] order.paid: PrestaShop order not found. DP ref=' . $found['dp_ref'],
                3, null, 'Order', 0, true
            );
            return;
        }

        $awaitingState = (int) Configuration::get('PS_OS_AWAITING_PAYMENT');
        if ((int) $order->getCurrentState() !== $awaitingState) {
            PrestaShopLogger::addLog(
                '[DigitalPaye] order.paid: order #' . $order->id . ' already processed (state ' . $order->getCurrentState() . ')',
                1, null, 'Order', $order->id, true
            );
            return;
        }

        $order->addOrderPayment(
            (float) $order->total_paid,
            $this->module->displayName,
            $found['tx_ref'] ?: $found['dp_ref']
        );
        $order->setCurrentState((int) Configuration::get('PS_OS_PAYMENT'));

        $this->module->updateOrderMappingStatus($found['dp_ref'], 'paid');

        PrestaShopLogger::addLog(
            '[DigitalPaye] Order #' . $order->id . ' marked as paid. Transaction: ' . ($found['tx_ref'] ?: '—'),
            1, null, 'Order', $order->id, true
        );
    }

    private function handleOrderFailed(array $event)
    {
        $found = $this->findOrder($event);
        $order = $found['order'];

        if (!$order || !Validate::isLoadedObject($order)) {
            return;
        }

        $awaitingState = (int) Configuration::get('PS_OS_AWAITING_PAYMENT');
        if ((int) $order->getCurrentState() !== $awaitingState) {
            return;
        }

        $order->setCurrentState((int) Configuration::get('PS_OS_ERROR'));
        $this->module->updateOrderMappingStatus($found['dp_ref'], 'failed');

        PrestaShopLogger::addLog(
            '[DigitalPaye] Order #' . $order->id . ' marked as failed.',
            2, null, 'Order', $order->id, true
        );
    }
}
