<?php
use App\Services\CampaignPageService;
// Only the canonical campaign page owns submitted answers and the success receipt.
$embedded = $formPrefix !== 'campaign';
$formState = $embedded ? [] : ($_SESSION['campaign_form'] ?? []);
if (($formState['slug'] ?? '') !== $campaign['slug']) $formState = [];
else unset($_SESSION['campaign_form']);
// Preserve a pending submission's receipt or validation errors across a schedule change.
if (!empty($__bookable) && !$formState): ?>
  <section class="campaign-booking<?= $embedded ? ' campaign-booking--embedded' : '' ?>" id="<?= e($formPrefix) ?>-enquiry" aria-labelledby="<?= $embedded ? e($formPrefix).'-programme ' : '' ?><?= e($formPrefix) ?>-booking-title">
    <div class="campaign-booking__inner<?= $embedded ? '' : ' container' ?>">
      <div>
        <?php if ($embedded): ?><p class="campaign-booking__programme" id="<?= e($formPrefix) ?>-programme"><?= e($campaign['title']) ?></p><?php endif; ?>
        <h2 id="<?= e($formPrefix) ?>-booking-title">Ready to get started?</h2>
        <p>See consultation fees and find a time that works for you.</p>
      </div>
      <a class="btn btn-primary" href="/book">Book a consultation <span class="action-arrow" aria-hidden="true"></span></a>
    </div>
  </section>
