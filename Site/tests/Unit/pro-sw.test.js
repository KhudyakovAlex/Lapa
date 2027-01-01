import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { runInNewContext } from 'node:vm';

const script = readFileSync(new URL('../../resources/js/pro-sw.js', import.meta.url), 'utf8');
const origin = 'https://example.test';

function worker(fetch) {
    let handle;
    const self = { location: { origin }, addEventListener(type, fn) { if (type === 'fetch') handle = fn; } };
    runInNewContext(script, { self, URL, Response, fetch });
    return (path, method = 'GET', mode = 'navigate') => {
        let response;
        handle({ request: { url: new URL(path, origin).href, method, mode }, respondWith(value) { response = value; } });
        return response;
    };
}

test('PWA не перехватывает клиентский сайт, запросы панелей и отправку форм', () => {
    const visit = worker(() => assert.fail('Лишний запрос'));
    assert.equal(visit('/'), undefined);
    assert.equal(visit('/profile'), undefined);
    assert.equal(visit('https://other.test/pro/app'), undefined);
    assert.equal(visit('/pro/login', 'POST'), undefined);
    assert.equal(visit('/pro/instances', 'GET', 'cors'), undefined);
});

test('PWA сохраняет ответы сервера и при потере связи показывает только повторный вход на страницу', async () => {
    const forbidden = new Response('Нет доступа', { status: 403 });
    const visit = worker(async () => forbidden);
    assert.equal(await visit('/pro/app'), forbidden);
    const offline = worker(async () => { throw Error('offline'); });
    const page = await offline('/pro/app');
    assert.equal(page.status, 503);
    assert.equal(page.headers.get('Cache-Control'), 'no-store');
    assert.match(await page.text(), /Повторить попытку/);
});
