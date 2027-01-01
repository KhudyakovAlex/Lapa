import { createElement, Maximize } from 'lucide';
import OlMap from 'ol/Map.js';
import View from 'ol/View.js';
import Overlay from 'ol/Overlay.js';
import { defaults as interactions } from 'ol/interaction/defaults.js';
import { wrapX } from 'ol/coordinate.js';
import { animateFlight } from './flight';
import { canvasViewLimits, verticalCenter } from './overview';
import { fromLonLat, toLonLat, transformExtent } from 'ol/proj.js';
import { apply, getLayer, setFeatureState } from 'ol-mapbox-style';
import { PMTiles } from 'pmtiles';
import 'ol/ol.css';
import { houseNumberZoom, regionalOverviewZoom, regionAreaLayer, russiaView } from './style';

const projected = extent => transformExtent(extent, 'EPSG:4326', 'EPSG:3857');
const geographic = extent => transformExtent(extent, 'EPSG:3857', 'EPSG:4326');
const [west, south, east, north] = projected(russiaView.bounds);
const worldResolution = fromLonLat([180, 0])[0] / 256;
const zoomOffset = 2;
const limit = (value, min, max) => Math.max(min, Math.min(value, max));
const tilePath = '/address-map/canvas-tiles/';

function canvasTiles(style, release, signal) {
    const readers = new Map([
        ['detail', release.readDetail],
        ...['overview', 'regional'].filter(name => style.sources[name]).map(name => {
            const archive = new PMTiles(style.sources[name].url.slice('pmtiles://'.length));
            return [name, (z, x, y, signal) => archive.getZxy(z, x, y, signal)];
        }),
    ]);
    for (const [name, minzoom, maxzoom] of [['overview', 0, 9], ['regional', 6, 9], ['detail', 10, 14]]) {
        if (!readers.has(name)) continue;
        const { type, attribution } = style.sources[name];
        style.sources[name] = { type, attribution, minzoom, maxzoom,
            tiles: [`${location.origin}${tilePath}${name}/{z}/{x}/{y}`] };
    }
    return (url, kind) => {
        if (kind !== 'Tiles') return;
        const path = new URL(url).pathname;
        if (!path.startsWith(tilePath)) return;
        const [name, ...coords] = path.slice(tilePath.length).split('/');
        return readers.get(name)(...coords.map(Number), signal).then(tile => new Response(tile?.data));
    };
}

function addControls(target, changeZoom, reset) {
    const controls = document.createElement('div');
    controls.className = 'am-canvas-controls maplibregl-ctrl-top-right';
    const zoom = document.createElement('div');
    zoom.className = 'maplibregl-ctrl maplibregl-ctrl-group';
    const overview = zoom.cloneNode();
    const button = (parent, label, content, action) => {
        const item = document.createElement('button');
        item.type = 'button';
        item.title = label;
        item.setAttribute('aria-label', label);
        item.append(content);
        item.addEventListener('click', action);
        parent.append(item);
        return item;
    };
    const plus = button(zoom, 'Увеличить', '+', () => changeZoom(1));
    const minus = button(zoom, 'Уменьшить', '−', () => changeZoom(-1));
    button(overview, 'Вся Россия', createElement(Maximize, { 'aria-hidden': 'true' }), reset)
        .className = 'am-fit-overview';
    controls.append(zoom, overview);
    target.append(controls);
    return { controls, plus, minus };
}

function addRegions(map, view, contains) {
    const layer = getLayer(map, regionAreaLayer);
    if (!layer) return () => {};
    const tooltip = document.createElement('div');
    tooltip.className = 'am-canvas-region-hint maplibregl-popup-content';
    tooltip.setAttribute('role', 'tooltip');
    const overlay = new Overlay({ element: tooltip, positioning: 'top-left', offset: [12, 12], stopEvent: false });
    map.addOverlay(overlay);
    let active;
    let regionZoom;
    function regionAt(coordinate) {
        if (contains && !contains(toLonLat(coordinate))) return;
        return layer.getSource()?.getFeaturesAtCoordinate(wrapX(coordinate.slice(), view.getProjection()))[0];
    }
    function clear() {
        if (active === undefined) return;
        setFeatureState(layer, { id: active }, null);
        active = undefined;
        map.getViewport().style.cursor = '';
        overlay.setPosition(undefined);
    }
    function reset() {
        regionZoom = undefined;
        clear();
    }
    map.on('movestart', clear);
    map.getViewport().addEventListener('pointerleave', clear);
    map.on('moveend', () => {
        if (regionZoom !== undefined && view.getZoom() + 1e-6 < regionZoom) reset();
    });
    map.on('pointermove', ({ coordinate, pixel, dragging }) => {
        if (dragging || regionZoom !== undefined || view.getZoom() >= regionalOverviewZoom + zoomOffset) return;
        const feature = regionAt(coordinate);
        const id = feature?.getId();
        if (active !== id) {
            clear();
            if (id === undefined) return;
            active = id;
            setFeatureState(layer, { id }, { hover: true });
            map.getViewport().style.cursor = 'pointer';
            tooltip.textContent = feature.get('name');
        }
        if (active === undefined) return;
        const [width, height] = map.getSize();
        overlay.setPositioning(`${pixel[1] + tooltip.offsetHeight + 12 > height ? 'bottom' : 'top'}-${
            pixel[0] + tooltip.offsetWidth + 12 > width ? 'right' : 'left'}`);
        overlay.setPosition(coordinate);
    });
    map.on('singleclick', ({ coordinate }) => {
        if (view.getZoom() >= 9 + zoomOffset) return;
        const feature = regionAt(coordinate);
        if (!feature) return;
        clear();
        const extent = projected(JSON.parse(feature.get('bounds')));
        const size = map.getSize();
        const padding = Math.min(32, Math.floor(Math.min(...size) / 8));
        const resolution = view.getResolutionForExtent(extent, size.map(value => value - 2 * padding));
        regionZoom = Math.min(11 + zoomOffset, view.getZoomForResolution(resolution));
        view.fit(extent, { padding: Array(4).fill(padding), maxZoom: 11 + zoomOffset, duration: 300 });
    });
    return reset;
}

