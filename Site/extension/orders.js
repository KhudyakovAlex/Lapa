const report = document.querySelector('#report');
const message = document.querySelector('#message');
const read = document.querySelector('#read');
const source = document.querySelector('#source');
let tabId;
let previous;
let wbDelivery;

function add(parent, tag, text = '') {
    const node = document.createElement(tag);
    node.textContent = text;
    parent.append(node);
    return node;
}

function orderUrl(shop, number) {
    return shop === 'Ozon' ? 'https://www.ozon.ru/my/orderdetails/?orderNumber=' + number
        : 'https://aliexpress.ru/order-list/' + number;
}

function orderLink(cell, shop, number) {
    const link = add(cell, 'a', number);
    link.href = orderUrl(shop, number);
    link.target = '_blank';
    link.rel = 'noreferrer';
}

function render(data) {
    const { shop, order, date, total, status, rows, list } = data;
    const label = list ? 'Заказов' : 'Позиций';
    add(report, 'h2', [shop, order && 'Заказ ' + order, date, status, total].filter(Boolean).join(' · '));
    add(report, 'p', label + ' на странице — ' + rows.length);
    if (!rows.length) {
        add(report, 'p', 'Строки не найдены. Проверьте вход и загрузку страницы, затем повторите чтение.');
        return;
    }
    const columns = list ? { order: 'Заказ', status: 'Статус', amount: 'Сумма', links: 'Ссылок на заказ' } :
        { title: 'Товар', id: 'Артикул', variant: 'Вариант', quantity: 'Кол-во', price: 'Цена', amount: 'Сумма',
            status: 'Доставка', seller: 'Продавец', ids: 'Атрибуты строки' };
    for (const key of Object.keys(columns)) {
        if (key !== 'ids' && !rows.some(row => row[key])) delete columns[key];
    }
    if (list) {
        add(report, 'p', 'Откройте заказ по номеру и нажмите значок расширения в новой вкладке для проверки состава.');
    } else {
        const missing = rows.filter(row => !row.id).length;
        const keys = rows.flatMap(row => row.ids);
        const distinct = new Set(keys);
        add(report, 'p', 'Без артикула — ' + missing + '. Различных значений атрибутов — ' + distinct.size +
            '. Повторов значений — ' + (keys.length - distinct.size) + '.');
        if (columns.quantity) add(report, 'p', 'Количество относится к заказанным упаковкам. Прочерк означает, что поле не определено.');
        if (shop === 'Ozon' && missing) {
            add(report, 'p', 'Для сверки артикула нажмите «К источнику», откройте товар из заказа в той же вкладке и вернитесь к отчёту. Нажмите «Считать ещё раз».');
        }
        if (rows.some(row => row.fromImage)) add(report, 'p', '* Артикул получен из адреса фото WB. Сверьте его с карточкой товара.');
    }
    const box = add(report, 'div');
    box.id = 'table';
    const table = add(box, 'table');
    const header = add(table.createTHead(), 'tr');
    add(header, 'th', '№');
    for (const name of Object.values(columns)) add(header, 'th', name);
    const body = table.createTBody();
    for (const [index, row] of rows.entries()) {
        const tr = add(body, 'tr');
        add(tr, 'td', index + 1);
        for (const key of Object.keys(columns)) {
            let value = row[key];
            if (key === 'ids') value = row.ids.join(' · ');
            if (key === 'id' && row.fromImage) value += ' *';
            const cell = add(tr, 'td');
            if (key === 'order') orderLink(cell, shop, row.order);
            else cell.textContent = value || '—';
            if (!value) cell.classList.add('empty');
            if (['title', 'seller', 'status', 'ids'].includes(key)) cell.classList.add('wrap');
        }
    }
    if (!list) {
        const names = new Set(rows.flatMap(row => row.attributes));
        const details = add(report, 'details');
        add(details, 'summary', 'Атрибуты разметки в блоках товаров');
        add(details, 'p', [...names].sort().join(', ') || 'Атрибуты data-* не найдены.');
    }
}

function compare(data) {
    const signature = JSON.stringify({ ...data, rows: data.rows.map(row => JSON.stringify(row)).sort() });
    const samePage = previous && previous.shop === data.shop && previous.order === data.order && previous.list === data.list;
    if (samePage) {
        message.textContent = signature === previous.signature ? 'При повторном чтении данные совпали.'
            : 'Данные изменились. Строк было ' + previous.count + ', сейчас ' + data.rows.length + '.';
    }
    previous = { shop: data.shop, order: data.order, list: data.list, count: data.rows.length, signature };
}

