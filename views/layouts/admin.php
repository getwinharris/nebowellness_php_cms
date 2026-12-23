<?php $_SESSION['csrf_token'] ??= bin2hex(random_bytes(16)); $csrf = $_SESSION['csrf_token'];
$__siteSettings = new \App\Services\SettingsService();
$__modules = $__siteSettings->modules();
$__motion = \App\Services\BrandAssetService::effectiveInteraction($__siteSettings->public());
$__profile=(new \App\Services\SiteProfileService())->published();
$__path = rtrim((string)parse_url($_SERVER['REQUEST_URI'] ?? '/admin', PHP_URL_PATH), '/');
$__active = static fn(string $path): string => $__path === $path ? ' class="active" aria-current="page"' : '';
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($pageTitle ?? 'Admin') ?> — <?= e($__profile['admin_name']) ?></title>
<meta name="robots" content="noindex, nofollow">
<link rel="manifest" href="/admin/manifest.json">
<meta name="theme-color" content="<?= e($__profile['palette']['palette_primary']) ?>">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="<?= e($__profile['short_name']) ?> Admin">
<?php if ($__profile['favicon_url']!==''): ?><link rel="apple-touch-icon" href="<?= e($__profile['favicon_url']) ?>"><?php endif; ?>
<link rel="stylesheet" href="/assets/css/band.css?v=<?= filemtime(__DIR__.'/../../assets/css/band.css') ?>">
<script src="/assets/admin-tables.js?v=<?= filemtime(__DIR__ . '/../../assets/admin-tables.js') ?>" defer></script>
<script src="/assets/site-motion.js?v=<?= filemtime(app_path('assets/site-motion.js')) ?>" defer></script>
<script src="/assets/site-feedback.js?v=<?= filemtime(__DIR__ . '/../../assets/site-feedback.js') ?>" defer></script>
<script src="/assets/page-finder.js?v=<?= filemtime(__DIR__ . '/../../assets/page-finder.js') ?>" defer></script>
<script src="/assets/agent-status.js?v=<?= filemtime(__DIR__.'/../../assets/agent-status.js') ?>" defer></script>
<script src="/assets/admin-navigation.js?v=<?= filemtime(app_path('assets/admin-navigation.js')) ?>" defer></script>
<script src="/assets/admin-submit.js?v=<?= filemtime(app_path('assets/admin-submit.js')) ?>" defer></script>

</head>
<body data-card-feedback="<?= e($__motion['cards']) ?>"
      data-pointer-style="<?= e($__motion['enabled']==='on' ? $__motion['style'] : 'off') ?>"
      data-pointer-ink="<?= e($__motion['colour'] ?: $__profile['palette']['palette_primary']) ?>"
      data-pointer-accent="<?= e($__motion['colour'] ?: $__profile['palette']['palette_secondary']) ?>">
