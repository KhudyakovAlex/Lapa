// OpenLayers ограничивает масштаб по ширине панели уже во время жеста.
// Высота не задаёт предел, в узкой панели над картой и под ней остаётся фон.
export function canvasViewLimits(west, east) {
    return {
        extent: [west, -Infinity, east, Infinity],
        smoothResolutionConstraint: false,
        smoothExtentConstraint: false,
    };
}

// В MapLibre ось Y направлена на юг, в OpenLayers — на север.
export function verticalCenter(y, south, north, halfHeight, portrait) {
    const height = Math.abs(north - south);
    if (2 * halfHeight >= height) {
        return portrait ? (south + north) / 2 : south + Math.sign(north - south) * halfHeight;
    }
    const min = Math.min(south, north) + halfHeight;
    const max = Math.max(south, north) - halfHeight;
    return Math.max(min, Math.min(max, y));
}
