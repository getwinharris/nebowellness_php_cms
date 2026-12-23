<div class="account-layout">
    <?php require __DIR__ . '/_nav.php'; ?>
    <section class="account-content">
        <a class="text-link" href="/book/calendar?visit=<?= e($row['id']) ?>" download>Add this visit to calendar</a>
        <h1>Before your consultation</h1>
        <p><?= e($row['service_title'].' · '.$row['preferred_date'].' · '.$row['preferred_time'].' '.$row['timezone']) ?></p>
        <p>Only share information you want the clinic team to review before this visit. For urgent care, contact emergency services.</p>
        <?php if ($error): ?><p role="alert"><?= e($error) ?></p><?php endif; ?>
        <form method="post" action="/account/intake" class="booking-intake">
            <input type="hidden" name="_csrf" value="<?= e($_SESSION['csrf_token']) ?>">
            <input type="hidden" name="id" value="<?= e($row['id']) ?>">
            <label for="intake-notes">What would you like to discuss? Include any relevant history or recent changes.</label>
            <textarea id="intake-notes" name="notes" rows="7" maxlength="2000" autocomplete="off" required><?= e($notes) ?></textarea>
            <label><input type="checkbox" name="consent" value="1" required> I agree to share these notes with the clinic team for this appointment.</label>
            <button type="submit" class="btn btn-primary">Save intake</button>
        </form>
    </section>
</div>
