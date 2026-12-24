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
        $modules = self::read(static fn() => (new SettingsService())->strictModules());
        $blog = $modules['blog'] ?? false;
        $bookings = self::read(static fn() => (new AppointmentService())->all());
        $enquiries = self::read(static fn() => (new ContactService())->all());
        $tickets = self::read(static fn() => (new SupportTicketService())->inbox());
        $drafts = $blog ? self::read(static fn() => (new AuditLogService())->blogDraftCount($start, $now)) : null;
        $pages = !empty($modules['campaigns']) ? self::read(static fn() => (new CampaignPageService())->published()) : [];
        $counts = self::read(static fn() => PageMetricsService::read(new DatabaseService(),$start,$now));
        $traffic = self::traffic($pages,$counts,$enquiries,$start,$now);
        return self::summarise($bookings, $enquiries, $tickets, $start, $now, $days)
            + compact('traffic', 'blog', 'drafts', 'days', 'start', 'now');
    }

    /** Never infer a campaign from a message or from a later appointment. */
    public static function traffic(?array $pages, ?array $rows, ?array $enquiries, int $start, int $now): array
    {
        $daily = [];
        for ($day=$start; $day<=$now; $day+=86400) $daily[gmdate('Ymd',$day)] = 0;
        $counts = $leads = [];
        foreach ($rows ?? [] as $row) {
            [$date,$key] = explode('-', $row['id'], 2);
            if (!isset($daily[$date])) continue;
            $daily[$date] += $row['views'];
            foreach (["views","clicks"] as $field) $counts[$key][$field] = ($counts[$key][$field] ?? 0) + $row[$field];
        }
        foreach ($enquiries ?? [] as $record) {
            $time = self::timestamp($record['created_at'] ?? null);
            if ($time === null || $time < $start || $time > $now) continue;
            $ref = !empty($record['campaign_id']) ? 'id:'.$record['campaign_id'] : 'slug:'.($record['campaign_slug'] ?? '');
            $leads[$ref] = ($leads[$ref] ?? 0) + 1;
        }
        $campaigns = $pages === null ? null : [];
        foreach ($pages ?? [] as $page) {
            if (($page['status'] ?? '') !== 'published') continue;
            $key = PageMetricsService::key('campaign:'.$page['id']);
            $campaigns[] = [
                'title'=>$page['title'], 'slug'=>$page['slug'],
                'views'=>$rows === null ? null : ($counts[$key]['views'] ?? 0),
                'clicks'=>$rows === null ? null : ($counts[$key]['clicks'] ?? 0),
                'enquiries'=>$enquiries === null ? null : ($leads['id:'.$page['id']] ?? 0) + ($leads['slug:'.$page['slug']] ?? 0),
            ];
        }
        if ($campaigns) usort($campaigns, static fn($a,$b)=>$b['views'] <=> $a['views'] ?: $b['enquiries'] <=> $a['enquiries'] ?: strcasecmp($a['title'],$b['title']));
        return ['daily'=>$rows === null ? null : $daily, 'campaigns'=>$campaigns];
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
