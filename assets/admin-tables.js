(() => {
    for (const wrap of document.querySelectorAll('.table-wrap')) {
        const table = wrap.querySelector('table');
        if (!table) continue;

        const hint = document.createElement('p');
        hint.className = 'admin-table-hint';
        hint.textContent = 'Scroll sideways to see more columns.';
        hint.hidden = true;
        wrap.before(hint);
        const updateOverflow = () => {
            const overflow = wrap.scrollWidth > wrap.clientWidth + 1;
            hint.hidden = !overflow;
            if (overflow) wrap.tabIndex = 0;
            else if (document.activeElement !== wrap) wrap.removeAttribute('tabindex');
        };
        if ('ResizeObserver' in window) new ResizeObserver(updateOverflow).observe(wrap);
        else window.addEventListener('resize', updateOverflow);
        wrap.addEventListener('blur', updateOverflow);
        updateOverflow();

        const rows = Array.from(table.tBodies).flatMap(body => Array.from(body.rows))
            .filter(row => !row.hidden && row.cells.length > 1);
        if (rows.length < 2) continue;
        const toolbar = document.createElement('div');
        toolbar.className = 'admin-table-tools';
        const label = document.createElement('label');
        label.textContent = 'Filter rows';
        const input = document.createElement('input');
        input.type = 'search';
        label.append(input);
        const status = document.createElement('p');
        status.setAttribute('role', 'status');
        toolbar.append(label, status);
        hint.before(toolbar);
        const size = Number(wrap.dataset.pageSize) || rows.length;
        const previous = document.createElement('button');
        const next = document.createElement('button');
        const pager = document.createElement('div');
        pager.className = 'admin-table-pager';
        previous.textContent = 'Previous';
        next.textContent = 'Next';
        for (const button of [previous, next]) {
            button.type = 'button';
            button.className = 'btn btn-outline btn-sm';
        }
        pager.append(previous, next);
        if (size < rows.length) toolbar.append(pager);

        const updateRows = (start = 0) => {
            const query = input.value.toLocaleLowerCase().trim();
            let count = 0;
            for (const row of rows) {
                const matches = !query || row.textContent.toLocaleLowerCase().includes(query);
                row.classList.toggle('admin-table-row--filtered', !matches || count < start || count >= start + size);
                if (matches) count++;
            }
            pager.hidden = count <= size;
            const focused = document.activeElement;
            previous.disabled = start === 0;
            next.disabled = start + size >= count;
            if (focused === next && next.disabled) previous.focus();
            if (focused === previous && previous.disabled) next.focus();
            previous.onclick = () => updateRows(start - size);
            next.onclick = () => updateRows(start + size);
            status.textContent = count === 0 ? 'No matching rows' : count <= size
                ? `${count} of ${rows.length} rows`
                : `${start + 1}–${Math.min(start + size, count)} of ${count} ${query ? 'matching rows' : 'rows'}`;
            wrap.scrollLeft = 0;
            updateOverflow();
        };
        input.addEventListener('input', () => updateRows());
        updateRows();
    }
})();
