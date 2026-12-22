<?php
use App\Services\CampaignPageService;
$featuredProduct = $therapyProducts[0];
$isCatalog = !empty($therapyCatalogPage);
$productHeading = $isCatalog ? 'h2' : 'h3';
$otherServices = array_slice($therapyProducts, 1);
$featuredUrl = '/campaigns/' . rawurlencode($featuredProduct['slug']);
?>
<div class="therapy-grid<?= count($therapyProducts) === 1 ? ' therapy-grid--single' : '' ?>">
    <article class="therapy-feature">
        <?php $featuredImage = CampaignPageService::editorialImage($featuredProduct); if ($featuredImage !== ''): ?>
        <img src="<?= e($featuredImage) ?>" alt="" loading="<?= $isCatalog ? 'eager' : 'lazy' ?>"<?= $isCatalog ? ' fetchpriority="high"' : '' ?> data-therapy-image>
        <?php endif; ?>
        <div class="therapy-feature__body">
            <span class="therapy-feature__label">Featured service</span>
            <<?= $productHeading ?>><a href="<?= e($featuredUrl) ?>"><?= e($featuredProduct['title']) ?></a></<?= $productHeading ?>>
            <p><?= e($featuredProduct['summary'] ?? '') ?></p>
            <?php if ($isCatalog): ?>
                <a class="therapy-product__link" href="<?= e($featuredUrl) ?>" aria-label="View service: <?= e($featuredProduct['title']) ?>">View service <span class="action-arrow" aria-hidden="true"></span></a>
            <?php else: ?>
                <a class="therapy-product__link" href="<?= e($featuredUrl) ?>#campaign-enquiry" aria-label="Request a session for <?= e($featuredProduct['title']) ?>">Request a session <span class="action-arrow" aria-hidden="true"></span></a>
            <?php endif; ?>
        </div>
    </article>
    <?php if ($otherServices): ?>
        <div class="therapy-services">
            <?php if (!$isCatalog): ?>
                <div class="therapy-services__heading">
                    <p>More services</p>
                    <div class="therapy-services__controls">
                        <button type="button" class="rail-control" data-rail-prev="service-rail" aria-controls="service-rail" aria-label="Previous service" hidden>←</button>
                        <button type="button" class="rail-control" data-rail-next="service-rail" aria-controls="service-rail" aria-label="Next service" hidden>→</button>
                    </div>
                </div>
            <?php endif; ?>
            <div class="therapy-grid__older"<?= !$isCatalog ? ' id="service-rail" role="region" aria-label="More services" data-editorial-rail data-overflow-controls' : '' ?>>
                <?php foreach ($otherServices as $product): ?>
                    <article class="therapy-product">
                        <?php $serviceImage = CampaignPageService::editorialImage($product); if ($serviceImage !== ''): ?>
                        <div class="therapy-product__media">
                            <img src="<?= e($serviceImage) ?>" alt="" loading="lazy" decoding="async" data-therapy-image>
                        </div>
                        <?php endif; ?>
                        <div class="therapy-product__body">
                            <<?= $productHeading ?>><a href="/campaigns/<?= e(rawurlencode($product['slug'])) ?>"><?= e($product['title']) ?></a></<?= $productHeading ?>>
                            <p><?= e($product['summary'] ?? '') ?></p>
                            <a class="therapy-product__link" href="/campaigns/<?= e(rawurlencode($product['slug'])) ?>" aria-label="View service: <?= e($product['title']) ?>">View service <span class="action-arrow" aria-hidden="true"></span></a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>
</div>
