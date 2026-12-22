<section class="admin-card" id="site-navigation" tabindex="-1" aria-labelledby="navigation-title">
    <h2 id="navigation-title">Primary menu</h2>
    <?= $__feedback['site-navigation'] ?? '' ?>
    <?php if (!empty($navigationError)): ?><p class="flash flash--error" role="alert"><?= e($navigationError) ?></p><?php endif; ?>
    <?php if (is_array($navigationEditor ?? null)):
        $menu = $navigationEditor;
        $menuRow = static function (array $item, int $position) use ($menu): void {
            $key = $item['key'];
            $entry = $menu['catalogue'][$key] ?? null;
            $builtIn = in_array($key, ['programs', 'blog'], true);
        ?>
        <li data-key="<?= e($key) ?>">
            <fieldset>
                <legend><span data-nav-position><?= $position ?></span>. <span data-nav-name><?= e($entry['label'] ?? $key) ?></span></legend>
                <?php if (!$entry && $key !== ''): ?>
                    <p class="nav-editor-warning">Unavailable destination. Hide or remove it before publishing.</p>
                <?php endif; ?>
                <div class="nav-editor-fields">
                    <label>Menu label
                        <input type="text" pattern="[^&lt;&gt;]*" data-nav-label maxlength="60" value="<?= e($item['label']) ?>" placeholder="<?= e($entry['label'] ?? $key) ?>">
                    </label>
                    <label>Group
                        <input type="text" pattern="[^&lt;&gt;]*" data-nav-group maxlength="40" value="<?= e($item['group']) ?>" placeholder="<?= $builtIn ? 'Built-in submenu' : 'Optional' ?>" <?= $builtIn ? 'disabled' : '' ?>>
                    </label>
                </div>
                <div class="nav-editor-actions">
                    <label><input type="checkbox" data-nav-visible <?= $item['visible'] ? 'checked' : '' ?>> Show in menu</label>
                    <label><input type="checkbox" data-nav-footer <?= $item['footer'] ? 'checked' : '' ?>> Include in footer</label>
                    <div class="nav-editor-move">
                        <button type="button" class="btn" data-nav-move="-1">Move up</button>
                        <button type="button" class="btn" data-nav-move="1">Move down</button>
                        <button type="button" class="btn" data-nav-remove>Remove</button>
                    </div>
                </div>
            </fieldset>
        </li>
        <?php };
        $menuPreview = static function (array $links): void { ?>
            <?php if (!$links): ?><p>No visible destinations are available.</p><?php return; endif; ?>
            <ol class="nav-editor-links">
                <?php foreach ($links as $link): ?>
                    <li>
                        <?php if ($link['group'] !== ''): ?><span><?= e($link['group']) ?> / </span><?php endif; ?>
                        <a href="<?= e($link['url']) ?>" target="_blank" rel="noopener"><?= e($link['label']) ?></a>
                        <?php if ($link['footer']): ?><small>Footer</small><?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php }; ?>
    <p>Arrange header links and choose which ones also appear in the footer. Save a draft to preview it. Your site identity is saved separately.</p>
    <div class="nav-editor-workspace">
        <form id="navigation-form" class="admin-form" method="post" action="/admin/site-profile/save">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="navigation_revision" value="<?= e($menu['revision']) ?>">
            <input type="hidden" name="navigation_action" value="save_draft">
            <input type="hidden" name="navigation_items" disabled>
            <p id="navigation-fallback">JavaScript is required to edit menu links. You can still review the published menu and any saved draft.</p>
            <fieldset id="navigation-controls" disabled>
                <legend><?= $menu['state']['draft'] === null ? 'Edit menu' : 'Edit saved draft' ?></legend>
                <p>Leave a label blank to use its default. Give adjacent links the same group name to create a submenu. Programmes and blog have their own submenus.</p>
                <ol id="navigation-rows" data-count="<?= count($menu['items']) ?>">
                    <?php foreach ($menu['items'] as $position => $item) $menuRow($item, $position + 1); ?>
                </ol>
                <div class="nav-editor-add">
                    <label>Destination
                        <select id="navigation-catalogue">
                            <option value="">Choose a destination</option>
                            <?php foreach ($menu['catalogue'] as $key => $entry): ?>
                                <option value="<?= e($key) ?>" data-label="<?= e($entry['label']) ?>"><?= e($entry['label']) ?> · <?= e($entry['url']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <button id="navigation-add" class="btn" type="button" disabled>Add link</button>
                </div>
                <p role="status" id="navigation-status"></p>
                <button id="navigation-save" class="btn btn-primary" type="submit" disabled>Save menu draft</button>
            </fieldset>
        </form>
        <aside aria-label="Menu previews" class="nav-editor-review">
            <section id="navigation-live">
                <h3>Published menu</h3>
                <?php $menuPreview($menu['live']); ?>
            </section>
            <section id="navigation-preview">
                <h3>Saved draft preview</h3>
                <?php if ($menu['preview'] === null): ?><p>No saved menu draft.</p>
                <?php else: $menuPreview($menu['preview']); endif; ?>
            </section>
            <?php
            $menuActions = [];
            if ($menu['state']['draft'] !== null) {
                $menuActions['publish'] = ['Publish menu', 'Replace the published menu with the saved draft.'];
                $menuActions['discard'] = ['Discard menu draft', 'Discard the saved draft and keep the published menu.'];
            }
            if ($menu['state']['can_restore']) {
                $menuActions['restore'] = ['Restore previous menu', 'Restore the previous menu and discard any draft.'];
            }
            foreach ($menuActions as $action => [$label, $confirmation]): ?>
                <form class="admin-form" method="post" action="/admin/site-profile/save">
                    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                    <input type="hidden" name="navigation_revision" value="<?= e($menu['revision']) ?>">
                    <label><input type="checkbox" name="confirm" value="1" required> <?= e($confirmation) ?></label>
                    <button type="submit" class="btn <?= $action === 'publish' ? 'btn-primary' : '' ?>" name="navigation_action" value="<?= e($action) ?>"><?= e($label) ?></button>
                </form>
            <?php endforeach; ?>
        </aside>
    </div>
    <template id="navigation-row-template">
        <?php $menuRow(['key'=>'', 'label'=>'', 'group'=>'', 'visible'=>true, 'footer'=>false], 1); ?>
    </template>
    <script src="/assets/site-navigation.js?v=<?= filemtime(app_path('assets/site-navigation.js')) ?>" defer></script>
    <?php endif; ?>
</section>
