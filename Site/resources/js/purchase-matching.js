// Идентификаторы храним строками. Вручную принимаем прямые ссылки на товары и артикул Ozon.
export function purchaseReference(shop, input) {
    const text = input.trim();
    if (shop === 'ozon' && /^\d{1,40}$/.test(text)) return { product_id: text, variant: null };
    let url;
    try { url = new URL(text); }
    catch { return null; }
    if (url.protocol !== 'https:' || url.username || url.password || url.port) return null;
    const host = url.hostname.replace(/^(www|m)\./, '');
    let id, variants = [];
    if (shop === 'ozon' && host === 'ozon.ru') {
        id = url.pathname.match(/^\/products?\/(?:[^/]+-)?(\d{1,40})\/?$/)?.[1];
    } else if (shop === 'wb' && ['wildberries.ru', 'wb.ru'].includes(host)) {
        id = url.pathname.match(/^\/catalog\/(\d{1,40})\/detail\.aspx$/)?.[1];
        variants = url.searchParams.getAll('size');
    } else if (shop === 'aliexpress' && ['aliexpress.ru', 'aliexpress.com'].includes(host)) {
        id = url.pathname.match(/^\/item\/(?:\d+_)?(\d{1,40})\.html$/)?.[1];
        variants = url.searchParams.getAll('sku_id');
        if (!variants.length) return null;
    }
    if (!id || variants.length > 1 || (variants.length && !/^\d{1,40}$/.test(variants[0]))) return null;
    return { product_id: id, variant: variants[0] ?? null };
}

export function catalogIndex(shop, offers) {
    const index = new Map();
    for (const offer of offers) {
        if (typeof offer.url !== 'string' || !offer.url.includes('://')) continue;
        const reference = purchaseReference(shop, offer.url);
        if (!reference) continue;
        const key = reference.product_id + ':' + (reference.variant || '');
        if (!index.has(key)) index.set(key, new Set());
        index.get(key).add(offer.device_model_id);
    }
    return index;
}

export function matchModel(index, row) {
    const models = index.get(row.product_id + ':' + (row.variant || ''));
    return models?.size === 1 ? [...models][0] : null;
}

export function canMarkMatch(index, row) {
    return !row.selected && !row.ignored && !row.imported && !row.uncertain && !row.manualReference && row.quantitySource !== 'delivery' && !row.rule?.conflict && Boolean(row.model)
        && Number.isInteger(row.quantity) && row.quantity >= 1 && row.quantity <= 10000
        && row.model === matchModel(index, row);
}

export async function ignoreKey(scope, row) {
    const item = row.product_id ? [row.product_id, row.variant] : [row.line_key];
    const bytes = new TextEncoder().encode(JSON.stringify([scope, ...item]));
    const digest = await crypto.subtle.digest('SHA-256', bytes);
    return 'lapa.ignore.' + Array.from(new Uint8Array(digest), byte => byte.toString(16).padStart(2, '0')).join('');
}

// Подсказка по названию никогда не подставляет модель и не разрешает групповую отметку.
export function possibleDevice(row) {
    if (/orange\s*pi|raspberry\s*pi|micro[- ]?sd|карта памяти sd|блок питания.*(?:5\s*[вv]|usb)|корпус.*контроллер|zig[ -]?bee.*(?:стик|dongle|координатор)|(?:стик|dongle|координатор).*zig[ -]?bee/i.test(row.title)) return true;
    return /zig[ -]?bee|зигби|matter|умн\S* (?:ламп|датчик|выключател|розетк|кнопк)|лампочк|датчик (?:движения|открытия|протечки)/i.test(row.title)
        && !/bluetooth|координатор|coordinator|dongle|адаптер usb|usb[- ]стик|шлюз|хаб(?:\s|$)|\bthread\b|433(?:[.,]\d+)?\s*(?:мгц|mhz)/i.test(row.title);
}

const ruleKey = row => JSON.stringify([row.product_id, row.variant || '', row.seller || '']);

