<?php
namespace App\Services;

use App\Integrations\Cashfree\CashfreeClient;

final class TherapySessionService {
    public const TRANSITIONS = [
        'requested' => ['requested','approved','cancelled'], 'approved' => ['approved','confirmed','cancelled'],
        'confirmed' => ['confirmed','completed','no_show','cancelled'],
        'cancelled' => ['cancelled'], 'no_show' => ['no_show'], 'completed' => ['completed'],
    ];

    public function __construct(private DatabaseService $store = new DatabaseService()) {}

    public static function fromIntake(array $contact): array {
        if (empty($contact['id']) || empty($contact['campaign_slug'])) {
            throw new \DomainException('Therapy request not found.');
        }
        return [
            'id' => $contact['id'], 'user_id' => (string)($contact['customer_id'] ?? ''),
            'campaign_title' => (string)($contact['campaign_title'] ?? $contact['campaign_slug']),
            'status' => 'requested', 'payment_status' => 'none', 'revision' => 0,
            'created_at' => date('Y-m-d H:i:s', is_numeric($contact['created_at'] ?? null)
                ? (int)$contact['created_at'] : (strtotime((string)($contact['created_at'] ?? '')) ?: time())),
        ];
    }

    /** The inbox includes campaign requests made before this workflow existed. */
    public function requests(?string $owner = null): array {
        if ($owner === '') return [];
        if ($owner === null) {
            $contacts = (new ContactService($this->store))->all();
            $sessions = $this->store->read('therapy_sessions');
        } else {
            $decode = static fn(array $row): array => json_decode($row['_data'], true, 512, JSON_THROW_ON_ERROR);
            $contacts = array_map($decode, $this->store->query(
                "SELECT _data FROM contact_submissions WHERE JSON_UNQUOTE(JSON_EXTRACT(_data,'$.customer_id')) = ?", [$owner]));
            $sessions = array_map($decode, $this->store->query('SELECT _data FROM therapy_sessions WHERE _owner = ?', [$owner]));
        }
        $records = [];
        $campaigns = [];
        foreach ($contacts as $contact) {
            if (!empty($contact['campaign_slug']) && ($owner === null || ($contact['customer_id'] ?? '') === $owner)) {
                $records[$contact['id']] = self::fromIntake($contact);
                $campaignId = $contact['campaign_id'] ?? '';
                if (is_string($campaignId) && $campaignId !== '' && CampaignPageService::paymentFee($contact) > 0) {
                    if (!array_key_exists($campaignId, $campaigns)) $campaigns[$campaignId] = $this->store->find('campaign_pages', $campaignId);
                    if (CampaignPageService::paymentAllowed($contact, $campaigns[$campaignId])) {
                        $records[$contact['id']]['eligible_fee'] = CampaignPageService::paymentFee($contact);
                    }
                }
                if ($owner === null) $records[$contact['id']]['contact_name'] = $contact['name'] ?? '';
            }
        }
        foreach ($sessions as $record) {
            if ($owner === null || ($record['user_id'] ?? '') === $owner) {
                $records[$record['id']] = $record + ($records[$record['id']] ?? []);
            }
        }
        usort($records, static fn($a, $b) => strcmp($b['created_at'], $a['created_at']));
        if ($owner !== null) {
            $columns = array_flip(['id','campaign_title','status','starts_at','ends_at','timezone','fee_paise','fee_description','payment_status','payment_provider','eligible_fee']);
            $records = array_map(static fn($r) => array_intersect_key($r, $columns) + [
                'receipt_available'=>self::paymentReceipt($r) !== null,
                'test_payment'=>($r['payment_mode'] ?? '') === 'test',
            ], $records);
        }
        return $records;
    }

