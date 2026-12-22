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
            <a class="support-privacy-link" href="/privacy#support-privacy">How support conversations are handled</a>
        </header>

        <nav class="support-grid" aria-label="Support topics">
            <?php
            if (empty($supportNav)) {
                $contactLinks = [];
                if ($__profile['public_email'] !== '') {
                    $contactLinks[] = ['path'=>'mailto:' . $__profile['public_email'], 'label'=>$__profile['public_email']];
                }
                foreach ($__clinicChannels['phones'] as $number) {
                    $contactLinks[] = ['path'=>'tel:' . $number, 'label'=>$number];
                }
                $contactLinks[] = ['path'=>'/contact#contact-form', 'label'=>'Send an enquiry'];
                $supportNav = [['section'=>'Contact us', 'links'=>$contactLinks]];

                $browseLinks = [];
                if ($__modules['campaigns']) $browseLinks[] = ['path'=>'/campaigns', 'label'=>'Browse services'];
                if ($__modules['blog']) $browseLinks[] = ['path'=>'/blog', 'label'=>'Read the journal'];
                if ($browseLinks) $supportNav[] = ['section'=>'Explore', 'links'=>$browseLinks];

                if (empty($_SESSION['user'])) {
                    $supportNav[] = ['section'=>'Your account', 'links'=>[
                        ['path'=>'/login', 'label'=>'Sign in'],
                        ['path'=>'/register', 'label'=>'Create an account'],
                    ]];
                } elseif (($_SESSION['user']['role'] ?? '') === 'customer') {
                    $supportNav[] = ['section'=>'Your account', 'links'=>[
                        ['path'=>'/account/therapy', 'label'=>'Service requests'],
                        ['path'=>'/account/dashboard/orders', 'label'=>'Past receipts'],
                        ['path'=>'/account/dashboard/install', 'label'=>'Install the app'],
                    ]];
                }
            }
            ?>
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
        </nav>
    </div>
</section>
