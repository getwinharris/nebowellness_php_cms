<?php
$__settings=(new \App\Services\SettingsService())->public();
$__motion=\App\Services\BrandAssetService::effectiveInteraction($__settings);
$__profile=(new \App\Services\SiteProfileService())->published();
$__referenceSite = \App\Services\SiteProfileService::referenceEnabled();
['services'=>$__bookable, 'focus'=>$__focus] = \App\Services\AppointmentService::publicLinks($__settings);
$__logo=$__profile['logo_url'];
$__favicon=$__profile['favicon_url'];
$__faviconMime=\App\Services\SiteProfileService::faviconMime($__favicon);
$__authPage=in_array($view ?? '', ['public/login','public/register','public/forgot-password','public/reset-password'],true);
$__accountTitle=[
    'account/therapy'=>'Therapy requests','account/therapy-checkout'=>'Session payment','account/therapy-receipt'=>'Service payment receipt',
    'account/orders'=>'Past receipts','account/order'=>'Order details',
    'account/invoice'=>'Tax invoice','account/install'=>'Install app',
][$view ?? ''] ?? '';
if ($__accountTitle !== '') {
    // Keep names, order numbers and submission data out of browser history titles.
    $pageTitle=$seo['og_title']=$seo['twitter_title']=$__accountTitle.' – '.$__profile['name'];
}
?>
<!doctype html>
<html lang="en" class="public-site<?= $__referenceSite ? ' reference-site' : '' ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="format-detection" content="telephone=no">
<title><?= e($pageTitle ?? $__profile['name']) ?></title>
<meta name="description" content="<?= e($metaDescription ?? $__profile['description']) ?>">
<meta name="robots" content="<?= e($metaRobots ?? 'index, follow') ?>">
<?php $__seoKeywords = $seo['keywords'] ?? ''; if ($__seoKeywords !== ''): ?><meta name="keywords" content="<?= e($__seoKeywords) ?>"><?php endif; ?>
<?php
$__modules = (new \App\Services\SettingsService())->modules();
$__clinicChannels = (new \App\Services\ClinicContactService())->channels();
?>
<?php if ($__favicon!==''): ?><link rel="icon" type="<?= e($__faviconMime) ?>" href="<?= e($__favicon) ?>"><?php endif; ?>
<link rel="manifest" href="/manifest.json">
<meta name="theme-color" content="<?= e($__profile['palette']['palette_primary']) ?>">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
<meta name="apple-mobile-web-app-title" content="<?= e($__profile['name']) ?>">
<?php if ($__favicon!==''): ?><link rel="apple-touch-icon" href="<?= e($__favicon) ?>"><?php endif; ?>
<link rel="service-desc" type="application/json" href="/openapi.json">
<link rel="help" type="text/html" href="/ai-assistants">
<link rel="describedby" type="text/plain" href="/llms.txt">
<link rel="canonical" href="<?= e($seo['canonical'] ?? \App\Services\SeoService::publicUrl(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/')) ?>">
<meta property="og:type" content="<?= e($seo['og_type'] ?? 'website') ?>">
<meta property="og:site_name" content="<?= e($seo['og_site_name'] ?? $__profile['name']) ?>">
<meta property="og:title" content="<?= e($seo['og_title'] ?? $pageTitle) ?>">
<meta property="og:description" content="<?= e($seo['og_description'] ?? $metaDescription) ?>">
<meta property="og:url" content="<?= e($seo['og_url'] ?? \App\Services\SeoService::publicUrl(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/')) ?>">
<?php $__shareImage=$seo['og_image']??($__profile['mode']==='reference'?\App\Services\SeoService::publicUrl('/assets/images/nebo-clinic-hero.webp'):''); if ($__shareImage!==''): ?><meta property="og:image" content="<?= e($__shareImage) ?>"><?php endif; ?>
<?php if ($__referenceSite): ?><meta property="og:locale" content="en_IN"><?php endif; ?>
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="<?= e($seo['twitter_title'] ?? $seo['og_title'] ?? $pageTitle) ?>">
<meta name="twitter:description" content="<?= e($seo['twitter_description'] ?? $seo['og_description'] ?? $metaDescription) ?>">
<?php $__twitterImage=$seo['twitter_image']??$__shareImage; if ($__twitterImage!==''): ?><meta name="twitter:image" content="<?= e($__twitterImage) ?>"><?php endif; ?>
<link rel="stylesheet" href="/assets/css/band.css?v=<?= filemtime(__DIR__ . '/../../assets/css/band.css') ?>">
<script src="/assets/navigation-drawer.js?v=<?= filemtime(__DIR__ . '/../../assets/navigation-drawer.js') ?>" defer></script>
<?php if (basename($viewFile ?? '') === 'home.php'): ?>
<script src="/assets/editorial-rails.js?v=<?= filemtime(__DIR__ . '/../../assets/editorial-rails.js') ?>" defer></script>
<?php endif; ?>
<script src="/assets/editorial-stack.js?v=<?= filemtime(__DIR__ . '/../../assets/editorial-stack.js') ?>" defer></script>
<?php if (in_array(basename($viewFile ?? ''), ['home.php', 'campaigns.php', 'campaign.php'], true)): ?>
<script src="/assets/therapy-media.js?v=<?= filemtime(__DIR__ . '/../../assets/therapy-media.js') ?>" defer></script>
<?php endif; ?>
<script src="/assets/mobile-nav.js?v=<?= filemtime(__DIR__ . '/../../assets/mobile-nav.js') ?>" defer></script>
<script src="/assets/site-motion.js?v=<?= filemtime(app_path('assets/site-motion.js')) ?>" defer></script>
<script src="/assets/site-feedback.js?v=<?= filemtime(__DIR__ . '/../../assets/site-feedback.js') ?>" defer></script>
<script src="/assets/public-shell.js?v=<?= filemtime(app_path('assets/public-shell.js')) ?>" defer></script>
<?php if (in_array($view ?? '', ['public/home','public/about','public/contact','public/blog','public/blog-post','public/campaigns','public/campaign','public/cms-page','public/terms','public/privacy'], true)): ?>
<script src="/assets/public-webmcp.js?v=<?= filemtime(app_path('assets/public-webmcp.js')) ?>" defer></script>
<?php endif; ?>
<?php if (($view ?? '') === 'public/support'): ?>
<script src="/assets/session-webmcp.js?v=<?= filemtime(app_path('assets/session-webmcp.js')) ?>" defer></script>
<?php endif; ?>
<script src="/assets/header-contact.js?v=<?= filemtime(__DIR__ . '/../../assets/header-contact.js') ?>" defer></script>
<script src="/assets/agent-status.js?v=<?= filemtime(__DIR__ . '/../../assets/agent-status.js') ?>" defer></script>
<script src="/assets/agent-conversation.js?v=<?= filemtime(__DIR__ . '/../../assets/agent-conversation.js') ?>" defer></script>
<script src="/assets/a2ui-readonly.js?v=<?= filemtime(app_path('assets/a2ui-readonly.js')) ?>" defer></script>
<?php if ($__authPage): ?>
<script src="/assets/auth-password.js?v=<?= filemtime(app_path('assets/auth-password.js')) ?>" defer></script>
<?php endif; ?>
<script src="/assets/chat-directory.js?v=<?= filemtime(app_path('assets/chat-directory.js')) ?>" defer></script>
<script src="/assets/support-chat.js?v=<?= filemtime(__DIR__ . '/../../assets/support-chat.js') ?>" defer></script>
<style>
<?php
$__palette = $__profile['palette'];
$__palette_semantic = [
    '--color-primary' => ['set' => $__palette['palette_primary'], 'alias' => '--color-maroon'],
    '--color-secondary' => ['set' => $__palette['palette_secondary'], 'alias' => '--color-gold'],
    '--color-canvas' => ['set' => $__palette['palette_canvas'], 'alias' => '--color-bg'],
    '--color-text-primary' => ['set' => $__palette['palette_text'], 'alias' => '--color-ink'],
    '--color-link' => ['set' => $__palette['palette_link'], 'alias' => ''],
];
// Keep palette-backed actions legible even when a new brand uses a pale primary.
$__primaryInk = \App\Services\BrandAssetService::contrast($__palette['palette_primary'], '#FFFFFF') >= 4.5 ? '#FFFFFF' : '#000000';
$__palette_css = ':root{--primary-ink:'.$__primaryInk.';';
foreach ($__palette_semantic as $__n => $__c) {
    $__v = $__c['set'];
    $__palette_css .= $__n . ':' . e($__v) . ';';
    if ($__c['alias'] !== '') $__palette_css .= $__c['alias'] . ':' . e($__v) . ';';
}
$__palette_css .= '}';
echo $__palette_css;
?>
</style>

