if (['http://localhost:8080', 'http://127.0.0.1:8080'].includes(location.origin)) {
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
        if (!form.matches?.('#offer-create')) return;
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
    } else {
        document.addEventListener('DOMContentLoaded', () => {
            document.documentElement.dataset.lapaOffers = '1';
        }, { once: true });
    }
}
