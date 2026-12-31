// OpenLayers интерполирует разрешение линейно. Для дальних перелётов
// меняем масштаб равномерно, иначе все последние уровни мелькают в конце.
function zoomLeg(from, zoom, duration) {
    const ratio = 2 ** (from - zoom);
    return {
        zoom, duration,
        easing: t => ratio === 1 ? t : (ratio ** smooth(t) - 1) / (ratio - 1),
    };
}

function smooth(t) {
    return t * t * (3 - 2 * t);
}

export function animateFlight(view, center, size, minZoom, end = view.getMaxZoom()) {
    view.cancelAnimations();
    const [x, y] = view.getCenter();
    const distance = Math.hypot(center[0] - x, center[1] - y);
    const start = view.getZoom();
    const span = 2 * distance / Math.max(...size);
    const peak = Math.min(end, span > view.getResolution() ? Math.max(minZoom, view.getZoomForResolution(span)) : start);
    const rise = start - peak;
    const fall = end - peak;
    const duration = 2300;
    const split = rise / (rise + fall || 1);
    // Вблизи вершины дуги оба объекта помещаются в кадр.
    const begin = Math.max(0, split - 0.18);
    const finish = Math.min(1, split + 0.25);
    view.animate({
        center, duration,
        easing: t => smooth(Math.min(1, Math.max(0, (t - begin) / (finish - begin)))),
    });
    view.animate(zoomLeg(start, peak, duration * split), zoomLeg(peak, end, duration * (1 - split)));
}
