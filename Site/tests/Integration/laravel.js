import assert from 'node:assert/strict';
import { spawn } from 'node:child_process';
import { once } from 'node:events';
import { createInterface } from 'node:readline';

// Тестовый PHP-процесс живёт до конца сценария. Обмен построчный, без сокетов и временных файлов.
export async function laravel(t) {
    const child = spawn('docker', [
        'compose', 'exec', '-T', '-e', 'LAPA_PURCHASE_FLOW=1', '-e', 'APP_ENV=testing',
        '-e', 'DB_CONNECTION=sqlite', '-e', 'DB_DATABASE=:memory:', '-e', 'DB_URL=',
        'app', 'php', 'vendor/bin/phpunit', '--no-progress', '--colors=never', 'tests/Integration/MarketplaceFlowTest.php',
    ], { cwd: new URL('../../', import.meta.url), stdio: ['pipe', 'pipe', 'inherit'], windowsHide: true });
    const output = createInterface({ input: child.stdout, crlfDelay: Infinity })[Symbol.asyncIterator]();
    const exit = once(child, 'close');
    const log = [];
    async function read() {
        for (;;) {
            const { value, done } = await output.next();
            if (done) return;
            if (value.startsWith('@lapa ')) return JSON.parse(value.slice(6));
            log.push(value);
        }
    }
    t.after(async () => {
        child.stdin.end();
        await read();
        const [code] = await exit;
        assert.equal(code, 0, log.join('\n'));
    });
    const context = await read();
    assert.ok(context, log.join('\n'));
    const calls = [];
    async function send(user, url, body, expected = 200) {
        const path = new URL(url, 'http://localhost').pathname;
        const request = JSON.stringify({ user, path, body });
        assert.doesNotMatch(request, /Личная книга|\b654321\b|downloadCheque|Кассовый чек|quantitySource|test\.delivery|receipt\.wb\.ru/);
        calls.push({ user, path, body });
        child.stdin.write(request + '\n');
        const result = await read();
        assert.ok(result, log.join('\n'));
        assert.equal(result.status, expected, path + ' ' + result.body.slice(0, 400));
        if (result.body.startsWith('{')) return JSON.parse(result.body);
        return result.body;
    }

    // Запросы из настоящего reconcile идут тем же путём. В сеть они не попадают.
    globalThis.document = { querySelector: () => ({ value: 'testing' }) };
    t.after(() => { delete globalThis.document; });
    t.mock.method(globalThis, 'fetch', async (url, options) => {
        assert.equal(options.method, 'POST');
        const saved = await send(context.owner, url, JSON.parse(options.body));
        return Response.json(saved);
    });
    return { ...context, send, calls };
}
