import { printNumbers } from './instances.js';
import { bindReceiptCamera } from './receipt-camera.js';

export function estimate(packs, size, amount) {
    const count = packs * size;
    const match = amount.match(/^(\d{1,10})(?:[.,](\d{1,2}))?$/);
    if (!match || !Number.isInteger(size) || size < 1 || count > 10000) return '';
    const total = Number(match[1]) * 100 + Number((match[2] || '').padEnd(2, '0'));
    const base = Math.floor(total / count);
    const extra = total % count;
    const group = (n, cost) => n + ' шт. по ' + (cost / 100).toFixed(2).replace('.', ',') + ' ₽';
    return (extra ? group(extra, base + 1) + ' и ' : '') + group(count - extra, base);
}

export function scanReceipt(value, boxes) {
    const number = value.trim().toUpperCase();
    if (!/^LAPA-\d{8,}$/.test(number)) return { message: 'Нужен номер вида LAPA-00000001.' };
    const box = boxes.find(item => item.dataset.number === number);
    if (!box) return { message: number + ' отсутствует на этой странице закупки.' };
    if (!['ordered', 'incoming'].includes(box.closest('tr').dataset.stage)) {
        return { message: number + ' не ожидает приёмки.' };
    }
    if (box.checked) return { message: number + ' уже отмечен.' };
    box.checked = true;
    return { box, message: 'Отмечен ' + number + '.' };
}

export function bindPurchaseUnits(pane) {
    const form = pane.querySelector('[data-register]');
    if (form) {
        const output = form.querySelector('[data-estimate]');
        form.oninput = () => {
            output.textContent = estimate(Number(form.dataset.register),
                form.elements.units_per_pack.valueAsNumber, form.elements.amount.value);
        };
        form.oninput();
        form.addEventListener('submit', event => {
            if (!confirm('Создать партию и зафиксировать стоимость? ' + output.textContent)) event.preventDefault();
        });
    }

    const movement = pane.querySelector('[data-movement]');
    if (!movement) return;
    const all = movement.querySelector('[data-mark-page]');
    const labels = movement.querySelector('[data-labels]');
    const apply = movement.querySelector('[data-apply]');
    const boxes = [...movement.querySelectorAll('[data-number]')];
    const selected = () => boxes.filter(box => box.checked);
    function update() {
        const count = selected().length;
        all.checked = count > 0 && count === boxes.length;
        all.indeterminate = count > 0 && count < boxes.length;
        labels.disabled = !count;
        if (apply) apply.disabled = !count;
        if (movement.elements.warehouse_id) movement.elements.warehouse_id.disabled = movement.elements.status.value !== 'stored';
        movement.querySelector('[data-picked]').textContent = 'Выбрано — ' + count;
    }
    const scanner = pane.querySelector('[data-receipt]');
    if (scanner) {
        const field = scanner.querySelector('[data-scan]');
        const feedback = scanner.querySelector('[role=status]');
        const stopCamera = bindReceiptCamera(scanner, value => scan(value));
        function scan(value = field.value) {
            stopCamera();
            const result = scanReceipt(value, boxes);
            feedback.textContent = result.message;
            feedback.dataset.result = result.box ? 'match' : 'warning';
            field.value = '';
            if (document.activeElement === field || !navigator.maxTouchPoints) field.focus();
            if (result.box) {
                update();
                result.box.closest('tr').scrollIntoView({ block: 'nearest', container: 'nearest' });
            }
        }
        field.onkeydown = event => {
            if (event.key !== 'Enter' || event.isComposing) return;
            event.preventDefault();
            scan();
        };
        scanner.querySelector('[data-scan-add]').onclick = () => scan();
        movement.addEventListener('submit', stopCamera);
    }
    movement.oninput = event => {
        if (event.target === all) boxes.forEach(box => { box.checked = all.checked; });
        update();
    };
    labels.onclick = () => printNumbers(selected().map(box => box.dataset.number));
    movement.addEventListener('submit', event => {
        const action = movement.elements.status.selectedOptions[0].textContent;
        const details = [action + ' · ' + selected().length + ' шт.', movement.elements.occurred_on.value,
            movement.elements.status.value === 'stored' && movement.elements.warehouse_id?.value
                ? movement.elements.warehouse_id.selectedOptions[0].textContent : '',
            movement.elements.location.value.trim()].filter(Boolean).join(' · ');
        if (!selected().length || !confirm(details + '?')) event.preventDefault();
    });
    update();
}
