<section class="booking" aria-labelledby="checkout-title">
    <header class="booking-top">
        <h1 id="checkout-title">Consultation payment</h1>
        <a href="/book">Return to booking</a>
    </header>
    <div class="booking-surface">
        <h2><?= e($row['service_title']) ?></h2>
        <p><?= e($row['preferred_date'].' · '.$row['preferred_time'].' · '.$row['timezone']) ?></p>
        <p>Total <strong>INR <?= e(number_format($row['fee_minor']/100,2)) ?></strong></p>
        <p class="booking-note">Complete payment before <?= e((new DateTimeImmutable('@'.$row['expires']))->setTimezone(new DateTimeZone($row['timezone']))->format('g:i:s a T')) ?> to keep this time. A late payment needs clinic review.</p>
        <?php if ($mode === 'test'): ?><p>Test checkout. Use Cashfree test payment details only.</p><?php endif; ?>
        <form data-therapy-checkout method="post" action="/book/pay" data-session="<?= e($paymentSession) ?>" data-mode="<?= $mode === 'test' ? 'sandbox' : 'production' ?>">
            <input type="hidden" name="_csrf" value="<?= e($_SESSION['csrf_token']) ?>">
            <input type="hidden" name="id" value="<?= e($row['id']) ?>">
            <input type="hidden" name="intent" value="verify">
            <p role="status" data-status>Checkout requires JavaScript and access to Cashfree.</p>
            <div class="booking-actions">
                <button type="submit" class="booking-link">Check payment status</button>
                <button type="button" class="booking-primary" data-pay hidden>Open Cashfree →</button>
            </div>
        </form>
        <script src="https://sdk.cashfree.com/js/v3/cashfree.js" defer></script>
        <script src="/assets/therapy-checkout.js?v=2" defer></script>
    </div>
</section>
