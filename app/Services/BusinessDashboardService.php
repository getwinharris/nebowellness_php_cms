<?php
declare(strict_types=1);
namespace App\Services;

/** Owner-only projections. No contact details, ticket content or trace payloads leave this service. */
final class BusinessDashboardService
{
    public function overview(int $days, int $now): array
    {
        $days = $days === 30 ? 30 : 7;
        $start = $now - $now % 86400 - ($days - 1) * 86400;
        $blog = self::read(static fn() => (new SettingsService())->strictModules()['blog']) ?? false;
        $bookings = self::read(static fn() => (new AppointmentService())->all());
        $enquiries = self::read(static fn() => (new ContactService())->all());
        $tickets = self::read(static fn() => (new SupportTicketService())->inbox());
        $drafts = $blog ? self::read(static fn() => (new AuditLogService())->blogDraftCount($start, $now)) : null;
        return self::summarise($bookings, $enquiries, $tickets, $start, $now, $days)
            + compact('blog', 'drafts', 'days', 'start', 'now');
    }

    private static function read(callable $read): mixed
    {
        try { return $read(); }
        catch (\Throwable) { return null; }
    }

    private static function timestamp(mixed $value): ?int
    {
        if (is_int($value) || (is_string($value) && ctype_digit($value))) return (int)$value;
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}:\d{2}/', $value)) return null;
        return strtotime($value) ?: null;
    }

    /** Null means a failed source. A successful read with no matching rows is zero. */
    public static function summarise(?array $bookings, ?array $enquiries, ?array $tickets, int $start, int $now, int $days): array
    {
        $metrics = [];
        $queue = [
            'reviews' => $bookings === null ? null : 0,
            'new' => $enquiries === null ? null : 0,
            'open' => $tickets === null ? null : 0,
        ];
        $chat = $tickets === null ? null : 0;
        $recent = [];
        foreach (compact('bookings', 'enquiries', 'tickets') as $key => $rows) {
            if ($rows === null) {
                $metrics[$key] = null;
                continue;
            }
            $current = $previous = 0;
            foreach ($rows as $row) {
                $status = $row['status'] ?? null;
                $date = self::timestamp($row['created_at'] ?? null);
                if ($key === 'bookings') {
                    if (!isset($row['booking_owner'])) continue;
                    if ($status === 'payment_review') $queue['reviews']++;
                    if ($status !== 'confirmed') continue;
                    $date = self::timestamp($row['confirmed_at'] ?? null);
                } elseif ($key === 'enquiries' && ($status ?? 'new') === 'new') {
                    $queue['new']++;
                } elseif ($key === 'tickets' && ($status ?? 'open') === 'open') {
                    $queue['open']++;
                }
                if ($date === null || $date > $now || $date < $start - $days * 86400) continue;
                if ($date < $start) {
                    $previous++;
                    continue;
                }
                $current++;
                if ($key === 'tickets' && ($row['context'] ?? '') === 'support chat') $chat++;
                if ($key === 'bookings') {
                    $recent[] = ['confirmed' => $date, 'start' => self::timestamp($row['start'] ?? null)];
                }
            }
            $metrics[$key] = compact('current', 'previous');
        }
        usort($recent, static fn($a, $b) => $b['confirmed'] <=> $a['confirmed']);
        $recent = array_slice($recent, 0, 5);
        return compact('metrics', 'queue', 'chat', 'recent');
    }
}