export async function reviewRows(scope, index, importedRows, source, storage = localStorage, rules = []) {
    const history = new Map(rules.map(rule => [ruleKey(rule), rule]));
    const titles = new Map();
    for (const rule of rules) {
        const key = JSON.stringify([rule.title, rule.seller]);
        titles.set(key, titles.has(key) || rule.conflict ? null : rule);
    }
    return Promise.all(source.map(async item => {
        const currentIgnore = await ignoreKey(scope, item);
        const previousIgnore = Object.hasOwn(item, 'previousProduct') ? await ignoreKey(scope, {
            ...item, product_id: item.previousProduct, variant: item.previousVariant,
        }) : currentIgnore;
        const ignore = storage.getItem(previousIgnore) ? previousIgnore : currentIgnore;
        const previous = importedRows[item.line_key];
        const conflict = item.articleSource === 'card' && previous?.product_id && previous.product_id !== item.product_id;
        const row = previous ? { ...item, product_id: previous.product_id, quantity: previous.quantity,
            uncertain: Boolean(item.uncertain || conflict) } : item;
        const rule = history.get(ruleKey(row));
        const match = rule?.conflict || row.uncertain ? null : matchModel(index, row);
        const remembered = rule && !rule.conflict && !row.uncertain ? rule.device_model_id : null;
        const imported = previous?.device_model_id;
        const manualSku = scope[1] === 'ozon' && !row.product_id;
        const titleHint = manualSku && !row.uncertain ? titles.get(JSON.stringify([row.title, row.seller])) : null;
        return { ...row, evidence: conflict ? { ...item, uncertain: true } : item, shop: scope[1], match, ignore, imported, rule, titleHint, currentIgnore, manualSku,
            manualReference: (scope[1] === 'ozon' || scope[1] === 'wb') && (item.fromImage || item.uncertain || !item.product_id),
            model: imported || match || remembered,
            possible: !match && (!!rule || !!titleHint || !!row.uncertain || possibleDevice(row)), ignored: Boolean(storage.getItem(ignore)) };
    }));
}

const activeStatuses = new Set(['Оформлен', 'Собран', 'Ожидает отправки', 'Ожидаем', 'Доставим',
    'Задерживается', 'Заказ задерживается', 'Отправлен', 'В пути', 'В сортировочном центре',
    'Прошёл таможню', 'Готов к выдаче', 'Ждёт вас', 'Можно забирать', 'Ожидает в месте вручения']);

export const diagnosticLabels = {
    seller: 'Продавец неизвестен, нужна ручная сверка',
    ready: 'Автосоздание', permission: 'Нужно разрешение', imported: 'В учёте', ignored: 'Исключено',
    duplicate: 'Неоднозначный ключ строки', article: 'Артикул не прочитан', photo: 'Артикул только по фото',
    variant: 'Вариант не прочитан', conflict: 'Конфликт данных о товаре', catalog: 'Нет однозначной модели',
    history: 'Нет подтверждённой партии этого товара и продавца', title: 'Изменилось название',
    status: 'Нет подтверждённого активного статуса', quantity: 'Неясное или недопустимое количество',
    amount: 'Нет подтверждённой суммы', unrelated: 'Нет признаков товара Лапы', repeat: 'Повторное чтение не подтвердило статус',
    limit: 'Превышен лимит экземпляров за пакет импорта',
};

export const cardIssues = {
    duplicate: 'Площадка вернула разные данные одной позиции. Сверьте вручную',
    loading: 'Заказ не загрузился', changed: 'Строка или вкладка изменилась',
    ambiguous: 'Несколько названий в позиции', control: 'Нет отдельного названия или фото для перехода',
    missing: 'Карточка не показала артикул', title: 'Отличается название в карточке',
    link: 'Ссылка карточки не подтверждена', conflict: 'Артикулы расходятся',
    limit: 'Достигнут лимит проверки карточек', unavailable: 'Карточка недоступна',
    redirect: 'Площадка открыла поиск вместо карточки',
};

