import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';
import { catalogIndex, purchaseEvidence, reconciliation, reviewRows } from '../../resources/js/purchase-matching.js';

const source = ['purchases', 'wb-receipt'].map(name =>
    readFileSync(new URL('../../extension/' + name + '.js', import.meta.url), 'utf8')).join('\n');

const address = 'https://receipt.wb.ru/u/123/r/receipt-id/456/abc';
const title = 'Умный датчик Zigbee 2 шт.';
const rid = 'test.active-delivery.0.0';
const second = 'test.active-delivery.0.1';
const item = [title, rid, '200.25', '2', '400.50'];
const other = [title, second, '200.25', '1', '200.25'];

function tokens(items = [item, other], total = '600.75') {
    return ['Кассовый чек', 'Приход', 'wildberries.ru', 'секретные реквизиты', '№', 'Наименование',
        'Цена, RUB', 'Кол.', 'Сумма, RUB', ...items.flatMap((fields, i) => [
            String(i + 1), ...fields, 'Без НДС', 'Товар/Полный расчёт', 'ИНН продавца 0000000000',
        ]), 'Итого', total, 'Электронными', total];
}

function reader(text = tokens(), url = address, chrome) {
    const document = { body: {}, createTreeWalker() {
        let n = 0;
        return { nextNode() {
            if (n >= text.length) return false;
            this.currentNode = { data: text[n++], parentElement: { getClientRects: () => [1] } };
            return true;
        } };
    } };
    return runInNewContext(source + '\n({readWbReceipt, applyWbReceipts, purchasePreview, verifyWbReceipts})', {
        crypto, TextEncoder, location: new URL(url), chrome, document,
        getComputedStyle: () => ({ visibility: 'visible' }), NodeFilter: { SHOW_TEXT: 4 },
    });
}

const delivery = (id, amount = '400,50 ₽') => ({ title, amount, id: '123', articleSource: 'card',
    ids: ['data-test-rid=' + id], status: 'В пути' });
const preview = (...rows) => reader().purchasePreview('wb', { rows }, 1);

test('WB различает одинаковые названия по полному RID. Повторный чек не удваивает количество', async () => {
    const { readWbReceipt, applyWbReceipts } = reader();
    const receipt = readWbReceipt();
    assert.equal(receipt.length, 2);
    assert.doesNotMatch(JSON.stringify(receipt), /реквизиты|ИНН/);
    const { rows } = await preview(delivery(second, '200,25 ₽'), delivery(rid), delivery('test.other-delivery.0.0'));
    assert.equal(await applyWbReceipts(rows, [receipt, receipt]), 2);
    assert.deepEqual(Array.from(rows, row => [row.quantity, row.quantitySource, row.price]),
        [[1, 'receipt', '200.25'], [2, 'receipt', '200.25'], [1, 'delivery', null]]);
    assert.match(purchaseEvidence(rows[1]), /по чеку WB — 2/);
    assert.doesNotMatch(JSON.stringify(rows), /test\.|рид|ИНН|receipt\.wb\.ru/i);
});

test('WB отклоняет подмену домена, возврат, дубли RID, неверный итог и некорректное количество', () => {
    for (const url of [address.replace('.ru/', '.ru.test/'), address.replace('https:', 'http:'), address.replace('/r/', '/x/')]) {
        assert.equal(reader(tokens(), url).readWbReceipt(), undefined);
    }
    for (const text of [
        tokens().map(value => value === 'Приход' ? 'Возврат прихода' : value),
        tokens([item, item], '801.00'), tokens([item], '400.51'),
        ...['0', '-1', '1.5', '10001', '3'].map(quantity => tokens([[title, rid, '200.25', quantity, '400.50']], '400.50')),
    ]) assert.equal(reader(text).readWbReceipt(), undefined);
});

