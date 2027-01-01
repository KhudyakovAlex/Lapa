import assert from 'node:assert/strict';
import test from 'node:test';
import { panelPrefetch } from '../../resources/js/panel-prefetch.js';

function setup(t) {
    t.mock.timers.enable({ apis: ['setTimeout'] });
    globalThis.document = new EventTarget();
    t.after(() => { delete globalThis.document; });
    const handlers = {};
    const nav = { addEventListener(type, fn) { handlers[type] = fn; } };
    const target = { href: '/models', closest() { return this; }, contains() { return false; } };
    const send = (type, pointerType = 'mouse') => handlers[type]({ type, target, pointerType });
    const signals = [];
    const take = panelPrefetch(nav, () => !target.disabled, async (url, signal) => {
        signals.push(signal);
        return url;
    });
    return { target, take, signals, send };
}

test('Переход забирает подготовленный ответ один раз и не отменяет запрос', async t => {
    const { send, signals, take } = setup(t);
    send('pointerover');
    t.mock.timers.tick(89);
    assert.equal(signals.length, 0);
    send('pointerdown');
    t.mock.timers.tick(100);
    assert.equal(signals.length, 1);
    assert.equal(take('/other'), null);
    const response = take('/models');
    send('pointerout');
    assert.equal(await response, '/models');
    assert.equal(signals[0].aborted, false);
    assert.equal(take('/models'), null);
});

test('Касание, короткое наведение и запрет до начала загрузки не вызывают запрос', t => {
    const { send, signals, target } = setup(t);
    send('pointerdown', 'touch');
    send('pointerover');
    send('pointerout');
    t.mock.timers.tick(100);
    send('pointerover');
    target.disabled = true;
    t.mock.timers.tick(100);
    assert.equal(signals.length, 0);
});

test('Уход указателя, ввод, отправка формы и истечение срока сбрасывают подготовку', t => {
    const { send, signals, take } = setup(t);
    for (const cancel of [
        () => send('pointerout'),
        () => document.dispatchEvent(new Event('input')),
        () => document.dispatchEvent(new Event('submit')),
        () => t.mock.timers.tick(1200),
    ]) {
        send('pointerover');
        t.mock.timers.tick(90);
        const signal = signals.at(-1);
        assert.equal(signal.aborted, false);
        cancel();
        assert.equal(signal.aborted, true);
        assert.equal(take('/models'), null);
    }
});
