<?php
declare(strict_types=1);
namespace App\Services;

/** First-party daily counters. Only a rendered page can issue a short-lived event ticket. */
final class PageMetricsService
{
    public static function key(string $page): string
    {
        return substr(hash('sha256', $page), 0, 24);
    }

    public static function issue(array &$session, string $view, ?array $campaign, int $now): string
    {
        if (!empty($session['user'])) return '';
        $page = match ($view) {
            'public/home','public/about','public/campaigns','public/blog','public/blog-post' => $view,
            'public/campaign' => ($campaign['status'] ?? '') === 'published' && !empty($campaign['id'])
                ? 'campaign:'.$campaign['id'] : '',
            default => '',
        };
        if ($page === '') return '';
        $ticket = bin2hex(random_bytes(16));
        $session['audience'] = array_slice($session['audience'] ?? [], -19, null, true);
        $session['audience'][$ticket] = ['key'=>self::key($page), 'expires'=>$now+1800];
        return $ticket;
    }

    public static function consume(array &$session, array $input, int $now): ?array
    {
        $ticket = $input['ticket'] ?? null;
        $event = $input['event'] ?? null;
        if (!empty($session['user']) || ($input['consent'] ?? '') !== '1' || !is_string($ticket)
            || !in_array($event,['views','clicks'],true) || ($session['audience'][$ticket]['expires'] ?? 0) <= $now
            || isset($session['audience'][$ticket][$event])) return null;
        $session['audience'][$ticket][$event] = true;
        return [gmdate('Ymd',$now).'-'.$session['audience'][$ticket]['key'], $event];
    }

    public static function increment(DatabaseService $db, string $id, string $event): void
    {
        for ($attempt=0; $attempt<4; $attempt++) {
            $row = $db->find('page_metrics',$id);
            $revision = $row === null ? 'absent' : ResourceService::revision($row);
            $row ??= ['id'=>$id,'views'=>0,'clicks'=>0];
            $row[$event]++;
            try {
                $db->upsertIfRevision('page_metrics',$row,$revision);
                return;
            } catch (\DomainException $error) {
                if ($attempt === 3) throw $error;
            }
        }
    }

    public static function read(DatabaseService $db, int $start, int $now): array
    {
        $rows = $db->query('SELECT id, _data FROM page_metrics WHERE id >= ? AND id < ?',
            [gmdate('Ymd',$start), gmdate('Ymd',$now+86400)]);
        return array_map(static function ($row) {
            if (!preg_match('/^[0-9]{8}-[a-f0-9]{24}$/D', $row['id'] ?? '')) throw new \UnexpectedValueException();
            $data = json_decode($row['_data'], true, 8, JSON_THROW_ON_ERROR);
            foreach (['views','clicks'] as $field) {
                if (!is_int($data[$field] ?? null) || $data[$field]<0) throw new \UnexpectedValueException();
            }
            return ['id'=>$row['id']] + $data;
        }, $rows);
    }
}
