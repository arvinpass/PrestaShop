<?php
class ArvinpassWebhookModuleFrontController extends ModuleFrontController
{
    public $display_header = false;
    public $display_footer = false;
    public $ssl = true;

    public function initContent()
    {
        parent::initContent();

        $secret = Configuration::get('ARVINPASS_WEBHOOK_SECRET');
        $debug  = (bool) Configuration::get('ARVINPASS_DEBUG');

        $payload = file_get_contents('php://input');
        $headers = function_exists('getallheaders') ? getallheaders() : [];
        $headersLower = [];
        foreach ($headers as $k => $v) {
            $headersLower[strtolower($k)] = $v;
        }
        $incomingSig = $headersLower['x-arvinpass-signature'] ?? '';

        if ($secret) {
            $calc = hash_hmac('sha256', $payload, $secret);
            if (!hash_equals($calc, $incomingSig)) {
                if ($debug) {
                    PrestaShopLogger::addLog(
                        '[ArvinPass] Invalid signature',
                        3,
                        null,
                        'Arvinpass',
                        0,
                        true
                    );
                }
                http_response_code(401);
                die('Invalid signature');
            }
        }

        $data = json_decode($payload, true);
        if (!is_array($data)) {
            http_response_code(400);
            die('Invalid JSON');
        }

        $orderId = (int) ($data['order_id'] ?? 0);
        $status  = $data['status'] ?? '';
        $txid    = $data['txid'] ?? ($data['payment_id'] ?? '');
        $amount  = isset($data['amount']) ? (float) $data['amount'] : 0;

        if ($orderId <= 0) {
            http_response_code(400);
            die('Missing order_id');
        }

        $order = new Order($orderId);
        if (!Validate::isLoadedObject($order)) {
            http_response_code(404);
            die('Order not found');
        }

        if ($status === 'confirmed') {
            if (!$txid) {
                $txid = 'arvinpass_'.time();
            }

            if ($amount <= 0) {
                $amount = (float) $order->total_paid;
                if ($amount <= 0) {
                    $amount = (float) $order->total_paid_tax_incl;
                }
            }

            $payment = new OrderPayment();
            $payment->order_reference = $order->reference;
            $payment->id_currency     = (int) $order->id_currency;
            $payment->amount          = $amount;
            $payment->transaction_id  = pSQL($txid);
            $payment->payment_method  = 'ArvinPass';
            $payment->add();

            $order->setCurrentState((int) Configuration::get('PS_OS_PAYMENT'));

            if ($debug) {
                PrestaShopLogger::addLog(
                    '[ArvinPass] Payment confirmed for Order '.$orderId.' TXID '.$txid,
                    1,
                    null,
                    'Order',
                    (int) $orderId,
                    true
                );
            }

            http_response_code(200);
            die('OK');
        }

        if ($status === 'failed' || $status === 'expired') {
            $order->setCurrentState((int) Configuration::get('PS_OS_ERROR'));
            if ($debug) {
                PrestaShopLogger::addLog(
                    '[ArvinPass] Payment '.$status.' for Order '.$orderId,
                    2,
                    null,
                    'Order',
                    (int) $orderId,
                    true
                );
            }
            http_response_code(200);
            die('OK');
        }

        if ($debug) {
            PrestaShopLogger::addLog(
                '[ArvinPass] Webhook status='.$status.' order_id='.$orderId,
                1,
                null,
                'Order',
                (int) $orderId,
                true
            );
        }

        http_response_code(200);
        die('OK');
    }
}
