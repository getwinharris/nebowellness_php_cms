<?php
    // Use only topics already published by this site's navigation.
    $topic = (string)($meta['category'] ?? '');
    $topicNames = array_column($__blogCats ?? [], 'name', 'slug');
    $topicName = trim((string)($topicNames[$topic] ?? ''));
    $schemaBase = rtrim(\App\Services\SeoService::publicUrl('/'), '/');
    $schemaUrl = $schemaBase . '/blog/' . rawurlencode($slug ?? '');
    $schemaImage = $seo['og_image'] ?? '';
    $schema = [
        '@context' => 'https://schema.org',
        '@graph' => [
            [
                '@type' => 'BreadcrumbList',
                'itemListElement' => [
                    ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => $schemaBase],
                    ['@type' => 'ListItem', 'position' => 2, 'name' => 'Blog', 'item' => $schemaBase . '/blog'],
                    ['@type' => 'ListItem', 'position' => 3, 'name' => $meta['title'] ?? 'Post', 'item' => $schemaUrl],
                ],
            ],
            [
                '@type' => 'Article',
                'headline' => $meta['title'] ?? '',
                'description' => $meta['seo_description'] ?? $meta['excerpt'] ?? '',
                'image' => $schemaImage,
                'datePublished' => $meta['published_at'] ?? '',
                'dateModified' => $meta['updated_at'] ?? $meta['published_at'] ?? '',
                'author' => !empty($meta['author'])
                    ? ['@type' => 'Person', 'name' => $meta['author']]
                    : ['@type' => 'Organization', 'name' => $__profile['name']],
                'publisher' => [
                    '@type' => 'Organization',
                    'name' => $__profile['name'],
                ],
                'mainEntityOfPage' => $schemaUrl,
            ],
        ],
    ];
    $schema['@graph'][1] = array_filter($schema['@graph'][1], static fn($value) => $value !== '');
?>
<?= \App\Services\SeoService::jsonLdScript($schema) ?>
<section class="blog-post-page blog-article">
  <div class="container">
    <nav class="breadcrumbs blog-article__breadcrumbs" aria-label="Breadcrumb">
      <a href="/blog">Journal</a><span aria-hidden="true">/</span>
      <?php if ($topicName !== ''): ?>
        <a href="/blog/category/<?= e(rawurlencode($topic)) ?>"><?= e($topicName) ?></a>
      <?php else: ?><span><?= e($topic ?: 'Article') ?></span><?php endif; ?>
    </nav>

    <article class="blog-post">
      <header class="blog-post__header">
        <?php if (!empty($meta['category'])): ?><span class="eyebrow serif-accent"><?= e($topicName ?: $topic) ?></span><?php endif; ?>
        <h1><?= e($meta['title'] ?? '') ?></h1>
        <?php if (!empty($meta['excerpt'])): ?><p class="blog-post__dek"><?= e($meta['excerpt']) ?></p><?php endif; ?>
        <div class="blog-post__meta">
          <?php if (!empty($meta['published_at'])): ?>
            <time datetime="<?= e($meta['published_at']) ?>"><?= e(date('F j, Y', strtotime($meta['published_at']))) ?></time>
          <?php endif; ?>
          <?php if (!empty($meta['author'])): ?>
            <span class="blog-post__author">By <?= e($meta['author']) ?></span>
          <?php endif; ?>
        </div>
      </header>

      <?php $articleImage = $meta['image'] ?? $meta['og_image'] ?? ($__referenceSite ? '/assets/images/nebo-programs.webp' : ''); if ($articleImage !== ''): ?>
      <figure class="blog-post__featured"><img src="<?= e($articleImage) ?>" alt="<?= e($meta['image_alt'] ?? '') ?>" loading="eager"></figure>
      <?php endif; ?>

      <div class="blog-post__content">
        <?= $content ?>
      </div>
      <?php $sourceUrl = trim((string)($meta['source_url'] ?? '')); $sourceScheme = parse_url($sourceUrl, PHP_URL_SCHEME); ?>
      <?php if ($sourceUrl !== '' && ($sourceUrl[0] === '/' || in_array($sourceScheme, ['http', 'https'], true))): ?>
      <p class="blog-post__source"><span>Related page</span><a href="<?= e($sourceUrl) ?>">Open the page shown in this guide</a></p>
      <?php endif; ?>
    </article>

    <?php if (!empty($__bookable)): ?>
    <aside class="blog-post__cta">
      <div><h2>Plan your consultation</h2><p>Compare session lengths, fees and available times.</p></div>
      <a href="/book" class="btn btn-primary">Book a consultation <span class="action-arrow" aria-hidden="true"></span></a>
    </aside>
    <?php elseif ($__modules['campaigns']): ?>
    <aside class="blog-post__cta">
      <div><span class="eyebrow"><?= e($__profile['short_name']) ?> programs</span><h2>Explore your next step</h2><p>Explore our services and ask the team which option fits your goals.</p></div>
      <a href="/#programs" class="btn btn-primary">Explore programs</a>
    </aside>
    <?php endif; ?>
  </div>
</section>
