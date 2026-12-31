import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

const source = ['accounts', 'purchases', 'wb-delivery']
    .map(name => readFileSync(new URL('../../extension/' + name + '.js', import.meta.url), 'utf8')).join('\n');
const url = 'https://www.wildberries.ru/lk/myorders/delivery';
const expected = '12345678-4321-4321-8321-000000000001';
const rows = ['one', 'two'].map(key => ({ ids: ['data-test-rid=test.delivery.' + key], title: 'Датчик' }));

async function locate({ accounts = { [expected]: ['a'] }, snapshot = rows, rendered = rows, changed = false } = {}) {
    const scrolled = [], notices = [];
    const chrome = {
        storage: { local: { get: async scope => {
            assert.equal(scope, 'market:http://localhost:8080:2:wb');
            return { [scope]: accounts };
        } } },
        tabs: {
            create: async tab => {
                assert.equal(tab.url, url);
                assert.equal(tab.active, true);
                return { id: 8 };
            },
            get: async () => ({ status: 'complete', windowId: 7, url: changed ? url + '/elsewhere' : url }),
        },
        scripting: { executeScript: async ({ files, func, args, target }) => {
            assert.equal(target.tabId, 8);
            if (files) return [{ result: { rows: snapshot } }];
            if (func.name === 'accountHints') return [{ result: ['a'] }];
            return [{ result: func(...args) }];
        } },
    };
    const env = {
        chrome, crypto, TextEncoder, location: { href: url }, setTimeout: fn => fn(),
        readOrderPage(visit) {
            rendered.forEach((row, i) => visit(i, {
                isConnected: true, scrollIntoView: () => scrolled.push(i), animate() {},
            }));
            return { rows: rendered };
        },
        document: {
            createElement: () => ({ style: {}, setAttribute() {}, remove() {} }),
            body: { append: element => notices.push(element.textContent) },
        },
    };
    const { purchasePreview, openWbDelivery } = runInNewContext(source + '\n({ purchasePreview, openWbDelivery })', env);
    const line = (await purchasePreview('wb', { rows }, 7)).rows[1].line_key;
    const result = await openWbDelivery({ user: '2', expected, line }, { origin: 'http://localhost:8080', tab: { windowId: 7 } });
    return { scrolled, notices, result };
}

test('WB прокручивает к ключу импортированной позиции даже после перестановки одинаковых товаров', async () => {
    const { scrolled, notices, result } = await locate({ rendered: [...rows].reverse() });
    assert.deepEqual(scrolled, [0]);
    assert.deepEqual(notices, []);
    assert.equal(result.error, undefined);
});

test('WB не выделяет другую строку при несовпадении аккаунта, дубле или смене страницы', async () => {
    for (const options of [
        { accounts: { other: ['a'] } }, { accounts: { other: ['a'], [expected]: ['a'] } },
        { snapshot: [rows[0]] }, { snapshot: [...rows, rows[1]] }, { rendered: [rows[0]] },
        { rendered: [{ ids: [...rows[0].ids, ...rows[1].ids] }] }, { changed: true },
    ]) {
        const { scrolled, result, notices } = await locate(options);
        assert.deepEqual(scrolled, []);
        assert.ok(result.error);
        assert.equal(notices.length, options.changed ? 0 : 1);
    }
});
