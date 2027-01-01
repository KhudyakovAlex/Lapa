// В памяти остаются исходные строки с их флажками и обработчиками. В таблице — видимая часть.
const windows = new WeakMap();
const margin = 10;

export function visibleRange(offsets, top, height) {
    function index(y) {
        let lo = 0, hi = offsets.length - 1;
        while (lo < hi) {
            const mid = (lo + hi) >>> 1;
            if (offsets[mid + 1] <= y) lo = mid + 1;
            else hi = mid;
        }
        return lo;
    }
    return [Math.max(0, index(top) - margin), Math.min(offsets.length - 1, index(top + height) + margin + 1)];
}

export function disposeTableWindow(pane) {
    windows.get(pane)?.dispose();
    windows.delete(pane);
}

export function updateTableWindow(pane, rows) {
    const view = windows.get(pane);
    if (!view) return false;
    view.update(rows);
    return true;
}

export function bindTableWindow(pane, prepareRow) {
    const table = pane.querySelector('.models-table, [data-stock] table');
    const body = table?.tBodies[0];
    if (!body || body.rows.length < 60) return;
    let order = [...body.rows];
    let visible, offsets, first, end, frame;
    const heights = new WeakMap();
    const events = new AbortController();
    const signal = events.signal;
    const estimate = 48;

    function spacer() {
        const row = document.createElement('tr');
        row.className = 'table-gap';
        row.setAttribute('aria-hidden', 'true');
        row.insertCell().colSpan = table.tHead.rows[0].cells.length;
        return row;
    }
    const before = spacer(), after = spacer();
    function gaps() {
        before.style.height = offsets[first] + 'px';
        after.style.height = (offsets[visible.length] - offsets[end]) + 'px';
    }
    function measure() {
        offsets = [0];
        for (const row of visible) offsets.push(offsets.at(-1) + (heights.get(row) ?? estimate));
    }
    function mount(start, stop) {
        // Не переподключаем пересечение двух окон: фокус, выделение и изображения остаются на месте.
        for (let i = first; i < end; i++) {
            if (i < start || i >= stop) visible[i].remove();
        }
        let next = after;
        for (let i = stop - 1; i >= start; i--) {
            const row = visible[i];
            if (row.parentNode !== body) {
                // Кнопки влияют на ширину колонок и должны появиться до замера высоты.
                prepareRow?.(row);
                row.setAttribute('aria-rowindex', i + 2);
                body.insertBefore(row, next);
            }
            next = row;
        }
        first = start;
        end = stop;
        gaps();
    }
    function draw() {
        frame = null;
        if (!pane.clientHeight || !body.isConnected) return;
        // Измеряем после раскладки: названия могут переноситься при сужении панели.
        let changed = false;
        for (let i = first; i < end; i++) {
            const row = visible[i];
            const height = row.offsetHeight;
            if (height && heights.get(row) !== height) {
                heights.set(row, height);
                changed = true;
            }
        }
        if (changed) measure();
        const scale = pane.getBoundingClientRect().height / pane.offsetHeight;
        const top = (pane.getBoundingClientRect().top - body.getBoundingClientRect().top) / scale;
        const [start, stop] = visibleRange(offsets, top, pane.clientHeight);
        if (first === start && end === stop) return;
        const atBottom = stop === visible.length && pane.scrollTop > 0
            && pane.scrollHeight - pane.scrollTop - pane.clientHeight <= 2;
        mount(start, stop);
        // Последние строки могут оказаться выше оценки из-за переносов названий.
        if (atBottom) pane.scrollTop = pane.scrollHeight;
    }
    function schedule() {
        frame ??= requestAnimationFrame(draw);
    }
    function update(sorted = order) {
        order = sorted;
        visible = order.filter(row => !row.hidden);
        table.setAttribute('aria-rowcount', visible.length + 1);
        measure();
        body.replaceChildren(before, after);
        first = end = 0;
        mount(0, Math.min(32, visible.length));
        schedule();
    }
    const resize = new ResizeObserver(schedule);
    const dispose = () => {
        events.abort();
        resize.disconnect();
        cancelAnimationFrame(frame);
    };
    // Системный поиск и переходы по Tab должны охватывать всю таблицу.
    function showAll() {
        if (!body.isConnected) return;
        disposeTableWindow(pane);
        table.removeAttribute('aria-rowcount');
        for (const row of order) row.removeAttribute('aria-rowindex');
        // Отфильтрованные строки возвращаем скрытыми, чтобы их можно было снова показать.
        let next = after;
        for (let i = order.length - 1; i >= 0; i--) {
            if (order[i].parentNode !== body) body.insertBefore(order[i], next);
            next = order[i];
        }
        before.remove();
        after.remove();
    }
    window.addEventListener('keydown', event => {
        if ((event.ctrlKey || event.metaKey) && event.code === 'KeyF') showAll();
        if (event.key === 'Tab' && table.contains(event.target)) showAll();
    }, { signal });
    window.addEventListener('beforeprint', showAll, { signal });
    pane.addEventListener('scroll', schedule, { signal, passive: true });
    resize.observe(pane);
    resize.observe(table);
    windows.set(pane, { dispose, update });
    update();
}
