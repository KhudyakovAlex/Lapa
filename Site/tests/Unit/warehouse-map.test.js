import { test } from 'node:test';
import assert from 'node:assert/strict';
import View from 'ol/View.js';
import { objectMap } from '../../resources/js/object-map.js';
import { placementPoint, setCoordinates } from '../../resources/js/map-placement.js';
import { addressChoices, addressPosition, addressText } from '../../resources/js/address-editor.js';
import { mapStyle, houseNumberZoom } from '../../resources/js/address-map/style.js';
import { animateFlight } from '../../resources/js/address-map/flight.js';
import { canvasViewLimits, verticalCenter } from '../../resources/js/address-map/overview.js';

test('Canvas не отдаляется дальше обзора даже во время жеста и после смены размера', () => {
    const view = new View({
        center: [500, 0], maxResolution: 64, maxZoom: 24,
        ...canvasViewLimits(0, 1000),
    });
    for (const [width, height] of [[1100, 650], [384, 692], [860, 430]]) {
        view.setViewportSize([width, height]);
        const overview = view.getConstrainedZoom(0);
        view.setZoom(overview + 1);
        view.beginInteraction();
        view.adjustZoom(-4, [250, 0]);
        assert.ok(Math.abs(view.getResolution() * width - 1000) < 1e-6);
        assert.ok(Math.abs(view.getZoom() - overview) < 1e-6);
        view.endInteraction(0);
        view.setZoom(24);
        assert.equal(view.getZoom(), 24);
    }
});

test('На телефоне весь обзор по центру при открытии и возврате с любого места', () => {
    // У MapLibre северу соответствует меньшее значение Y, у Canvas — большее.
    for (const [south, north] of [[80, 20], [20, 80]]) {
        for (const y of [south, north, 45]) {
            assert.equal(verticalCenter(y, south, north, 95, true), 50);
        }
    }
});

test('Широкая панель начинает с юга, при приближении можно дойти до севера', () => {
    assert.equal(verticalCenter(80, 80, 20, 35, false), 45);
    assert.equal(verticalCenter(20, 20, 80, 35, false), 55);
    for (const portrait of [true, false]) {
        assert.equal(verticalCenter(80, 80, 20, 10, portrait), 70);
        assert.equal(verticalCenter(20, 80, 20, 10, portrait), 30);
        assert.equal(verticalCenter(45, 20, 80, 10, portrait), 45);
    }
});

test('На общей карте сохраняется ссылка на склад и правильный порядок координат', () => {
    const link = { dataset: { warehouseId: '4', pinType: 'warehouse', lon: '39.9', lat: '57.6' } };
    const layer = { value: 'warehouse', checked: true };
    const controls = {
        '[data-warehouse-pins]': { content: { querySelectorAll: () => [link] } },
        '[data-warehouse-layer]': layer,
    };
    const pane = { querySelector: key => controls[key], querySelectorAll: key => controls[key] ? [controls[key]] : [] };
    const map = objectMap(pane, {}, (_, options) => ({
        ...options, setPins(pins) { this.pins = pins; }, flyTo(point, zoom) { this.target = point; this.zoom = zoom; },
    }), {});
    assert.equal(map.mode, 'map');
    assert.deepEqual(map.pins, [{ point: [39.9, 57.6], element: link }]);
    layer.checked = false;
    layer.onchange();
    assert.deepEqual(map.pins, []);
    assert.equal(map.focusObject('warehouse', '5'), false);
    assert.equal(layer.checked, false);
    assert.equal(map.focusObject('warehouse', '4'), true);
    assert.equal(layer.checked, true);
    assert.equal(map.pins[0].element, link);
    assert.deepEqual(map.target, [39.9, 57.6]);
    const numbers = mapStyle({}, { theme: 'dominion' }).layers.find(layer => layer.id === 'house-number');
    assert.equal(map.zoom, numbers.minzoom);
    assert.equal(map.zoom, 15);
});

test('Заказ включается отдельно, а после сохранения карта получает новую точку', t => {
    globalThis.document = { createElement: () => ({ dataset: {} }) };
    t.after(() => { delete globalThis.document; });
    const layer = { value: 'order', checked: false };
    const link = { dataset: { orderId: '12', pinType: 'order', lon: '39', lat: '57' } };
    const pane = {
        querySelectorAll: key => key === '[data-order-layer]' ? [layer] : [],
        querySelector: () => ({ content: { querySelectorAll: () => [link] } }),
    };
    const map = objectMap(pane, {}, (_, options) => ({
        ...options, setPins(pins) { this.pins = pins; }, flyTo(point) { this.target = point; },
    }), {});
    assert.deepEqual(map.pins, []);
    assert.equal(map.focusObject('order', '12'), true);
    assert.deepEqual(map.target, [39, 57]);
    assert.equal(layer.checked, true);
    map.previewObject('order', '12', [41, 58], 'Заказ');
    assert.equal(map.pins.length, 1);
    assert.equal(map.pins[0].element.dataset.pinType, 'order');
    assert.equal(map.pins[0].element.textContent, '12');
    map.previewObject('order', '12', null, 'Заказ');
    assert.deepEqual(map.pins, []);
    map.previewObject('order', '12', null);
    link.dataset.lon = '41';
    map.replaceObjects(pane);
    assert.deepEqual(map.pins, [{ point: [41, 57], element: link }]);
});