<?php
$__tagSettings = $secrets ?? (new \App\Services\SecretService())->all();
$__clinicSeo = new \App\Services\SeoService($__tagSettings);
?>
<?= \App\Services\SeoService::jsonLdScript($__clinicSeo->organizationSchema()) ?>
<?php if (!empty($seo['json_ld'])): ?><?= $seo['json_ld'] ?><?php endif; ?>
<?php
$__measurement = \App\Integrations\GoogleSiteKit\GoogleSiteKitClient::measurement($__tagSettings, $_SERVER['REQUEST_URI'] ?? '/', !empty($_SESSION['user']));
$__ticket = \App\Services\PageMetricsService::issue($_SESSION, $view ?? '', $campaign ?? null, time());
if ($__ticket !== '' || ($view ?? '') === 'public/privacy') {
    $__measurement += ['ga'=>'','ads'=>'','pixel'=>'','page'=>''];
}
$__verification = \App\Integrations\GoogleSiteKit\GoogleSiteKitClient::verificationToken((string)($__tagSettings['google_site_verification'] ?? ''));
if (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) === '/' && preg_match('/^[a-zA-Z0-9_-]{1,255}$/D', $__verification)): ?>
<meta name="google-site-verification" content="<?= e($__verification) ?>">
<?php endif; ?>
<?php if ($__measurement): ?>
<script defer id="clinic-measurement" src="/assets/measurement-consent.js?v=<?= filemtime(app_path('assets/measurement-consent.js')) ?>"
    data-ga="<?= e($__measurement['ga']) ?>" data-ads="<?= e($__measurement['ads']) ?>"
    data-pixel="<?= e($__measurement['pixel']) ?>" data-page="<?= e($__measurement['page']) ?>"></script>
