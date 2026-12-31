const inFlight = new Map();

export async function readJson(url, options) {
    const response = await fetch(url, { credentials: 'same-origin', ...options });
    if (!response.ok) {
        const error = new Error(response.status === 409
            ? 'Выпуск больше недоступен. Обновите карту или повторите поиск.' : 'Сервис временно недоступен.');
        error.status = response.status;
        throw error;
    }
    return response.json();
}

export function sharedRead(url, options) {
    const key = url.href;
    if (!inFlight.has(key)) {
        inFlight.set(key, readJson(url, options).finally(() => inFlight.delete(key)));
    }
    return inFlight.get(key);
}

export function readCurrent(base) {
    return sharedRead(new URL('current.json', base), { cache: 'no-cache' });
}
