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
$viewHref = match ($views['state']) {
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
            <strong><?= e($views['value']) ?></strong>
            <small><?= e($views['note']) ?></small>
        </a>
    </div>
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
