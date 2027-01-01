import { test } from 'node:test';
import assert from 'node:assert/strict';
import { addressLookup, suggestionDelay } from '../../resources/js/address-editor.js';

test('Готовые подсказки и вставка без задержки, быстрые нажатия объединяются', () => {
    assert.equal(suggestionDelay('deleteContentBackward', true, 80), 0);
    assert.equal(suggestionDelay('insertFromPaste', false, 40), 0);
    assert.equal(suggestionDelay('insertReplacementText', false, 40), 0);
    assert.ok(suggestionDelay('insertText', false, 500) <= 16);
    assert.ok(suggestionDelay('insertText', false, 90) > 90);
    assert.ok(suggestionDelay('insertText', false, 45) < 70);
    assert.equal(suggestionDelay('insertText', false, 120), 120);
});

test('Регистр и лишний пробел не требуют нового поиска, номер и регион остаются значимыми', async t => {
    let calls = 0;
    t.mock.method(globalThis, 'fetch', async url => {
        if (url instanceof URL) return Response.json({ version: 'v1' });
        return Response.json({ items: [++calls] });
    });
    const lookup = addressLookup(new URL('https://example.test/address-map/'), 'test');
    const signal = new AbortController().signal;
    await lookup('suggest', { query: 'Рыбинск  Мира 2' }, signal);
    assert.ok(lookup.hasSuggestions({ query: 'рыбинск мира 2' }));
    assert.deepEqual((await lookup('suggest', { query: 'РЫБИНСК Мира 2' }, signal)).items, [1]);
    assert.equal(calls, 1);
    assert.equal(lookup.hasSuggestions({ query: 'Рыбинск Мира 21' }), false);
    assert.equal(lookup.hasSuggestions({ query: 'Рыбинск Мира 2', region: '76' }), false);
});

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
    assert.equal(first.hasSuggestions(data), false);
    const result = await first('suggest', data, signal);
    assert.equal(first.hasSuggestions(data), true);
    assert.equal(first.hasSuggestions({ ...data, region: '44' }), false);
    version = 'pilot-b';
    await first('suggest', { query: 'Рыбинск 1' }, signal);
    assert.deepEqual(await first('suggest', data, signal), result);
    assert.equal(result.version, 'pilot-a');
    assert.equal(calls.length, 3);
    assert.equal((await open()('suggest', data, signal)).version, 'pilot-b');
    assert.equal(calls.length, 5);
});

test('Повторное открытие в форме использует только одиночные слова текущего выпуска', async t => {
    let version = 'v1';
    const calls = [];
    t.mock.method(globalThis, 'fetch', async (url, options) => {
        if (url instanceof URL) return Response.json({ version });
        const data = JSON.parse(options.body);
        calls.push(data.query);
        return Response.json({ version: data.version, items: [data.query] });
    });
    const prefixes = new Map();
    const open = () => addressLookup(new URL('https://example.test/address-map/'), 'test', prefixes);
    const signal = new AbortController().signal;
    const first = open();
    const city = { query: 'Рыбинск' };
    const house = { query: 'Рыбинск 1' };
    await first('suggest', city, signal);
    await first('suggest', house, signal);
    const second = open();
    assert.ok(second.hasSuggestions(city));
    assert.equal(second.hasSuggestions(house), false);
    await second('suggest', city, signal);
    await second('suggest', house, signal);
    assert.deepEqual(calls, ['Рыбинск', 'Рыбинск 1', 'Рыбинск 1']);
    version = 'v2';
    assert.equal((await open()('suggest', city, signal)).version, 'v2');
    assert.equal(calls.length, 4);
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
    assert.equal(lookup.hasSuggestions(data), false);
    assert.deepEqual((await lookup('suggest', data, new AbortController().signal)).items, [2]);
});
