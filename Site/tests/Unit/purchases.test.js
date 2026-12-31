import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';
import { canMarkMatch, catalogIndex, ignoreKey, matchModel, purchaseEvidence, purchaseReference, reconciliation, reviewRows, selectedRows, suggestions } from '../../resources/js/purchase-matching.js';

const source = readFileSync(new URL('../../extension/purchases.js', import.meta.url), 'utf8');
const read = page => runInNewContext(source + '\norderDetails = async (_, order) => ({...page, order}); purchasePreview',
    { crypto, TextEncoder, page });

function offer(url, device_model_id = 1) {
    return { url, device_model_id };
}

test('Уточнение артикула и варианта сохраняет ключ заказа и ранее заданное исключение', async () => {
    const snapshot = { list: true, rows: [{ order: '123-45' }] };
    const old = { title: 'Умная лампа', seller: 'Магазин', quantity: 1, amount: '100 ₽', status: 'В пути' };
    const fresh = { ...old, id: '123', keyId: '' };
    const preview = async row => (await read({ rows: [row] })('ozon', snapshot, 1)).rows[0];
    const [before, after] = await Promise.all([preview(old), preview(fresh)]);
    assert.equal(before.line_key, after.line_key);
    const scope = ['7', 'ozon', 'current'];
    const oldKey = await ignoreKey(scope, before);
    const matched = await reviewRows(scope, catalogIndex('ozon', [offer('https://ozon.ru/product/123/')]), {},
        [after], { getItem: key => key === oldKey });
    assert.equal(matched[0].ignored, true);
    assert.notEqual(matched[0].currentIgnore, oldKey);
    const ali = row => read({ rows: [{ ...old, id: '456', ...row }] })('aliexpress',
        { list: true, rows: [{ order: '123' }] }, 1);
    const [oldAli, newAli] = await Promise.all([ali({}), ali({ variant: '120000000000000123', keyVariant: '' })]);
    assert.equal(oldAli.rows[0].line_key, newAli.rows[0].line_key);
    assert.equal(newAli.rows[0].variant, '120000000000000123');
});

test('Ручная ссылка меняет только артикул и вариант, а источник количества виден отдельно', async () => {
    const link = 'https://www.wildberries.ru/catalog/123/detail.aspx?size=456&tracking=discard';
    const reference = purchaseReference('wb', link);
    assert.deepEqual(reference, { product_id: '123', variant: '456' });
    assert.deepEqual(purchaseReference('ozon', 'https://www.ozon.ru/product/lamp-123/'), { product_id: '123', variant: null });
    assert.deepEqual(purchaseReference('ozon', '123'), { product_id: '123', variant: null });
    for (const invalid of ['https://www.ozon.ru/my/orderdetails/?orderNumber=123-45',
        'https://wildberries.ru.evil/catalog/123/detail.aspx', 'https://www.wildberries.ru/catalog/123/detail.aspx?size=1&size=2',
        'https://www.wildberries.ru@evil.example/catalog/123/detail.aspx', 'javascript:alert(1)']) {
        assert.equal(purchaseReference('wb', invalid), null);
    }
    const index = catalogIndex('wb', [offer(link)]);
    const item = { line_key: 'existing', product_id: '123', fromImage: true, quantity: 1, quantitySource: 'delivery', title: 'Лампа' };
    const [row] = await reviewRows(['7', 'wb', 'account'], index, {}, [item], { getItem: () => null });
    assert.match(purchaseEvidence(row.evidence), /Артикул только по фото.*1 упаковка на доставку WB/);
    assert.equal(matchModel(index, reference), 1);
    Object.assign(row, reference, { model: 1 });
    assert.equal(canMarkMatch(index, row), false);
    row.selected = true;
    const [selected] = selectedRows([row]);
    assert.deepEqual([selected.line_key, selected.product_id, selected.variant], ['existing', '123', '456']);
    assert.equal(Object.values(selected).includes(link), false);
});

test('Подстановка одной упаковки WB служит для ручной сверки', async () => {
    const item = { line_key: 'new', product_id: '123', title: 'Лампа', seller: 'Магазин', status: 'В пути',
        quantity: 1, quantitySource: 'delivery', amount: '100' };
    const source = [item, { ...item, line_key: 'old' }];
    const imported = { old: { device_model_id: 1, quantity: 2, review_revision: 4 } };
    const rows = await reviewRows(['7', 'wb', 'account'], catalogIndex('wb', [offer('https://wb.ru/catalog/123/detail.aspx')]),
        imported, source, { getItem: () => null }, [
            { ...item, device_model_id: 1, units_per_pack: 1, eligible: true, trusted: true },
        ]);
    const result = reconciliation(rows, source, imported);
    assert.deepEqual(result.repeats, []);
    assert.equal(result.diagnostics[0].code, 'quantity');
    assert.equal(result.observations[0].quantity, null);
});

