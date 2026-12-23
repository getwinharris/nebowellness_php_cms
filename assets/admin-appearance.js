(() => {
    'use strict';
    const form = document.querySelector('#appearance-form');
    if (!form) return;
    const preview = form.querySelector('#appearance-preview');
    const colours = [...form.querySelectorAll('.appearance-colours input[type=color]')];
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

    // Preview the unsaved settings only inside the sample, even when the saved pointer is off.
    const motion = form.querySelector('[data-pointer-preview]');
    const source = form.querySelector('#pointer-source');
    const swatch = form.querySelector('#pointer-colour');
    const quiet = matchMedia('(prefers-reduced-motion: reduce), (forced-colors: active)');
    const symbol = motion.querySelector('.motion-symbol');
    const touch = matchMedia('(hover: none)');
    let demo;
    function drawMotion() {
        const custom = source.value === 'custom';
        const style = form.elements['interaction[style]'].value;
        const enabled = form.querySelector('#pointer-enabled').checked;
        const ink = custom ? swatch.value : form.elements.palette_primary.value;
        const accent = custom ? swatch.value : form.elements.palette_secondary.value;
        form.querySelector('output[for="pointer-colour"]').textContent = swatch.value.toUpperCase();
        motion.dataset.pointerStyle = enabled ? style : 'off';
        motion.dataset.pointerInk = ink;
        motion.dataset.pointerAccent = accent;
        motion.style.setProperty('--pointer-ink', ink);
        motion.style.setProperty('--pointer-accent', accent);
        symbol.dataset.symbol = style;
        motion.querySelector('strong').textContent = enabled ? style[0].toUpperCase() + style.slice(1) + ' preview' : 'Native pointer only';
        motion.lastElementChild.textContent = !enabled ? 'The regular cursor stays visible.' :
            quiet.matches ? 'Your display preferences pause animation.' :
            touch.matches ? 'Select a style to preview its movement.' : 'Move your mouse here and click to try it.';
        if (!enabled || quiet.matches) demo?.cancel();
        motion.hidden = false;
    }
    form.querySelector('.motion-styles').addEventListener('change', () => {
        if (motion.dataset.pointerStyle === 'off' || quiet.matches) return;
        demo?.cancel();
        const style = symbol.dataset.symbol;
        const middle = style === 'orbit' ? 'rotate(180deg) scale(1.8)' :
            style === 'halo' ? 'scale(2.3)' : 'translateX(12px) scale(1.6)';
        demo = symbol.animate?.({transform:['scale(1.45)',middle,style === 'orbit' ? 'rotate(360deg) scale(1.45)' : 'scale(1.45)']},
            {duration:style === 'minimal' ? 320 : 650, easing:'ease-in-out'});
    });
    swatch.addEventListener('input', () => { source.value = 'custom'; });
    form.addEventListener('input', drawMotion);
    window.addEventListener('pageshow', drawMotion);
    quiet.addEventListener?.('change', drawMotion);
    drawMotion();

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
