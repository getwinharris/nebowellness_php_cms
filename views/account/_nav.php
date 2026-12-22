<?php
$accountPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$receiptDetail = str_starts_with($accountPath, '/account/orders/');
$therapyDetail = str_starts_with($accountPath, '/account/therapy/');
?>
<nav class="account-nav" aria-label="Account navigation">
    <a href="/account/dashboard/orders"<?= $accountPath === '/account/dashboard/orders' ? ' aria-current="page"' : ($receiptDetail ? ' aria-current="location"' : '') ?>>Past receipts</a>
    <?php if (($_SESSION['user']['role'] ?? '') === 'customer'): ?>
        <a href="/account/therapy"<?= $accountPath === '/account/therapy' ? ' aria-current="page"' : ($therapyDetail ? ' aria-current="location"' : '') ?>>Therapy requests</a>
    <?php endif; ?>
    <a href="/account/dashboard/install"<?= $accountPath === '/account/dashboard/install' ? ' aria-current="page"' : '' ?>>Install App</a>
    <a href="/">Back to Home</a>
</nav>
