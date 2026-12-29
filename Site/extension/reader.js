// Выполняется в изолированном контексте вкладки товара.
async function readOffer(shop, expectedPath, quick = false) {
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
        const days = text.match(/(?:через\s+)?(\d{1,3})(?:\s*[-–—]\s*(\d{1,3}))?\s*(?:дня|дней|день|дн\.)/i);
        if (days) {
            const from = Number(days[1]);
            const to = Number(days[2] ?? days[1]);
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
            const now = new Date();
            const today = Date.UTC(now.getFullYear(), now.getMonth(), now.getDate());
            const month = months.indexOf(date[3]);
            const year = now.getFullYear() + Number(month < now.getMonth());
            const from = (Date.UTC(year, month, Number(date[1])) - today) / 86400000;
            const to = from + Number(date[2] ?? date[1]) - Number(date[1]);
            if (from >= 0 && from <= to && to <= 180) return { delivery_from: from, delivery_to: to };
        }
        return {};
    }

    const attempts = quick ? 5 : 24;
    for (let i = 0; i < attempts; i++) {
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
        if ((i >= (quick ? 1 : 3) && values.size && result.delivery_from != null) || i === attempts - 1) {
            return Object.keys(result).length ? result : unavailable;
        }
        await new Promise(resolve => setTimeout(resolve, 300));
    }
}
