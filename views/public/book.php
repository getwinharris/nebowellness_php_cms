<?php
$fees = $booking['fees'];
$requested = is_string($_GET['service'] ?? null) ? $_GET['service'] : '';
$selected = in_array($requested,array_column($fees,'id'),true) ? $requested : ($fees[0]['id'] ?? '');
$channel = $booking['verification'];
$channelLabel = ['sms'=>'SMS','whatsapp'=>'WhatsApp','email'=>'email'][$channel] ?? 'email';
$labels = ['Consultation','Date & time','Your details','Review','Confirmation'];
?>
<section class="booking" aria-labelledby="booking-title" data-booking="<?= e(json_encode($booking,JSON_THROW_ON_ERROR)) ?>">
    <header class="booking-top">
        <h1 id="booking-title">Book a consultation</h1>
        <a href="/contact#contact-form">Ask a question <span class="action-arrow" aria-hidden="true"></span></a>
    </header>
    <?php if ($booking['error'] || (!$fees && !$booking['current'])): ?>
        <p class="booking-note"><?= e($booking['error'] ?: 'Online appointments are currently closed.') ?> <a href="/contact#contact-form">Contact the clinic</a></p>
    <?php else: ?>
    <noscript>Enable JavaScript to check live availability, or <a href="/contact#contact-form">contact the clinic to arrange a visit</a>.</noscript>
    <ol class="booking-progress" aria-label="Booking progress">
        <?php foreach ($labels as $n=>$label): ?>
        <li <?= !$n?'aria-current="step"':'' ?>><span><?= $n+1 ?></span><strong><?= e($label) ?></strong></li>
        <?php endforeach; ?>
    </ol>
    <div class="booking-surface">
        <p id="book-error" role="alert" tabindex="-1" hidden></p>
        <div class="booking-note booking-pair" id="book-held" hidden>
            <span>Time reserved · <strong id="book-when"></strong></span>
            <strong id="book-countdown" role="timer" aria-label="Time remaining"></strong>
        </div>
        <section data-book-step="1" aria-labelledby="book-choice">
            <h2 id="book-choice" tabindex="-1">Choose your consultation</h2>
            <div class="booking-cards" role="radiogroup" aria-labelledby="book-choice">
            <?php foreach ($fees as $fee): ?>
                <label class="booking-card">
                    <input type="radio" name="service_id" value="<?= e($fee['id']) ?>" aria-label="<?= e($fee['title'].' · '.$fee['price'].' · '.$fee['duration']) ?>" <?= $fee['id']===$selected?'checked':'' ?>>
                    <span class="booking-type"><?= e($fee['badge'] ?: $fee['duration']) ?></span>
                    <strong class="booking-name"><?= e($fee['title']) ?></strong>
                    <span class="booking-cost"><?php if ($fee['currency']==='INR'): ?><svg class="booking-inr" viewBox="0 0 16 20" role="img" aria-label="₹"><path d="M1 2h14M1 6h14M3 2c9 0 9 9 0 9H2l8 8" stroke="currentColor" stroke-width="2" fill="none"/></svg><?= e(substr(\App\Services\ConsultationFeeService::price($fee),strlen('₹'))) ?><?php else: ?><?= e(\App\Services\ConsultationFeeService::price($fee)) ?><?php endif; ?> <small>/ session</small></span>
                    <?php if ($fee['badge']): ?><span><?= e($fee['duration']) ?></span><?php endif; ?>
                    <span><?= e($fee['description']) ?></span>
                    <span class="booking-inclusions">
                        <?php foreach ($fee['inclusions'] as $item): ?><span><?= e($item) ?></span><?php endforeach; ?>
                    </span>
                    <span class="booking-choice"><span>Select consultation</span><strong>Selected</strong></span>
                </label>
            <?php endforeach; ?>
            </div>
            <?php if (!empty($booking['inclusions'])): ?>
            <details class="booking-common"><summary>What’s included in every consultation</summary>
                <ul><?php foreach ($booking['inclusions'] as $item): ?><li><?= e($item) ?></li><?php endforeach; ?></ul>
            </details>
            <?php endif; ?>
            <div class="booking-actions"><span id="book-terms" aria-live="polite"></span><button class="booking-primary" id="book-calendar" disabled>Choose date &amp; time →</button></div>
        </section>
        <section data-book-step="2" hidden aria-labelledby="book-date-title">
            <h2 id="book-date-title" tabindex="-1">Find a time that suits you</h2>
            <div class="booking-pair"><strong id="book-package"></strong><button class="booking-link" id="book-change-service">Change consultation</button></div>
            <div class="booking-columns">
                <div class="booking-month">
                    <div class="booking-pair"><strong id="book-month" aria-live="polite"></strong><div>
                        <button id="book-prev-month" aria-label="Previous month">‹</button>
                        <button id="book-next-month" aria-label="Next month">›</button>
                    </div></div>
                    <div class="booking-days" aria-hidden="true"><?php foreach (['Su','Mo','Tu','We','Th','Fr','Sa'] as $day): ?><span><?= $day ?></span><?php endforeach; ?></div>
                    <div class="booking-days" id="book-days" role="group" aria-labelledby="book-month"></div>
                </div>
                <div>
                    <h3 id="book-day" aria-live="polite"></h3>
                    <p>All times in <?= e($booking['timezone'] ?? '') ?></p>
                    <div id="book-times" role="group" aria-labelledby="book-day"></div>
                    <p id="book-slot" aria-live="polite"></p>
                    <button class="booking-link" id="book-refresh">Refresh availability</button>
                </div>
            </div>
            <div class="booking-actions"><span>We’ll hold your time for up to <?= (int)($booking['hold_minutes'] ?? 0) ?> minutes.</span><button id="book-hold" class="booking-primary" disabled>Continue to details →</button></div>
        </section>
        <section data-book-step="3" hidden aria-labelledby="book-details-title">
            <h2 id="book-details-title" tabindex="-1">How would you like to meet?</h2>
            <form id="book-details" method="post" action="/book">
                <div class="booking-modes" role="radiogroup" aria-labelledby="book-details-title">
                <?php foreach ($booking['modes'] ?? [] as $mode): ?>
                    <label><input type="radio" name="visit_mode" value="<?= e($mode) ?>" required <?= count($booking['modes'])===1?'checked':'' ?>>
                        <strong><?= $mode==='online'?'Online video call':'In-clinic visit' ?></strong>
                        <span><?= $mode==='online'?'Check your camera and microphone before the call.':e($booking['address'] ?: 'Visit the clinic in person.') ?></span>
                    </label>
                <?php endforeach; ?>
                </div>
                <div class="booking-fields">
                    <label>Full name<input name="name" autocomplete="name" maxlength="100" required></label>
                    <label>Email address<input name="email" type="email" autocomplete="email" maxlength="254" required></label>
                    <label>Mobile or WhatsApp number<input name="phone" type="tel" autocomplete="tel" maxlength="22" required></label>
                </div>
                <?php if ($channel!=='none'): ?>
                <div class="booking-otp">
                    <button class="booking-secondary" type="button" id="book-send-code">Send code by <?= e($channelLabel) ?></button>
                    <label>Verification code<input name="otp" autocomplete="one-time-code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" required></label>
                    <span role="status" id="book-code-status"></span>
                </div>
                <?php endif; ?>
                <p class="booking-note">Your medical history stays private. You can complete your health intake after booking.</p>
                <label class="booking-consent"><input type="checkbox" name="consent" value="1" required> I agree to be contacted about this appointment and understand this service is for scheduled care only.</label>
                <div class="booking-actions"><button class="booking-link" type="button" id="book-change-time">← Change time</button><button class="booking-primary" id="book-review">Review booking →</button></div>
            </form>
        </section>
        <section data-book-step="4" hidden aria-labelledby="book-review-title">
            <h2 id="book-review-title" tabindex="-1">Review your consultation</h2>
            <dl class="booking-summary" id="book-summary"></dl>
            <p class="booking-note" id="book-payment-info"></p>
            <div class="booking-actions">
                <button id="book-edit" class="booking-link">← Edit details</button>
                <button id="book-confirm" class="booking-primary">Confirm appointment</button>
                <form id="book-pay" action="/book/pay" method="post" hidden>
                    <input type="hidden" name="_csrf" value="<?= e($booking['csrf']) ?>">
                    <input type="hidden" name="id">
                    <button class="booking-link" id="book-verify" type="submit" name="intent" value="verify">Check payment status</button>
                    <button class="booking-primary" id="book-checkout" type="submit">Pay securely →</button>
                    <button class="booking-link" id="book-new-time" type="button" hidden>Choose another time</button>
                </form>
            </div>
        </section>
        <section data-book-step="5" hidden aria-labelledby="book-confirmed">
            <h2 id="book-confirmed" tabindex="-1">Appointment confirmed</h2>
            <p>Booking reference <strong id="book-reference"></strong></p>
            <p id="book-notification"></p>
            <dl class="booking-summary" id="book-receipt"></dl>
            <p class="booking-note" id="book-arrival"></p>
            <h3>Before your appointment</h3>
            <p>Sign in with your booking email to complete your private health intake.</p>
            <div class="booking-actions">
                <a data-visit-link href="/account/intake" class="booking-primary">Complete intake →</a>
                <a data-visit-link href="/book/calendar" class="booking-link" download>↓ Add to calendar (.ics)</a>
                <a href="/contact#contact-form" id="book-contact" class="booking-primary" hidden>Contact the clinic</a>
                <button class="booking-link" id="book-restart">Book another appointment</button>
            </div>
        </section>
    </div>
    <script defer src="/assets/booking.js?v=<?= filemtime(app_path('assets/booking.js')) ?>"></script>
    <?php endif; ?>
</section>
