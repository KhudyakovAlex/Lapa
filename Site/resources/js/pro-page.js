// Общий контракт полных экранов и панелей Pro. Формы передают FormData с CSRF из Blade.
export async function fetchProPage(url, { panel = '1', tag, speculative, ...options } = {}) {
    const headers = { 'X-Pro-Panel': panel };
    if (tag) headers['If-None-Match'] = tag;
    const res = await fetch(url, { ...options, headers, cache: 'no-store' });
    if (res.status === 419 || new URL(res.url).pathname === '/pro/login') {
        if (!speculative) location.assign('/pro/login');
        throw Error('Войдите заново');
    }
    if (tag && res.status === 304) return null;
    if (!res.ok) {
        const error = Error(res.status === 403 ? 'Нет доступа к панели' : 'Ошибка загрузки · ' + res.status);
        error.status = res.status;
        throw error;
    }
    const main = new DOMParser().parseFromString(await res.text(), 'text/html').querySelector('main[data-route]');
    if (!main) throw Error('Не удалось загрузить панель');
    return { main, url: res.url, tag: res.headers.get('ETag') };
}
