import { bindOrder, bindHub, bindTree } from './panel-forms';
import { bindTableSort } from './table-sort';
import { renderServiceIcons } from './service-icons';
import { bindAddressField } from './address-editor';
import { placementPoint, setCoordinates } from './map-placement';
import { objectMap } from './object-map';

async function loadMap(root, settings) {
    const container = root.querySelector('[data-pro-map]');
    const { mountAddressMap } = await import('./address-map/index');
    if (!root.isConnected) return;
    return objectMap(root, container, mountAddressMap, {
        theme: 'dominion', attributionControl: false, ...container.dataset, ...settings,
    });
}

function bindMap(main, path, state, message, save) {
    let map;
    const layers = main.querySelector('.map-layers');
    if (layers) {
        const menu = document.createElement('details');
        const summary = document.createElement('summary');
        summary.textContent = 'Слои';
        menu.className = 'layer-menu';
        layers.replaceWith(menu);
        menu.append(summary, layers);
        const inputs = [...layers.querySelectorAll('input')];
        for (const input of inputs) {
            if (Array.isArray(state.layers)) input.checked = state.layers.includes(input.value);
        }
        layers.addEventListener('change', () => {
            state.layers = inputs.filter(input => input.checked).map(input => input.value);
            save();
        });
    }
    const params = new URL(path, location.origin).searchParams;
    const focus = ['warehouse', 'employee', 'order'].find(kind => params.has(kind));
    const restoreView = state.view;
    loadMap(main, {
        view: state.view,
        onEvent({ type, value }) {
            if (type !== 'view' || !main.isConnected) return;
            state.view = { center: value.center, zoom: value.zoom };
            save();
        },
    }).then(result => {
        map = result;
        if (map && focus && !restoreView && !map.focusObject(focus, params.get(focus))) {
            message('Точка не найдена на карте.');
        }
    }).catch(() => message('Не удалось загрузить карту.'));
    return () => map?.destroy();
}

// Карточка с несохранёнными полями остаётся под полноэкранным выбором точки.
function bindLocation(form, message) {
    const root = form.querySelector('[data-address-field]');
    if (!root) return;
    const editor = bindAddressField(root, ({ point }) => {
        if (point !== undefined) setCoordinates(form, point);
    });
    if (!editor) return;
    form.addEventListener('submit', event => {
        if (!editor.hasBuilding()) {
            event.preventDefault();
            editor.open();
        }
    });
    const details = form.querySelector('.warehouse-coordinates');
    for (const input of details.querySelectorAll('input')) input.oninvalid = () => { details.open = true; };
    const pin = form.querySelector('.warehouse-placement button');
    let dialog;
    if (pin) {
        pin.nextElementSibling.textContent = 'Выбрать точку на карте';
        pin.onclick = async () => {
            dialog = document.querySelector('#pick-location').content.firstElementChild.cloneNode(true);
            form.after(dialog);
            dialog.querySelector('button').onclick = () => dialog.close();
            let map;
            dialog.onclose = () => { map?.destroy(); dialog.remove(); };
            dialog.showModal();
            try {
                map = await loadMap(dialog);
                if (!map) return;
                const { longitude, latitude } = form.elements;
                if (longitude.value && latitude.value) map.show({ center: [longitude.valueAsNumber, latitude.valueAsNumber], zoom: 15 });
                const canvas = dialog.querySelector('.am-canvas');
                canvas.addEventListener('click', event => {
                    if (event.target.closest('.maplibregl-ctrl, .am-canvas-controls')) return;
                    event.stopPropagation();
                    const point = placementPoint(canvas, map, event.clientX, event.clientY);
                    if (!point) return;
                    dialog.close();
                    editor.open(point);
                }, true);
            } catch {
                dialog.close();
                message('Не удалось открыть карту.');
            }
        };
    }
    return () => { dialog?.close(); editor.destroy(); };
}

export function bindMobilePanel(main, path, saved, message, save) {
    if (main.querySelector('[data-pro-map]')) return bindMap(main, path, saved, message, save);
    const route = main.dataset.route ?? '';
    if (!route || route === 'pro.app' || main.querySelector('.filters')) return;
    renderServiceIcons(main);
    if (route === 'pro.catalog.index') bindTree(main);
    if (route.startsWith('pro.hub-models.')) bindHub(main, 'hub-model');
    if (route.startsWith('pro.hubs.')) bindHub(main, 'hub');
    if (main.querySelector('[data-marketplaces]')) {
        import('./marketplaces').then(({ bindMarketplaces }) => {
            if (main.isConnected) bindMarketplaces(main);
        }).catch(() => message('Не удалось загрузить маркетплейсы.'));
    }
    if (main.querySelector('#model-save')) {
        import('./model').then(({ bindModel }) => { if (main.isConnected) bindModel(main); });
    }
    bindOrder(main.querySelector('[data-order-form]'));
    const sort = saved.sort;
    bindTableSort(main, sort && { cellIndex: sort.column, getAttribute: () => sort.direction });
    for (const table of main.querySelectorAll('table:not(.purchase-units table, table table)')) {
        const wrapper = document.createElement('div');
        wrapper.className = 'mobile-table';
        table.replaceWith(wrapper);
        wrapper.append(table);
        wrapper.scrollLeft = saved.x ?? 0;
    }
    const form = main.querySelector('[data-warehouse-form],[data-employee-form],[data-order-form]');
    if (form) return bindLocation(form, message);
}
