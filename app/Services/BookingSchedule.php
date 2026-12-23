<?php
declare(strict_types=1);
namespace App\Services;

/** One shared consultation calendar. Dates and window times are local to the clinic. */
final class BookingSchedule
{
    public const DAYS = [1=>'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
    public const LIMITS = [
        'interval_minutes'=>['Start interval (minutes)', 5, 240],
        'hold_minutes'=>['Slot hold (minutes)', 3, 30],
        'notice_minutes'=>['Minimum notice (minutes)', 0, 43200],
        'horizon_days'=>['Days shown, including today', 1, 120],
    ];

    public static function fromSettings(array $settings): array
    {
        if (array_key_exists('booking_schedule', $settings)) {
            if (!is_array($settings['booking_schedule'])) throw new \DomainException('Check the saved booking schedule.');
            return self::normalize($settings['booking_schedule']);
        }
        $day = [['start'=>'09:00', 'end'=>'12:30'], ['start'=>'13:30', 'end'=>'18:00']];
        return [
            'enabled'=>false, 'verification'=>'none', 'timezone'=>'Asia/Kolkata', 'modes'=>['clinic','online'],
            'interval_minutes'=>30, 'hold_minutes'=>10, 'notice_minutes'=>0, 'horizon_days'=>60,
            'focus'=>[], 'windows'=>array_fill(1, 6, $day) + [7=>[]], 'closures'=>[],
        ];
    }

    /** Validate both submitted values and the stored document before exposing availability. */
    public static function normalize(array $input): array
    {
        $enabled = $input['enabled'] ?? null;
        if (!in_array($enabled, [true,false,'0','1'], true)) throw new \InvalidArgumentException('Choose whether to accept bookings.');
        $zone = $input['timezone'] ?? '';
        if (!in_array($zone, \DateTimeZone::listIdentifiers(), true)) throw new \InvalidArgumentException('Choose a clinic time zone.');
        $modes = $input['modes'] ?? [];
        if (!is_array($modes) || !array_is_list($modes) || count($modes)>2
            || array_filter($modes, static fn($mode) => !in_array($mode, ['clinic','online'], true))
            || count(array_unique($modes)) !== count($modes) || ($enabled && !$modes)) {
            throw new \InvalidArgumentException('Select at least one appointment mode to accept bookings.');
        }
        $verification = array_key_exists('verification',$input) ? $input['verification'] : 'none';
        if (!in_array($verification,['none','email','sms','whatsapp'],true)) throw new \InvalidArgumentException('Choose a supported verification method.');
        $schedule = ['enabled'=>(bool)$enabled, 'verification'=>$verification, 'timezone'=>$zone, 'modes'=>$modes];
        foreach (self::LIMITS as $field=>[$label, $min, $max]) {
            $value = $input[$field] ?? null;
            if ((!is_string($value) && !is_int($value)) || !preg_match('/^\d{1,5}$/D',(string)$value) || (int)$value<$min || (int)$value>$max) {
                throw new \InvalidArgumentException("$label must be between $min and $max.");
            }
            $schedule[$field] = (int)$value;
        }
        $windows = $input['windows'] ?? null;
        if (!is_array($windows) || count($windows)!==7) throw new \InvalidArgumentException('Check all seven days of the week.');
        foreach (self::DAYS as $day=>$label) {
            $pairs = $windows[$day] ?? null;
            if (!is_array($pairs) || !array_is_list($pairs) || count($pairs)>2) throw new \InvalidArgumentException("Check $label hours.");
            $schedule['windows'][$day] = [];
            $last = '';
            foreach ($pairs as $pair) {
                $start = $pair['start'] ?? null;
                $end = $pair['end'] ?? null;
                if ($start==='' && $end==='') continue;
                foreach ([$start,$end] as $time) {
                    if (!is_string($time) || !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D',$time)) {
                        throw new \InvalidArgumentException("Enter both times for $label or leave the pair blank.");
                    }
                }
                if ($start >= $end || $start < $last) throw new \InvalidArgumentException("Check $label hours. Times must be in order and cannot overlap.");
                $schedule['windows'][$day][] = ['start'=>$start, 'end'=>$end];
                $last = $end;
            }
        }
        if ($enabled && !array_filter($schedule['windows'])) throw new \InvalidArgumentException('Add opening hours to accept bookings.');
        $dates = $input['closures'] ?? null;
        if (is_string($dates)) $dates = preg_split('/[\s,]+/', $dates, -1, PREG_SPLIT_NO_EMPTY);
        if (!is_array($dates) || !array_is_list($dates) || count($dates)>365) throw new \InvalidArgumentException('Enter up to 365 closed dates.');
        foreach ($dates as $date) {
            if (!is_string($date) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$date,$match)
                || !checkdate((int)$match[2],(int)$match[3],(int)$match[1])) {
                throw new \InvalidArgumentException('Enter valid closed dates as YYYY-MM-DD.');
            }
        }
        $schedule['closures'] = array_values(array_unique($dates));
        sort($schedule['closures']);
        $focus = $input['focus'] ?? [];
        if (is_array($focus) && array_is_list($focus) && count(array_filter($focus,'is_string'))===count($focus)) $focus=implode("\n",$focus);
        $schedule['focus']=ConsultationFeeService::lines($focus);
        foreach ($schedule['focus'] as $label) if (mb_strlen($label)>56) throw new \InvalidArgumentException('Keep each focus area within 56 characters.');
        return $schedule;
    }

    /**
     * Return available local starts grouped by date. The maximum session duration
     * must fit within one opening window. Busy intervals use UTC epoch seconds.
     */
    public static function slots(array $schedule, array $fee, array $busy, int $now): array
    {
        if (!$schedule['enabled'] || !($fee['bookable'] ?? true) || ($fee['status'] ?? 'published')!=='published') return [];
        $zone = new \DateTimeZone($schedule['timezone']);
        $today = (new \DateTimeImmutable('@'.$now))->setTimezone($zone)->setTime(0,0);
        $earliest = $now + $schedule['notice_minutes']*60;
        $duration = $fee['max_minutes']*60;
        $slots = [];
        // Both starts and busy intervals are chronological, so discard elapsed intervals once.
        usort($busy, static fn($a,$b) => $a['start'] <=> $b['start']);
        $cursor = 0;
        for ($n=0; $n<$schedule['horizon_days']; $n++) {
            $day = $today->modify("+$n days");
            $date = $day->format('Y-m-d');
            if (in_array($date,$schedule['closures'],true)) continue;
            foreach ($schedule['windows'][(int)$day->format('N')] as $window) {
                $open = new \DateTimeImmutable($date.' '.$window['start'], $zone);
                $close = new \DateTimeImmutable($date.' '.$window['end'], $zone);
                if ($open->format('H:i')!==$window['start'] || $close->format('H:i')!==$window['end']) continue;
                for ($start=$open->getTimestamp(); $start+$duration<=$close->getTimestamp(); $start+=$schedule['interval_minutes']*60) {
                    if ($start <= $now || $start < $earliest) continue;
                    while (isset($busy[$cursor]) && $busy[$cursor]['end'] <= $start) $cursor++;
                    if (isset($busy[$cursor]) && $busy[$cursor]['start'] < $start+$duration) continue;
                    $clock = $day->setTimestamp($start)->format('H:i');
                    // Only offer a local clock value if it round-trips across daylight-saving changes.
                    if ((new \DateTimeImmutable("$date $clock", $zone))->getTimestamp() === $start) $slots[$date][] = $clock;
                }
            }
        }
        return $slots;
    }
}
