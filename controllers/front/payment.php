<?php
/**
 * DigitalpayePaymentModuleFrontController
 * URL: index.php?fc=module&module=digitalpaye&controller=payment
 *
 * 1. Validates the cart and creates the PrestaShop order (state: Awaiting payment).
 * 2. Creates the matching order on DigitalPaye's side with the cart's line items.
 * 3. Redirects the customer to the secure DigitalPaye checkout page.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

class DigitalpayePaymentModuleFrontController extends ModuleFrontController
{
    public $ssl = true;

    public function postProcess()
    {
        $cart = $this->context->cart;

        if ($cart->id_customer == 0 || $cart->id_address_delivery == 0 || $cart->id_address_invoice == 0 || !$this->module->active) {
            Tools::redirect('index.php?controller=order&step=1');
            return;
        }

        // Make sure the customer matches the cart
        $customer = new Customer($cart->id_customer);
        if (!Validate::isLoadedObject($customer)) {
            Tools::redirect('index.php?controller=order&step=1');
            return;
        }

        $publicKey = Configuration::get('DIGITALPAYE_PUBLIC_KEY');
        $secret    = Configuration::get('DIGITALPAYE_SECRET');
        if (!$publicKey || !$secret) {
            $this->errors[] = $this->module->l('DigitalPaye is not configured yet. Please contact the store.');
            return $this->redirectWithNotifications('index.php?controller=order&step=1');
        }

        $currency = new Currency((int) $cart->id_currency);

        try {
            // ── 1. Validate the PrestaShop order first ────────
            $this->module->validateOrder(
                (int) $cart->id,
                (int) Configuration::get('PS_OS_AWAITING_PAYMENT'),
                (float) $cart->getOrderTotal(true, Cart::BOTH),
                $this->module->displayName,
                null,
                array(),
                (int) $currency->id,
                false,
                $customer->secure_key
            );

            $idOrder = (int) $this->module->currentOrder;
            if (!$idOrder) {
                throw new Exception('Order could not be created.');
            }

            $order = new Order($idOrder);

            // ── 2. Build line items from the cart ─────────────
            $items = array();
            foreach ($cart->getProducts() as $product) {
                $items[] = array(
                    'name'       => $product['name'],
                    'sku'        => !empty($product['reference']) ? $product['reference'] : null,
                    'quantity'   => (int) $product['cart_quantity'],
                    'unit_price' => round((float) $product['price_wt']),
                );
            }

            $shippingCost = (float) $cart->getTotalShippingCost();
            if ($shippingCost > 0) {
                $items[] = array(
                    'name'       => $this->module->l('Shipping'),
                    'quantity'   => 1,
                    'unit_price' => round($shippingCost),
                );
            }

            if (empty($items)) {
                throw new Exception($this->module->l('No items found in the order.'));
            }

            // ── 3. Create the order on DigitalPaye's side ─────
            $sdk = $this->module->getSDK();

            $result = $sdk->createOrder(array(
                'currency'    => $currency->iso_code,
                'items'       => $items,
                'url_success' => $this->context->link->getModuleLink($this->module->name, 'validation', array('id_order' => $idOrder), true),
                'url_error'   => $this->context->link->getPageLink('order', true, null, array('step' => '3')),
                'metadata'    => array(
                    'ps_order_id'   => $idOrder,
                    'ps_order_ref'  => $order->reference,
                    'customer'      => trim($customer->firstname . ' ' . $customer->lastname),
                    'email'         => $customer->email,
                    'shop'          => Configuration::get('PS_SHOP_NAME'),
                ),
            ));

            $reference = isset($result['data']['reference']) ? $result['data']['reference'] : null;

            if (empty($reference)) {
                $msg = isset($result['message']) ? $result['message'] : $this->module->l('Order reference was not received.');
                throw new Exception($msg);
            }

            // ── 4. Save the id_order <-> reference mapping ────
            $this->module->saveOrderMapping($idOrder, (int) $cart->id, $reference);

            // ── 5. Redirect to checkout.digitalpaye.com ───────
            Tools::redirect(Digitalpaye::CHECKOUT_URL . '/pay-order/' . $reference);

        } catch (Exception $e) {
            PrestaShopLogger::addLog('[DigitalPaye] ' . $e->getMessage(), 3, null, 'Cart', (int) $cart->id, true);
            $this->errors[] = sprintf($this->module->l('DigitalPaye payment unavailable: %s'), $e->getMessage());
            $this->redirectWithNotifications('index.php?controller=order&step=1');
        }
    }
}
