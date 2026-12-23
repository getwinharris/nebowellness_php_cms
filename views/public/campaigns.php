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
  </div>
</section>
