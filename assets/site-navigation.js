(() => {
    'use strict';
    const form = document.getElementById('navigation-form');
    if (!form) return;
    const controls = document.getElementById('navigation-controls');
    const list = document.getElementById('navigation-rows');
    const catalogue = document.getElementById('navigation-catalogue');
    const add = document.getElementById('navigation-add');
    const save = document.getElementById('navigation-save');
    const field = form.elements.navigation_items;
    const status = document.getElementById('navigation-status');
    const template = document.getElementById('navigation-row-template');
    const limit = 24;

    function items() {
        return [...list.children].map(row => ({
            key: row.dataset.key,
            label: row.querySelector('[data-nav-label]').value,
            group: row.querySelector('[data-nav-group]').value,
            visible: row.querySelector('[data-nav-visible]').checked,
            footer: row.querySelector('[data-nav-footer]').checked,
        }));
    }

    function validateGroups() {
        const seen = new Set();
        let previous = '';
        for (const row of list.children) {
            const field = row.querySelector('[data-nav-group]');
            const group = field.value.trim();
            field.setCustomValidity('');
            if (!row.querySelector('[data-nav-visible]').checked) continue;
            if (group && group !== previous && seen.has(group)) {
                field.setCustomValidity('Keep links in the same menu group together.');
            }
            if (group) seen.add(group);
            previous = group;
        }
    }

    function updateAdd() {
        add.disabled = !catalogue.value || catalogue.selectedOptions[0].disabled || list.children.length >= limit;
    }

    function refresh(message = '') {
        validateGroups();
        const rows = items();
        const used = new Set(rows.map(item => item.key));
        const valid = rows.length > 0 && rows.length <= limit && rows.length === used.size && rows.every(item => item.key);
        field.disabled = save.disabled = !valid;
        field.value = valid ? JSON.stringify(rows) : '';
        [...list.children].forEach((row, i) => {
            row.querySelector('[data-nav-position]').textContent = i + 1;
            row.querySelector('[data-nav-move="-1"]').disabled = i === 0;
            row.querySelector('[data-nav-move="1"]').disabled = i === rows.length - 1;
            for (const button of row.querySelectorAll('button')) {
                button.setAttribute('aria-label', button.textContent + ' · ' + row.querySelector('[data-nav-name]').textContent);
            }
        });
        let available = 0;
        for (const option of catalogue.options) {
            if (!option.value) continue;
            option.disabled = used.has(option.value);
            if (!option.disabled) available++;
        }
        catalogue.disabled = !available || rows.length >= limit;
        updateAdd();
        const feedback = !rows.length ? 'Add at least one link to save a menu.'
            : rows.length + ' of ' + limit + ' links.' + (!available ? ' All available destinations are in use.' : '');
        status.textContent = (message ? message + ' ' : '') + feedback;
    }

    catalogue.addEventListener('change', updateAdd);
    add.addEventListener('click', () => {
        const option = catalogue.selectedOptions[0];
        if (!option?.value || option.disabled || list.children.length >= limit) return;
        const row = template.content.firstElementChild.cloneNode(true);
        row.dataset.key = option.value;
        row.querySelector('[data-nav-name]').textContent = option.dataset.label;
        const label = row.querySelector('[data-nav-label]');
        label.placeholder = option.dataset.label;
        const group = row.querySelector('[data-nav-group]');
        if (['programs', 'blog'].includes(option.value)) {
            group.disabled = true;
            group.placeholder = 'Built-in submenu';
        }
        list.append(row);
        catalogue.value = '';
        refresh('Link added.');
        label.focus();
    });

    list.addEventListener('click', event => {
        const button = event.target.closest('button');
        if (!button || button.disabled) return;
        const row = button.closest('li');
        const index = [...list.children].indexOf(row);
        if (button.hasAttribute('data-nav-remove')) {
            row.remove();
            refresh('Link removed.');
            const neighbour = list.children[index] ?? list.lastElementChild;
            (neighbour?.querySelector('[data-nav-label]') ?? catalogue).focus();
            return;
        }
        const destination = index + Number(button.dataset.navMove);
        if (destination < index) list.insertBefore(row, list.children[destination]);
        else list.insertBefore(list.children[destination], row);
        refresh('Moved to position ' + (destination + 1) + '.');
        (button.disabled ? row.querySelector('[data-nav-label]') : button).focus();
    });

    list.addEventListener('input', () => {
        validateGroups();
        if (!save.disabled) field.value = JSON.stringify(items());
    });
    form.addEventListener('submit', event => {
        refresh();
        if (save.disabled) event.preventDefault();
    });

    // Keep the native submit locked if the server-rendered list was incomplete.
    if (list.children.length !== Number(list.dataset.count)) return;
    refresh();
    controls.disabled = false;
    document.getElementById('navigation-fallback').hidden = true;
})();
