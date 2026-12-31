import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';
import { matchReceipt } from '../../resources/js/purchase-receipt.js';
import { block, read } from '../Support/order-page.js';

const scripts = ['accounts', 'order-cards', 'purchases', 'ozon-receipt', 'wb-receipt', 'wb-receipt-search'].map(name =>
    readFileSync(new URL('../../extension/' + name + '.js', import.meta.url), 'utf8')).join('\n');
const title = 'Датчик движения Zigbee';
const book = 'Личная книга';

function storage() {
    const data = {};
    return {
        get: async key => ({ [key]: structuredClone(data[key]) }),
        set: async items => Object.assign(data, structuredClone(items)),
        remove: async key => delete data[key],
    };
}

function ozon(page) {
    const list = 'https://www.ozon.ru/my/orderlist/';
    const links = () => [block('', [], { href: 'https://www.ozon.ru/my/orderdetails/?orderNumber=' + page.order, path: '/my/orderdetails/' })];
    const receipt = ['Кассовый чек № 1', 'https://ozon.ru/', 'Приход', '1. ' + title, '2 x 150,01 ≡300,02',
        '2. Личная книга', '1 x 90,00 ≡90,00', 'ИТОГ ≡390,02'].join('\n');

    function order(url) {
        if (url === list) return read(list, block('', links()));
        const markers = [];
        function product(name, id, amount, quantity) {
            const seller = block('Продавец Фабрика');
            markers.push(seller);
            const line = block('', [seller, block(amount + ' ₽'), block(name), block('Артикул: ' + id), block(quantity)]);
            return block(page.status, [line]);
        }
        const first = page.order === '100-1';
        const body = block('Код получения 654321', [
            product(title, '123', first ? '150,01' : '300,02', first ? 'Количество: 1 шт.' : ''),
            product(book, '987', '90,00', 'Количество: 1 шт.'),
        ]);
        return read(url, body, markers);
    }
    return { list, links, order, receipt };
}

function aliexpress(page) {
    const list = 'https://aliexpress.ru/order-list';
    // Активный заказ книги остаётся общим признаком при появлении новой покупки.
    const links = () => [page.order.replace('-', ''), page.order.startsWith('100-') ? '1009' : '2009'].map(id => {
        const url = new URL(list + '/' + id);
        return block(page.status, [], { href: url.href, origin: url.origin, pathname: url.pathname, path: '/order-list/' });
    });
    function order(url) {
        if (url === list) return read(list, block('', links()));
        const personal = url.endsWith('9');
        const sku = personal ? '987' : '123';
        const product = block(personal ? book : title, [], {
            path: '/item/', href: 'https://aliexpress.ru/item/' + sku + '.html?sku_id=' + page.variant,
        });
        const seller = block('Продавец: Фабрика', [], { path: '/shop/', href: 'https://aliexpress.ru/shop/1' });
        const quantity = block(personal || page.order === '100-1' ? '1 шт.' : '2 шт.');
        const item = block('', [product, block(personal ? '90,00 ₽' : '150,01 ₽'), quantity]);
        return read(url, block(page.status, [block('', [seller, item])]), [quantity]);
    }
    return { list, links, order };
}

function wb(page) {
    const list = 'https://www.wildberries.ru/lk/myorders/delivery';
    const rid = () => 'test.delivery.' + page.order;
    function links() {
        return [rid(), 'test.delivery.' + page.order.slice(0, 3) + '-9'].map((value, i) => {
            const sku = i ? '987' : '123';
            const image = block('', [], { alt: i ? book : title });
            const link = block('', [], { path: '/catalog/', href: 'https://www.wildberries.ru/catalog/' + sku + '/detail.aspx?size=456' });
            const amount = i ? '90,00 ₽' : page.order === '100-1' ? '150,01 ₽' : '300,02 ₽';
            const card = block('', [image, link, block(amount), block('', [], { menu: true })]);
            return block(page.status, [card], {
                attributes: [{ name: 'data-test-rid', value }], getAttribute: name => name === 'data-test-rid' ? value : null,
            });
        });
    }
    function receipt() {
        const first = page.order === '100-1';
        const total = first ? '150.01' : '300.02';
        const tokens = ['Кассовый чек', 'Приход', 'wildberries.ru', 'Наименование', 'Цена, RUB', 'Кол.', 'Сумма, RUB',
            '1', title, rid(), '150.01', first ? '1' : '2', total, 'Итого', total];
        const document = { body: {}, createTreeWalker: () => ({ nextNode() {
            if (!tokens.length) return false;
            this.currentNode = { data: tokens.shift(), parentElement: block('') };
            return true;
        } }) };
        return runInNewContext(scripts + '\nreadWbReceipt()', {
            document, location: new URL('https://receipt.wb.ru/u/12/r/abc/123/def'),
            NodeFilter: { SHOW_TEXT: 4 }, getComputedStyle: () => ({ visibility: 'visible' }),
        });
    }
    return { list, links, receipt, order: () => read(list, block('Код получения 654321', links())) };
}

// Вместо настоящих вкладок Chrome даём расширению разметку вымышленных заказов.
export function marketBrowser(shop, status) {
    const page = { order: '100-1', status, variant: '456' };
    const { list, links, order, receipt } = { ozon, wb, aliexpress }[shop](page);

    const tabs = new Map();
    const env = {
        URL, crypto, TextEncoder, clearTimeout, setTimeout: (fn, delay) => delay <= 500 ? fn() : setTimeout(fn, delay),
        navigator: { locks: { request: (_, action) => action() } },
        location: new URL(list), document: { querySelectorAll: links },
        getComputedStyle: () => ({ visibility: 'visible' }),
        chrome: {
            storage: { local: storage(), session: storage() },
            tabs: {
                create: async options => {
                    const tab = { ...options, id: tabs.size + 1, status: 'complete' };
                    assert.equal(tab.active, false);
                    assert.ok(tab.url === list || links().some(item => item.href === tab.url));
                    tabs.set(tab.id, tab);
                    return tab;
                },
                get: async id => tabs.get(id),
                remove: async id => tabs.delete(id),
                query: async () => [{ id: 100, status: 'complete' }],
                onActivated: { addListener() {}, removeListener() {} },
            },
            scripting: { executeScript: async ({ target, files, func, args, world }) => {
                if (func?.name === 'readWbReceipt') return [{ result: receipt() }];
                const { url } = tabs.get(target.tabId);
                if (files?.[0] === 'order-reader.js') return [{ result: order(url) }];
                if (func?.name === 'accountHints') return [{ result: await func(...args) }];
                assert.equal(shop, 'ozon');
                if (world === 'MAIN') return [{ result: { link: 'https://ozon.ru/_action/downloadChequeV2?id=test' } }];
                if (files?.[0] === 'build/receipt.js') return [];
                // Вместо загрузки PDF даём текст. Правила сверки и распределения общие с расширением.
                const matches = matchReceipt(args[2], receipt);
                return [{ result: { quantities: matches.map(item => item.quantity) } }];
            } },
        },
    };
    const check = runInNewContext(scripts + '\ncheckAccount', env);
    const sender = { origin: 'http://localhost:8080', tab: { windowId: 7 } };
    async function run(user, expected, options = {}) {
        const result = await check({ user: String(user), shop, expected, ...options }, sender);
        assert.equal(tabs.size, 0);
        return structuredClone(result);
    }
    return { page, run };
}
