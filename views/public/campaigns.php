<section class="campaign-index">
  <div class="container">
    <header class="campaign-index__intro">
      <h1><?= $__referenceSite ? 'Therapy Services' : 'Services' ?></h1>
      <?php if (!empty($pages)): ?>
        <p>Explore <?= count($pages) ?> <?= count($pages) === 1 ? 'service' : 'services' ?> from <?= e($__profile['name']) ?> and <a href="/contact#contact-form">ask about availability</a>.</p>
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
