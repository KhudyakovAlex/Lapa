import { test } from 'node:test';
import assert from 'node:assert/strict';
import { estimate, scanReceipt } from '../../resources/js/purchase-units.js';
import { decodeQr } from '../../resources/js/receipt-camera.js';
import { labelFrame } from '../Support/label-frame.js';

test('Камера локально декодирует этикетку LAPA, пустой кадр не выбирает номер', async () => {
    const frame = labelFrame('LAPA-00000041');
    assert.equal(await decodeQr(frame), 'LAPA-00000041');
    frame.data.fill(255);
    assert.equal(await decodeQr(frame), undefined);
});

test('Предварительная себестоимость распределяет остаток копеек', () => {
    assert.equal(estimate(2, 3, '100,01'), '5 шт. по 16,67 ₽ и 1 шт. по 16,66 ₽');
    assert.equal(estimate(2, 2, '10.4'), '4 шт. по 2,60 ₽');
    assert.equal(estimate(1, 3, '0.01'), '1 шт. по 0,01 ₽ и 2 шт. по 0,00 ₽');
    assert.equal(estimate(2, 0, '10'), '');
    assert.equal(estimate(2, 1, '10.001'), '');
});

test('Сканер приёмки отмечает только ожидаемые номера текущей страницы и не снимает отметки', () => {
    const boxes = ['incoming', 'ordered', 'stored', 'cancelled', 'supplier_return'].map((stage, index) => ({
        dataset: { number: 'LAPA-0000000' + (index + 1) },
        checked: false, closest: () => ({ dataset: { stage } }),
    }));
    assert.equal(scanReceipt(' lapa-00000001\r\n', boxes).box, boxes[0]);
    assert.match(scanReceipt('LAPA-00000001', boxes).message, /уже отмечен/);
    for (const invalid of ['LAPA-00000003', 'LAPA-00000004', 'LAPA-00000005', 'LAPA-00000099',
        '1', 'LAPA-00000002 extra', '', 'LAPA-00000001\nLAPA-00000002']) {
        assert.equal(scanReceipt(invalid, boxes).box, undefined);
    }
    assert.deepEqual(boxes.map(box => box.checked), [true, false, false, false, false]);
    assert.equal(scanReceipt('LAPA-00000002', boxes).box, boxes[1]);
});
