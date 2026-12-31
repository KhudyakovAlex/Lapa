import { test } from 'node:test';
import assert from 'node:assert/strict';
import { matchReceipt, receiptItems } from '../../resources/js/purchase-receipt.js';

const receipt = [
    'Кассовый чек № 123', 'https://www.ozon.ru/', 'Приход',
    '1. Датчик Zigbee', '4 x 100,15 ≡400,60', 'НДС ≡66,77',
    '2. Лампочка 2 шт.', '2 x 300,00 ≡600,00',
    'ИТОГ ≡1000,60', 'Телефон покупателя 000000000',
].join('\n');

const rows = [
    ...Array.from({ length: 4 }, () => ({ title: 'Датчик Zigbee', amount: '100.15', quantity: null, seller: 'Магазин' })),
    { title: 'Лампочка 2 шт.', amount: '600', quantity: 2, price: '300' },
].map((row, i) => ({ ...row, order_number: '123-1', line_key: String(i) }));

test('Разбивка объединённой строки чека не умножает количество и не меняет исходный заказ', () => {
    const matches = matchReceipt(rows, receipt);
    assert.deepEqual(matches, rows.map((row, i) => ({ line_key: String(i), quantity: i === 4 ? 2 : 1 })));
    assert.equal(rows[0].quantity, null);
    assert.doesNotMatch(JSON.stringify(receiptItems(receipt)), /Телефон|000000000|НДС/);
});

test('Несовпадение строки, состава, продавца, цены, количества или двух заказов оставляет ручную сверку', () => {
    for (const change of [{ uncertain: true }, { title: 'Датчик' }, { seller: 'Другой' }, { amount: '50.10' },
        { price: '101' }, { quantity: 2 }, { line_key: '1' }]) {
        assert.deepEqual(matchReceipt([{ ...rows[0], ...change }, ...rows.slice(1)], receipt), []);
    }
    assert.deepEqual(matchReceipt(rows.slice(1), receipt), []);
    assert.deepEqual(matchReceipt([...rows, ...rows.map(row => ({ ...row, order_number: '123-2', line_key: 'k' + row.line_key }))], receipt), []);
});

test('Не принимаем возвраты, чек другой площадки, сломанный итог и неверную разбивку', () => {
    for (const text of [receipt.replace('Приход', 'Возврат прихода'), receipt.replace('ozon.ru', 'ozon.ru.test'),
        receipt.replace('1000,60', '1000,50'), receipt.replace('4 x', '3 x'), receipt + '\n' + receipt]) {
        assert.deepEqual(receiptItems(text), []);
    }
});
