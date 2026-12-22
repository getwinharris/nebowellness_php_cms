(() => {
    const guide = document.querySelector('.invoice-sheet .invoice-guide');
    const region = document.querySelector('.invoice-sheet .table-wrap');
    if (guide && region && typeof ResizeObserver === 'function') {
        const update = () => { guide.hidden = region.scrollWidth <= region.clientWidth; };
        const observer = new ResizeObserver(update);
        observer.observe(region);
        observer.observe(region.querySelector('table'));
        update();
    }
    const trigger = document.querySelector('[data-print-invoice]');
    if (!trigger || typeof window.print !== 'function') return;
    trigger.addEventListener('click', () => window.print());
    trigger.hidden = false;
})();
