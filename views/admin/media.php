<div class="admin-card">
    <h2>Upload media</h2>
    <p id="media-upload-help">Choose one or more PNG, JPEG, WebP or GIF images.</p>
    <form method="post" action="/admin/media/upload" enctype="multipart/form-data" class="admin-form">
        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
        <div class="admin-form__row">
            <label>Context
                <select name="context">
                    <option value="shared">Shared</option>
                    <?php if (module_on('blog')): ?><option value="blog">Blog</option><?php endif; ?>
                    <?php if (module_on('campaigns')): ?><option value="campaigns">Campaigns</option><?php endif; ?>
                    <option value="consultants">Consultants</option>
                </select>
            </label>
            <label>Description
                <input type="text" name="description" placeholder="e.g. Workshop cover photo" maxlength="255">
            </label>
            <label>Files
                <input type="file" name="media_files[]" aria-describedby="media-upload-help" accept="image/png,image/jpeg,image/webp,image/gif" multiple required>
            </label>
        </div>
        <button class="btn btn-primary" type="submit">Upload images</button>
    </form>
</div>

<div class="admin-card">
    <div class="admin-media-picker__head admin-media-library-heading">
        <h2 id="media-library" tabindex="-1"><?= $archived ? 'Archived uploads' : 'Media Library' ?></h2>
        <span><?= count($items) ?> file<?= count($items) === 1 ? '' : 's' ?> · newest first</span>
        <a class="btn btn-sm btn-ghost" href="<?= $archived ? '/admin/media' : '/admin/media?view=archive' ?>"><?= $archived ? 'Back to library' : 'View archived uploads' ?></a>
    </div>
    <?php if(empty($items)): ?>
        <p><?= $archived ? 'No archived uploads.' : 'No media files yet.' ?></p>
    <?php else: ?>
        <form method="post" action="/admin/media/archive" data-media-selection>
        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
        <input type="hidden" name="action" value="<?= $archived ? 'restore' : 'archive' ?>">
        <?php $eligible = count(array_filter($items, static fn($item) => !empty($item['selectable']))); ?>
        <fieldset class="admin-media-actions">
            <legend><?= $archived ? 'Restore uploads' : 'Select images' ?></legend>
            <p id="media-selection-help">
                <?php if ($archived): ?>
                    Restore selected uploads to the library.
                <?php else: ?>
                    Select any image to copy its link. Deleting an unused upload moves it to the archive. You can restore it later. Existing links keep working.
                    <?php if (!$eligible): ?>There are no unused uploads to delete. Bundled images and images in use are protected.<?php endif; ?>
                <?php endif; ?>
            </p>
            <label hidden data-upload-filter><input type="checkbox"> Show removable uploads only</label>
            <output aria-live="polite" data-selection-count>0 selected</output>
            <button class="btn btn-outline" type="button" data-copy-images hidden>Copy selected links</button>
            <label><input type="checkbox" name="confirm_change" value="1" required <?= !$eligible ? 'disabled' : '' ?>> Confirm <?= $archived ? 'restoration' : 'deletion' ?></label>
            <button class="btn btn-secondary" type="submit" aria-describedby="media-selection-help" <?= !$eligible ? 'disabled' : '' ?>><?= $archived ? 'Restore' : 'Delete' ?> selected</button>
        </fieldset>
        <div class="admin-media-grid">
            <?php foreach($items as $media): ?>
                <div class="admin-media-tile">
                    <img loading="lazy" src="<?= e($media['url'] ?? $media['path']) ?>" alt="<?= e($media['original_name'] ?? $media['filename'] ?? 'Media') ?>">
                    <label>
                        <input type="checkbox" data-media-choice
                            <?= $media['selectable'] ? 'name="media_ids[]" value="'.e((string)$media['id']).'"' : 'disabled' ?>>
                        Select image <span class="sr-only"><?= e($media['original_name'] ?? $media['filename'] ?? 'Media') ?></span>
                    </label>
                    <?php if (!$media['selectable']): ?>
                    <small><?= $media['in_use'] ? 'In use · protected' : 'Bundled image · protected' ?></small>
                    <?php endif; ?>
                    <strong><?= e($media['original_name'] ?? $media['filename'] ?? 'Media') ?></strong>
                    <?php if(!empty($media['description'])): ?>
                        <small class="media-desc"><?= e($media['description']) ?></small>
                    <?php endif; ?>
                    <span class="badge badge--info"><?= e($media['context'] ?? 'shared') ?></span>
                    <span><?= e(substr((string)($media['created_at'] ?? ''), 0, 10)) ?></span>
                    <code data-media-url><?= e($media['url'] ?? $media['path']) ?></code>
                    <?php if(!empty($media['used_in'])): ?>
                        <details>
                            <summary>Used in <?= count($media['used_in']) ?> <?= count($media['used_in']) === 1 ? 'place' : 'places' ?></summary>
                            <ul>
                                <?php foreach($media['used_in'] as $u): ?>
                                    <?php
                                    $usageLabel = (string)($u['name'] ?? $u['id'] ?? 'Reference');
                                    $usagePath = match ($u['type'] ?? '') {
                                        'consultants' => '/admin/consultants',
                                        'cms_pages' => '/admin/pages',
                                        'settings' => '/admin/settings',
                                        'campaign_pages', 'campaigns' => module_on('campaigns') ? '/admin/campaigns' : null,
                                        'blog' => module_on('blog') ? '/admin/blog' : null,
                                        default => null,
                                    };
                                    ?>
                                    <li><?php if ($usagePath): ?><a href="<?= e($usagePath) ?>"><?= e($usageLabel) ?></a><?php else: ?><?= e($usageLabel) ?><?php endif; ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </details>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
        </form>
        <script src="/assets/media-selection.js?v=<?= filemtime(app_path('assets/media-selection.js')) ?>" defer></script>
    <?php endif; ?>
</div>
