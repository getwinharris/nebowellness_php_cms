<?php
namespace App\Controllers;

use App\Integrations\Cashfree\CashfreeClient;
use App\Integrations\Razorpay\RazorpayClient;
use App\Services\{AuditLogService, AuthService, ConsultantService, DatabaseService, PaymentService, SecretService, TherapySessionService};

final class TherapyController extends BaseController {
    private const ACCOUNT = '/account/therapy';
    private const INBOX = '/admin/therapy';
    private TherapySessionService $sessions;
    private DatabaseService $store;

    public function __construct() {
        header('Cache-Control: private, no-store');
        $this->store = new DatabaseService();
        $this->sessions = new TherapySessionService($this->store);
    }

    public function inbox(): void {
        (new AuthService())->requireAdmin();
        $this->layout = 'admin';
        $this->seoKey = 'admin';
        $this->render('admin/therapy', ['title'=>'Therapy requests', 'requests'=>$this->sessions->requests(), 'timezone'=>TherapySessionService::timezone(), 'team'=>$this->team()]);
    }

    public function triage(string $id): void {
        (new AuthService())->requireAdmin();
        $this->validateCsrf();
        $values = array_filter($_POST, 'is_string');
        $values['actor'] = (string)($_SESSION['user']['sub'] ?? 'owner');
        $values['timezone'] = TherapySessionService::timezone();
        try {
            $team = $this->team();
            $assignee = $values['assignee_id'] ?? '';
            if ($assignee !== '' && !isset($team[$assignee])) {
                $current = $this->store->find('therapy_sessions', $id);
                if (($current['assignee_id'] ?? '') !== $assignee) throw new \DomainException('Choose a current clinic team member.');
                $team[$assignee] = $current['assigned_to'];
            }
            $values['assigned_to'] = $team[$assignee] ?? '';
            $result = $this->sessions->change($id, 'triage', $values);
            (new AuditLogService())->record('triage','therapy_sessions',$id, ['status'=>$result['status'], 'revision'=>$result['revision'], 'note_added'=>trim($values['note'] ?? '') !== '']);
            $this->flash('Therapy request updated.', 'success');
        } catch (\DomainException $error) {
            $this->flash($error->getMessage(),'error');
        } catch (\Throwable) {
            $this->flash('Could not save this request. Reload the clinic schedule and try again.','error');
        }
        $this->redirect(self::INBOX . '#request-' . rawurlencode($id), 303);
    }

    public function account(): void {
        $userId = $this->customerId();
        $this->seoKey = 'account';
        $this->render('account/therapy', ['requests'=>$this->sessions->requests($userId)]);
    }

    public function receipt(string $id): void {
        $customer = $this->customerId();
        $request = $this->store->find('therapy_sessions', $id);
        if (($request['user_id'] ?? '') !== $customer || ($request['id'] ?? '') !== $id) $this->renderNotFound();
        $receipt = TherapySessionService::paymentReceipt($request);
        if ($receipt === null) $this->renderNotFound();
        $this->seoKey = 'account';
        $this->render('account/therapy-receipt', ['receipt'=>$receipt]);
    }

