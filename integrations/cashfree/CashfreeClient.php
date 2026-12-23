<?php
namespace App\Integrations\Cashfree;

/** Cashfree PG only. https://www.cashfree.com/docs/api-reference/payments/latest/overview */
final class CashfreeClient {
    private string $origin;

    public function __construct(private string $mode, private string $appId, private string $secret, private ?\Closure $transport = null) {
        if (!in_array($mode, ['test','live'], true) || !preg_match('/^[!-~]+$/D', $appId) || !preg_match('/^[!-~]+$/D', $secret)) {
            throw new \DomainException('Session payments are awaiting provider setup.');
        }
        $this->origin = $mode === 'test' ? 'https://sandbox.cashfree.com/pg' : 'https://api.cashfree.com/pg';
    }

    /** Checkout can launch a charge. Reconciliation must still use the original mode after a switch. */
    public static function checkoutMode(array $request, string $active): string {
        $newOrder = ($request['payment_status'] ?? '') === 'offered';
        $mode = $request['payment_mode'] ?? ($newOrder ? $active : null);
        if (!in_array($active, ['test','live'], true) || $mode !== $active) {
            throw new \DomainException('Checkout is paused because the payment environment changed. Check payment status or contact our team.');
        }
        return $active;
    }

    public static function siteOrigin(string $url, string $mode, string $testOrigin): string {
        $url = rtrim(strtolower($url), '/');
        $testOrigin = rtrim(strtolower($testOrigin), '/');
        $host = rtrim((string)parse_url($url, PHP_URL_HOST), '.');
        $local = in_array($host, ['localhost','127.0.0.1','[::1]'], true) || str_ends_with($host, '.test');
        $test = $local || ($url === $testOrigin && !in_array($host, ['nebowellness.com','www.nebowellness.com'], true));
        if (!filter_var($url, FILTER_VALIDATE_URL) || !preg_match('~^https://[a-z0-9.\[\]:-]+$~D', $url)
            || $mode !== ($test ? 'test' : 'live')) {
            throw new \DomainException('Session checkout is unavailable on this site. Please contact our team.');
        }
        return $url;
    }

    // https://www.cashfree.com/docs/api-reference/payments/latest/payments/get-payment-by-id
    // An order_not_found response establishes transport only. Never inspect a customer order.
    public function probe(): string {
        try {
            [$status, $data] = $this->request('/orders/probe_' . bin2hex(random_bytes(16)) . '/payments/12345678');
            if ($status === 401) return 'unauthorized';
            if ($status === 404 && ($data['code'] ?? '') === 'order_not_found') return 'reachable';
        } catch (\Throwable) {}
        return 'inconclusive';
    }

    public static function orderId(array $session): string {
        return 'cf_' . substr(hash('sha256', $session['id'] . ':' . $session['user_id']), 0, 32);
    }

    private static function customerId(array $session): string {
        return 'customer_' . substr(hash('sha256', $session['user_id']), 0, 32);
    }

    public static function phone(string $value): string {
        $number = preg_replace('/[\s()-]/', '', $value);
        if (!preg_match('/^(?:\+91)?([6-9][0-9]{9})$/D', $number, $match)) {
            throw new \DomainException('Enter a 10-digit Indian mobile number to continue.');
        }
        return $match[1];
    }

    // https://www.cashfree.com/docs/api-reference/payments/latest/orders/create-order
    public function checkout(array $session, string $phone, string $site): array {
        $id = self::orderId($session);
        if (empty($session['order_id'])) {
            $hash = substr($id, 3);
            $uuid = substr($hash,0,8).'-'.substr($hash,8,4).'-4'.substr($hash,13,3).'-8'.substr($hash,17,3).'-'.substr($hash,20,12);
            $booking = isset($session['booking_expires']);
            $receipt = rawurlencode($session['id']);
            $meta = $booking
                ? ['return_url'=>$site.'/book/return/'.$receipt, 'notify_url'=>$site.'/payment/booking/cashfree/webhook/'.$this->mode.'/'.$receipt]
                : ['return_url'=>$site.'/account/therapy/'.$receipt.'/cashfree-return', 'notify_url'=>$site.'/payment/therapy/cashfree/webhook/'.$this->mode];
            [$status, $order] = $this->request('/orders', [
                'order_id'=>$id, 'order_currency'=>'INR', 'order_amount'=>$session['fee_paise'] / 100,
                'customer_details'=>['customer_id'=>self::customerId($session), 'customer_phone'=>self::phone($phone)],
                'order_meta'=>$meta,
            ] + ($booking ? ['order_expiry_time'=>gmdate('c', $session['booking_expires'])] : []), $uuid);
            if ($status === 409) $order = $this->get('/orders/'.$id);
            elseif (!in_array($status,[200,201],true)) throw new \RuntimeException('Cashfree order unavailable.');
        } else {
            $order = $this->get('/orders/'.$id);
        }
        $this->checkOrder($session, $order);
        if (($order['order_status'] ?? '') !== 'ACTIVE' || !is_string($order['payment_session_id'] ?? null) || $order['payment_session_id'] === '') {
            throw new \DomainException('Checkout is no longer active. Check payment status or contact our team before retrying.');
        }
        return ['id'=>$id, 'provider'=>'cashfree', 'mode'=>$this->mode, 'receipt'=>$session['id'],
            'currency'=>'INR', 'amount'=>$session['fee_paise'], 'session'=>$order['payment_session_id']];
    }

