import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';
import { observations } from '../../resources/js/market-tracking.js';
import { catalogIndex, reconciliation, reviewRows, suggestions } from '../../resources/js/purchase-matching.js';

const source = readFileSync(new URL('../../extension/purchases.js', import.meta.url), 'utf8');
const day = 24 * 60 * 60 * 1000;

test('Фоновый импорт повторно проверяет аккаунт и статус, не отправляет личные строки', async () => {
    const callbacks = new Map(), posts = [], messages = [], journal = [];
    const name = 'lapa.watch.7.11';
    const storage = {
        [name]: JSON.stringify({ key: 'current', discover: true, next: 1 }),
        getItem(key) { return this[key]; }, setItem(key, value) { this[key] = value; },
    };
    const popup = { dataset: { url: '/alerts' }, hidePopover() {}, replaceChildren() {} };
    const shell = { dataset: { user: '7' }, querySelector: key => key === '#market-alerts' ? popup : null };
    const item = { line_key: 'known', seller: 'Поставщик', product_id: '123', title: 'Лампа', status: 'В пути', amount: '300', quantity: 1 };
    let now = 0, attempt = 0;
    const context = {
        loadMatching: async () => context, catalogIndex, suggestions, reviewRows, reconciliation, localStorage: storage,
        Date: class extends Date { static now() { return now; } },
        document: { documentElement: { dataset: { lapaTracking: '1', lapaDiscovery: '1' } }, addEventListener() {} },
        window: { addEventListener() {} }, setInterval: (fn, ms) => callbacks.set(ms, fn),
        navigator: { locks: { request: async (name, options, action) => action(true) } },
        request: async (url, payload) => {
            if (url === '/alerts') return { user: 7, count: 0 };
            if (url.endsWith('/tracking')) return { user: 7, key: 'current', shop: 'wb', targets: [], journal: '/runs' };
            if (url === '/runs') { journal.push(payload); return { saved: true }; }
            if (url === '/reconcile') {
                posts.push(payload);
                return { created: { known: 4 } };
            }
            return { key: 'current', reconcile: '/reconcile', imported: {},
                rules: [{ ...item, trusted: true, eligible: true, device_model_id: 4, units_per_pack: 2 }],
                offers: [{ url: 'https://wb.ru/catalog/123/detail.aspx', device_model_id: 4 }] };
        },
    };
    const purchases = readFileSync(new URL('../../resources/js/purchases.js', import.meta.url), 'utf8');
    context.reconcile = runInNewContext(purchases.slice(purchases.indexOf('export async function reconcile'), purchases.indexOf('const filters'))
        .replace('export ', '') + '\nreconcile', context);
    const module = readFileSync(new URL('../../resources/js/market-tracking.js', import.meta.url), 'utf8');
    const start = runInNewContext(module.replace(/^import .*$/gm, '').replaceAll('export function ', 'function ') +
        '\ntrackPurchases', context);
    start(shell, '/markets', async (_, key, sync, data) => {
        if (sync) return { key, rows: [item, { line_key: 'private', title: 'Книга' }] };
        assert.equal(data.targets.length, 1);
        assert.equal(data.targets[0].line_key, 'known');
        attempt++;
        if (attempt === 1) return { key: 'wrong', rows: [item] };
        return { key, rows: [{ ...item, status: attempt === 2 ? 'Отменён' : item.status }] };
    }, message => messages.push(message));
    for (let i = 1; i <= 3; i++) {
        now += day;
        await callbacks.get(60000)();
        assert.equal(posts.length, i === 3 ? 1 : 0);
    }
    assert.deepEqual(JSON.parse(JSON.stringify(posts[0])), { connection_key: 'current', rows: [item], observations: [] });
    assert.deepEqual(JSON.parse(storage[name]).pending, []);
    assert.match(messages.at(-1), /Автоматически добавлено/);
    assert.deepEqual(journal.map(run => [run.failure, run.added]), [['reconcile', 0], [null, 0], [null, 1]]);
});

