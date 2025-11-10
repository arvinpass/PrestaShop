<?php
class ArvinpassRedirectModuleFrontController extends ModuleFrontController
{
    public function postProcess()
    {
        if (!$this->module->active) {
            die('Module disabled');
        }

        $cart = $this->context->cart;
        if (!$cart->id || !$cart->id_customer || !$cart->id_address_delivery || !$cart->id_address_invoice) {
            Tools::redirect('index.php?controller=order&step=1');
        }

        $currency = new Currency((int) $cart->id_currency);
        if ($currency->iso_code !== 'USD') {
            die('ArvinPass is only available for USD currency.');
        }

        $customer = new Customer((int) $cart->id_customer);
        if (!Validate::isLoadedObject($customer)) {
            Tools::redirect('index.php?controller=order&step=1');
        }

        $apiKey = Configuration::get('ARVINPASS_API_KEY');
        $debug  = (bool) Configuration::get('ARVINPASS_DEBUG');

        if (!$apiKey) {
            die('ArvinPass not configured.');
        }

        $amount    = (float) $cart->getOrderTotal(true, Cart::BOTH);
        $amountUsd = number_format($amount, 2, '.', '');
        if ($amountUsd <= 0) {
            die('Invalid amount');
        }

        $waitingState = (int) Configuration::get('ARVINPASS_OS_WAITING');
        if (!$waitingState) {
            $waitingState = (int) Configuration::get('PS_OS_BANKWIRE');
        }

        
        $this->module->validateOrder(
            (int) $cart->id,
            $waitingState,
            $amountUsd,
            $this->module->displayName,
            null,
            [],
            (int) $currency->id,
            false,
            $customer->secure_key
        );

        $order = new Order($this->module->currentOrder);

        $callbackUrl = $this->context->link->getModuleLink($this->module->name, 'webhook', [], true);
        $returnUrl   = $this->context->link->getPageLink(
            'order-confirmation',
            true,
            null,
            [
                'id_cart'   => (int) $cart->id,
                'id_module' => (int) $this->module->id,
                'id_order'  => (int) $order->id,
                'key'       => $customer->secure_key,
            ]
        );

        $body = [
            'amount'       => (string) $amountUsd,
            'currency'     => 'ALL',
            'order_id'     => (string) $order->id,
            'callback_url' => $callbackUrl,
            'return_url'   => $returnUrl,
            'txn_desc'     => 'PrestaShop Order '.$order->reference,
        ];

        $endpoint = 'https://api.arvinpass.com/v1/payments';
        $payload  = json_encode($body);

        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_POST           => 1,
            CURLOPT_RETURNTRANSFER => 1,
            CURLOPT_HTTPHEADER     => [
                'Authorization: Bearer ' . $apiKey,
                'Content-Type: application/json',
            ],
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_TIMEOUT        => 30,
        ]);
        $response = curl_exec($ch);
        $curlErr  = curl_error($ch);
        $status   = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($debug) {
            PrestaShopLogger::addLog(
                '[ArvinPass] Create Payment: HTTP '.$status.' ERR '.$curlErr.' RESP '.$response,
                1,
                null,
                'Order',
                (int) $order->id,
                true
            );
        }

        if ($response === false || $status < 200 || $status >= 300) {
            Tools::redirect('index.php?controller=order-detail&id_order='.(int) $order->id.'&arvinpass_error=1');
        }

        $json = json_decode($response, true);
        if (!is_array($json) || empty($json['success']) || empty($json['data']['payment_url'])) {
            Tools::redirect('index.php?controller=order-detail&id_order='.(int) $order->id.'&arvinpass_error=2');
        }

        $paymentUrl = $json['data']['payment_url'];

        Tools::redirect($paymentUrl);
    }
}