test('Без доступа к складам карта работает без слоя и меток', () => {
    const settings = objectMap({ querySelectorAll: () => [] }, {}, (_, options) => options, {});
    assert.deepEqual(settings.pins, []);
    assert.equal(settings.focusObject('warehouse', '4'), false);
});

test('Перелёт в Canvas поднимается выше при дальней цели и заканчивается на уровне номеров домов', () => {
    function flight(start, distance) {
        const steps = [];
        animateFlight({
            getCenter: () => [0, 0], cancelAnimations() {},
            getZoom: () => start, getMaxZoom: () => 24, getResolution: () => 2 ** (16 - start),
            getZoomForResolution: span => 16 - Math.log2(span), animate: (...options) => steps.push(options),
        }, [distance, 0], [800, 600], 3, houseNumberZoom + 2);
        return steps;
    }
    const [[move], [up, down]] = flight(24, 100000);
    assert.deepEqual(move.center, [100000, 0]);
    assert.ok(up.zoom < flight(24, 100)[1][0].zoom);
    assert.equal(down.zoom, houseNumberZoom + 2);
    assert.equal(up.duration + down.duration, move.duration);
    assert.equal(move.easing(0), 0);
    assert.equal(move.easing(1), 1);
    assert.ok(move.easing(0.5) > 0 && move.easing(0.5) < 1);
    assert.equal(flight(3, 100000)[1][0].duration, 0);
    assert.equal(flight(24, 0)[1][0].zoom, houseNumberZoom + 2);
});

test('Булавка учитывает положение карты и масштаб рабочей области Pro', () => {
    const canvas = {
        clientWidth: 800, clientHeight: 600,
        getBoundingClientRect: () => ({ left: 140, top: 70, width: 1000, height: 750 }),
    };
    const map = { pointAt(x, y) {
        assert.equal(x, 400);
        assert.equal(y, 300);
        return [39.12345678, 57.7654321];
    } };
    assert.equal(placementPoint(canvas, map, 110, 150), null);
    assert.equal(placementPoint(canvas, map, 700, 820), null);
    assert.equal(placementPoint(canvas, { pointAt: () => null }, 640, 445), null);
    const field = () => ({ value: '', dispatchEvent() {} });
    const elements = { address: { value: 'Старый адрес' }, latitude: field(), longitude: field() };
    setCoordinates({ elements }, placementPoint(canvas, map, 640, 445));
    assert.equal(elements.latitude.value, '57.765432');
    assert.equal(elements.longitude.value, '39.123457');
    assert.equal(elements.address.value, 'Старый адрес');
    setCoordinates({ elements }, null);
    assert.equal(elements.latitude.value, '');
    assert.equal(elements.longitude.value, '');
});

test('Адреса дома под булавкой имеют приоритет, соседние дома помечаются расстоянием', () => {
    const item = { key: 'a', label: 'Дом 1' };
    const nearby = [{ distance: 23, addresses: [{ key: 'b' }] }];
    assert.deepEqual(addressChoices({ inside: [{ addresses: [item, item] }], nearby }), [item]);
    assert.deepEqual(addressChoices({ inside: [], nearby }), [{ key: 'b', distance: 23 }]);
});

test('Изменение здания сразу меняет точку, уточнение помещения её сохраняет', () => {
    const building = { key: 'a', point: [39.89, 57.626] };
    assert.deepEqual(addressPosition('b', building), building.point);
    assert.equal(addressPosition('a', building), undefined);
    assert.equal(addressPosition('b', { key: 'a' }), null);
    assert.deepEqual(addressPosition('a', building, [40, 58]), [40, 58]);
    assert.equal(addressText('Дом 1', 'office', ''), 'Дом 1');
    assert.equal(addressText('Дом 1', 'office', '2А'), 'Дом 1, офис 2А');
    assert.equal(addressText('Дом 1', 'apartment', '7'), 'Дом 1, кв. 7');
});

test('Предварительная метка скрывает прежнюю до отмены редактирования', t => {
    globalThis.document = { createElement: () => ({ dataset: {} }) };
    t.after(() => { delete globalThis.document; });
    const saved = { dataset: { lon: '39', lat: '57', warehouseId: '4', pinType: 'warehouse' } };
    const layer = { value: 'warehouse', checked: false };
    const pane = { querySelectorAll: key => key === '[data-warehouse-layer]' ? [layer] : [],
        querySelector: () => ({ content: { querySelectorAll: () => [saved] } }) };
    const map = objectMap(pane, {}, (_, options) => ({
        ...options, setPins(pins) { this.pins = pins; }, flyTo(point, zoom) { this.target = point; this.zoom = zoom; },
    }), {});
    map.previewObject('warehouse', '4', [40, 56], 'Новый');
    assert.equal(layer.checked, true);
    assert.equal(map.pins.length, 1);
    assert.equal(map.pins[0].element.textContent, '4');
    assert.match(map.pins[0].element.title, /не сохранено/);
    map.focusObject('warehouse', '4');
    assert.deepEqual(map.target, [40, 56]);
    map.previewObject('warehouse', '4', null, 'Здание без точки');
    assert.deepEqual(map.pins, []);
    assert.equal(map.focusObject('warehouse', '4'), false);
    map.previewObject('warehouse', '4', null);
    assert.equal(map.pins[0].element, saved);
});

