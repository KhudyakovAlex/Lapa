// Выполняется только в собственной вкладке деталей заказа. Выбираем чек покупки,
// не переходим на общий список чеков и не нажимаем кнопки действий с заказом.
async function ozonReceiptLink(orderUrl, start) {
    if (!document.hidden || location.href !== orderUrl) return { issue: 'changed' };
    const clean = text => text.replace(/\s+/g, ' ').trim();
    const markers = [];
    const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
    while (walker.nextNode()) {
        const node = walker.currentNode.parentElement;
        const text = clean(walker.currentNode.data);
        if (!/чек|Покупка товаров/i.test(text) || !node.getClientRects().length || getComputedStyle(node).visibility !== 'visible') continue;
        markers.push({ node, text });
    }
    const headings = markers.filter(item => item.text === 'Чеки по заказу');
    const safe = node => !node.closest('form, input, [contenteditable], [disabled], [aria-disabled="true"]');
    const dialog = markers.some(item => item.text === 'Покупка товаров' || item.text === 'Чеки по всем заказам');
    if (start && !dialog) {
        if (!headings.length) return { waiting: true, noButton: true };
        if (headings.length !== 1) return { issue: 'ambiguous' };
        const node = headings[0].node;
        if (!safe(node) || node.closest('a') || clean(node.innerText) !== 'Чеки по заказу') return { issue: 'ambiguous' };
        node.click();
        return { waiting: true, opened: true };
    }
    const checks = markers.filter(item => /^(?:\d{1,2} [а-яё]+ \d{4}, \d{1,2}:\d\d\s*[•·]\s*)?(?:Авансовый чек|Кассовый чек|Чек полного расч[её]та)$/i.test(item.text));
    if (!checks.length) return { waiting: true, closed: !dialog && headings.length === 1 };
    if (checks.length !== 1) return { issue: 'ambiguous' };
    const node = checks[0].node;
    let group = node.parentElement;
    while (group && group !== document.body && !markers.some(item => item.text === 'Покупка товаров' && group.contains(item.node))) {
        group = group.parentElement;
    }
    if (!group || group === document.body || !safe(node) || /возврат|коррекци[ия]/i.test(group.innerText)) return { issue: 'ambiguous' };

    // Ссылка бывает обычным элементом или формируется обработчиком при выборе чека.
    const direct = node.closest('a[href]');
    if (direct) return { link: direct.href };
    if (!window.navigation) return { issue: 'unavailable' };
    const urls = new Set();
    let finish;
    const ready = new Promise(resolve => { finish = resolve; });
    function collect(value) {
        if (!value) return;
        urls.add(new URL(value, location.href).href);
        finish();
    }
    function navigate(event) {
        if (!event.cancelable || !document.hidden || location.href !== orderUrl) return;
        event.preventDefault();
        collect(event.destination.url);
    }
    function follow(event) {
        const anchor = event.target.closest('a[href]');
        if (!anchor || !document.hidden || location.href !== orderUrl) return;
        event.preventDefault();
        collect(anchor.href);
    }
    const open = window.open;
    let timeout;
    window.navigation.addEventListener('navigate', navigate);
    document.addEventListener('click', follow, true);
    document.addEventListener('visibilitychange', finish);
    try {
        window.open = function (url, ...args) {
            if (!document.hidden || location.href !== orderUrl) return open.call(this, url, ...args);
            collect(url);
            return null;
        };
        node.click();
        // Ссылка может появиться после асинхронного выбора документа.
        if (!urls.size) {
            timeout = setTimeout(finish, 1500);
            await ready;
        }
    } finally {
        clearTimeout(timeout);
        window.open = open;
        window.navigation.removeEventListener('navigate', navigate);
        document.removeEventListener('click', follow, true);
        document.removeEventListener('visibilitychange', finish);
    }
    if (!document.hidden || location.href !== orderUrl) return { issue: 'changed' };
    if (urls.size > 1) return { issue: 'ambiguous' };
    return urls.size ? { link: [...urls][0] } : { issue: 'link' };
}

function sameOzonOrder(page, order, rows) {
    return page?.order === order && page.rows.length === rows.length && page.rows.every((item, index) => {
        const row = rows[index];
        return !item.uncertain && item.title === row.title && (item.seller || null) === row.seller
            && rubles(item.amount) === row.amount && rubles(item.price) === (row.price ?? null)
            && (item.quantity ?? null) === row.quantity && !/^Отмен[её]н/i.test(item.status)
            && (!item.id || item.id === row.product_id);
    });
}