    public function checkout(string $id): void {
        $userId = $this->customerId();
        $this->validateCsrf();
        try {
            $secrets = (new SecretService())->all();
            $request = $this->store->find('therapy_sessions', $id);
            if (!$request || $request['user_id'] !== $userId) $this->renderNotFound();
            if ($request['payment_status'] === 'offered' || ($request['payment_provider'] ?? '') === 'cashfree') {
                $this->cashfreeCheckout($request, $userId, $secrets);
                return;
            }
            // Existing Razorpay orders keep their original credentials and reconciliation path.
            $mode = $request['payment_mode'] ?? '';
            $config = require app_path('config/database.php');
            $clinicHost = strtolower((string)parse_url($config['app_url'], PHP_URL_HOST));
            if ($mode === 'test' && in_array($clinicHost, ['nebowellness.com','www.nebowellness.com'], true)) {
                throw new \DomainException('Session checkout is awaiting live payment setup. Please contact the clinic.');
            }
            [$key, $secret] = $this->credentials($secrets, $mode);
            if (empty($secrets['therapy_webhook_' . $mode])) throw new \DomainException('The clinic is still setting up session payments.');
            $request = $this->sessions->change($id, 'start_order', [
                'user_id'=>$userId, 'mode'=>$mode,
                'shown_start'=>is_string($_POST['shown_start'] ?? null) ? $_POST['shown_start'] : '',
            ]);
            if ($request['payment_mode'] !== $mode || ($request['payment_provider'] ?? 'razorpay') !== 'razorpay') throw new \DomainException('The payment mode changed. Reopen checkout from this request.');
            if (empty($request['order_id'])) {
                $client = new RazorpayClient($key, $secret);
                $order = $client->findOrderByReceipt($id) ?? $client->createOrder($request['fee_paise'], $id);
                $request = $this->sessions->change($id, 'attach_order', ['order'=>$order]);
            }
            $this->seoKey = 'account';
            if ($request['status'] !== 'approved') throw new \DomainException('The request has changed. Check the latest session status.');
            $this->render('account/therapy-checkout', compact('request', 'key'));
        } catch (\DomainException $error) {
            $this->flash($error->getMessage(), 'error');
            $this->redirect(self::ACCOUNT, 303);
        } catch (\Throwable) {
            $this->flash('Checkout is temporarily unavailable. Retry this request to recover the same order.', 'error');
            $this->redirect(self::ACCOUNT, 303);
        }
    }

    public function verify(string $id): void {
        $userId = $this->customerId();
        $this->validateCsrf();
        $request = $this->store->find('therapy_sessions', $id);
        if (!$request || $request['user_id'] !== $userId) $this->renderNotFound();
        try {
            if (($request['payment_provider'] ?? '') === 'cashfree') {
                $this->reconcileCashfree($request, $this->cashfreeConfig((new SecretService())->all(), $request['payment_mode'])[0]);
                $this->flash('Payment received. Your current session status is shown below.', 'success');
                $this->redirect(self::ACCOUNT, 303);
            }
            [$key, $secret] = $this->credentials((new SecretService())->all(), $request['payment_mode'] ?? '');
            $paymentId = is_string($_POST['razorpay_payment_id'] ?? null) ? $_POST['razorpay_payment_id'] : '';
            $signature = is_string($_POST['razorpay_signature'] ?? null) ? $_POST['razorpay_signature'] : '';
            $orderId = (string)($request['order_id'] ?? '');
            if (!preg_match('/^pay_[A-Za-z0-9]+$/D', $paymentId) || $orderId !== ($_POST['razorpay_order_id'] ?? '')
                || !(new PaymentService($secret))->verifySignature($orderId, $paymentId, $signature)) throw new \DomainException();
            if ($request['payment_status'] === 'paid' && ($request['payment_id'] ?? '') === $paymentId) {
                $this->flash('Payment already received. Your session status is shown below.', 'success');
                $this->redirect(self::ACCOUNT, 303);
            }
            $payment = (new RazorpayClient($key, $secret))->fetchPayment($paymentId);
            if (($payment['id'] ?? '') !== $paymentId) throw new \DomainException();
            $this->sessions->change($id, 'capture', ['payment'=>$payment]);
            $this->flash('Payment received. Your current session status is shown below.', 'success');
        } catch (\Throwable) {
            $this->flash('Payment is awaiting verification. If you were charged, return here for the updated status or contact the clinic before retrying.', 'warning');
        }
        $this->redirect(self::ACCOUNT, 303);
    }

    private function cashfreeConfig(array $secrets, string $mode): array {
        $config = require app_path('config/database.php');
        $site = CashfreeClient::siteOrigin($config['app_url'], $mode, $secrets['cashfree_test_origin'] ?? '');
        return [new CashfreeClient($mode, $secrets['cashfree_'.$mode.'_app_id'] ?? '', $secrets['cashfree_'.$mode.'_secret_key'] ?? ''), $site];
    }

