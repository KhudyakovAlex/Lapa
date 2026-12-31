// WB показывает позиции в общем списке доставок. Сопоставляем их тем же ключом, что и при импорте.
async function wbDeliveryRid(rows, line) {
    const matches = [];
    for (const row of rows) {
        const ids = row.ids.filter(id => /^data-test-rid=[a-z0-9._:-]{12,120}$/i.test(id));
        if (ids.length === 1 && await lineKey(['wb', ids[0]]) === line) matches.push(ids[0]);
    }
    return matches.length === 1 ? matches[0] : null;
}

// В изолированном контексте вкладки WB повторно сверяем строку перед прокруткой.
function markWbDelivery(url, rid, error) {
    if (location.href !== url) return false;
    if (rid) {
        const blocks = [];
        const { rows } = readOrderPage((index, block) => { blocks[index] = block; });
        const matches = rows.filter(row => row.ids.includes(rid));
        if (matches.length !== 1 || matches[0].ids.filter(id => id.startsWith('data-test-rid=')).length !== 1) return false;
        const block = blocks[rows.indexOf(matches[0])];
        if (!block?.isConnected) return false;
        block.scrollIntoView({ block: 'center', inline: 'nearest' });
        block.animate([{ outline: '3px solid #f97342', offset: 0 },
            { outline: '3px solid #f97342', offset: 0.85 }, { outline: '3px solid transparent' }], 10000);
        return true;
    }

    const notice = document.createElement('div');
    notice.setAttribute('role', 'status');
    notice.textContent = 'Лапа Pro · ' + error;
    notice.style.cssText = 'position:fixed;top:16px;left:50%;transform:translateX(-50%);z-index:2147483647;' +
        'color:white;background:#202632;padding:12px 18px;border-radius:8px;pointer-events:none';
    document.body.append(notice);
    setTimeout(() => notice.remove(), 10000);
    return false;
}

async function openWbDelivery({ user, expected, line }, sender) {
    if (!/^\d+$/.test(user) || !/^[a-f0-9]{64}$/.test(line) || !/^[a-f0-9-]{36}$/i.test(expected)) throw Error();
    const scope = ['market', sender.origin, user, 'wb'].join(':');
    const url = accountPages.wb;
    const windowId = sender.tab.windowId;
    const tab = await chrome.tabs.create({ windowId, url, active: true });
    const target = { tabId: tab.id };
    let error = 'Не удалось подтвердить аккаунт WB. Проверьте вход и наличие активных доставок.';
    for (let attempt = 0; attempt < 24; attempt++) {
        await new Promise(resolve => setTimeout(resolve, 400));
        const current = await chrome.tabs.get(tab.id);
        if (current.status !== 'complete') continue;
        if (current.url !== url || current.windowId !== windowId) return { error: 'Страница доставок изменилась. Проверьте вход на WB.' };
        const [{ result: hints }] = await chrome.scripting.executeScript({ target, func: accountHints, args: ['wb', url, scope] });
        if (!hints?.length) continue;
        const records = (await chrome.storage.local.get(scope))[scope] || {};
        const accounts = matchAccounts(records, hints);
        if (accounts.length !== 1 || accounts[0] !== expected) break;
        error = 'Позиция не найдена однозначно среди активных доставок. Проверьте историю покупок WB.';
        const page = await readOrders(tab.id);
        const rid = await wbDeliveryRid(page.rows, line);
        if (!rid) continue;
        const [marked] = await chrome.scripting.executeScript({ target, func: markWbDelivery, args: [url, rid] });
        if (marked.result) return {};
    }
    await chrome.scripting.executeScript({ target, func: markWbDelivery, args: [url, null, error] });
    return { error };
}
