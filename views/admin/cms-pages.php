<?php use App\Services\{CmsPageService,CmsSectionRegistry}; ?>
<div class="admin-card cms-index">
    <h2><?= $schemaReady && !$pages && $pageError==='' ? 'Create your first page' : 'Your pages' ?></h2>
    <p>Build a page with text, photos, FAQs, live service information and programme enquiry forms. Drafts stay private until you publish.</p>
    <?php if ($pageError!==''): ?><p class="flash flash--error" role="alert"><?= e($pageError) ?></p><?php endif; ?>
    <?php if ($schemaReady===false): ?>
        <p role="status">Page storage is not yet initialized. Existing website content and media remain available. Initialize only the new page collection to enable authoring.</p>
        <form class="cms-editor-form" method="post" action="/admin/pages/save">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="page_action" value="initialize">
            <label class="cms-confirm"><input type="checkbox" name="confirm" value="1" required> Initialize native page storage without replacing existing records.</label>
            <button class="btn btn-primary" type="submit">Initialize page storage</button>
        </form>
    <?php elseif ($schemaReady===true && $pageError===''): ?>
    <?php if ($pages): ?>
    <nav class="cms-page-list" aria-label="Saved pages">
    <?php foreach ($pages as $item): ?>
        <a href="/admin/pages?slug=<?= e($item['slug']) ?>#cms-editor"<?= ($editor['state']['id']??null)===$item['slug']?' aria-current="page"':'' ?>>
            <span><strong><?= e($item['title']) ?></strong><small>/pages/<?= e($item['slug']) ?></small></span>
            <small><?= $item['published'] ? ($item['draft']?'Published · Draft changes':'Published') : ($item['draft']?'Draft':'Unpublished') ?></small>
        </a>
    <?php endforeach; ?>
    </nav>
    <details class="cms-create"<?= $editor===null?' open':'' ?>><summary>Create another page</summary>
    <?php endif; ?>
    <form class="cms-editor-form cms-new" method="post" action="/admin/pages/save">
        <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
        <input type="hidden" name="page_action" value="create">
        <div class="cms-editor-fields">
            <label>Page title<input name="title" maxlength="120" placeholder="Visitor guide" required></label>
            <label>Permanent address
                <span class="cms-address"><span>/pages/</span><input name="slug" maxlength="36" pattern="[a-z0-9]+(-[a-z0-9]+)*" placeholder="visitor-guide" autocomplete="off" spellcheck="false" aria-describedby="cms-address-help" required></span>
            </label>
        </div>
        <small id="cms-address-help">Use lowercase letters, numbers and single hyphens. The address stays the same if you rename the page.</small>
        <button class="btn btn-primary" type="submit">Create draft</button>
    </form>
    <?php if ($pages): ?></details><?php endif; ?>
    <?php endif; ?>
