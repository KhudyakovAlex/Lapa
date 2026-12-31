async function readOrders(tabId) {
    const [frame] = await chrome.scripting.executeScript({ target: { tabId }, files: ['order-reader.js'] });
    return frame.result;
}

async function orderDetails(shop, order, windowId) {
    const ozon = shop === 'ozon';
    if (!(ozon ? /^\d+-\d+$/ : /^\d+$/).test(order)) return;
    const url = ozon ? 'https://www.ozon.ru/my/orderdetails/?orderNumber=' + order
        : 'https://aliexpress.ru/order-list/' + order;
    const tab = await chrome.tabs.create({ windowId, url, active: false });
    try {
        for (let attempt = 0; attempt < 25; attempt++) {
            await new Promise(resolve => setTimeout(resolve, 400));
            const current = await chrome.tabs.get(tab.id);
            if (current.status !== 'complete') continue;
            if (current.url !== url) return;
            const page = await readOrders(tab.id);
            if (page?.order === order && page.rows.length) return page;
        }
    } finally {
        const current = await chrome.tabs.get(tab.id).catch(() => null);
        if (current && !current.active && current.url === url) await chrome.tabs.remove(tab.id).catch(() => {});
    }
}

// Для чеков обеих площадок используем собственную вкладку, пока пользователь её не открыл.
async function receiptPage(windowId, url, deadline, read) {
    const tab = await chrome.tabs.create({ windowId, url, active: false });
    let taken = false;
    const take = info => { if (info.tabId === tab.id) taken = true; };
    chrome.tabs.onActivated.addListener(take);
    const owned = current => current && !taken && !current.active && current.windowId === windowId
        && (current.url === url || ((!current.url || current.url === 'about:blank') && current.pendingUrl === url))
        && (!current.pendingUrl || current.pendingUrl === url);
    const target = { tabId: tab.id };
    try {
        for (let attempt = 0; attempt < 24 && Date.now() < deadline; attempt++) {
            await new Promise(resolve => setTimeout(resolve, 300));
            const current = await chrome.tabs.get(tab.id);
            if (!owned(current)) return;
            if (current.status !== 'complete' || current.url !== url) continue;
            const result = await read(target, () => !taken);
            if (taken) return;
            if (result !== undefined) {
                if (owned(await chrome.tabs.get(tab.id))) return result;
                return;
            }
        }
    } finally {
        const current = await chrome.tabs.get(tab.id).catch(() => null);
        if (owned(current)) await chrome.tabs.remove(tab.id).catch(() => {});
        chrome.tabs.onActivated.removeListener(take);
    }
}

async function lineKey(parts) {
    const bytes = new TextEncoder().encode(JSON.stringify(parts));
    const hash = await crypto.subtle.digest('SHA-256', bytes);
    return Array.from(new Uint8Array(hash), byte => byte.toString(16).padStart(2, '0')).join('');
}

function rubles(value) {
    const text = value?.replace(/[\s₽]/g, '').replace(',', '.');
    return /^\d{1,10}(\.\d{1,2})?$/.test(text) ? text : null;
}

