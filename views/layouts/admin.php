<?php $_SESSION['csrf_token'] ??= bin2hex(random_bytes(16)); $csrf = $_SESSION['csrf_token'];
$__modules = (new \App\Services\SettingsService())->modules();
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
<body>
<a class="skip-content" href="#main-content">Skip to content</a>
<div class="admin-shell">
    <aside class="admin-sidebar" id="admin-sidebar">
        <div class="admin-sidebar__brand">
            <span><?= e($__profile['admin_name']) ?></span>
            <small>Admin Panel</small>
        </div>
        <a class="admin-nav-close" href="#main-content" data-admin-menu-close>Close navigation</a>
        <nav aria-label="Administration" class="admin-sidebar__nav" id="admin-nav">
            <a href="/admin" class="admin-nav-top"<?= $__path === '/admin' ? ' aria-current="page"' : '' ?>>
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7"/><rect x="14" y="3" width="7" height="7"/><rect x="14" y="14" width="7" height="7"/><rect x="3" y="14" width="7" height="7"/></svg>
                Dashboard
            </a>
            <button type="button" class="admin-nav-toggle" aria-controls="menu-clinic" aria-expanded="true">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 2a14.5 14.5 0 000 20 14.5 14.5 0 000-20"/><path d="M2 12h20"/></svg>
                Services
                <svg class="admin-nav-chevron" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><polyline points="6 9 12 15 18 9"/></svg>
            </button>
            <div class="admin-submenu" id="menu-clinic">
                <a href="/admin/consultants"<?= $__active('/admin/consultants') ?>>Consultants</a>
                <a href="/admin/appointments"<?= $__active('/admin/appointments') ?>>Sessions</a>
                <a href="/admin/consultation-analytics"<?= $__active('/admin/consultation-analytics') ?>>Session analytics</a>
                <a href="/admin/search-performance"<?= $__active('/admin/search-performance') ?>>Search performance</a>
                <a href="/admin/pagespeed"<?= $__active('/admin/pagespeed') ?>>PageSpeed Insights</a>
            </div>
            <button type="button" class="admin-nav-toggle" aria-controls="menu-content" aria-expanded="true"><?php $careIcon='program'; require __DIR__.'/../partials/care-icon.php'; ?> Content <svg class="admin-nav-chevron" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg></button>
            <div class="admin-submenu" id="menu-content">
                <a href="/admin/pages"<?= $__active('/admin/pages') ?>>Pages</a>
                <?php if ($__modules['blog']): ?>
                <a href="/admin/blog"<?= $__active('/admin/blog') ?>>Blog</a>
                <?php endif; ?>
                <?php if ($__modules['campaigns']): ?>
                <a href="/admin/campaigns"<?= $__active('/admin/campaigns') ?>>Campaign Pages</a>
                <?php endif; ?>
            </div>
            <button type="button" class="admin-nav-toggle" aria-controls="menu-enquiries" aria-expanded="true"><?php $careIcon='message'; require __DIR__.'/../partials/care-icon.php'; ?> Enquiries <svg class="admin-nav-chevron" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg></button>
            <div class="admin-submenu" id="menu-enquiries">
                <a href="/admin/customers"<?= $__active('/admin/customers') ?>>Customers</a>
                <a href="/admin/agent-sessions"<?= $__active('/admin/agent-sessions') ?>>Agent sessions</a>
                <a href="/admin/contact-submissions"<?= $__active('/admin/contact-submissions') ?>>Contacts</a>
                <a href="/admin/therapy"<?= $__active('/admin/therapy') ?>>Therapy requests</a>
                <a href="/admin/support-tickets"<?= $__active('/admin/support-tickets') ?>>Support</a>
                <a href="/admin/email-inbox"<?= $__active('/admin/email-inbox') ?>>Email Inbox</a>
                <a href="/admin/email-outbox"<?= $__active('/admin/email-outbox') ?>>Email Outbox</a>
            </div>
            <button type="button" class="admin-nav-toggle" aria-controls="menu-appearance" aria-expanded="true">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/></svg>
                Appearance
                <svg class="admin-nav-chevron" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><polyline points="6 9 12 15 18 9"/></svg>
            </button>
            <div class="admin-submenu" id="menu-appearance">
                <a href="/admin/media"<?= $__active('/admin/media') ?>>Media Library</a>
                <a href="/admin/site-profile"<?= $__active('/admin/site-profile') ?>>Site profile</a>
                <a href="/admin/appearance"<?= $__active('/admin/appearance') ?>>Brand appearance</a>
            </div>
            <button type="button" class="admin-nav-toggle" aria-controls="menu-settings" aria-expanded="true">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="M19.4 15a1.65 1.65 0 00.33 1.82l.06.06a2 2 0 010 2.83 2 2 0 01-2.83 0l-.06-.06a1.65 1.65 0 00-1.82-.33 1.65 1.65 0 00-1 1.51V21a2 2 0 01-2 2 2 2 0 01-2-2v-.09A1.65 1.65 0 009 19.4a1.65 1.65 0 00-1.82.33l-.06.06a2 2 0 01-2.83 0 2 2 0 010-2.83l.06-.06A1.65 1.65 0 004.68 15a1.65 1.65 0 00-1.51-1H3a2 2 0 01-2-2 2 2 0 012-2h.09A1.65 1.65 0 004.6 9a1.65 1.65 0 00-.33-1.82l-.06-.06a2 2 0 010-2.83 2 2 0 012.83 0l.06.06A1.65 1.65 0 009 4.68a1.65 1.65 0 001-1.51V3a2 2 0 012-2 2 2 0 012 2v.09a1.65 1.65 0 001 1.51 1.65 1.65 0 001.82-.33l.06-.06a2 2 0 012.83 0 2 2 0 010 2.83l-.06.06A1.65 1.65 0 0019.4 9a1.65 1.65 0 001.51 1H21a2 2 0 012 2 2 2 0 01-2 2h-.09a1.65 1.65 0 00-1.51 1z"/></svg>
                Settings
                <svg class="admin-nav-chevron" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><polyline points="6 9 12 15 18 9"/></svg>
            </button>
            <div class="admin-submenu" id="menu-settings">
                <a href="/admin/integrations"<?= $__active('/admin/integrations') ?>>Integrations</a>
                <a href="/admin/agent"<?= $__active('/admin/agent') ?>>Enterprise Agent</a>
                <a href="/admin/settings"<?= $__active('/admin/settings') ?>>Site Settings</a>
            </div>
        </nav>
        <div class="admin-sidebar__footer">
            <a href="/">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9l9-7 9 7v11a2 2 0 01-2 2H5a2 2 0 01-2-2z"/><polyline points="9 22 9 12 15 12 15 22"/></svg>
                View Site
            </a>
            <a href="/logout">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4"/><polyline points="16 17 21 12 16 17"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                Logout
            </a>
        </div>
    </aside>
    <main id="main-content" tabindex="-1" class="admin-main">
        <div class="admin-topbar">
            <button type="button" class="btn btn-sm btn-ghost" id="sidebarToggle" hidden aria-label="Admin navigation" aria-controls="admin-sidebar" aria-expanded="false">
                <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
            </button>
            <noscript><a class="admin-nav-fallback" href="#admin-sidebar">Menu</a></noscript>
            <h1><?= e($pageTitle ?? 'Dashboard') ?></h1>
            <div class="admin-topbar__actions">
        <button class="page-finder-trigger" type="button" data-page-finder="admin-nav" aria-haspopup="dialog" aria-label="Find a module" hidden>
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 4 4"/></svg>
            <span>Find a module</span>
        </button>
                <a href="/" class="btn btn-sm btn-ghost" target="_blank" rel="noopener" aria-label="View site in a new tab">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 01-2 2H5a2 2 0 01-2-2V8a2 2 0 012-2h6"/><polyline points="15 3 21 3 21 9"/><line x1="10" y1="14" x2="21" y2="3"/></svg>
                    View Site
                </a>
                <a href="/logout" class="btn btn-sm btn-ghost">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 01-2-2V5a2 2 0 012-2h4"/><polyline points="16 17 21 12 16 17"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                    Logout
                </a>
            </div>
        </div>
        <?php
        // Link only to rendered sections and available workflows. Plain fragments also work without JS.
        $__links = match ($__path) {
            '/admin' => ['Agent health'=>'#agent-insights', 'Recent sessions'=>'#recent-sessions'],
            '/admin/agent' => ['Recent runs'=>'#agent-traces-title', 'Session archive'=>'/admin/agent-sessions'],
            '/admin/agent-sessions' => ['Recent sessions'=>'#session-queue', 'Enterprise Agent'=>'/admin/agent'],
            '/admin/appearance' => ['Artwork'=>'#artwork-title', 'Colours'=>'#colours-title', 'Site profile'=>'/admin/site-profile'],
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
                '/admin/settings' => ['contact-channels','consultation-catalogue','site-modules'],
                '/admin/site-profile' => ['site-navigation'],
                '/admin/integrations' => ['cashfree'],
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
