const collator = new Intl.Collator('ru', { numeric: true, sensitivity: 'base' });

function value(cell, type) {
    if (type === 'checkbox') {
        const input = cell.querySelector('input[type=checkbox]');
        return input ? Number(input.checked) : null;
    }
    const raw = cell.dataset.value ?? cell.textContent.trim();
    if (!raw || raw === '—') return null;
    return type === 'number' ? Number(raw) : raw;
}

export function sortedRows(rows, column, type, direction) {
    const items = rows.map(row => ({ row, key: value(row.cells[column], type) }));
    items.sort((a, b) => {
        if (a.key === null || b.key === null) return Number(a.key === null) - Number(b.key === null);
        const order = type === 'text' ? collator.compare(a.key, b.key) : a.key - b.key;
        return direction === 'ascending' ? order : -order;
    });
    return items.map(item => item.row);
}

export function bindTableSort(pane, previous) {
    const table = pane.querySelector('table:has(thead th[data-sort])');
    const body = table?.tBodies[0];
    if (!body || !body.rows.length || body.rows[0].cells.length === 1) return;
    const original = [...body.rows];
    const headers = table.tHead.querySelectorAll('th[data-sort]');
    const moves = table.querySelectorAll('form.model-move');

    function apply(header, direction) {
        table.querySelector('th[aria-sort]')?.removeAttribute('aria-sort');
        if (direction) header.setAttribute('aria-sort', direction);
        for (const move of moves) move.hidden = !!direction;
        const rows = direction ? sortedRows(original, header.cellIndex, header.dataset.sort, direction) : original;
        body.replaceChildren(...rows);
    }

    for (const header of headers) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'table-sort';
        button.textContent = header.textContent;
        button.title = 'По возрастанию → по убыванию → исходный порядок';
        header.replaceChildren(button);
        button.onclick = () => {
            const current = header.getAttribute('aria-sort');
            apply(header, !current ? 'ascending' : current === 'ascending' ? 'descending' : null);
        };
        if (previous?.cellIndex === header.cellIndex) apply(header, previous.getAttribute('aria-sort'));
    }
}
