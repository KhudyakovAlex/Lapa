// Снимок открытой страницы. В отчёт попадают только отдельные поля, без HTML и ссылок с параметрами сессии.
function readOrderPage(onItem) {
    const url = new URL(location.href);
    const host = url.hostname.replace(/^www\./, '');
    const path = url.pathname.replace(/\/$/, '');
    const result = { rows: [] };
    const clean = text => text?.replace(/\s+/g, ' ').trim() || '';
    const visible = node => node.getClientRects().length && getComputedStyle(node).visibility === 'visible';
    const find = (root, selector) => [...root.querySelectorAll(selector)].filter(visible);
    const lines = node => (node.innerText || '').split('\n').map(clean).filter(Boolean);
    const money = /^\d[\d ]*(?:[.,]\d{1,2})?\s*₽$/;
    const productLink = 'a[href*="/item/"], a[href*="/product/"], a[href*="/catalog/"]';

    function closestBlock(start, accepts) {
        for (let node = start; node && node !== document.body; node = node.parentElement) {
            if (accepts(node)) return node;
        }
    }

    function textMarkers(pattern) {
        const markers = new Set();
        const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
        while (walker.nextNode()) {
            const node = walker.currentNode.parentElement;
            if (pattern.test(clean(walker.currentNode.data)) && visible(node)) markers.add(node);
        }
        return [...markers];
    }

    // Кандидаты, а не гарантированно постоянные ключи. Исключаем служебные ID интерфейса.
    function inspect(root) {
        const ids = new Set();
        const attributes = new Set();
        for (const element of [root, ...root.querySelectorAll('*')]) {
            for (const { name, value } of element.attributes) {
                if (/^data-[a-z-]+$/.test(name) && !name.startsWith('data-v-')) attributes.add(name);
                const identifier = /^data-(?:test-rid|rid|srid|(?:order|order-item|posting|delivery|shipment|position|item|product|sku|nm|chrt|purchase|basket|goods|detail|line)-?(?:id|number|uid)|sku|nm)$/i;
                if (identifier.test(name) && /^[a-z0-9._:-]{1,120}$/i.test(value)) ids.add(name + '=' + value);
            }
        }
        return { ids: [...ids].sort(), attributes: [...attributes].sort() };
    }

    function product(link) {
        if (!link) return {};
        const target = new URL(link.href);
        const targetHost = target.hostname.replace(/^(www|m)\./, '');
        if (target.protocol !== 'https:' || target.port || target.username || target.password) return {};
        if (targetHost !== host && !(host === 'wildberries.ru' && targetHost === 'wb.ru')) return {};
        if (host === 'aliexpress.ru') {
            const id = target.pathname.match(/^\/item\/(?:\d+_)?(\d+)\.html$/)?.[1];
            const variant = target.searchParams.get('sku_id');
            return { id, variant: /^\d+$/.test(variant) ? variant : undefined };
        }
        if (host === 'wildberries.ru') {
            const id = target.pathname.match(/^\/catalog\/(\d+)\/detail\.aspx$/)?.[1];
            const variant = target.searchParams.get('size');
            return { id, variant: /^\d+$/.test(variant) ? variant : undefined };
        }
        return { id: target.pathname.match(/^\/products?\/(?:[^/]+-)?(\d+)\/?$/)?.[1] };
    }

    function unique(values) {
        return [...new Set(values.filter(Boolean))];
    }

    function articles(text) {
        return text.map((line, i) => line.match(/^Артикул(?: товара)?(?:\s*:\s*|\s+)(\d{1,40})$/i)?.[1]
            || (/^Артикул(?: товара)?:?$/i.test(line) && /^\d{1,40}$/.test(text[i + 1]) ? text[i + 1] : undefined));
    }

    function labelledQuantities(text) {
        return text.flatMap((line, i) => {
            const inline = line.match(/^Количество(?: товара)?\s*:\s*(\d{1,5})(?:\s*шт\.?)?$/i);
            const separate = /^Количество(?: товара)?:?$/i.test(line)
                && text[i + 1]?.match(/^(\d{1,5})(?:\s*шт\.?)?$/i);
            const quantity = inline?.[1] ?? separate?.[1];
            return quantity ? [String(Number(quantity))] : [];
        });
    }

    function articleSource(id, links, labels, attributes) {
        if (!id) return;
        if (links.includes(id)) return 'link';
        if (labels.includes(id)) return 'label';
        if (attributes.includes(id)) return 'attribute';
    }

    function ozonProductLinks(block, title) {
        const selector = 'a[href*="/product/"], a[href*="/products/"]';
        const direct = find(block, selector).map(link => product(link).id).filter(Boolean);
        if (direct.length || !title) return direct;
        // Соседняя ссылка должна принадлежать той же позиции. Выше родителя могут быть рекомендации.
        const node = block.parentElement;
        if (!node || node === document.body || lines(node).filter(line => /^Продавец(?: |$)/i.test(line)).length !== 1) return [];
        const links = find(node, selector);
        const ids = unique(links.map(link => product(link).id));
        if (ids.length !== 1) return [];
        return links.some(link => product(link).id === ids[0] && (clean(link.innerText) === title
            || find(link, 'img[alt]').some(image => clean(image.alt) === title))) ? ids : [];
    }

    function orderList(shop, selector, getOrder) {
        const orders = new Map();
        for (const link of find(document, selector)) {
            const target = new URL(link.href);
            if (target.origin !== url.origin) continue;
            const order = getOrder(target);
            if (!order) continue;
            const row = orders.get(order) ?? { order, links: 0 };
            row.links++;
            const text = lines(link);
            row.status ??= text.find(line => /^(готов к выдаче|прош[её]л таможню|отправлен|в пути|получен|ожидает отправки|отмен[её]н|можно забирать|доставлен|заверш[её]н)$/i.test(line));
            row.amount ??= text.find(line => money.test(line));
            orders.set(order, row);
        }
        return { shop, list: true, rows: [...orders.values()] };
    }

    function aliOrder(order) {
        const page = lines(document.body);
        const summary = page.findIndex(line => /^Итого:?$/i.test(line));
        const total = page[summary + 1];
        const rows = [];
        const quantity = /^\d+ шт\.?$/i;
        const selector = 'a[href*="/item/"]';
        // Фото и название вложены на разной глубине. В каждой позиции одно поле количества.
        const blocks = new Set();
        for (const marker of textMarkers(quantity)) {
            const block = closestBlock(marker, node => node.querySelector(selector) && lines(node).some(line => money.test(line)));
            if (!block || blocks.has(block)) continue;
            blocks.add(block);
            const text = lines(block);
            if (text.filter(line => quantity.test(line)).length !== 1 || text.some(line => /^Итого:?$/i.test(line))) continue;
            const links = find(block, selector);
            const link = links.find(a => clean(a.innerText)) || links[0];
            const item = product(link);
            if (!item.id) continue;
            const linked = links.map(product).filter(entry => entry.id);
            const variants = unique(linked.filter(entry => entry.id === item.id).map(entry => entry.variant));
            const group = closestBlock(block, node => node.querySelector('a[href*="/shop/"]'));
            const seller = group?.querySelector('a[href*="/shop/"]');
            rows.push({
                ...item, variant: variants.length === 1 ? variants[0] : item.variant,
                keyVariant: item.variant ?? '', uncertain: variants.length > 1 || linked.some(entry => entry.id !== item.id),
                title: clean(link.innerText), seller: clean(seller?.innerText).replace(/^Продавец:?\s*/i, ''),
                quantity: parseInt(text.find(line => quantity.test(line)), 10),
                price: text.find(line => money.test(line)), ...inspect(block),
            });
        }
        return {
            shop: 'AliExpress', order, rows,
            date: page.find(line => /^от \d{1,2} [а-яё]+( \d{4})?$/i.test(line)),
            status: page.find(line => /^(отправлен|готов к выдаче|заказ задерживается|ожидает в месте вручения|заказ заверш[её]н|заказ отмен[её]н|прош[её]л таможню)$/i.test(line)),
            total: summary >= 0 && money.test(total) ? total : undefined,
        };
    }

    function ozonNumber(target) {
        const order = target.searchParams.get('orderNumber') || target.searchParams.get('order');
        if (/^\d+-\d+$/.test(order)) return order;
    }

    function ozonStage(item) {
        // Этап бывает разбит на строки. Срок «Ожидаем …» под ним меняется независимо.
        for (let node = item; node && node !== document.body; node = node.parentElement) {
            const text = lines(node);
            if (text.filter(line => /^Продавец(?: |$)/i.test(line)).length > 1) return;
            const labels = text.join('\n').replace(/^В\s+(?:службе\s+доставки|пути)$/gim, 'В пути').split('\n');
            const stages = labels.filter(line => /^(Можно забирать|Получено|Отменено|В пути)(?: |$)/i.test(line));
            const dates = labels.filter(line => /^(Ожидаем|Доставим) /i.test(line));
            if (stages.length > 1 || dates.length > 1) return;
            if (stages.length || dates.length) return stages[0] || dates[0];
        }
    }

    function ozonOrder(order) {
        const page = lines(document.body);
        const rows = [];
        for (const marker of textMarkers(/^Продавец(?: |$)/i)) {
            const block = closestBlock(marker, node => lines(node).some(line => money.test(line)));
            if (!block) continue;
            const text = lines(block);
            if (text.filter(line => /^Продавец(?: |$)/i.test(line)).length !== 1 || text.includes('Чеки по заказу')) continue;
            const amount = text.find(line => money.test(line));
            // Формула количества должна стоять отдельно от названия («Лампа 2 шт.»).
            const packs = [...text.join('\n').matchAll(/^(\d{1,5})\s*(?:шт\.?\s*)?[xх×]\s*(\d[\d ]*(?:[,.]\d+)?\s*₽)$/gim)];
            const quantities = unique([...packs.map(pack => String(Number(pack[1]))), ...labelledQuantities(text)]);
            const cents = value => Math.round(Number(value.replace(/[\s₽]/g, '').replace(',', '.')) * 100);
            const mismatch = packs.length === 1 && Number(packs[0][1]) * cents(packs[0][2]) !== cents(amount);
            const titleLines = text.slice(text.indexOf(amount) + 1)
                .filter(line => /[a-zа-яё]{3}/i.test(line) && !/^(купить|повторить|напишите|написать|в корзину|оставить|оценить|вернуть)/i.test(line));
            const keyTitle = titleLines[0];
            const title = titleLines.find(line => !/^(артикул|количество|продавец)(?:\s|:|$)/i.test(line)) || keyTitle;
            const seller = text.find(line => /^Продавец /i.test(line))?.slice(9);
            const links = find(block, productLink);
            // Прежний парсер принимал только /product/ при вычислении ключа.
            const previousLink = links[0] && /^\/product\//.test(new URL(links[0].href).pathname) ? product(links[0]).id : undefined;
            const info = inspect(block);
            const sku = info.ids.find(value => /^data-sku(?:-?id)?=\d+$/.test(value));
            const previousId = previousLink || sku?.split('=')[1];
            const linkedIds = ozonProductLinks(block, title);
            const labels = articles(text);
            const attributes = info.ids.filter(value => /^data-(?:product-?id|sku(?:-?id)?)=\d{1,40}$/.test(value)).map(value => value.split('=')[1]);
            const ids = unique([...linkedIds, ...labels, ...attributes]);
            const id = ids.length === 1 ? ids[0] : previousId;
            onItem?.(rows.length, block);
            rows.push({
                id, keyId: previousId ?? '', title, keyTitle, seller, amount,
                articleSource: ids.length === 1 ? articleSource(id, linkedIds, labels, attributes) : undefined,
                uncertain: ids.length > 1 || quantities.length > 1 || packs.length > 1 || mismatch,
                quantity: quantities.length === 1 ? Number(quantities[0]) : undefined,
                price: packs.length === 1 ? packs[0][2] : undefined,
                status: ozonStage(block), ...info,
            });
        }
        return { shop: 'Ozon', order, rows, date: page.find(line => /^Заказ от \d/i.test(line)) };
    }

    function wbDelivery() {
        const rows = [];
        const menu = '[aria-label="Меню доставки товара"], [title="Меню доставки товара"]';
        const markers = find(document, menu);
        const stage = /^(В пути|Жд[её]т вас|Оформлен|Собран|Задерживается|В сортировочном центре|Отмен[её]н|Отменено|Заказ отмен[её]н)$/i;
        const anchors = markers.length ? markers : textMarkers(stage);
        const blocks = new Set();
        for (const anchor of anchors) {
            const card = closestBlock(anchor, node => node.querySelector('img') && lines(node).some(line => money.test(line)));
            if (!card) continue;
            const delivery = closestBlock(card, node => lines(node).some(line => stage.test(line)));
            const block = delivery && delivery.querySelectorAll(menu).length <= 1 ? delivery : card;
            if (blocks.has(block) || block.querySelectorAll(menu).length > 1) continue;
            blocks.add(block);
            const text = lines(block);
            if (text.some(line => /^Итого|Код получения/i.test(line))) continue;
            const stages = text.filter(line => stage.test(line));
            const quantities = unique(labelledQuantities(text));
            const status = stages.length === 1 ? stages[0] : undefined;
            const image = find(block, 'img[alt]').find(img => clean(img.alt).length > 6);
            const title = clean(image?.alt);
            const links = find(block, productLink).map(product);
            const item = links[0] || {};
            const info = inspect(block);
            const linkedIds = links.map(link => link.id);
            const labels = articles(text);
            const attributes = info.ids.filter(value => /^data-nm(?:-?id)?=\d{1,40}$/i.test(value)).map(value => value.split('=')[1]);
            const ids = unique([...linkedIds, ...labels, ...attributes]);
            const imageId = (image?.currentSrc || image?.src)?.match(/\/vol\d+\/part\d+\/(\d+)\/images\//)?.[1];
            const id = ids.length === 1 ? ids[0] : undefined;
            const variants = unique(links.filter(link => link.id === id).map(link => link.variant));
            onItem?.(rows.length, block, image);
            rows.push({ title, status, amount: text.find(line => money.test(line)), variant: variants[0] ?? item.variant,
                quantity: quantities.length === 1 ? Number(quantities[0]) : undefined,
                id: id || imageId, articleSource: articleSource(id, linkedIds, labels, attributes),
                fromImage: !id && !!imageId, uncertain: ids.length > 1 || variants.length > 1 || quantities.length > 1
                    || (!!id && !!imageId && id !== imageId), ...info });
        }
        return { shop: 'Wildberries', rows };
    }

    if (url.protocol !== 'https:' || url.port) return result;
    if (host === 'ozon.ru') {
        if (path === '/my/orderlist') return orderList('Ozon', 'a[href*="/my/orderdetails/"]', ozonNumber);
        if (path === '/my/orderdetails' && ozonNumber(url)) return ozonOrder(ozonNumber(url));
    }
    if (host === 'aliexpress.ru') {
        if (path === '/order-list') return orderList('AliExpress', 'a[href*="/order-list/"]', target => target.pathname.match(/^\/order-list\/(\d+)\/?$/)?.[1]);
        const order = path.match(/^\/order-list\/(\d+)$/)?.[1];
        if (order) return aliOrder(order);
    }
    if (host === 'wildberries.ru' && path === '/lk/myorders/delivery') return wbDelivery();
    return result;
}

readOrderPage();
