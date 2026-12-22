<div class="account-layout">
    <?php require __DIR__ . '/_nav.php'; ?>
    <section class="account-content">
        <h1>My therapy requests</h1>
        <?php if (!$requests): ?>
            <p>Requests submitted while signed in appear here. For a guest enquiry, contact our team for an update.</p>
            <a class="btn btn-outline" href="/contact">Contact our team</a>
        <?php endif; ?>
        <?php foreach ($requests as $r):
            $paid = $r['payment_status'] === 'paid';
            $pending = $r['payment_status'] === 'pending' && ($r['payment_provider'] ?? '') === 'cashfree';
            $paymentLabel = match ($r['payment_status']) {
                'paid' => !empty($r['test_payment']) ? 'Test payment received' : 'Paid',
                'pending' => 'Awaiting payment verification',
                'ordering' => 'Checkout started',
                default => 'Unpaid',
            };
        ?>
        <article class="therapy-request">
            <h2><?= e($r['campaign_title']) ?></h2>
            <p><?= e($paid && $r['status'] === 'approved' ? 'Awaiting a confirmed time. Our team will contact you to arrange your session. No further payment is needed.' : ucfirst(str_replace('_', ' ', $r['status']))) ?></p>
            <?php if ($r['status'] === 'cancelled' && $paid && empty($r['test_payment'])): ?><p>Please contact our team to arrange a refund or an alternative session.</p><?php endif; ?>
            <?php if (!empty($r['starts_at'])): ?>
                <p><?= $r['status'] === 'approved' ? 'Proposed time' : 'Session time' ?> · <?= e((new DateTimeImmutable('@'.$r['starts_at']))->setTimezone(new DateTimeZone($r['timezone']))->format('d M Y, g:i a T')) ?></p>
            <?php endif; ?>
            <?php if (!empty($r['fee_paise'])): ?>
                <div class="therapy-fee">
                    <span><?= e($r['fee_description']) ?></span>
                    <strong>INR <?= e(number_format($r['fee_paise']/100, 2)) ?></strong>
                    <span><?= e($paymentLabel) ?></span>
                </div>
                <?php if (!empty($r['receipt_available'])): ?>
                    <a class="btn btn-outline" href="/account/therapy/<?= e(rawurlencode($r['id'])) ?>/receipt"><?= !empty($r['test_payment']) ? 'View test receipt' : 'View payment receipt' ?></a>
                <?php endif; ?>
                <?php if ($pending): ?>
                    <p>If you were charged, check the status and <a href="/contact">contact our team</a> if it is still pending. Do not pay again.</p>
                    <form method="post" action="/account/therapy/<?= e(rawurlencode($r['id'])) ?>/verify">
                        <input type="hidden" name="_csrf" value="<?= e($_SESSION['csrf_token']) ?>">
                        <button type="submit" class="btn">Check payment status</button>
                    </form>
                <?php endif; ?>
                <?php if ($r['status'] === 'approved' && $r['payment_status'] !== 'paid'): ?>
                <?php if ($r['payment_status'] === 'offered' && ($r['eligible_fee'] ?? 0) !== $r['fee_paise']): ?>
                <p>Payment is unavailable. <a href="/contact">Contact our team</a> for an update.</p>
                <?php elseif ($r['starts_at'] <= time()): ?>
                <p>The proposed start has passed. <a href="/contact">Contact our team</a> to arrange a new time for this request.</p>
                <?php else: ?>
                <p>After payment, your session is confirmed if the proposed time is still available. Otherwise our team will arrange a new time with you.</p>
                <form method="post" action="/account/therapy/<?= e(rawurlencode($r['id'])) ?>/pay">
                    <input type="hidden" name="_csrf" value="<?= e($_SESSION['csrf_token']) ?>">
                    <input type="hidden" name="shown_start" value="<?= (int)$r['starts_at'] ?>">
                    <?php if ($r['payment_status'] === 'offered' || ($r['payment_status'] === 'ordering' && ($r['payment_provider'] ?? '') === 'cashfree')): ?>
                        <div class="form-group">
                            <label for="payment-phone-<?= e($r['id']) ?>">Indian mobile number for Cashfree</label>
                            <input id="payment-phone-<?= e($r['id']) ?>" type="tel" name="customer_phone" autocomplete="tel" placeholder="10-digit mobile number" maxlength="20" aria-describedby="payment-note-<?= e($r['id']) ?>" required>
                            <small id="payment-note-<?= e($r['id']) ?>">We share this number with Cashfree to process your payment.</small>
                        </div>
                    <?php endif; ?>
                    <button type="submit" class="btn btn-primary"><?= $pending ? 'Resume checkout' : 'Continue to payment' ?></button>
                </form>
                <?php endif; ?>
                <?php endif; ?>
            <?php endif; ?>
        </article>
        <?php endforeach; ?>
    </section>
</div>
