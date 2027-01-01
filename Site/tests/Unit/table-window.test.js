import assert from 'node:assert/strict';
import test from 'node:test';
import { visibleRange } from '../../resources/js/table-window.js';

test('Окно таблицы ограничено размером выборки после фильтрации', () => {
    assert.deepEqual(visibleRange([0], 500, 300), [0, 0]);
    assert.deepEqual(visibleRange([0, 50, 90], -70, 800), [0, 2]);
});

test('При скачке к концу и обратно учитываются переносы текста и запас строк', () => {
    const offsets = [0];
    for (let i = 0; i < 1000; i++) offsets.push(offsets.at(-1) + (i % 2 ? 80 : 40));
    assert.deepEqual(visibleRange(offsets, 59880, 120), [988, 1000]);
    assert.deepEqual(visibleRange(offsets, 6040, 120), [91, 114]);
    assert.deepEqual(visibleRange(offsets, -20, 140), [0, 13]);
});
