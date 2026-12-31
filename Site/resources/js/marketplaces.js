import { bindPurchases } from './purchases';
import { bindPurchaseUnits } from './purchase-units';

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

export function bindMarketplaces(pane, tracker) {
    bindPurchaseUnits(pane);
    for (const section of pane.querySelectorAll('[data-marketplaces] [data-shop]')) {
        const status = section.querySelector('[data-account-status]');
        const check = section.querySelector('[data-check]');
        const connect = section.querySelector('[data-connect]');
        const accounts = [...section.querySelectorAll('[data-connection]')];
        if (section.dataset.detached) {
            tracker?.forget(section.dataset.detached);
            section.dispatchEvent(new CustomEvent('lapa:check-account', {
                bubbles: true, detail: { forget: section.dataset.detached },
            }));
        }

        function show(text, result = '') {
            status.textContent = text;
            status.dataset.result = result;
        }

        async function verify(expected) {
            if (!document.documentElement.dataset.lapaOffers) {
                show('Установите расширение Лапы для Chrome и обновите Pro.', 'warning');
                return;
            }
            check.disabled = true;
            if (connect) connect.querySelector('button').disabled = true;
            show('Проверяем вход в магазине…');
            const result = await checkAccount(section, expected);
            check.disabled = false;
            if (connect) connect.querySelector('button').disabled = false;
            if (!section.isConnected) return;
            if (!result.key) {
                show(result.error || 'Аккаунт не подтверждён.', 'warning');
                return;
            }
            return result.key;
        }

        check.onclick = async () => {
            if (connect) connect.hidden = true;
            const key = await verify();
            if (!key) return;
            const current = accounts.find(row => row.dataset.connection === key);
            if (current) {
                const time = new Date().toLocaleTimeString('ru-RU');
                show('Распознан аккаунт «' + current.querySelector('strong').textContent + '» · ' + time, 'match');
                return;
            }
            if (accounts.length) {
                show('Совпадений нет. Возможно, сменился аккаунт или состав заказов. Подключайте только новый аккаунт.', 'warning');
            } else {
                show('В магазине есть активные заказы. Можно подключить текущий аккаунт.');
            }
            if (connect) {
                connect.elements.connection_key.value = key;
                connect.hidden = false;
            }
        };

        connect?.addEventListener('submit', async event => {
            if (connect.dataset.verified) {
                delete connect.dataset.verified;
                return;
            }
            event.preventDefault();
            const expected = connect.elements.connection_key.value;
            if (!expected || check.disabled) return;
            const key = await verify(expected);
            if (key !== expected) {
                connect.hidden = true;
                return;
            }
            if (connect.reportValidity()) {
                connect.dataset.verified = '1';
                connect.requestSubmit();
                delete connect.dataset.verified;
            }
        });

        for (const account of accounts) {
            if (account.querySelector('[data-sync]')) {
                bindPurchases(account, section, checkAccount, tracker);
                tracker?.bind(account);
            }
            account.querySelector('form')?.addEventListener('submit', event => {
                if (!confirm('Отключить аккаунт «' + account.querySelector('strong').textContent + '» от Лапы?')) {
                    event.preventDefault();
                }
            });
        }
    }
}