test('Для автосоздания отправляются только разрешённые совпадения, для сверки — только числа и ключ', async () => {
    const scope = ['7', 'aliexpress', 'current'];
    const index = catalogIndex(scope[1], [offer('https://aliexpress.ru/item/123.html?sku_id=991234567890123456')]);
    const item = { product_id: '123', seller: 'Магазин', title: 'Лампа', variant: '991234567890123456', status: 'В пути',
        quantity: 2, price: '88.50', order_number: '100001' };
    const rule = { ...item, device_model_id: 1, trusted: true, eligible: true, units_per_pack: 3 };
    const source = [{}, { seller: 'Другой' }, { title: 'Книга' }, { variant: null }, { fromImage: true },
        { quantity: null }, { price: null }, { status: 'Отменён' }, { product_id: null }, { status: 'Получен' },
        { quantity: 1, amount: '67', title: 'Личные данные' }].map((fields, i) => ({ ...item, ...fields, line_key: String(i) }));
    const imported = { 10: { device_model_id: 1, quantity: 2, product_id: '123', review_revision: 4 } };
    const run = async (rules, ignored = false) => reconciliation(
        await reviewRows(scope, index, imported, source, { getItem: () => ignored }, rules), source, imported);
    const result = await run([rule]);
    assert.deepEqual(result.repeats.map(row => row.line_key), ['0']);
    assert.deepEqual(result.observations, [{ line_key: '10', quantity: 1, amount: '67', price: '88.50', review_revision: 4 }]);
    assert.deepEqual((await run([rule], true)).repeats, []);
    assert.deepEqual((await run([{ ...rule, trusted: false }])).repeats, []);
    assert.deepEqual((await run([{ ...rule, conflict: true }])).repeats, []);
    assert.deepEqual((await run([])).repeats, []);
    source.push(source[0]);
    assert.deepEqual((await run([rule])).repeats, []);
});

test('Поиск отделяет совпадения от подсказок, покупок владельца и исключений', async () => {
    const scope = ['7', 'ozon', 'current'];
    const index = catalogIndex('ozon', [offer('https://ozon.ru/product/123/')]);
    const source = [
        { line_key: 'known', product_id: '123', title: 'Устройство' },
        { line_key: 'already', product_id: '123', title: 'Устройство' },
        { line_key: 'check', title: 'Лампочка, E14' },
        { line_key: 'private', title: 'Книга' },
        { line_key: 'ignore', title: 'Zigbee датчик' },
        { line_key: 'component', title: 'USB-координатор Zigbee' },
        { line_key: 'board', title: 'Orange Pi Zero3 1ГБ SBC' },
        { line_key: 'card', title: 'MicroSDXC 32 ГБ' },
        { line_key: 'rf', title: 'Датчик открытия дверей и окон Tuya 433 МГц' },
    ];
    const hidden = await ignoreKey(scope, source[4]);
    const rows = await reviewRows(scope, index, { already: { device_model_id: 1, product_id: '123' } },
        source, { getItem: key => key === hidden });
    assert.deepEqual(suggestions(rows).map(row => row.line_key), ['known', 'check', 'component', 'board', 'card']);
    assert.equal(rows[2].model, null);
    assert.deepEqual(selectedRows(rows), []);
});

test('Групповая отметка требует точного совпадения и подтверждённого количества', () => {
    const url = 'https://ozon.ru/product/123/';
    const index = catalogIndex('ozon', [offer(url)]);
    const row = { product_id: '123', model: 1, quantity: 1 };
    assert.ok(canMarkMatch(index, row));
    for (const change of [{ model: 2 }, { product_id: null }, { quantity: null }, { quantity: 1.5 },
        { quantity: 0 }, { quantity: 10001 }, { ignored: true }, { imported: 1 }, { selected: true }]) {
        assert.equal(canMarkMatch(index, { ...row, ...change }), false);
    }
    assert.equal(canMarkMatch(catalogIndex('ozon', [offer(url), offer(url, 2)]), row), false);
    assert.deepEqual(selectedRows([row]), []);
});

