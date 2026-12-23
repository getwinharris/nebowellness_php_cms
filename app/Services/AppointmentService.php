<?php
declare(strict_types=1);
namespace App\Services;

use App\Integrations\Cashfree\CashfreeClient;

final class AppointmentService {
    public function __construct(private DatabaseService $store = new DatabaseService()) {}

    public function all(): array {
        $items=[];
        foreach ($this->store->read('appointments') as $row) {
            if (isset($row['booking_owner'])) {
                if (in_array($row['status'], ['held','cancelled'], true)) continue;
                if ($row['status']==='payment_pending' && $row['expires']<=time()) $row['status']='payment_expired';
            }
            $items[]=$row;
        }
        return $items;
    }

    public static function busy(array $rows, int $now, string $except = ''): array {
        $busy = [];
        foreach ($rows as $row) {
            if (!isset($row['start'], $row['end']) || $row['id'] === $except || $row['end'] <= $now) continue;
            if ($row['status'] === 'confirmed' ||
                (in_array($row['status'], ['held','payment_pending'], true) && $row['expires'] > $now)) {
                $busy[] = ['start'=>$row['start'], 'end'=>$row['end']];
            }
        }
        return $busy;
    }

    /** Use the same published schedule and service selection for every booking link. */
    public static function publicLinks(array $settings): array {
        if (!empty($settings['booking_schedule']['enabled'])) {
            try {
                $schedule = BookingSchedule::fromSettings($settings);
                if ($schedule['enabled']) {
                    return ['services'=>array_column(self::catalogue($settings)['fees'], 'id'), 'focus'=>$schedule['focus']];
                }
            } catch (\Throwable) { error_log('Appointment links unavailable.'); }
        }
        return ['services'=>[], 'focus'=>[]];
    }

    public static function catalogue(array $settings): array {
        $catalogue = ConsultationFeeService::fromSettings($settings);
        $catalogue['fees'] = array_values(array_filter($catalogue['fees'], static fn($fee) => $fee['bookable']));
        return $catalogue;
    }

    public static function fee(array $settings, string $id): array {
        foreach (self::catalogue($settings)['fees'] as $fee) if ($fee['id'] === $id) return $fee;
        throw new \DomainException('This consultation is unavailable. Please choose another.');
    }

    public static function revision(array $fee, array $schedule): string {
        return hash('sha256', json_encode([$fee, $schedule], JSON_THROW_ON_ERROR));
    }