// Ozon может открывать карточку по нажатию без ссылки в разметке заказа.
// Показываем артикул для ручной сверки, поскольку в заказе бывают одинаковые названия.
function showOzonProduct(tab) {
    if (previous?.shop !== 'Ozon' || !previous.order) return false;
    const match = tab.url?.match(/^https:\/\/(?:www\.)?ozon\.ru\/product\/(?:[^/?#]+-)?(\d+)\/?(?:[?#]|$)/);
    if (!match) return false;
    message.textContent = 'Артикул открытого товара — ' + match[1] + '. ' + (tab.title || '') +
        ' Для проверки состава вернитесь к заказу во вкладке Ozon.';
    return true;
}

// Сопоставление после выдачи — только по точному RID, в памяти вкладки отчёта.
function compareWbDelivery(reference) {
    if (!/^https:\/\/(?:www\.)?wildberries\.ru\/lk\//.test(location.href)) return;
    const heading = [...document.querySelectorAll('h1,h2,[role=heading]')].some(node =>
        node.getClientRects().length && /^(Мои )?Покупки(?:\s|$)/i.test(node.innerText.trim()));
    if (!heading && !/^\/lk\/(?:purchases|myorders\/archive)\/?$/.test(location.pathname)) return;
    const current = new Set([...document.querySelectorAll('[data-test-rid]')]
        .filter(node => node.getClientRects().length && getComputedStyle(node).visibility !== 'hidden')
        .map(node => node.getAttribute('data-test-rid')));
    return { count: current.size, matches: reference.flatMap((id, i) => id && current.has(id) ? [i + 1] : []) };
}

async function scan() {
    read.disabled = true;
    message.textContent = 'Читаю открытую страницу…';
    try {
        const tab = await chrome.tabs.get(tabId);
        if (showOzonProduct(tab)) return;
        if (wbDelivery && /^https:\/\/(?:www\.)?wildberries\.ru\/lk\/(?!myorders\/delivery)/.test(tab.url)) {
            const [frame] = await chrome.scripting.executeScript({
                target: { tabId }, func: compareWbDelivery, args: [wbDelivery],
            });
            const result = frame.result;
            message.textContent = !result ? 'Откройте «Покупки» WB в исходной вкладке и повторите проверку.'
                : 'В покупках доступно RID — ' + result.count + '. ' + (result.matches.length
                    ? 'Совпали строки доставок № ' + result.matches.join(', ') + '.'
                    : 'Совпадений нет. Сохранение RID не подтверждено.');
            return;
        }
        report.replaceChildren();
        if (!tab.url || !/^https:\/\/(?:www\.)?(?:ozon\.ru\/my\/order(?:list|details)|wildberries\.ru\/lk\/myorders\/delivery|aliexpress\.ru\/order-list(?:\/\d+)?)\/?(?:[?#]|$)/.test(tab.url)) {
            message.textContent = 'Нужна страница заказов Ozon или AliExpress, отдельный заказ либо раздел «Заказы» WB. Откройте её и нажмите значок Лапы.';
            previous = null;
            return;
        }
        const [frame] = await chrome.scripting.executeScript({ target: { tabId }, files: ['order-reader.js'] });
        const data = frame.result;
        if (!data?.shop) {
            message.textContent = 'Страница заказа не распознана. Проверьте адрес во вкладке магазина.';
            return;
        }
        message.textContent = '';
        render(data);
        if (data.shop === 'Wildberries' && data.rows.length) {
            wbDelivery = data.rows.map(row => row.ids.find(id => id.startsWith('data-test-rid='))?.split('=')[1] || null);
            add(report, 'p', 'После выдачи откройте «Покупки» WB в исходной вкладке и нажмите «Считать ещё раз». Сравним RID со строками этого отчёта.');
        }
        compare(data);
    } catch {
        report.replaceChildren();
        previous = null;
        message.textContent = 'Не удалось прочитать вкладку. Откройте заказы в магазине и снова нажмите значок Лапы.';
    } finally {
        read.disabled = false;
    }
}

source.onclick = async () => {
    try {
        await chrome.tabs.update(tabId, { active: true });
    } catch {
        message.textContent = 'Вкладка магазина закрыта.';
    }
};
read.onclick = scan;
chrome.tabs.getCurrent().then(tab => {
    tabId = tab.openerTabId;
    if (tabId) scan();
    else {
        read.disabled = source.disabled = true;
        message.textContent = 'Откройте отчёт заново через значок Лапы на странице заказов.';
    }
});
