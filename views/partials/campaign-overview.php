<?php
/** The owner preview and public page share only the overview, never the live enquiry form. */
$markdown = new \App\Services\MarkdownRenderer();
try {
    $detail = \App\Services\CampaignPageService::visibleDetail($campaign);
} catch (\DomainException) {
    // A damaged extension must not remove the original published guidance.
    if (is_string($campaign['body'] ?? null)) echo $markdown->render($campaign['body']);
    echo '<p role="status">Additional programme details are temporarily unavailable.</p>';
    return;
}
echo $markdown->render($detail['body']);
$headingTag = 'h2';
foreach ($detail['sections'] as $section) {
    require __DIR__ . '/cms-text-section.php';
}
