// Изолированный контекст открытого чека WB. Реквизиты и исходный текст остаются во вкладке.
function readWbReceipt() {
    if (location.origin !== 'https://receipt.wb.ru' || !/^\/u\/\d+\/r\/[\w-]+\/\d+\/[\w-]+\/?$/.test(location.pathname)) return;
    const tokens = [];
    const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
    while (walker.nextNode()) {
        const node = walker.currentNode;
        const text = node.data.replace(/\s+/g, ' ').trim();
        if (text && node.parentElement.getClientRects().length && getComputedStyle(node.parentElement).visibility === 'visible') {
            tokens.push(text);
        }
    }

    const start = tokens.indexOf('Наименование');
    const end = tokens.indexOf('Итого', start);
    if (start < 1 || end <= start || !tokens.includes('Кассовый чек') || !tokens.includes('Приход')
        || !tokens.includes('wildberries.ru') || tokens.some(value => /^(?:возврат|коррекция)/i.test(value))
        || tokens.slice(start + 1, start + 4).join(' ') !== 'Цена, RUB Кол. Сумма, RUB') return;

    function money(value) {
        const parts = value?.replace(/\s/g, '').match(/^(\d{1,10})[.,](\d{2})$/);
        if (parts) return Number(parts[1]) * 100 + Number(parts[2]);
    }

    const rows = [];
    const seen = new Set();
    let sum = 0;
    for (let i = start + 4; i < end; i++) {
        if (tokens[i] !== String(rows.length + 1)) continue;
        const [title, rid, price, count, amount] = tokens.slice(i + 1, i + 6);
        if (!/^[a-z0-9._:-]{12,120}$/i.test(rid)) continue;
        const quantity = Number(count);
        const unit = money(price);
        const total = money(amount);
        if (!title || title.length > 500 || !/^\d{1,5}$/.test(count) || quantity < 1 || quantity > 10000
            || !unit || unit * quantity !== total || seen.has(rid)) return;
        seen.add(rid);
        rows.push({ title, rid, quantity, unit, total });
        sum += total;
        i += 5;
    }
    if (rows.length && sum === money(tokens[end + 1])) return rows;
}

// RID сравниваем по тому же ключу, что и при импорте. Заголовок и сумма сами по себе не устанавливают связь.
async function applyWbReceipts(rows, receipts) {
    const current = new Map(rows.map(row => [row.line_key, row]));
    const confirmed = new Map();
    for (const receipt of receipts) {
        for (const item of receipt) {
            const key = await lineKey(['wb', 'data-test-rid=' + item.rid]);
            const row = current.get(key);
            if (!row || row.uncertain) continue;
            const previous = confirmed.get(row);
            if (row.title !== item.title || Math.round(Number(row.amount) * 100) !== item.total
                || (row.price != null && Math.round(Number(row.price) * 100) !== item.unit)
                || (row.quantitySource !== 'delivery' && row.quantity != null && row.quantity !== item.quantity)
                || (previous && previous.quantity !== item.quantity)) {
                row.uncertain = true;
                row.receiptConflict = true;
                confirmed.delete(row);
                continue;
            }
            confirmed.set(row, item);
        }
    }
    for (const [row, item] of confirmed) {
        row.quantity = item.quantity;
        row.quantitySource = 'receipt';
        row.price = (item.unit / 100).toFixed(2);
    }
    return confirmed.size;
}

async function verifyWbReceipts(rows, windowId, snapshot) {
    const tabs = await chrome.tabs.query({ windowId, url: 'https://receipt.wb.ru/u/*/r/*' });
    if (tabs.length > 10) return 'limit';
    const receipts = [];
    for (const tab of tabs) {
        if (tab.status !== 'complete' || tab.discarded) continue;
        const frames = await chrome.scripting.executeScript({ target: { tabId: tab.id }, func: readWbReceipt }).catch(() => []);
        if (frames[0]?.result?.length) receipts.push(frames[0].result);
    }
    const opened = receipts.length;
    const search = snapshot ? await findWbReceipts(snapshot, receipts, windowId).catch(() => 'unavailable') : 'unneeded';
    if (!receipts.length) {
        if (tabs.length || ['partial', 'unavailable'].includes(search)) return 'unavailable';
        return 'missing';
    }
    const count = await applyWbReceipts(rows, receipts);
    if (rows.some(row => row.receiptConflict)) return 'conflict';
    if (!count) return 'unmatched';
    if (opened < tabs.length || ['partial', 'unavailable'].includes(search)) return 'partial';
    const keys = new Set(rows.filter(row => row.quantitySource === 'receipt').map(row => row.line_key));
    for (const receipt of receipts.slice(opened)) {
        for (const item of receipt) {
            if (keys.has(await lineKey(['wb', 'data-test-rid=' + item.rid]))) return 'found';
        }
    }
    return 'matched';
}
