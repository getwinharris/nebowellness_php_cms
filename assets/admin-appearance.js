(() => {
    'use strict';
    const form = document.querySelector('#appearance-form');
    if (!form) return;
    const preview = form.querySelector('#appearance-preview');
    const colours = [...form.querySelectorAll('input[type=color]')];
    const contrast = form.querySelector('.appearance-contrast');

    // Match BrandAssetService::contrast. The server makes the final decision.
    function luminance(hex) {
        const channels = hex.slice(1).match(/../g).map(pair => {
            const s = parseInt(pair, 16) / 255;
            return s <= 0.04045 ? s / 12.92 : ((s + 0.055) / 1.055) ** 2.4;
        });
        return channels[0] * .2126 + channels[1] * .7152 + channels[2] * .0722;
    }
    function draw() {
        for (const field of colours) {
            form.querySelector('output[for="' + field.id + '"]').textContent = field.value.toUpperCase();
            preview.style.setProperty('--' + field.name.replace('_', '-'), field.value);
        }
        const primary = luminance(form.elements.palette_primary.value);
        preview.style.setProperty('--primary-ink', 1.05 / (primary + .05) >= 4.5 ? '#fff' : '#000');
        const canvas = luminance(form.elements.palette_canvas.value);
        const ratios = ['text', 'link'].map(key => {
            const ink = luminance(form.elements['palette_' + key].value);
            return (Math.max(ink, canvas) + .05) / (Math.min(ink, canvas) + .05);
        });
        const low = ratios.some(value => value < 4.5);
        contrast.textContent = 'Text ' + ratios[0].toFixed(2) + ':1 · Links ' + ratios[1].toFixed(2) + ':1'
            + (low ? ' · Increase contrast to 4.5:1 or higher.' : ' · Contrast meets the minimum.');
        contrast.classList.toggle('is-low', low);
        preview.hidden = false;
    }
    for (const field of colours) field.addEventListener('input', draw);
    window.addEventListener('pageshow', draw);
    draw();

    for (const tile of form.querySelectorAll('.appearance-asset')) {
        const input = tile.querySelector('input[type=file]');
        const remove = tile.querySelector('input[type=checkbox]');
        const image = tile.querySelector('img');
        const placeholder = tile.querySelector('.appearance-tile span');
        const note = tile.querySelector('.appearance-note');
        const stored = image.getAttribute('src') || '';
        let objectUrl = '';
        function show(url, message) {
            if (url) image.src = url;
            else image.removeAttribute('src');
            image.hidden = !url;
            placeholder.hidden = !!url;
            note.textContent = message;
        }
        function refresh() {
            if (objectUrl) URL.revokeObjectURL(objectUrl);
            objectUrl = '';
            const file = input.files[0];
            if (remove.checked) {
                show(image.dataset.default, 'This change takes effect when you save.');
            } else if (!file) {
                show(stored, '');
            } else if (!input.accept.split(',').includes(file.type) || file.size > Number(input.dataset.max)) {
                show(stored, 'Check the file type and size. Preview unavailable.');
            } else {
                objectUrl = URL.createObjectURL(file);
                show(objectUrl, 'Preview only. Save to upload.');
            }
        }
        image.addEventListener('error', () => {
            if (image.getAttribute('src')) show('', 'Image preview unavailable.');
        });
        input.addEventListener('change', () => {
            if (input.files.length) remove.checked = false;
            refresh();
        });
        remove.addEventListener('change', () => {
            if (remove.checked) input.value = '';
            refresh();
        });
        window.addEventListener('pageshow', refresh);
    }
})();