export function purchaseEvidence(row) {
    const articles = {
        card: 'Артикул из карточки товара · ' + row.product_id,
        link: 'Артикул из ссылки в заказе',
        label: 'Артикул указан в заказе',
        attribute: 'Артикул из атрибута позиции',
    };
    const article = row.uncertain ? 'Данные строки противоречат друг другу'
        : row.fromImage ? 'Артикул только по фото'
        : articles[row.articleSource] || (row.product_id ? 'Артикул из строки заказа' : 'Площадка не показала артикул');
    const quantity = row.receiptConflict ? 'Чек WB расходится с данными доставки или другого чека'
        : row.quantitySource === 'receipt' ? 'Упаковок по чеку WB — ' + row.quantity
        : row.quantitySource === 'ozon-receipt' ? 'Упаковок по чеку Ozon — ' + row.quantity
        : row.quantitySource === 'delivery' ? 'Количество не указано · для сверки 1 упаковка на доставку WB'
        : Number.isInteger(row.quantity) && row.quantity > 0 ? 'Упаковок в заказе — ' + row.quantity : 'Площадка не показала количество упаковок';
    return [article, cardIssues[row.cardIssue], quantity].filter(Boolean).join(' · ');
}

function repeatBlock(row) {
    if (row.fromImage) return 'photo';
    const rule = row.rule;
    if (rule?.conflict || row.uncertain) return 'conflict';
    if (!row.product_id || row.manualSku) return 'article';
    if (row.shop === 'aliexpress' && !row.variant) return 'variant';
    if (!row.match) return 'catalog';
    if (!rule) return 'history';
    if (!row.seller?.trim()) return 'seller';
    if (!rule.eligible || row.match !== rule.device_model_id) return 'conflict';
    if (rule.title !== row.title) return 'title';
    if (!activeStatuses.has(row.status)) return 'status';
    if (row.quantitySource === 'delivery' || !Number.isInteger(row.quantity) || row.quantity < 1 || row.quantity * rule.units_per_pack > 10000) return 'quantity';
    const total = Math.round(Number(row.amount ?? row.price) * 100) * (row.amount == null ? row.quantity : 1);
    if (!(total > 0) || total > Math.min(999999999999, 9999999999 * row.quantity * rule.units_per_pack)) return 'amount';
    return rule.trusted ? 'ready' : 'permission';
}

// Сопоставление выполняем до отправки. Для известных строк берём свежие значения до подстановки данных учёта.
export function reconciliation(rows, source, imported) {
    const observations = [], repeats = [], diagnostics = [];
    const keys = new Set(), duplicate = new Set();
    for (const { line_key } of source) {
        if (keys.has(line_key)) duplicate.add(line_key);
        keys.add(line_key);
    }
    for (const [i, row] of rows.entries()) {
        const { line_key, quantity, quantitySource, price, amount, status, title, product_id, variant, seller, order_number } = source[i];
        const code = duplicate.has(line_key) ? 'duplicate' : row.ignored ? 'ignored' : row.uncertain ? 'conflict' : row.imported ? 'imported'
            : !row.match && !row.possible && !row.rule ? 'unrelated' : repeatBlock(row);
        diagnostics.push({ row, code });
        if (code === 'duplicate' || code === 'ignored' || row.uncertain) continue;
        if (row.imported) {
            const observedQuantity = quantitySource === 'delivery' ? null : quantity;
            if (observedQuantity != null || amount != null) {
                observations.push({ line_key, review_revision: imported[line_key].review_revision, quantity: observedQuantity, price, amount });
            }
            continue;
        }
        if (code !== 'ready') continue;
        repeats.push({ line_key, order_number, product_id, variant, seller, quantity, price, amount, title, status });
    }
    return { observations, repeats, diagnostics };
}

export function suggestions(rows) {
    return rows.filter(row => !row.ignored && !row.imported && (row.match || row.possible));
}

export function selectedRows(rows) {
    return rows.filter(row => row.selected && !row.ignored && !row.imported).map(row => ({
        line_key: row.line_key, device_model_id: row.model, title: row.title,
        order_number: row.order_number, product_id: row.product_id, variant: row.variant,
        seller: row.seller, quantity: row.quantity, price: row.price, amount: row.amount, status: row.status,
    }));
}
