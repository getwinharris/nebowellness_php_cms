<section class="campaign-details-editor" id="campaign-details-editor" aria-labelledby="campaign-details-title">
    <h3 id="campaign-details-title">Programme details</h3>
    <label>Body (Markdown)
        <textarea name="body" id="field-body" rows="7" aria-describedby="campaign-details-help"></textarea>
    </label>
    <p id="campaign-details-help">The body appears first. Add optional text or frequently asked questions below it. With visible sections, the combined limit is 12,000 characters.</p>
    <div id="campaign-details-tools" hidden>
        <input type="hidden" name="detail_sections" disabled>
        <ol id="campaign-detail-list"></ol>
        <div class="campaign-detail-actions">
            <button type="button" class="btn btn-outline" data-detail-add="rich_text">Add text</button>
            <button type="button" class="btn btn-outline" data-detail-add="faq">Add FAQ</button>
            <button type="button" class="btn btn-ghost" data-detail-undo hidden>Undo removal</button>
            <span data-detail-count></span>
        </div>
        <p class="sr-only" data-detail-status role="status"></p>
        <div class="campaign-detail-actions">
            <button type="button" class="btn btn-secondary" id="campaign-preview-details" aria-controls="campaign-details-preview">Preview details</button>
            <span>Preview shows visible content without saving.</span>
        </div>
        <p id="campaign-details-error" class="campaign-editor-error" role="alert" hidden></p>
        <section id="campaign-details-preview" aria-labelledby="campaign-preview-title" hidden>
            <h4 id="campaign-preview-title" tabindex="-1">Details preview</h4>
            <div class="campaign-page__body"></div>
        </section>
    </div>
</section>
<template id="campaign-detail-template">
    <li>
        <fieldset class="campaign-field-controls">
            <legend></legend>
            <label><span data-detail-title></span><input data-detail-heading maxlength="180"></label>
            <label><span data-detail-copy></span><textarea data-detail-body rows="4" maxlength="6000"></textarea></label>
            <div class="campaign-detail-actions">
                <label class="campaign-field-check"><input type="checkbox" data-detail-visible> Show on page</label>
                <button type="button" class="btn btn-ghost" data-detail-move="-1">Move up</button>
                <button type="button" class="btn btn-ghost" data-detail-move="1">Move down</button>
                <button type="button" class="btn btn-ghost" data-detail-remove>Remove</button>
            </div>
        </fieldset>
    </li>
</template>
<script src="/assets/campaign-details.js?v=<?= filemtime(app_path('assets/campaign-details.js')) ?>" defer></script>
