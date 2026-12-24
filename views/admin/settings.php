<div class="owner-focus" data-owner-focus="Site settings">
<div class="owner-focus__content">
<?php $__settingsModules = (new \App\Services\SettingsService())->modules(); ?>
<?php
$contactNumbers = \App\Services\ClinicContactService::channelsFromSettings($settings);
$supportNumber = \App\Services\ClinicContactService::supportNumber($settings);
$invalidHandoff = array_key_exists('support_whatsapp', $settings) && $settings['support_whatsapp'] !== '' && $supportNumber === '';
?>
<section class="admin-card" id="contact-channels" data-owner-area="Contact channels" tabindex="-1" aria-labelledby="contact-channels-title">
    <h2 id="contact-channels-title">Public contact channels</h2>
    <?= $__feedback['contact-channels'] ?? '' ?>
    <p id="channel-instructions">Up to four confirmed numbers per channel, one per line with + and country code. Leave blank to hide a channel.</p>
    <form class="admin-form" method="post" action="/admin/settings/save">
        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
        <input type="hidden" name="contact_revision" value="<?= e(\App\Services\ResourceService::revision($settings)) ?>">
        <div class="admin-form__row">
            <label for="clinic-phones">Telephone numbers
                <textarea id="clinic-phones" name="clinic_phones" rows="2" aria-describedby="channel-instructions"><?= e(implode("\n", $contactNumbers['phones'])) ?></textarea>
            </label>
            <label for="clinic-whatsapp">WhatsApp numbers
                <textarea id="clinic-whatsapp" name="clinic_whatsapp" rows="2" aria-describedby="channel-instructions"><?= e(implode("\n", $contactNumbers['whatsapp'])) ?></textarea>
            </label>
        </div>
        <div>
            <label for="support-whatsapp">WhatsApp for Support</label>
            <select id="support-whatsapp" name="support_whatsapp" aria-describedby="support-whatsapp-hint support-whatsapp-status">
                <option value=""<?= $supportNumber === '' ? ' selected' : '' ?>>Off</option>
                <?php foreach (array_unique($contactNumbers['whatsapp']) as $number): ?>
                    <option value="<?= e($number) ?>"<?= $number === $supportNumber ? ' selected' : '' ?>><?= e($number) ?></option>
                <?php endforeach; ?>
            </select>
            <p id="support-whatsapp-hint">Choose a chat handoff number. Off keeps public WhatsApp links available.</p>
            <p id="support-whatsapp-status" role="status"><?= $invalidHandoff ? 'The saved number is unavailable. Support handoff is off until you choose a listed number.' : '' ?></p>
            <noscript>To use a new number, choose Off and save your updated list. Then choose the number and save again.</noscript>
        </div>
        <button class="btn btn-primary" type="submit">Save contact channels</button>
    </form>
