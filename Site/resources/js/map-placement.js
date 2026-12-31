import { bindAddressField } from './address-editor.js';
import { houseNumberZoom } from './address-map/style.js';

// Размеры DOM учитывают масштаб интерфейса Pro, а движок карты работает в локальных пикселях.
export function placementPoint(canvas, map, clientX, clientY) {
    const rect = canvas.getBoundingClientRect();
    const x = clientX - rect.left;
    const y = clientY - rect.top;
    if (x < 0 || y < 0 || x >= rect.width || y >= rect.height) return null;
    const point = map.pointAt(x * canvas.clientWidth / rect.width, y * canvas.clientHeight / rect.height);
    if (!point || !point.every(Number.isFinite) || Math.abs(point[1]) > 85.051128) return null;
    return point;
}

export function setCoordinates(form, point) {
    const { longitude, latitude } = form.elements;
    longitude.value = point ? point[0].toFixed(6) : '';
    latitude.value = point ? point[1].toFixed(6) : '';
    latitude.dispatchEvent(new Event('input', { bubbles: true }));
}

// Только одна карточка может ждать следующего щелчка по карте.
const activePlacements = new WeakMap();

export function bindMapPlacement(pane, kind, openMap, notify) {
    const form = pane.querySelector('[data-' + kind + '-form]');
    const root = form?.querySelector('[data-address-field]');
    if (!root?.querySelector('[data-address-open]')) return;
    const pin = form.querySelector('[data-place-' + kind + ']');
    const { latitude, longitude, title } = form.elements;
    const coordinates = form.querySelector('.warehouse-coordinates');
    const id = form.dataset[kind + 'Form'];
    const lifetime = new AbortController();
    const { signal } = lifetime;
    let preview, placement, drag, ghost, draft;
    let dragged = false;

    function attach(map) {
        if (!map || signal.aborted) return;
        preview = map;
        if (draft === undefined) return;
        map.previewObject(kind, id, draft, title?.value ?? 'Заказ', form.elements.type?.value);
    }

    form.elements.type?.addEventListener('change', () => attach(preview), { signal });

    async function move(point, fromMap) {
        draft = point;
        if (!point && latitude.required) {
            coordinates.open = true;
            notify('Укажите точку здания на карте или введите координаты.', true);
        }
        if (!pin || (!latitude.required && (!point || !preview))) return attach(preview);
        const target = await openMap();
        if (signal.aborted || !target || draft !== point) return;
        attach(target.map);
        if (point && !fromMap) target.map.flyTo(point, houseNumberZoom);
    }

    const editor = bindAddressField(root, ({ point, fromMap }) => {
        if (point === undefined) return;
        setCoordinates(form, point);
        move(point, fromMap);
    });
    for (const field of [longitude, latitude]) {
        field.addEventListener('change', () => {
            if (!longitude.value || !latitude.value) {
                if (!latitude.required) move(null, false);
            } else if (longitude.validity.valid && latitude.validity.valid) {
                move([longitude.valueAsNumber, latitude.valueAsNumber], false);
            }
        }, { signal });
        field.addEventListener('invalid', () => { coordinates.open = true; }, { signal });
    }
    form.addEventListener('submit', event => {
        if (!editor.hasBuilding()) {
            event.preventDefault();
            editor.open();
        }
    }, { signal });

    function destroy() {
        lifetime.abort();
        cancel();
        editor.destroy();
        preview?.previewObject(kind, id, null);
    }

    function cancel() {
        placement?.abort();
        placement = null;
        ghost?.remove();
        ghost = drag = null;
        pin?.setAttribute('aria-pressed', 'false');
    }

    if (!pin) return { attach, destroy };

    function place(target, x, y) {
        const point = placementPoint(target.canvas, target.map, x, y);
        if (!point) return notify('Дождитесь загрузки карты и выберите точку.', true);
        cancel();
        editor.open(point);
    }

    async function start() {
        const current = placement = new AbortController();
        pin.setAttribute('aria-pressed', 'true');
        const target = await openMap();
        if (current.signal.aborted) return;
        if (!target) return cancel();
        const { canvas } = target;
        activePlacements.get(canvas)?.();
        activePlacements.set(canvas, cancel);
        current.signal.addEventListener('abort', () => activePlacements.delete(canvas));
        canvas.classList.add('warehouse-placing');
        current.signal.addEventListener('abort', () => canvas.classList.remove('warehouse-placing'));
        canvas.addEventListener('click', event => {
            if (event.target.closest('.maplibregl-ctrl, .am-canvas-controls')) return;
            event.preventDefault();
            event.stopPropagation();
            place(target, event.clientX, event.clientY);
        }, { signal: current.signal, capture: true });
        return target;
    }

    pin.onpointerdown = event => {
        if (event.button !== 0 || !event.isPrimary) return;
        dragged = false;
        drag = { x: event.clientX, y: event.clientY, id: event.pointerId };
        pin.setPointerCapture(event.pointerId);
    };
    pin.onpointermove = event => {
        if (event.pointerId !== drag?.id) return;
        if (!ghost) {
            if (Math.hypot(event.clientX - drag.x, event.clientY - drag.y) < 5) return;
            dragged = true;
            placement?.abort();
            drag.target = start();
            ghost = document.createElement('div');
            ghost.className = 'warehouse-drag-pin';
            ghost.append(pin.querySelector('svg').cloneNode(true));
            document.body.append(ghost);
        }
        ghost.style.left = event.clientX + 'px';
        ghost.style.top = event.clientY + 'px';
    };
    pin.onpointerup = async event => {
        if (event.pointerId !== drag?.id) return;
        const pending = drag.target;
        drag = null;
        ghost?.remove();
        ghost = null;
        if (!pending) return;
        const target = await pending;
        if (!target || !placement) return;
        const hit = document.elementFromPoint(event.clientX, event.clientY);
        if (target.canvas.contains(hit) && !hit.closest('.maplibregl-ctrl, .am-canvas-controls')) {
            place(target, event.clientX, event.clientY);
        } else cancel();
    };
    pin.onpointercancel = cancel;
    pin.onclick = event => {
        if (dragged && event.detail) return;
        if (placement) cancel();
        else start();
    };
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape') cancel();
    }, { signal });
    return { attach, destroy };
}
