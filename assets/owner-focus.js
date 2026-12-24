// Progressive navigation only. All controls keep their original form, name and submit behaviour.
(() => {
    function expand(element) {
        for (let node = element?.closest('details'); node; node = node.parentElement.closest('details')) {
            node.open = true;
        }
    }
    const root = document.querySelector('[data-owner-focus]');
    const target = () => document.getElementById(location.hash.slice(1));
    if (!root) {
        // A collapsed optional identity group can contain an invalid email or URL.
        const fields = document.querySelector('.site-profile-fields');
        if (!fields) return;
        // No-script browsers cannot reliably expose an invalid field inside closed details.
        fields.addEventListener('invalid', event => expand(event.target), true);
        for (const group of fields.querySelectorAll('.identity-group')) {
            const details = document.createElement('details');
            const summary = document.createElement('summary');
            summary.textContent = group.querySelector('h3').textContent;
            details.className = group.className;
            details.append(summary, group.querySelector('div'));
            group.replaceWith(details);
        }
        const reveal = () => { if (fields.contains(target())) expand(target()); };
        reveal();
        window.addEventListener('hashchange', reveal);
        return;
    }

    const panels = Array.from(root.querySelectorAll('[data-owner-area]'));
    const shared = root.querySelector('[data-owner-shared]');
    const nav = document.createElement('nav');
    nav.className = 'owner-focus__nav';
    nav.setAttribute('aria-label', root.dataset.ownerFocus);
    const label = document.createElement('label');
    label.textContent = 'Manage';
    const select = document.createElement('select');
    label.append(select);
    nav.append(label);
    const links = panels.map(panel => {
        select.add(new Option(panel.dataset.ownerArea, panel.id));
        const link = document.createElement('a');
        link.href = '#' + panel.id;
        link.textContent = panel.dataset.ownerArea;
        nav.append(link);
        return link;
    });
    root.prepend(nav);

    function show(active) {
        select.value = active.id;
        panels.forEach((panel, index) => {
            // Keep server errors, unavailable payment storage and diagnostic outcomes in the page.
            panel.hidden = panel !== active && !panel.querySelector('[role="alert"], .ai-probe-result, [data-admin-flash]');
            if (panel === active) links[index].setAttribute('aria-current', 'location');
            else links[index].removeAttribute('aria-current');
        });
        if (shared) {
            shared.hidden = !shared.querySelector('[data-owner-area]:not([hidden])');
            const selected = shared.contains(active) ? active : shared.querySelector('[data-owner-area]:not([hidden])');
            if (selected) {
                const form = shared.querySelector('form');
                const url = new URL(form.action);
                url.searchParams.set('section', selected.id);
                form.action = url.href;
            }
        }
    }
    function follow() {
        const element = target();
        const panel = element?.closest('[data-owner-area]');
        if (panels.includes(panel)) {
            show(panel);
            expand(element);
            element.focus({preventScroll: true});
            element.scrollIntoView({block: 'start'});
        } else if (!location.hash) {
            show(panels[0]);
        }
    }
    window.addEventListener('hashchange', follow);
    select.addEventListener('change', () => {
        show(panels[select.selectedIndex]);
        history.pushState(null, '', '#' + select.value);
    });
    const result = root.querySelector('.ai-probe-result, [data-admin-flash]')?.closest('[data-owner-area]');
    show(result || panels[0]);
    if (location.hash) follow();

    // Native constraint validation runs across the entire shared form, including inactive panels.
    root.addEventListener('invalid', event => {
        const panel = event.target.closest('[data-owner-area]');
        if (panel) {
            const first = event.target.form?.querySelector(':invalid');
            if (first === event.target) {
                show(panel);
                history.replaceState(null, '', '#' + panel.id);
            } else {
                panel.hidden = false;
            }
        }
        expand(event.target);
    }, true);
    if (shared) {
        const changed = new Set();
        const status = shared.querySelector('[data-owner-changes]');
        const confirmation = shared.querySelector('[name="confirm_removal"]');
        function syncConfirmation() {
            if (!confirmation) return;
            const needed = !!shared.querySelector('[name="remove_credentials[]"]:checked, [name="disconnect_google_reports"]:checked');
            confirmation.checked = false;
            confirmation.required = needed;
            confirmation.closest('[data-confirm-removal]').hidden = !needed;
        }
        syncConfirmation();
        // A restored page must never resubmit a previous credential removal.
        window.addEventListener('pageshow', event => {
            if (!event.persisted && performance.getEntriesByType('navigation')[0]?.type !== 'back_forward') return;
            for (const field of shared.querySelectorAll('[name="remove_credentials[]"], [name="disconnect_google_reports"], [name="confirm_removal"]')) {
                field.checked = false;
            }
            syncConfirmation();
            changed.clear();
            status.textContent = 'Review restored edits. Select any credential removals again before saving.';
            status.hidden = false;
        });
        shared.addEventListener('input', event => {
            if (event.target === confirmation) return;
            if (event.target.matches('[name="remove_credentials[]"], [name="disconnect_google_reports"]')) syncConfirmation();
            const area = event.target.closest('[data-owner-area]')?.dataset.ownerArea || 'Credential removal';
            if (changed.has(area) && event.target.type !== 'checkbox') return;
            changed.add(area);
            const removals = shared.querySelectorAll('[name="remove_credentials[]"]:checked, [name="disconnect_google_reports"]:checked');
            status.textContent = 'Edited sections: ' + Array.from(changed).join(', ')
                + (removals.length ? '. Credentials selected for removal: ' + removals.length : '');
            status.hidden = false;
        });
    }
})();
