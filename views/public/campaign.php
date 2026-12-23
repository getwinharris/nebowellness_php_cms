<?php
use App\Services\CampaignPageService;
$bookingOpen = !empty($__bookable);
$ctaUrl = trim((string)($campaign['cta_url'] ?? ''));
if ($ctaUrl === '' || !str_starts_with($ctaUrl, '/') || str_starts_with($ctaUrl, '//')) $ctaUrl = '/contact';
$ctaLabel = trim((string)($campaign['cta_label'] ?? '')) ?: 'Talk to our team';
$quote = CampaignPageService::paymentSnapshot($campaign);
$price = $quote['payment_enabled'] ? \App\Services\ConsultationFeeService::price(['amount_minor' => $quote['payment_fee_paise'], 'currency' => 'INR'], currencyCode: true) : '';
$summary = trim((string)($campaign['summary'] ?? ''));
ob_start();
require __DIR__ . '/../partials/campaign-overview.php';
$overview = trim(ob_get_clean());
?>
<article class="campaign-page">
  <header class="campaign-hero" id="campaign-introduction" tabindex="-1">
    <div class="campaign-hero__inner">
      <a class="campaign-hero__back" href="/campaigns"><span aria-hidden="true">←</span> All services</a>
      <h1><?= e($campaign['title']) ?></h1>
      <?php if ($summary !== ''): ?><p class="campaign-hero__summary"><?= e($summary) ?></p><?php endif; ?>
      <?php if (!empty($campaign['homepage_program']) && trim((string)($campaign['program_duration'] ?? '')) !== ''): ?>
        <p class="campaign-hero__duration"><span>Program duration</span><strong><?= e((string)$campaign['program_duration']) ?></strong></p>
      <?php endif; ?>
      <?php if ($price !== ''): ?>
        <p class="campaign-hero__duration"><span>Programme fee</span><strong><?= e($price) ?></strong></p>
      <?php endif; ?>
      <div class="campaign-hero__actions">
        <?php if ($bookingOpen): ?>
          <a class="btn btn-primary" href="/book">Book a consultation <span class="action-arrow" aria-hidden="true"></span></a>
        <?php else: ?>
          <a class="btn btn-primary" href="#campaign-enquiry">Enquire about this program</a>
        <?php endif; ?>
        <?php if ($overview !== ''): ?><a class="campaign-text-link" href="#campaign-overview">Program details <span aria-hidden="true">↓</span></a><?php endif; ?>
      </div>
    </div>
    <?php $campaignImage = CampaignPageService::editorialImage($campaign); if ($campaignImage !== ''): ?>
    <div class="campaign-hero__media">
      <img class="campaign-hero__image" src="<?= e($campaignImage) ?>" alt="" loading="eager" fetchpriority="high" data-therapy-image>
    </div>
    <?php endif; ?>
  </header>
  <nav class="container campaign-outline" data-program-outline aria-label="Explore this program" hidden>
    <p class="campaign-outline__label">Explore this program</p>
    <ul class="campaign-outline__links"></ul>
  </nav>
  <div class="container campaign-page__layout<?= $overview === '' ? ' campaign-page__layout--steps-only' : '' ?>" id="campaign-overview">
    <?php if ($overview !== ''): ?><div class="campaign-page__body"><?= $overview ?></div><?php endif; ?>
    <aside class="campaign-page__aside" aria-labelledby="campaign-steps-title">
      <h2 id="campaign-steps-title">What happens next</h2>
      <ol class="campaign-steps" role="list">
        <?php if ($bookingOpen): ?>
        <li><strong>Choose a consultation</strong><span>Compare session lengths and fees.</span></li>
        <li><strong>Pick a date and time</strong><span>Choose an available slot on the calendar.</span></li>
        <li><strong>Review and confirm</strong><span>Enter your details and check your appointment before confirming.</span></li>
        <?php else: ?>
        <li><strong>Send your enquiry</strong><span>Share your contact details with our team.</span></li>
        <li><strong>Talk with the team</strong><span>Ask about availability, fees and whether the program fits your needs.</span></li>
        <?php endif; ?>
      </ol>
      <div class="campaign-page__actions">
        <?php if ($bookingOpen): ?>
        <a class="btn btn-primary" href="/book">Book a consultation <span class="action-arrow" aria-hidden="true"></span></a>
        <?php else: ?>
        <a class="btn btn-primary" href="#campaign-enquiry">Enquire about this program</a>
        <a class="campaign-text-link" href="<?= e($ctaUrl) ?>"><?= e($ctaLabel) ?> <span class="action-arrow" aria-hidden="true"></span></a>
        <?php endif; ?>
      </div>
    </aside>
  </div>
  <?php $formPrefix = 'campaign'; require __DIR__.'/../partials/campaign-enquiry.php'; ?>
</article>
<?php if ((!$bookingOpen || !empty($formState)) && !empty($campaign['form_require_otp'])): ?><script src="/assets/email-otp.js?v=<?= filemtime(app_path('assets/email-otp.js')) ?>" defer></script><?php endif; ?>
