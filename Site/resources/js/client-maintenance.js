import '../css/client-maintenance.css';

export function bindClientMaintenance(notify) {
    const toggle = document.querySelector('#client-maintenance');
    if (!toggle) return;

    toggle.disabled = false;
    toggle.addEventListener('click', async () => {
        const enabled = toggle.getAttribute('aria-checked') !== 'true';
        toggle.disabled = true;
        try {
            const response = await fetch(toggle.dataset.url, {
                method: 'PUT',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': toggle.dataset.token },
                body: JSON.stringify({ enabled }),
            });
            if (response.redirected || response.status === 419) {
                location.assign('/pro/login');
                return;
            }
            if (!response.ok || (await response.json()).enabled !== enabled) throw Error();
            toggle.setAttribute('aria-checked', String(enabled));
            notify(enabled ? 'Посетители видят заглушку' : 'Клиентский сайт открыт');
        } catch {
            notify('Не удалось подтвердить режим сайта. Обновите страницу.', true);
        } finally {
            toggle.disabled = false;
        }
    });
}
