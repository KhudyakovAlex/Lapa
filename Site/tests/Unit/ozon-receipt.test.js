import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';
import { matchReceipt } from '../../resources/js/purchase-receipt.js';
import { catalogIndex, purchaseEvidence, reconciliation, reviewRows } from '../../resources/js/purchase-matching.js';

const source = ['purchases', 'order-cards', 'ozon-receipt'].map(name =>
    readFileSync(new URL('../../extension/' + name + '.js', import.meta.url), 'utf8')).join('\n');

const order = '123-45';
const address = 'https://www.ozon.ru/my/orderdetails/?orderNumber=' + order;
const link = 'https://www.ozon.ru/_action/downloadChequeV2?id=test';
const product = { order_number: order, title: 'Датчик движения Zigbee', seller: 'Магазин', quantity: null, amount: '100' };
const positions = () => [0, 1].map(i => ({ ...product, line_key: 'row-' + i }));
const receipt = ['Кассовый чек № 123', 'https://ozon.ru/', 'Приход', '1. Датчик движения Zigbee',
    '2 x 100,00 ≡200,00', 'ИТОГ ≡200,00'].join('\n');

function simulate({ url = link, changed = false, text = receipt, taken = false, missing = false,
    redirected = false, stalled = false, late = false } = {}) {
    const created = [], closed = [];
    let listener, calls = 0, openings = 0, reads = 0;
    const tabs = {
        create: async options => {
            assert.equal(options.active, false);
            created.push(options.url);
            return { id: 2 };
        },
        onActivated: { addListener: fn => { listener = fn; }, removeListener: () => { listener = null; } },
        get: async () => ({ status: 'complete', url: redirected && calls ? 'https://www.ozon.ru/' : address, windowId: 7, active: false }),
        remove: async id => { closed.push(id); },
    };
    const scripting = { executeScript: async ({ files, args, world }) => {
        if (files) {
            assert.equal(files[0], 'build/receipt.js');
            return [];
        }
        assert.equal(args[0], address);
        if (world === 'MAIN') {
            if (taken) listener({ tabId: 2 });
            if (missing) return [{ result: { waiting: true, noButton: true } }];
            if (args[1]) {
                openings++;
                return [{ result: { waiting: true, opened: true } }];
            }
            if (late && openings === 1) return [{ result: { waiting: true, closed: true } }];
            return [{ result: { link: url } }];
        }
        calls++;
        if (stalled) return new Promise(() => {});
        assert.equal(args[1], link);
        const matches = matchReceipt(args[2], text);
        return [{ result: matches.length ? { quantities: matches.map(item => item.quantity) } : { issue: 'mismatch' } }];
    } };
    const read = async () => {
        reads++;
        const replaced = changed && (!late || reads === 2);
        return { order, rows: positions().map(row => ({ ...row, amount: '100 ₽', seller: replaced ? 'Другой' : product.seller })) };
    };
    const check = runInNewContext(source + '\nreadOrders = read; verifyOzonReceipts',
        { URL, chrome: { tabs, scripting }, read, clearTimeout,
            setTimeout: (fn, delay) => delay > 500 && !stalled ? setTimeout(fn, delay) : fn() });
    return { run: rows => check(rows, 7, Date.now() + 10000), created, closed, calls: () => calls, openings: () => openings };
}

test('Если кнопка пока не работает, повторно сверяем состав и открываем только список, сам PDF читаем один раз', async () => {
    for (const changed of [true, false]) {
        const { run, calls, openings } = simulate({ late: true, changed });
        const result = await run(positions());
        assert.equal(result[changed ? 'changed' : 'matched'], 1);
        assert.equal(openings(), changed ? 1 : 2);
        assert.equal(calls(), changed ? 0 : 1);
    }
});

test('В одном чеке Ozon могут быть объединены доставки. Повторный запуск не умножает количество', async () => {
    const { run, created, closed, calls } = simulate({ url: link.replace('www.', '') });
    const rows = positions();
    const result = await run(rows);
    assert.equal(result.matched, 1);
    assert.deepEqual(rows.map(row => row.quantity), [1, 1]);
    assert.match(purchaseEvidence(rows[0]), /по чеку Ozon — 1/);
    await run(rows);
    assert.equal(calls(), 1);
    assert.deepEqual(created, [address]);
    assert.deepEqual(closed, [2]);
    assert.doesNotMatch(JSON.stringify({ result, rows }), /cheque|Приход|https:|Кассовый/i);
});

test('Смена продавца, неполное совпадение, подмена адреса и переключение вкладки не дают подтверждения', async () => {
    for (const options of [{ changed: true }, { url: link.replace('ozon.ru', 'ozon.ru.example.org') },
        { url: link.replace('https:', 'http:') }, { url: link.replace('www.', 'other@') }, { url: link.replace('id=test', 'id=') },
        { url: 'https://www.ozon.ru/cart/?id=123' }, { text: receipt.replace('ИТОГ ≡200', 'ИТОГ ≡100') }, { taken: true }]) {
        const { run, closed, calls } = simulate(options);
        const rows = positions();
        assert.equal((await run(rows)).matched, undefined);
        assert.ok(rows.every(row => row.quantity === null));
        assert.equal(calls(), options.text ? 1 : 0);
        assert.deepEqual(closed, options.taken ? [] : [2]);
    }
});

