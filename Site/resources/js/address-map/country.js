import Polygon from 'ol/geom/Polygon.js';

// DOM-метки лежат поверх карты в обоих движках и не перекрываются слоем заливки.
export function countryContains(data) {
    const mask = data.features.find(feature => feature.properties.kind === 'mask')?.geometry;
    if (mask?.type !== 'Polygon') throw new Error('Некорректная маска страны');
    const outside = new Polygon(mask.coordinates);
    return ([lon, lat]) => Number.isFinite(lon) && Math.abs(lat) <= 85.051129
        && !outside.containsXY(((lon + 180) % 360 + 360) % 360 - 180, lat);
}
