(() => {
    const create = document.querySelector('.cms-new');
    if (create) {
        const title = create.elements.namedItem('title');
        const slug = create.elements.namedItem('slug');
        let custom = Boolean(slug.value);
        slug.addEventListener('input', () => { custom = Boolean(slug.value); });
        title.addEventListener('input', () => {
            if (custom) return;
            slug.value = title.value.normalize('NFKD').replace(/[\u0300-\u036f]/g, '')
                .toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-/, '')
                .slice(0, slug.maxLength).replace(/-$/, '');
        });
    }

    const picker = document.getElementById('cms-image-picker');
    if (!picker || typeof picker.showModal !== 'function') return;
    const images = Array.from(document.getElementById('cms-images').options, option => ({
        path: option.value, name: option.label,
    }));
    const available = new Set(images.map(image => image.path));
    const search = picker.querySelector('input');
    const grid = picker.querySelector('.cms-image-grid');
    const status = picker.querySelector('[role=status]');
    const more = picker.querySelector('[data-picker-more]');
    let target;
    let matches = [];

    function showBatch() {
        const start = grid.childElementCount;
        for (const {name, path} of matches.slice(start, start + 12)) {
            const tile = document.createElement('button');
            tile.type = 'button';
            tile.setAttribute('aria-pressed', String(path === target.value));
            const photo = document.createElement('img');
            photo.alt = '';
            photo.src = path;
            const label = document.createElement('span');
            label.textContent = name;
            tile.append(photo, label);
            tile.addEventListener('click', () => {
                target.value = path;
                target.dispatchEvent(new Event('input', {bubbles: true}));
                target.dispatchEvent(new Event('change', {bubbles: true}));
                picker.close();
            });
            grid.append(tile);
        }
        more.hidden = grid.childElementCount >= matches.length;
        status.textContent = matches.length ? 'Showing ' + grid.childElementCount + ' of ' + matches.length
            : 'No images match. Try another filename.';
    }

    function filter() {
        const term = search.value.trim().toLowerCase();
        matches = images.filter(image => (image.name + ' ' + image.path).toLowerCase().includes(term));
        const active = matches.findIndex(image => image.path === target.value);
        if (active > 0) matches.unshift(matches.splice(active, 1)[0]);
        grid.replaceChildren();
        showBatch();
    }

    more.addEventListener('click', () => {
        const first = grid.childElementCount;
        showBatch();
        grid.children[first]?.focus();
    });
    picker.querySelector('[data-picker-close]').addEventListener('click', () => picker.close());
    search.addEventListener('input', filter);
    for (const field of document.querySelectorAll('.cms-image-field')) {
        const input = field.querySelector('[data-page-image]');
        const preview = field.querySelector('img');
        const choose = field.querySelector('[data-image-choose]');
        function sync() {
            const active = available.has(input.value);
            if (active) preview.src = input.value;
            else preview.removeAttribute('src');
            preview.hidden = !active;
            choose.textContent = input.value ? 'Change image' : 'Choose image';
        }
        choose.addEventListener('click', () => {
            target = input;
            search.value = '';
            filter();
            picker.showModal();
            picker.scrollTop = 0;
            search.focus();
        });
        choose.hidden = false;
        input.addEventListener('input', sync);
        sync();
    }
})();
