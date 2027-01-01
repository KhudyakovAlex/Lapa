// Один короткоживущий запрос для ссылки под указателем. Ошибка не мешает обычному переходу.
export function panelPrefetch(nav, allowed, load) {
    let current, timer, expiry;
    function clear() {
        clearTimeout(timer);
        clearTimeout(expiry);
        current?.controller.abort();
        current = null;
    }
    function prepare(event) {
        const link = event.target.closest('a[data-key]');
        if (!link || link.contains(event.relatedTarget) || event.pointerType === 'touch') return;
        if (current?.link === link || !allowed(link)) return;
        clear();
        const start = () => {
            if (!allowed(link)) return;
            const controller = new AbortController();
            const promise = load(link.href, controller.signal).catch(() => null);
            current = { link, controller, promise };
            expiry = setTimeout(clear, 1200);
        };
        if (event.type === 'pointerdown') start();
        else timer = setTimeout(start, 90);
    }
    nav.addEventListener('pointerover', prepare);
    nav.addEventListener('pointerdown', prepare);
    nav.addEventListener('pointerout', event => {
        const link = event.target.closest('a[data-key]');
        if (link && !link.contains(event.relatedTarget)) clear();
    });
    document.addEventListener('submit', clear, true);
    document.addEventListener('input', clear, true);
    document.addEventListener('visibilitychange', clear);
    return url => {
        if (current?.link.href !== url) return null;
        const { promise } = current;
        current = null;
        clear();
        return promise;
    };
}
