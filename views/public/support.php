<section class="section support-page">
    <div class="container">
        <header class="support-page__intro">
            <span class="eyebrow"><?= e($__profile['name']) ?> support</span>
            <h1 class="section__title">How can we help?</h1>
            <p class="lede">Ask the automated assistant a question, or send a message directly to our team.</p>
            <div class="support-page__actions">
                <button class="btn btn-primary" type="button" id="support-page-launch" aria-controls="support-panel" aria-expanded="false" hidden>Open chat</button>
                <a href="/contact#contact-form" class="btn btn-outline">Contact the team</a>
            </div>
        </header>

        <nav class="support-grid" aria-label="Support topics">
            <?php if (!empty($supportNav)): ?>
                <?php foreach ($supportNav as $section): ?>
                <article class="support-card">
                    <h2><?= e($section['section'] ?? '') ?></h2>
                    <ul>
                        <?php foreach ($section['links'] ?? [] as $link): ?>
                        <li>
                            <a href="<?= e($link['path'] ?? '#') ?>"><?= e($link['label'] ?? $link['path'] ?? '') ?> <svg width="16" height="16" viewBox="0 0 16 16" aria-hidden="true"><path d="M3 8h10m-4-4 4 4-4 4" stroke="currentColor" stroke-width="1.5" fill="none"/></svg></a>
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
        </nav>
    </div>
</section>
