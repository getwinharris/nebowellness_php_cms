<?php
$credentialInput ??= require __DIR__ . '/_credential-input.php';
$cashfreeMode = ($secrets['cashfree_mode'] ?? '') === 'live' ? 'live' : 'test';
$cashfreeUnavailable = !empty($secrets['cashfree_unavailable']);
$cashfreePairs = ['test'=>'Sandbox', 'live'=>'Live'];
$cashfreeSaved = [];
foreach ($cashfreePairs as $env=>$label) {
    $cashfreeSaved[$env] = !empty($secrets['cashfree_'.$env.'_app_id']) && !empty($secrets['cashfree_'.$env.'_secret_key']);
}
?>
<section class="admin-card" id="cashfree" data-owner-area="Cashfree payments" tabindex="-1" aria-labelledby="cashfree-title">
    <h2 id="cashfree-title">Cashfree Payments</h2>
    <?= $__feedback['cashfree'] ?? '' ?>
    <?php if ($cashfreeUnavailable): ?>
        <p role="alert">Payment credentials are unavailable. Check private key storage before changing settings.</p>
    <?php else: ?>
    <div class="cashfree-status">
        <div class="cashfree-mode">
            <strong><?= $cashfreeMode === 'live' ? 'Live checkout selected' : 'Sandbox selected' ?></strong>
            <span><?= $cashfreeMode === 'live' ? 'Paid consultations use the live gateway. A connection check does not take payment.' : 'Live Cashfree payments are off.' ?></span>
        </div>
        <?php foreach (['live','test'] as $env): ?>
            <div class="cashfree-state">
                <strong>
                    <?php if ($cashfreeSaved[$env]): ?>
                        <svg width="20" height="20" viewBox="0 0 20 20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="10" cy="10" r="8.5"/><path d="m6 10 3 3 5-6"/></svg>
                    <?php endif; ?>
                    <?= $cashfreePairs[$env] ?> credentials <?= $cashfreeSaved[$env] ? 'saved' : 'not configured' ?>
                </strong>
                <?php if ($cashfreeSaved[$env]): ?>
                    <?php $check = $cashfreeChecks[$env] ?? null; ?>
                    <?php if (is_array($check)): ?>
                        <span class="connection-result" data-result="<?= e($check['result']) ?>">
                            <?= e(\App\Services\CashfreeConnection::LABELS[$check['result']]) ?>
                        </span>
                        <span>Last checked <time datetime="<?= e($check['checked_at']) ?>"><?= e(date('d M Y, H:i T', strtotime($check['checked_at']))) ?></time></span>
                    <?php else: ?>
                        <span><?= $check === false ? 'Check history unavailable' : 'Not checked since the last Cashfree save' ?></span>
                    <?php endif; ?>
                    <form method="post" action="/admin/integrations/save" class="cashfree-check">
                        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                        <input type="hidden" name="cashfree_action" value="check_<?= $env ?>">
                        <button type="submit" class="btn btn-outline">Check saved <?= strtolower($cashfreePairs[$env]) ?> connection</button>
                    </form>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>
    <p>Saved App IDs and secret keys stay hidden. Leave both fields blank to keep a pair, or enter both to replace it. Checking a connection never creates an order.</p>
    <form method="post" action="/admin/integrations/save" class="admin-form">
        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
        <input type="hidden" name="cashfree_revision" value="<?= e($secrets['cashfree_revision'] ?? 'new') ?>">
        <?php foreach ($cashfreePairs as $env=>$label):
            $prefix = 'cashfree_'.$env.'_';
            $configured = $cashfreeSaved[$env];
        ?>
        <fieldset class="cashfree-pair">
            <legend><?= $label ?> · <?= $configured ? 'Saved' : 'Not configured' ?></legend>
            <div class="admin-form__row">
                <label><?= $label ?> App ID<?php $credentialInput($prefix.'app_id', $configured, 160); ?></label>
                <label><?= $label ?> secret key<?php $credentialInput($prefix.'secret_key', $configured, 256); ?></label>
            </div>
            <p>Webhook <code><?= e(\App\Services\SeoService::publicUrl('/payment/therapy/cashfree/webhook/'.$env)) ?></code></p>

        </fieldset>
        <?php endforeach; ?>
        <div class="admin-form__row">
            <label>Checkout environment
                <select name="cashfree_mode">
                    <option value="test" <?= $cashfreeMode==='test'?'selected':'' ?>>Sandbox</option>
                    <option value="live" <?= $cashfreeMode==='live'?'selected':'' ?>>Live payments</option>
                </select>
            </label>
            <label>Separate sandbox site origin<input type="url" name="cashfree_test_origin" placeholder="https://staging.example.org" value="<?= e($secrets['cashfree_test_origin'] ?? '') ?>"></label>
        </div>
        <?php if ($cashfreeMode!=='live'): ?><label class="cashfree-confirm"><input type="checkbox" name="confirm_live" value="1"> I confirm switching to real payments if Live is selected.</label><?php endif; ?>
        <input type="hidden" name="cashfree_action" value="save">
        <button type="submit" class="btn btn-primary">Save Cashfree settings</button>
    </form>
    <p>For scheduled appointments, open <a href="/admin/settings#consultation-catalogue">Consultation fees</a>.
        Set the price and select <strong>Require online payment</strong> for each consultation you want paid at booking.</p>
    <?php if (!empty($__modules['campaigns'])): ?>
        <p>Set a price and enable payment for each programme in <a href="/admin/campaigns">Campaign Pages</a> → Edit. Customers can pay after approval.</p>
    <?php else: ?>
        <p>Campaign Pages is off. Enable it in <a href="/admin/settings#site-modules">Site Settings</a> to manage programme prices.</p>
    <?php endif; ?>
    <p>Existing Razorpay orders keep their original gateway.</p>
    <form method="post" action="/admin/integrations/save" class="cashfree-storage">
        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
        <input type="hidden" name="cashfree_action" value="storage">
        <p>Check private key storage before entering credentials. This creates a private key on first use and does not contact Cashfree.</p>
        <button type="submit" class="btn btn-outline">Check private storage</button>
    </form>
    <?php endif; ?>
</section>
