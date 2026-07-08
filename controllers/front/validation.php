<?php
/**
 * DigitalpayeValidationModuleFrontController
 * URL: index.php?fc=module&module=digitalpaye&controller=validation&id_order=123
 *
 * The customer lands here after paying on checkout.digitalpaye.com.
 * If the webhook hasn't arrived yet, we confirm payment here as a
 * fallback (mirrors the WooCommerce plugin's "thankyou_check").
 * Either way, we then redirect to PrestaShop's standard order
 * confirmation page.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class DigitalpayeValidationModuleFrontController extends ModuleFrontController
{
    public function postProcess()
    {
        $idOrder = (int) Tools::getValue('id_order');
        $status  = Tools::getValue('status');
        $ref     = Tools::getValue('ref');

        $order = $idOrder ? new Order($idOrder) : null;

        if ($order && Validate::isLoadedObject($order)) {
            $awaitingState = (int) Configuration::get('PS_OS_AWAITING_PAYMENT');

            if ($status === 'success' && (int) $order->getCurrentState() === $awaitingState) {
                $order->addOrderPayment((float) $order->total_paid, $this->module->displayName, $ref ?: null);
                $order->setCurrentState((int) Configuration::get('PS_OS_PAYMENT'));

                PrestaShopLogger::addLog(
                    '[DigitalPaye] Order #' . $order->id . ' paid via customer return. Ref: ' . $ref,
                    1, null, 'Order', $order->id, true
                );
            }

            Tools::redirect($this->context->link->getPageLink(
                'order-confirmation',
                true,
                null,
                array(
                    'id_cart'   => $order->id_cart,
                    'id_module' => (int) $this->module->id,
                    'id_order'  => $order->id,
                    'key'       => $order->secure_key,
                )
            ));
            return;
        }

        Tools::redirect('index.php?controller=order&step=1');
    }
}
