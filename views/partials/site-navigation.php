<?php
/** The service owns destination validation and module visibility. Keep a single native menu for both drawer modes. */
if ($__navigation['unavailable']): ?>
    <p class="nav-unavailable" role="status">Some menu links are temporarily unavailable. You can still contact us below.</p>
<?php endif; ?>
<?php foreach ($__navItems as $__index => $__item):
    $__key = $__item['key'];
    $__url = $__item['url'];
    $__group = $__item['group'];
    $__branch = $__key === 'programs' || ($__key === 'blog' && $__blogCats !== []);
    $__icon = match ($__key) {
        'focus' => 'focus', 'services' => 'clinician', 'workplace' => 'workplace',
        'about', 'home' => 'leaf', 'team' => 'people', 'support' => 'message',
        default => 'program',
    };
    if ($__group !== '' && $__group !== ($__navItems[$__index - 1]['group'] ?? '')): ?>
        <details class="nav-branch">
            <summary class="nav-item"><span class="nav-item__label"><?php $careIcon='program'; require __DIR__.'/care-icon.php'; ?> <?= e($__group) ?></span> <span aria-hidden="true">›</span></summary>
            <div class="nav-branch__links" id="menu-group-<?= (int)$__index ?>">
    <?php endif; ?>
    <?php if ($__branch): ?>
        <details class="nav-branch">
            <summary class="nav-item<?= $__key === 'blog' && ($currentPath === '/blog' || str_starts_with($currentPath, '/blog/')) ? ' nav-item--current' : '' ?>"><span class="nav-item__label"><?php $careIcon=$__icon; require __DIR__.'/care-icon.php'; ?> <?= e($__item['label']) ?></span> <span aria-hidden="true">›</span></summary>
            <div class="nav-branch__links" id="menu-<?= e($__key) ?>">
                <?php if ($__key === 'programs'): ?>
                    <a class="nav-item" href="<?= e($__url) ?>" data-programs-nav><?= e($__item['label'] === 'Programs' ? 'Our Programs' : $__item['label']) ?></a>
                    <?php
                    $__programNav = [];
                    try {
                        $__programNav = \App\Services\CampaignPageService::programAreas($programs ?? \App\Services\CampaignPageService::homepagePrograms((new \App\Services\CampaignPageService())->newestPublished()));
                    } catch (\Throwable) { error_log('Programme navigation unavailable.'); }
                    foreach ($__programNav as $__area => $__label): ?>
                        <a class="nav-item" href="/#programs-<?= e($__area) ?>" data-programs-nav><?= e($__label) ?></a>
                    <?php endforeach; ?>
                <?php else: ?>
                    <a class="nav-item" href="<?= e($__url) ?>"<?= $currentPath === $__url ? ' aria-current="page"' : '' ?>><?= e($__item['label'] === 'Blog' ? 'All blog articles' : $__item['label']) ?></a>
                    <?php foreach ($__blogCats as $__cat): $__categoryUrl = '/blog/category/' . ($__cat['slug'] ?? ''); ?>
                        <a class="nav-item" href="<?= e($__categoryUrl) ?>"<?= $currentPath === $__categoryUrl ? ' aria-current="page"' : '' ?>><?= e($__cat['name'] ?? '') ?></a>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </details>
    <?php else:
        $__current = $currentPath === $__url || (in_array($__key, ['services', 'blog'], true) && str_starts_with($currentPath, $__url . '/'));
        // Home and fragment links share a pathname. The existing hash listener marks just the matching link.
        $__syncHash = $__url === '/' || str_contains($__url, '#');
    ?>
        <a class="nav-item" href="<?= e($__url) ?>"<?= $__current ? ' aria-current="page"' : '' ?><?= $__syncHash ? ' data-programs-nav' : '' ?>><span class="nav-item__label"><?php $careIcon=$__icon; require __DIR__.'/care-icon.php'; ?> <?= e($__item['label']) ?></span></a>
    <?php endif; ?>
    <?php if ($__group !== '' && $__group !== ($__navItems[$__index + 1]['group'] ?? '')): ?>
            </div>
        </details>
    <?php endif; ?>
<?php endforeach; ?>