</section>
<script src="/assets/admin-contact-channels.js?v=<?= filemtime(app_path('assets/admin-contact-channels.js')) ?>" defer></script>
<?php
try { $feeCatalogue=\App\Services\ConsultationFeeService::fromSettings($settings,false); }
catch (\Throwable) { $feeCatalogue=null; }
?>
<section class="admin-card" id="consultation-catalogue" data-owner-area="Consultation fees" tabindex="-1" aria-labelledby="fee-catalogue-title">
    <h2 id="fee-catalogue-title">Consultation fee catalogue</h2>
    <?= $__feedback['consultation-catalogue'] ?? '' ?>
    <p>Set your availability, then publish the consultations patients can book. Save each section separately. Draft fees stay private.</p>
    <?php if ($feeCatalogue===null): ?><p role="alert">Catalogue unavailable. Reload after checking site settings.</p><?php else:
        $feeRevision=\App\Services\ResourceService::revision($settings);
    ?>
        <?php
        try { $schedule = \App\Services\BookingSchedule::fromSettings($settings); }
        catch (\Throwable) { $schedule = null; }
        ?>
        <?php if ($schedule === null): ?>
            <p role="alert">Booking hours are unavailable. Check the saved schedule before accepting appointments.</p>
        <?php else: ?>
        <details class="appointment-hours" id="booking-schedule" open>
            <summary>Booking hours <span><?= $schedule['enabled'] ? 'Open' : 'Paused' ?></span></summary>
            <form class="admin-form" method="post" action="/admin/settings/save">
                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                <input type="hidden" name="fee_action" value="schedule">
                <input type="hidden" name="fee_revision" value="<?= e($feeRevision) ?>">
                <div class="appointment-options">
                    <label><input type="hidden" name="enabled" value="0"><input type="checkbox" name="enabled" value="1"<?= $schedule['enabled']?' checked':'' ?>> Accept bookings</label>
                    <label><input type="checkbox" name="modes[]" value="clinic"<?= in_array('clinic',$schedule['modes'],true)?' checked':'' ?>> In clinic</label>
                    <label><input type="checkbox" name="modes[]" value="online"<?= in_array('online',$schedule['modes'],true)?' checked':'' ?>> Online video</label>
                </div>
                <p>All services share this calendar. Pausing stops new reservations and keeps existing appointments.</p>
                <label>Verify before booking
                    <select name="verification" required>
                        <?php foreach (['none'=>'No code required','email'=>'Email','sms'=>'SMS','whatsapp'=>'WhatsApp'] as $value=>$label): ?>
                            <option value="<?= $value ?>"<?= $schedule['verification']===$value?' selected':'' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <p>Set up <a href="/admin/integrations#mail-settings">email or Twilio Verify</a> first. If a required code cannot be verified, patients cannot confirm a visit.</p>
                <label>Clinic time zone
                    <select name="timezone" required>
                        <?php foreach (\DateTimeZone::listIdentifiers() as $zone): ?>
                            <option value="<?= e($zone) ?>"<?= $schedule['timezone']===$zone?' selected':'' ?>><?= e(str_replace('_',' ',$zone)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <div class="admin-form__row">
                    <?php foreach (\App\Services\BookingSchedule::LIMITS as $field=>[$label,$low,$high]): ?>
                        <label><?= e($label) ?>
                            <input type="number" name="<?= e($field) ?>" min="<?= $low ?>" max="<?= $high ?>" value="<?= (int)$schedule[$field] ?>" required>
                        </label>
                    <?php endforeach; ?>
                </div>
                <p>The interval sets how often appointments can start. Each session reserves its maximum duration. A slot hold gives the patient time to finish booking.</p>
                <fieldset class="appointment-week">
                    <legend>Weekly opening hours</legend>
                    <p>Enter one or two time ranges per day. Leave both ranges empty for a closed day.</p>
                    <?php foreach (\App\Services\BookingSchedule::DAYS as $day=>$dayName): ?>
                        <div class="appointment-day">
                            <strong><?= e($dayName) ?></strong>
                            <?php for ($i=0; $i<2; $i++): ?>
                            <div class="appointment-range">
                                <?php foreach (['start','end'] as $side): ?>
                                    <?php if ($side==='end'): ?><span>to</span><?php endif; ?>
                                    <input type="time" aria-label="<?= e($dayName.' range '.($i+1).' '.$side) ?>" name="windows[<?= $day ?>][<?= $i ?>][<?= $side ?>]" value="<?= e($schedule['windows'][$day][$i][$side]??'') ?>">
                                <?php endforeach; ?>
                            </div>
                            <?php endfor; ?>
                        </div>
                    <?php endforeach; ?>
                </fieldset>
                <label>Home page focus areas (one per line, up to 56 characters each)
                    <textarea name="focus" rows="3"><?= e(implode("\n",$schedule['focus'])) ?></textarea>
                </label>
                <label>Closed dates (one YYYY-MM-DD per line)
                    <textarea name="closures" rows="3" placeholder="2027-01-01"><?= e(implode("\n",$schedule['closures'])) ?></textarea>
                </label>
                <button type="submit" class="btn btn-primary">Save booking hours</button>
            </form>
        </details>
        <?php endif; ?>
    <?php
        $feeRows=$feeCatalogue['fees'];
        if (count($feeRows)<\App\Services\ConsultationFeeService::LIMIT) $feeRows[]=['id'=>'','title'=>'','description'=>'','amount_minor'=>0,'currency'=>'INR','min_minutes'=>30,'max_minutes'=>30,'display_order'=>count($feeRows)*10,'status'=>'draft','inclusions'=>[]];
        foreach ($feeRows as $fee):
            $key=$fee['id']?:'new';
    ?>
        <details class="fee-editor"<?= $key==='new'?'':' open' ?>>
            <summary><?= e($key==='new'?'Add consultation fee':$fee['title'].' · '.\App\Services\ConsultationFeeService::price($fee, currencyCode: true).' · '.ucfirst($fee['status'])) ?></summary>
            <form class="admin-form" method="post" action="/admin/settings/save">
                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>"><input type="hidden" name="fee_action" value="save">
                <input type="hidden" name="fee_revision" value="<?= e($feeRevision) ?>"><input type="hidden" name="fee_id" value="<?= e($fee['id']) ?>">
                <div class="admin-form__row">
                    <div class="form-group"><label for="fee-title-<?= e($key) ?>">Title</label><input id="fee-title-<?= e($key) ?>" name="title" value="<?= e($fee['title']) ?>" maxlength="100" required></div>
                    <div class="form-group"><label for="fee-status-<?= e($key) ?>">Visibility</label><select id="fee-status-<?= e($key) ?>" name="status"><option value="draft"<?= $fee['status']==='draft'?' selected':'' ?>>Draft (hidden)</option><option value="published"<?= $fee['status']==='published'?' selected':'' ?>>Published</option></select></div>
                </div>
                <div class="admin-form__row">
                    <div class="form-group"><label for="fee-amount-<?= e($key) ?>">Amount</label><input id="fee-amount-<?= e($key) ?>" name="amount" type="number" min="0" max="9999999.99" step=".01" value="<?= e(\App\Services\ConsultationFeeService::amountInput($fee['amount_minor'])) ?>" required></div>
                    <div class="form-group"><label for="fee-currency-<?= e($key) ?>">Currency</label><select id="fee-currency-<?= e($key) ?>" name="currency"><?php foreach (array_keys(\App\Services\ConsultationFeeService::CURRENCIES) as $currency): ?><option<?= $currency===$fee['currency']?' selected':'' ?>><?= e($currency) ?></option><?php endforeach; ?></select></div>
                    <div class="form-group"><label for="fee-min-<?= e($key) ?>">Minimum minutes</label><input id="fee-min-<?= e($key) ?>" name="min_minutes" type="number" min="1" max="1440" value="<?= (int)$fee['min_minutes'] ?>" required></div>
                    <div class="form-group"><label for="fee-max-<?= e($key) ?>">Maximum minutes</label><input id="fee-max-<?= e($key) ?>" name="max_minutes" type="number" min="1" max="1440" value="<?= (int)$fee['max_minutes'] ?>" required></div>
                </div>
                <div class="appointment-options">
                    <label><input type="hidden" name="bookable" value="0"><input type="checkbox" name="bookable" value="1"<?= ($fee['bookable']??true)?' checked':'' ?>> Allow booking when published</label>
                    <label><input type="hidden" name="payment_enabled" value="0"><input type="checkbox" name="payment_enabled" value="1"<?= !empty($fee['payment_enabled'])?' checked':'' ?>> Require online payment</label>
                </div>
                <p>Leave online payment off to book without charging now. To collect an INR fee, set up <a href="/admin/integrations#cashfree">Cashfree</a> before enabling payment.</p>
                <label for="fee-badge-<?= e($key) ?>">Card label (optional)</label>
                <input id="fee-badge-<?= e($key) ?>" name="badge" maxlength="60" value="<?= e($fee['badge']??'') ?>" placeholder="Recommended for new clients">
                <label for="fee-description-<?= e($key) ?>">Description</label><textarea id="fee-description-<?= e($key) ?>" name="description" rows="2" maxlength="500"><?= e($fee['description']) ?></textarea>
                <label for="fee-inclusions-<?= e($key) ?>">Specific inclusions (one per line; optional)</label><textarea id="fee-inclusions-<?= e($key) ?>" name="inclusions" rows="3" maxlength="4000"><?= e(implode("\n",$fee['inclusions'])) ?></textarea>
                <label for="fee-order-<?= e($key) ?>">Display order</label><input id="fee-order-<?= e($key) ?>" name="display_order" type="number" min="0" max="9999" value="<?= (int)$fee['display_order'] ?>" required>
                <button type="submit" class="btn btn-primary">Save fee</button>
            </form>
        </details>
    <?php endforeach; ?>
        <form class="admin-form" method="post" action="/admin/settings/save">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>"><input type="hidden" name="fee_action" value="inclusions"><input type="hidden" name="fee_revision" value="<?= e($feeRevision) ?>">
            <label for="fee-shared-inclusions">General consultation inclusions (one per line)</label><textarea id="fee-shared-inclusions" name="shared_inclusions" rows="6" maxlength="4000"><?= e(implode("\n",$feeCatalogue['inclusions'])) ?></textarea>
            <button type="submit" class="btn btn-primary">Save general inclusions</button>
        </form>
    <?php endif; ?>
</section>
<div class="admin-card" id="foundation-settings" data-owner-area="Homepage totals" tabindex="-1">
    <h2>Homepage Foundation</h2>
    <?= $__feedback['foundation-settings'] ?? '' ?>
    <p>Publish a clinic-confirmed minimum historical customer count. This is not the number of website accounts, orders or enquiries. Leave blank to hide the figure. Programmes and practitioner totals are calculated from published records.</p>
    <form class="admin-form" method="post" action="/admin/settings/save">
        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
        <input type="hidden" name="foundation_revision" value="<?= e(\App\Services\ResourceService::revision($settings)) ?>">
        <label for="foundation-customers-min">Customers served (minimum; displayed with +)</label>
        <input id="foundation-customers-min" name="foundation_customers_min" type="number" min="1" max="99999999" step="1" inputmode="numeric" value="<?= e((string)($settings['foundation_customers_min'] ?? '')) ?>">
        <button type="submit" class="btn btn-primary">Save Foundation figure</button>
    </form>
</div>
<section class="admin-card" id="site-modules" data-owner-area="Site modules" aria-labelledby="modules-heading" tabindex="-1">
    <h2 id="modules-heading">Site Modules</h2>
    <?= $__feedback['site-modules'] ?? '' ?>
    <p>Turning off a module hides its links and home page section. Its public pages become unavailable until you turn it back on. Your content stays saved.</p>
    <form class="admin-form" method="post" action="/admin/settings/save">
        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
        <?php foreach (\App\Services\SettingsService::MODULES as $__key => $__label): ?>
            <input type="hidden" name="module_<?= e($__key) ?>" value="0">
            <label for="module_<?= e($__key) ?>">
                <input type="checkbox" id="module_<?= e($__key) ?>" name="module_<?= e($__key) ?>" value="1" <?= $__settingsModules[$__key] ? 'checked' : '' ?>>
                <?= e($__label) ?>
            </label>
        <?php endforeach; ?>
        <div class="admin-card__actions">
            <button type="submit" class="btn btn-primary">Save Modules</button>
            <a class="btn btn-outline" href="/admin/site-profile">Return to Site profile</a>
        </div>
    </form>
</section>
<div class="admin-card" id="admin-login" data-owner-area="Admin login" tabindex="-1">
    <h2>Admin Login</h2>
    <?= $__feedback['admin-login'] ?? '' ?>
    <p>This updates the site administrator login only. Existing user accounts are unchanged. Manage API keys in <a href="/admin/integrations">Integrations</a>.</p>
    <form class="admin-form" method="post" action="/admin/settings/admin-credentials">
        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
        <div class="admin-form__row">
            <div class="form-group">
                <label for="admin-username">Admin Username</label>
                <input type="text" id="admin-username" name="admin_username" value="<?= e($adminCredentials['username'] ?? '') ?>" autocomplete="username" required>
            </div>
            <div class="form-group">
                <label for="admin-email">Admin Email</label>
                <input type="email" id="admin-email" name="admin_email" value="<?= e($adminCredentials['email'] ?? '') ?>" autocomplete="email" required>
            </div>
        </div>
        <div class="form-group">
            <label for="admin-password">Admin Password</label>
            <input type="password" id="admin-password" name="admin_password" placeholder="<?= empty($adminCredentials['password']) ? 'Not configured' : '••••••••' ?>" autocomplete="new-password" aria-describedby="admin-password-state">
            <small id="admin-password-state"><?= empty($adminCredentials['password']) ? 'Not configured' : 'Saved · Leave blank to keep' ?></small>
        </div>
        <button class="btn btn-primary btn-sm">Save Admin Login</button>
    </form>
</div>
</div>
</div>
<script src="/assets/owner-focus.js?v=<?= filemtime(app_path('assets/owner-focus.js')) ?>" defer></script>
<?php if ($__settingsModules['shop']): ?><div class="admin-card">
    <h2 style="font-size:1rem; margin:0 0 var(--space-lg);">Shipping Configuration</h2>
    <form class="admin-form" method="post" action="/admin/settings/save">
        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
        <div class="admin-form__row">
            <div class="form-group">
                <label>Shipping Mode</label>
                <?php $mode = $settings['shipping_mode'] ?? 'free'; ?>
                <select name="shipping_mode">
                    <option value="flat" <?= $mode === 'flat' ? 'selected' : '' ?>>Flat rate</option>
                    <option value="free" <?= $mode === 'free' ? 'selected' : '' ?>>Free shipping</option>
                </select>
            </div>
            <div class="form-group">
                <label>Flat Rate (₹)</label>
                <input type="number" name="flat_rate" value="<?= e((string)($settings['flat_rate'] ?? 0)) ?>" min="0" step="1">
            </div>
        </div>
        <div class="admin-form__row">
            <div class="form-group">
                <label>Currency</label>
                <input type="text" name="currency" value="<?= e($settings['currency'] ?? 'INR') ?>">
            </div>
            <div class="form-group">
                <label>Timezone</label>
                <input type="text" name="timezone" value="<?= e($settings['timezone'] ?? 'Asia/Kolkata') ?>">
            </div>
        </div>
        <button class="btn btn-primary btn-sm">Save Settings</button>
    </form>
</div>
<div class="admin-card" style="margin-top:var(--space-lg);">
    <h2 style="font-size:1rem; margin:0 0 var(--space-sm);">GST Configuration</h2>
    <p style="margin:0 0 var(--space-lg); font-size:0.85rem; color:var(--color-text-muted);">
        Prices are GST-inclusive. The default rate below applies to any product that does not
        set its own rate on the product form. Confirm the rate and HSN code with your accountant.
    </p>
    <form class="admin-form" method="post" action="/admin/settings/save">
        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
        <div class="admin-form__row">
            <div class="form-group">
                <label>Default GST Rate (%)</label>
                <input type="number" name="default_gst_rate" step="0.01" min="0" max="100"
                       value="<?= e((string)($settings['default_gst_rate'] ?? \App\Services\TaxService::DEFAULT_GST_RATE)) ?>" placeholder="5">
            </div>
            <div class="form-group">
                <label>Default HSN Code</label>
                <input type="text" name="default_hsn_code" maxlength="8"
                       value="<?= e((string)($settings['default_hsn_code'] ?? \App\Services\TaxService::DEFAULT_HSN_CODE)) ?>" placeholder="8306">
            </div>
        </div>
        <div class="admin-form__row">
            <div class="form-group">
                <label>GSTIN</label>
                <input type="text" name="gstin" value="<?= e($settings['gstin'] ?? '') ?>" placeholder="33ABCDE1234F1Z5" maxlength="15">
            </div>
            <div class="form-group">
                <label>State Code</label>
                <input type="text" name="gst_state_code" value="<?= e($settings['gst_state_code'] ?? '33') ?>" placeholder="33" maxlength="2">
            </div>
        </div>
        <div class="admin-form__row">
            <div class="form-group">
                <label>Legal Name</label>
                <input type="text" name="gst_legal_name" value="<?= e($settings['gst_legal_name'] ?? '') ?>" placeholder="Registered business name">
            </div>
            <div class="form-group">
                <label>Trade Name</label>
                <input type="text" name="gst_trade_name" value="<?= e($settings['gst_trade_name'] ?? '') ?>" placeholder="Brand / trade name">
            </div>
        </div>
        <div class="form-group">
            <label>Address</label>
            <textarea name="gst_address" rows="3" placeholder="Registered business address"><?= e($settings['gst_address'] ?? '') ?></textarea>
        </div>
        <div class="admin-form__row">
            <div class="form-group">
                <label>State</label>
                <input type="text" name="gst_state" value="<?= e($settings['gst_state'] ?? 'Tamil Nadu') ?>" placeholder="Tamil Nadu">
            </div>
            <div class="form-group">
                <label></label>
                <span style="font-size:0.8rem; color:var(--color-text-muted); display:block; padding-top:0.5rem;">Used for supply-type determination (intrastate vs interstate).</span>
            </div>
        </div>
        <button class="btn btn-primary btn-sm">Save Settings</button>
    </form>
</div>
<?php endif; ?>