    public static function details(array $input, array $schedule): array {
        $name = trim((string)($input['name'] ?? ''));
        $email = strtolower(trim((string)($input['email'] ?? '')));
        $phone = preg_replace('/[ ()-]/', '', (string)($input['phone'] ?? ''));
        $mode = $input['visit_mode'] ?? '';
        if ($name === '' || mb_strlen($name) > 100 || preg_match('/[\x00-\x1f\x7f]/', $name)) throw new \InvalidArgumentException('Enter your full name.');
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email)>254) throw new \InvalidArgumentException('Enter a valid email address.');
        if (!preg_match('/^\+?[0-9]{10,15}$/D', $phone)) throw new \InvalidArgumentException('Enter a valid mobile number including the area code.');
        if (!in_array($mode, $schedule['modes'], true)) throw new \InvalidArgumentException('Choose an available consultation mode.');
        if (($input['consent'] ?? '') !== '1') throw new \InvalidArgumentException('Please acknowledge the consultation terms.');
        return ['name'=>$name, 'customer_email'=>$email, 'phone'=>$phone, 'visit_mode'=>$mode, 'consent_at'=>date('c')];
    }

    /** A guest appointment has a random, per-booking gateway customer ID. */
    public static function cashfreeSession(array $row): array {
        $payment = $row['payment'] ?? [];
        if (empty($row['payment_enabled']) || ($payment['provider'] ?? '') !== 'cashfree'
            || !in_array($payment['mode'] ?? '', ['test','live'], true)
            || $row['currency'] !== 'INR' || $row['fee_minor'] < 100 || $row['fee_minor'] > 99999999
            || ($payment['order_id'] ?? '') !== CashfreeClient::orderId(['id'=>$row['id'],'user_id'=>$row['id']])) {
            throw new \DomainException('Invalid consultation payment.');
        }
        return ['id'=>$row['id'],'user_id'=>$row['id'],'payment_provider'=>'cashfree','payment_mode'=>$payment['mode'],
            'order_id'=>$payment['order_id'],'fee_paise'=>$row['fee_minor'],'booking_expires'=>$row['expires']];
    }

    /** Executed inside DatabaseService's scheduling transaction, including over remoteDB. */
    public static function transition(array $settings, array $rows, string $action, array $data, int $now): array {
        $id = $data['id'];
        $owner = $data['owner'] ?? '';
        $row = array_column($rows, null, 'id')[$id] ?? null;
        if ($action === 'capture') {
            if (!$row) throw new \DomainException('Unknown transaction.');
            $session = self::cashfreeSession($row);
            $payment = $data['payment'] ?? [];
            $expected = ['provider'=>'cashfree','mode'=>$session['payment_mode'],'order_id'=>$session['order_id'],
                'amount'=>$session['fee_paise'],'currency'=>'INR','status'=>'captured'];
            foreach ($expected as $key=>$value) {
                if (($payment[$key] ?? null) !== $value) throw new \DomainException('Payment does not match the reservation.');
            }
            if (!is_string($payment['id'] ?? null) || !preg_match('/^[1-9][0-9]{0,31}$/D',$payment['id'])) {
                throw new \DomainException('Missing payment reference.');
            }
            if (in_array($row['status'], ['confirmed','payment_review'], true) && ($row['payment']['id'] ?? '') === $payment['id']) return $row;
            if ($row['status'] !== 'payment_pending') throw new \DomainException('Unexpected payment state.');
            $row['payment'] = $expected + ['id'=>$payment['id'],'captured_at'=>date('c',$now)];
            $row['status'] = $row['expires'] > $now ? 'confirmed' : 'payment_review';
            if ($row['status'] === 'confirmed') $row['confirmed_at'] = date('c',$now);
            return $row;
        }
        if ($owner === '' || ($row && !hash_equals((string)($row['booking_owner'] ?? ''), $owner))) throw new \DomainException('This reservation is unavailable.');
        if ($action === 'attach_order' && $row && $row['status'] === 'payment_pending'
            && $row['expires'] > $now && self::cashfreeSession($row)['order_id'] === $data['order_id']) {
            $row['payment']['created'] = true;
            return $row;
        }
        if ($action === 'release' && $row && $row['status'] === 'held') return array_replace($row, ['status'=>'cancelled']);
        if ($action === 'intake' && $row && $row['status'] === 'confirmed' && hash_equals($row['customer_email'], $data['email'])) {
            return array_replace($row, ['intake'=>$data['intake']]);
        }
        if (!in_array($action, ['hold','confirm'], true)) throw new \DomainException('This reservation cannot be changed.');
        if ($row && $action === 'confirm' && in_array($row['status'], ['confirmed','payment_pending'], true)) return $row;
        if ($action === 'hold' && $row) throw new \DomainException('Please select another time.');
        if ($action === 'confirm' && (!$row || $row['status'] !== 'held' || $row['expires'] <= $now)) throw new \DomainException('Your hold expired. Please choose another time.');
        $schedule = BookingSchedule::fromSettings($settings);
        if (!$schedule['enabled']) throw new \DomainException('Online scheduling is unavailable.');
        $fee = self::fee($settings, $row['service_id'] ?? $data['service_id']);
        $revision = self::revision($fee, $schedule);
        if (!hash_equals($revision, $row['booking_revision'] ?? $data['revision'] ?? '')) throw new \DomainException('The consultation changed. Reload and check the fee and times.');
        if ($action === 'hold') {
            $date = $data['date'];
            $time = $data['time'];
            $slots = BookingSchedule::slots($schedule, $fee, self::busy($rows,$now), $now);
            if (!in_array($time, $slots[$date] ?? [], true)) throw new \DomainException('This time is no longer available. Choose a different slot.');
            foreach ($rows as $other) {
                if (($other['booking_owner'] ?? '') === $owner && in_array($other['status'],['held','payment_pending'], true) && $other['expires'] > $now) {
                    throw new \DomainException('You already have a reservation in progress. Resume it or wait for it to expire.');
                }
            }
            $start = (new \DateTimeImmutable("$date $time", new \DateTimeZone($schedule['timezone'])))->getTimestamp();
            return ['id'=>$id,'booking_owner'=>$owner,'booking_revision'=>$revision,'status'=>'held','mode'=>'booking',
                'service_id'=>$fee['id'],'service_title'=>$fee['title'],'start'=>$start,'end'=>$start+$fee['max_minutes']*60,
                'preferred_date'=>$date,'preferred_time'=>$time,'timezone'=>$schedule['timezone'],
                'fee_minor'=>$fee['amount_minor'],'currency'=>$fee['currency'],'payment_enabled'=>$fee['payment_enabled'],
                'created_at'=>date('c',$now),'expires'=>min($start,$now+60*$schedule['hold_minutes'])];
        }
        if (($data['verification_channel'] ?? 'none') !== $schedule['verification']) {
            throw new \DomainException('Please verify your contact details before confirming.');
        }
        $row['verification_channel'] = $schedule['verification'];
        $row = array_replace($row, self::details($data['details'], $schedule));
        if ($row['payment_enabled']) {
            $row['status'] = 'payment_pending';
            CashfreeClient::phone($row['phone']);
            $row['payment'] = ['provider'=>'cashfree','mode'=>$data['payment_mode'] ?? '',
                'order_id'=>CashfreeClient::orderId(['id'=>$id,'user_id'=>$id])];
            self::cashfreeSession($row);
        } else {
            $row['status'] = 'confirmed';
            $row['confirmed_at'] = date('c',$now);
        }
        return $row;
    }

    public function change(string $action, array $data): array {
        $result = $this->store->changeBooking($action, $data);
        $row = $result['record'];
        if (!empty($result['new_confirmation'])) {
            try {
                $mail = new MailQueueService($this->store);
                $summary = e($row['service_title'].' · '.$row['preferred_date'].' '.$row['preferred_time'].' '.$row['timezone'].' · '.$row['visit_mode']);
                $message = '<p>Appointment confirmed</p><p>'.$summary.'</p><p>Reference '.e($row['id']).'</p>';
                $patientMessage = $message . '<p>Sign in with your booking email to share information for this visit.</p>'
                    . MailQueueService::button('Complete private intake',SeoService::publicUrl('/account/intake?visit='.$row['id']));
                $mail->enqueue('appointment_confirmed', $row['customer_email'], 'Your appointment is confirmed', $patientMessage, null, ['idempotency_key'=>$row['id']]);
                $mail->notifyAdmin('New appointment', $message);
            } catch (\Throwable) { error_log('Appointment notification could not be queued.'); }
        }
        return $row;
    }
}
