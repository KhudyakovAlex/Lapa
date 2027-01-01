import { renderServiceIcons } from './service-icons';

// Текст и значения для сортировки всегда в таблице. Формы и SVG нужны только у видимых строк.
export function bindModelActions(pane) {
    const template = pane.querySelector('template[data-model-actions]');
    if (!template) return;
    renderServiceIcons(template.content);

    function show(row) {
        const cell = row.querySelector('td[data-move]');
        if (!cell || cell.childElementCount) return;
        const model = row.querySelector('a[data-open-panel="model"]');
        const actions = template.content.cloneNode(true);
        const [move, remove] = actions.querySelectorAll('form');
        move.action = cell.dataset.move;
        move.querySelector('[value="up"]').disabled = cell.hasAttribute('data-first');
        move.querySelector('[value="down"]').disabled = cell.hasAttribute('data-last');
        const edit = actions.querySelector('a');
        edit.href = model.href;
        edit.setAttribute('aria-label', 'Изменить модель «' + model.textContent + '»');
        remove.action = cell.dataset.delete;
        remove.querySelector('button').setAttribute('aria-label', 'Удалить модель «' + model.textContent + '»');
        cell.append(actions);
    }

    const table = pane.querySelector('.models-table');
    const observer = new IntersectionObserver(entries => {
        for (const entry of entries) {
            if (!entry.isIntersecting) continue;
            observer.unobserve(entry.target);
            show(entry.target);
        }
    }, { root: pane, rootMargin: '350px 0px' });
    const rows = table.querySelectorAll('tr[data-segment]');
    rows.forEach((row, i) => i < 16 ? show(row) : observer.observe(row));
    table.addEventListener('focusin', event => show(event.target.closest('tr')));
    return { show, disconnect: () => observer.disconnect() };
}
