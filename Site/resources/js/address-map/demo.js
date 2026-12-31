import { createDockview, themeAbyss } from 'dockview';
import 'dockview/dist/styles/dockview.css';
import { mountAddressMap } from './index';
import './demo.css';

const root = document.querySelector('#map-workspace');
const output = document.querySelector('#map-pick-result');
const labels = { survey: 'Обзор области', pick: 'Выбор дома' };
const layoutKey = 'lapa.dev.address-map.layout';
const point = { type: 'Feature', properties: {}, geometry: { type: 'Point', coordinates: [39.89, 57.626] } };
const area = { type: 'Feature', properties: {}, geometry: { type: 'Polygon', coordinates: [
    [[40.88, 57.756], [40.949, 57.756], [40.949, 57.788], [40.88, 57.788], [40.88, 57.756]],
] } };

function layer(id, label, geometry, style) {
    return {
        id, label, data: geometry, styles: [style],
        onClick() {
            output.value = label;
        },
    };
}

const dock = createDockview(root, {
    theme: { ...themeAbyss, gap: 8 },
    createComponent({ id }) {
        const element = document.createElement('section');
        element.className = 'am-demo-panel';
        let mounted;
        return {
            element,
            init() {
                if (!Object.hasOwn(labels, id)) return;
                const pick = id === 'pick';
                mounted = mountAddressMap(element, {
                    mode: pick ? 'select' : 'overview',
                    view: pick ? { center: [39.89, 57.626], zoom: 15 } : { center: [40.926, 57.768], zoom: 13 },
                    layers: [pick
                        ? layer('demo', 'Тестовая точка', point, { type: 'circle', paint: {
                            'circle-color': '#2d6575', 'circle-radius': 8, 'circle-stroke-width': 2, 'circle-stroke-color': '#fff',
                        } })
                        : layer('demo', 'Тестовая территория', area, { type: 'fill', paint: {
                            'fill-color': '#4a9c83', 'fill-opacity': 0.19, 'fill-outline-color': '#1a6350',
                        } })],
                    onEvent({ type, value }) {
                        if (type === 'address') output.value = value.label;
                    },
                });
            },
            layout() { mounted?.resize(); },
            dispose() { mounted?.destroy(); },
        };
    },
});

function open(id) {
    const active = dock.getPanel(id);
    if (active) {
        active.api.setActive();
        return;
    }
    const other = dock.panels[0];
    dock.addPanel({
        id, component: id, title: labels[id],
        position: other ? { referencePanel: other, direction: root.clientWidth >= 720 ? 'right' : 'below' } : undefined,
    });
}

try {
    const previous = localStorage.getItem(layoutKey);
    if (previous) dock.fromJSON(JSON.parse(previous));
} catch { /* Раскладка DEV будет создана заново. */ }
if (!dock.panels.length) {
    open('survey');
    open('pick');
}
for (const control of document.querySelectorAll('[data-open-map]')) {
    control.addEventListener('click', () => open(control.dataset.openMap));
}
dock.onDidLayoutChange(() => {
    try { localStorage.setItem(layoutKey, JSON.stringify(dock.toJSON())); }
    catch { /* Сохранение зависит от настроек браузера. */ }
});
window.addEventListener('pagehide', event => { if (!event.persisted) dock.dispose(); }, { once: true });
