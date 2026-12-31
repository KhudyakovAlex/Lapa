import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

const source = readFileSync(new URL('../../extension/accounts.js', import.meta.url), 'utf8');

function storageArea() {
    const data = {};
    return {
        get: async key => ({ [key]: structuredClone(data[key]) }),
        set: async items => Object.assign(data, structuredClone(items)),
        remove: async key => delete data[key],
    };
}

function browser(overrides = {}) {
    const context = {
        crypto,
        navigator: { locks: { request: (_, action) => action() } },
        chrome: { storage: { local: storageArea(), session: storageArea() } },
        ...overrides,
    };
    const check = runInNewContext(source + '\ncurrentAccount = async () => hints;\ncheckAccount', context);
    return (hints, options = {}) => {
        context.hints = hints;
        return check({ user: '1', shop: 'wb', ...options }, { origin: 'http://localhost:8080', tab: { windowId: 1 } });
    };
}

test('Смена аккаунта между проверкой и подключением останавливает сохранение', async () => {
    const check = browser();
    const { key } = await check(['a']);
    assert.ok((await check(['a'], { expected: key, sync: true })).error);
    assert.match((await check(['b'], { expected: key })).error, /изменился/);
    assert.ok((await check([])).error);
    assert.equal((await check(['a'], { expected: key })).key, key);
    assert.ok((await check(['b'], { expected: key, sync: true })).error);
    assert.notEqual((await check(['a'], { user: '2' })).key, key);
    assert.notEqual((await check(['a'], { shop: 'ozon' })).key, key);
});

test('Две привязки живут независимо, новые заказы учитываются только при пересечении', async () => {
    const check = browser();
    const first = (await check(['a'])).key;
    await check(['a'], { expected: first });
    const second = (await check(['b'])).key;
    await check(['b'], { expected: second });
    assert.notEqual(first, second);
    assert.ok((await check(['a', 'b'])).error);
    assert.equal((await check(['a', 'c'])).key, first);
    assert.equal((await check(['c'])).key, first);
    await check([], { forget: first });
    assert.notEqual((await check(['a'])).key, first);
    assert.equal((await check(['b'])).key, second);
});

for (const shop of ['wb', 'ozon']) test('Чеки читаются только по запросу подтверждённого подключения в том же окне — ' + shop, async () => {
    const calls = [];
    const check = browser({
        purchasePreview: async () => ({ rows: [{ line_key: 'row' }] }),
        resolveOrderCards: () => {},
        verifyWbReceipts: async (_, id) => { calls.push(id); return 'matched'; },
        verifyOzonReceipts: async (_, id) => { calls.push(id); return { matched: 1 }; },
    });
    const { key } = await check(['a'], { shop });
    await check(['a'], { shop, expected: key });
    const request = { shop, expected: key, sync: true, receipts: true };
    assert.ok((await check(['b'], request)).error);
    assert.ok((await check(['a'], { ...request, user: '2' })).error);
    await check(['a'], { ...request, receipts: false });
    await check(['a'], { ...request, targets: [{ line_key: 'row' }] });
    assert.deepEqual(calls, []);
    const result = await check(['a'], request);
    if (shop === 'wb') assert.equal(result.receipts, 'matched');
    else assert.equal(result.ozonReceipts.matched, 1);
    assert.deepEqual(calls, [1]);
});

test('У Ozon сохраняется только отпечаток общего префикса, смешанные данные отклоняются', async () => {
    const location = new URL('https://www.ozon.ru/my/orderlist/');
    const links = [];
    const read = runInNewContext(source + '\naccountHints', {
        crypto, location, URL, TextEncoder, document: { querySelectorAll: () => links },
        getComputedStyle: () => ({ visibility: 'visible' }),
    });
    function order(number) {
        return { href: location.origin + '/my/orderdetails/?orderNumber=' + number, getClientRects: () => [1] };
    }
    links.push(order('123456-111'));
    const [first] = await read('ozon', location.href, '1');
    assert.match(first, /^[a-f0-9]{64}$/);
    links[0] = order('123456-222');
    assert.equal((await read('ozon', location.href, '1'))[0], first);
    assert.notEqual((await read('ozon', location.href, '2'))[0], first);
    links.push(order('789012-333'));
    assert.equal((await read('ozon', location.href, '1')).length, 0);
});