test('Поиск работает без прежних закупок, оставляет строки в браузере и не повторяет уведомление', async () => {
    let now = 100000000;
    const callbacks = new Map(), messages = [], requests = [];
    const name = 'lapa.watch.7.11';
    const storage = {
        [name]: JSON.stringify({ key: 'current', discover: true, next: now + 1 }),
        getItem(id) { return this[id]; }, setItem(id, value) { this[id] = value; },
    };
    const popup = { dataset: { url: '/alerts' }, hidePopover() {}, replaceChildren() {} };
    const shell = { dataset: { user: '7' }, querySelector: key => key === '#market-alerts' ? popup : null };
    const context = {
        loadMatching: async () => context, catalogIndex, suggestions, reviewRows: (scope, index, imported, rows) => reviewRows(scope, index, imported, rows, storage),
        localStorage: storage, Date: class extends Date { static now() { return now; } },
        document: { documentElement: { dataset: { lapaTracking: '1', lapaDiscovery: '1' } }, addEventListener() {} },
        window: { addEventListener() {} }, setInterval: (fn, ms) => callbacks.set(ms, fn),
        navigator: { locks: { request: async (name, options, action) => action(true) } },
        request: async (url, payload) => {
            requests.push([url, payload]);
            if (url === '/alerts') return { user: 7, count: 0 };
            if (url.endsWith('/tracking')) return { user: 7, key: 'current', shop: 'wb', targets: [] };
            return { key: 'current', imported: {}, offers: [{ url: 'https://wb.ru/catalog/123/detail.aspx', device_model_id: 4 }] };
        },
    };
    const module = readFileSync(new URL('../../resources/js/market-tracking.js', import.meta.url), 'utf8');
    const start = runInNewContext(module.replace(/^import .*$/gm, '').replaceAll('export function ', 'function ') +
        '\ntrackPurchases', context);
    const scans = [];
    start(shell, '/markets', async (_, key, sync, data) => {
        scans.push([key, sync, data.shop]);
        return { key, rows: [
            { line_key: 'known', product_id: '123', title: 'Устройство' },
            { line_key: 'private', title: 'Личная покупка' },
        ] };
    }, message => messages.push(message));
    now++;
    await callbacks.get(60000)();
    now += 30 * 60000;
    await callbacks.get(60000)();
    assert.equal(scans.length, 1);
    now += day - 30 * 60000;
    await callbacks.get(60000)();
    assert.deepEqual(scans, [['current', true, 'wb'], ['current', true, 'wb']]);
    assert.equal(requests.some(([, payload]) => payload), false);
    assert.deepEqual(JSON.parse(storage[name]).pending, ['known']);
    assert.doesNotMatch(storage[name], /Личная|Устройство|private/);
    assert.equal(messages.length, 1);
});

test('Таймер раз в сутки проверяет только включённое подключение владельца и пропускает чужой вход', async () => {
    let now = 100000000;
    const callbacks = new Map(), posts = [], scans = [];
    const storage = {
        'lapa.watch.7.11': JSON.stringify({ key: 'current', next: now + 1 }),
        'lapa.watch.8.15': JSON.stringify({ key: 'other', next: 0 }),
        getItem(name) { return this[name]; },
        setItem(name, value) { this[name] = value; },
        removeItem(name) { delete this[name]; },
    };
    const popup = { dataset: { url: '/alerts' }, hidePopover() {}, replaceChildren() {} };
    const shell = { dataset: { user: '7' }, querySelector: name => name === '#market-alerts' ? popup : null };
    const target = { line_key: 'confirmed', status_revision: 2, order_number: '123-45' };
    const context = {
        localStorage: storage, Date: class extends Date { static now() { return now; } },
        document: { documentElement: { dataset: { lapaTracking: '1' } }, addEventListener() {} },
        window: { addEventListener() {} }, setInterval: (fn, ms) => callbacks.set(ms, fn),
        navigator: { locks: { request: async (name, options, action) => action(true) } },
        request: async (url, payload) => {
            if (url === '/alerts') return { user: 7, count: 0 };
            assert.equal(url, '/markets/11/tracking');
            if (!payload) return { user: 7, key: 'current', shop: 'ozon', targets: [target] };
            posts.push(payload);
            return { checked: {}, changed: 0 };
        },
    };
    const module = readFileSync(new URL('../../resources/js/market-tracking.js', import.meta.url), 'utf8');
    const start = runInNewContext(module.replace(/^import .*$/gm, '').replaceAll('export function ', 'function ') +
        '\ntrackPurchases', context);
    const tracker = start(shell, '/markets', async (section, key, sync, data) => {
        scans.push([key, data.shop, data.targets.length]);
        return { key: scans.length === 1 ? key : 'wrong', rows: [
            { line_key: 'confirmed', title: 'Не отправлять', status: 'В пути' },
            { line_key: 'private', status: 'В пути' },
        ] };
    });
    const poll = callbacks.get(60000);
    await poll();
    assert.equal(scans.length, 0);
    now++;
    await poll();
    assert.deepEqual(scans, [['current', 'ozon', 1]]);
    assert.deepEqual(JSON.parse(JSON.stringify(posts)), [{ connection_key: 'current',
        rows: [{ line_key: 'confirmed', status_revision: 2, status: 'В пути' }] }]);
    now += day - 60000;
    await poll();
    assert.equal(scans.length, 1);
    now += 60000;
    await poll();
    assert.equal(scans.length, 2);
    assert.equal(posts.length, 1);
    tracker.forget('current');
    now += day;
    await poll();
    assert.equal(scans.length, 2);
});

