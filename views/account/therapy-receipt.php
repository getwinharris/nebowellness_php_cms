<div class="account-layout invoice-page">
    <?php require __DIR__ . '/_nav.php'; ?>
    <section class="account-content invoice-sheet">
        <a href="/account/therapy" class="account-back no-print">Return to my requests</a>
        <div class="invoice-head">
            <div>
                <span class="eyebrow"><?= e($__profile['name']) ?></span>
                <h1><?= $receipt['test'] ? 'Test payment receipt' : 'Service payment receipt' ?></h1>
            </div>
            <button class="btn btn-outline no-print" type="button" data-print-invoice hidden>Print receipt</button>
        </div>
        <?php if ($receipt['test']): ?><p><strong>Sandbox simulation. No money was collected.</strong></p><?php endif; ?>
        <div class="invoice-totals">
            <p><?= $receipt['test'] ? 'Test amount' : 'Amount received' ?> <strong>INR <?= e(number_format($receipt['fee_paise']/100, 2)) ?></strong></p>
            <p>Payment provider <strong><?= e($receipt['provider']) ?></strong></p>
            <?php if ($receipt['reference_suffix'] !== ''): ?>
                <p>Payment reference <strong>Ending in <?= e($receipt['reference_suffix']) ?></strong></p>
            <?php endif; ?>
        </div>
        <p>This receipt records the original payment. It does not confirm a session time or show subsequent refunds.</p>
        <p class="no-print">Check <a href="/account/therapy">your requests</a> for scheduling updates.</p>
    </section>
</div>
<script src="/assets/account-invoice.js?v=<?= filemtime(app_path('assets/account-invoice.js')) ?>" defer></script>
