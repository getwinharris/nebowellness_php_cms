<div class="admin-bar" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:var(--space-sm);margin-bottom:var(--space-lg)">
    <h2 style="margin:0"><?= e($title ?? 'Blog') ?></h2>
    <button class="btn btn-primary" type="button" id="blog-new" aria-controls="blog-form" aria-expanded="false">+ New Post</button>
</div>

<form method="post" action="/admin/blog/save" id="blog-form" class="admin-blog-editor" hidden>
    <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
    <input type="hidden" id="edit-slug" value="">
    <input type="hidden" name="revision" id="edit-revision" value="new">
    <input type="hidden" name="type" id="edit-type" value="blog">
    <div class="admin-blog-editor__grid">
        <label>Title <button type="button" class="btn btn-sm btn-outline be-enhance-inline" id="enhance-title">Enhance</button> <input type="text" name="title" id="edit-title" required style="width:100%"></label>
        <label>Category
            <select name="category" id="edit-category" style="width:100%">
                <option value="">Uncategorized</option>
                <?php foreach ($categories as $cat): ?>
                <option value="<?= e($cat['slug'] ?? '') ?>"><?= e($cat['name'] ?? $cat['slug'] ?? '') ?></option>
                <?php endforeach; ?>
            </select>
        </label>
    </div>

    <details class="be-settings">
        <summary>Post settings <span>slug, image, excerpt, SEO — date and author are automatic</span></summary>
        <div class="admin-blog-editor__grid">
        <label>Slug <input type="text" name="slug" id="edit-slug-display" placeholder="auto-from-title" style="width:100%"></label>
        <label>Article template
            <select name="template" id="edit-template" style="width:100%">
                <option value="editorial">Editorial story</option>
                <option value="product">Product guide</option>
                <option value="tool">Tool or feature guide</option>
                <option value="help">Customer task guide</option>
            </select>
        </label>
        <label class="admin-blog-editor__wide">Thumbnail and article image <input type="text" name="og_image" id="edit-image" placeholder="/assets/images/blog/article.webp" style="width:100%"><small>Use the same cropped 16:9 image on the blog card and article page.</small></label>
        <label class="admin-blog-editor__wide">Image description <input type="text" name="image_alt" id="edit-image-alt" placeholder="Describe what is visible in the screenshot" style="width:100%"></label>
        <label class="admin-blog-editor__wide">Source page URL <input type="url" name="source_url" id="edit-source-url" placeholder="https://example.com/login" style="width:100%"><small>For UI documentation, link the exact page represented by the screenshot.</small></label>
        <label>Summary <textarea name="summary" id="edit-summary" rows="2" style="width:100%"></textarea></label>
        <label>Display order <input type="number" name="order" id="edit-order" min="0" step="1" style="width:100%"></label>
        <label class="admin-blog-editor__wide">Excerpt <textarea name="excerpt" id="edit-excerpt" rows="2" style="width:100%"></textarea></label>
        <label class="admin-blog-editor__wide">SEO Keywords <input type="text" name="keywords" id="edit-keywords" placeholder="naturopathy, gut health, lifestyle medicine" style="width:100%"><small>Comma-separated keywords for search engine indexing.</small></label>
        <?php // Both are filled in on save from today's date and the signed-in admin.
              // They stay here for backdating a post or crediting someone else. ?>
        <label>Published At <input type="date" name="published_at" id="edit-date" style="width:100%"><small>Leave blank for today. Future dates publish at midnight (<?= e(date_default_timezone_get()) ?>) when publication is enabled.</small></label>
        <label>Publication <select name="published" id="edit-published"><option value="true">Publish when due</option><option value="false">Keep hidden</option></select></label>
        <label>Author <input type="text" name="author" id="edit-author" placeholder="<?= e($currentAuthor ?? 'Admin') ?>" style="width:100%"><small>Leave blank to credit <?= e($currentAuthor ?? 'Admin') ?>.</small></label>
        </div>
    </details>

    <div class="admin-blog-editor__grid">
        <div class="admin-blog-editor__wide">
            <div class="be-tabs">
                <div role="tablist" aria-label="Editor view">
                    <button type="button" class="be-tab is-active" data-mode="document" role="tab" aria-selected="true" aria-controls="be-document" tabindex="0">Edit as document</button>
                    <button type="button" class="be-tab" data-mode="markdown" role="tab" aria-selected="false" aria-controls="edit-content" tabindex="-1">Edit Markdown</button>
                    <button type="button" class="be-tab" data-mode="preview" role="tab" aria-selected="false" aria-controls="be-preview" tabindex="-1">Preview</button>
                </div>
                <button type="button" class="btn btn-sm btn-outline" id="generate-draft">AI draft</button>
                <button type="button" class="btn btn-sm btn-outline be-enhance" id="enhance-content">Enhance content</button>
            </div>

            <div class="be-toolbar" id="be-toolbar">
                <select id="be-block" title="Text style">
                    <option value="p">Paragraph</option>
                    <option value="h1">Heading 1</option>
                    <option value="h2">Heading 2</option>
                    <option value="h3">Heading 3</option>
                </select>
                <span class="be-sep"></span>
                <button type="button" data-cmd="bold" title="Bold"><strong>B</strong></button>
                <button type="button" data-cmd="italic" title="Italic"><em>I</em></button>
                <button type="button" data-cmd="insertUnorderedList" title="Bulleted list">&bull; List</button>
                <button type="button" data-cmd="insertOrderedList" title="Numbered list">1. List</button>
                <button type="button" data-cmd="formatBlock" data-arg="blockquote" title="Quote">&ldquo; Quote</button>
                <button type="button" data-cmd="formatBlock" data-arg="pre" title="Code">Code</button>
                <span class="be-sep"></span>
                <button type="button" id="be-link" title="Link">Link</button>
                <button type="button" id="be-image" title="Image">Image</button>
                <button type="button" id="be-table" title="Table">Table</button>
            </div>

            <!-- Document mode. Edits HTML for familiarity, but only Markdown is ever saved. -->
            <div id="be-document" aria-label="Document" class="be-surface" contenteditable="true" role="textbox" aria-multiline="true"></div>

            <!-- Markdown mode. This is the exact text written to content/blog/posts/{slug}.md -->
            <textarea name="content" id="edit-content" aria-label="Markdown" class="be-surface be-code" rows="18" hidden></textarea>

            <!-- Preview mode. Same renderer and article styles as the public page. -->
            <div id="be-preview" aria-label="Preview" role="tabpanel" tabindex="0" class="be-surface be-preview blog-post__body" hidden></div>

            <p id="blog-ai-status" class="be-hint" role="status" aria-live="polite"></p>
            <div id="blog-ai-review" hidden>
                <label for="blog-ai-suggestion">Review AI suggestion (not saved)</label>
                <textarea id="blog-ai-suggestion" class="be-surface be-code" rows="8" readonly></textarea>
                <button type="button" class="btn btn-sm btn-primary" id="blog-ai-apply">Apply suggestion</button>
                <button type="button" class="btn btn-sm btn-outline" id="blog-ai-discard">Discard</button>
            </div>
            <p class="be-hint">Saved as Markdown in <code>content/blog/posts/</code>. Switching modes keeps your content.</p>
        </div>

        <div class="admin-blog-editor__wide be-media">
            <strong>Article image</strong>
            <div class="be-media__row">
                <input type="file" id="be-upload" accept="image/png,image/jpeg,image/webp,image/gif">
                <button type="button" class="btn btn-sm btn-outline" id="be-pick">Choose from library</button>
            </div>
            <div class="be-media__grid" id="be-library" hidden>
                <?php foreach (($mediaFiles ?? []) as $__m): $__p = $__m['url'] ?? $__m['path'] ?? ''; if (!$__p) continue; ?>
                    <button type="button" class="be-media__item" data-path="<?= e($__p) ?>" title="<?= e(basename($__p)) ?>">
                        <img src="<?= e($__p) ?>" alt="" loading="lazy">
                    </button>
                <?php endforeach; ?>
                <?php if (empty($mediaFiles)): ?><p class="be-hint">No images in the library yet. Upload an image above.</p><?php endif; ?>
            </div>
        </div>

        <label class="admin-blog-editor__wide" style="display:flex;align-items:center;flex-wrap:wrap;gap:8px;font-weight:600">
            <input type="checkbox" name="notify_subscribers" value="1" style="width:16px;height:16px;margin:0">
            Email this article to registered customers
            <small style="font-weight:400;color:var(--color-text-muted)">Only for a new post that is public now; scheduled or hidden articles do not send automatically.</small>
        </label>
        <div style="display:flex;gap:var(--space-sm);flex-wrap:wrap">
            <button class="btn btn-primary" type="submit">Save</button>
            <button class="btn btn-outline" type="button" id="blog-cancel">Cancel</button>
        </div>
    </div>