    private function cashfreeCheckout(array $request, string $userId, array $secrets): void {
        $mode = CashfreeClient::checkoutMode($request, $secrets['cashfree_mode'] ?? 'test');
        [$client, $site] = $this->cashfreeConfig($secrets, $mode);
        $phone = empty($request['order_id']) ? CashfreeClient::phone(is_string($_POST['customer_phone'] ?? null) ? $_POST['customer_phone'] : '') : '';
        $id = $request['id'];
        $request = $this->sessions->change($id, 'start_order', [
            'user_id'=>$userId, 'mode'=>$mode,
            'shown_start'=>is_string($_POST['shown_start'] ?? null) ? $_POST['shown_start'] : '',
        ]);
        if (($request['payment_provider'] ?? '') !== 'cashfree' || $request['payment_mode'] !== $mode) {
            throw new \DomainException('The payment setup changed. Reopen checkout from your request.');
        }
        $order = $client->checkout($request, $phone, $site);
        $paymentSession = $order['session'];
        unset($order['session']);
        if (empty($request['order_id'])) $request = $this->sessions->change($id, 'attach_order', ['order'=>$order]);
        else $request = $this->store->find('therapy_sessions', $id);
        if (($request['status'] ?? '') !== 'approved' || $request['payment_status'] !== 'pending'
            || $request['order_id'] !== $order['id'] || $request['user_id'] !== $userId || $request['starts_at'] <= time()) {
            throw new \DomainException('The request has changed. Check the latest session status.');
        }
        $this->seoKey = 'account';
        $this->render('account/therapy-checkout', compact('request','paymentSession'));
    }

    public function cashfreeReturn(string $id): void {
        $userId = $this->customerId();
        $request = $this->store->find('therapy_sessions', $id);
        if (($request['user_id'] ?? '') !== $userId || ($request['payment_provider'] ?? '') !== 'cashfree') $this->renderNotFound();
        // Redirect parameters are untrusted. Only an authenticated POST or signed webhook can reconcile.
        if ($request['payment_status'] === 'pending') $this->flash('Check payment status before attempting another payment.');
        $this->redirect(self::ACCOUNT, 303);
    }

    private function reconcileCashfree(array $request, CashfreeClient $client, ?string $expectedId = null): void {
        if ($request['payment_status'] === 'paid' && ($expectedId === null || $expectedId === $request['payment_id'])) return;
        if ($request['payment_status'] !== 'pending') throw new \DomainException('Payment is not pending.');
        $payment = $client->verifiedPayment($request, $expectedId);
        $this->sessions->change($request['id'], 'capture', ['payment'=>$payment]);
    }

