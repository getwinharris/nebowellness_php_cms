// The business queues are already usable while the optional Google report loads.
(() => {
    const card = document.querySelector('[data-dashboard-views]');
    if (!card) return;
    const note = card.querySelector('small');
    const value = card.querySelector('strong');
    const settings = '/admin/integrations#google-reporting';
    note.textContent = 'Loading GA4 views…';
    fetch(card.href, {headers: {Accept: 'application/json'}, cache: 'no-store', redirect: 'error'})
        .then(response => {
            if (!response.ok) throw new Error();
            return response.json();
        })
        .then(report => {
            if (typeof report.value !== 'string' || typeof report.note !== 'string') throw new Error();
            value.textContent = report.value;
            note.textContent = report.note;
            if (['setup', 'access'].includes(report.state)) card.href = settings;
            else if (report.state !== 'unavailable') card.href = '/admin/search-performance#report-analytics';
        })
        .catch(() => { note.textContent = 'Retry GA4 views'; });
})();
