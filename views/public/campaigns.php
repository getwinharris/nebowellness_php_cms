<section class="campaign-index">
  <div class="container">
    <header class="campaign-index__intro">
      <h1><?= $__referenceSite ? 'Therapy Services' : 'Services' ?></h1>
      <?php if (!empty($pages)): ?>
        <div class="campaign-index__actions">
          <?php if (count($pages) > 1): ?>
            <details class="service-directory">
              <summary>All services (<?= count($pages) ?>)</summary>
              <nav aria-label="All services">
                <?php foreach ($pages as $service): ?>
                  <a href="/campaigns/<?= e(rawurlencode($service['slug'])) ?>">
                    <?= e($service['title']) ?><span class="action-arrow" aria-hidden="true"></span>
                  </a>
                <?php endforeach; ?>
              </nav>
            </details>
          <?php endif; ?>
          <a href="<?= !empty($__bookable) ? '/book' : '/contact#contact-form' ?>"><?= !empty($__bookable) ? 'Book a consultation' : 'Ask about availability' ?> <span class="action-arrow" aria-hidden="true"></span></a>
        </div>
      <?php endif; ?>
    </header>
    <?php if (empty($pages)): ?>
      <div class="campaign-empty">
        <h2>Ask us about services</h2>
        <p>Contact our team to ask which programs are currently available.</p>
        <a class="btn btn-primary" href="/contact#contact-form">Contact us</a>
      </div>
    <?php else: ?>
      <?php $therapyProducts = $pages; $therapyCatalogPage = true; require __DIR__ . '/../partials/therapy-products.php'; ?>
    <?php endif; ?>
    <section id="faq" class="service-answers" aria-labelledby="service-questions">
      <h2 id="service-questions">Frequently asked questions</h2>
      <div>
        <h3>How do I choose a program?</h3>
        <p>If you’re unsure which program fits your needs, <a href="/contact#contact-form">ask the team</a>.</p>
        <?php if (!empty($__bookable)): ?>
          <h3>Where can I see consultation fees and available times?</h3>
          <p><a href="/book">Open the booking page</a> to compare fees and session lengths. Choose a consultation to view available dates and times.</p>
          <h3>Does selecting a time confirm my appointment?</h3>
          <p>No. Review your details and complete any required payment. Look for your booking confirmation before making plans.</p>
        <?php else: ?>
          <h3>How can I arrange a consultation?</h3>
          <p><a href="/contact#contact-form">Send an enquiry</a> about the program you’re interested in. The team can discuss fees and availability. An enquiry does not reserve a time.</p>
        <?php endif; ?>
      </div>
    </section>
  </div>
</section>
