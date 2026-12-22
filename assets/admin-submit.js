(() => {
    const pending = new Map();

    document.addEventListener('submit', event => {
        const form = event.target;
        if (event.defaultPrevented || !form.matches('form.admin-form, form.cms-editor-form') || form.method !== 'post') return;
        if (pending.has(form)) {
            event.preventDefault();
            return;
        }

        // Native submission collects the chosen button's name/value after this event.
        // Disabling it here would drop actions such as publish and restore.
        const button = event.submitter;
        const label = button instanceof HTMLButtonElement ? [...button.childNodes] : null;
        form.setAttribute('aria-busy', 'true');
        if (label) {
            button.setAttribute('aria-disabled', 'true');
            button.textContent = 'Saving…';
        }

        function release() {
            clearTimeout(timeout);
            pending.delete(form);
            form.removeAttribute('aria-busy');
            if (label) {
                button.removeAttribute('aria-disabled');
                button.replaceChildren(...label);
            }
        }

        // A cancelled navigation may leave the original document active.
        const timeout = setTimeout(release, 20000);
        pending.set(form, release);
    });

    window.addEventListener('pageshow', event => {
        if (!event.persisted) return;
        for (const release of pending.values()) release();
    });
})();