<?php endif; ?>
</head>
<body id="top" data-card-feedback="<?= e($__motion['cards']) ?>"
      data-pointer-style="<?= e($__motion['enabled']==='on' ? $__motion['style'] : 'off') ?>"
      data-pointer-ink="<?= e($__motion['colour'] ?: $__profile['palette']['palette_primary']) ?>"
      data-pointer-accent="<?= e($__motion['colour'] ?: $__profile['palette']['palette_secondary']) ?>">
<a class="skip-content" href="#main-content">Skip to content</a>
<?php $currentPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/'; ?>
<?php $_SESSION['csrf_token'] ??= bin2hex(random_bytes(16)); ?>
<header class="site-header" id="site-header">
    <a href="/" class="brand" aria-label="<?= e($__profile['name']) ?> home">
        <?php if ($__logo!==''): ?><img src="<?= e($__logo) ?>" width="160" height="88" alt="<?= e($__profile['name']) ?>"><?php else: ?><span class="brand__text"><?= e($__profile['name']) ?></span><?php endif; ?>
    </a>
<?php
$__navigation = (new \App\Services\SiteNavigationService())->published($__profile, $__modules);
$__navItems = $__navigation['items'];
$__footerItems = array_filter($__navItems, static fn(array $item): bool => $item['footer']);
$__blogCats = [];
if (in_array('blog', array_column($__navItems, 'key'), true)) {
    try { $__blogCats = (new \App\Services\BlogService())->categories(); }
    catch (\Throwable) { error_log('Blog navigation unavailable.'); }
}
?>
    <details class="navigation-fallback" id="navigation-fallback" name="header-disclosures">
        <summary class="menu-toggle" aria-label="Menu">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" aria-hidden="true"><path d="M3 8h18M3 16h18"/></svg>
            <span>Menu</span>
        </summary>
        <nav id="primary-nav" aria-label="Main navigation">
            <div class="navigation-drawer__primary">
                <p class="nav-section-label">Explore <?= e($__profile['short_name']) ?></p>
                <?php require __DIR__ . '/../partials/site-navigation.php'; ?>
                <div class="navigation-drawer__utility">
                    <a class="nav-item" href="/contact"<?= $currentPath === '/contact' ? ' aria-current="page"' : '' ?>><span class="nav-item__label"><?php $careIcon='phone'; require __DIR__.'/../partials/care-icon.php'; ?> Contact</span></a>
                    <?php if(!empty($_SESSION['user'])): ?>
                        <?php if (($_SESSION['user']['role'] ?? '') === 'customer'): ?>
                            <a class="nav-item" href="/account/therapy"<?= $currentPath === '/account/therapy' ? ' aria-current="page"' : '' ?>><span class="nav-item__label"><?php $careIcon='calendar'; require __DIR__.'/../partials/care-icon.php'; ?> Therapy requests</span></a>
                        <?php elseif (($_SESSION['user']['role'] ?? '') === 'admin' || !empty($_SESSION['user']['is_admin'])): ?>
                            <a class="nav-item" href="/admin"<?= $currentPath === '/admin' ? ' aria-current="page"' : '' ?>><span class="nav-item__label"><?php $careIcon='chart'; require __DIR__.'/../partials/care-icon.php'; ?> Dashboard</span></a>
                        <?php endif; ?>
                        <a class="nav-item" href="/logout">Logout</a>
                    <?php else: ?>
                        <a class="nav-item" href="/login"><span class="nav-item__label"><?php $careIcon='lock'; require __DIR__.'/../partials/care-icon.php'; ?> Login</span></a>
                    <?php endif; ?>
                </div>
            </div>
            <div class="navigation-drawer__footer">
                <a class="btn btn-primary" href="<?= $__bookable ? '/book' : '/contact#contact-form' ?>"><?= $__bookable ? 'Book a consultation' : 'Request a consultation' ?>
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 18 18 6M6 6h12v12"/></svg>
                </a>
            </div>
        </nav>
    </details>
    <dialog class="navigation-drawer" id="navigation-drawer" aria-label="Site menu">
        <div class="navigation-drawer__header">
            <button class="nav-close" type="button" aria-label="Close menu" autofocus>
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" aria-hidden="true"><path d="M5 5l14 14M19 5 5 19"/></svg>
                <span>Close</span>
            </button>
            <a href="/" class="navigation-drawer__brand" aria-label="<?= e($__profile['name']) ?> home">
                <?php if ($__logo!==''): ?><img src="<?= e($__logo) ?>" width="160" height="88" alt=""><?php else: ?><span class="brand__text"><?= e($__profile['name']) ?></span><?php endif; ?>
            </a>
        </div>
        <div class="navigation-drawer__panel"></div>
    </dialog>
    <div class="header-actions">
        <?php if ($__clinicChannels['phones']): ?>
        <details class="header-contact-details header-call-details" name="header-disclosures">
            <summary aria-label="Call us"><?php $careIcon='phone'; require __DIR__.'/../partials/care-icon.php'; ?></summary>
            <div class="header-contact-details__links"><p>Call us</p>
                <?php foreach ($__clinicChannels['phones'] as $number): ?><a href="tel:<?= e($number) ?>"><?= e($number) ?></a><?php endforeach; ?>
            </div>
        </details>
        <?php endif; ?>
        <?php if ($__clinicChannels['whatsapp']): ?>
        <details class="header-contact-details header-whatsapp-details" name="header-disclosures">
            <summary aria-label="Contact via WhatsApp"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 11.5a9 9 0 0 1-13 8L3 21l1.5-5a9 9 0 1 1 16.5-4.5Z"/><path d="M8.5 7.5c-.8.3-1.2 1.2-.8 2.4 1 2.7 3.2 4.9 5.9 5.8 1.2.4 2.2 0 2.5-.9l.4-1.2-2.6-1.2-1 1c-1.5-.6-2.8-1.9-3.3-3.3l1-1-1.1-2.1Z"/></svg></summary>
            <div class="header-contact-details__links"><p>Message on WhatsApp</p>
                <?php foreach ($__clinicChannels['whatsapp'] as $number): ?><a href="<?= e(\App\Services\ClinicContactService::whatsappUrl($number)) ?>"><?= e($number) ?></a><?php endforeach; ?>
            </div>
        </details>
        <?php endif; ?>
        <a href="/contact" class="header-contact">Contact</a>
        <?php if ($__bookable): ?><a href="/book" class="header-book">Book a consultation</a>
        <?php else: ?><a href="/contact#contact-form" class="header-book">Enquire now</a><?php endif; ?>
    </div>
