const font = ['Noto Sans Regular'];
const osmAttribution = '© <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>';
const text = (field, size, overrides = {}) => ({
    'text-field': ['get', field],
    'text-font': font,
    'text-size': size,
    'text-padding': 3,
    ...overrides,
});
const palettes = {
    light: {
        sea: '#dbe9ed', land: '#f5f1e7', boundary: '#b3ada5', country: '#817970', water: '#bedde5', river: '#a1c9d5',
        majorRoad: '#d8ba91', highway: '#d8ba91', street: '#d6cdbd', building: '#c5b5a4',
        outline: '#ab9b88', settlement: '#3f4b51', streetText: '#726758', number: '#5e4937', halo: '#fcfaf3',
    },
    dominion: {
        sea: '#0f1218', land: '#181b22', boundary: '#6c6e72', country: '#a5b0bf', water: '#0f1218', river: '#0f1218',
        majorRoad: '#373530', highway: '#403e38', street: '#3a3d46', building: '#363943',
        outline: '#484c56', settlement: '#6c6e72', streetText: '#a8acb5', number: '#a8acb5', halo: '#181b22',
    },
};

export const interactiveBuildings = ['building', 'house-number'];
export const regionAreaLayer = 'region-area';
export const regionalOverviewZoom = 6;
export const houseNumberZoom = 15;
export const layerAnchors = { fill: 'building', line: 'detail-place', symbol: 'house-number' };
export const empty = { type: 'FeatureCollection', features: [] };
export const russiaView = { bounds: [16, 40, 195, 82], padding: 18 };