</form>

<?php if (isset($publicationReport)): ?>
<p class="be-hint" role="status">Editorial publication eligibility (<?= e($publicationReport['timezone']) ?>): <?= (int)$publicationReport['counts']['visible'] ?> visible · <?= (int)$publicationReport['counts']['scheduled'] ?> scheduled · <?= (int)$publicationReport['counts']['hidden'] ?> hidden · <?= (int)$publicationReport['counts']['invalid'] ?> invalid. <?= $publicationReport['next_date'] ? 'Next due: '.e($publicationReport['next_date']) : 'No scheduled posts.' ?></p>
<?php endif; ?>
<?php if (!empty($historySlug)): ?>
<section class="admin-card" aria-label="Article revision history">
    <h2>Revision history: <?= e($historySlug) ?></h2>
    <p>Previous Markdown versions are private. Restore changes article content, not its publication date, visibility, category or type. No subscriber email is sent.</p>
    <?php if (!empty($historyError)): ?><p role="alert"><?= e($historyError) ?></p><?php elseif (!$history): ?><p>No previous revisions recorded.</p><?php else:
    $current=null;foreach ($posts as $candidate) if($candidate['slug']===$historySlug){$current=$candidate;break;}
    foreach($history as $revision): ?>
    <div class="blog-revision-row">
        <div><strong><?= e($revision['saved_at']) ?></strong><br><small><?= e(substr($revision['revision'],0,12)) ?> · <?= (int)$revision['bytes'] ?> bytes</small></div>
        <a class="btn btn-outline" href="/admin/blog?history=<?= e(rawurlencode($historySlug)) ?>&amp;version=<?= e($revision['revision']) ?>">Compare version</a>
    </div>
    <?php endforeach; endif; ?>
    <?php if (!empty($historyPreview)&&!empty($current)): ?>
        <h3>Review selected revision</h3>
        <div class="blog-revision-compare">
            <section><h4>Current: <?= e((string)($current['title']??'')) ?></h4><pre><?= e(mb_substr((string)$current['content'],0,12000)) ?></pre></section>
            <section><h4>Previous: <?= e($historyPreview['title']) ?></h4><pre><?= e(mb_substr($historyPreview['content'],0,12000)) ?></pre></section>
        </div>
        <?php if(mb_strlen((string)$current['content'])>12000||mb_strlen($historyPreview['content'])>12000): ?><p>Preview truncated to 12,000 characters per version. Restore uses the complete saved version.</p><?php endif; ?>
        <form method="post" action="/admin/blog/restore" class="cms-editor-form">
            <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
            <input type="hidden" name="slug" value="<?= e($historySlug) ?>">
            <input type="hidden" name="revision" value="<?= e($current['_revision']) ?>">
            <input type="hidden" name="restore_revision" value="<?= e($historyPreview['revision']) ?>">
            <label><input type="checkbox" name="confirm" value="1" required> Restore this version while keeping current publication settings</label>
            <button class="btn btn-outline" type="submit">Restore content</button>
        </form>
    <?php endif; ?>
