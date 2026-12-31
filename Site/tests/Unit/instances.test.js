import { test } from 'node:test';
import assert from 'node:assert/strict';
import { bindInstances, makeLabel } from '../../resources/js/instances.js';

test('При переходе на этап «На складе» склад становится обязательным', () => {
    const status = new EventTarget();
    status.dataset = { storageStages: 'stored setup ready returned' };
    status.value = 'incoming';
    const warehouse = {};
    const fields = { '[data-storage-stages]': status, 'select[name="warehouse_id"]': warehouse };
    bindInstances({ querySelector: key => fields[key] });
    assert.equal(warehouse.disabled, true);
    for (const [value, disabled, required] of [['stored', false, true], ['setup', false, false], ['shipped', true, false]]) {
        status.value = value;
        status.dispatchEvent(new Event('change'));
        assert.equal(warehouse.disabled, disabled);
        assert.equal(warehouse.required, required);
    }
});

test('Одна печать по одной или две этикетки только для отмеченных видимых экземпляров', t => {
    const buttons = ['1', '2'].map(printList => ({
        dataset: { printList }, title: 'Печать', setAttribute() {},
    }));
    const search = { value: '' };
    const all = {};
    const rows = ['Лампа', 'Датчик', 'Лампа', 'Лампа'].map((textContent, i) => {
        const row = { textContent, dataset: { extra: '' } };
        const box = { dataset: { printNumber: 'LAPA-0000000' + (i + 1) }, closest: () => row };
        row.querySelector = () => box;
        return row;
    });
    const controls = {
        '[data-all]': all, '[data-search]': search, '[data-total]': {}, '[data-stock-empty]': {},
        '[data-model-filter]': {}, '[data-purpose-filter]': {}, '[data-stage-filter]': {}, '[data-open-only]': {},
    };
    const stock = {
        querySelector: key => controls[key],
        querySelectorAll: key => key === '[data-print-list]' ? buttons : rows,
    };
    bindInstances({ querySelector: key => key === '[data-stock]' ? stock : null });
    assert.ok(buttons.every(button => button.disabled));
    all.checked = true;
    stock.oninput({ target: all });
    rows[3].querySelector().checked = false;
    search.value = 'лампа';
    stock.oninput({ target: search });
    assert.ok(buttons.every(button => !button.disabled));
    assert.match(buttons[1].title, /\(4\)/);

    let sheet;
    const jobs = [];
    globalThis.document = {
        createElement: () => ({
            children: [], append(child) { this.children.push(child); },
            cloneNode(deep) { assert.ok(deep); return { ...this }; },
            remove() { sheet = null; },
        }),
        body: { append(node) { sheet = node; } },
    };
    globalThis.window = { print() {
        jobs.push(sheet.children.map(label => {
            const [digits] = label.children;
            assert.equal(label.innerHTML, makeLabel('LAPA-' + digits));
            return digits;
        }));
    } };
    t.after(() => { delete globalThis.document; delete globalThis.window; });
    buttons[1].onclick();
    assert.equal(sheet, null);
    buttons[0].onclick();
    assert.deepEqual(jobs, [
        ['00000001', '00000001', '00000003', '00000003'],
        ['00000001', '00000003'],
    ]);
    all.checked = false;
    stock.oninput({ target: all });
    assert.ok(buttons.every(button => button.disabled));
});