test('При отслеживании открываются только нужные заказы, личные строки и служебные поля исключены', async () => {
    const calls = [];
    const detail = async (shop, order) => {
        calls.push(order);
        return { order, rows: [
            { id: '123', title: 'Лампа', status: 'Доставим 15 мая', quantity: 3 },
            { id: '456', title: 'Личное', status: 'В пути' },
        ] };
    };
    const scan = runInNewContext(source + '\norderDetails = detail; purchasePreview', { crypto, TextEncoder, detail });
    const list = { list: true, rows: [{ order: '123-1' }, { order: '123-2' }] };
    const full = await scan('ozon', list);
    calls.length = 0;
    const target = full.rows[2];
    const tracked = await scan('ozon', list, 1, [target]);
    assert.deepEqual(calls, ['123-2']);
    assert.deepEqual(JSON.parse(JSON.stringify(tracked.rows)), [{ line_key: target.line_key, status: 'Доставим' }]);
    assert.equal((await scan('ozon', { list: true, rows: [] }, 1, [target])).rows.length, 0);
});

test('В Pro отправляется только статус подтверждённой строки с правильной версией', () => {
    const imported = { a: { status_revision: 3 }, b: { status_revision: 0 } };
    const row = { line_key: 'a', status: 'В пути', extra: 'private' };
    assert.deepEqual(observations(imported, [row, row, { line_key: 'b' }, { line_key: 'c', status: 'Ждёт вас' }]),
        [{ line_key: 'a', status: 'В пути', status_revision: 3 }]);
    assert.deepEqual(observations(imported, [row, { ...row, status: 'Получен' }]), []);
    assert.deepEqual(observations(imported, []), []);
});

test('WB сравнивает только видимые точные RID и не раскрывает данные других покупок', () => {
    const orders = readFileSync(new URL('../../extension/orders.js', import.meta.url), 'utf8');
    const location = new URL('https://www.wildberries.ru/lk/purchases');
    const document = { querySelectorAll: selector => selector !== '[data-test-rid]' ? [] :
        ['rid-1', 'rid-2', 'other'].map(id => ({
            getClientRects: () => id === 'rid-1' ? [] : [1], getAttribute: () => id,
        })) };
    const compare = runInNewContext(orders.slice(orders.indexOf('function compareWbDelivery'), orders.indexOf('async function scan()')) +
        '\ncompareWbDelivery', { document, location, getComputedStyle: () => ({ visibility: 'visible' }) });
    assert.deepEqual(JSON.parse(JSON.stringify(compare(['rid-1', 'rid-2', 'rid-3']))), { count: 2, matches: [2] });
    location.pathname = '/lk/myorders/delivery';
    assert.equal(compare(['rid-2']), undefined);
});
