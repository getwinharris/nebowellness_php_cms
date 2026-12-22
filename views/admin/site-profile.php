<?php if (!empty($needsSetup)): ?>
<section class="admin-card" aria-labelledby="setup-heading">
    <h2 id="setup-heading">Set up your site</h2>
    <p>This site has no saved settings. Choose which modules to show, select <strong>Save Modules</strong>, then return to Site profile to add your business details.</p>
    <p>If you expected existing settings, ask your hosting administrator to check the database connection before saving.</p>
    <a class="btn btn-primary" href="/admin/settings#site-modules">Review site modules</a>
</section>
<?php return; endif; ?>
<div class="admin-card">
    <h2>Site identity</h2>
    <?php if (is_array($navigationEditor ?? null) || !empty($navigationError)): ?>
        <p><a href="#site-navigation">Edit the primary menu</a></p>
    <?php endif; ?>
    <p>Your identity appears in the header, footer, contact details, search results and app. Edit <a href="/admin/appearance">branding</a> or <a href="/admin/settings#contact-channels">phone and WhatsApp</a> separately.</p>
    <p>Publishing leaves programme content, pages, forms and legal text unchanged.</p>
    <?php if (!empty($profileError)): ?><p class="flash flash--error" role="alert"><?= e($profileError) ?></p><?php endif; ?>
</div>
<?php if (is_array($editor)): $state=$editor['state'];$values=$editor['values']; ?>
<div class="site-profile-workspace">
    <section class="admin-card">
        <h2>Edit draft</h2>
        <p>Save a draft, review the saved preview, then confirm publication. Empty optional values are hidden; they do not inherit another business's details.</p>
        <form class="admin-form" method="post" action="/admin/site-profile/save">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="profile_revision" value="<?= e($editor['revision']) ?>">
            <div class="site-profile-fields">
            <?php
            $profileGroups = ['' => []];
            foreach (\App\Services\SiteProfileService::FIELDS as $key=>$definition) {
                $group = match ($key) {
                    'description', 'footer_description' => 'Descriptions',
                    'public_email', 'address', 'locality', 'region', 'country', 'postal_code' => 'Contact and address',
                    'hours_weekday', 'hours_weekend' => 'Opening hours',
                    'instagram_url', 'facebook_url', 'youtube_url' => 'Social profiles',
                    default => '',
                };
                $profileGroups[$group][$key] = $definition;
            }
            foreach ($profileGroups as $group=>$fields):
                if ($group !== ''): ?>
                    <section class="identity-group">
                        <h3><?= e($group) ?></h3>
                        <div>
                <?php endif; ?>
                <?php foreach ($fields as $key=>[$label,$limit]): ?>
                <label for="profile-<?= e($key) ?>"><?= e($label) ?>
                    <?php if ($key==='organization_type'): ?>
                        <select id="profile-<?= e($key) ?>" name="profile[<?= e($key) ?>]" required>
                        <?php foreach (['Organization','LocalBusiness','MedicalClinic','ProfessionalService'] as $type): ?>
                            <option value="<?= e($type) ?>" <?= $values[$key]===$type?'selected':'' ?>><?= e($type) ?></option>
                        <?php endforeach; ?></select>
                    <?php elseif (in_array($key,['description','footer_description','address'],true)): ?>
                        <textarea id="profile-<?= e($key) ?>" name="profile[<?= e($key) ?>]" rows="3" maxlength="<?= $limit ?>"><?= e($values[$key]) ?></textarea>
                    <?php else: ?>
                        <input id="profile-<?= e($key) ?>" name="profile[<?= e($key) ?>]" type="<?= $key==='public_email'?'email':(str_ends_with($key,'_url')?'url':'text') ?>" maxlength="<?= $limit ?>" value="<?= e($values[$key]) ?>" <?= in_array($key,['name','short_name','admin_name'],true)?'required':'' ?>>
                    <?php endif; ?>
                </label>
                <?php endforeach; ?>
                <?php if ($group !== ''): ?></div></section><?php endif; ?>
            <?php endforeach; ?>
            </div>
            <button class="btn btn-primary" name="profile_action" value="save_draft">Save draft</button>
        </form>
    </section>
    <aside class="admin-card site-profile-preview">
        <h2>Published identity</h2>
        <dl><dt>Site name</dt><dd><?= e($publishedProfile['name']) ?></dd><dt>Public email</dt><dd><?= e($publishedProfile['public_email']?:'Not shown') ?></dd><dt>Address</dt><dd><?= e($publishedProfile['address']?:'Not shown') ?></dd></dl>
        <?php if ($state['draft']!==null): ?>
        <h2>Saved draft preview</h2>
        <div class="site-profile-preview__sample">
            <strong><?= e($state['draft']['name']) ?></strong>
            <p><?= e($state['draft']['tagline']) ?></p>
            <p><?= e($state['draft']['description']) ?></p>
            <dl><dt>Footer</dt><dd><?= e($state['draft']['footer_description']?:'Not shown') ?></dd>
            <dt>Email</dt><dd><?= e($state['draft']['public_email']?:'Not shown') ?></dd>
            <dt>Address</dt><dd><?= e($state['draft']['address']?:'Not shown') ?></dd></dl>
        </div>
        <details>
            <summary>Review every changed field</summary>
            <dl>
            <?php foreach (\App\Services\SiteProfileService::FIELDS as $field=>[$label,$limit]): ?>
                <?php if (($publishedProfile[$field]??'')!==$state['draft'][$field]): ?>
                    <dt><?= e($label) ?></dt>
                    <dd>Published: <?= e(($publishedProfile[$field]??'')?:'Not shown') ?><br>Draft: <?= e($state['draft'][$field]?:'Not shown') ?></dd>
                <?php endif; ?>
            <?php endforeach; ?>
            </dl>
        </details>
        <form method="post" action="/admin/site-profile/save" class="admin-form">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="profile_revision" value="<?= e($editor['revision']) ?>">
            <label><input type="checkbox" name="confirm" value="1" required> Apply the selected action to this saved draft.</label>
            <button class="btn btn-primary" name="profile_action" value="publish">Publish saved draft</button>
            <button class="btn btn-outline" name="profile_action" value="discard">Discard draft</button>
        </form>
        <?php else: ?><p>No unpublished draft.</p><?php endif; ?>
        <?php if ($state['can_restore']): ?>
        <form method="post" action="/admin/site-profile/save" class="admin-form">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="profile_revision" value="<?= e($editor['revision']) ?>">
            <label><input type="checkbox" name="confirm" value="1" required> Restore the preceding published identity and discard any draft.</label>
            <button class="btn btn-outline" name="profile_action" value="restore">Restore previous identity</button>
        </form>
        <?php endif; ?>
    </aside>
</div>
<?php endif; ?>
<?php if (is_array($navigationEditor ?? null) || !empty($navigationError)) require __DIR__ . '/_site-navigation.php'; ?>
<script src="/assets/owner-focus.js?v=<?= filemtime(app_path('assets/owner-focus.js')) ?>" defer></script>
