import test from 'node:test';
import assert from 'node:assert/strict';
import { instancePath, lastScreen, mobilePage } from '../../resources/js/mobile-route.js';

test('Открываем экземпляр по коду с этикетки и по введённым цифрам', () => {
    for (const value of ['LAPA-00000031', ' lapa-00000031 ', '00000031', '31']) {
        assert.equal(instancePath(value), '/pro/instances/31');
    }
    for (const value of ['', '0', '-1', 'LAPA-', 'LAPA-00000000', '1e8', '01/2', 'https://example.test/31']) {
        assert.equal(instancePath(value), null);
    }
});

test('При переходе на подчинённый экран сохраняем активный раздел', () => {
    assert.equal(mobilePage('/pro/instances/31/issues')[0], '/pro/instances');
    assert.equal(mobilePage('/pro/instances?stage=stored')[0], '/pro/instances');
    assert.equal(mobilePage('/pro/marketplaces/purchases/22?page=2')[0], '/pro/marketplaces');
    assert.equal(mobilePage('/pro/catalog/models?model=56')[0], '/pro/catalog/models');
    assert.equal(mobilePage('/pro/catalog/categories/7/edit')[0], '/pro/catalog');
    assert.equal(mobilePage('/pro/warehouses/8')[0], '/pro/warehouses');
    assert.equal(mobilePage('/pro/map?order=1')[0], '/pro/map');
    assert.equal(mobilePage('/pro/users/9/edit')[0], '/pro/users');
    assert.equal(mobilePage('/pro/marketplaces?accounts=1')[0], '/pro/marketplaces?accounts=1');
    for (const path of ['/pro/instances/31/photo', '/pro/layouts', '//example.test', '/pro/instances/../logout', 'home', 'more']) {
        assert.equal(mobilePage(path), null);
    }
});

test('Последний экран привязан к сотруднику и доступным ему разделам', () => {
    const saved = { path: '/pro/orders/21', state: { y: 170 } };
    const storage = { getItem: key => key === '1' ? JSON.stringify(saved) : null };
    const links = ['/pro/map', '/pro/orders'];
    assert.deepEqual(lastScreen(storage, '1', links), saved);
    assert.equal(lastScreen(storage, '2', links).path, '/pro/map');
    assert.equal(lastScreen(storage, '1', ['/pro/users']).path, '/pro/users');
    assert.equal(lastScreen({ getItem: () => 'broken' }, '1', links).path, '/pro/map');
    assert.equal(lastScreen(undefined, '1', []).path, 'sections');
});