</header>
<main id="main-content" tabindex="-1" class="<?= $currentPath === '/' ? 'home-main' : '' ?>">
<?php
$__flash = $_SESSION['flash'] ?? null;
if ($__flash):
    $__msg = is_array($__flash) ? $__flash['message'] : $__flash;
    $__type = is_array($__flash) ? ($__flash['type'] ?? 'info') : 'info';
    unset($_SESSION['flash']);
    if ($__authPage || $__accountTitle !== ''):
        if (!in_array($__type,['success','warning','error','info'],true)) $__type='info';
?>
    <p class="flash flash--<?= e($__type) ?> account-feedback" role="<?= $__type==='error'?'alert':'status' ?>"><?= e((string)$__msg) ?></p>
<?php else: ?>
<script>document.addEventListener('DOMContentLoaded',function(){showToast(<?= json_encode($__msg) ?>,<?= json_encode($__type) ?>);});</script>
<?php endif; endif; ?>
<?php require $viewFile; ?>
</main>




<?php if (!$__authPage): ?>
<button class="support-fab" type="button" hidden aria-controls="support-panel" aria-expanded="false" title="Support">
    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15a4 4 0 0 1-4 4H8l-5 3V7a4 4 0 0 1 4-4h10a4 4 0 0 1 4 4z"/></svg>
    <span class="sr-only">Support</span>
