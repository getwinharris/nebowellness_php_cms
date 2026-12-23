<?php
$identityMode = $__profile['mode'];
$appearance_motion ??= $__motion;
$defaults = $identityMode==='reference' ? \App\Services\SiteProfileService::resolve([]) : [];
$assets = [
    'logo'=>['Site logo', 'PNG or JPEG · up to 512 × 512 px and 100 KB', 'image/png,image/jpeg', $logo_url ?? ''],
    'favicon'=>['Browser icon', 'PNG or PNG-compressed ICO · up to 64 × 64 px and 50 KB', 'image/png,image/x-icon,image/vnd.microsoft.icon', $favicon_url ?? ''],
];
$swatches = ['palette_primary'=>'Primary', 'palette_secondary'=>'Accent', 'palette_canvas'=>'Background', 'palette_text'=>'Text', 'palette_link'=>'Links'];
?>
<div class="appearance-workspace">
    <section class="admin-card appearance-status" aria-labelledby="appearance-heading">
        <h2 id="appearance-heading"><?= e($__profile['name']) ?></h2>
        <?php if (!empty($appearance_error)): ?>
            <p class="flash flash--error" role="alert"><?= e($appearance_error) ?></p>
        <?php elseif ($identityMode === 'unconfigured'): ?>
            <p>Save artwork here, then publish your identity in <a href="/admin/site-profile">Site Profile</a> to display it publicly. Saved colours apply immediately.</p>
        <?php elseif ($identityMode === 'unavailable'): ?>
            <p role="alert">The public identity is unavailable. Check <a href="/admin/site-profile">Site Profile</a> before changing the artwork.</p>
        <?php else: ?>
            <p>Saving changes the public site immediately. Edit the name and business details in <a href="/admin/site-profile">Site Profile</a>.</p>
        <?php endif; ?>
    </section>
    <form id="appearance-form" method="post" action="/admin/appearance/save" class="admin-form" enctype="multipart/form-data">
        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
        <input type="hidden" name="appearance_revision" value="<?= e($appearance_revision ?? '') ?>">
        <section class="admin-card" aria-labelledby="artwork-title">
            <h2 id="artwork-title" tabindex="-1">Brand artwork</h2>
            <?php foreach ($assets as $kind=>[$label,$hint,$accept,$raw]):
                $saved = \App\Services\SiteProfileService::imagePath($raw);
                $fallback = $defaults[$kind.'_url'] ?? '';
                $source = $saved ?: $fallback;
                $emptyLabel = $kind==='logo' ? $__profile['name'] : 'No icon';
            ?>
            <div class="appearance-asset">
                <div class="appearance-tile">
                    <img data-appearance-image="<?= $kind ?>" data-default="<?= e($fallback) ?>" alt="<?= e($label) ?> preview" <?= $source!=='' ? 'src="'.e($source).'"' : 'hidden' ?>>
                    <span <?= $source!=='' ? 'hidden' : '' ?>><?= e($emptyLabel) ?></span>
                </div>
                <div>
                    <label for="<?= $kind ?>-file"><?= e($label) ?></label>
                    <p id="<?= $kind ?>-help"><?= e($hint) ?></p>
                    <input type="file" data-max="<?= $kind==='logo'?102400:51200 ?>" id="<?= $kind ?>-file" name="<?= $kind ?>_file" accept="<?= e($accept) ?>" aria-describedby="<?= $kind ?>-help">
                    <?php if ($raw!=='' && $saved===''): ?>
                        <p role="alert">The saved image is unavailable. Upload it again or remove it.</p>
                    <?php endif; ?>
                    <label class="appearance-remove"><input type="checkbox" name="<?= $kind ?>_remove" value="1">
                        <?= $fallback!=='' ? 'Use default ' : 'Remove custom ' ?><?= strtolower($label) ?>
                    </label>
                    <span class="appearance-note" role="status"></span>
                </div>
            </div>
            <?php endforeach; ?>
        </section>
        <section class="admin-card" aria-labelledby="colours-title">
            <h2 id="colours-title" tabindex="-1">Brand colours</h2>
            <p>Choose a swatch to change its colour. Text and links need at least 4.5:1 contrast with the background.</p>
            <div class="appearance-colours">
                <?php foreach ($swatches as $key=>$label): ?>
                <div>
                    <input type="color" name="<?= $key ?>" id="<?= $key ?>" value="<?= e($$key) ?>">
                    <label for="<?= $key ?>"><?= e($label) ?></label>
                    <output for="<?= $key ?>"><?= e($$key) ?></output>
                </div>
                <?php endforeach; ?>
            </div>
            <noscript>Colour codes show the saved values. Save to refresh them.</noscript>
            <div id="appearance-preview" hidden>
                <span class="appearance-accent" aria-hidden="true"></span>
                <strong><?= e($__profile['name']) ?></strong>
                <span><?= e($__profile['tagline'] ?: 'Your site tagline') ?></span>
                <span class="appearance-sample">Sample action</span>
                <span class="appearance-link">Sample link</span>
            </div>
            <div class="appearance-contrast" role="status"></div>
        </section>
        <section class="admin-card" id="appearance-motion" tabindex="-1" aria-labelledby="motion-title">
            <h2 id="motion-title" tabindex="-1">Pointer and card feedback</h2>
            <p>Applies to the website, customer accounts and admin. Reduced motion preferences take priority.</p>
            <div class="motion-settings">
                <div class="motion-controls">
                    <label class="motion-switch">
                        <input type="hidden" name="interaction[enabled]" value="off">
                        <input type="checkbox" role="switch" id="pointer-enabled" name="interaction[enabled]" value="on" <?= $appearance_motion['enabled']==='on'?'checked':'' ?>>
                        Animate the mouse pointer
                    </label>
                    <fieldset class="motion-styles">
                        <legend>Animation style</legend>
                        <?php foreach (\App\Services\BrandAssetService::POINTER_STYLES as $value=>$label): ?>
                        <label>
                            <input type="radio" name="interaction[style]" value="<?= $value ?>" <?= $appearance_motion['style']===$value?'checked':'' ?>>
                            <span class="motion-symbol" data-symbol="<?= $value ?>" aria-hidden="true"></span>
                            <?= $label ?>
                        </label>
                        <?php endforeach; ?>
                    </fieldset>
                    <div class="motion-colour">
                        <label for="pointer-source">Pointer colour
                            <select id="pointer-source" name="pointer_source">
                                <option value="brand">Use brand colours</option>
                                <option value="custom" <?= $appearance_motion['colour']!==''?'selected':'' ?>>Custom colour</option>
                            </select>
                        </label>
                        <label for="pointer-colour">Custom colour
                            <span><input type="color" id="pointer-colour" name="interaction[colour]" value="<?= e($appearance_motion['colour'] ?: $palette_primary) ?>">
                            <output for="pointer-colour"><?= e($appearance_motion['colour'] ?: $palette_primary) ?></output></span>
                        </label>
                    </div>
                    <label class="motion-switch">
                        <input type="hidden" name="interaction[cards]" value="off">
                        <input type="checkbox" role="switch" id="card-feedback" name="interaction[cards]" value="on" <?= $appearance_motion['cards']==='on'?'checked':'' ?>>
                        Highlight cards on hover, focus and touch
                    </label>
                </div>
                <div class="motion-preview" data-pointer-preview hidden>
                    <span class="motion-symbol" aria-hidden="true"></span>
                    <strong role="status"></strong>
                    <span>Move your mouse here and click to try it.</span>
                </div>
            </div>
            <noscript>Choose Custom colour to use the swatch. Save to apply changes. Preview requires JavaScript.</noscript>
        </section>
        <div class="appearance-actions">
            <button type="submit" class="btn btn-primary" <?= empty($appearance_revision) ? 'disabled' : '' ?>>Save appearance</button>
            <a href="/admin/appearance">Discard edits</a>
        </div>
    </form>
    <form id="appearance-reset" class="admin-form" method="post" action="/admin/appearance/save">
        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
        <input type="hidden" name="appearance_revision" value="<?= e($appearance_revision ?? '') ?>">
        <p>Restores the five default colours. Your saved logo and icon stay in place. Unsaved edits will be lost.</p>
        <button type="submit" name="reset_palette" value="1" class="btn btn-outline" <?= empty($appearance_revision) ? 'disabled' : '' ?>>Reset colours</button>
    </form>
</div>
<script defer src="/assets/admin-appearance.js?v=<?= filemtime(app_path('assets/admin-appearance.js')) ?>"></script>
