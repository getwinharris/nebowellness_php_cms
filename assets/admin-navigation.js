(() => {
    // Preserve previously bookmarked fragments after separating activity from chat.
    function activityBookmark() {
        const oldChat = location.pathname === '/admin/agent' && ['#agent-guide','#agent-traces-title','#agent-health-title'].includes(location.hash);
        const oldHealth = location.pathname === '/admin' && ['#agent-insights','#provider-performance'].includes(location.hash);
        if (oldChat || oldHealth) {
            const days = new URLSearchParams(location.search).get('days') === '30' ? '?days=30' : '';
            location.replace('/admin/agent-activity' + days + location.hash);
        }
    }
    activityBookmark();
    window.addEventListener('hashchange', activityBookmark);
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
    const groups = Array.from(sidebar.querySelectorAll('.admin-nav-group'));
    const close = sidebar.querySelector('[data-admin-menu-close]');
    const main = document.getElementById('main-content');
    // A breakpoint can hide the focused link before the media query event runs.
    // Remember keyboard ownership, but release it on a click or focus outside.
    let navigationFocus = false;
    document.addEventListener('focusin', event => {
        navigationFocus = sidebar.contains(event.target) || event.target === toggle;
    });
    function revealCurrent() {
        const group = sidebar.querySelector('[aria-current="page"]')?.closest('details');
        if (group) group.open = true;
    }
    function setOpen(open) {
        const hadFocus = sidebar.contains(document.activeElement);
        sidebar.classList.toggle('open', open);
        toggle.setAttribute('aria-expanded', String(open));
        main.inert = open;
        sidebar.inert = mobile.matches && !open;
        if (open) {
            revealCurrent();
            const active = sidebar.querySelector('[aria-current="page"]');
            (active?.getClientRects().length ? active : close).focus();
        }
        else if (mobile.matches && hadFocus) toggle.focus();
    }

    groups.forEach(group => {
        group.addEventListener('toggle', () => {
            const submenu = group.querySelector('.admin-submenu');
            submenu.classList.toggle('admin-submenu-entered', group.open);
        });
    });
    sidebar.addEventListener('click', event => {
        // A fragment on the current page does not reload the layout or release its inert state.
        const link = event.target.closest('a[href]');
        if (link?.hash && link.pathname === location.pathname && mobile.matches && link !== close) setOpen(false);
    });
    sidebar.dataset.enhanced = 'true';
    toggle.addEventListener('click', () => setOpen(true));
    close.addEventListener('click', (event) => {
        event.preventDefault();
        setOpen(false);
    });
    document.addEventListener('pointerdown', (event) => {
        if (!sidebar.contains(event.target) && !toggle.contains(event.target)) navigationFocus = false;
        if (mobile.matches && sidebar.classList.contains('open') && !sidebar.contains(event.target)) setOpen(false);
    });
    document.addEventListener('keydown', (event) => {
        if (!mobile.matches || !sidebar.classList.contains('open')) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            setOpen(false);
        }
        if (event.key !== 'Tab') return;
        const links = Array.from(sidebar.querySelectorAll('a[href], button, summary')).filter((link) => link.getClientRects().length);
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
        const restore = navigationFocus && (document.activeElement === document.body ||
            document.activeElement === toggle || sidebar.contains(document.activeElement));
        setOpen(false);
        revealCurrent();
        if (!restore) return;
        if (mobile.matches) toggle.focus();
        else if (!sidebar.contains(document.activeElement)) {
            (sidebar.querySelector('[aria-current="page"]') || sidebar.querySelector('a.admin-nav-top')).focus();
        }
    });
    sidebar.inert = mobile.matches;
    if (!mobile.matches) {
        const active = sidebar.querySelector('[aria-current="page"]');
        if (active) sidebar.scrollTop = Math.max(0, active.getBoundingClientRect().bottom - sidebar.getBoundingClientRect().bottom + 12);
    }
    toggle.hidden = false;
})();
