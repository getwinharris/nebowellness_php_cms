(() => {
    const label = document.querySelector('[data-booking-focus]');
    const items = JSON.parse(label.dataset.bookingFocus);
    const reduce = matchMedia('(prefers-reduced-motion: reduce)');
    if (items.length < 2 || reduce.matches) return;
    let index = 0;
    const timer = setInterval(() => {
        if (document.hidden || reduce.matches) return;
        index = (index + 1) % items.length;
        label.textContent = items[index];
        label.animate([{opacity:0, transform:'translateY(4px)'}, {opacity:1, transform:'none'}], {duration:450});
    }, 4200);
    addEventListener('pagehide', () => clearInterval(timer), {once:true});
})();
