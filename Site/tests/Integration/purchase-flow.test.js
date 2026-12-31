import { test } from 'node:test';
import assert from 'node:assert/strict';
import { catalogIndex, reviewRows, selectedRows } from '../../resources/js/purchase-matching.js';
import { reconcile } from '../../resources/js/purchases.js';
import { observations } from '../../resources/js/market-tracking.js';
import { scanReceipt } from '../../resources/js/purchase-units.js';
import { decodeQr } from '../../resources/js/receipt-camera.js';
import { labelFrame } from '../Support/label-frame.js';
import { laravel } from './laravel.js';
import { marketBrowser } from './market-browser.js';

const base = '/pro/marketplaces';

// Берём номера и версии с реальной страницы закупки, как при сканировании в Pro.
function boxes(html) {
    const pattern = /<tr data-stage="(\w+)">\s*<td><input type="checkbox" name="units\[(\d+)\]" value="(\d+)" data-number="(LAPA-\d+)"/g;
    return Array.from(html.matchAll(pattern), ([, stage, id, revision, number]) => ({
        id, revision: Number(revision), dataset: { number }, checked: false, closest: () => ({ dataset: { stage } }),
    }));
}

const cases = {
    ozon: ['Ожидаем завтра', 'В пути', 'Можно забирать', 'Отменено'],
    wb: ['Оформлен', 'В пути', 'Ждёт вас', 'Отменён'],
    aliexpress: ['Ожидает отправки', 'Отправлен', 'Готов к выдаче', 'Заказ отменён'],
};

