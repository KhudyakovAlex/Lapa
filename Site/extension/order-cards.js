// В изолированном контексте фоновой вкладки. Повторно находим позицию непосредственно перед переходом.
function openOrderCard(shop, url, expected) {
    if (!document.hidden || location.href !== url) return 'changed';
    const items = [];
    const page = readOrderPage((index, block, image) => { items[index] = { block, image }; });
    const wb = shop === 'wb';
    if (!page.rows.length || page.rows.length < expected.count) return 'loading';
    const index = wb ? page.rows.findIndex(row => row.ids.includes(expected.rid)) : expected.index;
    const row = page.rows[index];
    if (!row || row.uncertain || row.title !== expected.title || row.seller !== expected.seller ||
        row.amount !== expected.amount || (row.id || '') !== expected.id) return 'changed';
    if (wb ? page.rows.filter(item => item.ids.includes(expected.rid)).length !== 1
        : page.order !== expected.order || page.rows.length !== expected.count) return 'changed';

    const { block, image } = items[index];
    const visible = node => node.getClientRects().length && getComputedStyle(node).visibility === 'visible';
    const normalize = text => text.replace(/\s+/g, ' ').trim();
    // Не нажимаем кнопки, ссылки, поля форм или элементы меню. Кликаем только по самому фото или названию.
    function safe(node) {
        return node && visible(node) && !node.closest('button, a, form, input, label, [role="button"], [role="menuitem"], [contenteditable], [download]');
    }
    let target = image;
    if (!wb) {
        const titles = [...block.querySelectorAll('span, div, p, strong')].filter(node =>
            visible(node) && normalize(node.innerText) === row.title && node.childElementCount === 0);
        if (titles.length > 1) return 'ambiguous';
        target = titles[0];
        if (!target) {
            const photos = [...block.querySelectorAll('img')].filter(node => safe(node) &&
                (!node.alt || normalize(node.alt) === row.title));
            if (photos.length === 1) target = photos[0];
        }
    }
    if (!safe(target)) return 'control';
    target.click();
    return 'opened';
}

// Проверяем только текущую карточку. Варианты, рекомендации, цены и комплектность из неё не переносим.
function readOrderCard(shop, title) {
    if (!document.hidden) return;
    const normalize = text => text?.replace(/\s+/g, ' ').trim() || '';
    const find = selector => [...document.querySelectorAll(selector)].filter(node =>
        node.getClientRects().length && getComputedStyle(node).visibility === 'visible');
    const ids = new Set(find('button, [role="button"]').map(node =>
        normalize(node.innerText || node.getAttribute('aria-label')).match(/^Арт(?:икул)?\.?\s*:?\s*(\d{1,40})$/i)?.[1]).filter(Boolean));
    if (ids.size !== 1) return;
    const [id] = ids;
    const titles = find('h1, h2, h3, [role="heading"]').filter(node => normalize(node.innerText) === title);
    if (!titles.length) return { issue: 'title' };
    if (shop === 'ozon') {
        return location.pathname.match(/^\/products?\/(?:[^/]+-)?(\d{1,40})\/?$/)?.[1] === id ? { id } : { issue: 'conflict' };
    }
    const urls = titles.map(node => node.closest('a[href]') || node.querySelector('a[href]')).filter(Boolean);
    return urls.some(link => link.origin === location.origin && link.pathname === '/catalog/' + id + '/detail.aspx')
        ? { id } : { issue: 'link' };
}