    public function cashfreeWebhook(string $mode): void {
        if (!in_array($mode, ['test','live'], true)) $this->jsonResponse(['error'=>'Unknown mode'],404);
        try {
            [$client] = $this->cashfreeConfig((new SecretService())->all(), $mode);
            $raw = (string)file_get_contents('php://input', false, null, 0, 262145);
            if (!$client->authentic($raw, $_SERVER['HTTP_X_WEBHOOK_TIMESTAMP'] ?? '', $_SERVER['HTTP_X_WEBHOOK_SIGNATURE'] ?? '')) {
                $this->jsonResponse(['error'=>'Invalid notification'],403);
            }
            $event = json_decode($raw, true, 64, JSON_BIGINT_AS_STRING);
            if (!is_string($event['type'] ?? null)) $this->jsonResponse(['error'=>'Invalid event'],400);
            if ($event['type'] !== 'PAYMENT_SUCCESS_WEBHOOK') $this->jsonResponse(['received'=>true]);
            $orderId = $event['data']['order']['order_id'] ?? '';
            $payment = $event['data']['payment'] ?? [];
            $paymentId = $payment['cf_payment_id'] ?? '';
            if (!is_string($orderId) || $orderId === '' || ($payment['payment_status'] ?? '') !== 'SUCCESS'
                || (!is_int($paymentId) && !is_string($paymentId)) || !preg_match('/^[1-9][0-9]{0,31}$/D', (string)$paymentId)) {
                $this->jsonResponse(['error'=>'Invalid payment'],422);
            }
            // An account can receive notifications for services outside this application.
            if (!preg_match('/^cf_[0-9a-f]{32}$/D', $orderId)) $this->jsonResponse(['received'=>true]);
            $rows = $this->store->query("SELECT id FROM therapy_sessions WHERE JSON_UNQUOTE(JSON_EXTRACT(_data, '$.order_id')) = ?
                AND JSON_UNQUOTE(JSON_EXTRACT(_data, '$.payment_mode')) = ?
                AND JSON_UNQUOTE(JSON_EXTRACT(_data, '$.payment_provider')) = 'cashfree' LIMIT 2", [$orderId, $mode]);
            if (count($rows) !== 1) throw new \DomainException();
            $request = $this->store->find('therapy_sessions', $rows[0]['id']);
            if (($request['order_id'] ?? '') !== $orderId || $request['payment_mode'] !== $mode
                || ($request['payment_provider'] ?? '') !== 'cashfree') throw new \DomainException();
            $this->reconcileCashfree($request, $client, (string)$paymentId);
        } catch (\DomainException) {
            $this->jsonResponse(['error'=>'Payment does not match the approved session'],409);
        } catch (\Throwable) {
            $this->jsonResponse(['error'=>'Retry notification later'],503);
        }
        $this->jsonResponse(['received'=>true]);
    }

    public function webhook(string $mode): void {
        if (!in_array($mode, ['test','live'], true)) $this->jsonResponse(['error'=>'Unknown mode'],404);
        $raw = (string)file_get_contents('php://input', false, null, 0, 262145);
        $secret = (new SecretService())->all()['therapy_webhook_' . $mode] ?? '';
        if (strlen($raw) > 262144 || $secret === '' || !hash_equals(hash_hmac('sha256', $raw, $secret), $_SERVER['HTTP_X_RAZORPAY_SIGNATURE'] ?? '')) {
            $this->jsonResponse(['error'=>'Invalid notification'],403);
        }
        $event = json_decode($raw, true);
        if (!is_array($event)) $this->jsonResponse(['error'=>'Invalid event'],400);
        if (($event['event'] ?? '') !== 'payment.captured') $this->jsonResponse(['received'=>true]);
        $payment = $event['payload']['payment']['entity'] ?? [];
        if (!is_array($payment) || !is_string($payment['order_id'] ?? null)) $this->jsonResponse(['error'=>'Missing order'],422);
        try {
            $rows = $this->store->query("SELECT id FROM therapy_sessions WHERE JSON_UNQUOTE(JSON_EXTRACT(_data, '$.order_id')) = ?
                AND JSON_UNQUOTE(JSON_EXTRACT(_data, '$.payment_mode')) = ? LIMIT 1", [$payment['order_id'], $mode]);
            // Other Razorpay orders (including shop purchases) can share the merchant account.
            $payment['provider'] = 'razorpay';
            if ($rows !== []) $this->sessions->change($rows[0]['id'], 'capture', ['payment'=>$payment]);
        } catch (\DomainException) {
            $this->jsonResponse(['error'=>'Payment does not match the approved session'],409);
        } catch (\Throwable) {
            $this->jsonResponse(['error'=>'Retry notification later'],503);
        }
        $this->jsonResponse(['received'=>true]);
    }

    private function team(): array {
        $team = ['clinic'=>'Clinic team'];
        foreach ((new ConsultantService($this->store))->all(true) as $consultant) {
            if (!empty($consultant['id']) && !empty($consultant['name'])) {
                $team['consultant_' . $consultant['id']] = $consultant['name'];
            }
        }
        return $team;
    }

    private function credentials(array $secrets, string $mode): array {
        $prefix = 'razorpay_' . $mode . '_key_';
        if (!in_array($mode, ['test','live'], true) || !str_starts_with((string)($secrets[$prefix . 'id'] ?? ''), 'rzp_' . $mode . '_') || empty($secrets[$prefix . 'secret'])) {
            throw new \DomainException('The clinic is still setting up session payments.');
        }
        return [$secrets[$prefix . 'id'], $secrets[$prefix . 'secret']];
    }

    private function customerId(): string {
        (new AuthService())->requireUser();
        $user = $_SESSION['user'];
        if (($user['role'] ?? '') !== 'customer' || empty($user['sub'])) $this->renderNotFound();
        return (string)$user['sub'];
    }
}