</section>
<?php endif; ?>
<div class="table-wrap" style="background:var(--color-white);border-radius:var(--radius-md);border:1px solid var(--color-border)">
<table>
    <thead><tr><th>Title</th><th>Category</th><th>Published</th><th>Date</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($posts as $post): ?>
    <tr>
        <td><a href="/blog/<?= e($post['slug'] ?? '') ?>" target="_blank"><?= e($post['title'] ?? 'Untitled') ?></a></td>
        <td><?= e($post['category'] ?? '') ?></td>
        <td><?= e(ucfirst(\App\Services\BlogService::publicationState($post))) ?></td>
        <td><?= e($post['published_at'] ?? '') ?></td>
        <td>
            <a class="btn btn-sm btn-ghost" href="/admin/blog?history=<?= e(rawurlencode($post['slug'])) ?>">Revisions</a>
            <button class="btn btn-sm btn-ghost" type="button" data-edit-post="<?= e(json_encode($post, JSON_INVALID_UTF8_SUBSTITUTE)) ?>">Edit</button>
            <?php $__live = !empty($post['published']); ?>
            <form method="post" action="/admin/blog/toggle" style="display:inline">
                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                <input type="hidden" name="slug" value="<?= e($post['slug'] ?? '') ?>">
                <input type="hidden" name="revision" value="<?= e($post['_revision'] ?? '') ?>">
                <button class="btn btn-sm btn-ghost" title="<?= $__live ? 'Hide from the site' : 'Publish to the site' ?>"
                        aria-label="<?= $__live ? 'Hide post' : 'Publish post' ?>">
                    <?php if ($__live): ?>
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                    <?php else: ?>
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0112 20c-7 0-11-8-11-8a18.45 18.45 0 015.06-5.94M9.9 4.24A9.12 9.12 0 0112 4c7 0 11 8 11 8a18.5 18.5 0 01-2.16 3.19m-6.72-1.07a3 3 0 11-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>
                    <?php endif; ?>
                </button>
            </form>
            <form method="post" action="/admin/blog/delete" style="display:inline" data-confirm-delete>
                <input type="hidden" name="_csrf" value="<?= e($csrf) ?>">
                <input type="hidden" name="slug" value="<?= e($post['slug'] ?? '') ?>">
                <input type="hidden" name="revision" value="<?= e($post['_revision'] ?? '') ?>">
                <button class="btn btn-sm btn-ghost" style="color:var(--color-error)">Delete</button>
            </form>
        </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>

<script src="/assets/blog-editor.js?v=<?= filemtime(app_path('assets/blog-editor.js')) ?>" defer></script>
<script src="/assets/blog-editorial.js?v=<?= filemtime(app_path('assets/blog-editorial.js')) ?>" defer></script>
