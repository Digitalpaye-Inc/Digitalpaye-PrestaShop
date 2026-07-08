<?php
/**
 * DigitalPaye for PrestaShop
 * Accept Mobile Money payments (Orange Money, MTN MoMo, Moov Flooz, Wave)
 * via DigitalPaye. Mirrors the DigitalPaye for WooCommerce plugin.
 */
if (!defined('_PS_VERSION_')) {
    exit;
}

require_once dirname(__FILE__) . '/classes/DigitalpaySDK.php';

class Digitalpaye extends PaymentModule
{
    /** @var string */
    const API_URL      = 'https://api.digitalpaye.com';
    const CHECKOUT_URL = 'https://checkout.digitalpaye.com';

    public function __construct()
    {
        $this->name          = 'digitalpaye';
        $this->tab           = 'payments_gateways';
        $this->version       = '1.0.0';
        $this->author        = 'DigitalPaye';
        $this->need_instance = 0;
        $this->bootstrap     = true;
        $this->ps_versions_compliancy = array('min' => '1.6', 'max' => _PS_VERSION_);
        $this->controllers   = array('payment', 'webhook', 'validation');

        parent::__construct();

        $this->displayName = 'DigitalPaye — Mobile Money';
        $this->description = $this->l('Orange Money, MTN MoMo, Moov Flooz, Wave. Redirects to a secure DigitalPaye payment page.');
        $this->confirmUninstall = $this->l('Are you sure you want to uninstall this module?');

        if (!Configuration::get('DIGITALPAYE_PUBLIC_KEY') || !Configuration::get('DIGITALPAYE_SECRET')) {
            $this->warning = $this->l('DigitalPaye is not configured yet: enter your API keys in the module settings.');
        }
    }

    // ═══════════════════════════════════════════════════════════
    // INSTALL / UNINSTALL
    // ═══════════════════════════════════════════════════════════

    public function install()
    {
        if (!parent::install()) {
            return false;
        }

        if (!$this->createDbTable()) {
            return false;
        }

        // Default configuration
        Configuration::updateValue('DIGITALPAYE_ENVIRONMENT',    'sandbox');
        Configuration::updateValue('DIGITALPAYE_PUBLIC_KEY',     '');
        Configuration::updateValue('DIGITALPAYE_SECRET',         '');
        Configuration::updateValue('DIGITALPAYE_WEBHOOK_SECRET', '');

        // Hooks: paymentOptions/displayPaymentReturn for PS 1.7+/8,
        // "payment" kept for legacy PS 1.6 themes.
        $hooks = array('paymentOptions', 'payment', 'displayPaymentReturn');

        foreach ($hooks as $hook) {
            if (!$this->registerHook($hook)) {
                return false;
            }
        }

        return true;
    }

    public function uninstall()
    {
        Configuration::deleteByName('DIGITALPAYE_ENVIRONMENT');
        Configuration::deleteByName('DIGITALPAYE_PUBLIC_KEY');
        Configuration::deleteByName('DIGITALPAYE_SECRET');
        Configuration::deleteByName('DIGITALPAYE_WEBHOOK_SECRET');

        // Note: the digitalpaye_order mapping table is intentionally kept
        // (transaction history) — it is not dropped on uninstall.

        return parent::uninstall();
    }

    private function createDbTable()
    {
        $sql = 'CREATE TABLE IF NOT EXISTS `' . _DB_PREFIX_ . 'digitalpaye_order` (
            `id_digitalpaye_order` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `id_order` INT UNSIGNED NOT NULL,
            `id_cart` INT UNSIGNED NOT NULL,
            `reference` VARCHAR(64) NOT NULL,
            `status` VARCHAR(32) NOT NULL DEFAULT "pending",
            `date_add` DATETIME NOT NULL,
            `date_upd` DATETIME NOT NULL,
            PRIMARY KEY (`id_digitalpaye_order`),
            UNIQUE KEY `reference` (`reference`),
            KEY `id_order` (`id_order`)
        ) ENGINE=' . _MYSQL_ENGINE_ . ' DEFAULT CHARSET=utf8mb4';