<a class="skip-content" href="#main-content">Skip to content</a>
<div class="admin-shell">
    <aside class="admin-sidebar" id="admin-sidebar">
        <div class="admin-sidebar__brand">
            <svg width="36" height="36" viewBox="0 0 36 36" fill="none" aria-hidden="true">
                <rect width="36" height="36" rx="11" fill="#a0e6d9"/>
                <path d="m7 14 11-6 11 6-11 6-11-6Zm0 5 11 6 11-6M10 25l8 4 8-4" stroke="#12344e" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
            <div><span><?= e($__profile['admin_name']) ?></span><small>Admin workspace</small></div>
            <a class="admin-nav-close" href="#main-content" data-admin-menu-close aria-label="Close navigation">
                <svg width="20" height="20" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="m6 6 12 12M6 18 18 6"/></svg>
            </a>
        </div>
        <nav aria-label="Administration" class="admin-sidebar__nav" id="admin-nav">
            <a href="/admin" class="admin-nav-top"<?= $__path === '/admin' ? ' aria-current="page"' : '' ?>>
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linejoin="round" aria-hidden="true"><path d="M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z"/></svg>
                Dashboard
            </a>
            <a href="/admin/agent" class="admin-nav-top admin-nav-agent"<?= $__path === '/admin/agent' ? ' aria-current="page"' : '' ?>>
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                    <ellipse cx="12" cy="12" rx="10" ry="4" transform="rotate(45 12 12)"/><ellipse cx="12" cy="12" rx="10" ry="4" transform="rotate(-45 12 12)"/><circle cx="12" cy="12" r="1.5" fill="currentColor"/>
                </svg>
                Enterprise Agent
            </a>
            <?php
            // Native disclosures keep the current destination visible before enhancement and without scripts.
            $__summary = static function (string $title, string $path): void { ?>
                <summary class="admin-nav-toggle">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="<?= e($path) ?>"/></svg>
                    <?= e($title) ?>
                    <svg class="admin-nav-chevron" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                </summary>
            <?php }; ?>
            <details class="admin-nav-group"<?= in_array($__path, ['/admin/agent', '/admin/agent-activity', '/admin/agent-sessions'], true) ? ' open' : '' ?>>
                <?php $__summary('Agent activity', 'M2 12h5l3-9 4 18 3-9h5') ?>
                <div class="admin-submenu" id="menu-agents">
                    <a href="/admin/agent-activity"<?= $__active('/admin/agent-activity') ?>>Agent analytics</a>
                    <a href="/admin/agent-activity#agent-traces-title">Recent runs</a>
                    <a href="/admin/agent-activity#agent-guide">Agent guide</a>
                    <a href="/admin/agent-sessions"<?= $__active('/admin/agent-sessions') ?>>Agent sessions</a>
                </div>
            </details>
            <details class="admin-nav-group"<?= in_array($__path, ['/admin/customers', '/admin/contact-submissions', '/admin/therapy', '/admin/support-tickets'], true) ? ' open' : '' ?>>
                <?php $__summary('Enquiries', 'M15 21v-2a5 5 0 0 0-5-5H7a5 5 0 0 0-5 5v2M12.5 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0ZM16 3a4 4 0 0 1 0 8m1 3a5 5 0 0 1 5 5v2') ?>
                <div class="admin-submenu" id="menu-enquiries">
                    <a href="/admin/support-tickets"<?= $__active('/admin/support-tickets') ?>>Support inbox</a>
                    <a href="/admin/customers"<?= $__active('/admin/customers') ?>>Customers</a>
                    <a href="/admin/contact-submissions"<?= $__active('/admin/contact-submissions') ?>>Contacts</a>
                    <a href="/admin/therapy"<?= $__active('/admin/therapy') ?>>Therapy requests</a>
                </div>
            </details>
            <details class="admin-nav-group"<?= in_array($__path, ['/admin/email-inbox', '/admin/email-outbox'], true) ? ' open' : '' ?>>
                <?php $__summary('Communications', 'M5 4h14a3 3 0 0 1 3 3v10a3 3 0 0 1-3 3H5a3 3 0 0 1-3-3V7a3 3 0 0 1 3-3ZM3 6l9 7 9-7') ?>
                <div class="admin-submenu" id="menu-communications">
                    <a href="/admin/email-inbox"<?= $__active('/admin/email-inbox') ?>>Email inbox</a>
                    <a href="/admin/email-outbox"<?= $__active('/admin/email-outbox') ?>>Email outbox</a>
                </div>
            </details>
            <details class="admin-nav-group"<?= in_array($__path, ['/admin/consultants', '/admin/appointments'], true) ? ' open' : '' ?>>
                <?php $__summary('Services', 'M5 4h14a2 2 0 0 1 2 2v13a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2ZM8 2v4m8-4v4M3 9h18m-13 6 3 3 5-6') ?>
                <div class="admin-submenu" id="menu-clinic">
                    <a href="/admin/consultants"<?= $__active('/admin/consultants') ?>>Consultants</a>
                    <a href="/admin/appointments"<?= $__active('/admin/appointments') ?>>Sessions</a>
                </div>
            </details>
            <details class="admin-nav-group"<?= in_array($__path, ['/admin/consultation-analytics', '/admin/search-performance', '/admin/pagespeed'], true) ? ' open' : '' ?>>
                <?php $__summary('Analytics', 'M3 3v17h18M8 15v-5m5 5V4m5 11V8') ?>
                <div class="admin-submenu" id="menu-analytics">
                    <a href="/admin/consultation-analytics"<?= $__active('/admin/consultation-analytics') ?>>Session analytics</a>
                    <a href="/admin/search-performance"<?= $__active('/admin/search-performance') ?>>Search performance</a>
                    <a href="/admin/pagespeed"<?= $__active('/admin/pagespeed') ?>>PageSpeed Insights</a>
                </div>
            </details>
            <details class="admin-nav-group"<?= in_array($__path, ['/admin/pages', '/admin/blog', '/admin/campaigns', '/admin/media'], true) ? ' open' : '' ?>>
                <?php $__summary('Content', 'M6 3h9l5 5v13H4V3h2m8 0v6h6M8 13h8m-8 4h6') ?>
                <div class="admin-submenu" id="menu-content">
                    <a href="/admin/pages"<?= $__active('/admin/pages') ?>>Pages</a>
                    <?php if ($__modules['blog']): ?>
                    <a href="/admin/blog"<?= $__active('/admin/blog') ?>>Blog</a>
                    <?php endif; ?>
                    <?php if ($__modules['campaigns']): ?>
                    <a href="/admin/campaigns"<?= $__active('/admin/campaigns') ?>>Campaign pages</a>
                    <?php endif; ?>
                    <a href="/admin/media"<?= $__active('/admin/media') ?>>Media library</a>
                </div>
            </details>
            <details class="admin-nav-group"<?= in_array($__path, ['/admin/site-profile', '/admin/appearance'], true) ? ' open' : '' ?>>
                <?php $__summary('Appearance', 'M12 3a9 9 0 1 0 0 18h1a2 2 0 0 0 2-2c0-1.3-1.5-1.8-1.5-3a2 2 0 0 1 2-2H18c2.1 0 3-1.6 3-3.4C21 6.5 17 3 12 3ZM7 11h.5M10 7.5h.5M15 8h.5') ?>
                <div class="admin-submenu" id="menu-appearance">
                    <a href="/admin/site-profile"<?= $__active('/admin/site-profile') ?>>Site profile</a>
                    <a href="/admin/appearance"<?= $__active('/admin/appearance') ?>>Brand appearance</a>
                </div>
            </details>
            <details class="admin-nav-group"<?= in_array($__path, ['/admin/settings', '/admin/integrations'], true) ? ' open' : '' ?>>
                <?php $__summary('Settings', 'M4 6h8m4 0h4M4 12h3m4 0h9M4 18h9m4 0h3M16 6a2 2 0 1 1-4 0 2 2 0 1 1 4 0Zm-5 6a2 2 0 1 1-4 0 2 2 0 1 1 4 0Zm6 6a2 2 0 1 1-4 0 2 2 0 1 1 4 0Z') ?>
                <div class="admin-submenu" id="menu-settings">
                    <a href="/admin/settings"<?= $__active('/admin/settings') ?>>Site settings</a>
                    <a href="/admin/integrations"<?= $__active('/admin/integrations') ?>>Integrations</a>
                </div>
            </details>
        </nav>
        <div class="admin-sidebar__footer">
            <a href="/">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9l9-7 9 7v11a2 2 0 01-2 2H5a2 2 0 01-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
                View site
            </a>
            <a href="/logout">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4"/><polyline points="16 17 21 12 16 17"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                Log out
            </a>
        </div>
    </aside>
    <main id="main-content" tabindex="-1" class="admin-main">
        <div class="admin-topbar">
            <button type="button" class="btn btn-sm btn-ghost" id="sidebarToggle" hidden aria-label="Admin navigation" aria-controls="admin-sidebar" aria-expanded="false">
                <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
            </button>
            <a class="admin-nav-fallback" href="#admin-sidebar">Menu</a>
            <h1><?= e($pageTitle ?? 'Dashboard') ?></h1>
            <div class="admin-topbar__actions">
                <button class="page-finder-trigger" type="button" data-page-finder="admin-nav" aria-haspopup="dialog" aria-label="Find a module" hidden>
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 4 4"/></svg>
                    <span>Find a module</span>
                </button>
                <a href="/" class="btn btn-sm btn-ghost" target="_blank" rel="noopener" aria-label="View site in a new tab">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 01-2 2H5a2 2 0 01-2-2V8a2 2 0 012-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                    View site
                </a>
                <a href="/logout" class="btn btn-sm btn-ghost">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4"/><polyline points="16 17 21 12 16 17"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                    Log out
                </a>
            </div>
        </div>
        <?php
        // Link only to rendered sections and available workflows. Plain fragments also work without JS.
        $__links = match ($__path) {
            '/admin' => ['Follow-up'=>'#follow-up', 'Recent sessions'=>'#recent-sessions'],
            '/admin/agent-activity' => ['Agent health'=>'#agent-insights','Recent runs'=>'#agent-traces-title','Agent guide'=>'#agent-guide','Session archive'=>'/admin/agent-sessions'],
            '/admin/agent-sessions' => ['Recent sessions'=>'#session-queue', 'Enterprise Agent'=>'/admin/agent'],
            '/admin/appearance' => ['Artwork'=>'#artwork-title', 'Colours'=>'#colours-title', 'Pointer and cards'=>'#appearance-motion', 'Site profile'=>'/admin/site-profile'],
            '/admin/appointments' => ['Therapy requests'=>'/admin/therapy', 'Session analytics'=>'/admin/consultation-analytics'],
            '/admin/blog' => ['Media library'=>'/admin/media'] + (!empty($__modules['blog']) ? ['View blog'=>'/blog'] : []),
            '/admin/campaigns' => ['Campaign list'=>'#record-list', 'Editor'=>'#resource-form', 'Enquiries'=>'/admin/contact-submissions'],
            '/admin/consultants' => ['Consultant list'=>'#record-list', 'Editor'=>'#consultant-form', 'Sessions'=>'/admin/appointments'],
            '/admin/consultation-analytics' => ['Activity and timing'=>'#analytics-details-title', 'Sessions'=>'/admin/appointments'],
            '/admin/contact-submissions' => ['Submissions'=>'#record-list', 'Editor'=>'#resource-form', 'Customers'=>'/admin/customers'],
            '/admin/customers' => ['Find a customer'=>'#customer-search', 'Support inbox'=>'/admin/support-tickets'],
            '/admin/email-inbox' => ['Email outbox'=>'/admin/email-outbox', 'Contact submissions'=>'/admin/contact-submissions'],
            '/admin/email-outbox' => ['Email inbox'=>'/admin/email-inbox', 'SMTP settings'=>'/admin/integrations#mail-settings'],
            '/admin/integrations' => ['Cashfree'=>'#cashfree', 'AI model'=>'#model-settings', 'Google'=>'#google-reporting', 'Email'=>'#mail-settings'],
            '/admin/media' => ['Browse images'=>'#media-library', 'Brand artwork'=>'/admin/appearance#artwork-title'],
            '/admin/pages' => (isset($editor) ? ['Editor'=>'#cms-editor', 'Saved preview'=>'#cms-preview'] : []) + ['Site profile'=>'/admin/site-profile'],
            '/admin/pagespeed' => ['API settings'=>'/admin/integrations#pagespeed-settings', 'Search performance'=>'/admin/search-performance'],
            '/admin/search-performance' => ['Analytics'=>'#report-analytics', 'Search Console'=>'#report-search', 'Settings'=>'/admin/integrations#google-reporting'],
            '/admin/settings' => ['Contact channels'=>'#contact-channels', 'Fees'=>'#consultation-catalogue', 'Modules'=>'#site-modules'],
            '/admin/site-profile' => ((empty($needsSetup) && (is_array($navigationEditor ?? null) || !empty($navigationError))) ? ['Site menu'=>'#site-navigation'] : [])
                + ['Appearance'=>'/admin/appearance', 'Site settings'=>'/admin/settings'],
            '/admin/support-tickets' => ['Find a ticket'=>'#ticket-search', 'Customers'=>'/admin/customers'],
            '/admin/therapy' => ['Consultation fees'=>'/admin/settings#consultation-catalogue', 'Sessions'=>'/admin/appointments'],
            default => [],
        };
        ?>
        <?php if ($__path !== '/admin/agent'): ?>
        <div class="admin-page-nav">
        <?php if ($__path !== '/admin'): ?>
        <nav aria-label="Breadcrumb" class="admin-breadcrumb">
            <a href="/admin">Dashboard</a>
            <?php
            $__segments = array_values(array_filter(explode('/', $__path)));
            $__crumb = '/admin';
            $__labelMap = [
                'consultants'=>'Consultants',
                'appointments'=>'Sessions','therapy'=>'Therapy requests','agent'=>'Enterprise Agent','search-performance'=>'Search performance','pagespeed'=>'PageSpeed Insights',
                'consultation-analytics'=>'Session analytics','campaigns'=>'Campaign Pages',
                'settings'=>'Site Settings','integrations'=>'Integrations',
                'backups'=>'Backups','audit-log'=>'Audit Log',
                'contact-submissions'=>'Contacts','support-tickets'=>'Support',
                'email-inbox'=>'Email Inbox','email-outbox'=>'Email Outbox',
                'appearance'=>'Brand appearance','media'=>'Media Library',
                'environment'=>'Environment','developer'=>'Developer',
                'project-map'=>'Project Map','contact_submissions'=>'Contacts',
            ];
            foreach ($__segments as $__i => $__seg):
                if ($__seg === 'admin' && $__i === 0) continue;
                $__crumb .= '/' . $__seg;
                $__label = $__labelMap[$__seg] ?? ucwords(str_replace(['-','_'], ' ', $__seg));
            ?>
                <span aria-hidden="true">/</span>
                <?php if ($__i === count($__segments) - 1): ?>
                    <span aria-current="page"><?= e($__label) ?></span>
                <?php else: ?>
                    <a href="<?= e($__crumb) ?>"><?= e($__label) ?></a>
            <?php endif; endforeach; ?>
        </nav>
        <?php endif; ?>
        <?php if ($__links): ?>
            <nav class="admin-shortcuts" aria-label="Page shortcuts">
                <?php foreach ($__links as $__caption => $__target): ?>
                    <a href="<?= e($__target) ?>"><?= e($__caption) ?><span aria-hidden="true"><?= str_starts_with($__target, '#') ? '↓' : '→' ?></span></a>
                <?php endforeach; ?>
            </nav>
        <?php endif; ?>
        </div>
        <?php endif; ?>
        <div class="admin-body">
        <?php
        $__flash = $_SESSION['flash'] ?? null;
        unset($_SESSION['flash']);
        $__feedback = [];
        if ($__flash) {
            $__msg = is_array($__flash) ? $__flash['message'] : $__flash;
            $__type = $__flash['type'] ?? 'info';
            if (!in_array($__type, ['success','error','warning','info'], true)) $__type = 'info';
            $__section = $__flash['section'] ?? '';
            $__sections = match ($__path) {
                '/admin/settings' => ['contact-channels','consultation-catalogue','site-modules','foundation-settings','admin-login'],
                '/admin/site-profile' => ['site-navigation'],
                '/admin/integrations' => ['cashfree', ...\App\Controllers\AdminController::INTEGRATION_SECTIONS],
                default => [],
            };
            if (!in_array($__section, $__sections, true)) $__section = '';
            $__feedback[$__section] = '<p class="flash flash--'.e($__type).'" role="'.($__type==='error'?'alert':'status')
                .'" data-admin-flash="'.e($__type).'">'.e($__msg).'</p>';
        }
        echo $__feedback[''] ?? '';
        ?>
        <?php require $viewFile; ?>
        </div>
    </main>
</div>
<script>
if ('serviceWorker' in navigator) { navigator.serviceWorker.register('/admin/sw.js', { scope: '/admin/' }).catch(function(){}); }
var installPrompt=null;window.addEventListener('beforeinstallprompt',function(e){e.preventDefault();installPrompt=e;document.getElementById('pwa-install-btn').style.display='flex';});window.addEventListener('appinstalled',function(){installPrompt=null;document.getElementById('pwa-install-btn').style.display='none';});document.addEventListener('click',function(e){if(e.target.closest('#pwa-install-btn')){if(!installPrompt)return;installPrompt.prompt();installPrompt.userChoice.then(function(){installPrompt=null;document.getElementById('pwa-install-btn').style.display='none';});}});
</script>
<div id="toast-container"></div>
<button id="pwa-install-btn" class="pwa-install-btn">
    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
    Install App
</button>
</body>
</html>