<?php return; endif;
$quote = CampaignPageService::paymentSnapshot($campaign);
$price = $quote['payment_enabled'] ? \App\Services\ConsultationFeeService::price(['amount_minor' => $quote['payment_fee_paise'], 'currency' => 'INR'], currencyCode: true) : '';
if (empty($formState['success'])) {
    $submissionToken = bin2hex(random_bytes(16));
    $_SESSION['campaign_tokens'][$campaign['slug']][$submissionToken] = CampaignPageService::enquirySnapshot($campaign);
    $_SESSION['campaign_tokens'][$campaign['slug']] = array_slice($_SESSION['campaign_tokens'][$campaign['slug']], -20, null, true);
}
$formValues = $formState['values'] ?? [];
$customFields = is_array($campaign['form_fields'] ?? null) ? $campaign['form_fields'] : [];
$copy = static fn(string $field, string $fallback): string => trim((string)($campaign[$field] ?? '')) ?: $fallback;
?>
  <section class="campaign-enquiry<?= $embedded ? ' cms-enquiry' : '' ?>" id="<?= e($formPrefix) ?>-enquiry" aria-labelledby="<?= $embedded ? e($formPrefix).'-programme ' : '' ?><?= e($formPrefix) ?>-form-title">
    <div class="campaign-enquiry__layout<?= $embedded ? '' : ' container' ?>">
      <div class="campaign-enquiry__intro">
        <?php if ($embedded): ?><a class="cms-programme-link" id="<?= e($formPrefix) ?>-programme" href="/campaigns/<?= e($campaign['slug']) ?>"><?= e($campaign['title']) ?> <span class="action-arrow" aria-hidden="true"></span></a><?php endif; ?>
        <?php if (!$embedded): ?>
          <a class="campaign-enquiry__service" href="#campaign-introduction"><?= e($campaign['title']) ?> <span aria-hidden="true">↑</span></a>
        <?php endif; ?>
        <h2 id="<?= e($formPrefix) ?>-form-title"><?= e($copy('form_title', CampaignPageService::FORM_DEFAULTS['form_title'])) ?></h2><p><?= e($copy('form_intro', CampaignPageService::FORM_DEFAULTS['form_intro'])) ?></p><p class="campaign-enquiry__note"><?= e(CampaignPageService::FORM_NOTE) ?></p></div>
      <div class="campaign-enquiry__card">
      <?php if (!empty($formState['success'])): ?>
        <p class="campaign-form-success" role="status"><?= e($copy('form_success', 'Thank you. Our team has received your enquiry and will contact you soon.')) ?></p>
        <?php if (($_SESSION['user']['role'] ?? '') === 'customer'): ?><a class="campaign-text-link" href="/account/therapy">View my therapy requests</a><?php endif; ?>
      <?php else: ?>
        <?php if (!empty($formState['errors'])): ?><div role="alert" class="campaign-form-errors"><?php foreach ($formState['errors'] as $error): ?><p><?= e($error) ?></p><?php endforeach; ?></div><?php endif; ?>
        <?php if ($price !== ''): ?>
          <p class="campaign-enquiry__account">The programme fee is <strong><?= e($price) ?></strong>. No payment is taken now. Signed-in customers can pay online after our team approves their request and proposes a time.</p>
        <?php endif; ?>
        <?php if (empty($_SESSION['user'])): ?><p class="campaign-enquiry__account"><a href="/login?programme=<?= e(rawurlencode($campaign['slug'])) ?>">Sign in</a> before sending to track your request<?= $price !== '' ? ' and pay online after approval' : '' ?>. Guests can send enquiries only.</p><?php endif; ?>
        <form method="post" aria-labelledby="<?= e($formPrefix) ?>-<?= $embedded ? 'programme' : 'form-title' ?>" action="/campaigns/<?= e(rawurlencode($campaign['slug'])) ?>/enquire" class="contact-form">
          <?php if (!empty($campaign['form_require_otp'])): ?>
            <noscript><p class="verification-note">Enable JavaScript to request a verification code or <a href="/contact">contact our team</a>.</p></noscript>
          <?php endif; ?>
          <input type="hidden" name="submission_token" value="<?= e($submissionToken) ?>">
          <input type="hidden" name="_csrf" value="<?= e($_SESSION['csrf_token'] ??= bin2hex(random_bytes(16))) ?>">
          <div class="contact-form__row">
            <div class="form-group"><label for="<?= e($formPrefix) ?>-name">Name</label><input id="<?= e($formPrefix) ?>-name" name="name" autocomplete="name" maxlength="150" value="<?= e($formValues['name'] ?? '') ?>" required></div>
            <div class="form-group"><label for="<?= e($formPrefix) ?>-email">Email</label><input id="<?= e($formPrefix) ?>-email" name="email" type="email" autocomplete="email" maxlength="254" value="<?= e($formValues['email'] ?? '') ?>" required></div>
          </div>
          <?php if (($campaign['form_phone'] ?? '') !== 'hidden'): ?><div class="form-group"><label for="<?= e($formPrefix) ?>-phone">Phone<?= ($campaign['form_phone'] ?? '') === 'required' ? '' : ' (optional)' ?></label><input id="<?= e($formPrefix) ?>-phone" name="phone" type="tel" autocomplete="tel" maxlength="40" value="<?= e($formValues['phone'] ?? '') ?>" <?= ($campaign['form_phone'] ?? '') === 'required' ? 'required' : '' ?>></div><?php endif; ?>
          <?php if (($campaign['form_message'] ?? '') !== 'hidden'): ?><div class="form-group"><label for="<?= e($formPrefix) ?>-message">Message<?= ($campaign['form_message'] ?? '') === 'required' ? '' : ' (optional)' ?></label><textarea id="<?= e($formPrefix) ?>-message" name="message" rows="4" maxlength="5000" <?= ($campaign['form_message'] ?? '') === 'required' ? 'required' : '' ?>><?= e($formValues['message'] ?? '') ?></textarea></div><?php endif; ?>
          <?php foreach ($customFields as $field): if (!is_array($field)) continue; $key=preg_replace('/[^a-z0-9_]/','',strtolower((string)($field['key']??''))); if ($key==='') continue; $type=(string)($field['type']??'text'); $label=(string)($field['label']??$key); ?>
            <div class="form-group<?= $type === 'checkbox' ? ' campaign-field--checkbox' : '' ?>"><label for="<?= e($formPrefix) ?>-custom-<?= e($key) ?>"><?= e($label) ?><?= empty($field['required']) ? ' (optional)' : '' ?></label>
            <?php $customValue=(string)($formValues['custom'][$key]??''); ?>
            <?php if ($type==='textarea'): ?><textarea id="<?= e($formPrefix) ?>-custom-<?= e($key) ?>" name="custom[<?= e($key) ?>]" rows="4" maxlength="2000" <?= !empty($field['required'])?'required':'' ?>><?= e($customValue) ?></textarea>
            <?php elseif ($type==='select'): ?><select id="<?= e($formPrefix) ?>-custom-<?= e($key) ?>" name="custom[<?= e($key) ?>]" <?= !empty($field['required'])?'required':'' ?>><option value="">Choose an option</option><?php foreach (($field['options']??[]) as $option): ?><option value="<?= e((string)$option) ?>" <?= $customValue===(string)$option?'selected':'' ?>><?= e((string)$option) ?></option><?php endforeach; ?></select>
            <?php elseif ($type==='checkbox'): ?><input id="<?= e($formPrefix) ?>-custom-<?= e($key) ?>" type="checkbox" name="custom[<?= e($key) ?>]" value="Yes" <?= $customValue==='Yes'?'checked':'' ?> <?= !empty($field['required'])?'required':'' ?>>
            <?php else: ?><input id="<?= e($formPrefix) ?>-custom-<?= e($key) ?>" type="<?= in_array($type,['email','tel'],true)?e($type):'text' ?>" name="custom[<?= e($key) ?>]" maxlength="2000" value="<?= e($customValue) ?>" <?= !empty($field['required'])?'required':'' ?>><?php endif; ?></div>
          <?php endforeach; ?>
          <?php if (!empty($campaign['form_require_otp'])): ?>
            <div class="form-group email-otp" data-otp-context="campaign:<?= e($campaign['slug']) ?>" data-email-input="<?= e($formPrefix) ?>-email">
              <label for="<?= e($formPrefix) ?>-email-otp">Email verification code</label>
              <div class="contact-form__row">
                <input id="<?= e($formPrefix) ?>-email-otp" name="email_otp" autocomplete="one-time-code" aria-describedby="<?= e($formPrefix) ?>-otp-status" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required placeholder="6-digit code">
                <button class="btn btn-secondary otp-send" type="button">Send code</button>
              </div>
              <small class="otp-status" id="<?= e($formPrefix) ?>-otp-status" role="status">We will send the code to the email address above.</small>
            </div>
          <?php endif; ?>
          <p class="campaign-enquiry__privacy">We use these details to respond to this enquiry. <a href="/privacy">Privacy policy</a></p>
          <button class="btn btn-primary" type="submit"><?= e($copy('form_button', CampaignPageService::FORM_DEFAULTS['form_button'])) ?></button>
        </form>
      <?php endif; ?>
      </div>
    </div>
  </section>