async function ozonOrderReceipt(order, rows, windowId, deadline) {
    const url = 'https://www.ozon.ru/my/orderdetails/?orderNumber=' + order;
    let opening = true;
    let attempts = 0, closed = 0, missing = 0;
    const outcome = await receiptPage(windowId, url, deadline, async (target, available) => {
        if (opening) {
            const page = await readOrders(target.tabId);
            if (!page?.rows.length || page.rows.length < rows.length) return;
            if (!sameOzonOrder(page, order, rows)) return { issue: 'changed' };
            if (!attempts && !missing) await new Promise(resolve => setTimeout(resolve, 450));
            if (!available()) return { issue: 'changed' };
        }
        const [frame] = await chrome.scripting.executeScript({
            target, world: 'MAIN', func: ozonReceiptLink, args: [url, opening],
        });
        const result = frame.result;
        if (result?.waiting) {
            if (result.noButton && ++missing >= 6) return { issue: 'noButton' };
            if (result.opened) attempts++;
            // Иногда кнопка видна до загрузки обработчиков Ozon. Повторяем только
            // открытие списка и только после повторной сверки состава заказа.
            closed = result.closed ? closed + 1 : 0;
            opening = result.noButton || (attempts === 1 && closed >= 5);
            return;
        }
        if (!result?.link) {
            const known = ['changed', 'ambiguous', 'link', 'unavailable'];
            return { issue: known.includes(result?.issue) ? result.issue : 'missing' };
        }
        if (!available()) return { issue: 'changed' };
        const link = new URL(result.link);
        // Кнопка даёт ozon.ru без www. Читаем с домена самой вкладки без перенаправлений.
        if (link.origin === 'https://ozon.ru') link.hostname = 'www.ozon.ru';
        if (link.origin !== 'https://www.ozon.ru' || link.username || link.password
            || link.pathname !== '/_action/downloadChequeV2' || !link.searchParams.get('id')) return { issue: 'link' };
        // Загружаем локальную сборку PDF.js только при наличии ссылки. Ни PDF, ни текст
        // не проходят через сообщения окна Pro.
        try {
            await chrome.scripting.executeScript({ target, files: ['build/receipt.js'] });
        } catch {
            return { issue: 'build' };
        }
        if (!available()) return { issue: 'changed' };
        const remaining = deadline - Date.now();
        if (remaining <= 0) return { issue: 'limit' };
        // Лимит загрузки не ограничивает время разбора самого PDF. При зависании
        // закрываем только свою фоновую вкладку и оставляем ручную проверку.
        let timer;
        try {
            const frames = await Promise.race([
                chrome.scripting.executeScript({
                    target, func: (orderUrl, href, items) => lapaReceipt.check(orderUrl, href, items),
                    args: [url, link.href, rows],
                }),
                new Promise(resolve => { timer = setTimeout(() => resolve(null), remaining); }),
            ]);
            if (!frames) return { issue: 'limit' };
            return frames[0]?.result || { issue: 'format' };
        } finally {
            clearTimeout(timer);
        }
    });
    return outcome || { issue: Date.now() >= deadline ? 'limit' : 'missing' };
}

async function verifyOzonReceipts(rows, windowId, deadline) {
    const orders = new Map();
    for (const row of rows) {
        if (!/^\d+-\d+$/.test(row.order_number)) continue;
        if (!orders.has(row.order_number)) orders.set(row.order_number, []);
        orders.get(row.order_number).push(row);
    }
    const report = {};
    let attempts = 0;
    const until = Math.min(deadline, Date.now() + 24000);
    for (const [order, items] of orders) {
        if (!items.some(row => row.quantity == null && possibleOrderDevice(row.title) && row.status !== 'Отменено')) continue;
        let issue;
        if (items.some(row => row.uncertain || !row.amount || row.status === 'Отменено')) issue = 'changed';
        else if (attempts++ >= 5 || Date.now() >= until) issue = 'limit';
        else {
            const result = await ozonOrderReceipt(order, items, windowId, until).catch(() => ({ issue: 'unavailable' }));
            const counts = result?.quantities;
            if (Array.isArray(counts) && counts.length === items.length && counts.every((count, i) =>
                Number.isInteger(count) && count > 0 && count <= 10000 && (items[i].quantity == null || items[i].quantity === count))) {
                for (const [i, row] of items.entries()) {
                    if (row.quantity != null) continue;
                    row.quantity = counts[i];
                    row.quantitySource = 'ozon-receipt';
                }
                report.matched = (report.matched || 0) + 1;
                continue;
            }
            issue = result?.issue || 'missing';
        }
        report[issue] = (report[issue] || 0) + 1;
    }
    return report;
}
