// Выполняется в изолированном контексте вкладки товара.
async function readOffer(shop, expectedPath, quick = false, expectedSku = null) {
    const [product, prices, deliveries] = {
        ozon: [/^\/products?\/[^/]*\d+\/?$/, '[data-widget="webPrice"]',
            '[data-widget="webDelivery"], [data-widget="webDeliverySummary"], [data-widget="webDeliveryInfo"]'],
        wb: [/^\/catalog\/\d+\/detail\.aspx/i, '.price-block__final-price, .product-page__price-block, [class*="priceBlockWalletPrice"]',
            '.product-page__delivery, [class*="deliveryInfo"], [class*="deliveryDate"]'],
        aliexpress: [/^\/item\/\d+\.html/, '[class*="price--currentPrice"], [data-pl="product-price"], [class*="Price_ProductPrice"]',
            '[data-pl="product-delivery"], [class*="delivery--"], [class*="Delivery_Delivery"]'],
    }[shop];
    const unavailable = { message: 'Проверьте вкладку товара и нажмите «Считать ещё раз».' };
    if (!product.test(expectedPath)) return unavailable;

    function currentPriceText(node) {
        const parts = [];
        const walker = document.createTreeWalker(node, NodeFilter.SHOW_TEXT);
        while (walker.nextNode()) {
            let element = walker.currentNode.parentElement;
            while (element && node.contains(element)) {
                const style = getComputedStyle(element);
                if (!element.getClientRects().length || style.visibility !== 'visible' ||
                    style.textDecorationLine.includes('line-through') || element.matches('s, del')) break;
                element = element.parentElement;
            }
            if (!element || !node.contains(element)) parts.push(walker.currentNode.data.trim());
        }
        return parts.join(' ');
    }

    function visibleText(selector) {
        return Array.from(document.querySelectorAll(selector))
            .filter(node => node.getClientRects().length && getComputedStyle(node).visibility === 'visible')
            .map(node => selector === prices ? currentPriceText(node) : node.innerText).join('\n');
    }

    function delivery(text) {
        const days = text.match(/(?:^|[^\d])(?:(от|до|через|за|с)\s+)?(\d{1,3})(?:\s*(?:[-–—]|до|по)\s*(\d{1,3}))?\s*(?:дня|дней|день|дн\.?)(?![а-я])/i);
        if (days) {
            const from = Number(days[2]);
            const to = Number(days[3] ?? days[2]);
            if (!days[3] && days[1]?.toLowerCase() === 'от') return { delivery_from: from, delivery_to: null };
            if (!days[3] && days[1]?.toLowerCase() === 'до') return { delivery_from: null, delivery_to: to };
            if (from <= to) return { delivery_from: from, delivery_to: to };
        }
        const relative = text.toLowerCase().match(/сегодня|послезавтра|завтра/);
        if (relative) {
            const count = ['сегодня', 'завтра', 'послезавтра'].indexOf(relative[0]);
            return { delivery_from: count, delivery_to: count };
        }
        const months = 'января февраля марта апреля мая июня июля августа сентября октября ноября декабря'.split(' ');
        const date = text.toLowerCase().match(/(\d{1,2})(?:\s*[-–—]\s*(\d{1,2}))?\s+([а-я]+)/);
        if (date && months.includes(date[3])) {
            const [day, currentMonth, currentYear] = new Intl.DateTimeFormat('ru-RU', {
                timeZone: 'Europe/Moscow', day: 'numeric', month: 'numeric', year: 'numeric',
            }).format(new Date()).split('.').map(Number);
            const today = Date.UTC(currentYear, currentMonth - 1, day);
            const month = months.indexOf(date[3]);
            const year = currentYear + Number(month < currentMonth - 1);
            const from = (Date.UTC(year, month, Number(date[1])) - today) / 86400000;
            const to = from + Number(date[2] ?? date[1]) - Number(date[1]);
            if (from >= 0 && from <= to && to <= 180) return { delivery_from: from, delivery_to: to };
        }
        return {};
    }

    function details() {
        const body = document.body.innerText;
        const page = body.split(/Рекомендуем также|Похожие товары|Продавец рекомендует/i)[0];
        const result = {};
        let productText = page;
        if (shop === 'ozon') {
            const sku = expectedPath.match(/(\d+)\/?$/)[1];
            const link = Array.from(document.querySelectorAll('a[href*="/reviews"]')).find(node =>
                node.getClientRects().length && node.pathname.match(/(?:-|\/)(\d+)\/reviews\/?$/)?.[1] === sku &&
                /отзыв/i.test(node.innerText));
            if (link) productText = link.innerText;
        }
        const score = productText.match(/(?:^|\s)(?!\d[ \u00a0\u2009\u202f]\d{3}\s)([0-5](?:[.,]\d{1,2})?)[★·•|\s]+(\d+(?:[ \u00a0\u2009\u202f]\d{3})*)\s+(отзыв(?:а|ов)?|оцен(?:ка|ок|ки))(?=\s|$)/i);
        if (score && Number(score[1].replace(',', '.')) <= 5) {
            result.rating = score[1].replace(',', '.');
            if (/^отзыв/i.test(score[3])) result.reviews_count = Number(score[2].replace(/\s/g, ''));
        }
        const reviews = productText.match(/(?:^|\s)(\d+(?:[ \u00a0\u2009\u202f]\d{3})*)\s+отзыв(?:а|ов)?(?=\s|$)/i);
        if (reviews) result.reviews_count ??= Number(reviews[1].replace(/\s/g, ''));
        else if (/нет отзывов/i.test(productText) ||
            (shop === 'aliexpress' && !score && /Товар пока без\s+отзывов/i.test(body))) result.reviews_count = 0;
        const sales = page.match(/(?:^|\s)(\d+(?:[ \u00a0\u2009\u202f]\d{3})*)\s+(?:купили|продаж(?:и|а)?)(?=\s|$)/i);
        if (sales) result.sales_count = Number(sales[1].replace(/\s/g, ''));
        if (shop === 'ozon') {
            const seller = page.match(/^Магазин\n(?:[^\n]+ подписчик[а-я]*\n)?(?:.\n)?([^\n]+)\nПерейти\n([0-5](?:[.,]\d{1,2})?)$/im);
            if (seller) {
                result.seller = seller[1].trim();
                result.seller_rating = seller[2].replace(',', '.');
                result.seller_rating_percent = 0;
            }
        } else if (shop === 'wb') {
            const seller = page.match(/^([0-5](?:[.,]\d{1,2})?)\s+Рейтинг продавца\s*$/im);
            if (seller) {
                result.seller_rating = seller[1].replace(',', '.');
                result.seller_rating_percent = 0;
            }
        } else if (shop === 'aliexpress') {
            const rating = page.match(/(\d{1,3}(?:[.,]\d{1,2})?)%\s+рейтинг продавца/i);
            if (rating) {
                const store = page.match(/^([^\n]+)\n(?:(?:brand|official|в топе)\n)+[\d.,]+%\s+рейтинг продавца/im);
                if (store) result.seller = store[1].trim();
                result.seller_rating = rating[1].replace(',', '.');
                result.seller_rating_percent = 1;
            }
        }
        return result;
    }

    const attempts = quick ? 5 : 24;
    for (let i = 0; i < attempts; i++) {
        if (shop === 'aliexpress' && expectedSku && new URLSearchParams(location.search).get('sku_id') !== expectedSku) {
            return { message: 'Вариант AliExpress изменился. Откройте исходный вариант по ссылке.' };
        }
        if (location.pathname !== expectedPath || /captcha|капча|доступ ограничен/i.test(document.title)) return unavailable;
        const values = new Set();
        let priceText = visibleText(prices);
        let deliveryText = visibleText(deliveries);
        if (shop === 'ozon') {
            const page = document.body.innerText.split(/Рекомендуем также|Похожие товары/i)[0];
            const amount = /(\d+(?:[ \u00a0\u2009\u202f]\d{3})*(?:[.,]\d{1,2})?)\s*₽\s*за\s*1\s*шт/i;
            const unit = page.split(/Есть дешевле|Есть быстрее|В корзину/i)[0].match(amount)?.[1];
            // Ежемесячный платёж и предложения других продавцов не являются ценами за штуку.
            priceText = priceText.split(/0\s*%\s*до|частями|рассрочк|оплатить позже|есть дешевле|есть быстрее|покупайте за/i)[0]
                .replace(/(?:от\s*)?[\d\s.,]+₽\s*(?:в\s*|\/\s*)?(?:мес|недел|день|плат[её]ж)[а-я.]*/gi, ' ');
            if (unit) priceText += '\n' + unit + ' ₽';
            deliveryText = page.match(/Пункты выдачи Ozon\s*([^\n]+)/i)?.[1]
                || page.match(/Доставим\s+([^\n]+)/i)?.[1] || deliveryText;
        }
        for (const match of priceText.matchAll(/(\d+(?:[ \u00a0\u2009\u202f]\d{3})*(?:[.,]\d{1,2})?)\s*(?:₽|руб\.?)/gi)) {
            const value = Number(match[1].replace(/\s/g, '').replace(',', '.'));
            if (value > 0) values.add(value);
        }
        const result = delivery(deliveryText);
        if (values.size === 1 || (shop === 'ozon' && values.size)) result.price = Math.min(...values).toFixed(2);
        else if (values.size > 1) result.message = 'В карточке несколько цен. Укажите нужную вручную.';
        if ((i >= (quick ? 1 : 3) && values.size && (result.delivery_from != null || result.delivery_to != null)) || i === attempts - 1) {
            Object.assign(result, details());
            // На AliExpress отзывы могут появиться заметно позже цены.
            if (shop !== 'aliexpress' || result.reviews_count != null || i === attempts - 1) {
                const header = document.body.innerText.split(/Артикул|Добавить в корзину/i)[0].slice(0, 900);
                const city = /(?:^|\n)\s*(?:г\.\s*)?Ярославль(?:,|\s*(?:\n|$))/i;
                if (!city.test(header) && !city.test(deliveryText)) {
                    delete result.delivery_from;
                    delete result.delivery_to;
                    result.message = [result.message, 'Город не подтверждён. Проверьте Ярославль и укажите срок вручную.'].filter(Boolean).join(' ');
                }
                return Object.keys(result).length ? result : unavailable;
            }
        }
        await new Promise(resolve => setTimeout(resolve, 300));
    }
}
