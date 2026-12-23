<?php
$headingTag=($preview??false)?'h3':'h2';
$titleTag=($preview??false)?'h2':'h1';
$markdown=new \App\Services\MarkdownRenderer();
$needsCampaignOtp=false;
if ($preview && !empty($pageForms)) {
    $__bookable = \App\Services\AppointmentService::publicLinks((new \App\Services\SettingsService())->public())['services'];
}
$dynamicService=null;$itemTag=($preview??false)?'h4':'h3';
?>
<article class="cms-document">
    <<?= $titleTag ?> class="cms-document-title"><?= e($document['title']) ?></<?= $titleTag ?>>
    <?php if ($document['description']!==''): ?><p class="cms-document-description"><?= e($document['description']) ?></p><?php endif; ?>
    <?php foreach ($document['sections'] as $section): if (!$section['visible']) continue; $c=$section['content'];
        if (in_array($section['type'], ['rich_text', 'faq'], true)) {
            require __DIR__ . '/cms-text-section.php';
            continue;
        }
        if ($section['type']==='enquiry_form') {
            $source = $pageForms[$c['campaign_id']] ?? null;
            if ($source === null) { ?>
                <section class="cms-section cms-form-unavailable" id="section-<?= e($section['id']) ?>">
                    <?php if ($preview): ?><p role="status"><?= $c['campaign_id']==='' ? 'Choose a programme and save the draft to preview its form.' : 'This form is unavailable. Choose another published programme or hide the section.' ?></p>
                    <?php else: ?><p>Enquiries are unavailable here. <a href="/contact">Contact our team</a> for help.</p><?php endif; ?>
                </section>
            <?php } elseif ($preview && !empty($__bookable)) { ?>
                <section class="cms-section cms-form-preview" id="section-<?= e($section['id']) ?>">
                    <h3><?= e($source['title']) ?></h3>
                    <p>Book a consultation</p>
                    <small>Online booking is available. Visitors will see a button to open the booking calendar.</small>
                </section>
            <?php } elseif ($preview) { ?>
                <section class="cms-section cms-form-preview" id="section-<?= e($section['id']) ?>">
                    <h3><?= e($source['title']) ?></h3>
                    <p><?= e(trim($source['form_title']??'') ?: \App\Services\CampaignPageService::FORM_DEFAULTS['form_title']) ?></p>
                    <p><?= e(trim($source['form_intro']??'') ?: \App\Services\CampaignPageService::FORM_DEFAULTS['form_intro']) ?></p>
                    <dl><?php foreach ($source['questions'] as $question): ?>
                        <div><dt><?= e($question['label']) ?></dt>
                        <dd><?= e(\App\Services\CampaignPageService::FIELD_TYPES[$question['type']]) ?> · <?= $question['required']?'Required':'Optional' ?>
                            <?php if ($question['type']==='select'): ?><br><?= e(implode(' · ', $question['options'])) ?><?php endif; ?>
                        </dd></div>
                    <?php endforeach; ?></dl>
                    <?php if (!empty($source['form_require_otp'])): ?><p>Email verification required</p><?php endif; ?>
                    <?php if ($fee=\App\Services\CampaignPageService::paymentFee($source)): ?><p>Fee after approval · <?= e(\App\Services\ConsultationFeeService::price(['amount_minor'=>$fee,'currency'=>'INR'], currencyCode: true)) ?></p><?php endif; ?>
                    <p>Button · <?= e(trim($source['form_button']??'') ?: \App\Services\CampaignPageService::FORM_DEFAULTS['form_button']) ?></p>
                    <small>Preview only. Enquiries go to this programme when the page is published.</small>
                </section>
            <?php } else {
                $needsCampaignOtp = $needsCampaignOtp || (empty($__bookable) && !empty($source['form_require_otp']));
                (static function (array $campaign, string $formPrefix, array $__bookable): void {
                    require __DIR__.'/campaign-enquiry.php';
                })($source, 'section-'.$section['id'], $__bookable ?? []);
            }
            continue;
        }
        $dynamic=null;
        if (\App\Services\CmsDynamicSectionService::supports($section['type'])) {
            $dynamicService??=new \App\Services\CmsDynamicSectionService();
            $dynamic=$dynamicService->resolve($section['type'],(int)$c['display_limit']);
            if ($dynamic['state']==='disabled'&&empty($preview)) continue;
        }
    ?>
        <section class="cms-section cms-section--<?= e($section['type']) ?>" id="section-<?= e($section['id']) ?>">
            <?php if ($c['heading']!==''): ?><<?= $headingTag ?>><?= e($c['heading']) ?></<?= $headingTag ?>><?php endif; ?>
            <?php if ($section['type']==='image_text' && $c['image_url']!==''): ?><img loading="lazy" src="<?= e($c['image_url']) ?>" alt="<?= e($c['image_alt']) ?>"><?php endif; ?>
            <?php if ($section['type']==='image_text'): ?><div class="cms-markdown"><?= $markdown->render($c['body']) ?></div>
            <?php elseif ($c['body']!==''): ?><p class="cms-section-copy"><?= e($c['body']) ?></p><?php endif; ?>
            <?php if ($dynamic!==null): require __DIR__.'/cms-dynamic-section.php'; endif; ?>
            <?php if ($section['type']==='cta' && $c['link_url']!=='' && $c['link_label']!==''): ?><a class="btn btn-primary" href="<?= e($c['link_url']) ?>"><?= e($c['link_label']) ?></a><?php endif; ?>
        </section>
    <?php endforeach; ?>
</article>
<?php if ($needsCampaignOtp): ?><script src="/assets/email-otp.js?v=<?= filemtime(app_path('assets/email-otp.js')) ?>" defer></script><?php endif; ?>
