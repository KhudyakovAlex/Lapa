if (['http://localhost:8080', 'http://127.0.0.1:8080'].includes(location.origin)) {
    // В адрес WB не добавляем ни ключ строки, ни данные подключения.
    document.addEventListener('click', async event => {
        const link = event.target.closest('a[data-wb-line][data-wb-account]');
        if (!link || !event.isTrusted || event.defaultPrevented || event.button !== 0 ||
            event.ctrlKey || event.metaKey || event.altKey || event.shiftKey) return;
        const user = link.closest('#workspace')?.dataset.user;
        if (!user || !chrome.runtime.id) return;
        event.preventDefault();
        const notice = link.parentElement.querySelector('[data-wb-notice]');
        notice.textContent = 'Ищем доставку…';
        try {
            const result = await chrome.runtime.sendMessage({
                action: 'open-wb-delivery', user, expected: link.dataset.wbAccount, line: link.dataset.wbLine,
            });
            notice.textContent = result.error || 'Позиция выделена в доставках.';
        } catch {
            notice.textContent = 'Проверьте расширение Лапы и обновите Pro.';
        }
    });

    document.addEventListener('lapa:check-account', async event => {
        const section = event.target;
        const { id, expected, forget, sync, targets, shop } = event.detail;
        const background = section === document.querySelector('#workspace') && (targets || sync);
        const user = background ? section.dataset.user : section.closest('[data-marketplaces]')?.dataset.marketplaces;
        if (!user || user !== document.querySelector('#workspace')?.dataset.user) return;
        let result;
        try {
            result = await chrome.runtime.sendMessage({
                action: 'marketplace-account', user, shop: background ? shop : section.dataset.shop, expected, forget, sync, targets,
                receipts: !background && ['wb', 'ozon'].includes(section.dataset.shop) && !!sync && !targets,
            });
        } catch {
            result = { error: 'Обновите вкладку Pro и проверьте расширение Лапы.' };
        }
        section.dispatchEvent(new CustomEvent('lapa:account-result', { detail: { id, ...result } }));
    });
    chrome.runtime.onMessage.addListener((message, sender, respond) => {
        if (sender.id !== chrome.runtime.id || !['models', 'save'].includes(message.action)) return;
        const id = crypto.randomUUID();
        const timer = setTimeout(() => finish({ error: 'Обновите вкладку Pro DEV и проверьте список предложений.' }), 15000);
        function finish(result) {
            clearTimeout(timer);
            document.removeEventListener('lapa:ozon-result', receive);
            respond(result);
        }
        function receive(event) {
            if (event.detail.id === id) finish(event.detail.result);
        }
        document.addEventListener('lapa:ozon-result', receive);
        document.dispatchEvent(new CustomEvent('lapa:ozon-dev', { detail: { ...message, id } }));
        return true;
    });

    document.addEventListener('lapa:offer-request', async event => {
        const form = event.target;
        if (!form.matches?.('#offer-create, [data-offer-id] form[id^="offer-"]')) return;
        const { id, retry } = event.detail;
        const url = form.elements.url.value;
        let result;
        try {
            result = await chrome.runtime.sendMessage({ url, retry });
        } catch {
            result = { message: 'Связь с расширением потеряна. Обновите страницу Pro.' };
        }
        form.dispatchEvent(new CustomEvent('lapa:offer-response', { detail: { id, result } }));
    });
    if (document.documentElement) {
        document.documentElement.dataset.lapaOffers = '1';
        document.documentElement.dataset.lapaPurchases = '1';
        document.documentElement.dataset.lapaTracking = '1';
        document.documentElement.dataset.lapaDiscovery = '1';
    } else {
        document.addEventListener('DOMContentLoaded', () => {
            document.documentElement.dataset.lapaOffers = '1';
            document.documentElement.dataset.lapaPurchases = '1';
            document.documentElement.dataset.lapaTracking = '1';
            document.documentElement.dataset.lapaDiscovery = '1';
        }, { once: true });
    }
}
