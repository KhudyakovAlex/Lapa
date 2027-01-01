import qrcode from 'qrcode-generator';
import { updateTableWindow } from './table-window.js';

export function numberQr(number) {
    const qr = qrcode(0, 'M');
    qr.addData(number, 'Alphanumeric');
    qr.make();
    return qr;
}

export function makeLabel(number) {
    return numberQr(number).createSvgTag({ cellSize: 4, margin: 16, scalable: true });
}

function label(number) {
    const element = document.createElement('div');
    element.className = 'stock-label';
    element.innerHTML = makeLabel(number);
    element.append(number.replace(/^LAPA-/, ''));
    return element;
}

export function printNumbers(numbers, copies = 1) {
    if (!numbers.length) return;
    const sheet = document.createElement('div');
    sheet.id = 'stock-print';
    for (const number of numbers) {
        const sticker = label(number);
        sheet.append(sticker);
        if (copies === 2) sheet.append(sticker.cloneNode(true));
    }
    document.body.append(sheet);
    try { window.print(); }
    finally { sheet.remove(); }
}

export function bindInstances(pane, previous) {
    const print = pane.querySelector('[data-qr]');
    if (print) {
        print.prepend(label(print.dataset.qr));
        print.onclick = () => printNumbers([print.dataset.qr]);
    }
    const quantity = pane.querySelector('[name=quantity]');
    if (quantity) {
        quantity.oninput = () => {
            for (const field of ['serial', 'ieee']) quantity.form.elements[field].disabled = quantity.valueAsNumber > 1;
        };
        quantity.oninput();
    }
    const status = pane.querySelector('[data-storage-stages]');
    const storage = pane.querySelector('select[name="warehouse_id"]');
    if (status && storage) {
        const stages = status.dataset.storageStages.split(' ');
        const updateStorage = () => {
            storage.disabled = !stages.includes(status.value);
            storage.required = status.value === 'stored';
        };
        status.addEventListener('change', updateStorage);
        updateStorage();
    }
    const stock = pane.querySelector('[data-stock]');
    if (!stock) return;
    const search = stock.querySelector('[data-search]');
    const model = stock.querySelector('[data-model-filter]');
    const purpose = stock.querySelector('[data-purpose-filter]');
    const warehouse = stock.querySelector('[data-warehouse-filter]');
    const stage = stock.querySelector('[data-stage-filter]');
    const problems = stock.querySelector('[data-open-only]');
    const all = stock.querySelector('[data-all]');
    const buttons = [...stock.querySelectorAll('[data-print-list]')].map(button => ({
        button, title: button.title, copies: Number(button.dataset.printList),
    }));
    const rows = [...stock.querySelectorAll('tr[data-unit]')];
    const boxes = rows.map(row => row.querySelector('[data-print-number]'));
    let searchText;
    if (previous) {
        search.value = previous.querySelector('[data-search]').value;
        model.value = previous.querySelector('[data-model-filter]').value;
        purpose.value = previous.querySelector('[data-purpose-filter]').value;
        if (warehouse) warehouse.value = previous.querySelector('[data-warehouse-filter]')?.value ?? '';
        stage.value = previous.querySelector('[data-stage-filter]').value;
        problems.checked = previous.querySelector('[data-open-only]').checked;
    }
    function selected() {
        return boxes.filter((box, i) => box.checked && !rows[i].hidden);
    }
    function apply() {
        const query = search.value.toLowerCase().trim();
        if (query) searchText ??= rows.map(row => (row.textContent + ' ' + row.dataset.extra).toLowerCase());
        const kind = model.value, group = purpose.value, place = warehouse?.value, status = stage.value;
        let count = 0;
        let checked = 0;
        let changed = false;
        for (const [i, row] of rows.entries()) {
            const hidden = (kind && row.dataset.kind !== kind)
                || (group && row.dataset.purpose !== group)
                || (place && row.dataset.warehouse !== place)
                || (status && row.dataset.stage !== status)
                || (problems.checked && !Number(row.dataset.problems))
                || (!!query && !searchText[i].includes(query));
            if (row.hidden !== hidden) {
                row.hidden = hidden;
                changed = true;
            }
            if (!hidden) {
                count++;
                if (boxes[i].checked) checked++;
            }
        }
        if (changed) updateTableWindow(pane);
        const add = stock.querySelector('[data-new-instance]');
        if (add) {
            const url = new URL(add.href);
            if (model.value) url.searchParams.set('model', model.value);
            else url.searchParams.delete('model');
            add.href = url.href;
        }
        stock.querySelector('[data-total]').textContent = '(' + count + ')';
        stock.querySelector('[data-stock-empty]').hidden = !!count;
        all.checked = count > 0 && checked === count;
        all.indeterminate = checked > 0 && checked < count;
        all.disabled = !count;
        for (const { button, title, copies } of buttons) {
            button.disabled = !checked;
            button.title = checked ? title + ' (' + checked * copies + ')' : title;
            button.setAttribute('aria-label', button.title);
        }
    }
    stock.oninput = event => {
        if (event.target === all) {
            for (const box of boxes) if (!box.closest('tr').hidden) box.checked = all.checked;
        }
        apply();
    };
    for (const { button, copies } of buttons) {
        button.onclick = () => printNumbers(selected().map(box => box.dataset.printNumber), copies);
    }
    apply();
}