for (const shop of Object.keys(cases)) test(shop + ' — заказ, повтор, отправка, частичная приёмка и отмена', { timeout: 120000 }, async t => {
    const { owner, other, warehouse, today, calls, send } = await laravel(t);
    const [ordered, shipped, ready, cancelled] = cases[shop];
    const { run, page } = marketBrowser(shop, ordered);
    async function connect(user) {
        const { key } = await run(user);
        assert.equal((await run(user, key)).key, key);
        await send(user, base, { shop, name: 'Основной', connection_key: key }, 302);
        const html = await send(user, base);
        const id = html.match(/data-account-id="(\d+)"/)[1];
        return { key, path: base + '/' + id };
    }
    const a = await connect(owner);
    const b = await connect(other);
    assert.notEqual(a.key, b.key);
    assert.notEqual(a.path, b.path);
    assert.ok((await run(other, a.key, { sync: true })).error);
    await send(other, a.path + '/purchases', undefined, 404);

    async function preview(user, account, receipts = true) {
        const catalog = await send(user, account.path + '/purchases');
        const result = await run(user, catalog.key, { sync: true, receipts });
        assert.equal(result.key, account.key);
        const rows = await reviewRows([String(user), shop, catalog.key], catalogIndex(shop, catalog.offers),
            catalog.imported, result.rows, { getItem: () => null }, catalog.rules);
        assert.equal(rows.length, 2);
        assert.equal(rows[1].possible, false);
        assert.deepEqual(selectedRows(rows), []);
        return { catalog, rows, source: result.rows };
    }

    async function sync({ catalog, rows, source }) {
        return reconcile({ querySelector: () => null }, catalog, rows, source, async targets => {
            const checked = await run(owner, catalog.key, { targets });
            assert.equal(checked.key, catalog.key);
            return checked.rows;
        });
    }

    // Первая закупка требует явного выбора и подтверждения комплектности.
    const first = await preview(owner, a);
    first.rows[0].selected = true;
    const manual = { connection_key: a.key, rows: selectedRows(first.rows) };
    assert.equal(manual.rows.length, 1);
    const saved = await send(owner, a.path + '/purchases', manual);
    assert.equal(saved.added, 1);
    assert.equal((await send(owner, a.path + '/purchases', manual)).added, 0);
    const original = base + '/purchases/' + saved.history.match(/data-observed="(\d+)"/)[1];
    const batch = { units_per_pack: 2, amount: '150.01', occurred_on: today };
    await send(owner, original + '/units', batch, 302);
    await send(owner, original + '/units', batch, 302);
    const initial = boxes(await send(owner, original));
    assert.equal(initial.length, 2);

    page.order = '100-2';
    const pending = await preview(owner, a);
    assert.equal(pending.rows[0].quantitySource, { ozon: 'ozon-receipt', wb: 'receipt' }[shop]);
    assert.equal(pending.rows[0].quantity, 2);
    assert.equal(await sync(pending), 0);
    const rule = pending.catalog.rules[0];
    assert.equal(rule.trusted, false);
    if (shop === 'wb') {
        assert.equal(rule.eligible, false);
        assert.equal(pending.rows[0].seller, null);
    } else {
        await send(owner, rule.manage, { enabled: 1, source: rule.source }, 302);
    }

    // Без количества или при смене варианта не должно быть автосоздания.
    if (shop === 'aliexpress') page.variant = '999';
    assert.equal(await sync(await preview(owner, a, false)), 0);
    page.variant = '456';
    const changed = await preview(owner, a);
    page.status = cancelled;
    assert.equal(await sync(changed), 0);
    page.order = '200-1';
    assert.ok((await run(owner, a.key, { sync: true })).error);
    page.order = '100-2';
    page.status = ordered;
    assert.equal(calls.filter(call => call.path.endsWith('/reconcile')).length, 0);

    const next = await preview(owner, a);
    let repeat;
    if (shop === 'wb') {
        // При отсутствии продавца владелец подтверждает партию вручную, даже с чеком.
        assert.equal(await sync(next), 0);
        next.rows[0].selected = true;
        const rows = selectedRows(next.rows);
        const result = await send(owner, a.path + '/purchases', { connection_key: a.key, rows });
        const path = base + '/purchases/' + result.history.match(/data-observed="(\d+)"/)[1];
        await send(owner, path + '/units', { ...batch, amount: '300.02' }, 302);
        repeat = { connection_key: a.key, rows: rows.map(({ device_model_id, ...row }) => row) };
    } else {
        assert.equal(await sync(next), 1);
        repeat = calls.at(-1).body;
    }
    assert.equal(repeat.rows.length, 1);
    assert.equal(repeat.rows[0].quantity, 2);
    const again = await send(owner, a.path + '/reconcile', repeat);
    assert.deepEqual(again.created, []);
    assert.equal(await sync(await preview(owner, a)), 0);
    const history = await send(owner, base);
    const id = history.match(/data-observed="(\d+)"/)[1];
    const card = base + '/purchases/' + id;
    const stages = async () => boxes(await send(owner, card)).map(box => box.closest().dataset.stage);
    assert.deepEqual(await stages(), Array(4).fill('ordered'));

    // Совпадение строки не переносит доступ или разрешение в другой аккаунт.
    const theirs = await preview(other, b);
    assert.deepEqual(theirs.catalog.rules, []);
    assert.equal(theirs.rows[0].line_key, repeat.rows[0].line_key);
    assert.ok(!theirs.rows[0].imported);
    await send(other, card, undefined, 404);
    await send(other, a.path + '/reconcile', repeat, 404);
    await send(owner, a.path + '/reconcile', { ...repeat, connection_key: b.key }, 404);
    const denied = await send(other, b.path + '/reconcile', { ...repeat, connection_key: b.key });
    assert.deepEqual(denied.created, []);
    theirs.rows[0].selected = true;
    assert.equal((await send(other, b.path + '/purchases', { connection_key: b.key, rows: selectedRows(theirs.rows) })).added, 1);

    async function track(status) {
        page.status = status;
        const { targets } = await send(owner, a.path + '/tracking');
        const read = await run(owner, a.key, { targets });
        const rows = observations(Object.fromEntries(targets.map(row => [row.line_key, row])), read.rows);
        assert.equal(rows.length, 1);
        const payload = { connection_key: a.key, rows };
        const result = await send(owner, a.path + '/tracking', payload);
        const stale = await send(owner, a.path + '/tracking', payload);
        assert.equal(stale.changed, 0);
        assert.deepEqual(stale.checked, []);
        return result;
    }

    assert.equal((await track(shipped)).moved[id], 4);
    assert.deepEqual(await stages(), Array(4).fill('incoming'));
    assert.equal((await track(ready)).changed, 1);
    assert.match((await send(owner, base + '/summary')).html, /К выдаче<strong>4 шт\./);
    const units = boxes(await send(owner, card));
    assert.equal(new Set(units.map(box => box.dataset.number)).size, 4);
    const scan = async box => scanReceipt(await decodeQr(labelFrame(box.dataset.number)), units);
    assert.equal((await scan(initial[0])).box, undefined);
    for (const box of units.slice(0, 2)) {
        assert.equal((await scan(box)).box, box);
        assert.equal((await scan(box)).box, undefined);
    }
    assert.deepEqual(await stages(), Array(4).fill('incoming'));
    const revisions = selected => Object.fromEntries(selected.map(box => [box.id, box.revision]));
    const receive = { units: revisions(units.filter(box => box.checked)), status: 'stored', warehouse_id: warehouse, location: 'Полка 1', occurred_on: today };
    await send(other, card + '/movement', receive, 404);
    await send(owner, card + '/movement', receive, 302);
    await send(owner, card + '/movement', receive, 422);
    const partial = boxes(await send(owner, card));
    assert.equal(scanReceipt(await decodeQr(labelFrame(units[0].dataset.number)), partial).box, undefined);
    assert.match((await send(owner, base + '/summary')).html, /К выдаче<strong>2 шт\./);

    assert.equal((await track(cancelled)).changed, 1);
    assert.deepEqual(await stages(), ['stored', 'stored', 'incoming', 'incoming']);
    assert.equal((await send(other, base + '/alerts')).count, 0);
    assert.equal((await send(owner, base + '/alerts')).count, 3);
    await send(owner, card + '/movement', { units: revisions(units.slice(2)), status: 'cancelled', occurred_on: today }, 302);
    assert.equal(await sync(await preview(owner, a)), 0);
    assert.deepEqual(await stages(), ['stored', 'stored', 'cancelled', 'cancelled']);
    const totals = (await send(owner, base + '/summary')).html;
    assert.match(totals, /Принято<strong>2 шт\./);
    assert.match(totals, /Ожидается<strong>2 шт\./);
    assert.match(totals, /К выдаче<strong>0 шт\./);

    // Проверяем и запросы без названий. Даже отпечаток личной покупки
    // не должен уйти вместе со статусами или наблюдениями.
    const allowed = new Set([manual.rows[0].line_key, repeat.rows[0].line_key]);
    for (const { body } of calls) {
        for (const row of [...(body?.rows || []), ...(body?.observations || [])]) {
            assert.ok(allowed.has(row.line_key));
        }
    }
});
