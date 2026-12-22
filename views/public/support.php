<section class="section support-page">
    <div class="container">
        <div class="support-page__intro">
            <span class="eyebrow serif-accent">Support</span>
            <h1 class="section__title">How can we help?</h1>
            <p class="lede">Find service information and ways to reach <?= e($__profile['name']) ?>.</p>
            <div class="support-page__actions">
                <button class="btn btn-primary" type="button" id="support-page-launch" aria-controls="support-panel" aria-expanded="false" hidden>Chat with <?= e($__profile['short_name']) ?> Support</button>
                <a href="/contact#contact-form" class="btn btn-outline">Contact us</a>
            </div>
        </div>

        <div class="support-grid">
            <?php if (!empty($supportNav)): ?>
                <?php foreach ($supportNav as $section): ?>
                <article class="support-card">
                    <h2><?= e($section['section'] ?? '') ?></h2>
                    <ul>
                        <?php foreach ($section['links'] ?? [] as $link): ?>
                        <li>
                            <a href="<?= e($link['path'] ?? '#') ?>"><?= e($link['label'] ?? $link['path'] ?? '') ?> <span aria-hidden="true">↗</span></a>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                </article>
                <?php endforeach; ?>
            <?php else: ?>
            <?php if ($__modules['campaigns']): ?>
            <article class="support-card">
                <h2>Explore programs</h2>
                <p>Browse our <a href="/campaigns">available services</a> and send an enquiry.</p>
            </article>
            <?php endif; ?>
            <?php if ($__modules['blog']): ?>
            <article class="support-card">
                <h2>Read the journal</h2>
                <p>Read the latest <a href="/blog">articles and updates</a> from our team.</p>
            </article>
            <?php endif; ?>
            <article class="support-card">
                <h2>Talk to a person</h2>
                <ul>
                    <?php if ($__profile['public_email'] !== ''): ?><li><a href="mailto:<?= e($__profile['public_email']) ?>"><?= e($__profile['public_email']) ?></a></li><?php endif; ?>
                    <?php foreach ($__clinicChannels['phones'] as $number): ?><li><a href="tel:<?= e($number) ?>"><?= e($number) ?></a></li><?php endforeach; ?>
                    <li><a href="/contact#contact-form">Send an enquiry</a></li>
                </ul>
            </article>
            <?php endif; ?>
        </div>
    </div>
</section>
