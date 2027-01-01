import test from 'node:test';
import assert from 'node:assert/strict';
import { quote } from '../../resources/js/client-quote.js';

test('В двушке один хаб, можно оставить только прихожую или только хаб', () => {
    assert.deepEqual(quote(15000, 5, 5, {}), { price: 15000, work: 2500 });
    assert.deepEqual(quote(15000, 5, 1, {}), { price: 6200, work: 500 });
    assert.deepEqual(quote(15000, 5, 0, {}), { price: 4000, work: 0 });
});

test('Исполнение кнопок не меняет монтаж, розетка и датчик учитываются отдельно', () => {
    assert.deepEqual(quote(15000, 5, 5, { finish: true }), { price: 16500, work: 2500 });
    assert.deepEqual(quote(15000, 5, 5, { iron: true, motion: true }), { price: 17400, work: 3000 });
});
