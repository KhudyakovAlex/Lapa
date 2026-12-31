import { test } from 'node:test';
import assert from 'node:assert/strict';
import { sortedRows } from '../../resources/js/table-sort.js';

test('Числа, ноль, равные значения и пропуски в обоих направлениях', () => {
    const rows = ['10', '', '2.50', '0', '2.50'].map(value => ({ cells: [{ dataset: { value } }] }));
    const order = direction => sortedRows(rows, 0, 'number', direction).map(row => rows.indexOf(row));
    assert.deepEqual(order('ascending'), [3, 2, 4, 0, 1]);
    assert.deepEqual(order('descending'), [0, 2, 4, 3, 1]);
});

test('Названия сортируются с учётом чисел, пустые значения остаются в конце', () => {
    const rows = ['Лампа 10', '—', 'Лампа 2', 'Датчик'].map(textContent => ({ cells: [{ dataset: {}, textContent }] }));
    const sorted = sortedRows(rows, 0, 'text', 'ascending');
    assert.deepEqual(sorted.map(row => row.cells[0].textContent), ['Датчик', 'Лампа 2', 'Лампа 10', '—']);
});

test('Приёмки сортируются по дате и времени, ожидаемые экземпляры идут последними', () => {
    const rows = ['2026-01-02 17:14:01', '', '2025-12-31', '2026-01-01', '2026-01-02 09:56:00'].map(value => ({
        cells: [{ dataset: { value }, textContent: value ? value.slice(0, 10).split('-').reverse().join('.') + value.slice(10, 16) : '—' }],
    }));
    const order = direction => sortedRows(rows, 0, 'text', direction).map(row => rows.indexOf(row));
    assert.deepEqual(order('ascending'), [2, 3, 4, 0, 1]);
    assert.deepEqual(order('descending'), [0, 4, 3, 2, 1]);
});

test('Для прав используется текущее состояние флажков', () => {
    const rows = [null, false, true].map(checked => ({ cells: [{ querySelector: () => checked === null ? null : { checked } }] }));
    assert.deepEqual(sortedRows(rows, 0, 'checkbox', 'descending'), [rows[2], rows[1], rows[0]]);
});