</div>
<?php if ($editor!==null): $state=$editor['state']; $values=CmsPageService::editDocument($state); ?>
<div class="cms-page-workspace">
    <div class="admin-card">
        <h2 id="cms-editor" tabindex="-1">Edit page</h2><p><code>/pages/<?= e($state['id']) ?></code> · <?= $state['published']!==null?'Published':'Unpublished' ?></p>
        <form class="cms-editor-form" method="post" action="/admin/pages/save">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="slug" value="<?= e($state['id']) ?>">
            <input type="hidden" name="revision" value="<?= e($editor['revision']) ?>">
            <label>Page title<input name="page[title]" maxlength="120" value="<?= e($values['title']) ?>" required></label>
            <label>Page description<textarea name="page[description]" maxlength="300" rows="3"><?= e($values['description']) ?></textarea></label>
            <?php foreach ($values['sections'] as $i=>$section): $prefix='page[sections]['.$i.']'; $type=$section['type']; ?>
                <fieldset class="cms-editor-section">
                    <legend><?= $i+1 ?>. <?= e(CmsSectionRegistry::TYPES[$type]['label']) ?></legend>
                    <input type="hidden" name="<?= e($prefix) ?>[id]" value="<?= e($section['id']) ?>">
                    <input type="hidden" name="<?= e($prefix) ?>[type]" value="<?= e($type) ?>">
                    <label>Visibility<select name="<?= e($prefix) ?>[visible]"><option value="1" <?= $section['visible']?'selected':'' ?>>Visible</option><option value="0" <?= !$section['visible']?'selected':'' ?>>Hidden</option></select></label>
                    <?php foreach (CmsSectionRegistry::TYPES[$type]['fields'] as $field=>$label): ?>
                        <?php if ($field==='campaign_id'): $chosen=$section['content']['campaign_id']; ?>
                        <label><?= e($label) ?>
                            <select name="<?= e($prefix) ?>[content][campaign_id]" aria-describedby="form-help-<?= e($section['id']) ?>">
                                <option value="">Choose a programme</option>
                                <?php if ($chosen!=='' && !isset($pageForms[$chosen])): ?>
                                    <option value="<?= e($chosen) ?>" selected>Saved programme unavailable</option>
                                <?php endif; ?>
                                <?php foreach ($pageForms??[] as $source): ?>
                                    <option value="<?= e($source['id']) ?>" <?= $source['id']===$chosen?'selected':'' ?>><?= e($source['title']) ?> (<?= e($source['slug']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <p class="cms-form-help" id="form-help-<?= e($section['id']) ?>">
                            <?php if (($pageForms??null)===null): ?>Forms could not load. Reload to check the saved selection.
                            <?php elseif (!$pageForms): ?>No forms available. Enable Campaigns and publish a programme first.
                            <?php else: ?>Questions, verification and fees follow the published programme. Changes apply everywhere you use this form.
                            <?php endif; ?>
                            <a href="/admin/campaigns" target="_blank" rel="noopener">Manage programmes</a>
                        </p>
                        <?php continue; endif; ?>
                        <?php if ($field==='image_url'): ?>
                        <div class="cms-image-field">
                            <label><?= e($label) ?>
                                <input name="<?= e($prefix) ?>[content][image_url]" maxlength="<?= CmsSectionRegistry::LIMITS['image_url'] ?>" value="<?= e($section['content']['image_url']) ?>" list="cms-images" data-page-image>
                            </label>
                            <div class="cms-image-tools">
                                <img width="64" height="64" alt="" hidden>
                                <?php if (!empty($pageImages)): ?><button class="btn btn-outline" type="button" aria-haspopup="dialog" data-image-choose hidden>Choose image</button><?php endif; ?>
                                <a href="/admin/media" target="_blank" rel="noopener">Manage images</a>
                            </div>
                            <?php if (empty($pageImages)): ?>
                                <small role="status"><?= ($pageImages??null)===null ? 'The library could not load. Your image path is unchanged.' : 'No available images. Upload one in the media library.' ?> You can also enter a local image path.</small>
                            <?php endif; ?>
                        </div>
                        <?php continue; endif; ?>
                        <label><?= e($label) ?>
                        <?php if ($field==='display_limit'): ?><select name="<?= e($prefix) ?>[content][display_limit]"><?php for ($count=1;$count<=12;$count++): ?><option value="<?= $count ?>" <?= (string)$count===$section['content']['display_limit']?'selected':'' ?>><?= $count ?></option><?php endfor; ?></select>
                        <?php elseif ($field==='body'): ?><textarea name="<?= e($prefix) ?>[content][body]" rows="5" maxlength="6000"><?= e($section['content']['body']) ?></textarea>
                        <?php else: ?><input name="<?= e($prefix) ?>[content][<?= e($field) ?>]" maxlength="<?= CmsSectionRegistry::LIMITS[$field] ?>" value="<?= e($section['content'][$field]) ?>"><?php endif; ?>
                        </label>
                    <?php endforeach; ?>
                    <div class="cms-actions">
                        <?php foreach (['up'=>'Move up','down'=>'Move down','duplicate'=>'Duplicate','remove'=>'Remove'] as $op=>$label): ?>
                            <button type="submit" class="btn btn-outline" name="page_action" value="<?= e($op.':'.$section['id']) ?>" <?= ($op==='up'&&$i===0)||($op==='down'&&$i===count($values['sections'])-1)||($op==='duplicate'&&count($values['sections'])>=CmsSectionRegistry::LIMIT)?'disabled':'' ?>><?= e($label) ?></button>
                        <?php endforeach; ?>
                    </div>
                </fieldset>
            <?php endforeach; ?>
            <div class="cms-actions"><button class="btn btn-primary" type="submit" name="page_action" value="save">Save draft</button></div>
            <h3>Add a section</h3>
            <div class="cms-actions"><?php foreach (CmsSectionRegistry::TYPES as $type=>$definition): ?><button class="btn btn-outline" name="page_action" value="add:<?= e($type) ?>" type="submit" <?= count($values['sections'])>=CmsSectionRegistry::LIMIT?'disabled':'' ?>>+ <?= e($definition['label']) ?></button><?php endforeach; ?></div>
            <p><small>Section actions save the current valid fields. Live sections read current published service records; they never duplicate or publish those records. Preview shows only saved visible sections. Maximum <?= CmsSectionRegistry::LIMIT ?> sections.</small></p>
        </form>
    </div>
    <aside class="admin-card cms-preview" id="cms-preview" tabindex="-1">
        <h2>Saved <?= $state['draft']!==null?'draft':'publication' ?> preview</h2>
        <?php if ($state['published']!==null): ?><p><a href="/pages/<?= e($state['id']) ?>" target="_blank" rel="noopener">Open published page ↗</a></p><?php endif; ?>
        <?php $document=$values;$preview=true; require __DIR__.'/../partials/cms-page-document.php'; ?>
        <?php $actions=[]; if ($state['draft']!==null) {$actions['publish']='Publish saved draft';$actions['discard']='Discard draft';} if ($state['published']!==null) $actions['unpublish']='Unpublish'; if ($state['can_restore']) $actions['restore']='Restore previous publication'; ?>
        <?php if ($actions): ?>
            <form class="cms-editor-form" method="post" action="/admin/pages/save">
                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                <input type="hidden" name="slug" value="<?= e($state['id']) ?>">
                <input type="hidden" name="revision" value="<?= e($editor['revision']) ?>">
                <label class="cms-confirm"><input type="checkbox" name="confirm" value="1" required> Confirm the selected action using saved content. Restore discards any draft.</label>
                <div class="cms-actions"><?php foreach ($actions as $action=>$label): ?><button class="btn <?= $action==='publish'?'btn-primary':'btn-outline' ?>" type="submit" name="page_action" value="<?= e($action) ?>"><?= e($label) ?></button><?php endforeach; ?></div>
            </form>
        <?php endif; ?>
    </aside>
</div>
<?php endif; ?>

<?php if (!empty($pageImages)): ?>
<datalist id="cms-images">
    <?php foreach ($pageImages as $url=>$name): ?><option value="<?= e($url) ?>" label="<?= e($name) ?>"></option><?php endforeach; ?>
</datalist>
<dialog id="cms-image-picker" aria-labelledby="cms-image-heading">
    <header><h2 id="cms-image-heading">Choose an image</h2><button class="btn btn-outline" type="button" data-picker-close>Cancel</button></header>
    <label>Search images<input type="search" placeholder="Filter by filename" autocomplete="off"></label>
    <p role="status"></p>
    <div class="cms-image-grid"></div>
    <button class="btn btn-outline" type="button" data-picker-more hidden>Show more images</button>
</dialog>
<?php endif; ?>
<script defer src="/assets/cms-pages.js?v=<?= filemtime(app_path('assets/cms-pages.js')) ?>"></script>