test('Несогласованные чеки или расхождение с доставкой блокируют сверку', async () => {
    const { readWbReceipt, applyWbReceipts } = reader();
    const receipt = readWbReceipt();
    const different = reader(tokens([[title, rid, '400.50', '1', '400.50']], '400.50')).readWbReceipt();
    for (const [changes, receipts] of [
        [{}, [receipt, different]], [{}, [different, receipt]], [{ amount: '399 ₽' }, [receipt]],
        [{ title: 'Другой товар' }, [receipt]], [{ quantity: 1 }, [receipt]],
    ]) {
        const { rows } = await preview({ ...delivery(rid), ...changes });
        assert.equal(await applyWbReceipts(rows, receipts), 0);
        assert.equal(rows[0].receiptConflict, true);
        assert.equal(rows[0].uncertain, true);
        assert.notEqual(rows[0].quantitySource, 'receipt');
    }
    assert.equal((await preview(delivery(rid), delivery(rid))).rows.length, 0);
    assert.equal((await preview({ ...delivery(rid), ids: delivery(rid).ids.concat(delivery(second).ids) })).rows.length, 0);
});

test('Читаются только открытые чеки того же окна. Чужой чек и недоступные вкладки не меняют подсказку', async () => {
    let tabs = [];
    const calls = [];
    const chrome = {
        tabs: { query: async query => {
            assert.equal(query.windowId, 17);
            assert.equal(query.url, 'https://receipt.wb.ru/u/*/r/*');
            return tabs;
        } },
        scripting: { executeScript: async ({ target, func }) => {
            calls.push(target.tabId);
            if (target.tabId === 3) throw Error();
            return [{ result: func() }];
        } },
    };
    const { verifyWbReceipts } = reader(tokens(), address, chrome);
    const { rows } = await preview(delivery('other.delivery.1.1'));
    assert.equal(await verifyWbReceipts(rows, 17), 'missing');
    tabs = [{ id: 1, status: 'loading' }, { id: 2, status: 'complete', discarded: true }, { id: 3, status: 'complete' }];
    assert.equal(await verifyWbReceipts(rows, 17), 'unavailable');
    tabs = [{ id: 4, status: 'complete' }];
    assert.equal(await verifyWbReceipts(rows, 17), 'unmatched');
    assert.equal(rows[0].quantitySource, 'delivery');
    tabs = Array(11).fill(tabs[0]);
    assert.equal(await verifyWbReceipts(rows, 17), 'limit');
    assert.deepEqual(calls, [3, 4]);
});

test('Количество по чеку участвует в сверке, но не даёт разрешения на создание партии', async () => {
    const { readWbReceipt, applyWbReceipts } = reader();
    const { rows } = await preview(delivery(rid));
    const index = catalogIndex('wb', [{ url: 'https://www.wildberries.ru/catalog/123/detail.aspx', device_model_id: 7 }]);
    const run = async (trusted, imported = {}, ignored = false) => {
        const rule = { title, seller: rows[0].seller, product_id: '123', eligible: true, trusted, device_model_id: 7, units_per_pack: 3 };
        const inspected = await reviewRows(['1', 'wb', 'active'], index, imported, rows, { getItem: () => ignored }, [rule]);
        return reconciliation(inspected, rows, imported);
    };
    assert.equal((await run(true)).diagnostics[0].code, 'seller');
    rows[0].seller = 'Поставщик';
    assert.equal((await run(true)).diagnostics[0].code, 'quantity');
    await applyWbReceipts(rows, [readWbReceipt()]);
    assert.equal((await run(false)).diagnostics[0].code, 'permission');
    assert.equal((await run(true, {}, true)).repeats.length, 0);
    const result = await run(true);
    assert.equal(result.repeats[0].quantity, 2);
    assert.doesNotMatch(JSON.stringify(result.repeats), /test\.active|receipt|quantitySource/);
    const key = rows[0].line_key;
    const known = await run(true, { [key]: { device_model_id: 7, quantity: 1, review_revision: 9, product_id: '123' } });
    assert.deepEqual(known.observations, [{ line_key: key, review_revision: 9, quantity: 2, price: '200.25', amount: '400.50' }]);
    assert.equal(known.repeats.length, 0);
});
