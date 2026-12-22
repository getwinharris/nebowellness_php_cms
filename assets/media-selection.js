document.querySelectorAll('[data-media-selection]').forEach((form) => {
    const choices = Array.from(form.querySelectorAll('[data-media-choice]'));
    const confirmation = form.elements.namedItem('confirm_change');
    if (!choices.length || !confirmation) return;
    const count = form.querySelector('[data-selection-count]');
    const submit = form.querySelector('button[type="submit"]');
    const copy = form.querySelector('[data-copy-images]');
    const filterLabel = form.querySelector('[data-upload-filter]');
    const filter = filterLabel.querySelector('input');
    const protectedChoices = choices.filter(choice => !choice.name);
    // Protected cards can only copy links. They never submit a media ID.
    protectedChoices.forEach(choice => { choice.disabled = false; });
    filterLabel.hidden = !protectedChoices.length || protectedChoices.length === choices.length;
    copy.hidden = false;
    const selected = () => choices.filter(choice => choice.checked);
    function update() {
        protectedChoices.forEach(choice => {
            choice.closest('.admin-media-tile').hidden = filter.checked;
            if (filter.checked) choice.checked = false;
        });
        const checked = selected();
        const locked = checked.filter(choice => !choice.name).length;
        const eligible = checked.length > 0 && !locked && checked.length <= 50;
        count.textContent = checked.length + ' selected' + (locked ? ' · ' + locked + ' protected' :
            checked.length > 50 ? ' · Select up to 50 uploads at a time.' : '');
        copy.disabled = !checked.length;
        confirmation.disabled = !eligible;
        submit.disabled = !eligible || !confirmation.checked;
    }
    form.addEventListener('change', (event) => {
        if (event.target !== confirmation) confirmation.checked = false;
        update();
    });
    copy.addEventListener('click', async () => {
        const links = selected().map(choice => {
            const tile = choice.closest('.admin-media-tile');
            return new URL(tile.querySelector('[data-media-url]').textContent, location.origin).href;
        });
        try {
            await navigator.clipboard.writeText(links.join('\n'));
            count.textContent = links.length === 1 ? 'Image link copied.' : links.length + ' image links copied.';
        } catch {
            count.textContent = 'Copy the link shown under each selected image.';
        }
    });
    window.addEventListener('pageshow', () => { confirmation.checked = false; update(); });
    update();
});