export function mapStyle(release, { theme, selection = true, regionBoundaries, regionAreas, countryMask, regionalOverview } = {}) {
    const palette = palettes[theme] ?? palettes.light;
    const halo = { 'text-color': palette.settlement, 'text-halo-color': palette.halo, 'text-halo-width': 1.4 };
    const withRegional = (layer, paint = layer.paint) => regionalOverview
        ? [{ ...layer, id: `regional-${layer.id}`, source: 'regional', minzoom: regionalOverviewZoom, maxzoom: 10, paint }, layer]
        : [layer];
    return {
        version: 8,
        glyphs: release.glyphs,
        sources: {
            overview: { type: 'vector', url: release.overviewUrl, attribution: 'Natural Earth' },
            detail: {
                type: 'vector', tiles: [release.detailUrl], minzoom: 10, maxzoom: 14,
                attribution: osmAttribution,
            },
            ...(regionalOverview ? {
                regional: { type: 'vector', url: regionalOverview, attribution: osmAttribution },
            } : {}),
            ...(regionBoundaries ? { regions: { type: 'geojson', data: regionBoundaries, maxzoom: 8 } } : {}),
            ...(regionAreas ? { 'region-areas': { type: 'geojson', data: regionAreas, maxzoom: 8 } } : {}),
            ...(countryMask ? { country: { type: 'geojson', data: countryMask, maxzoom: 18 } } : {}),
            ...(selection ? { selection: { type: 'geojson', data: empty } } : {}),
        },
        layers: [
            { id: 'background', type: 'background', paint: { 'background-color': palette.sea } },
            { id: 'land', type: 'fill', ...(countryMask
                ? { source: 'country', filter: ['==', ['get', 'kind'], 'land'] }
                : { source: 'overview', 'source-layer': 'land' }),
                paint: { 'fill-color': palette.land, 'fill-antialias': false } },
            ...(regionAreas ? [{
                id: regionAreaLayer, type: 'fill', source: 'region-areas', maxzoom: 9,
                paint: { 'fill-color': palette.country, 'fill-antialias': false,
                    'fill-opacity': ['case', ['boolean', ['feature-state', 'hover'], false], 0.16, 0] },
            }] : []),
            { id: 'region', type: 'line', ...(regionBoundaries
                ? { source: 'regions', maxzoom: 10 }
                : { source: 'overview', 'source-layer': 'region' }),
                paint: { 'line-color': palette.boundary,
                    'line-width': regionBoundaries ? ['interpolate', ['linear'], ['zoom'], 0, 0.9, 5, 1.2] : 0.8,
                    'line-opacity': regionBoundaries ? 0.85 : 0.8 } },
            { id: 'water', type: 'fill', source: 'overview', 'source-layer': 'water',
                paint: { 'fill-color': palette.water, 'fill-antialias': false } },
            ...withRegional({ id: 'local-water', type: 'fill', source: 'detail', 'source-layer': 'local_water',
                paint: { 'fill-color': palette.water, 'fill-antialias': false } }),
            ...withRegional({ id: 'river', type: 'line', source: 'detail', 'source-layer': 'river',
                paint: { 'line-color': palette.river, 'line-width': 1.3 } }),
            ...withRegional({ id: 'main-road', type: 'line', source: 'detail', 'source-layer': 'main_road',
                paint: { 'line-color': ['match', ['get', 'kind'], ['motorway', 'trunk'], palette.highway, palette.majorRoad],
                    'line-width': ['interpolate', ['linear'], ['zoom'], 10, 0.6, 18, 3] } }, {
                'line-color': ['match', ['get', 'kind'], ['motorway', 'trunk', 'primary'], palette.boundary, palette.outline],
                'line-width': ['interpolate', ['linear'], ['zoom'], 6, 0.7, 10, 1],
            }),
            { id: 'street', type: 'line', source: 'detail', 'source-layer': 'street', minzoom: 12,
                paint: { 'line-color': palette.street, 'line-width': ['interpolate', ['linear'], ['zoom'], 12, 0.8, 18, 3] } },
            { id: 'building', type: 'fill', source: 'detail', 'source-layer': 'building', minzoom: 13,
                paint: { 'fill-color': palette.building, 'fill-outline-color': palette.outline } },
            ...(countryMask ? [{
                id: 'country-place', type: 'symbol', source: 'country', maxzoom: 10,
                filter: ['all', ['==', ['get', 'kind'], 'place'], ['<=', ['get', 'from'], ['zoom']]],
                layout: text('name', 12, { 'symbol-sort-key': ['get', 'rank'], 'text-anchor': ['get', 'anchor'] }),
                paint: halo,
            }] : [[0, 4, 2], [4, 6, 5], [6, 10, 10]].map(([minzoom, maxzoom, rank]) => ({
                id: `overview-place-${rank}`, type: 'symbol', source: 'overview', 'source-layer': 'place',
                minzoom, maxzoom, filter: ['<=', ['get', 'rank'], rank],
                layout: text('name', 12, { 'symbol-sort-key': ['get', 'rank'] }), paint: halo,
            }))),
            ...withRegional({ id: 'detail-place', type: 'symbol', source: 'detail', 'source-layer': 'settlement',
                ...(selection ? {} : { filter: ['<=', ['get', 'rank'], ['step', ['zoom'], 1, 8, 2, 11, 3, 12, 4, 13, 5]] }),
                layout: text('name', 13, { 'symbol-sort-key': ['get', 'rank'] }), paint: halo }),
            ...['main_road', 'street'].map(layer => ({
                id: `name-${layer}`, type: 'symbol', source: 'detail', 'source-layer': layer, minzoom: 13,
                layout: text('name', 11, { 'symbol-placement': 'line', 'symbol-spacing': 280 }),
                paint: { ...halo, 'text-color': palette.streetText },
            })),
            { id: 'house-number', type: 'symbol', source: 'detail', 'source-layer': 'house_number', minzoom: houseNumberZoom,
                layout: text('number', 11), paint: { ...halo, 'text-color': palette.number } },
            ...(countryMask ? [{
                id: 'country-mask', type: 'fill', source: 'country', filter: ['==', ['get', 'kind'], 'mask'],
                paint: { 'fill-color': palette.sea, 'fill-antialias': false },
            }, {
                id: 'country-outline', type: 'line', source: 'country', filter: ['==', ['get', 'kind'], 'outline'],
                layout: { 'line-join': 'round' },
                paint: { 'line-color': palette.country, 'line-opacity': 0.9,
                    'line-width': ['interpolate', ['linear'], ['zoom'], 0, 1.4, 5, 2] },
            }] : []),
            ...(selection ? [
                { id: 'selection-fill', type: 'fill', source: 'selection',
                    filter: ['==', ['geometry-type'], 'Polygon'], paint: { 'fill-color': '#cc4c32', 'fill-opacity': 0.28 } },
                { id: 'selection-line', type: 'line', source: 'selection',
                    filter: ['==', ['geometry-type'], 'Polygon'], paint: { 'line-color': '#a83324', 'line-width': 3 } },
                { id: 'selection-point', type: 'circle', source: 'selection',
                    filter: ['all', ['==', ['geometry-type'], 'Point'], ['!=', ['get', 'contour'], true]],
                    paint: { 'circle-color': '#bb402d', 'circle-stroke-color': '#fff', 'circle-radius': 6, 'circle-stroke-width': 2 } },
                { id: 'selection-number', type: 'symbol', source: 'selection',
                    filter: ['==', ['geometry-type'], 'Point'],
                    layout: text('number', 14, { 'text-allow-overlap': true, 'text-offset': [0, -1.15] }),
                    paint: { ...halo, 'text-color': '#912a20', 'text-halo-width': 2 } },
            ] : []),
        ],
    };
}
