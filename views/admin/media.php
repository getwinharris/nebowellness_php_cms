<?php
$archived = !empty($archived);
$eligible = 0;
$folders = $sources = $cards = [];
$sourceLabels = ['site'=>'Site images', 'upload'=>'Uploads', 'other'=>'Other files'];
$contexts = ['shared'=>'Shared', 'blog'=>'Blog', 'campaigns'=>'Campaigns', 'consultants'=>'Consultants'];
if (!module_on('blog')) unset($contexts['blog']);
if (!module_on('campaigns')) unset($contexts['campaigns']);
foreach ($items as $media) {
    $path = (string)($media['url'] ?? $media['path'] ?? '');
    $file = basename((string)parse_url($path, PHP_URL_PATH));
    $name = trim((string)($media['original_name'] ?? '')) ?: ($media['filename'] ?? $file);
    $source = !empty($media['managed']) ? 'upload' : (!empty($media['bundled']) ? 'site' : 'other');
    $folder = $contexts[$media['context'] ?? ''] ?? 'Shared';
    if ($source === 'site') {
        $folder = preg_match('~^/assets/images/([^/]+)/~', $path, $parts)
            ? ucfirst(str_replace(['-', '_'], ' ', $parts[1])) : 'Main images';
    }
    $folders[$folder] = true;
    $sources[$source] = true;
    $selectable = !empty($media['selectable']);
    if ($selectable) $eligible++;
    // Records outside the local image tree may be retained as protected metadata.
    $preview = preg_match('~^/(?!/)[^\\\\\x00-\x1f]+$~D', $path) === 1;
    $cards[] = compact('media', 'path', 'name', 'source', 'folder', 'selectable', 'preview');
}
ksort($folders, SORT_NATURAL | SORT_FLAG_CASE);
?>
<section class="admin-card media-library" data-media-library aria-labelledby="media-library">
    <div class="media-heading">
        <div class="media-heading__title">
            <h2 id="media-library" tabindex="-1"><?= $archived ? 'Archived images' : 'All images' ?> <span><?= count($items) ?></span></h2>
            <a href="<?= $archived ? '/admin/media' : '/admin/media?view=archive' ?>"><?= $archived ? 'Back to library' : 'View archive' ?></a>
        </div>
        <?php if (!$archived): ?>
        <details class="media-upload"<?= !$items ? ' open' : '' ?>>
            <summary>
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M12 16V3m-5 5 5-5 5 5M4 14v6h16v-6"/></svg>
                Upload images
            </summary>
            <form method="post" action="/admin/media/upload" enctype="multipart/form-data" class="admin-form">
                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                <label>Files
                    <input type="file" name="media_files[]" aria-describedby="media-upload-help" accept="image/png,image/jpeg,image/webp,image/gif" multiple required>
                </label>
                <small id="media-upload-help">Choose one or more PNG, JPEG, WebP or GIF images.</small>
                <div class="admin-form__row">
                    <label>Use for
                        <select name="context">
                            <?php foreach ($contexts as $value=>$label): ?><option value="<?= e($value) ?>"><?= e($label) ?></option><?php endforeach; ?>
                        </select>
                    </label>
                    <label>Description (optional)
                        <input type="text" name="description" placeholder="Workshop cover photo" maxlength="255">
                    </label>
                </div>
                <button class="btn btn-primary" type="submit">Upload selected files</button>
            </form>
        </details>
        <?php endif; ?>
    </div>
    <?php if (!$items): ?>
        <p class="media-empty"><?= $archived ? 'Your archive is empty. Images removed from the library will appear here.' : 'No images yet. Upload a file to start your library.' ?></p>
    <?php else: ?>
    <div class="media-filters" role="search" aria-label="Filter images" hidden>
        <label class="media-search"><span class="sr-only">Search images</span>
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/></svg>
            <input type="search" data-media-search placeholder="Search images">
        </label>
        <label><span class="sr-only">Source</span>
            <select data-media-source>
                <option value="">All sources</option>
                <?php foreach ($sourceLabels as $key=>$label): if (!isset($sources[$key])) continue; ?>
                    <option value="<?= e($key) ?>"><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </label>
        <label><span class="sr-only">Folder or use</span>
            <select data-media-folder>
                <option value="">All folders</option>
                <?php foreach (array_keys($folders) as $folder): ?><option><?= e((string)$folder) ?></option><?php endforeach; ?>
            </select>
        </label>
        <?php if ($eligible && $eligible < count($items)): ?>
            <label data-upload-filter><input type="checkbox"> <?= $archived ? 'Restorable' : 'Removable' ?> only</label>
        <?php endif; ?>
    </div>
    <form method="post" action="/admin/media/archive" data-media-selection>
        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
        <input type="hidden" name="action" value="<?= $archived ? 'restore' : 'archive' ?>">
        <div class="media-results" hidden>
            <output data-media-results aria-live="polite"></output>
            <button type="button" data-media-reset hidden>Reset filters</button>
        </div>
        <fieldset class="admin-media-actions">
            <legend class="sr-only">Selected images</legend>
            <div class="media-actions__row">
                <output aria-live="polite" data-selection-count>0 selected</output>
                <button type="button" data-clear-selection hidden>Clear</button>
                <button type="button" data-copy-images hidden>Copy selected links</button>
                <label><input type="checkbox" name="confirm_change" value="1" required <?= !$eligible ? 'disabled' : '' ?>> Confirm <?= $archived ? 'restore' : 'removal' ?></label>
                <button class="btn btn-primary" type="submit" aria-describedby="media-selection-help" <?= !$eligible ? 'disabled' : '' ?>><?= $archived ? 'Restore' : 'Remove from library' ?></button>
            </div>
            <p id="media-selection-help"><?= $archived ? 'Restore up to 50 images to the library and image pickers.' : 'Removed images go to the archive. Files and existing links stay intact.' ?></p>
            <label data-copy-fallback hidden>Copy these image links<textarea readonly rows="2"></textarea></label>
        </fieldset>
        <p class="media-empty" data-media-empty hidden>No images match these filters. Try a different name or reset the filters.</p>
        <div class="admin-media-grid">
            <?php foreach ($cards as $index=>$card):
                ['media'=>$media,'path'=>$path,'name'=>$name,'source'=>$source,'folder'=>$folder,'selectable'=>$selectable,'preview'=>$preview]=$card;
                $inUse = !empty($media['in_use']);
                $reason = !$selectable ? ($inUse ? 'Protected · In use' : 'Protected · Not a library upload') : '';
                $date = substr((string)($media['created_at'] ?? ''), 0, 10);
            ?>
            <article class="admin-media-tile" data-source="<?= e($source) ?>" data-folder="<?= e($folder) ?>">
                <div class="media-thumbnail">
                    <?php if ($preview): ?>
                        <a data-media-preview href="<?= e($path) ?>" target="_blank" rel="noopener noreferrer" aria-label="Preview <?= e($name) ?>">
                            <img loading="lazy" src="<?= e($path) ?>" alt="">
                            <span>Preview</span>
                        </a>
                    <?php else: ?><span>Preview unavailable</span><?php endif; ?>
                    <label class="media-choice">
                        <input type="checkbox" data-media-choice aria-describedby="media-state-<?= $index ?><?= $reason ? ' media-reason-'.$index : '' ?>"
                            <?= $selectable ? 'name="media_ids[]" value="'.e((string)$media['id']).'"' : 'disabled' ?>>
                        <span class="sr-only">Select <?= e($name) ?></span>
                    </label>
                </div>
                <div class="media-caption">
                    <h3 title="<?= e($name) ?>"><?= e($name) ?></h3>
                    <p id="media-state-<?= $index ?>"><?= e(['site'=>'Site image','upload'=>'Upload','other'=>'Other file'][$source]) ?> · <?= e($folder) ?></p>
                    <?php if ($reason !== ''): ?><p class="media-protection" id="media-reason-<?= $index ?>"><?= e($reason) ?></p><?php endif; ?>
                </div>
                <div class="media-tools">
                    <?php if ($preview): ?><button type="button" data-copy-one aria-label="Copy link for <?= e($name) ?>" hidden>Copy link</button><?php endif; ?>
                    <details>
                        <summary>Details<span class="sr-only"> for <?= e($name) ?></span></summary>
                        <div class="media-metadata">
                            <strong><?= e($name) ?></strong>
                            <?php if ($date !== ''): ?><span><?= e($date) ?></span><?php endif; ?>
                            <?php if (!empty($media['description'])): ?><p><?= e($media['description']) ?></p><?php endif; ?>
                            <?php if (!$selectable): ?><p><?= $inUse ? 'This image is in use. Replace it in the content before removing it.' : 'This file is managed outside the library and cannot be removed here.' ?></p>
                            <?php elseif ($inUse): ?><p>Removing this image keeps existing links working.</p><?php endif; ?>
                            <code data-media-url><?= e($path) ?></code>
                            <?php if (!empty($media['used_in'])): ?>
                                <strong>Used in</strong>
                                <ul>
                                <?php foreach ($media['used_in'] as $u):
                                    $usageLabel = (string)($u['name'] ?? $u['id'] ?? 'Reference');
                                    $usagePath = match ($u['type'] ?? '') {
                                        'consultants'=>'/admin/consultants',
                                        'cms_pages'=>'/admin/pages',
                                        'settings'=>'/admin/settings',
                                        'campaign_pages','campaigns'=>isset($contexts['campaigns']) ? '/admin/campaigns' : null,
                                        'blog'=>isset($contexts['blog']) ? '/admin/blog' : null,
                                        default=>null,
                                    }; ?>
                                    <li><?php if ($usagePath): ?><a href="<?= e($usagePath) ?>"><?= e($usageLabel) ?></a><?php else: ?><?= e($usageLabel) ?><?php endif; ?></li>
                                <?php endforeach; ?>
                                </ul>
                            <?php endif; ?>
                        </div>
                    </details>
                </div>
            </article>
            <?php endforeach; ?>
        </div>
    </form>
    <dialog class="media-preview" aria-labelledby="media-preview-title">
        <div class="media-preview__header">
            <h2 id="media-preview-title"></h2>
            <button type="button" data-preview-close autofocus>Close</button>
        </div>
        <img alt="">
        <a target="_blank" rel="noopener noreferrer">Open original</a>
    </dialog>
    <script src="/assets/media-selection.js?v=<?= filemtime(app_path('assets/media-selection.js')) ?>" defer></script>
    <?php endif; ?>
</section>