</button>
<?php
$supportChat = new \App\Services\AgentConversation('support');
$__handoff = (new \App\Services\ClinicContactService())->supportHandoff();
?>
<section class="support-panel" id="support-panel" data-blog="<?= (int)$__modules['blog'] ?>" data-programmes="<?= (int)$__modules['campaigns'] ?>" data-conversation="<?= e($supportChat->id()) ?>" data-has-turns="<?= $supportChat->hasTurns() ? '1' : '0' ?>" aria-labelledby="support-title" data-support-key="nebo-support-chat-<?= !empty($_SESSION['user']['email']) ? hash('sha256', strtolower((string)$_SESSION['user']['email'])) : 'guest' ?>" hidden>
    <div class="support-panel__head">
        <div class="support-panel__identity">
            <span class="support-panel__mark" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a4 4 0 0 1-4 4H8l-5 3V7a4 4 0 0 1 4-4h10a4 4 0 0 1 4 4z"/><path d="M8 9h8m-8 4h5"/></svg></span>
            <div><strong id="support-title"><?= e($__profile['short_name']) ?> Support</strong><span>Automated assistant</span></div>
        </div>
        <button type="button" class="btn btn-outline btn-sm" id="support-clear" hidden>New chat</button>
        <button type="button" class="support-panel__close" aria-label="Close support">×</button>
    </div>
    <p class="sr-only" id="support-feedback" role="status"></p>
    <div class="support-panel__body" id="support-log" role="log" aria-label="Conversation" tabindex="0">
        <p class="support-panel__intro">How can we help?</p>
        <?php $directoryOwner=false; $directoryProgrammes=$__modules['campaigns']; require app_path('views/partials/chat-directory.php'); ?>
    </div>
    <form class="support-panel__form" id="support-form">
        <input type="hidden" name="_csrf" value="<?= e($_SESSION['csrf_token'] ?? '') ?>">
        <div id="support-taskbar" class="support-taskbar">
            <button id="support-browse" type="button" hidden aria-controls="support-directory" aria-expanded="false">Browse site</button>
            <details id="support-prompts" class="support-prompts" open>
                <summary>Quick questions</summary>
                <div class="support-starters" role="group" aria-label="Send a suggested question">
                    <?php if ($__modules['campaigns']): ?>
                    <button type="button" class="btn btn-outline btn-sm" data-support-prompt="<?= e(\App\Services\SupportBotService::PROGRAMS_PROMPT) ?>">What services are available?</button>
                    <?php endif; ?>
                    <button type="button" class="btn btn-outline btn-sm" data-support-prompt="<?= e(\App\Services\SupportBotService::CONSULTATION_PROMPT) ?>">How do I request a consultation?</button>
                    <?php if (!empty($_SESSION['user']['email'])): ?>
                        <button type="button" class="btn btn-outline btn-sm" data-support-prompt="My support tickets">Check my support tickets</button>
                    <?php endif; ?>
                </div>
            </details>
        </div>
        <div class="support-panel__label sr-only">
            <label for="support-message">Your message</label>
            <span id="support-shortcut">Ctrl or Cmd + Enter to send</span>
        </div>
        <div class="support-panel__compose">
            <textarea id="support-message" name="message" rows="1" placeholder="Ask a question…" maxlength="2000" aria-describedby="support-shortcut" aria-keyshortcuts="Control+Enter Meta+Enter" required></textarea>
            <button class="btn btn-primary" type="submit">Send</button>
        </div>
        <div class="support-save-row">
            <label class="support-archive-consent"><input type="checkbox" name="archive_session" value="1" aria-describedby="support-archive-hint"> Save chat for follow-up</label>
            <a href="/privacy#support-privacy">Privacy</a>
        </div>
        <small id="support-archive-hint" class="support-archive-hint">Saving<?= !empty($_SESSION['user']['email']) ? ' or sending a ticket' : '' ?> shares chat and tool activity with our team. Keep records, passwords and codes private.</small>
        <div class="support-panel__links">
            <a href="/contact#contact-form">Contact us</a>
            <?php if ($__handoff): ?>
                <button type="button" id="support-whatsapp-toggle" aria-expanded="false" aria-controls="support-whatsapp-review">WhatsApp</button>
            <?php endif; ?>
            <?php if (!empty($_SESSION['user']['email'])): ?>
                <button class="support-panel__handoff" type="submit" value="ticket" aria-describedby="support-archive-hint" title="Share this conversation and request with our team">Send to team</button>
            <?php else: ?>
                <a href="/login">Sign in for tickets</a>
            <?php endif; ?>
        </div>
    </form>
    <?php if ($__handoff): ?>
    <section id="support-whatsapp-review" aria-labelledby="support-whatsapp-title" data-destination="<?= e($__handoff['url']) ?>" hidden>
        <h3 id="support-whatsapp-title">Review your WhatsApp message</h3>
        <label for="support-whatsapp-topic">Choose a topic</label>
        <select id="support-whatsapp-topic" aria-describedby="support-whatsapp-message support-whatsapp-privacy">
            <?php foreach (['general'=>'General question', 'fees'=>'Fees and payment', 'consultation'=>'Consultation', 'programmes'=>'Programmes', 'support'=>'Support request'] as $topic => $label): ?>
                <?php if (isset($__handoff['topics'][$topic])): ?>
                    <option value="<?= e($topic) ?>" data-message="<?= e($__handoff['topics'][$topic]) ?>"><?= e($label) ?></option>
                <?php endif; ?>
            <?php endforeach; ?>
        </select>
        <p id="support-whatsapp-message" aria-live="polite"></p>
        <p id="support-whatsapp-privacy">Only this draft opens in WhatsApp. Your chat stays here. You can edit the message there before sending. Leave out private details.</p>
        <p id="support-whatsapp-error" role="alert" hidden>We couldn’t confirm the WhatsApp destination. Reload this page or <a href="/contact#contact-form">contact our team</a>.</p>
        <div class="support-whatsapp-actions">
            <button type="button" id="support-whatsapp-open" class="btn btn-primary">Open WhatsApp</button>
            <button type="button" id="support-whatsapp-cancel" class="btn btn-outline">Cancel</button>
        </div>
    </section>
    <?php endif; ?>