    // https://www.cashfree.com/docs/api-reference/payments/latest/orders/get-order
    private function checkOrder(array $session, array $order): void {
        $id = self::orderId($session);
        if (($session['payment_provider'] ?? '') !== 'cashfree' || ($session['payment_mode'] ?? '') !== $this->mode
            || ($session['order_id'] ?? $id) !== $id || ($order['order_id'] ?? '') !== $id
            || ($order['customer_details']['customer_id'] ?? '') !== self::customerId($session)
            || ($order['order_currency'] ?? '') !== 'INR' || self::paise($order['order_amount'] ?? null) !== $session['fee_paise']) {
            throw new \DomainException('Order does not match the approved request.');
        }
    }

    // https://www.cashfree.com/docs/api-reference/payments/latest/payments/get-payments-for-order
    public function verifiedPayment(array $session, ?string $expectedId = null): array {
        $id = self::orderId($session);
        if (($session['order_id'] ?? '') !== $id) throw new \DomainException('Invalid order.');
        $order = $this->get('/orders/'.$id);
        $this->checkOrder($session, $order);
        if (($order['order_status'] ?? '') !== 'PAID') throw new \RuntimeException('Awaiting payment.');
        $payments = $this->get('/orders/'.$id.'/payments');
        $success = array_values(array_filter($payments, static fn($item)=>($item['payment_status'] ?? '') === 'SUCCESS'));
        $payment = $success[0] ?? [];
        $paymentId = $payment['cf_payment_id'] ?? '';
        if (!array_is_list($payments) || count($success) !== 1 || ($payment['is_captured'] ?? false) !== true
            || ($payment['order_id'] ?? '') !== $id || ($payment['payment_currency'] ?? '') !== 'INR'
            || self::paise($payment['payment_amount'] ?? null) !== $session['fee_paise']
            || (!is_string($paymentId) && !is_int($paymentId)) || !preg_match('/^[1-9][0-9]{0,31}$/D', (string)$paymentId)
            || ($expectedId !== null && $expectedId !== (string)$paymentId)) {
            throw new \DomainException('Payment does not match the approved request.');
        }
        return ['id'=>(string)$paymentId, 'order_id'=>$id, 'amount'=>$session['fee_paise'], 'status'=>'captured',
            'currency'=>'INR', 'provider'=>'cashfree', 'mode'=>$this->mode];
    }

    private static function paise(mixed $value): int {
        if ((!is_string($value) && !is_int($value) && !is_float($value)) || !preg_match('/^(\d{1,6})(?:\.(\d{1,2}))?$/D', (string)$value, $match)) {
            throw new \DomainException('Invalid amount.');
        }
        return 100 * (int)$match[1] + (int)str_pad($match[2] ?? '', 2, '0');
    }

    // https://www.cashfree.com/docs/payments/online/webhooks/signature-verification
    public function authentic(string $raw, string $timestamp, string $signature): bool {
        return strlen($raw) <= 262144 && preg_match('/^\d{13}$/D', $timestamp) && abs(time() - intdiv((int)$timestamp, 1000)) <= 300
            && hash_equals(base64_encode(hash_hmac('sha256', $timestamp.$raw, $this->secret, true)), $signature);
    }

    private function get(string $path): array {
        [$status, $body] = $this->request($path);
        if ($status !== 200) throw new \RuntimeException('Cashfree lookup unavailable.');
        return $body;
    }

    private function request(string $path, ?array $payload = null, ?string $uuid = null): array {
        $url = $this->origin.$path;
        if ($this->transport !== null) return ($this->transport)($url, $payload, $uuid);
        $headers = ['Accept: application/json', 'x-api-version: 2026-01-01', 'x-client-id: '.$this->appId, 'x-client-secret: '.$this->secret];
        $handle = curl_init($url);
        if ($payload !== null) {
            $headers[] = 'Content-Type: application/json';
            $headers[] = 'x-idempotency-key: '.$uuid;
            curl_setopt($handle, CURLOPT_POSTFIELDS, json_encode($payload, JSON_THROW_ON_ERROR));
        }
        curl_setopt_array($handle, [CURLOPT_HTTPHEADER=>$headers, CURLOPT_RETURNTRANSFER=>true, CURLOPT_CONNECTTIMEOUT=>5,
            CURLOPT_TIMEOUT=>15, CURLOPT_FOLLOWLOCATION=>false, CURLOPT_MAXFILESIZE=>1048576]);
        $raw = curl_exec($handle);
        $status = curl_getinfo($handle, CURLINFO_HTTP_CODE);
        if ($status === 401) return [401, []];
        if (!is_string($raw) || strlen($raw) > 1048576) throw new \RuntimeException('Cashfree unavailable.');
        $data = json_decode($raw, true, 64, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        if (!is_array($data)) throw new \RuntimeException('Invalid Cashfree response.');
        return [$status, $data];
    }
}
