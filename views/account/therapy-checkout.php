<?php
$cashfree = ($request['payment_provider'] ?? '') === 'cashfree';
$provider = $cashfree ? 'Cashfree' : 'Razorpay';
$test = $request['payment_mode'] === 'test';
?>
<div class="account-layout">
    <?php require __DIR__ . '/_nav.php'; ?>
    <section class="account-content account-checkout">
        <h1>Pay for your therapy session</h1>
        <p><?= e($request['campaign_title']) ?> · <?= e($request['fee_description']) ?></p>
        <p>Proposed time · <?= e((new DateTimeImmutable('@'.$request['starts_at']))->setTimezone(new DateTimeZone($request['timezone']))->format('d M Y, g:i a T')) ?></p>
        <p>We confirm your session after payment if the time is still available. Otherwise our team will arrange a new time with you.</p>
        <p><strong>Total · INR <?= e(number_format($request['fee_paise']/100,2)) ?></strong></p>
        <?php if ($test): ?><p>Test checkout. Use <?= e($provider) ?> test payment details only.</p><?php endif; ?>
        <form data-therapy-checkout method="post" action="/account/therapy/<?= e(rawurlencode($request['id'])) ?>/verify"
            <?php if ($cashfree): ?>
                data-session="<?= e($paymentSession) ?>" data-mode="<?= $test ? 'sandbox' : 'production' ?>"
            <?php else: ?>
                data-key="<?= e($key) ?>" data-order="<?= e($request['order_id']) ?>" data-amount="<?= (int)$request['fee_paise'] ?>"
            <?php endif; ?>>
            <input type="hidden" name="_csrf" value="<?= e($_SESSION['csrf_token']) ?>">
            <?php if (!$cashfree): ?>
                <input type="hidden" name="razorpay_payment_id"><input type="hidden" name="razorpay_order_id"><input type="hidden" name="razorpay_signature">
            <?php endif; ?>
            <button type="button" class="btn btn-primary" data-pay hidden>Open <?= e($provider) ?></button>
            <p role="status" data-status>Checkout requires JavaScript and access to <?= e($provider) ?>.</p>
            <?php if ($cashfree): ?><button type="submit" class="btn">Check payment status</button><?php endif; ?>
        </form>
        <a class="account-back" href="/account/therapy">Return to my requests</a>
        <?php if ($cashfree): ?>
            <script src="https://sdk.cashfree.com/js/v3/cashfree.js" defer></script>
        <?php else: ?>
            <script src="https://checkout.razorpay.com/v1/checkout.js" defer></script>
        <?php endif; ?>
        <script src="/assets/therapy-checkout.js?v=2" defer></script>
    </section>
</div>
