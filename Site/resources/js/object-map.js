import { houseNumberZoom } from './address-map/style.js';

function layerPins(root, kind) {
    const links = root.querySelector('[data-' + kind + '-pins]')?.content.querySelectorAll('a') ?? [];
    return [...links].map(element => ({
        point: [Number(element.dataset.lon), Number(element.dataset.lat)], element,
    }));
}

export function objectMap(pane, container, mount, settings) {
    const layers = new Map();
    for (const kind of ['warehouse', 'employee', 'order']) {
        const toggles = new Map();
        for (const toggle of pane.querySelectorAll('[data-' + kind + '-layer]')) {
            toggles.set(toggle.value, toggle);
            toggle.onchange = redraw;
        }
        if (toggles.size) layers.set(kind, { toggles, pins: layerPins(pane, kind), idKey: kind + 'Id' });
    }

    function visiblePins() {
        const result = [];
        for (const { toggles, pins, idKey, draft } of layers.values()) {
            for (const pin of pins) {
                const data = pin.element.dataset;
                if (draft && data[idKey] === draft.id) continue;
                if (toggles.get(data.pinType)?.checked) result.push(pin);
            }
            // До выбора типа у нового сотрудника показываем нейтральную булавку.
            if (draft?.point && (!draft.type || toggles.get(draft.type)?.checked)) result.push(draft);
        }
        return result;
    }

    const map = mount(container, { ...settings, mode: 'map', pins: visiblePins() });
    function redraw() {
        map.setPins(visiblePins());
    }
    map.replaceObjects = root => {
        for (const [kind, layer] of layers) layer.pins = layerPins(root, kind);
        redraw();
    };
    map.focusObject = (kind, id) => {
        const layer = layers.get(kind);
        if (!layer) return false;
        const { toggles, pins, idKey, draft } = layer;
        const pin = draft?.id === id ? draft : pins.find(({ element }) => element.dataset[idKey] === id);
        if (!pin?.point) return false;
        const toggle = toggles.get(pin.element.dataset.pinType);
        if (toggle && !toggle.checked) {
            toggle.checked = true;
            redraw();
        }
        map.flyTo(pin.point, houseNumberZoom);
        return true;
    };
    map.previewObject = (kind, id, point, title, employeeType) => {
        const layer = layers.get(kind);
        if (!layer) return;
        if (point) {
            const type = kind === 'employee' ? employeeType : kind;
            const element = document.createElement('span');
            element.className = 'object-pin object-preview';
            element.dataset.pinType = type || 'pending';
            element.textContent = id || '+';
            const fallback = { employee: 'Сотрудник', warehouse: 'Склад', order: 'Заказ' };
            element.title = (title || fallback[kind]) + ' · не сохранено';
            layer.draft = { id, point, element, type };
            const toggle = layer.toggles.get(type);
            if (toggle) toggle.checked = true;
        } else {
            // До отмены правок прежняя метка скрыта, если выбрано здание без координат.
            layer.draft = title === undefined ? null : { id };
        }
        redraw();
    };
    return map;
}
