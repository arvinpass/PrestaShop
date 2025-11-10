<?php
if (!defined('_PS_VERSION_')) {
    exit;
}

use PrestaShop\PrestaShop\Core\Payment\PaymentOption;

class Arvinpass extends PaymentModule
{
    public function __construct()
    {
        $this->name = 'arvinpass';
        $this->tab = 'payments_gateways';
        $this->version = '1.0.0';
        $this->author = 'ArvinPass';
        $this->controllers = ['redirect', 'webhook'];
        $this->is_eu_compatible = 1;

        parent::__construct();

        $this->displayName = $this->l('ArvinPass (Crypto via ArvinPass)');
        $this->description = $this->l('Pay with crypto via ArvinPass. We send USD amount with currency=ALL; customer selects coin/network on ArvinPass.');

        $this->ps_versions_compliancy = ['min' => '1.7.0.0', 'max' => _PS_VERSION_];
    }

    public function install()
    {
        return parent::install()
            && $this->registerHook('paymentOptions')
            && $this->registerHook('paymentReturn')
            && Configuration::updateValue('ARVINPASS_API_KEY', '')
            && Configuration::updateValue('ARVINPASS_WEBHOOK_SECRET', '')
            && Configuration::updateValue('ARVINPASS_DEBUG', 0)
            && $this->installOrderState();
    }

    public function uninstall()
    {
        Configuration::deleteByName('ARVINPASS_API_KEY');
        Configuration::deleteByName('ARVINPASS_WEBHOOK_SECRET');
        Configuration::deleteByName('ARVINPASS_DEBUG');
        Configuration::deleteByName('ARVINPASS_OS_WAITING');

        return parent::uninstall();
    }

    protected function installOrderState()
    {
        if (Configuration::get('ARVINPASS_OS_WAITING')) {
            return true;
        }

        $orderState = new OrderState();
        $orderState->name = [];
        foreach (Language::getLanguages(false) as $lang) {
            $orderState->name[$lang['id_lang']] = 'Awaiting ArvinPass payment';
        }
        $orderState->send_email = 0;
        $orderState->color = '#4169E1';
        $orderState->hidden = 0;
        $orderState->delivery = 0;
        $orderState->logable = 0;
        $orderState->paid = 0;
        $orderState->module_name = $this->name;

        if ($orderState->add()) {
            Configuration::updateValue('ARVINPASS_OS_WAITING', (int) $orderState->id);
            return true;
        }

        return false;
    }

    public function getContent()
    {
        $output = '';

        if (Tools::isSubmit('submitArvinpass')) {
            $apiKey        = Tools::getValue('ARVINPASS_API_KEY');
            $webhookSecret = Tools::getValue('ARVINPASS_WEBHOOK_SECRET');
            $debug         = (int) Tools::getValue('ARVINPASS_DEBUG');

            Configuration::updateValue('ARVINPASS_API_KEY', $apiKey);
            Configuration::updateValue('ARVINPASS_WEBHOOK_SECRET', $webhookSecret);
            Configuration::updateValue('ARVINPASS_DEBUG', $debug);

            $output .= $this->displayConfirmation($this->l('Settings updated'));
        }

        $this->context->smarty->assign([
            'arvinpass_api_key'        => Configuration::get('ARVINPASS_API_KEY'),
            'arvinpass_webhook_secret' => Configuration::get('ARVINPASS_WEBHOOK_SECRET'),
            'arvinpass_debug'          => (int) Configuration::get('ARVINPASS_DEBUG'),
            'webhook_url'              => $this->context->link->getModuleLink($this->name, 'webhook', [], true),
        ]);

        return $output.$this->display(__FILE__, 'views/templates/hook/config.tpl');
    }

    public function hookPaymentOptions($params)
    {
        if (!$this->active) {
            return [];
        }

        if (!$this->checkCurrency($params['cart'])) {
            return [];
        }

        $option = new PaymentOption();
        $option->setCallToActionText($this->l('Pay with Crypto via ArvinPass'))
            ->setModuleName($this->name)
            ->setAction($this->context->link->getModuleLink($this->name, 'redirect', [], true));

        if (file_exists(_PS_MODULE_DIR_.$this->name.'/logo.png')) {
            $option->setLogo(_PS_BASE_URL_.__PS_BASE_URI__.'modules/'.$this->name.'/logo.png');
        }

        $option->setAdditionalInformation(
            $this->l('You will be redirected to ArvinPass. Amount is in USD; you choose the coin/network on the ArvinPass page.')
        );

        return [$option];
    }

    public function hookPaymentReturn($params)
    {
        if (!$this->active) {
            return;
        }

        $order = $params['order'] ?? null;

        $this->context->smarty->assign([
            'status'    => ($order && $order->getCurrentState() == Configuration::get('PS_OS_PAYMENT')),
            'shop_name' => $this->context->shop->name,
        ]);

        return $this->display(__FILE__, 'views/templates/hook/payment_return.tpl');
    }

    public function checkCurrency($cart)
    {
        $currency = new Currency((int) $cart->id_currency);
        if (!Validate::isLoadedObject($currency)) {
            return false;
        }


        if ($currency->iso_code !== 'USD') {
            return false;
        }

        return true;
    }
}
