import { AttributionControl, GPUInitializationError, Map as LibreMap, Marker, MercatorCoordinate, NavigationControl, setWorkerUrl } from 'maplibre-gl';
import { createElement as createIcon, Maximize } from 'lucide';
import mapWorker from 'maplibre-gl/dist/maplibre-gl-worker.mjs?worker&url';
import 'maplibre-gl/dist/maplibre-gl.css';
import './map.css';
import { installRegionNavigation } from './regions';
import { empty, houseNumberZoom, interactiveBuildings, layerAnchors, mapStyle, russiaView } from './style';
import { openRelease } from './tiles';
import { readCurrent, readJson } from './json';

const reasons = { contour: 'Контур здания', point: 'Адресная точка', text: 'Положение дома неизвестно',
    ambiguous: 'Несколько объектов', none: 'Адрес не найден' };
const sources = { gar: 'Государственный адресный реестр', osm: 'OpenStreetMap' };
const coordinate = ({ lng, lat }) => [((lng + 180) % 360 + 360) % 360 - 180, lat];
const [west, south, east, north] = russiaView.bounds;
const overviewTopLeft = MercatorCoordinate.fromLngLat([west, north]);
const overviewBottomRight = MercatorCoordinate.fromLngLat([east, south]);
const overviewCenterX = (overviewTopLeft.x + overviewBottomRight.x) / 2;
const mercatorTileSize = 512;
setWorkerUrl(mapWorker);

function node(tag, className, value) {
    const element = document.createElement(tag);
    if (className) element.className = className;
    if (value) element.textContent = value;
    return element;
}

function button(text, className = '') {
    const result = node('button', className, text);
    result.type = 'button';
    return result;
}

function overviewControl(reset, signal) {
    const group = node('div', 'maplibregl-ctrl maplibregl-ctrl-group');
    const control = button('', 'am-fit-overview');
    control.title = 'Вся Россия';
    control.setAttribute('aria-label', control.title);
    control.append(createIcon(Maximize, { 'aria-hidden': 'true' }));
    control.addEventListener('click', reset, { signal });
    group.append(control);
    return { onAdd: () => group, onRemove: () => group.remove() };
}

function frameAxis(value, start, end, halfViewport) {
    if (end - start <= 2 * halfViewport) return (start + end) / 2;
    return Math.max(start + halfViewport, Math.min(end - halfViewport, value));
}

function layout(root, options) {
    const widget = node('section', 'address-map');
    const canvas = node('div', 'am-canvas');
    const mapMessage = node('p', 'am-map-message', 'Загрузка карты…');
    mapMessage.setAttribute('role', 'status');
    const mapArea = node('div', 'am-map');
    mapArea.append(canvas, mapMessage);
    if (options.mode === 'map') {
        widget.classList.add('address-map--map');
        widget.append(mapArea);
        root.replaceChildren(widget);
        return { widget, canvas, mapMessage };
    }

    const form = node('form', 'am-bar');
    const search = node('input', 'am-query');
    search.type = 'search';
    search.placeholder = 'Город, улица, дом';
    search.setAttribute('aria-label', 'Адрес до дома');
    search.autocomplete = 'off';
    search.maxLength = 200;
    search.hidden = options.mode === 'display' || options.search === false;
    const submit = button('Найти', 'am-primary');
    submit.type = 'submit';
    submit.hidden = search.hidden;
    const overview = button('Вся Россия', 'am-overview');
    overview.hidden = options.overview === false;
    form.append(search, submit, overview);
    const content = node('div', 'am-content');
    const panel = node('aside', 'am-panel');
    const heading = node('summary', 'am-sheet-title', 'Адреса');
    const sheet = node('details', 'am-sheet');
    sheet.open = true;
    const status = node('p', 'am-status');
    status.setAttribute('role', 'status');
    const results = node('div', 'am-results');
    const card = node('div', 'am-card');
    card.hidden = true;
    const layers = node('div', 'am-layers');
    layers.hidden = !options.layers?.length;
    sheet.append(heading, status, results, card, layers);
    panel.append(sheet);
    content.append(mapArea, panel);
    widget.append(form, content);
    root.replaceChildren(widget);
    return { widget, form, search, overview, mapMessage, canvas, status, results, card, sheet, layers };
}

