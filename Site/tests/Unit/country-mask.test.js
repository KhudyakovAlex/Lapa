import { test } from 'node:test';
import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';
import { countryContains } from '../../resources/js/address-map/country.js';
import { mapStyle } from '../../resources/js/address-map/style.js';

test('Сплошной фон закрывает все подписи Pro, светлый контур остаётся сверху до масштаба 22', () => {
    const style = mapStyle({}, { theme: 'dominion', selection: false, countryMask: {}, regionalOverview: 'pilot' });
    const [mask, outline] = style.layers.slice(-2);
    assert.equal(mask.id, 'country-mask');
    assert.equal(mask.paint['fill-color'], '#0f1218');
    assert.equal(mask.paint['fill-opacity'] ?? 1, 1);
    assert.equal(outline.id, 'country-outline');
    for (const layer of [mask, outline]) {
        assert.equal(layer.minzoom, undefined);
        assert.equal(layer.maxzoom, undefined);
    }
    assert.equal(style.layers.some(layer => layer['source-layer'] === 'place'), false);
    assert.equal(style.layers.find(layer => layer.id === 'country-place').source, 'country');
    const address = mapStyle({});
    assert.equal(address.sources.country, undefined);
    assert.ok(address.layers.some(layer => layer['source-layer'] === 'place'));
});

test('Метки и выбор точки учитывают вырезы маски и переход через 180°', () => {
    const contains = countryContains({ features: [{
        properties: { kind: 'mask' },
        geometry: { type: 'Polygon', coordinates: [
            [[-180, -86], [180, -86], [180, 86], [-180, 86], [-180, -86]],
            [[-179, 60], [-179, 70], [-170, 70], [-170, 60], [-179, 60]],
        ] },
    }] });
    assert.ok(contains([-175, 65]));
    assert.ok(contains([185, 65]));
    assert.ok(!contains([185, 50]));
    assert.ok(!contains([175, 65]));
    assert.ok(!contains([175, 88]));
});

const file = new URL('../../public/address-map/regions/russia-mask-ne-5.1.1.geojson', import.meta.url);
test('Геометрия выпуска сохраняет Калининград, Чукотку и остров Врангеля без шва', { skip: !existsSync(file) }, () => {
    const data = JSON.parse(readFileSync(file, 'utf8'));
    const contains = countryContains(data);
    for (const point of [[20.5, 54.71], [39.89, 57.62], [179.9, 66], [180, 66], [-179.9, 66], [-179, 71.2]]) {
        assert.ok(contains(point), String(point));
    }
    for (const point of [[27.56, 53.9], [116.4, 40], [180, 55]]) assert.ok(!contains(point), String(point));
    const outline = data.features.find(feature => feature.properties.kind === 'outline');
    for (const line of outline.geometry.coordinates) {
        assert.ok(!line.some(([lon], i) => i && Math.abs(lon) === 180 && line[i - 1][0] === lon));
    }
    const cities = data.features.filter(feature => feature.properties.kind === 'place');
    assert.ok(cities.some(city => city.properties.name === 'Калининград'));
    assert.ok(cities.every(city => contains(city.geometry.coordinates)));
});
