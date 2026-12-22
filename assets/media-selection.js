(() => {
    const library = document.querySelector('[data-media-library]');
    const form = library?.querySelector('[data-media-selection]');
    if (!form) return;
    const find = selector => library.querySelector(selector);
    const search = find('[data-media-search]');
    const source = find('[data-media-source]');
    const folder = find('[data-media-folder]');
    const removable = find('[data-upload-filter] input');
    const reset = find('[data-media-reset]');
    const count = find('[data-selection-count]');
    const clear = find('[data-clear-selection]');
    const copy = find('[data-copy-images]');
    const fallback = find('[data-copy-fallback]');
    const confirmation = form.elements.namedItem('confirm_change');
    const submit = form.querySelector('button[type="submit"]');
    const cards = Array.from(form.querySelectorAll('.admin-media-tile'), tile => {
        const choice = tile.querySelector('[data-media-choice]');
        const link = tile.querySelector('[data-media-preview]');
        const button = tile.querySelector('[data-copy-one]');
        // Protected cards have no name or value to submit, even when selected for copying.
        if (link) {
            choice.disabled = false;
            button.hidden = false;
        }
        const text = ['h3', '.media-caption p', '.media-metadata']
            .map(selector => tile.querySelector(selector).textContent).join(' ').toLowerCase();
        return {tile, choice, link, text};
    });
    const selected = () => cards.filter(card => card.choice.checked);
    const actions = find('.admin-media-actions');
    const topbar = document.querySelector('.admin-topbar');
    if (topbar && 'ResizeObserver' in window) {
        const offset = () => actions.style.setProperty('--media-bar-top', topbar.offsetHeight + 'px');
        new ResizeObserver(offset).observe(topbar);
        offset();
    }
    function update() {
        const checked = selected();
        const locked = checked.filter(card => !card.choice.name).length;
        const eligible = checked.length > 0 && !locked && checked.length <= 50;
        count.textContent = checked.length + ' selected' + (locked ? ' · ' + locked + ' protected' :
            checked.length > 50 ? ' · Select up to 50 images.' : '');
        clear.hidden = !checked.length;
        copy.hidden = !checked.length || checked.some(card => !card.link);
        actions.classList.toggle('has-selection', checked.length > 0);
        confirmation.disabled = !eligible;
        submit.disabled = !eligible || !confirmation.checked;
        fallback.hidden = true;
    }
    function filter() {
        const words = search.value.trim().toLowerCase().split(/\s+/);
        let visible = 0;
        for (const {tile, choice, text} of cards) {
            tile.hidden = Boolean((source.value && source.value !== tile.dataset.source) ||
                (folder.value && folder.value !== tile.dataset.folder) ||
                (removable?.checked && !choice.name) || !words.every(word => text.includes(word)));
            // An off-screen selection must never be silently archived.
            if (tile.hidden) choice.checked = false;
            else visible++;
        }
        confirmation.checked = false;
        reset.hidden = !(search.value || source.value || folder.value || removable?.checked);
        find('.media-results').hidden = reset.hidden;
        find('[data-media-results]').textContent = visible + ' of ' + cards.length + ' shown';
        find('[data-media-empty]').hidden = visible !== 0;
        update();
    }
    find('.media-filters').hidden = false;
    search.addEventListener('input', filter);
    for (const field of [source, folder, removable]) field?.addEventListener('change', filter);
    reset.addEventListener('click', () => {
        search.value = source.value = folder.value = '';
        if (removable) removable.checked = false;
        filter();
        search.focus();
    });
    form.addEventListener('change', event => {
        if (event.target !== confirmation) confirmation.checked = false;
        update();
    });
    clear.addEventListener('click', () => {
        const first = selected()[0];
        for (const {choice} of cards) choice.checked = false;
        confirmation.checked = false;
        update();
        first?.choice.focus();
    });
    form.addEventListener('submit', event => {
        const checked = selected();
        if (!confirmation.checked || !checked.length || checked.length > 50 || checked.some(c => !c.choice.name || c.tile.hidden)) {
            event.preventDefault();
            confirmation.checked = false;
            update();
        }
    });
    const preview = find('.media-preview');
    form.addEventListener('click', async event => {
        const link = event.target.closest('[data-media-preview]');
        if (link && preview.showModal && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey) {
            event.preventDefault();
            find('#media-preview-title').textContent = link.closest('.admin-media-tile').querySelector('h3').textContent;
            preview.querySelector('img').src = preview.querySelector('a').href = link.href;
            preview.showModal();
            return;
        }
        const button = event.target.closest('[data-copy-one], [data-copy-images]');
        if (!button) return;
        const links = button === copy ? selected().map(card => card.link.href) :
            [button.closest('.admin-media-tile').querySelector('[data-media-preview]').href];
        const value = links.join('\n');
        try {
            await navigator.clipboard.writeText(value);
            fallback.hidden = true;
            update();
            count.textContent += links.length === 1 ? ' · Link copied' : ' · ' + links.length + ' links copied';
            if (button !== copy) {
                button.textContent = 'Copied';
                setTimeout(() => { button.textContent = 'Copy link'; }, 2000);
            }
        } catch {
            fallback.hidden = false;
            const text = fallback.querySelector('textarea');
            text.value = value;
            text.focus();
            text.select();
        }
    });
    find('[data-preview-close]').addEventListener('click', () => preview.close());
    preview.addEventListener('close', () => preview.querySelector('img').removeAttribute('src'));
    window.addEventListener('pageshow', filter);
    filter();
})();
