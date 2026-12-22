(() => {
    'use strict';
    const list = document.getElementById('clinic-whatsapp');
    const select = document.getElementById('support-whatsapp');
    const status = document.getElementById('support-whatsapp-status');
    if (!list || !select || !status) return;

    // Keep the selected destination by value, independently of the public list order.
    // The server validates the full list and submitted destination again on save.
    function refresh() {
        const selected = select.value;
        const numbers = new Set();
        for (const entry of list.value.split(/[\r\n,]+/)) {
            const number = entry.replace(/[\t\v\f ()-]/g, '');
            if (/^\+[1-9][0-9]{7,14}$/.test(number)) numbers.add(number);
            if (numbers.size === 4) break;
        }
        select.replaceChildren(new Option('Off', ''));
        for (const number of numbers) select.add(new Option(number, number));
        select.value = numbers.has(selected) ? selected : '';
        if (selected && !select.value) {
            status.textContent = 'The selected number was removed. Support handoff will be off unless you choose another number.';
        }
    }

    list.addEventListener('input', refresh);
    select.addEventListener('change', () => { status.textContent = ''; });
})();