    /** Read only the stored result of capture. Never infer a payment from a return URL or booking status. */
    public static function paymentReceipt(array $row): ?array {
        $fee = $row['fee_paise'] ?? null;
        $mode = $row['payment_mode'] ?? null;
        $provider = $row['payment_provider'] ?? 'razorpay';
        $payment = $row['payment_id'] ?? null;
        $order = $row['order_id'] ?? null;
        if (($row['payment_status'] ?? '') !== 'paid' || !is_int($fee) || $fee < 100 || $fee > 99999999
            || !is_string($row['id'] ?? null) || $row['id'] === '' || !is_string($row['user_id'] ?? null) || $row['user_id'] === ''
            || !in_array($mode, ['test','live'], true) || !is_string($payment) || !is_string($order)) return null;
        $valid = match ($provider) {
            'cashfree' => $order === CashfreeClient::orderId($row) && preg_match('/^[1-9][0-9]{0,31}$/D', $payment),
            'razorpay' => preg_match('/^order_[A-Za-z0-9]+$/D', $order) && preg_match('/^pay_[A-Za-z0-9]+$/D', $payment),
            default => false,
        };
        if (!$valid) return null;
        // Keep the service name, clinical answers, contact details and complete gateway IDs out of the document.
        $number = $provider === 'cashfree' ? $payment : substr($payment, 4);
        return [
            'provider'=>$provider === 'cashfree' ? 'Cashfree' : 'Razorpay',
            'test'=>$mode === 'test', 'fee_paise'=>$fee,
            'reference_suffix'=>strlen($number) > 4 ? substr($number, -4) : '',
        ];
    }

    public function change(string $id, string $action, array $values): array {
        return $this->store->updateTherapySession($id, $action, $values);
    }

    public static function timezone(): string {
        $tz = (new SettingsService())->public()['timezone'] ?? 'Asia/Kolkata';
        return in_array($tz, \DateTimeZone::listIdentifiers(), true) ? $tz : 'Asia/Kolkata';
    }

    public static function update(array $current, string $action, array $input, callable $available, int $now, int $eligibleFee = 0): array {
        $session = $current;
        switch ($action) {
            case 'triage':
                if ((string)$session['revision'] !== (string)($input['revision'] ?? '')) {
                    throw new \DomainException('This request changed. Reload it before saving.');
                }
                $session = self::triage($session, $input, $available, $now, $eligibleFee);
                break;
            case 'start_order':
                if (($input['user_id'] ?? '') === '' || $input['user_id'] !== $session['user_id']
                    || $session['status'] !== 'approved' || empty($session['fee_paise']) || $session['starts_at'] <= $now
                    || !in_array($session['payment_status'], ['offered','ordering','pending'], true)) {
                    throw new \DomainException('This request is not available for payment.');
                }
                $shownStart = (string)($input['shown_start'] ?? '');
                $acceptedStart = $session['checkout_start'] ?? $session['starts_at'];
                if (($shownStart !== '' && $shownStart !== (string)$session['starts_at'])
                    || ($shownStart === '' && $acceptedStart !== $session['starts_at'])) {
                    throw new \DomainException('The clinic has updated your proposed time. Review it before continuing.');
                }
                if ($session['payment_status'] !== 'offered') {
                    if ($acceptedStart === $session['starts_at']) return $session;
                    $session['checkout_start'] = $session['starts_at'];
                    break;
                }
                $session['checkout_start'] = $session['starts_at'];
                if (!in_array($input['mode'] ?? '', ['test','live'], true)) throw new \DomainException('Payment mode unavailable.');
                if ($eligibleFee < 100 || $eligibleFee !== $session['fee_paise']) {
                    throw new \DomainException('The programme payment offer has changed. Contact our team before continuing.');
                }
                $session['payment_provider'] = 'cashfree';
                $session['payment_status'] = 'ordering';
                $session['payment_mode'] = $input['mode'];
                break;
            case 'attach_order':
                $order = $input['order'] ?? [];
                if (($session['order_id'] ?? '') !== '' && $session['order_id'] === ($order['id'] ?? '')) return $session;
                $cashfree = ($session['payment_provider'] ?? 'razorpay') === 'cashfree';
                $validOrder = $cashfree
                    ? ($order['id'] ?? '') === CashfreeClient::orderId($session) && ($order['mode'] ?? '') === $session['payment_mode']
                    : preg_match('/^order_[A-Za-z0-9]+$/D', $order['id'] ?? '');
                if ($session['payment_status'] !== 'ordering' || $session['status'] !== 'approved' || !$validOrder
                    || ($order['provider'] ?? 'razorpay') !== ($session['payment_provider'] ?? 'razorpay')
                    || ($order['receipt'] ?? '') !== $session['id'] || ($order['currency'] ?? '') !== 'INR'
                    || ($order['amount'] ?? 0) !== $session['fee_paise']) throw new \DomainException('Order does not match the approved fee.');
                $session['order_id'] = $order['id'];
                $session['payment_status'] = 'pending';
                break;
            case 'capture':
                $payment = $input['payment'] ?? [];
                if (!self::matchesCapture($session, $payment)) throw new \DomainException('Captured payment does not match this request.');
                if ($session['payment_status'] === 'paid') {
                    if ($session['payment_id'] !== $payment['id']) throw new \DomainException('Another payment is already recorded.');
                    return $session;
                }
                if ($session['payment_status'] !== 'pending') throw new \DomainException('Payment is not pending.');
                $session['payment_status'] = 'paid';
                $session['payment_id'] = $payment['id'];
                $acceptedStart = $session['checkout_start'] ?? $session['starts_at'];
                if ($session['status'] === 'approved' && $acceptedStart === $session['starts_at']
                    && $session['starts_at'] > $now && $available($session)) {
                    $session['status'] = 'confirmed';
                }
                break;
            default: throw new \DomainException('Unknown therapy action.');
        }
        $session['revision']++;
        $session['updated_at'] = date('Y-m-d H:i:s', $now);
        return $session;
    }