async function purchasePreview(shop, snapshot, windowId, targets, resolveCards) {
    const wanted = targets && new Set(targets.map(item => item.line_key));
    const pages = [];
    let skipped = 0;
    if (shop === 'wb') {
        pages.push(snapshot);
    } else {
        if (!snapshot.list) throw Error();
        // Не открываем все вкладки одновременно. Сохраняем исходный порядок заказов.
        let available = snapshot.rows;
        if (targets) {
            const orders = new Set(targets.map(item => item.order_number));
            available = available.filter(item => orders.has(item.order));
        }
        const queue = available.slice(0, 20);
        skipped = available.length - queue.length;
        for (let i = 0; i < queue.length; i += 2) {
            const batch = await Promise.all(queue.slice(i, i + 2).map(async item => {
                const page = await orderDetails(shop, item.order, windowId).catch(() => null);
                if (page && (shop === 'aliexpress' || page.rows.length === 1)) page.status ||= item.status;
                return page;
            }));
            pages.push(...batch);
        }
    }

    if (!targets && shop !== 'aliexpress') await resolveCards?.(shop, pages.filter(Boolean), windowId);
    const rows = [];
    const ambiguous = new Set();
    const seen = new Map();
    for (const page of pages) {
        if (!page) {
            skipped++;
            continue;
        }
        const repeats = new Map();
        for (const row of page.rows) {
            const rids = row.ids?.filter(id => /^data-test-rid=[a-z0-9._:-]{12,120}$/i.test(id));
            const rid = rids?.length === 1 ? rids[0] : null;
            if (shop === 'wb' ? !rid : (!row.id && !row.title && !row.keyTitle)) {
                skipped++;
                continue;
            }
            // Сохраняем ключи строк, прочитанных до появления дополнительных источников артикула и варианта.
            const keyId = row.keyId ?? row.id;
            const item = keyId ? [keyId, row.keyVariant ?? (row.variant || '')] : [row.keyTitle ?? row.title, row.seller || ''];
            const signature = JSON.stringify(item);
            const index = repeats.get(signature) || 0;
            repeats.set(signature, index + 1);
            const key = await lineKey(shop === 'wb' ? [shop, rid] : [shop, page.order, ...item, index]);
            if (wanted && !wanted.has(key)) continue;
            const observation = JSON.stringify([row.status || page.status, row.quantity, rubles(row.price), rubles(row.amount), row.seller, row.title, row.uncertain]);
            if (seen.has(key)) {
                if (shop === 'wb' || seen.get(key) !== observation) ambiguous.add(key);
                continue;
            }
            seen.set(key, observation);
            const raw = row.status || page.status;
            // У Ozon после этапа бывает произвольная подпись. Передаём только название этапа.
            const status = shop === 'ozon' && row.status
                ? row.status.match(/^(Ожидаем|Доставим|Можно забирать|Получено|Отменено|В пути)(?:\s|$)/i)?.[1] || null
                : raw?.slice(0, 100) || null;
            if (wanted) {
                if (status && !row.uncertain) rows.push({ line_key: key, status });
                continue;
            }
            // Передаём в окно сверки только разрешённые поля, без RID и служебных атрибутов.
            rows.push({
                line_key: key, order_number: page.order || null,
                title: row.title?.slice(0, 500) || 'Товар ' + (row.id || 'WB'),
                product_id: row.id || null, variant: row.variant || null,
                seller: row.seller?.slice(0, 255) || null, quantity: row.quantity ?? (shop === 'wb' ? 1 : null),
                price: rubles(row.price), amount: rubles(row.amount),
                status,
                fromImage: Boolean(row.fromImage),
                ...(row.articleSource ? { articleSource: row.articleSource } : {}),
                ...(row.cardIssue ? { cardIssue: row.cardIssue } : {}),
                ...(shop === 'wb' && row.quantity == null ? { quantitySource: 'delivery' } : {}),
                ...(keyId !== row.id || (row.keyVariant !== undefined && row.keyVariant !== (row.variant || ''))
                    ? { previousProduct: keyId || null, previousVariant: row.keyVariant || null } : {}),
                ...(row.uncertain ? { uncertain: true } : {}),
            });
        }
    }
    if (ambiguous.size) {
        const safe = rows.filter(row => !ambiguous.has(row.line_key));
        if (!targets && shop !== 'wb') {
            for (const row of rows.filter(row => ambiguous.has(row.line_key))) {
                safe.push({ ...row, uncertain: true, cardIssue: 'duplicate', status: null, quantity: null, amount: null, price: null });
            }
        }
        return { rows: safe, skipped: skipped + ambiguous.size };
    }
    return { rows, skipped };
}
