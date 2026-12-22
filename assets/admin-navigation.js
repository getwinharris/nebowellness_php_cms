(() => {
    const editor = document.querySelector('#resource-form, #consultant-form');
    if (editor) document.getElementById('record-list')?.addEventListener('click', event => {
        if (!event.target.closest('.edit-item')) return;
        editor.focus({preventScroll: true});
        editor.scrollIntoView({block: 'start'});
    });
    const sidebar = document.getElementById('admin-sidebar');
    const toggle = document.getElementById('sidebarToggle');
    if (!sidebar || !toggle) return;
    const mobile = window.matchMedia('(max-width: 768px)');
    const groups = Array.from(sidebar.querySelectorAll('.admin-nav-toggle'));
    const close = sidebar.querySelector('[data-admin-menu-close]');
    const main = document.getElementById('main-content');
    function setGroup(button, expanded, animate = false) {
        const submenu = document.getElementById(button.getAttribute('aria-controls'));
        if (!submenu) return;
        if (!expanded && submenu.contains(document.activeElement)) button.focus();
        button.setAttribute('aria-expanded', String(expanded));
        submenu.classList.toggle('admin-submenu-entered', expanded && animate);
        submenu.hidden = !expanded;
    }
    function adaptGroups() {
        groups.forEach((button) => {
            const submenu = document.getElementById(button.getAttribute('aria-controls'));
            setGroup(button, !mobile.matches || Boolean(submenu?.querySelector('[aria-current="page"]')));
        });
    }
    function setOpen(open) {
        const hadFocus = sidebar.contains(document.activeElement);
        sidebar.classList.toggle('open', open);
        toggle.setAttribute('aria-expanded', String(open));
        main.inert = open;
        sidebar.inert = mobile.matches && !open;
        if (open) {
            const active = sidebar.querySelector('[aria-current="page"]');
            (active?.getClientRects().length ? active : close).focus();
        }
        else if (mobile.matches && hadFocus) toggle.focus();
    }

    groups.forEach((button) => {
        button.addEventListener('click', () => setGroup(button, button.getAttribute('aria-expanded') !== 'true', true));
    });
    sidebar.dataset.enhanced = 'true';
    toggle.addEventListener('click', () => setOpen(true));
    close.addEventListener('click', (event) => {
        event.preventDefault();
        setOpen(false);
    });
    document.addEventListener('pointerdown', (event) => {
        if (mobile.matches && sidebar.classList.contains('open') && !sidebar.contains(event.target)) setOpen(false);
    });
    document.addEventListener('keydown', (event) => {
        if (!mobile.matches || !sidebar.classList.contains('open')) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            setOpen(false);
        }
        if (event.key !== 'Tab') return;
        const links = Array.from(sidebar.querySelectorAll('a[href], button')).filter((link) => link.getClientRects().length);
        const first = links[0], last = links[links.length - 1];
        if (event.shiftKey && document.activeElement === first) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
            event.preventDefault();
            first.focus();
        }
    });
    mobile.addEventListener('change', () => {
        const toggleFocused = document.activeElement === toggle;
        setOpen(false);
        adaptGroups();
        if (!mobile.matches && toggleFocused) (sidebar.querySelector('[aria-current="page"]') || sidebar.querySelector('a.admin-nav-top')).focus();
    });
    adaptGroups();
    sidebar.inert = mobile.matches;
    toggle.hidden = false;
})();
