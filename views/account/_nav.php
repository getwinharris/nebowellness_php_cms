<?php
$accountPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$receiptDetail = str_starts_with($accountPath, '/account/orders/');
$therapyDetail = str_starts_with($accountPath, '/account/therapy/');
?>
<nav class="account-nav" aria-label="Account navigation">
    <span class="account-nav__title">Your account</span>
    <?php if (($_SESSION['user']['role'] ?? '') === 'customer'): ?>
        <a href="/account/therapy"<?= $accountPath === '/account/therapy' ? ' aria-current="page"' : ($therapyDetail ? ' aria-current="location"' : '') ?>>
            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M5 5h14a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2ZM7 3v4m10-4v4M3 10h18M8 15h3m3 0h2"/></svg>
            Therapy requests</a>
    <?php endif; ?>
    <a href="/account/dashboard/orders"<?= $accountPath === '/account/dashboard/orders' ? ' aria-current="page"' : ($receiptDetail ? ' aria-current="location"' : '') ?>>
            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M5 3h14v18l-3-2-4 2-4-2-3 2ZM9 8h6m-6 5h4"/></svg>
            Past receipts</a>
    <a href="/account/dashboard/install"<?= $accountPath === '/account/dashboard/install' ? ' aria-current="page"' : '' ?>>
            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12m-5-5 5 5 5-5M4 16v4h16v-4"/></svg>
            Install App</a>
    <a href="/">
            <svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M3 11 12 3l9 8M5 10v11h5v-7h4v7h5V10"/></svg>
            Back to Home</a>
</nav>