</section>
<?php endif; ?>

<?php if (!$__authPage): ?>
<?php if ($__ticket !== ''): ?>
<aside id="audience-choice" class="audience-choice" data-ticket="<?= e($__ticket) ?>" data-csrf="<?= e($_SESSION['csrf_token']) ?>" aria-label="Optional site measurement" hidden>
    <strong>Help us improve this site</strong>
    <p>Allow this site to count page views and booking clicks? We save daily totals without visitor profiles. <a href="/privacy#measurement">Privacy settings</a></p>
    <?php if ($__measurement['ga'] !== ''): ?>
        <label><input type="checkbox" name="analytics"> Also share Home and About visits with Google Analytics</label>
    <?php endif; ?>
    <div><button type="button" data-allow>Allow counts</button><button type="button" data-decline>Decline</button></div>
</aside>
<?php endif; ?>
<footer class="site-footer site-footer--contact" role="contentinfo" aria-label="<?= e($__profile['name']) ?> information">
    <div class="container">
        <div class="footer-contact">
            <div>
                <h2><?= e($__profile['name']) ?></h2>
                <?php if ($__profile['footer_description']!==''): ?><p class="footer-desc"><?= e($__profile['footer_description']) ?></p><?php endif; ?>
            </div>
            <div class="footer-actions">
                <a class="footer-contact__action" href="/contact#contact-form">Contact us <span class="action-arrow" aria-hidden="true"></span></a>
                <a class="footer-top-link" href="#top" aria-label="Back to top" title="Back to top"><?php $careIcon='up'; require __DIR__.'/../partials/care-icon.php'; ?></a>
            </div>
        </div>
        <div class="footer-grid">
            <?php if ($__profile['instagram_url']!==''||$__profile['facebook_url']!==''||$__profile['youtube_url']!==''): ?>
            <div>
                <h3 class="footer-heading">Follow <?= e($__profile['short_name']) ?></h3>
                <div class="footer-social" role="group" aria-label="<?= e($__profile['short_name']) ?> social channels">
                    <?php foreach (['instagram'=>'Instagram','facebook'=>'Facebook','youtube'=>'YouTube'] as $careIcon=>$channel):
                        $channelUrl = $__profile[$careIcon.'_url'];
                        if ($channelUrl === '') continue; ?>
                        <a href="<?= e($channelUrl) ?>" aria-label="<?= e($channel) ?>" title="<?= e($channel) ?>" target="_blank" rel="noopener noreferrer">
                            <?php require __DIR__.'/../partials/care-icon.php'; ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
            <?php if ($__footerItems): ?>
            <div class="footer-explore">
                <h3 class="footer-heading">Explore</h3>
                <ul class="footer-links">
                    <?php if ($__modules['campaigns']): ?><li><a href="/campaigns#faq">Service FAQs</a></li><?php endif; ?>
                    <?php foreach ($__footerItems as $__item): ?>
                        <li><a href="<?= e($__item['url']) ?>"><?= e($__item['label']) ?></a></li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <?php endif; ?>
            <?php if ($__blogCats && in_array('blog', array_column($__footerItems, 'key'), true)): ?>
            <div class="footer-topics">
                <h3 class="footer-heading">Blog topics</h3>
                <ul class="footer-links">
                    <?php foreach ($__blogCats as $__cat): ?>
                    <li><a href="/blog/category/<?= e($__cat['slug'] ?? '') ?>"><?= e($__cat['name'] ?? '') ?></a></li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <?php endif; ?>
            <?php if ($__clinicChannels['phones'] || $__profile['public_email'] !== '' || $__profile['address'] !== ''): ?>
            <div class="footer-details">
                <h3 class="footer-heading">Get in touch</h3>
                <ul class="footer-links">
                    <?php foreach (($__clinicChannels['phones']??[]) as $number): ?><li><?php $careIcon='phone'; require __DIR__.'/../partials/care-icon.php'; ?><a href="tel:<?= e($number) ?>"><?= e($number) ?></a></li><?php endforeach; ?>
                    <?php if ($__profile['public_email']!==''): ?><li><?php $careIcon='mail'; require __DIR__.'/../partials/care-icon.php'; ?><a href="mailto:<?= e($__profile['public_email']) ?>"><?= e($__profile['public_email']) ?></a></li><?php endif; ?>
                    <?php if ($__profile['address']!==''): ?><li><?php $careIcon='pin'; require __DIR__.'/../partials/care-icon.php'; ?><span><?= e($__profile['address']) ?></span></li><?php endif; ?>
                </ul>
            </div>
            <?php endif; ?>
        </div>
        <div class="footer-bottom">
            <span>&copy; <?= date('Y') ?> <?= e($__profile['name']) ?></span>
            <div class="footer-legal">
                <a href="/terms">Terms</a>
                <a href="/privacy">Privacy</a>
                <a href="/ai-assistants">AI assistant guide</a>
            </div>
            <?php if ($__referenceSite): ?><span>Developed with ♥️ by <a href="https://mediahub.bapx.in/" target="_blank" rel="noopener noreferrer">@bapxmediahub</a></span><?php endif; ?>
        </div>
    </div>
</footer>
<?php endif; ?>
<div id="toast-container" role="alert" aria-live="polite"></div>
</body>
</html>