export async function mountCanvasMap(target, release, style, { signal, contains, onView, onPoint }) {
    target.replaceChildren();
    target.classList.remove('maplibregl-map');
    target.classList.add('am-canvas-fallback');
    target.setAttribute('aria-label', 'Карта');
    target.tabIndex = 0;
    const view = new View({
        center: fromLonLat([105.5, 65]), zoom: 2 + zoomOffset,
        maxResolution: worldResolution * 2 ** zoomOffset, maxZoom: 22 + zoomOffset,
        ...canvasViewLimits(west, east),
        multiWorld: true, enableRotation: false,
    });
    const map = new OlMap({ target, view, controls: [], interactions: interactions({
        altShiftDragRotate: false, pinchRotate: false,
    }) });
    const transformRequest = canvasTiles(style, release, signal);
    // В Canvas надписи рисуются локальным шрифтом браузера.
    for (const layer of style.layers) {
        if (layer.type === 'symbol') layer.layout['text-font'] = ['sans-serif'];
    }
    try {
        await apply(map, style, { transformRequest, webfonts: false });
        signal.throwIfAborted();
    } catch (error) {
        map.dispose();
        throw error;
    }

    const resetRegions = addRegions(map, view, contains);
    let markers = [];
    function setPins(pins) {
        for (const marker of markers) map.removeOverlay(marker);
        markers = pins.map(({ element, point }) => {
            const marker = new Overlay({ element, positioning: 'bottom-center', position: fromLonLat(point) });
            map.addOverlay(marker);
            return marker;
        });
    }
    let overviewZoom = 0;
    let initialized = false;
    let pendingView = russiaView;
    const zoomLevel = () => view.getZoom() - zoomOffset;
    const syncNumbers = () => {
        target.classList.toggle('am-house-numbers', zoomLevel() >= houseNumberZoom);
    };
    view.on('change:resolution', syncNumbers);
    syncNumbers();
    const atOverview = () => zoomLevel() <= overviewZoom + 1e-6;
    function constrainCenter() {
        const resolution = view.getResolution();
        const [halfWidth, halfHeight] = map.getSize().map(size => size * resolution / 2);
        const [x, y] = view.getCenter();
        const newY = verticalCenter(y, south, north, halfHeight, halfHeight > halfWidth);
        if (Math.abs(y - newY) > 1e-3) view.setCenter([x, newY]);
    }
    function reset() {
        resetRegions();
        view.cancelAnimations();
        view.setZoom(overviewZoom + zoomOffset);
        const [width, height] = map.getSize();
        const y = verticalCenter(south, south, north, height * view.getResolution() / 2, height > width);
        view.setCenter([(west + east) / 2, y]);
        syncButtons();
    }
    function resize(overview = atOverview()) {
        if (!target.clientWidth || !target.clientHeight) return;
        map.updateSize();
        overviewZoom = view.getConstrainedZoom(0) - zoomOffset;
        if (!initialized) {
            initialized = true;
            show(pendingView);
        } else if (overview) reset();
        else constrainCenter();
    }
    function show(position = russiaView) {
        pendingView = position;
        if (!initialized) return;
        view.cancelAnimations();
        if (position === russiaView) reset();
        else if (position.bounds) view.fit(projected(position.bounds), {
            padding: Array(4).fill(position.padding ?? 30), maxZoom: (position.zoom ?? 19) + zoomOffset,
        });
        else if (position.center) {
            view.setCenter(fromLonLat(position.center));
            if (position.zoom !== undefined) view.setZoom(position.zoom + zoomOffset);
        }
        constrainCenter();
    }
    function flyTo(point, zoom = view.getMaxZoom() - zoomOffset) {
        const center = fromLonLat(point);
        if (matchMedia('(prefers-reduced-motion: reduce)').matches) {
            return show({ center: point, zoom });
        }
        animateFlight(view, center, map.getSize(), overviewZoom + zoomOffset, zoom + zoomOffset);
    }
    function pointAt(x, y) {
        const coordinate = map.getCoordinateFromPixel([x, y]);
        return coordinate ? toLonLat(coordinate) : null;
    }
    function viewport() {
        const [w, s, e, n] = geographic(view.calculateExtent(map.getSize()));
        return { center: toLonLat(view.getCenter()), zoom: zoomLevel(), bounds: [[w, s], [e, n]] };
    }
    const { controls, plus, minus } = addControls(target, delta => {
        view.cancelAnimations();
        const zoom = limit(view.getZoom() + delta, overviewZoom + zoomOffset, view.getMaxZoom());
        if (zoom === overviewZoom + zoomOffset) reset();
        else view.setZoom(zoom);
        syncButtons();
    }, reset);
    const syncButtons = () => {
        plus.disabled = view.getZoom() >= view.getMaxZoom();
        minus.disabled = atOverview();
    };
    view.on('change:resolution', syncButtons);
    map.on('moveend', () => {
        constrainCenter();
        syncButtons();
        onView(viewport());
    });
    if (onPoint) map.on('singleclick', event => onPoint(toLonLat(event.coordinate), zoomLevel()));
    resize(true);
    syncButtons();
    return { show, flyTo, pointAt, resize, setPins, view: viewport, destroy() { view.cancelAnimations(); controls.remove(); map.dispose(); } };
}
