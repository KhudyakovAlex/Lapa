const wbReceiptListUrl = 'https://www.wildberries.ru/lk/receipts/get';

// Общий префикс помогает подобрать сумму чека на несколько товаров.
// Связь со строкой заказа всё равно проверяем по полному RID в applyWbReceipts.
function wbReceiptAmounts(snapshot, receipts) {
    const known = new Set(receipts.flat().map(item => item.rid));
    const groups = new Map(), amounts = new Set();
    for (const row of snapshot.rows) {
        const ids = row.ids.filter(id => /^data-test-rid=[a-z0-9._:-]{12,120}$/i.test(id));
        const rid = ids.length === 1 && ids[0].split('=')[1];
        const amount = Math.round(Number(rubles(row.amount)) * 100);
        if (!rid || !amount) continue;
        const prefix = rid.match(/^(.+\.[a-z0-9_-]+)\.\d+\.\d+$/i)?.[1] || rid;
        const group = groups.get(prefix) || { total: 0, needed: false };
        group.total += amount;
        if (!row.uncertain && !known.has(rid) && possibleOrderDevice(row.title) && !/отмен[её]н/i.test(row.status)) {
            group.needed = true;
            amounts.add(amount);
        }
        groups.set(prefix, group);
    }
    for (const { total, needed } of groups.values()) {
        if (needed) amounts.add(total);
    }
    return amounts;
}

// Из списка возвращаем только дату и сумму покупки. Перед открытием заново проверяем ту же строку.
function wbReceiptList(expected) {
    if (!document.hidden || location.href !== 'https://www.wildberries.ru/lk/receipts/get') return;
    const visible = node => node.getClientRects().length && getComputedStyle(node).visibility === 'visible';
    const clean = text => text.replace(/\s+/g, ' ').trim();
    const entries = [];
    const items = [...document.querySelectorAll('li, [role="listitem"]')].filter(visible);
    for (const [index, item] of items.entries()) {
        const buttons = [...item.querySelectorAll('button, a[href]')].filter(node => visible(node) && clean(node.innerText) === 'Открыть');
        if (buttons.length !== 1) continue;
        const text = clean(item.innerText);
        const match = text.match(/^Покупка\s*(сегодня|вчера|\d{1,2} [а-яё]+(?: \d{4})?),?\s*(\d{1,2}:\d\d)\s*(\d[\d ]*(?:[.,]\d\d)?)\s*₽\s*Открыть$/i);
        if (!match || !/^(?:[01]?\d|2[0-3]):[0-5]\d$/.test(match[2])) continue;
        const amount = Math.round(Number(match[3].replace(/ /g, '').replace(',', '.')) * 100);
        const date = match[1].toLowerCase();
        if (!expected) {
            entries.push({ index, date, time: match[2], amount });
            continue;
        }
        if (index !== expected.index || date !== expected.date || match[2] !== expected.time || amount !== expected.amount) continue;
        const button = buttons[0];
        if (button.closest('form') || button.disabled || button.hasAttribute('download')) return;
        if (button.href) return button.href;
        // WB формирует ссылку при нажатии «Открыть». В служебной вкладке получаем
        // адрес синхронного перехода и открываем его в фоне, не переключая окно Pro.
        const open = window.open;
        const urls = [];
        try {
            window.open = url => { urls.push(String(url)); return null; };
            button.click();
        } finally {
            window.open = open;
        }
        return urls.length === 1 ? urls[0] : undefined;
    }
    if (!expected) return entries;
}

function wbReceiptCandidates(entries, amounts, now = new Date()) {
    const months = 'января февраля марта апреля мая июня июля августа сентября октября ноября декабря'.split(' ');
    const [day, month, year] = new Intl.DateTimeFormat('ru-RU', {
        timeZone: 'Europe/Moscow', day: 'numeric', month: 'numeric', year: 'numeric',
    }).format(now).split('.').map(Number);
    const today = Date.UTC(year, month - 1, day);
    const dateOf = text => {
        if (text === 'сегодня') return today;
        if (text === 'вчера') return today - 86400000;
        const [date, name, fullYear] = text.split(' ');
        const m = months.indexOf(name);
        if (m < 0) return;
        const y = fullYear ? Number(fullYear) : year - Number(m >= month);
        const time = Date.UTC(y, m, Number(date));
        if (new Date(time).getUTCMonth() === m) return time;
    };
    return entries.filter(entry => {
        const date = dateOf(entry.date);
        return amounts.has(entry.amount) && date <= today && today - date <= 90 * 86400000;
    }).sort((a, b) => dateOf(b.date) - dateOf(a.date) || b.time.padStart(5, '0').localeCompare(a.time.padStart(5, '0'))).slice(0, 5);
}

async function findWbReceipts(snapshot, receipts, windowId) {
    const amounts = wbReceiptAmounts(snapshot, receipts);
    if (!amounts.size) return 'unneeded';
    const deadline = Date.now() + 18000;
    const result = await receiptPage(windowId, wbReceiptListUrl, deadline, async (target, available) => {
        const [list] = await chrome.scripting.executeScript({ target, func: wbReceiptList });
        if (!list.result?.length) return;
        const candidates = wbReceiptCandidates(list.result, amounts);
        if (!candidates.length) return 'missing';
        let failed = false;
        for (const entry of candidates) {
            if (!available() || Date.now() >= deadline) return 'partial';
            const remaining = wbReceiptAmounts(snapshot, receipts);
            if (!remaining.size) break;
            if (!remaining.has(entry.amount)) continue;
            const [frame] = await chrome.scripting.executeScript({ target, world: 'MAIN', func: wbReceiptList, args: [entry] });
            if (!available()) return 'partial';
            const url = frame.result;
            if (typeof url !== 'string' || !/^https:\/\/receipt\.wb\.ru\/u\/\d+\/r\/[\w-]+\/\d+\/[\w-]+\/?$/.test(url)) {
                failed = true;
                continue;
            }
            const receipt = await receiptPage(windowId, url, deadline, async target => {
                const [check] = await chrome.scripting.executeScript({ target, func: readWbReceipt });
                return check.result || null;
            }).catch(() => null);
            if (receipt?.length && receipt.reduce((sum, item) => sum + item.total, 0) === entry.amount) receipts.push(receipt);
            else failed = true;
        }
        return failed ? 'partial' : 'searched';
    });
    return result || 'unavailable';
}
