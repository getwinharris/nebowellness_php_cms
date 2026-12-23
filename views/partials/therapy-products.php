<?php
use App\Services\CampaignPageService;
$serviceFacts = static function (array $service): string {
    $duration = !empty($service['homepage_program']) ? trim((string)($service['program_duration'] ?? '')) : '';
    $fee = CampaignPageService::paymentFee($service);
    $price = $fee ? \App\Services\ConsultationFeeService::price(['amount_minor'=>$fee, 'currency'=>'INR'], currencyCode: true) : '';
    return implode(' · ', array_filter([$duration, $price]));
};
$featuredProduct = $therapyProducts[0];
$isCatalog = !empty($therapyCatalogPage);
$cardTag = $isCatalog ? 'a' : 'article';
$otherServices = array_slice($therapyProducts, 1);
$featuredUrl = '/campaigns/' . rawurlencode($featuredProduct['slug']);
?>
<div class="therapy-grid<?= count($therapyProducts) === 1 ? ' therapy-grid--single' : '' ?>">
    <<?= $cardTag ?> class="therapy-feature"<?php if ($isCatalog): ?> href="<?= e($featuredUrl) ?>" aria-label="View service: <?= e($featuredProduct['title']) ?>"<?php endif; ?>>
        <?php $featuredImage = CampaignPageService::editorialImage($featuredProduct); if ($featuredImage !== ''): ?>
        <img src="<?= e($featuredImage) ?>" alt="" loading="<?= $isCatalog ? 'eager' : 'lazy' ?>"<?= $isCatalog ? ' fetchpriority="high"' : '' ?> data-therapy-image>
        <?php endif; ?>
        <div class="therapy-feature__body">
            <span class="therapy-feature__label">Featured service</span>
            <?php if ($isCatalog): ?>
                <h2><?= e($featuredProduct['title']) ?></h2>
            <?php else: ?>
                <h3><a href="<?= e($featuredUrl) ?>"><?= e($featuredProduct['title']) ?></a></h3>
            <?php endif; ?>
            <p><?= e($featuredProduct['summary'] ?? '') ?></p>
            <?php if (($facts = $serviceFacts($featuredProduct)) !== ''): ?><p class="therapy-facts"><?= e($facts) ?></p><?php endif; ?>
            <?php if ($isCatalog): ?>
                <span class="therapy-product__link">View service <span class="action-arrow" aria-hidden="true"></span></span>
            <?php else: ?>
                <?php if (!empty($__bookable)): ?>
                <a class="therapy-product__link" href="/book">Book a consultation <span class="action-arrow" aria-hidden="true"></span></a>
                <?php else: ?>
                <a class="therapy-product__link" href="<?= e($featuredUrl) ?>#campaign-enquiry" aria-label="Request a session for <?= e($featuredProduct['title']) ?>">Request a session <span class="action-arrow" aria-hidden="true"></span></a>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </<?= $cardTag ?>>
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
                <?php foreach ($otherServices as $product): $serviceUrl = '/campaigns/' . rawurlencode($product['slug']); ?>
                    <<?= $cardTag ?> class="therapy-product"<?php if ($isCatalog): ?> href="<?= e($serviceUrl) ?>" aria-label="View service: <?= e($product['title']) ?>"<?php endif; ?>>
                        <?php $serviceImage = CampaignPageService::editorialImage($product); if ($serviceImage !== ''): ?>
                        <div class="therapy-product__media">
                            <img src="<?= e($serviceImage) ?>" alt="" loading="lazy" decoding="async" data-therapy-image>
                        </div>
                        <?php endif; ?>
                        <div class="therapy-product__body">
                            <?php if ($isCatalog): ?>
                                <h2><?= e($product['title']) ?></h2>
                            <?php else: ?>
                                <h3><a href="<?= e($serviceUrl) ?>"><?= e($product['title']) ?></a></h3>
                            <?php endif; ?>
                            <p><?= e($product['summary'] ?? '') ?></p>
                            <?php if (($facts = $serviceFacts($product)) !== ''): ?><p class="therapy-facts"><?= e($facts) ?></p><?php endif; ?>
                            <?php if ($isCatalog): ?>
                                <span class="therapy-product__link">View service <span class="action-arrow" aria-hidden="true"></span></span>
                            <?php else: ?>
                                <a class="therapy-product__link" href="<?= e($serviceUrl) ?>" aria-label="View service: <?= e($product['title']) ?>">View service <span class="action-arrow" aria-hidden="true"></span></a>
                            <?php endif; ?>
                        </div>
                    </<?= $cardTag ?>>
                <?php endforeach; ?>
            </div>
        </div>
    <?php endif; ?>
</div>
