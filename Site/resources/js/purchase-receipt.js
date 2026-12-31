// Суммы сверяем в копейках. Поддерживаем текстовые чеки прихода Ozon с полной разбивкой по товарам.
function cents(value) {
    const number = value?.replace(/\s/g, '').replace(',', '.');
    if (!/^\d{1,10}(?:\.\d{1,2})?$/.test(number)) return;
    return Math.round(Number(number) * 100);
}

export function receiptItems(text) {
    const lines = text.split('\n').map(line => line.replace(/\s+/g, ' ').trim()).filter(Boolean);
    const start = lines.indexOf('Приход');
    const end = lines.findIndex(line => /^ИТОГ\s*[≡=]/.test(line));
    if (start < 1 || end <= start || !lines.some(line => /^https?:\/\/(?:www\.)?ozon\.ru\/?$/i.test(line))
        || lines.filter(line => /^Кассовый чек №/.test(line)).length !== 1 || /возврат|коррекци[ия]/i.test(text)) return [];
    const items = [];
    let sum = 0;
    for (let i = start + 1; i < end; i++) {
        const name = lines[i].match(/^(\d+)\.\s+(.+)$/);
        if (!name) continue;
        const values = lines[i + 1].match(/^(\d{1,5})\s*[xх×]\s*([\d ]+[.,]\d\d)\s*[≡=]\s*([\d ]+[.,]\d\d)$/i);
        if (!values || Number(name[1]) !== items.length + 1) return [];
        const quantity = Number(values[1]);
        const price = cents(values[2]);
        const amount = cents(values[3]);
        if (!price || quantity < 1 || quantity > 10000 || price * quantity !== amount) return [];
        items.push({ title: name[2], quantity, price });
        sum += amount;
    }
    return sum === cents(lines[end].split(/[≡=]/)[1]) ? items : [];
}

// В чеке могут быть объединены несколько одинаковых доставок. Сопоставляем весь заказ,
// не размножая общее количество на каждую строку. Неполные и неоднозначные чеки пропускаем.
function matchOrder(rows, items) {
    const available = new Map(items.map(item => [item.title, { ...item }]));
    if (available.size !== items.length) return;
    const matches = [];
    for (const row of rows) {
        const item = available.get(row.title);
        const amount = cents(row.amount);
        if (!item || !amount || row.uncertain || (row.price != null && cents(row.price) !== item.price)) return;
        const quantity = amount / item.price;
        if (!Number.isInteger(quantity) || quantity > item.quantity || (row.quantity != null && row.quantity !== quantity)) return;
        if (Object.hasOwn(item, 'seller') && item.seller !== row.seller) return;
        if (item.id && row.product_id && item.id !== row.product_id) return;
        item.seller = row.seller;
        item.id ||= row.product_id;
        item.quantity -= quantity;
        matches.push({ line_key: row.line_key, quantity });
    }
    if ([...available.values()].every(item => item.quantity === 0)) return matches;
}

export function matchReceipt(source, text) {
    const items = receiptItems(text);
    if (!items.length) return [];
    const orders = new Map();
    const keys = new Set();
    for (const row of source) {
        if (!row.order_number) continue;
        if (!row.line_key || keys.has(row.line_key)) return [];
        keys.add(row.line_key);
        if (!orders.has(row.order_number)) orders.set(row.order_number, []);
        orders.get(row.order_number).push(row);
    }
    const matches = [...orders.values()].map(rows => matchOrder(rows, items)).filter(Boolean);
    return matches.length === 1 ? matches[0] : [];
}
