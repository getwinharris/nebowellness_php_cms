(() => {
    'use strict';
    const form = document.getElementById('resource-form');
    const editor = document.getElementById('campaign-details-editor');
    if (!form || !editor) return;
    const tools = document.getElementById('campaign-details-tools');
    const list = document.getElementById('campaign-detail-list');
    const template = document.getElementById('campaign-detail-template');
    const field = form.elements.detail_sections;
    const status = form.elements.status;
    const count = tools.querySelector('[data-detail-count]');
    const notice = tools.querySelector('[data-detail-status]');
    const undo = tools.querySelector('[data-detail-undo]');
    const addButtons = tools.querySelectorAll('[data-detail-add]');
    const preview = document.getElementById('campaign-details-preview');
    const show = document.getElementById('campaign-preview-details');
    const error = document.getElementById('campaign-details-error');
    const limit = 20;
    let removed = null;
    let request = null;
    let editable = true;

    function invalidatePreview() {
        request?.abort();
        request = null;
        show.disabled = !editable;
        show.textContent = 'Preview details';
        notice.textContent = '';
        preview.hidden = true;
        preview.querySelector('.campaign-page__body').replaceChildren();
        error.hidden = editable;
    }

    function sections() {
        return [...list.children].map(row => ({
            id: row.dataset.id, type: row.dataset.type,
            visible: row.querySelector('[data-detail-visible]').checked,
            content: {
                heading: row.querySelector('[data-detail-heading]').value,
                body: row.querySelector('[data-detail-body]').value,
            },
        }));
    }

    function refresh(changed = true, announcement = '') {
        invalidatePreview();
        const length = list.children.length;
        [...list.children].forEach((row, i) => {
            const faq = row.dataset.type === 'faq';
            const visible = row.querySelector('[data-detail-visible]').checked;
            const published = visible && status.value === 'published';
            const heading = row.querySelector('[data-detail-heading]');
            const body = row.querySelector('[data-detail-body]');
            row.querySelector('legend').textContent = (i + 1) + '. ' + (faq ? 'FAQ' : 'Text') + (visible ? '' : ' (hidden)');
            heading.required = published && faq;
            body.required = published;
            heading.setCustomValidity(heading.required && !heading.value.trim() ? 'Enter the question before publishing.' : '');
            body.setCustomValidity(body.required && !body.value.trim() ? 'Enter the section text before publishing.' : '');
            row.querySelector('[data-detail-move="-1"]').disabled = i === 0;
            row.querySelector('[data-detail-move="1"]').disabled = i === length - 1;
        });
        for (const button of addButtons) button.disabled = !editable || length >= limit;
        count.textContent = length + ' of ' + limit + ' sections';
        undo.hidden = !removed;
        undo.disabled = length >= limit;
        notice.textContent = announcement;
        // Omitting the field preserves unedited records. An explicit [] removes the last section.
        if (changed) {
            field.value = JSON.stringify(sections());
            field.disabled = false;
        }
    }

    function makeRow(section) {
        const row = template.content.firstElementChild.cloneNode(true);
        const faq = section.type === 'faq';
        row.dataset.id = section.id;
        row.dataset.type = section.type;
        row.querySelector('[data-detail-title]').textContent = faq ? 'Question' : 'Heading (optional)';
        row.querySelector('[data-detail-copy]').textContent = faq ? 'Answer (Markdown)' : 'Text (Markdown)';
        row.querySelector('[data-detail-heading]').value = section.content.heading;
        row.querySelector('[data-detail-body]').value = section.content.body;
        row.querySelector('[data-detail-visible]').checked = section.visible;
        return row;
    }

    function load(saved) {
        list.replaceChildren();
        removed = null;
        field.disabled = true;
        field.value = '';
        editable = true;
        try {
            const rows = saved === undefined ? [] : saved;
            editable = Array.isArray(rows) && rows.length <= limit && rows.every(row =>
                row && typeof row.id === 'string' && /^[a-f0-9]{16}$/.test(row.id) &&
                ['rich_text', 'faq'].includes(row.type) && typeof row.visible === 'boolean' &&
                typeof row.content?.heading === 'string' && typeof row.content.body === 'string');
            if (editable) rows.forEach(section => list.append(makeRow(section)));
        } catch {
            editable = false;
        }
        refresh(false);
        if (!editable) {
            count.textContent = 'Sections unavailable';
            error.textContent = 'Saved sections could not be loaded. Reload the page. If this continues, have the stored sections checked before saving.';
        }
    }

    for (const button of addButtons) button.addEventListener('click', () => {
        const row = makeRow({id: '', type: button.dataset.detailAdd, visible: true, content: {heading: '', body: ''}});
        list.append(row);
        refresh(true, 'Section added.');
        row.querySelector('[data-detail-heading]').focus();
    });
    list.addEventListener('click', event => {
        const button = event.target.closest('button');
        if (!button) return;
        const row = button.closest('li');
        const index = [...list.children].indexOf(row);
        if (button.hasAttribute('data-detail-remove')) {
            removed = {row, index};
            row.remove();
            refresh(true, 'Section removed. Undo is available.');
            undo.focus();
            return;
        }
        const next = index + Number(button.dataset.detailMove);
        if (next < index) list.insertBefore(row, list.children[next]);
        else list.insertBefore(list.children[next], row);
        refresh(true, 'Moved to position ' + (next + 1) + '.');
        (button.disabled ? row.querySelector('[data-detail-heading]') : button).focus();
    });
    undo.addEventListener('click', () => {
        const {row, index} = removed;
        list.insertBefore(row, list.children[index] ?? null);
        removed = null;
        refresh(true, 'Section restored.');
        row.querySelector('[data-detail-heading]').focus();
    });
    list.addEventListener('input', () => refresh());
    status.addEventListener('change', () => refresh(false));
    form.elements.body.addEventListener('input', invalidatePreview);
    form.addEventListener('reset', () => load([]));
    form.addEventListener('submit', invalidatePreview);
    document.querySelectorAll('.edit-item').forEach(button => {
        button.addEventListener('click', () => {
            // The shared resource editor repaints saved thumbnails but a file input keeps its old upload.
            document.getElementById('field-media-files').value = '';
            load(JSON.parse(button.dataset.item).detail_sections);
        });
    });

    show.addEventListener('click', async () => {
        invalidatePreview();
        const active = new AbortController();
        request = active;
        const timer = setTimeout(() => active.abort(), 20000);
        show.disabled = true;
        show.textContent = 'Loading preview…';
        notice.textContent = 'Loading preview.';
        const data = new FormData();
        data.set('_preview_details', '1');
        for (const name of ['id', 'revision', '_csrf', 'body', 'status']) data.set(name, form.elements[name].value);
        data.set('detail_sections', JSON.stringify(sections()));
        try {
            const response = await fetch(form.action, {
                method: 'POST', headers: {Accept: 'application/json'}, body: data,
                signal: active.signal, redirect: 'error', cache: 'no-store',
            });
            const result = await response.json();
            if (request !== active) return;
            if (!response.ok || typeof result.html !== 'string') {
                error.textContent = result.error || 'The preview could not be loaded.';
                error.hidden = false;
                return;
            }
            const body = preview.querySelector('.campaign-page__body');
            // Only the server's sanitized public renderer supplies HTML. Never insert raw editor text.
            const markup = document.createElement('template');
            markup.innerHTML = result.html;
            // Resolve only local raster assets here. Other images must not contact an
            // external host or request an application route in the owner's session.
            for (const image of markup.content.querySelectorAll('img')) {
                const path = image.getAttribute('src') || '';
                if (!/^\/assets\/images\/(?:[a-z0-9_-]+\/)*[a-z0-9_-]+\.(?:png|jpe?g|webp|gif)$/i.test(path)) {
                    image.replaceWith(document.createTextNode(image.alt || 'Image hidden in preview'));
                }
            }
            body.replaceChildren(markup.content);
            if (!body.textContent.trim() && !body.querySelector('img')) body.textContent = 'No visible content yet.';
            for (const link of body.querySelectorAll('a[href]')) {
                link.target = '_blank';
                link.rel = 'noopener noreferrer';
            }
            preview.hidden = false;
            if (document.activeElement === document.body || document.activeElement === show) preview.querySelector('h4').focus();
        } catch {
            if (request === active) {
                error.textContent = 'Preview is unavailable. Your changes are still here. Try again.';
                error.hidden = false;
            }
        } finally {
            clearTimeout(timer);
            if (request === active) {
                request = null;
                notice.textContent = preview.hidden ? '' : 'Preview ready.';
                show.disabled = false;
                show.textContent = 'Preview details';
            }
        }
    });

    load([]);
    tools.hidden = false;
})();
