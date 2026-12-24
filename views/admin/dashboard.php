<?php
$days = $business['days'];
$cards = [
    'bookings' => ['Confirmed bookings', '/admin/appointments', 'M4 5h16v16H4zM8 3v4m8-4v4M4 10h16m-11 5 2 2 4-4'],
    'enquiries' => ['Enquiries', '/admin/contact-submissions', 'M3 5h18v14H3zM3 6l9 7 9-7'],
    'tickets' => ['Support tickets', '/admin/support-tickets', 'M3 4h18v13H9l-6 4zM7 9h10m-10 4h6'],
];
$followUp = [
    'new' => ['Unread enquiries', '/admin/contact-submissions'],
    'open' => ['Open support tickets', '/admin/support-tickets?status=open'],
    'reviews' => ['Payments to review', '/admin/appointments'],
];
$traffic = $business['traffic'] ?? [];
$daily = $traffic['daily'] ?? null;
$total = $daily === null ? null : array_sum($daily);
$useLocal = $daily !== null && in_array($views['state'], ['setup','access','unavailable','empty'], true);
$viewHref = $useLocal ? '#traffic' : match ($views['state']) {
    'setup','access' => '/admin/integrations#google-reporting',
    'deferred','unavailable' => '/admin?days='.$days.'&views=1',
    default => '/admin/search-performance#report-analytics',
};
$number = static fn(?int $value): string => $value === null ? 'Unavailable' : number_format($value);
?>
<div class="business-dashboard">
    <header class="dashboard-heading">
        <div>
            <h2>Business overview</h2>
            <p><?= e(gmdate('M j', $business['start'])) ?> – <?= e(gmdate('M j, Y', $business['now'])) ?> UTC · Includes today</p>
        </div>
        <nav class="business-period" aria-label="Business reporting period">
            <?php foreach ([7,30] as $period): ?>
                <a href="/admin?days=<?= $period ?>"<?= $days === $period ? ' aria-current="true"' : '' ?>><?= $period ?> days</a>
            <?php endforeach; ?>
        </nav>
    </header>
    <div class="business-metrics">
        <?php foreach ($cards as $key => [$label, $href, $path]):
            $metric = $business['metrics'][$key];
            $difference = $metric === null ? null : $metric['current'] - $metric['previous'];
        ?>
            <a href="<?= e($href) ?>">
                <span><svg aria-hidden="true" viewBox="0 0 24 24"><path d="<?= e($path) ?>"/></svg><?= e($label) ?></span>
                <strong><?= $metric === null ? '—' : e(number_format($metric['current'])) ?></strong>
                <small><?= $difference === null ? 'Unavailable' : e(($difference > 0 ? '+' : '').number_format($difference).' vs prior '.$days.' days') ?></small>
            </a>
        <?php endforeach; ?>
        <a href="<?= e($viewHref) ?>"<?= $views['state'] === 'deferred' ? ' data-dashboard-views aria-live="polite"' : '' ?>>
            <span><svg aria-hidden="true" viewBox="0 0 24 24"><path d="M2 12q10-16 20 0-10 16-20 0Z"/><circle cx="12" cy="12" r="3"/></svg>Site views</span>
            <strong<?= $total !== null ? ' data-local-total="'.e($number($total)).'"' : '' ?>><?= e($useLocal ? $number($total) : $views['value']) ?></strong>
            <small><?= e($useLocal ? 'Opted-in site views' : $views['note']) ?></small>
        </a>
    </div>
    <div class="business-columns" id="traffic">
        <section class="business-panel" aria-labelledby="page-insights">
            <h2 id="page-insights">Site traffic</h2>
            <p>Opted-in views on this site · <?= $days ?> days</p>
            <?php if ($daily === null): ?>
                <p>Site counts are unavailable.</p>
            <?php elseif (!$total): ?>
                <p>No opted-in views recorded for these dates. Counting begins when visitors allow it.</p>
            <?php else: ?>
                <strong class="traffic-total"><?= e($number($total)) ?> views</strong>
                <figure class="traffic-chart">
                    <div aria-hidden="true">
                    <?php foreach ($daily as $date=>$count): ?>
                        <svg viewBox="0 0 10 100" preserveAspectRatio="none"><title><?= e(gmdate('M j',strtotime($date.' UTC')).' · '.$count) ?></title><rect x="0" y="<?= 100-round(100*$count/max($daily),2) ?>" width="10" height="<?= round(100*$count/max($daily),2) ?>"/></svg>
                    <?php endforeach; ?>
                    </div>
                    <figcaption><span><?= gmdate('M j',$business['start']) ?></span><span><?= gmdate('M j',$business['now']) ?></span></figcaption>
                </figure>
                <details><summary>Daily views</summary>
                    <?php foreach ($daily as $date=>$count): ?><div class="business-row"><?= e(gmdate('M j',strtotime($date.' UTC'))) ?><strong><?= e($number($count)) ?></strong></div><?php endforeach; ?>
                </details>
            <?php endif; ?>
            <p>Includes Home, About, journal and services. Excludes signed-in visits and booking pages.</p>
        </section>
        <section class="business-panel" aria-labelledby="ga-title">
            <h2 id="ga-title">Google Analytics</h2>
            <p data-ga-status aria-live="polite"><?= e($views['note']) ?></p>
            <dl class="ga-totals">
            <?php foreach (['Views','Active users','Sessions'] as $label): ?>
                <div><dt><?= e($label) ?></dt><dd data-ga-metric="<?= e($label) ?>"><?= e(isset($views['totals'][$label]) ? $number($views['totals'][$label]) : '—') ?></dd></div>
            <?php endforeach; ?>
            </dl>
            <p>GA4 web traffic for <?= $days ?> days in the property’s time zone. This site shares only opted-in Home and About views with Google.</p>
            <?php if ($views['state']==='setup'): ?>
                <p><?= !empty($views['property']) ? 'Property saved. Allow read access to load its reports.' : 'Save the numeric GA4 property ID in Google reporting first.' ?></p>
            <?php endif; ?>
            <?php if (!empty($views['connect']) || !empty($views['saved'])): ?>
                <form class="analytics-connect" method="post" action="/admin/integrations/save">
                    <input type="hidden" name="_csrf" value="<?= e($csrf ?? '') ?>">
                    <input type="hidden" name="integration_revision" value="<?= e($views['revision']) ?>">
                    <?php if (!empty($views['connect'])): ?>
                        <?php if (empty($views['linked'])): ?><p>Choose a Google account with Viewer access. Reports will be available to all site admins until disconnected.</p><?php endif; ?>
                        <button class="btn btn-primary" name="analytics_action" value="connect"><?= !empty($views['linked']) ? 'Reconnect Google Analytics' : 'Connect Google Analytics' ?></button>
                    <?php endif; ?>
                    <?php if (!empty($views['saved'])): ?>
                        <details><summary>Manage access</summary>
                            <p>Remove the saved Analytics connection for all admins. Google sign-in stays enabled.</p>
                            <button class="btn btn-ghost" name="analytics_action" value="disconnect">Remove Analytics connection</button>
                        </details>
                    <?php endif; ?>
                </form>
            <?php endif; ?>
            <div class="dashboard-heading"><a href="/admin/integrations#google-reporting">Google settings</a><a href="/admin/search-performance#report-analytics">Full report →</a></div>
        </section>
    </div>
    <?php if (array_key_exists('campaigns',$traffic) && $traffic['campaigns'] !== []): ?>
    <section class="business-panel" aria-labelledby="campaign-insights">
        <div class="dashboard-heading"><h2 id="campaign-insights">Campaign performance</h2><a href="/admin/campaigns">Manage pages →</a></div>
        <?php if ($traffic['campaigns'] === null): ?>
            <p>Campaign pages are unavailable.</p>
        <?php else: ?>
            <p>Opted-in views and booking clicks, plus enquiries submitted for each published page. Clicks don’t confirm appointments.</p>
            <div class="campaign-stats">
                <div class="campaign-stats__head" aria-hidden="true"><span>Campaign page</span><span>Views</span><span>Booking clicks</span><span>Enquiries</span></div>
                <?php foreach ($traffic['campaigns'] as $item): ?>
                    <div><a href="/campaigns/<?= e(rawurlencode($item['slug'])) ?>"><?= e($item['title']) ?> ↗</a>
                        <?php foreach (['views'=>'Views','clicks'=>'Booking clicks','enquiries'=>'Enquiries'] as $key=>$label): ?>
                            <span><small><?= e($label) ?></small><?= e($number($item[$key])) ?></span>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
    <?php endif; ?>
    <div class="business-columns">
        <section class="business-panel" aria-labelledby="follow-up">
            <h2 id="follow-up" tabindex="-1">Needs follow-up</h2>
            <p>Current queue across all dates</p>
            <?php foreach ($followUp as $key => [$label, $href]): ?>
                <a class="business-row" href="<?= e($href) ?>">
                    <span><?= e($label) ?></span>
                    <strong<?= $business['queue'][$key] > 0 ? ' class="business-pending"' : '' ?>><?= e($number($business['queue'][$key])) ?></strong>
                    <span aria-hidden="true">→</span>
                </a>
            <?php endforeach; ?>
        </section>
        <section class="business-panel">
            <h2>Agent-assisted work</h2>
            <p>Recorded in the selected <?= $days ?> days</p>
            <a class="business-row" href="/admin/support-tickets">
                <span>Tickets from support chat</span><strong><?= e($number($business['chat'])) ?></strong><span aria-hidden="true">→</span>
            </a>
            <?php if ($business['blog']): ?>
                <a class="business-row" href="/admin/blog">
                    <span>Blog drafts generated</span><strong><?= e($number($business['drafts'])) ?></strong><span aria-hidden="true">→</span>
                </a>
                <p>Includes drafts generated in Enterprise Agent, whether or not they were published.</p>
            <?php endif; ?>
        </section>
    </div>
    <section class="business-panel" aria-labelledby="recent-sessions">
        <div class="dashboard-heading">
            <h2 id="recent-sessions" tabindex="-1">Recent sessions</h2>
            <a href="/admin/appointments">View all sessions →</a>
        </div>
        <?php if ($business['metrics']['bookings'] === null): ?>
            <p>Sessions are temporarily unavailable.</p>
        <?php elseif (!$business['recent']): ?>
            <p>No bookings were confirmed in the selected period.</p>
        <?php else: ?>
            <ul class="business-sessions">
                <?php foreach ($business['recent'] as $session): ?>
                    <li><strong><?= $session['start'] === null ? 'Time unavailable' : e(date('M j, Y · H:i T', $session['start'])) ?></strong>
                        <span>Confirmed <?= e(date('M j, H:i T', $session['confirmed'])) ?></span></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</div>
<?php if ($views['state'] === 'deferred'): ?>
    <script src="/assets/admin-dashboard.js?v=<?= filemtime(app_path('assets/admin-dashboard.js')) ?>" defer></script>
<?php endif; ?>
