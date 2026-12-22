<?php
$cashfreeMode = ($secrets['cashfree_mode'] ?? '') === 'live' ? 'live' : 'test';
$cashfreeUnavailable = !empty($secrets['cashfree_unavailable']);
?>
<section class="admin-card" id="cashfree" aria-labelledby="cashfree-title">
    <h2 id="cashfree-title">Cashfree Payments</h2>
    <p>Enable payment and set the price under Campaigns → Edit. Customers can pay after their request is approved. Existing Razorpay orders keep their original gateway.</p>
    <?php if ($cashfreeUnavailable): ?>
        <p role="alert">Payment credentials are unavailable. Check private key storage before changing settings.</p>
    <?php else: ?>
    <form method="post" action="/admin/integrations/save" class="admin-form">
        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
        <input type="hidden" name="cashfree_revision" value="<?= e($secrets['cashfree_revision'] ?? 'new') ?>">
        <p>Enter the App ID and secret together. Leave both blank to keep the saved pair. A connection check uses the saved pair and never creates an order.</p>
        <?php foreach (['test'=>'Sandbox', 'live'=>'Live'] as $env=>$label):
            $prefix = 'cashfree_'.$env.'_';
            $configured = !empty($secrets[$prefix.'app_id']) && !empty($secrets[$prefix.'secret_key']);
        ?>
        <fieldset class="cashfree-pair">
            <legend><?= $label ?> · <?= $configured ? 'Saved' : 'Not configured' ?></legend>
            <div class="admin-form__row">
                <label><?= $label ?> App ID<input type="password" autocomplete="new-password" maxlength="160" name="<?= $prefix ?>app_id"></label>
                <label><?= $label ?> secret key<input type="password" autocomplete="new-password" maxlength="256" name="<?= $prefix ?>secret_key"></label>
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
    <form method="post" action="/admin/integrations/save" class="cashfree-storage">
        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
        <input type="hidden" name="cashfree_action" value="storage">
        <p>Check private key storage before entering credentials. This creates a private key on first use and does not contact Cashfree.</p>
        <button type="submit" class="btn btn-outline">Check private storage</button>
    </form>
    <?php foreach (['test'=>'Sandbox', 'live'=>'Live'] as $env=>$label):
        if (empty($secrets['cashfree_'.$env.'_secret_key'])) continue; ?>
        <form method="post" action="/admin/integrations/save" class="cashfree-check">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="cashfree_action" value="check_<?= $env ?>">
            <button type="submit" class="btn btn-outline">Check saved <?= strtolower($label) ?> connection</button>
        </form>
    <?php endforeach; ?>
    <?php endif; ?>
</section>
