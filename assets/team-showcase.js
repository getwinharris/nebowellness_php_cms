(() => {
    const showcase = document.querySelector('[data-team-showcase]');
    if (!showcase) return;
    const rail = showcase.querySelector('.team-rail');
    const detail = showcase.querySelector('.team-detail');
    const cards = Array.from(rail.children);
    if (!cards.length) return;

    const controls = showcase.closest('section').querySelector('[data-team-controls]');
    const previous = controls.querySelector('[data-rail-prev]');
    const next = controls.querySelector('[data-rail-next]');
    const portraits = cards.map(card => card.querySelector('button'));
    const biographies = cards.map(card => card.querySelector('.team-slide__body'));
    const status = showcase.querySelector('[data-team-status]');
    const dots = Array.from(controls.querySelectorAll('[data-team-index]'));
    const positionLabel = controls.querySelector('[data-team-position]');
    const phone = window.matchMedia('(max-width: 743px)');
    let selected = 0;

    function select(index) {
        selected = (index + cards.length) % cards.length;
        cards.forEach((card, position) => {
            const active = selected === position;
            card.classList.toggle('is-rail-current', active);
            // Keep the next practitioner beside the active one, plus the previous on desktop.
            const offset = (position - selected + cards.length) % cards.length;
            card.hidden = offset > 1 && (phone.matches || offset !== cards.length - 1);
            card.style.order = String(offset);
            portraits[position].setAttribute('aria-pressed', String(active));
            portraits[position].tabIndex = active ? 0 : -1;
            biographies[position].classList.toggle('is-team-current', active);
        });
        dots.forEach((dot, position) => dot.setAttribute('aria-pressed', String(selected === position)));
        if (positionLabel) positionLabel.textContent = String(selected + 1).padStart(2, '0') + ' / ' + String(cards.length).padStart(2, '0');
        status.textContent = portraits[selected].querySelector('.team-preview-name').textContent;
    }

    portraits.forEach((button, index) => {
        button.disabled = false;
        button.addEventListener('click', () => select(index));
    });
    dots.forEach((dot, index) => dot.addEventListener('click', () => select(index)));
    previous.addEventListener('click', () => select(selected - 1));
    next.addEventListener('click', () => select(selected + 1));
    rail.addEventListener('keydown', event => {
        if (!portraits.includes(event.target)) return;
        const target = { ArrowRight: selected + 1, ArrowLeft: selected - 1, Home: 0, End: cards.length - 1 }[event.key];
        if (target === undefined) return;
        event.preventDefault();
        select(target);
        portraits[selected].focus({ preventScroll: true });
    });

    phone.addEventListener('change', () => select(selected));
    let start = null;
    rail.addEventListener('touchstart', event => {
        start = event.touches.length === 1 ? event.touches[0] : null;
    }, { passive: true });
    rail.addEventListener('touchcancel', () => { start = null; });
    rail.addEventListener('touchend', event => {
        if (!start) return;
        const end = event.changedTouches[0];
        const dx = end.clientX - start.clientX;
        const dy = end.clientY - start.clientY;
        start = null;
        if (Math.abs(dx) < 42 || Math.abs(dx) < Math.abs(dy) * 1.5) return;
        select(selected + (dx < 0 ? 1 : -1));
    }, { passive: true });

    detail.append(...biographies);
    showcase.dataset.teamCount = String(Math.min(cards.length, 3));
    showcase.classList.add('team-enhanced');
    controls.hidden = cards.length < 2;
    select(0);
})();