        return Db::getInstance()->execute($sql);
    }

    // ═══════════════════════════════════════════════════════════
    // ADMIN CONFIGURATION PAGE
    // ═══════════════════════════════════════════════════════════

    public function getContent()
    {
        $output = '';

        if (Tools::isSubmit('submit_digitalpaye')) {
            $environment   = Tools::getValue('DIGITALPAYE_ENVIRONMENT') === 'production' ? 'production' : 'sandbox';
            $publicKey     = trim((string) Tools::getValue('DIGITALPAYE_PUBLIC_KEY'));
            $secret        = trim((string) Tools::getValue('DIGITALPAYE_SECRET'));
            $webhookSecret = trim((string) Tools::getValue('DIGITALPAYE_WEBHOOK_SECRET'));

            if ($publicKey === '' || $secret === '') {
                $output .= $this->displayError($this->l('Public Key and Secret Key are required.'));
            } else {
                Configuration::updateValue('DIGITALPAYE_ENVIRONMENT', $environment);
                Configuration::updateValue('DIGITALPAYE_PUBLIC_KEY', $publicKey);
                Configuration::updateValue('DIGITALPAYE_SECRET', $secret);
                Configuration::updateValue('DIGITALPAYE_WEBHOOK_SECRET', $webhookSecret);
                $output .= $this->displayConfirmation($this->l('Settings updated successfully.'));
            }
        }

        return $output . $this->renderWebhookInfo() . $this->renderSettingsForm();
    }

    /**
     * Read-only informational block showing the exact Webhook URL to
     * paste into the DigitalPaye dashboard. Always computed live from
     * the current shop domain — never stored.
     */
    private function renderWebhookInfo()
    {
        $webhookUrl = $this->context->link->getModuleLink($this->name, 'webhook', array(), true);

        $this->context->smarty->assign(array(
            'digitalpaye_webhook_url'   => $webhookUrl,
            'digitalpaye_webhook_title' => $this->l('Webhook URL'),
            'digitalpaye_webhook_help'  => $this->l('Copy this URL into your DigitalPaye dashboard (Developer → Webhooks) so payment confirmations reach your store automatically.'),
        ));

        return $this->display(__FILE__, 'views/templates/admin/webhook_info.tpl');
    }

    private function renderSettingsForm()
    {
        $fields_form = array(
            'form' => array(
                'legend' => array(
                    'title' => $this->l('DigitalPaye settings'),
                    'icon'  => 'icon-cogs',
                ),
                'input' => array(
                    array(
                        'type'    => 'select',
                        'label'   => $this->l('Environment'),
                        'name'    => 'DIGITALPAYE_ENVIRONMENT',
                        'desc'    => $this->l('Use Sandbox to test without moving real money.'),
                        'options' => array(
                            'query' => array(
                                array('id' => 'sandbox',    'name' => $this->l('Sandbox (test)')),
                                array('id' => 'production', 'name' => $this->l('Production')),
                            ),
                            'id'   => 'id',
                            'name' => 'name',
                        ),
                    ),
                    array(
                        'type'  => 'text',
                        'label' => $this->l('API Public Key'),
                        'name'  => 'DIGITALPAYE_PUBLIC_KEY',
                        'desc'  => $this->l('Available under DigitalPaye → API Keys.'),
                        'required' => true,
                    ),
                    array(
                        'type'  => 'password',
                        'label' => $this->l('API Secret Key'),
                        'name'  => 'DIGITALPAYE_SECRET',
                        'desc'  => $this->l('Only shown once, at creation time.'),
                        'required' => true,
                    ),
                    array(
                        'type'  => 'password',
                        'label' => $this->l('Webhook Secret'),
                        'name'  => 'DIGITALPAYE_WEBHOOK_SECRET',
                        'desc'  => $this->l('Used to verify that notifications genuinely come from DigitalPaye.'),
                    ),
                ),
                'submit' => array(
                    'title' => $this->l('Save'),
                ),
            ),
        );

        $helper = new HelperForm();
        $helper->show_toolbar    = false;
        $helper->table           = $this->table;
        $helper->module          = $this;
        $helper->default_form_language = (int) Configuration::get('PS_LANG_DEFAULT');
        $helper->identifier      = $this->identifier;
        $helper->submit_action   = 'submit_digitalpaye';
        $helper->currentIndex    = $this->context->link->getAdminLink('AdminModules', false)
            . '&configure=' . $this->name . '&tab_module=' . $this->tab . '&module_name=' . $this->name;
        $helper->token           = Tools::getAdminTokenLite('AdminModules');

        $helper->fields_value = array(
            'DIGITALPAYE_ENVIRONMENT'    => Configuration::get('DIGITALPAYE_ENVIRONMENT'),
            'DIGITALPAYE_PUBLIC_KEY'     => Configuration::get('DIGITALPAYE_PUBLIC_KEY'),
            'DIGITALPAYE_SECRET'         => Configuration::get('DIGITALPAYE_SECRET'),
            'DIGITALPAYE_WEBHOOK_SECRET' => Configuration::get('DIGITALPAYE_WEBHOOK_SECRET'),
        );

        return $helper->generateForm(array($fields_form));
    }

    // ═══════════════════════════════════════════════════════════
    // FRONT-END HOOKS
    // ═══════════════════════════════════════════════════════════

    /**
     * PrestaShop 1.7+ / 8.x — modern payment options hook.
     */
    public function hookPaymentOptions($params)
    {
        if (!$this->active) {
            return array();
        }
        if (!$this->checkCurrency($params['cart'])) {
            return array();
        }
        if (!class_exists('PrestaShop\\PrestaShop\\Core\\Payment\\PaymentOption')) {
            return array();
        }

        $publicKey = Configuration::get('DIGITALPAYE_PUBLIC_KEY');
        $secret    = Configuration::get('DIGITALPAYE_SECRET');
        if (!$publicKey || !$secret) {
            return array();
        }

        $option = new PrestaShop\PrestaShop\Core\Payment\PaymentOption();
        $option->setModuleName($this->name)
            ->setCallToActionText($this->l('Mobile Money (Orange, MTN, Wave, Flooz)'))
            ->setAction($this->context->link->getModuleLink($this->name, 'payment', array(), true))
            ->setLogo(Media::getMediaPath(_PS_MODULE_DIR_ . $this->name . '/logo.png'))
            ->setAdditionalInformation($this->fetch('module:digitalpaye/views/templates/hook/payment_infos.tpl'));

        if (Configuration::get('DIGITALPAYE_ENVIRONMENT') !== 'production') {
            $option->setCallToActionText($this->l('Mobile Money (Orange, MTN, Wave, Flooz)') . ' — ' . $this->l('Test mode'));
        }

        return array($option);
    }

    /**
     * Legacy PrestaShop 1.6 hook.
     */
    public function hookPayment($params)
    {
        if (!$this->active) {
            return;
        }
        if (!$this->checkCurrency($params['cart'])) {
            return;
        }

        $this->context->smarty->assign(array(
            'digitalpaye_action_url'   => $this->context->link->getModuleLink($this->name, 'payment', array(), true),
            'digitalpaye_title'        => $this->l('Mobile Money (Orange, MTN, Wave, Flooz)'),
            'digitalpaye_description'  => $this->l('Pay securely with your Mobile Money account. You will be redirected to the DigitalPaye payment page.'),
            'digitalpaye_is_sandbox'   => Configuration::get('DIGITALPAYE_ENVIRONMENT') !== 'production',
            'digitalpaye_test_label'   => $this->l('Test mode'),
            'digitalpaye_test_notice'  => $this->l('no real payment will be processed.'),
        ));

        return $this->display(__FILE__, 'views/templates/hook/payment.tpl');
    }

    public function hookDisplayPaymentReturn($params)
    {
        if (!$this->active) {
            return '';
        }

        /** @var Order $order */
        $order = isset($params['order']) ? $params['order'] : (isset($params['objOrder']) ? $params['objOrder'] : null);
        if (!$order || $order->module !== $this->name) {
            return '';
        }

        $this->context->smarty->assign(array(
            'digitalpaye_order_reference' => $order->reference,
            'digitalpaye_status_label'    => $this->getOrderStateLabel($order),
        ));

        return $this->display(__FILE__, 'views/templates/hook/payment_return.tpl');
    }

    private function getOrderStateLabel(Order $order)
    {
        $state = $order->getCurrentOrderState();
        return $state ? $state->name : '';
    }

    // ═══════════════════════════════════════════════════════════
    // Helpers used by front controllers
    // ═══════════════════════════════════════════════════════════

    public function getSDK()
    {
        return new DigitalpaySDK(
            Configuration::get('DIGITALPAYE_PUBLIC_KEY'),
            Configuration::get('DIGITALPAYE_SECRET'),
            self::API_URL
        );
    }

    /**
     * Store the mapping between a freshly-validated PrestaShop order and
     * the DigitalPaye order reference, so the webhook can find it back.
     */
    public function saveOrderMapping($idOrder, $idCart, $reference)
    {
        return Db::getInstance()->insert('digitalpaye_order', array(
            'id_order'  => (int) $idOrder,
            'id_cart'   => (int) $idCart,
            'reference' => pSQL($reference),
            'status'    => 'pending',
            'date_add'  => date('Y-m-d H:i:s'),
            'date_upd'  => date('Y-m-d H:i:s'),
        ));
    }

    public function findOrderIdByReference($reference)
    {
        $row = Db::getInstance()->getRow(
            'SELECT `id_order` FROM `' . _DB_PREFIX_ . 'digitalpaye_order` WHERE `reference` = "' . pSQL($reference) . '"'
        );
        return $row ? (int) $row['id_order'] : 0;
    }

    public function updateOrderMappingStatus($reference, $status)
    {
        return Db::getInstance()->update('digitalpaye_order',
            array('status' => pSQL($status), 'date_upd' => date('Y-m-d H:i:s')),
            '`reference` = "' . pSQL($reference) . '"'
        );
    }

    // ═══════════════════════════════════════════════════════════
    // TRANSLATIONS
    // ═══════════════════════════════════════════════════════════

    /**
     * Overrides Module::l() with a simple, explicit "source string →
     * translated string" lookup (translations/{iso}.php, a plain
     * associative array), instead of relying on PrestaShop's legacy
     * per-file index-based translation format. That format depends on
     * the exact order in which l() calls appear in each file and is
     * regenerated by PrestaShop's own admin extraction tool — hand
     * -written index numbers are a common source of silently-ignored
     * translations. A plain string-keyed array is simple to audit and
     * works identically across PrestaShop 1.6 through 8.x.
     */
    public function l($string, $specific = false, $locale = null)
    {
        static $translations = null;

        if ($translations === null) {
            $iso  = isset($this->context->language->iso_code) ? $this->context->language->iso_code : 'en';
            $file = dirname(__FILE__) . '/translations/' . $iso . '.php';
            $translations = array();

            if ($iso !== 'en' && file_exists($file)) {
                include $file; // defines $_MODULE as a plain [source => translation] array
                if (isset($_MODULE) && is_array($_MODULE)) {
                    $translations = $_MODULE;
                }
            }
        }

        return isset($translations[$string]) ? $translations[$string] : $string;
    }
}