    public static function matchesCapture(array $session, array $payment): bool {
        $provider = $session['payment_provider'] ?? 'razorpay';
        if (($payment['provider'] ?? 'razorpay') !== $provider) return false;
        $validId = match ($provider) {
            'cashfree' => ($payment['mode'] ?? '') === $session['payment_mode']
                && $session['order_id'] === CashfreeClient::orderId($session)
                && preg_match('/^[1-9][0-9]{0,31}$/D', $payment['id'] ?? ''),
            'razorpay' => preg_match('/^pay_[A-Za-z0-9]+$/D', $payment['id'] ?? ''),
            default => false,
        };
        return $validId && ($session['order_id'] ?? '') !== '' && ($payment['order_id'] ?? '') === $session['order_id']
            && ($payment['status'] ?? '') === 'captured' && ($payment['currency'] ?? '') === 'INR'
            && ($payment['amount'] ?? 0) === $session['fee_paise'];
    }

    /** Disabling new checkout does not waive an existing offer on a later note or schedule edit. */
    public static function triageFee(array $request, int $eligibleFee): int {
        return in_array($request['payment_status'], ['offered','ordering','pending','paid'], true)
            ? $request['fee_paise'] : $eligibleFee;
    }

    private static function triage(array $s, array $input, callable $available, int $now, int $eligibleFee = 0): array {
        $status = $input['status'] ?? '';
        if (!in_array($status, self::TRANSITIONS[$s['status']], true)) throw new \DomainException('Choose a valid next status.');
        $follow = $input['follow_up'] ?? '';
        if ($follow !== '' && !self::dateValue('Y-m-d', $follow, 'UTC')) throw new \DomainException('Enter a valid follow-up date.');
        $s['follow_up'] = $follow;
        $previousAssignee = $s['assignee_id'] ?? 'clinic';
        $s['assignee_id'] = self::textValue($input, 'assignee_id', 80);
        $s['assigned_to'] = self::textValue($input, 'assigned_to', 150);
        $note = self::textValue($input, 'note', 1000);
        if ($note !== '') $s['notes'][] = ['text'=>$note,'actor'=>self::textValue($input,'actor',160),'at'=>date('c', $now)];
        if ($status === 'approved' || $status === 'confirmed') {
            $tz = $input['timezone'];
            $start = self::dateValue('Y-m-d\TH:i', $input['start'] ?? '', $tz);
            $duration = filter_var($input['duration'] ?? '', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>1440]]);
            if (!$start || !$duration || $s['assignee_id'] === '' || $s['assigned_to'] === '') throw new \DomainException('Choose an assignee, a start time and a duration of 1–1440 minutes.');
            if ($start->getTimestamp() <= $now && ($s['starts_at'] ?? 0) !== $start->getTimestamp()) throw new \DomainException('Choose a future session time.');
            if (in_array($s['payment_status'], ['ordering','pending'], true)
                && ($previousAssignee !== $s['assignee_id'] || $start->getTimestamp() !== $s['starts_at'] || $duration * 60 !== $s['ends_at'] - $s['starts_at'])) {
                if ($s['starts_at'] > $now || $start->getTimestamp() <= $now) {
                    throw new \DomainException('Checkout is open. You can propose a new future time after the original start passes.');
                }
                // A capture from an abandoned checkout pays the fee, but only a customer who
                // has seen the replacement time can confirm it automatically. Covers older rows too.
                $s['checkout_start'] ??= $s['starts_at'];
            }
            if ($status === 'confirmed' && $s['status'] !== 'confirmed' && $start->getTimestamp() <= $now) {
                throw new \DomainException('Choose a future time for confirmation.');
            }
            $s['timezone'] = $tz;
            $s['starts_at'] = $start->getTimestamp();
            $s['ends_at'] = $s['starts_at'] + 60 * $duration;
            $rupees = trim((string)($input['fee'] ?? ''));
            if (!preg_match('/^(\d{1,6})(?:\.(\d{1,2}))?$/D', $rupees, $parts)) throw new \DomainException('Enter a fee in rupees, including zero for a free session.');
            $fee = 100*(int)$parts[1] + (int)str_pad($parts[2] ?? '', 2, '0');
            $description = self::textValue($input, 'fee_description', 180);
            if ($fee && (empty($s['user_id']) || $description === '' || $fee < 100)) throw new \DomainException('Paid sessions require a signed-in customer request, a fee description and at least INR 1.');
            if (in_array($s['payment_status'], ['ordering','pending','paid'], true)) {
                if ($fee !== $s['fee_paise'] || $description !== $s['fee_description']) throw new \DomainException('The fee and description are locked after checkout starts.');
            } else {
                if ($fee !== self::triageFee($s, $eligibleFee)) throw new \DomainException('Use the programme fee shown for this request. Reload if the payment policy changed.');
                $s['fee_paise'] = $fee;
                $s['fee_description'] = $description;
                $s['payment_status'] = $fee ? 'offered' : 'none';
            }
            if ($status === 'confirmed') {
                if ($fee && $s['payment_status'] !== 'paid') throw new \DomainException('A captured payment is required for confirmation.');
                if (!$available($s)) throw new \DomainException('That time overlaps a confirmed clinic session.');
            }
        }
        if (in_array($status, ['completed','no_show'], true) && ($s['starts_at'] ?? 0) > $now) throw new \DomainException('The session has not started.');
        $s['status'] = $status;
        return $s;
    }

    private static function textValue(array $input, string $key, int $limit): string {
        $value = trim((string)($input[$key] ?? ''));
        if (mb_strlen($value) > $limit) throw new \DomainException('The ' . str_replace('_',' ', $key) . ' is too long.');
        return $value;
    }

    private static function dateValue(string $format, string $value, string $zone): ?\DateTimeImmutable {
        $date = \DateTimeImmutable::createFromFormat('!' . $format, $value, new \DateTimeZone($zone));
        return $date && $date->format($format) === $value ? $date : null;
    }
}
