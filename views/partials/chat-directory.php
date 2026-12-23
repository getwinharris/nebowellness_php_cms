<?php
// One anonymous public directory for the two chat surfaces. No session data or model tools.
$directoryId = $directoryOwner ? 'agent' : 'support';
$directoryBooking = $directoryOwner
    ? \App\Services\AppointmentService::publicLinks((new \App\Services\SettingsService())->public())['services']
    : ($__bookable ?? []);
$directoryTopics = [
    'programmes'=>['Programmes', 'm3 8 9-5 9 5-9 5-9-5Zm0 4 9 5 9-5M3 16l9 5 9-5'],
    'fees'=>['Fees', 'M3 6h18v13H3zM3 10h18M7 15h4'],
    'practitioners'=>['Team', 'M14 8a4 4 0 1 1-8 0 4 4 0 0 1 8 0ZM3 20v-1a5 5 0 0 1 5-5h4a5 5 0 0 1 5 5v1M17 5a3.5 3.5 0 0 1 0 6.5M19 14a5 5 0 0 1 3 5v1'],
];
?>
<section class="chat-directory <?= $directoryId ?>-directory" id="<?= $directoryId ?>-directory" aria-label="Published information" <?= $directoryBooking ? 'data-booking-open' : '' ?> hidden>
    <div class="chat-directory__header">
        <strong>Browse without AI</strong>
        <?php if ($directoryOwner): ?>
        <button type="button" id="agent-directory-close">Back to chat</button>
        <?php endif; ?>
    </div>
    <div class="chat-directory__topics">
        <?php foreach ($directoryTopics as $directoryKey=>[$directoryLabel,$directoryIcon]): if ($directoryKey==='programmes' && !$directoryProgrammes) continue; ?>
        <button type="button" data-directory="<?= $directoryKey ?>" aria-controls="<?= $directoryId ?>-records" aria-expanded="false">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" aria-hidden="true"><path d="<?= $directoryIcon ?>"/></svg>
            <?= $directoryLabel ?>
        </button>
        <?php endforeach; ?>
    </div>
    <div class="chat-directory__records" id="<?= $directoryId ?>-records" hidden></div>
</section>
