<section class="not-found-page">
    <div class="container">
        <div class="not-found-shell reveal">
            <div class="not-found-mark" aria-hidden="true">
                <span>404</span>
            </div>
            <div class="not-found-copy">
                <span class="eyebrow serif-accent">Page not found</span>
                <h1>The path you opened is not available.</h1>
                <p class="lede">Return to <?= e($__profile['name']) ?> or contact our team for help finding the right page.</p>
                <div class="not-found-actions">
                    <a href="/" class="btn btn-primary">Home</a>
                    <?php if (!empty($__modules['blog']) && str_starts_with($currentPath ?? '', '/blog/')): ?>
                        <a href="/blog" class="btn btn-outline">Back to journal</a>
                    <?php endif; ?>
                    <?php if ($__modules['campaigns']): ?><a href="/campaigns" class="btn btn-outline">Services</a><?php endif; ?>
                    <a href="/contact" class="btn btn-ghost">Contact</a>
                </div>
            </div>
        </div>
    </div>
</section>
