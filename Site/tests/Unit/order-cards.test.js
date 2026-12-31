import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';
import { reviewRows, reconciliation, canMarkMatch, catalogIndex } from '../../resources/js/purchase-matching.js';
import { observations } from '../../resources/js/market-tracking.js';

const cards = readFileSync(new URL('../../extension/order-cards.js', import.meta.url), 'utf8');
const rid = 'data-test-rid=delivery.001.001';
const title = 'Умный датчик Zigbee';
const order = '123-45';
const url = 'https://www.ozon.ru/my/orderdetails/?orderNumber=' + order;
const visible = { getClientRects: () => [1], getAttribute: () => null };
const getComputedStyle = () => ({ visibility: 'visible' });

test('Переход из строки возможен только по самому названию товара, повторно найденному в фоновой вкладке', () => {
    let clicks = 0, control = false;
    const target = { ...visible, childElementCount: 0, innerText: title, closest: () => control, click: () => clicks++ };
    const block = { querySelectorAll: () => [target] };
    const document = { hidden: true };
    const row = { ids: [], title, amount: '100 ₽', seller: 'Магазин' };
    const context = {
        document, location: { href: url }, getComputedStyle,
        readOrderPage(collect) {
            collect(0, block);
            return { rows: [row], order };
        },
    };
    const open = runInNewContext(cards + '\nopenOrderCard', context);
    const expected = { ...row, index: 0, order, count: 1, id: '' };
    assert.equal(open('ozon', url, expected), 'opened');
    assert.equal(open('ozon', url, { ...expected, seller: 'Другой' }), 'changed');
    assert.equal(open('ozon', url, { ...expected, order: '123-99' }), 'changed');
    control = true;
    assert.equal(open('ozon', url, expected), 'control');
    document.hidden = false;
    assert.equal(open('ozon', url, expected), 'changed');
    assert.equal(clicks, 1);
});

test('Для WB требуется точный RID, артикул и ссылка заголовка, номера из похожих товаров не подходят', () => {
    const location = new URL('https://www.wildberries.ru/lk/myorders/delivery');
    const link = new URL('/catalog/123/detail.aspx', location);
    const heading = { ...visible, innerText: title, closest: () => link };
    const article = { ...visible, innerText: 'Арт: 123' };
    const document = { hidden: true, querySelectorAll: s => s.startsWith('button') ? [article] : [heading] };
    let clicked = false;
    const image = { ...visible, closest: () => null, click: () => { clicked = true; } };
    const row = { title, ids: [rid], id: '123' };
    const { readOrderCard, openOrderCard } = runInNewContext(cards + '\n({readOrderCard, openOrderCard})', {
        getComputedStyle, document, location,
        readOrderPage(collect) {
            collect(0, {}, image);
            return { rows: [row] };
        },
    });
    assert.equal(openOrderCard('wb', location.href, { ...row, rid: rid + '2', count: 1 }), 'changed');
    assert.equal(clicked, false);
    assert.equal(openOrderCard('wb', location.href, { ...row, rid, count: 1 }), 'opened');
    assert.equal(readOrderCard('wb', title).id, '123');
    article.innerText = 'Арт: 456';
    assert.equal(readOrderCard('wb', title).issue, 'link');
    assert.equal(readOrderCard('wb', 'Другой').issue, 'title');
    assert.equal(readOrderCard('ozon', title).issue, 'conflict');
    location.pathname = '/product/sensor-456/';
    assert.equal(readOrderCard('ozon', title).id, '456');
});

test('Уточняем только недостающие артикулы устройств. Несовпадение с фото блокирует автоматические действия', async () => {
    const calls = [];
    const resolve = runInNewContext(cards + '\norderCard = lookup; resolveOrderCards', {
        lookup: async (_, page, index) => {
            calls.push(index);
            return { id: '123' };
        },
    });
    const row = { ids: [rid], title, fromImage: true, id: '123' };
    const rows = [row, { ...row, title: 'Книга' }, { ...row, id: '456' }, { ...row, fromImage: false }, { ...row, ids: [] }];
    await resolve('wb', [{ rows }], 1);
    assert.deepEqual(calls, [0, 2]);
    assert.equal(rows[0].articleSource, 'card');
    assert.equal(rows[0].fromImage, false);
    assert.equal(rows[2].id, '456');
    assert.equal(rows[2].uncertain, true);
});

test('При перенаправлении на поиск убираем только свою фоновую вкладку. Вкладку, которую открыл пользователь, оставляем', async () => {
    for (const activated of [false, true]) {
        let listener, removed = 0, opened = false;
        const tabs = {
            create: async () => ({ id: 2 }),
            onActivated: { addListener: fn => { listener = fn; }, removeListener: () => { listener = null; } },
            get: async () => ({ windowId: 1, active: false, status: 'complete',
                url: opened ? 'https://www.ozon.ru/search/?text=other' : url }),
            remove: async () => { removed++; },
        };
        const scripting = { executeScript: async () => {
            if (activated) listener({ tabId: 2 });
            opened = true;
            return [{ result: 'opened' }];
        } };
        const run = runInNewContext(cards + '\norderCard', {
            chrome: { tabs, scripting }, readOrders: async () => ({ rows: [{ title }] }), setTimeout: fn => fn(),
        });
        const result = await run('ozon', { order, rows: [{ title }] }, 0, null, 1, Date.now() + 5000);
        assert.equal(result.issue, activated ? 'changed' : 'redirect');
        assert.equal(removed, activated ? 0 : 1);
        assert.equal(listener, null);
    }
});

test('Расхождение с прошлой закупкой не меняет статус, цену и количество. Подстановка WB не даёт групповой отметки', async () => {
    const index = catalogIndex('wb', [{ url: 'https://wb.ru/catalog/123/detail.aspx', device_model_id: 1 }]);
    const old = { a: { product_id: '456', device_model_id: 2, quantity: 1 } };
    const item = { line_key: 'a', title, articleSource: 'card', product_id: '123', quantity: 1, amount: '300', status: 'В пути' };
    const reviewed = await reviewRows(['1', 'wb', 'current'], index, old, [item], { getItem: () => null });
    assert.equal(reviewed[0].uncertain, true);
    assert.equal(reconciliation(reviewed, [item], old).observations.length, 0);
    assert.deepEqual(observations(old, [item]), []);
    assert.equal(canMarkMatch(index, { ...item, model: 1, quantitySource: 'delivery' }), false);
});