test('У склада и сотрудника с одинаковым номером независимые слои и черновики', t => {
    globalThis.document = { createElement: () => ({ dataset: {} }) };
    t.after(() => { delete globalThis.document; });
    const controls = {};
    for (const kind of ['warehouse', 'employee']) {
        const pinType = kind === 'employee' ? 'engineer' : 'warehouse';
        const link = { dataset: { pinType, [kind + 'Id']: '5', lon: '39', lat: '57' } };
        controls['[data-' + kind + '-pins]'] = { content: { querySelectorAll: () => [link] } };
        controls['[data-' + kind + '-layer]'] = { value: pinType, checked: true };
    }
    const pane = { querySelector: key => controls[key], querySelectorAll: key => controls[key] ? [controls[key]] : [] };
    const map = objectMap(pane, {}, (_, options) => ({
        ...options, setPins(pins) { this.pins = pins; }, flyTo(point, zoom) { this.target = point; this.zoom = zoom; },
    }), {});
    assert.equal(map.pins.length, 2);
    map.previewObject('warehouse', '5', [40, 58], 'Склад');
    map.previewObject('employee', '5', [41, 59], 'Сотрудник', 'engineer');
    map.replaceObjects(pane);
    assert.deepEqual(map.pins.map(pin => pin.point), [[40, 58], [41, 59]]);
    const layer = controls['[data-employee-layer]'];
    layer.checked = false;
    layer.onchange();
    assert.deepEqual(map.pins.map(pin => pin.point), [[40, 58]]);
    assert.equal(map.focusObject('employee', '5'), true);
    assert.deepEqual(map.target, [41, 59]);
    assert.equal(map.zoom, houseNumberZoom);
    assert.equal(layer.checked, true);
    map.previewObject('employee', '5', null);
    assert.deepEqual(map.pins.map(pin => pin.point), [[40, 58], [39, 57]]);
});

test('Три фильтра сотрудников работают независимо при перелёте, обновлении и смене типа', t => {
    globalThis.document = { createElement: () => ({ dataset: {} }) };
    t.after(() => { delete globalThis.document; });
    const types = ['courier', 'electrician', 'engineer'];
    const links = types.map((pinType, i) => ({ dataset: { pinType, employeeId: String(i + 1), lon: '39', lat: '57' } }));
    const filters = types.map(value => ({ value, checked: true }));
    const pane = {
        querySelectorAll: key => key === '[data-employee-layer]' ? filters : [],
        querySelector: () => ({ content: { querySelectorAll: () => links } }),
    };
    const map = objectMap(pane, {}, (_, options) => ({
        ...options, setPins(pins) { this.pins = pins; }, flyTo() {},
    }), {});
    const visible = () => map.pins.map(pin => pin.element.dataset.pinType);
    assert.deepEqual(visible(), types);
    filters[0].checked = filters[2].checked = false;
    filters[0].onchange();
    assert.deepEqual(visible(), ['electrician']);
    map.focusObject('employee', '3');
    assert.deepEqual(visible(), ['electrician', 'engineer']);
    assert.equal(filters[0].checked, false);
    map.previewObject('employee', '2', [40, 58], 'Имя', 'courier');
    assert.deepEqual(visible(), ['courier', 'engineer', 'courier']);
    assert.equal(map.pins.at(-1).element.textContent, '2');
    map.previewObject('employee', '2', null);
    links[1].dataset.pinType = 'engineer';
    filters[0].checked = false;
    map.replaceObjects(pane);
    assert.deepEqual(visible(), ['engineer', 'engineer']);
});

test('Архив заказов включается отдельно от активных выездов', () => {
    const active = { value: 'order', checked: true };
    const history = { value: 'order-history', checked: false };
    const links = [active, history].map((layer, i) => ({
        dataset: { pinType: layer.value, orderId: String(i), lon: '39', lat: '57' },
    }));
    const pane = {
        querySelectorAll: key => key === '[data-order-layer]' ? [active, history] : [],
        querySelector: () => ({ content: { querySelectorAll: () => links } }),
    };
    const map = objectMap(pane, {}, (_, options) => ({
        ...options, setPins(pins) { this.pins = pins; }, flyTo() {},
    }), {});
    assert.deepEqual(map.pins.map(pin => pin.element), [links[0]]);
    map.focusObject('order', '1');
    assert.equal(history.checked, true);
    assert.equal(map.pins.length, 2);
    history.checked = false;
    history.onchange();
    assert.equal(map.pins.length, 1);
});
