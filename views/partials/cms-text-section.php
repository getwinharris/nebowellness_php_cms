<?php
/** Shared visible, validated rich text and FAQ section. */
$c = $section['content'];
?>
<section class="cms-section cms-section--<?= e($section['type']) ?>" id="section-<?= e($section['id']) ?>">
    <?php if ($section['type'] === 'faq'): ?>
        <details><summary><?= e($c['heading'] === '' ? 'Question' : $c['heading']) ?></summary><div class="cms-markdown"><?= $markdown->render($c['body'], $section['id']) ?></div></details>
    <?php else: ?>
        <?php if ($c['heading'] !== ''): ?><<?= $headingTag ?> id="section-heading-<?= e($section['id']) ?>"><?= e($c['heading']) ?></<?= $headingTag ?>><?php endif; ?>
        <div class="cms-markdown"><?= $markdown->render($c['body'], $section['id']) ?></div>
    <?php endif; ?>
</section>
