import { test } from 'node:test';
import assert from 'node:assert/strict';
import { addressLookup } from '../../resources/js/address-editor.js';

test('Окно адреса читает выпуск один раз и повторяет подсказки только внутри этого выпуска', async t => {
    let version = 'pilot-a';
    const calls = [];
    t.mock.method(globalThis, 'fetch', async (url, options) => {
        calls.push(String(url));
        if (url instanceof URL) return Response.json({ version });
        const body = JSON.parse(options.body);
        assert.equal(options.headers['X-CSRF-TOKEN'], 'test');
        return Response.json({ version: body.version, items: [body.query] });
    });
    const open = () => addressLookup(new URL('https://example.test/address-map/'), 'test');
    const signal = new AbortController().signal;
    const first = open();
    const data = { query: 'Рыбинск' };
    const result = await first('suggest', data, signal);
    version = 'pilot-b';
    await first('suggest', { query: 'Рыбинск 1' }, signal);
    assert.deepEqual(await first('suggest', data, signal), result);
    assert.equal(result.version, 'pilot-a');
    assert.equal(calls.length, 3);
    assert.equal((await open()('suggest', data, signal)).version, 'pilot-b');
    assert.equal(calls.length, 5);
});

test('Отменённая подсказка не попадает в кеш', async t => {
    const controller = new AbortController();
    let attempts = 0;
    t.mock.method(globalThis, 'fetch', async url => {
        if (url instanceof URL) return Response.json({ version: 'pilot' });
        if (++attempts === 1) controller.abort();
        return Response.json({ items: [attempts] });
    });
    const lookup = addressLookup(new URL('https://example.test/address-map/'), 'test');
    const data = { query: 'Яр' };
    await assert.rejects(lookup('suggest', data, controller.signal), { name: 'AbortError' });
    assert.deepEqual((await lookup('suggest', data, new AbortController().signal)).items, [2]);
});
