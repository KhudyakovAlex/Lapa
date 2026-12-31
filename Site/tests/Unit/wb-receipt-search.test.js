import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

const source = ['purchases', 'order-cards', 'wb-receipt', 'wb-receipt-search'].map(name =>
    readFileSync(new URL('../../extension/' + name + '.js', import.meta.url), 'utf8')).join('\n');

const address = 'https://www.wildberries.ru/lk/receipts/get';
const receipt = 'https://receipt.wb.ru/u/12/r/abc/123/def';
const title = 'Умный датчик Zigbee';
const delivery = (rid, amount, name = title) => ({ ids: ['data-test-rid=' + rid], title: name, amount });
const snapshot = { rows: [
    delivery('abc.group123.0.1', '250,50 ₽'), delivery('abc.group123.0.2', '250,50 ₽'),
    delivery('abc.group123.1.1', '100 ₽', 'Книга'), delivery('abc.other123.0.1', '110 ₽', 'Личная покупка'),
] };

function extension(overrides = {}) {
    return runInNewContext(source + '\n({wbReceiptList, wbReceiptAmounts, wbReceiptCandidates, findWbReceipts, verifyWbReceipts, purchasePreview})', {
        crypto, TextEncoder, setTimeout: fn => fn(), ...overrides,
    });
}

test('В поиск попадает сумма датчика и всей его группы, отдельно личные товары не ищем', () => {
    const { wbReceiptAmounts } = extension();
    assert.deepEqual([...wbReceiptAmounts(snapshot, [])], [25050, 60100]);
    const opened = [[{ rid: 'abc.group123.0.1' }, { rid: 'abc.group123.0.2' }]];
    assert.equal(wbReceiptAmounts(snapshot, opened).size, 0);
});

test('Учитываем дату по Москве, переход года, копейки и ограничение глубины поиска', () => {
    const { wbReceiptCandidates } = extension();
    const now = new Date('2027-01-01T22:00:00Z');
    const entries = ['сегодня', 'вчера', '31 декабря', '30 декабря 2026', '31 июня 2026', '1 января 2026',
        '3 января', '9 сентября 2026'].map(date => ({ date, amount: 100, time: '10:00' }));
    entries.push({ date: 'сегодня', amount: 101, time: '12:00' });
    const dates = wbReceiptCandidates(entries.reverse(), new Set([100]), now).map(entry => entry.date);
    assert.deepEqual(Array.from(dates), ['сегодня', 'вчера', '31 декабря', '30 декабря 2026']);
    assert.equal(wbReceiptCandidates(Array(8).fill(entries[8]), new Set([100]), now).length, 5);
});

test('Переход выполняется только по покупке с той же датой и суммой в фоновой вкладке', () => {
    const visible = { getClientRects: () => [1] };
    const window = { open: () => assert.fail('Вкладка WB не должна переключать фокус') };
    const original = window.open;
    let clicks = 0;
    const button = { ...visible, innerText: 'Открыть', closest: () => null, hasAttribute: () => false,
        click: () => { clicks++; window.open(receipt); } };
    const purchase = { ...visible, innerText: 'Покупка\n31 декабря, 12:45\n1 234,50 ₽\nОткрыть', querySelectorAll: () => [button] };
    const refund = { ...purchase, innerText: purchase.innerText.replace('Покупка', 'Возврат') };
    const document = { hidden: true, querySelectorAll: () => [refund, purchase] };
    const { wbReceiptList } = extension({ window, document, location: new URL(address), getComputedStyle: () => ({ visibility: 'visible' }) });
    const entries = wbReceiptList();
    assert.equal(entries.length, 1);
    assert.equal(entries[0].amount, 123450);
    assert.equal(wbReceiptList(entries[0]), receipt);
    assert.equal(window.open, original);
    assert.equal(wbReceiptList({ ...entries[0], amount: 100 }), undefined);
    assert.equal(wbReceiptList({ ...entries[0], date: '1 декабря' }), undefined);
    document.hidden = false;
    assert.equal(wbReceiptList(entries[0]), undefined);
    assert.equal(clicks, 1);
    document.hidden = true;
    button.click = () => { throw Error('WB'); };
    assert.throws(() => wbReceiptList(entries[0]), /WB/);
    assert.equal(window.open, original);
});

