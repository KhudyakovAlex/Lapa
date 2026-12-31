const accountPages = {
    ozon: 'https://www.ozon.ru/my/orderlist/',
    wb: 'https://www.wildberries.ru/lk/myorders/delivery',
    aliexpress: 'https://aliexpress.ru/order-list',
};

// Выполняется в изолированном контексте свежей вкладки. Содержимое заказов остаётся на площадке.
async function accountHints(shop, page, scope) {
    const expected = new URL(page);
    const markers = new Set();
    if (location.origin !== expected.origin || location.pathname !== expected.pathname) return [];
    function collect(selector, read) {
        for (const element of document.querySelectorAll(selector)) {
            if (!element.getClientRects().length || getComputedStyle(element).visibility !== 'visible') continue;
            const value = read(element);
            if (value) markers.add(value);
        }
    }

    if (shop === 'ozon') {
        collect('a[href*="/my/orderdetails/"]', link => {
            const url = new URL(link.href);
            if (url.origin !== location.origin) return;
            const number = url.searchParams.get('orderNumber') || url.searchParams.get('order');
            return number?.match(/^(\d+)-\d+$/)?.[1];
        });
        if (markers.size > 1) return [];
    } else if (shop === 'wb') {
        collect('[data-test-rid]', node => {
            const rid = node.getAttribute('data-test-rid');
            if (/^[a-z0-9._:-]{12,120}$/i.test(rid)) return rid;
        });
    } else if (shop === 'aliexpress') {
        collect('a[href*="/order-list/"]', link => {
            if (link.origin === location.origin) return link.pathname.match(/^\/order-list\/(\d+)\/?$/)?.[1];
        });
    }

    return Promise.all([...markers].slice(0, 60).map(async marker => {
        const input = new TextEncoder().encode(scope + ':' + marker);
        const digest = await crypto.subtle.digest('SHA-256', input);
        return Array.from(new Uint8Array(digest), byte => byte.toString(16).padStart(2, '0')).join('');
    }));
}

async function currentAccount(shop, scope, windowId, scan) {
    const page = accountPages[shop];
    const tab = await chrome.tabs.create({ windowId, url: page, active: false });
    try {
        for (let attempt = 0; attempt < 30; attempt++) {
            await new Promise(resolve => setTimeout(resolve, 400));
            const current = await chrome.tabs.get(tab.id);
            if (current.status !== 'complete') continue;
            if (!current.url || new URL(current.url).origin !== new URL(page).origin) return [];
            const [frame] = await chrome.scripting.executeScript({
                target: { tabId: tab.id }, func: accountHints, args: [shop, page, scope],
            });
            if (!frame.result?.length) continue;
            if (scan) {
                const snapshot = await readOrders(tab.id);
                if (!snapshot?.rows.length) continue;
                const [after] = await chrome.scripting.executeScript({
                    target: { tabId: tab.id }, func: accountHints, args: [shop, page, scope],
                });
                if (!frame.result.some(value => after.result?.includes(value))) return [];
                scan.snapshot = snapshot;
            }
            return frame.result;
        }
        return [];
    } finally {
        const current = await chrome.tabs.get(tab.id).catch(() => null);
        if (current && !current.active && current.url === page) await chrome.tabs.remove(tab.id).catch(() => {});
    }
}

function matchAccounts(records, hints) {
    return Object.entries(records).filter(([, saved]) => saved.some(value => hints.includes(value)))
        .map(([key]) => key);
}

async function checkAccount({ user, shop, expected, forget, sync, targets, receipts }, sender) {
    if (!Object.hasOwn(accountPages, shop) || !/^\d+$/.test(user)) throw Error();
    if (targets && (!Array.isArray(targets) || !targets.length || !expected || forget)) throw Error();
    const scope = ['market', sender.origin, user, shop].join(':');
    const deadline = Date.now() + 140000;
    const scan = sync || targets ? {} : null;
    const hints = forget ? [] : await currentAccount(shop, scope, sender.tab.windowId, scan);

    // Список в соседней вкладке Pro может устареть. Удаляем только явно отключённую привязку.
    const result = await navigator.locks.request(scope, async () => {
        const records = (await chrome.storage.local.get(scope))[scope] || {};
        if (forget) {
            delete records[forget];
            await chrome.storage.local.set({ [scope]: records });
            return {};
        }
        if (!hints.length) return { error: 'Аккаунт не подтверждён. Проверьте вход и наличие активных заказов.' };
        const matches = matchAccounts(records, hints);
        if (matches.length > 1) return { error: 'Совпали несколько подключений. Проверьте аккаунт в магазине.' };
        if (scan && (!expected || matches[0] !== expected)) {
            return { error: 'Подключение не распознано. Проверьте вход и состав активных заказов.' };
        }

        // До подтверждения храним пробу только до закрытия браузера.
        const pending = (await chrome.storage.session.get(scope))[scope] || {};
        const key = matches[0] || matchAccounts(pending, hints)[0] || crypto.randomUUID();
        if (expected && key !== expected) return { error: 'Аккаунт изменился. Проверьте его заново.' };
        if (!expected && !matches.length) {
            await chrome.storage.session.set({ [scope]: { [key]: hints } });
            return { key };
        }

        records[key] = [...new Set([...hints, ...(records[key] || [])])].slice(0, 120);
        await chrome.storage.local.set({ [scope]: records });
        if (pending[key]) await chrome.storage.session.remove(scope);
        return { key };
    });
    if (!scan || !result.key) return result;
    const preview = await purchasePreview(shop, scan.snapshot, sender.tab.windowId, targets, resolveOrderCards);
    if (shop === 'wb' && receipts && sync && !targets && preview.rows.length) {
        preview.receipts = await verifyWbReceipts(preview.rows, sender.tab.windowId, scan.snapshot).catch(() => 'unavailable');
    }
    if (shop === 'ozon' && receipts && sync && !targets && preview.rows.length) {
        preview.ozonReceipts = await verifyOzonReceipts(preview.rows, sender.tab.windowId, deadline).catch(() => ({ unavailable: 1 }));
    }
    return { ...result, ...preview };
}