export function mountAddressMap(root, options = {}) {
    const mapOnly = options.mode === 'map';
    const ui = layout(root, options);
    const lifetime = new AbortController();
    const extra = new Map();
    let map;
    let canvasMap;
    let canvasStarting = false;
    let pins = options.pins ?? [];
    let markers = [];

    function setPins(next) {
        pins = next;
        for (const marker of markers) marker.remove();
        markers = [];
        if (canvasMap) canvasMap.setPins(pins);
        else if (mapLoaded) {
            markers = pins.map(({ point, element }) =>
                new Marker({ element, anchor: 'bottom' }).setLngLat(point).addTo(map));
        }
    }
    let release;
    let selection;
    let suggestRequest;
    let detailRequest;
    let debounce;
    let mapLoaded = false;
    let ready;
    let releaseRequest;
    let overviewCamera;
    let pendingView = options.view ?? russiaView;
    let destination;
    const emit = (type, value) => options.onEvent?.({ type, value });

    for (const layer of options.layers ?? []) {
        if (!/^[a-zA-Z0-9_-]+$/.test(layer.id) || extra.has(layer.id)) {
            throw new TypeError('Имя слоя должно быть уникальным в пределах карты');
        }
        const label = node('label', 'am-layer');
        const input = node('input');
        input.type = 'checkbox';
        input.checked = layer.visible !== false;
        label.append(input, document.createTextNode(layer.label ?? layer.id));
        ui.layers?.append(label);
        const state = { layer, input, visible: input.checked, data: layer.data ?? empty, ids: [] };
        extra.set(layer.id, state);
        input.addEventListener('change', () => setLayerVisibility(layer.id, input.checked), { signal: lifetime.signal });
    }

    const observer = new ResizeObserver(() => {
        if (!map && !canvasMap) startMap();
        else {
            resizeMap();
            startFlight();
        }
    });
    observer.observe(ui.canvas);
    connect(options.version);

    function connect(version) {
        releaseRequest?.abort();
        const controller = new AbortController();
        releaseRequest = controller;
        const base = new URL(options.base ?? '/address-map/', location.href);
        const initial = version ? Promise.resolve(version)
            : readCurrent(base).then(current => current.version);
        ready = initial.then(value => {
            if (!/^[a-z0-9][a-z0-9-]{0,47}$/.test(value)) throw new Error('Выпуск не выбран.');
            return value;
        });
        ready.then(value => openRelease(base, value, controller.signal)).then(value => {
            if (controller.signal.aborted) {
                value.close();
                return;
            }
            release = value;
            if (!mapOnly && value.manifest.scope === 'pilot' && !ui.search.value) {
                ui.status.textContent = 'Поиск по Ярославской и Костромской областям.';
            }
            startMap();
        }).catch(error => {
            if (!controller.signal.aborted) {
                mapError(error, mapOnly ? 'Карта недоступна.' : 'Карта недоступна. Адрес можно искать текстом.');
            }
        });
        ready.catch(error => {
            if (!controller.signal.aborted && !mapOnly) showError(error, 'Выпуск карты недоступен.');
        });
    }

    function renew() {
        pendingView = viewport();
        if (Array.isArray(pendingView.bounds?.[0])) pendingView.bounds = pendingView.bounds.flat();
        for (const state of extra.values()) {
            state.controller?.abort();
            state.ids.length = 0;
        }
        map?.remove();
        canvasMap?.destroy();
        canvasMap = undefined;
        map = undefined;
        mapLoaded = false;
        release?.close();
        release = undefined;
        ui.mapMessage.textContent = 'Загрузка карты…';
        ui.mapMessage.hidden = false;
        observer.observe(ui.canvas);
        connect();
        if (ui.search.value) find();
        else if (options.address) focusAddress(options.address);
    }

    function mapError(error, text) {
        ui.mapMessage.textContent = text;
        ui.mapMessage.hidden = false;
        emit('error', { source: 'map', error });
    }

    function showError(error, text) {
        ui.status.textContent = text ?? (error.status === 409
            ? 'Выпуск устарел. Откройте актуальную карту.' : 'Поиск недоступен. Повторите запрос.');
        if (error.status === 409 && !options.version) {
            const retry = button('Обновить карту');
            retry.addEventListener('click', renew, { once: true });
            ui.status.append(' ', retry);
        }
        emit('error', { source: 'search', error });
    }

    function startMap() {
        if (!release || map || canvasMap || canvasStarting || lifetime.signal.aborted
            || !ui.canvas.clientWidth || !ui.canvas.clientHeight) return;
        const style = mapStyle(release, {
            theme: options.theme, selection: !mapOnly, regionBoundaries: options.regionBoundaries,
            regionAreas: options.regionAreas,
            countryOutline: options.countryOutline,
            regionalOverview: options.regionalOverview
                ? `pmtiles://${new URL(options.regionalOverview, location.href).href}` : undefined,
        });
        try {
            map = new LibreMap({
                container: ui.canvas, style,
                center: [41, 58], zoom: 5, maxZoom: mapOnly ? 22 : 20, minZoom: mapOnly ? 0 : 1,
                trackResize: !mapOnly,
                dragRotate: false, pitchWithRotate: false,
                touchPitch: false, attributionControl: false, locale: {
                    'NavigationControl.ZoomIn': 'Увеличить', 'NavigationControl.ZoomOut': 'Уменьшить',
                    'Map.Title': mapOnly ? 'Карта' : 'Адресная карта',
                },
            });
        } catch (error) {
            if ((mapOnly || options.allowPoint) && error instanceof GPUInitializationError) {
                startCanvasMap(style);
                return;
            }
            observer.disconnect();
            mapError(error, mapOnly ? 'Графика недоступна.' : 'Графика недоступна. Адрес можно искать текстом.');
            return;
        }
        map.addControl(new NavigationControl({ showCompass: false }), 'top-right');
        if (options.attributionControl !== false) {
            map.addControl(new AttributionControl({ compact: true }), 'bottom-right');
        }
        if (mapOnly) {
            map.touchZoomRotate.disableRotation();
            map.keyboard.disableRotation();
            updateOverviewLimit();
            map.setTransformConstrain(constrainOverview);
            const resetRegionHover = options.regionAreas ? installRegionNavigation(map) : undefined;
            map.addControl(overviewControl(() => {
                resetRegionHover?.();
                map.easeTo({ ...overviewCamera, duration: 600 });
            }, lifetime.signal), 'top-right');
            const syncNumbers = () => {
                ui.canvas.classList.toggle('am-house-numbers', map.getZoom() >= houseNumberZoom);
            };
            map.on('zoom', syncNumbers);
            syncNumbers();
            map.on('zoomend', () => {
                if (atOverview()) map.jumpTo(overviewCamera);
                else syncOverviewPadding();
            });
        }
        show(pendingView);
        map.on('error', ({ error }) => mapError(error, mapOnly ? 'Часть карты недоступна.'
            : 'Часть карты недоступна. Адресный поиск работает отдельно.'));
        map.on('load', () => {
            mapLoaded = true;
            if (ui.mapMessage.textContent === 'Загрузка карты…') ui.mapMessage.hidden = true;
            installLayers();
            setPins(pins);
            highlight();
            startFlight();
            for (const state of extra.values()) refreshLayer(state.layer.id);
            emit('ready', { version: release.version, map: true });
        });
        map.on('moveend', () => {
            emit('view', viewport());
            for (const state of extra.values()) refreshLayer(state.layer.id);
        });
        if (!mapOnly || extra.size) map.on('click', click);
    }

    async function startCanvasMap(style) {
        canvasStarting = true;
        try {
            const { mountCanvasMap } = await import('./canvas');
            lifetime.signal.throwIfAborted();
            const renderer = await mountCanvasMap(ui.canvas, release, style, {
                signal: lifetime.signal, onView: view => emit('view', view),
                onPoint: !mapOnly && options.allowPoint ? (point, zoom) => {
                    if (zoom < 13) show({ center: point, zoom: 15 });
                    else choosePoint(...point);
                } : null,
            });
            if (lifetime.signal.aborted) {
                renderer.destroy();
                return;
            }
            canvasMap = renderer;
            canvasMap.show(pendingView);
            setPins(pins);
            startFlight();
            ui.mapMessage.hidden = true;
            emit('ready', { version: release.version, map: true });
        } catch (error) {
            if (!lifetime.signal.aborted) {
                observer.disconnect();
                mapError(error, 'Не удалось отобразить карту.');
            }
        } finally {
            canvasStarting = false;
        }
    }

    function atOverview() {
        return overviewCamera && map.getZoom() <= map.getMinZoom(true) + 1e-6;
    }

    function updateOverviewLimit() {
        const extentWidth = overviewBottomRight.x - overviewTopLeft.x;
        const zoom = Math.max(Math.log2(ui.canvas.clientWidth / (mercatorTileSize * extentWidth)), -2);
        const halfHeight = ui.canvas.clientHeight / (2 * mercatorTileSize * 2 ** zoom);
        const bottomCenter = Math.max(0, overviewBottomRight.y - halfHeight);
        overviewCamera = {
            center: new MercatorCoordinate(overviewCenterX, bottomCenter).toLngLat(),
            zoom,
            padding: overviewPadding(zoom),
        };
        if (zoom !== map.getMinZoom()) map.setMinZoom(zoom);
    }

    function overviewPadding(zoom) {
        const worldSize = mercatorTileSize * 2 ** zoom;
        // Если центр обзора оказался бы севернее предела Web Mercator,
        // сдвигаем вид вниз отступом, сохраняя привязку к нижнему краю.
        return { top: Math.max(0, ui.canvas.clientHeight - 2 * worldSize * overviewBottomRight.y),
            right: 0, bottom: 0, left: 0 };
    }

    function syncOverviewPadding() {
        const padding = overviewPadding(map.getZoom());
        if (map.getPadding().top !== padding.top) map.setPadding(padding);
    }

    function constrainOverview(center, requestedZoom) {
        const zoom = Math.min(map.getMaxZoom(), Math.max(overviewCamera.zoom, requestedZoom));
        const worldSize = mercatorTileSize * 2 ** zoom;
        const { clientWidth: width, clientHeight: height } = ui.canvas;
        const point = MercatorCoordinate.fromLngLat(center);
        // Переводим долготу на ближайшую к центру обзора сторону меридиана.
        const x = point.x - Math.round(point.x - overviewCenterX);
        const halfHeight = height / (2 * worldSize);
        const bottomCenter = Math.max(0, overviewBottomRight.y - halfHeight);
        const topCenter = Math.min(overviewTopLeft.y + halfHeight, bottomCenter);
        return {
            center: new MercatorCoordinate(
                frameAxis(x, overviewTopLeft.x, overviewBottomRight.x, width / (2 * worldSize)),
                Math.max(topCenter, Math.min(bottomCenter, point.y)),
            ).toLngLat(),
            zoom,
        };
    }

    function resizeMap() {
        if (canvasMap) return canvasMap.resize();
        if (!map || !ui.canvas.clientWidth || !ui.canvas.clientHeight) return;
        const wasOverview = atOverview();
        map.resize();
        if (!mapOnly) return;
        updateOverviewLimit();
        if (wasOverview) map.jumpTo(overviewCamera);
        else syncOverviewPadding();
    }

    // Вкладка может ещё загружаться или ждать первого ненулевого размера.
    function flyTo(center, zoom) {
        destination = { center, zoom };
        // При открытии вкладки ResizeObserver сначала восстанавливает обзор.
        // Если размеры не изменились, стартуем после этого цикла отрисовки.
        requestAnimationFrame(() => requestAnimationFrame(startFlight));
    }

    function startFlight() {
        if (!destination || lifetime.signal.aborted || (!mapLoaded && !canvasMap)
            || !ui.canvas.clientWidth || !ui.canvas.clientHeight) return;
        const { center, zoom } = destination;
        destination = undefined;
        if (canvasMap) return canvasMap.flyTo(center, zoom);
        map.flyTo({
            center, zoom: zoom ?? map.getMaxZoom(), duration: 2300,
            padding: { top: 0, right: 0, bottom: 0, left: 0 },
        });
    }

    function pointAt(x, y) {
        if (canvasMap) return canvasMap.pointAt(x, y);
        return mapLoaded ? coordinate(map.unproject([x, y])) : null;
    }

    function viewport() {
        if (canvasMap) return canvasMap.view();
        return map ? { center: coordinate(map.getCenter()), zoom: map.getZoom(), bounds: map.getBounds().toArray() } : pendingView;
    }

    function show(view = russiaView) {
        pendingView = view;
        if (canvasMap) return canvasMap.show(view);
        if (!map) return;
        if (view === russiaView && overviewCamera) map.jumpTo(overviewCamera);
        else if (view.bounds) map.fitBounds(view.bounds, { padding: view.padding ?? 30, duration: 0, maxZoom: view.zoom ?? 19 });
        else if (view.center) map.jumpTo({ center: view.center, zoom: view.zoom ?? map.getZoom() });
    }

    async function request(operation, data, controller) {
        const version = await ready;
        controller.signal.throwIfAborted();
        return readJson(`${options.api ?? '/dev/address-map/'}${operation}`, {
            method: 'POST', signal: controller.signal,
            headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
            body: JSON.stringify({ ...data, version }),
        });
    }

    async function find(value = ui.search?.value) {
        if (mapOnly) return;
        clearTimeout(debounce);
        suggestRequest?.abort();
        detailRequest?.abort();
        ui.search.value = value;
        clearSelection();
        ui.results.replaceChildren();
        if (value.trim().length < 2) {
            ui.status.textContent = value.trim() ? 'Введите хотя бы два символа.' : '';
            return;
        }
        const controller = new AbortController();
        suggestRequest = controller;
        ui.sheet.open = true;
        ui.status.textContent = 'Поиск адресов…';
        try {
            const result = await request('suggest', { query: value.trim(), region: map && release?.region(coordinate(map.getCenter())) }, controller);
            controller.signal.throwIfAborted();
            showResults(result.items, 'Адреса не найдены. Уточните город, улицу или номер.');
        } catch (error) {
            if (!controller.signal.aborted) showError(error);
        }
    }

    function showResults(items, noResults = 'Для этой точки адрес не найден.') {
        ui.status.textContent = items.length ? '' : noResults;
        ui.results.hidden = false;
        ui.card.hidden = true;
        ui.results.replaceChildren();
        for (const item of items) {
            const option = button(item.label, 'am-result');
            option.append(node('small', '', [sources[item.source], item.distance ? `≈ ${item.distance} м` : ''].filter(Boolean).join(' · ')));
            option.addEventListener('click', () => focusAddress(item.key));
            ui.results.append(option);
        }
    }

    async function resolve(operation, data, render) {
        if (mapOnly) return;
        detailRequest?.abort();
        suggestRequest?.abort();
        clearTimeout(debounce);
        const controller = new AbortController();
        detailRequest = controller;
        ui.status.textContent = 'Запрашиваем адрес…';
        try {
            const result = await request(operation, data, controller);
            controller.signal.throwIfAborted();
            render(result);
        } catch (error) {
            if (!controller.signal.aborted) showError(error);
        }
    }

    function focusAddress(key) {
        return resolve('address', { key }, result => {
            present(result);
            if (result.precision === 'contour') {
                const [west, south, east, north] = result.bounds;
                show({ bounds: [west, south, east < west ? east + 360 : east, north], zoom: 18, padding: 48 });
            } else if (result.point) {
                show({ center: result.point, zoom: Math.max(map?.getZoom() ?? 0, 17) });
            }
        });
    }

    function present(value) {
        selection = value;
        highlight();
        ui.status.textContent = '';
        ui.card.hidden = false;
        ui.results.hidden = true;
        ui.sheet.open = true;
        const title = node('h3', '', value.label ?? 'Выбранная точка');
        const info = node('p', 'am-precision',
            [reasons[value.precision], sources[value.source]].filter(Boolean).join(' · '));
        const list = node('div', 'am-actions');
        if (options.mode === 'select' && value.precision !== 'ambiguous' &&
            (value.key || value.point && options.allowPoint)) {
            const confirm = button(value.key ? 'Подтвердить адрес' : 'Подтвердить точку', 'am-primary');
            confirm.addEventListener('click', () => emit(value.key ? 'address' : 'point', value));
            list.append(confirm);
        }
        if (value.label) {
            const copy = button('Скопировать адрес');
            copy.addEventListener('click', async () => {
                try {
                    await navigator.clipboard.writeText(value.label);
                    ui.status.textContent = 'Адрес скопирован.';
                } catch {
                    ui.status.textContent = 'Копирование недоступно. Выделите текст адреса.';
                }
            });
            list.append(copy);
        }
        if (options.mode !== 'display') {
            const back = button(ui.results.childElementCount ? 'К результатам' : 'Снять выбор');
            back.addEventListener('click', () => clearSelection());
            list.append(back);
        }
        ui.card.replaceChildren(title, info, list);
        emit('selection', value);
    }

    function highlight() {
        const source = map?.getSource('selection');
        if (!mapLoaded || !source) return;
        const number = selection?.parts?.number;
        const features = (selection?.features ?? []).map(feature => ({
            type: 'Feature', geometry: feature.geometry, properties: { number },
        }));
        if (selection?.point && !features.some(feature => feature.geometry.type === 'Point')) {
            features.push({ type: 'Feature', geometry: { type: 'Point', coordinates: selection.point },
                properties: { number, contour: selection.precision === 'contour' } });
        }
        source.setData({ type: 'FeatureCollection', features });
    }

    function clearSelection(cancel = false) {
        if (mapOnly) return;
        if (cancel === true) {
            clearTimeout(debounce);
            detailRequest?.abort();
            suggestRequest?.abort();
            ui.status.textContent = '';
        }
        selection = null;
        highlight();
        ui.card.hidden = true;
        ui.results.hidden = false;
        if (cancel === true) emit('cancel', null);
    }

    function click(event) {
        if (!mapLoaded) return;
        const extraIds = [...extra.values()].filter(state => state.visible && state.layer.onClick)
            .flatMap(state => state.ids);
        for (const hit of map.queryRenderedFeatures(event.point, { layers: extraIds })) {
            const state = [...extra.values()].find(item => item.ids.includes(hit.layer.id));
            try {
                if (state.layer.onClick(hit) !== false) {
                    emit('layer', { id: state.layer.id, feature: hit });
                    return;
                }
            } catch (error) {
                emit('error', { source: 'layer', id: state.layer.id, error });
            }
        }
        if (mapOnly || options.mode === 'display') return;
        if (map.getZoom() < 13) {
            show({ center: coordinate(event.lngLat), zoom: 15 });
            return;
        }
        const [lon, lat] = coordinate(event.lngLat);
        const building = map.queryRenderedFeatures(event.point, { layers: interactiveBuildings })[0]?.properties.key;
        if (building) {
            resolve('building', { key: building }, result => {
                if (result.addresses.length === 1) {
                    focusAddress(result.addresses[0].key);
                } else if (result.addresses.length > 1) {
                    showResults(result.addresses);
                } else {
                    choosePoint(lon, lat);
                }
            });
        } else {
            choosePoint(lon, lat);
        }
    }

    function choosePoint(lon, lat) {
        resolve('point', { lon, lat }, result => {
            const inside = result.inside.flatMap(hit => hit.addresses);
            const nearby = result.nearby.flatMap(hit => hit.addresses.map(address => ({ ...address, distance: hit.distance })));
            const unique = list => [...new Map(list.map(item => [item.key, item])).values()];
            if (inside.length) {
                showResults(unique(inside));
            } else if (nearby.length) {
                showResults(unique(nearby));
                ui.status.textContent = 'Адрес не подтверждён. Дома поблизости:';
                if (options.allowPoint) {
                    const select = button('Выбрать точку');
                    select.addEventListener('click', () => present({
                        point: result.point, version: result.version, precision: 'none',
                    }));
                    ui.results.append(select);
                }
            } else {
                ui.results.replaceChildren();
                present({ point: result.point, version: result.version, precision: 'none' });
            }
        });
    }

    function installLayers() {
        const ordered = [...extra.values()].sort((a, b) => (a.layer.order ?? 0) - (b.layer.order ?? 0));
        for (const state of ordered) {
            try {
                const { layer, visible, data, ids } = state;
                const source = `extra-${layer.id}`;
                map.addSource(source, { type: 'geojson', data });
                for (const [i, style] of layer.styles.entries()) {
                    const id = `${source}-${i}`;
                    const anchor = layerAnchors[style.type] ?? layerAnchors.symbol;
                    map.addLayer({ ...style, id, source, minzoom: style.minzoom ?? layer.minZoom,
                        maxzoom: style.maxzoom ?? layer.maxZoom,
                        layout: { ...style.layout, visibility: visible ? 'visible' : 'none' } },
                    map.getLayer(anchor) ? anchor : undefined);
                    ids.push(id);
                }
            } catch (error) {
                emit('error', { source: 'layer', id: state.layer.id, error });
            }
        }
    }

    function setLayerVisibility(id, visible) {
        const state = extra.get(id);
        if (!state) return;
        state.visible = state.input.checked = Boolean(visible);
        for (const key of state.ids) map.setLayoutProperty(key, 'visibility', visible ? 'visible' : 'none');
        if (visible) refreshLayer(id);
        else state.controller?.abort();
    }

    async function refreshLayer(id, data) {
        const state = extra.get(id);
        if (!state) return;
        state.controller?.abort();
        const controller = new AbortController();
        state.controller = controller;
        try {
            if (data) state.data = data;
            else if (mapLoaded && state.visible && state.layer.load) {
                const loaded = await state.layer.load(viewport(), controller.signal);
                controller.signal.throwIfAborted();
                state.data = loaded;
            }
            map?.getSource(`extra-${id}`)?.setData(state.data);
        } catch (error) {
            if (!controller.signal.aborted) emit('error', { source: 'layer', id, error });
        }
    }

    ui.form?.addEventListener('submit', event => { event.preventDefault(); find(); }, { signal: lifetime.signal });
    ui.search?.addEventListener('input', event => {
        if (event.isComposing) return;
        clearTimeout(debounce);
        suggestRequest?.abort();
        detailRequest?.abort();
        debounce = setTimeout(find, 240);
    }, { signal: lifetime.signal });
    ui.search?.addEventListener('keydown', event => {
        if (event.key === 'ArrowDown' && ui.results.firstElementChild) {
            event.preventDefault();
            ui.results.firstElementChild.focus();
        }
    }, { signal: lifetime.signal });
    ui.widget.addEventListener('keydown', event => {
        if (event.key === 'Escape' && options.mode !== 'display') clearSelection(true);
    }, { signal: lifetime.signal });
    ui.overview?.addEventListener('click', () => show(russiaView), { signal: lifetime.signal });
    if (options.address) focusAddress(options.address);
    return {
        get ready() { return ready; },
        show, flyTo, pointAt, find, focusAddress, clearSelection, refreshLayer, setLayerVisibility, setPins,
        resize: resizeMap, view: viewport,
        destroy() {
            if (lifetime.signal.aborted) return;
            lifetime.abort();
            releaseRequest?.abort();
            clearTimeout(debounce);
            suggestRequest?.abort();
            detailRequest?.abort();
            for (const state of extra.values()) state.controller?.abort();
            observer.disconnect();
            map?.remove();
            canvasMap?.destroy();
            release?.close();
            ui.widget.remove();
        },
    };
}
