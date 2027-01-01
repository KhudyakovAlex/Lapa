import { Popup } from 'maplibre-gl';
import { regionAreaLayer, regionalOverviewZoom } from './style';

export function installRegionNavigation(map, contains) {
    const canvas = map.getCanvas();
    const popup = new Popup({
        className: 'am-region-hint', closeButton: false, closeOnClick: false, focusAfterOpen: false, offset: 12,
    });
    let active;
    let regionZoom;

    function clear() {
        if (!active) return;
        map.removeFeatureState(active, 'hover');
        active = undefined;
        canvas.style.cursor = '';
        popup.remove();
    }

    function reset() {
        regionZoom = undefined;
        clear();
    }

    map.on('mousemove', regionAreaLayer, ({ features, lngLat }) => {
        if (map.isMoving() || regionZoom !== undefined || map.getZoom() >= regionalOverviewZoom) return;
        if (contains && !contains(lngLat.toArray())) return clear();
        const region = features[0];
        if (region.id !== active?.id) {
            clear();
            active = { source: region.source, id: region.id };
            map.setFeatureState(active, { hover: true });
            canvas.style.cursor = 'pointer';
            popup.setText(region.properties.name).setLngLat(lngLat).addTo(map);
            popup.getElement().setAttribute('role', 'tooltip');
        } else {
            popup.setLngLat(lngLat);
        }
    });
    map.on('mouseleave', regionAreaLayer, clear);
    map.on('movestart', clear);
    map.on('zoomend', () => {
        if (regionZoom !== undefined && map.getZoom() + 1e-6 < regionZoom) reset();
    });
    map.on('click', regionAreaLayer, ({ features, originalEvent, lngLat }) => {
        if (map.isMoving() || originalEvent.target.closest('.maplibregl-marker')) return;
        if (contains && !contains(lngLat.toArray())) return;
        const bounds = JSON.parse(features[0].properties.bounds);
        const padding = Math.min(32, Math.floor(Math.min(canvas.clientWidth, canvas.clientHeight) / 8));
        const camera = map.cameraForBounds(bounds, { padding, maxZoom: 11 });
        if (!camera) return;
        regionZoom = camera.zoom;
        clear();
        map.flyTo({ ...camera, duration: 450 });
    });
    return reset;
}
