<div class="container cms-public">
<?php if ($document===null): ?>
    <h1>Page temporarily unavailable</h1>
    <p>Please try again shortly. If you need help now, contact our team.</p>
    <a href="/contact#contact-form" class="btn btn-primary">Contact us</a>
<?php else: $preview=false; require __DIR__.'/../partials/cms-page-document.php'; endif; ?>
</div>
