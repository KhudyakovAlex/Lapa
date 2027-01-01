export function checkAccount(section, expected, sync = false, tracking = {}) {
    return new Promise(resolve => {
        const id = crypto.randomUUID();
        const timer = setTimeout(() => finish({ error: 'Нет ответа расширения. Проверьте вход и обновите Pro.' }), sync || tracking.targets ? 150000 : 20000);
        function finish(result) {
            clearTimeout(timer);
            section.removeEventListener('lapa:account-result', receive);
            resolve(result);
        }
        function receive(event) {
            if (event.detail.id === id) finish(event.detail);
        }
        section.addEventListener('lapa:account-result', receive);
        section.dispatchEvent(new CustomEvent('lapa:check-account', { bubbles: true, detail: { id, expected, sync, ...tracking } }));
    });
}

export async function request(url, payload) {
    const response = await fetch(url, {
        method: payload ? 'POST' : 'GET', cache: 'no-store', redirect: 'error',
        headers: {
            Accept: 'application/json', 'Content-Type': 'application/json',
            'X-CSRF-TOKEN': document.querySelector('#workspace input[name="_token"]').value,
        },
        body: JSON.stringify(payload),
    });
    if (response.status === 422) throw Error((await response.json()).message);
    if (!response.ok) throw Error('Проверьте подключение и доступ к каталогу, затем повторите синхронизацию.');
    return response.json();
}

// Сопоставление товаров нужно только при сверке, а уведомления работают на каждой странице Pro.
export const loadMatching = () => import('./purchases.js');