async function orderCard(shop, page, index, rid, windowId, deadline) {
    const row = page.rows[index];
    const wb = shop === 'wb';
    if (!wb && !/^\d+-\d+$/.test(page.order)) return;
    const url = wb ? accountPages.wb : 'https://www.ozon.ru/my/orderdetails/?orderNumber=' + page.order;
    const expected = { index, count: page.rows.length, order: page.order, rid, id: row.id || '',
        title: row.title, seller: row.seller, amount: row.amount };
    const tab = await chrome.tabs.create({ windowId, url, active: false });
    const target = { tabId: tab.id };
    let taken = false, opened = false, issue = 'loading';
    const take = info => { if (info.tabId === tab.id) taken = true; };
    chrome.tabs.onActivated.addListener(take);
    const search = address => /^https:\/\/www\.ozon\.ru\/search\/?(?:[?#]|$)/.test(address);
    function ownTab(current) {
        if (!current || taken || current.active || current.windowId !== windowId || !(current.url || current.pendingUrl)) return false;
        return [current.url, current.pendingUrl].every(address => !address || address === url ||
            (!wb && opened && (search(address) || /^https:\/\/www\.ozon\.ru\/products?\/(?:[^/?#]+-)?\d+\/?(?:[?#]|$)/.test(address))));
    }
    try {
        for (let attempt = 0; attempt < 28 && Date.now() < deadline; attempt++) {
            await new Promise(resolve => setTimeout(resolve, 250));
            const current = await chrome.tabs.get(tab.id);
            if (!current.url || current.status !== 'complete') continue;
            if (!ownTab(current)) return { issue: 'changed' };
            if (search(current.url)) return { issue: 'redirect' };
            if (!opened) {
                if (current.url !== url) break;
                const page = await readOrders(tab.id);
                if (!page?.rows.length) continue;
                // На Ozon разметка появляется до обработчиков перехода.
                if (!wb) await new Promise(resolve => setTimeout(resolve, 450));
                if (taken) break;
                const [frame] = await chrome.scripting.executeScript({ target, func: openOrderCard, args: [shop, url, expected] });
                issue = frame.result;
                if (issue === 'loading') continue;
                if (issue !== 'opened') break;
                opened = true;
                issue = 'missing';
            } else if (wb || current.url !== url) {
                const [frame] = await chrome.scripting.executeScript({ target, func: readOrderCard, args: [shop, row.title] });
                if (frame.result?.id && !taken) return frame.result;
                issue = frame.result?.issue || 'missing';
            }
        }
        return { issue };
    } finally {
        const current = await chrome.tabs.get(tab.id).catch(() => null);
        if (ownTab(current)) await chrome.tabs.remove(tab.id).catch(() => {});
        chrome.tabs.onActivated.removeListener(take);
    }
}

function possibleOrderDevice(title) {
    return /zig[ -]?bee|зигби|matter|умн\S* (?:ламп|датчик|выключател|розетк|кнопк)|лампочк|датчик (?:движения|открытия|протечки)/i.test(title);
}

async function resolveOrderCards(shop, pages, windowId) {
    // Не открываем карточки остальных покупок. Подсказка по названию не определяет модель.
    const queue = [];
    for (const page of pages) {
        for (const [index, row] of page.rows.entries()) {
            if (row.uncertain || (row.id && !row.fromImage) || !row.title) continue;
            if (!possibleOrderDevice(row.title)) continue;
            const rids = row.ids.filter(id => /^data-test-rid=[a-z0-9._:-]{12,120}$/i.test(id));
            if (shop === 'wb' && rids.length !== 1) continue;
            queue.push({ page, index, row, rid: rids[0] });
        }
    }
    // Лимит оставляет время на основное чтение и возврат ответа в Pro.
    const deadline = Date.now() + 24000;
    for (let i = 0; i < queue.length; i += 2) {
        await Promise.all(queue.slice(i, i + 2).map(async ({ page, index, row, rid }) => {
            if (i >= 10 || Date.now() >= deadline) {
                row.cardIssue = 'limit';
                return;
            }
            const card = await orderCard(shop, page, index, rid, windowId, deadline).catch(() => null);
            if (!card?.id || (row.id && row.id !== card.id)) {
                row.cardIssue = card?.id ? 'conflict' : card?.issue || 'unavailable';
                if (['conflict', 'ambiguous', 'title', 'changed'].includes(row.cardIssue)) row.uncertain = true;
                return;
            }
            row.id = card.id;
            row.fromImage = false;
            row.articleSource = 'card';
        }));
    }
}
