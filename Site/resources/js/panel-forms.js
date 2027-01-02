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
        function bindSlot(slot, index) {
            const select = slot.querySelector('select');
            const details = slot.querySelector('details');
            if (!details) return;
            const options = [...details.querySelectorAll('input')];
            for (const option of options) {
                option.name = option.name.replace(/\[\d+\]\[\]$/, `[${index}][]`);
            }
            function update() {
                details.hidden = !select.value;
                let count = 0;
                for (const option of options) {
                    option.parentElement.hidden = select.value === option.value;
                    if (!select.value || option.parentElement.hidden) option.checked = false;
                    if (option.checked) count++;
                }
                details.querySelector('summary').textContent = `Допустимые замены (${count})`;
            }
            slot.onchange = update;
            update();
        }
        for (const add of pane.querySelectorAll('[data-add-slot]')) {
            const group = add.closest('.hub-slot-group');
            group.querySelectorAll('[data-slot]').forEach(bindSlot);
            add.onclick = () => {
                const slot = group.querySelector('[data-slot]').cloneNode(true);
                const select = slot.querySelector('select');
                select.value = '';
                slot.querySelector('details')?.removeAttribute('open');
                bindSlot(slot, group.querySelectorAll('[data-slot]').length);
                group.append(slot);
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
