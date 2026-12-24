// The business queues are already usable while the optional Google report loads.
(() => {
    const card = document.querySelector('[data-dashboard-views]');
    if (!card) return;
    const note = card.querySelector('small');
    const value = card.querySelector('strong');
    const settings = '/admin/integrations#google-reporting';
    const status = document.querySelector('[data-ga-status]');
    note.textContent = 'Loading GA4 views…';
    fetch(card.href, {headers: {Accept: 'application/json'}, cache: 'no-store', redirect: 'error'})
        .then(response => {
            if (!response.ok) throw new Error();
            return response.json();
        })
        .then(report => {
            if (typeof report.value !== 'string' || typeof report.note !== 'string') throw new Error();
            if (status) status.textContent = report.note;
            for (const field of document.querySelectorAll('[data-ga-metric]')) {
                const count = report.totals?.[field.dataset.gaMetric];
                if (Number.isSafeInteger(count) && count >= 0) field.textContent = count.toLocaleString();
            }
            if (['setup','access','unavailable','empty'].includes(report.state) && value.dataset.localTotal) {
                value.textContent = value.dataset.localTotal;
                note.textContent = 'Opted-in site views';
                card.href = '#traffic';
                return;
            }
            value.textContent = report.value;
            note.textContent = report.note;
            if (['setup', 'access'].includes(report.state)) card.href = settings;
            else if (report.state !== 'unavailable') card.href = '/admin/search-performance#report-analytics';
        })
        .catch(() => {
            note.textContent = 'Retry GA4 views';
            if (status) status.textContent = 'GA4 unavailable. Select Site views to retry.';
        });
})();