test('Вариант AliExpress сравнивается без потери точности, неоднозначное совпадение остаётся ручным', () => {
    const url = 'https://aliexpress.ru/item/1_123.html?sku_id=';
    const a = offer(url + '9007199254740992');
    const b = offer(url + '9007199254740993', 2);
    const match = list => matchModel(catalogIndex('aliexpress', list), { product_id: '123', variant: '9007199254740993' });
    assert.equal(match([a]), null);
    assert.equal(match([a, b]), 2);
    assert.equal(match([b, offer(b.url)]), null);
    assert.equal(matchModel(catalogIndex('wb', [offer('https://www.wildberries.ru/catalog/123/detail.aspx')]), { product_id: '123' }), 1);
    assert.equal(matchModel(catalogIndex('ozon', [offer('https://ozon.ru/product/lampa-123/')]), { product_id: '123' }), 1);
    assert.equal(matchModel(catalogIndex('ozon', [offer('https://example.org/product/lampa-123/')]), { product_id: '123' }), null);
});

test('Две доставки WB одной модели различаются, RID остаётся внутри расширения', async () => {
    const row = { title: 'Лампа', amount: '1 234,56 ₽', id: '123' };
    const snapshot = { rows: ['123456789012', '123456789013', ''].map(id => ({ ...row, ids: ['data-test-rid=' + id] })) };
    const { rows, skipped } = await read()('wb', snapshot);
    assert.equal(skipped, 1);
    assert.equal(rows.length, 2);
    assert.notEqual(rows[0].line_key, rows[1].line_key);
    assert.ok(!JSON.stringify(rows).includes('123456789012'));
    assert.equal(rows[0].amount, '1234.56');
    assert.equal(rows[0].quantity, 1);
    const scope = [1, 'wb', 'a'];
    const key = await ignoreKey(scope, rows[0]);
    assert.equal(key, await ignoreKey(scope, rows[1]));
    assert.notEqual(key, await ignoreKey([2, 'wb', 'a'], rows[0]));
    assert.notEqual(key, await ignoreKey([1, 'wb', 'b'], rows[0]));
});

test('Ozon без артикула сохраняет повторы и ключи при смене статуса и цены', async () => {
    const item = { title: 'Датчик', seller: 'Магазин', amount: '500 ₽' };
    const snapshot = { list: true, rows: [{ order: '123-45' }] };
    const page = { rows: [item, item] };
    const scan = read(page);
    const { rows } = await scan('ozon', snapshot);
    item.status = 'В пути';
    item.amount = '450 ₽';
    assert.equal((await scan('ozon', snapshot)).rows[0].line_key, rows[0].line_key);
    assert.notEqual(rows[0].line_key, rows[1].line_key);
    assert.equal(rows[0].quantity, null);
    assert.notEqual(await ignoreKey('a', rows[0]), await ignoreKey('a', rows[1]));
});

test('Карточка не меняет ключ Ozon, для повторного чтения статуса переходы не нужны', async () => {
    const snapshot = { list: true, rows: [{ order: '123-45' }] };
    const row = { title: 'Датчик', seller: 'Магазин', keyId: '', status: 'В пути' };
    const scan = read({ rows: [row] });
    const before = (await scan('ozon', snapshot)).rows[0];
    let calls = 0;
    const cards = async (shop, pages) => {
        calls++;
        Object.assign(pages[0].rows[0], { id: '456', articleSource: 'card' });
    };
    const after = (await scan('ozon', snapshot, 1, null, cards)).rows[0];
    assert.equal(after.articleSource, 'card');
    assert.equal(after.product_id, '456');
    assert.equal(after.line_key, before.line_key);
    const result = await scan('ozon', snapshot, 1, [before], cards);
    assert.equal(calls, 1);
    assert.deepEqual(Object.keys(result.rows[0]), ['line_key', 'status']);
});

test('В запросе только выбранные новые строки и разрешённые поля', () => {
    const row = { title: 'Датчик', model: 4, extra: 'лишнее', selected: true };
    const rows = selectedRows([row, { selected: false }, { ...row, ignored: true }, { ...row, imported: 4 }]);
    assert.equal(rows.length, 1);
    assert.equal(rows[0].device_model_id, 4);
    assert.equal(rows[0].extra, undefined);
});

test('Расхождения по одной строке Ozon и AliExpress требуют ручного решения', async () => {
    for (const shop of ['ozon', 'aliexpress']) {
        const pages = ['10', '20'].map(amount => ({ order: '123', rows: [{ id: '1', title: 'Товар', amount, quantity: 1 }] }));
        const preview = runInNewContext(source + '\norderDetails = async () => pages.shift(); purchasePreview',
            { crypto, TextEncoder, pages });
        const result = await preview(shop, { list: true, rows: [{ order: '123' }, { order: '123' }] });
        assert.equal(result.rows[0].uncertain, true);
        assert.equal(result.rows[0].amount, null);
        assert.equal(result.skipped, 1);
    }
});
