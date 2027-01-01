import { createElement as createIcon, ChevronsFromAxisHorizontal, ChevronsToAxisHorizontal } from 'lucide';

export function bindTree(pane) {
    for (const button of pane.querySelectorAll('[data-tree-action]')) {
        const expand = button.dataset.treeAction === 'expand';
        button.append(createIcon(expand ? ChevronsFromAxisHorizontal : ChevronsToAxisHorizontal, { 'aria-hidden': 'true' }));
        button.onclick = () => {
            for (const branch of pane.querySelectorAll('.tree-cat:not(.tree-leaf)')) {
                branch.open = expand;
            }
        };
    }
}

export function bindHub(pane, id) {
    if (id === 'hub') {
        const status = pane.querySelector('[data-hub-status]');
        const warehouse = status?.form.elements.warehouse_id;
        if (warehouse) {
            const required = status.dataset.hubStatus.split(' ');
            status.onchange = () => { warehouse.required = required.includes(status.value); };
        }
    }
    if (id === 'hub-model') {
        for (const add of pane.querySelectorAll('[data-add-slot]')) {
            add.onclick = () => {
                const group = add.closest('.hub-slot-group');
                const select = group.querySelector('select').cloneNode(true);
                select.value = '';
                group.append(select);
                select.focus();
            };
        }
    }
}

export function bindOrder(form) {
    if (!form) return;
    const { customer_path: path, employee_id: employee, kind, status } = form.elements;
    const works = form.querySelector('[data-works]');
    const defaults = JSON.parse(works.dataset.defaults);
    const boxes = [...works.querySelectorAll('input')];
    function update() {
        const selected = boxes.filter(box => box.checked);
        const highest = selected.sort((a,b) => b.dataset.level - a.dataset.level)[0];
        form.querySelector('[data-minimum]').textContent = highest?.dataset.worker || 'Выберите работы';
        for (const option of employee.options) {
            option.disabled = Number(option.dataset.level) < Number(highest?.dataset.level || 0);
            if (option.disabled && option.selected) employee.value = '';
        }
        employee.required = ['in_progress', 'completed'].includes(status.value);
        form.querySelector('[data-delivery]').hidden = !selected.some(box => box.value !== 'delivery');
        const kit = form.querySelector('[data-physical-kit]');
        if (kit) {
            kit.hidden = kind.value !== 'kit';
            form.querySelector('[data-handover]').hidden = kit.hidden || status.value !== 'completed';
        }
    }
    path.onchange = () => {
        for (const box of boxes) box.checked = defaults[path.value]?.includes(box.value) || false;
        update();
    };
    works.onchange = kind.onchange = status.onchange = update;
    update();
}