test('Отсутствие кнопки и зависший PDF не блокируют заказ. Чужую вкладку не закрываем', async () => {
    for (const [options, code] of [[{ missing: true }, 'noButton'], [{ stalled: true }, 'limit'], [{ redirected: true }, 'missing']]) {
        const { run, closed } = simulate(options);
        const rows = positions();
        assert.equal((await run(rows))[code], 1);
        assert.ok(rows.every(row => row.quantity === null));
        assert.deepEqual(closed, options.redirected ? [] : [2]);
    }
});

test('Даже точный чек не разрешает импорт личного товара или автосоздание без доверия', async () => {
    const rows = positions().map(row => ({ ...row, status: 'В пути', product_id: '123' }));
    await simulate().run(rows);
    const item = { ...rows[0], title: 'Книга', product_id: '456', line_key: 'personal', quantity: 1 };
    const source = [...rows, item];
    const index = catalogIndex('ozon', [{ url: 'https://ozon.ru/product/123/', device_model_id: 1 }]);
    for (const trusted of [false, true]) {
        const rules = [{ ...rows[0], eligible: true, trusted, device_model_id: 1, units_per_pack: 1 }];
        const inspected = await reviewRows(['1', 'ozon', 'current'], index, {}, source, { getItem: () => null }, rules);
        const { repeats, diagnostics } = reconciliation(inspected, source, {});
        assert.deepEqual(repeats.map(row => row.line_key), trusted ? ['row-0', 'row-1'] : []);
        assert.equal(diagnostics.at(-1).code, 'unrelated');
        assert.equal(diagnostics[0].code, trusted ? 'ready' : 'permission');
    }
});

test('Заказы без признаков устройств, отменённые и неоднозначные строки не открываем', async () => {
    const { run, created } = simulate();
    for (const change of [{ title: 'Книга' }, { status: 'Отменено' }, { uncertain: true }, { quantity: 1 }]) {
        await run([{ ...product, ...change }]);
    }
    assert.deepEqual(created, []);
});

function dialog(labels, action) {
    const navigation = new EventTarget();
    const document = Object.assign(new EventTarget(), { body: {}, hidden: true });
    const open = () => { throw Error('Открылась вкладка'); };
    const window = { navigation, open };
    const clicks = [];
    const group = { innerText: labels.join('\n'), contains: () => true };
    const nodes = labels.map(data => ({
        data,
        parentElement: {
            innerText: data, parentElement: group, closest: () => null, getClientRects: () => [1],
            click() {
                clicks.push(data);
                action?.(window);
            },
        },
    }));
    document.createTreeWalker = () => {
        let index = 0;
        return { nextNode() { return this.currentNode = nodes[index++]; } };
    };
    const read = runInNewContext(source + '\nozonReceiptLink', {
        document, window, location: new URL(address), NodeFilter: { SHOW_TEXT: 4 },
        getComputedStyle: () => ({ visibility: 'visible' }), URL, setTimeout, clearTimeout,
    });
    return { clicks, window, document, open, read: start => read(address, start) };
}

test('Открываем только чеки конкретного заказа, ждём появления ссылки и восстанавливаем обработчики', async () => {
    const first = dialog(['Отменить заказ', 'Чеки по заказу']);
    assert.ok((await first.read(true)).opened);
    assert.deepEqual(first.clicks, ['Чеки по заказу']);
    const label = '20 декабря 2026, 11:10 • Авансовый чек';
    const order = dialog(['Покупка товаров', label, 'Чеки по всем заказам'], win => queueMicrotask(() => win.open(link)));
    assert.equal((await order.read(false)).link, link);
    assert.deepEqual(order.clicks, [label]);
    assert.equal(order.window.open, order.open);
    const event = new Event('navigate', { cancelable: true });
    order.window.navigation.dispatchEvent(event);
    assert.equal(event.defaultPrevented, false);
});

test('Не нажимаем на чек при возврате, неоднозначности или переходе пользователя', async () => {
    for (const labels of [['Возврат', 'Кассовый чек'], ['Покупка товаров', 'Авансовый чек', 'Кассовый чек'],
        ['Покупка товаров', 'Кассовый чек', 'Коррекция']]) {
        const order = dialog(labels);
        assert.equal((await order.read(false)).issue, 'ambiguous');
        assert.deepEqual(order.clicks, []);
    }
    const order = dialog(['Покупка товаров', 'Кассовый чек']);
    order.document.hidden = false;
    assert.equal((await order.read(false)).issue, 'changed');
    assert.deepEqual(order.clicks, []);
});