function browser({ link = receipt, taken = false, redirect = false, failure = false, timeout = false, other = false } = {}) {
    const tabs = new Map(), listeners = new Set(), created = [], closed = [];
    const chrome = {
        tabs: {
            query: async () => [],
            create: async options => {
                assert.equal(options.active, false);
                assert.equal(options.windowId, 17);
                created.push(options.url);
                const tab = { ...options, id: created.length, status: timeout ? 'loading' : 'complete' };
                tabs.set(tab.id, tab);
                return tab;
            },
            get: async id => tabs.get(id),
            remove: async id => { closed.push(id); tabs.delete(id); },
            onActivated: { addListener: fn => listeners.add(fn), removeListener: fn => listeners.delete(fn) },
        },
        scripting: {
            executeScript: async ({ target, func, args, world }) => {
                const tab = tabs.get(target.tabId);
                if (func.name === 'wbReceiptList') {
                    if (!args) return [{ result: [{ date: 'сегодня', time: '10:00', index: 1, amount: 60100 }] }];
                    assert.equal(world, 'MAIN');
                    assert.equal(args[0].index, 1);
                    return [{ result: link }];
                }
                assert.equal(func.name, 'readWbReceipt');
                if (failure) throw Error('Вкладка недоступна');
                if (taken) for (const listener of listeners) listener({ tabId: tab.id });
                if (redirect) {
                    tab.url = 'https://example.org/';
                    return [];
                }
                return [{ result: snapshot.rows.slice(0, 3).map((row, i) => ({
                    rid: (other ? 'unrelated.' : '') + row.ids[0].split('=')[1], title: row.title, quantity: 1,
                    unit: i === 2 ? 10000 : 25050, total: i === 2 ? 10000 : 25050,
                })) }];
            },
        },
    };
    const { purchasePreview, verifyWbReceipts } = extension({ chrome });
    const run = async () => {
        const { rows } = await purchasePreview('wb', snapshot, 17);
        const code = await verifyWbReceipts(rows, 17, snapshot);
        assert.equal(listeners.size, 0);
        return { rows, code };
    };
    return { run, created, closed };
}

test('Поиск без открытых чеков проверяет RID, не возвращает реквизиты и закрывает только служебные вкладки', async () => {
    const { run, created, closed } = browser();
    const { rows, code } = await run();
    assert.equal(code, 'found');
    assert.deepEqual(created, [address, receipt]);
    assert.deepEqual(closed, [2, 1]);
    assert.deepEqual(Array.from(rows, row => row.quantitySource), ['receipt', 'receipt', 'receipt', 'delivery']);
    assert.doesNotMatch(JSON.stringify(rows), /group123|receipt\.wb\.ru|\/lk\//);
    const other = await browser({ other: true }).run();
    assert.equal(other.code, 'unmatched');
    assert.ok(other.rows.every(row => row.quantitySource === 'delivery'));
});

test('Не переходим на посторонние страницы, при ошибке убираем только свои вкладки', async () => {
    for (const [options, expected] of [
        [{ link: 'https://receipt.wb.ru.example.org/u/1/r/a/2/b' }, [1]],
        [{ link: 'https://receipt.wb.ru/u/1/r/a/2/b?redirect=1' }, [1]],
        [{ failure: true }, [2, 1]], [{ timeout: true }, [1]], [{ taken: true }, [1]], [{ redirect: true }, [1]],
    ]) {
        const { run, created, closed } = browser(options);
        const { rows, code } = await run();
        assert.equal(code, 'unavailable');
        assert.ok(rows.every(row => row.quantitySource === 'delivery'));
        if (options.link) assert.deepEqual(created, [address]);
        assert.deepEqual(closed, expected);
    }
});
