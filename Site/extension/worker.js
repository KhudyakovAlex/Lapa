importScripts('reader.js', 'accounts.js', 'purchases.js', 'order-cards.js', 'wb-delivery.js', 'wb-receipt.js', 'wb-receipt-search.js', 'ozon-receipt.js');

const shops = {
    'ozon.ru': 'ozon', 'www.ozon.ru': 'ozon', 'ozon.onelink.me': 'ozon',
    'www.wildberries.ru': 'wb', 'wildberries.ru': 'wb', 'wb.ru': 'wb',
    'aliexpress.ru': 'aliexpress', 'www.aliexpress.ru': 'aliexpress',
    'aliexpress.com': 'aliexpress', 'www.aliexpress.com': 'aliexpress',
    'a.aliexpress.com': 'aliexpress', 'aliexpress.link': 'aliexpress',
};

chrome.tabs.onRemoved.addListener(id => chrome.storage.session.remove(String(id)));

chrome.action.onClicked.addListener(tab => {
    chrome.tabs.create({
        windowId: tab.windowId, index: tab.index + 1, openerTabId: tab.id,
        url: chrome.runtime.getURL('orders.html'),
    });
});

async function lookup({ url, retry }, source) {
    const link = new URL(url);
    const shop = shops[link.hostname];
    if (!Object.hasOwn(shops, link.hostname) || link.port || link.username || link.password ||
        !['http:', 'https:'].includes(link.protocol)) {
        return { message: 'Для этой ссылки доступно заполнение вручную.' };
    }
    link.protocol = 'https:';
    const key = String(source.id);
    const previous = (await chrome.storage.session.get(key))[key];
    let tab;
    if (retry && previous?.url === link.href) {
        tab = await chrome.tabs.get(previous.tabId).catch(() => null);
    }
    if (!tab) {
        tab = await chrome.tabs.create({ url: link.href, windowId: source.windowId, active: true });
    }
    const sameTab = tab.id === previous?.tabId;
    const entry = { tabId: tab.id, url: link.href, product: sameTab ? previous.product : null,
        sku: sameTab ? previous.sku : link.searchParams.get('sku_id') };
    await chrome.storage.session.set({ [key]: entry });
    const unavailable = { shop, message: 'Не удалось прочитать товар. Проверьте вкладку и нажмите «Считать ещё раз».' };

    // Короткая ссылка может пройти через несколько страниц до загрузки товара.
    for (let attempt = 0; attempt < 40; attempt++) {
        await new Promise(resolve => setTimeout(resolve, 300));
        if ((await chrome.storage.session.get(key))[key]?.tabId !== tab.id) return unavailable;
        const current = await chrome.tabs.get(tab.id);
        if (!current.url || current.status !== 'complete') continue;
        const destination = new URL(current.url);
        if (shops[destination.hostname] !== shop) return unavailable;
        const productId = path => path.match(/^\/(?:products?\/(?:[^/]*-)?|catalog\/|item\/)(\d+)(?:\/|\.html|$)/)?.[1];
        const requested = productId(link.pathname);
        if ((requested && requested !== productId(destination.pathname)) ||
            (entry.product && entry.product !== destination.pathname)) {
            return { shop, message: 'Вкладка уже показывает другой товар. Вставьте ссылку заново.' };
        }
        if (productId(destination.pathname)) {
            entry.product = destination.pathname;
            if (shop === 'aliexpress') entry.sku ??= destination.searchParams.get('sku_id');
            await chrome.storage.session.set({ [key]: entry });
        }
        const [response] = await chrome.scripting.executeScript({
            target: { tabId: tab.id }, func: readOffer, args: [shop, destination.pathname, false, entry.sku],
        });
        if (!response.result) return unavailable;
        if ((response.result.price || response.result.delivery_from != null) &&
            (await chrome.tabs.get(tab.id)).active && (await chrome.tabs.get(source.id)).windowId === current.windowId) {
            await chrome.tabs.update(source.id, { active: true });
        }
        return { shop, ...response.result };
    }
    return unavailable;
}

const devOrigins = ['http://localhost:8080', 'http://127.0.0.1:8080'];

async function relayToDev(message, sender) {
    const url = new URL(sender.url);
    if (!/^\/product\/(?:[a-z0-9_-]+-)?\d+\/?$/i.test(url.pathname)) return { error: 'Откройте карточку товара.' };
    const tabs = await chrome.tabs.query({ windowId: sender.tab.windowId, url: ['http://localhost/pro*', 'http://127.0.0.1/pro*'] });
    const local = tabs.filter(tab => {
        const target = new URL(tab.url);
        return devOrigins.includes(target.origin) && /^\/pro(?:\/|$)/.test(target.pathname);
    });
    if (!local.length) return { error: 'Откройте localhost:8080/pro в этом окне Chrome и войдите в Лапу.' };
    if (local.length > 1) return { error: 'Оставьте одну вкладку Pro DEV в этом окне Chrome.' };
    const tab = local[0];
    if (message.action === 'save') {
        if (tab.id !== message.tabId || url.origin + url.pathname !== message.offer.url) {
            return { error: 'Изменилась вкладка или товар. Откройте окно добавления заново.' };
        }
    }
    const sku = url.pathname.match(/(\d+)\/?$/)[1];
    const result = await chrome.tabs.sendMessage(tab.id, { ...message, sku }, { frameId: 0 });
    return { ...result, tabId: tab.id, origin: new URL(tab.url).origin };
}

chrome.runtime.onMessage.addListener((message, sender, respond) => {
    if (!sender.tab || sender.frameId !== 0) return;
    if (['https://ozon.ru', 'https://www.ozon.ru'].includes(sender.origin) && ['models', 'save'].includes(message.action)) {
        relayToDev(message, sender).then(respond, () => respond({ error: 'Обновите вкладку Pro DEV и проверьте вход.' }));
        return true;
    }
    if (!devOrigins.includes(sender.origin)) return;
    if (message.action === 'open-wb-delivery') {
        openWbDelivery(message, sender).then(respond, () => respond({ error: 'Не удалось найти доставку. Проверьте вход на Wildberries.' }));
        return true;
    }
    if (message.action === 'marketplace-account') {
        checkAccount(message, sender).then(respond, () => respond({
            error: 'Не удалось проверить аккаунт. Откройте заказы, проверьте вход и повторите.',
        }));
        return true;
    }
    lookup(message, sender.tab).then(respond, () => respond({
        message: 'Не удалось прочитать вкладку. Проверьте ссылку и повторите попытку.',
    }));
    return true;
});
