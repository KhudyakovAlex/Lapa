import { test } from 'node:test';
import assert from 'node:assert/strict';
import { block, read } from '../Support/order-page.js';

test('AliExpress сохраняет разные варианты товара с парными ссылками на фото и название', () => {
    const markers = [];
    function item(sku) {
        const link = { href: 'https://m.aliexpress.ru/item/1_123.html?sku_id=' + sku, path: '/item/' };
        const quantity = block('2 шт.');
        markers.push(quantity);
        return block('', [block('', [], link), block('', [block('Лампа', [], link), block('150,00 ₽'), quantity])]);
    }
    const seller = block('Продавец: Магазин', [], { href: 'https://aliexpress.ru/shop/1', path: '/shop/' });
    const group = block('', [seller, item('12000000000000001'), item('12000000000000002')]);
    const body = block('', [group, block('Итого:'), block('620 ₽')]);
    const result = read('https://aliexpress.ru/order-list/1234', body, markers);
    assert.deepEqual(Array.from(result.rows, row => [row.id, row.variant, row.quantity, row.price, row.seller]), [
        ['123', '12000000000000001', 2, '150,00 ₽', 'Магазин'],
        ['123', '12000000000000002', 2, '150,00 ₽', 'Магазин'],
    ]);
    assert.equal(result.total, '620 ₽');
});

test('WB различает одинаковые строки по rid и исключает лишние данные', () => {
    function item(rid, status = 'В пути') {
        const image = block('', [], { alt: 'Умный датчик', src: 'https://example.org/vol12/part123/123456/images/big/1.webp' });
        const card = block('', [image, block('350 ₽'), block('', [], { menu: true })]);
        return block('', [card, block(status)], {
            attributes: [{ name: 'data-test-rid', value: rid }, { name: 'data-state', value: 'private' }],
        });
    }
    const body = block('Код получения 999999', [item('test.0.0'), item('test.0.1')]);
    const result = read('https://www.wildberries.ru/lk/myorders/delivery', body);
    assert.deepEqual(Array.from(result.rows, row => [row.id, row.status, row.ids[0]]), [
        ['123456', 'В пути', 'data-test-rid=test.0.0'], ['123456', 'В пути', 'data-test-rid=test.0.1'],
    ]);
    assert.doesNotMatch(JSON.stringify(result), /private|999999/);
    const changed = read('https://www.wildberries.ru/lk/myorders/delivery',
        block('', [item('test.0.0', 'Отменён'), item('test.0.1', 'В пути\nОтменён')]));
    assert.deepEqual(Array.from(changed.rows, row => row.status), ['Отменён', undefined]);
});

test('Ozon объединяет ссылки на заказ, сохраняя количество ссылок', () => {
    const link = { href: 'https://www.ozon.ru/my/orderdetails/?orderNumber=123-45', path: '/my/orderdetails/' };
    const body = block('', [block('', [], link), block('', [], link)]);
    const result = read('https://www.ozon.ru/my/orderlist/', body);
    assert.equal(result.rows.length, 1);
    assert.equal(result.rows[0].links, 2);
});

test('Ozon отличает заказанное количество от надписи на упаковке', () => {
    const seller = block('Продавец Магазин');
    const item = block('', [seller, block('1 200 ₽'), block('3 x 400 ₽'), block('Лампа 1 шт.')]);
    const body = block('Заказ от 12 мая', [block('Можно забирать', [item])]);
    const { rows } = read('https://www.ozon.ru/my/orderdetails/?order=123-45', body, [seller]);
    assert.equal(rows[0].quantity, 3);
    assert.equal(rows[0].price, '400 ₽');
    assert.equal(rows[0].status, 'Можно забирать');
    assert.equal(rows[0].title, 'Лампа 1 шт.');
});

test('Ozon отличает отдельную разбивку с единицами от названия и блокирует неверное произведение', () => {
    function product(detail) {
        const seller = block('Продавец Магазин');
        const item = block('', [seller, block('600 ₽'), block(detail), block('Лампа')]);
        return read('https://www.ozon.ru/my/orderdetails/?order=123-45', block('', [item]), [seller]).rows[0];
    }
    assert.equal(product('2 шт. × 300 ₽').quantity, 2);
    assert.equal(product('2 шт. × 300 ₽').uncertain, false);
    assert.equal(product('3 шт. × 300 ₽').uncertain, true);
    assert.equal(product('Лампа 2 шт. × 300 ₽').quantity, undefined);
});

test('Ozon и WB читают явный артикул из строки заказа и отмечают противоречие', () => {
    const seller = block('Продавец Магазин');
    const item = block('', [seller, block('800 ₽'), block('Лампа 1 шт.'), block('Артикул: 123'), block('Количество: 2 шт.')]);
    const ozon = read('https://www.ozon.ru/my/orderdetails/?order=123-45', block('', [item]), [seller]).rows[0];
    assert.equal(ozon.id, '123');
    assert.equal(ozon.keyId, '');
    assert.equal(ozon.quantity, 2);

    const image = block('', [], { alt: 'Умный датчик', src: 'https://example.org/vol12/part123/123/images/big/1.webp' });
    const card = block('', [image, block('Артикул: 124'), block('350 ₽'), block('', [], { menu: true })]);
    const wb = read('https://www.wildberries.ru/lk/myorders/delivery', block('', [block('В пути', [card])])).rows[0];
    assert.equal(wb.id, '124');
    assert.equal(wb.fromImage, false);
    assert.equal(wb.uncertain, true);
});

test('Ozon берёт соседнюю ссылку с названием позиции и не меняет прежний ключ', () => {
    const sellers = [];
    function parcel(title, linkTitle) {
        const seller = block('Продавец Магазин');
        sellers.push(seller);
        const card = block('', [seller, block('800 ₽'), block('Количество:\n2 шт.'), block(title)]);
        return block('В пути', [card, block(linkTitle, [], {
            href: 'https://www.ozon.ru/products/lamp-123/', path: '/products/',
        })]);
    }
    const first = parcel('Лампа первая', 'Лампа первая');
    const second = parcel('Лампа вторая', 'Похожая лампа');
    const unsafe = parcel('Лампа третья', 'Чехол');
    const recommendations = block('Лампа третья', [], {
        href: 'https://www.ozon.ru/product/lamp-999/', path: '/product/',
    });
    const body = block('', [first, second, block('', [unsafe, recommendations])]);
    const { rows } = read('https://www.ozon.ru/my/orderdetails/?order=123-45', body, sellers);
    assert.deepEqual(Array.from(rows, row => [row.id, row.keyId, row.keyTitle, row.title, row.quantity, row.articleSource]), [
        ['123', '', 'Количество:', 'Лампа первая', 2, 'link'],
        [undefined, '', 'Количество:', 'Лампа вторая', 2, undefined],
        [undefined, '', 'Количество:', 'Лампа третья', 2, undefined],
    ]);
});

test('WB связывает ссылку с одной доставкой и читает явное количество упаковок', () => {
    const image = block('', [], { alt: 'Умный датчик', src: 'https://example.org/vol12/part123/123/images/big/1.webp' });
    const link = block('Умный датчик', [image], { href: 'https://www.wb.ru/catalog/123/detail.aspx?size=456', path: '/catalog/' });
    const card = block('', [link, block('Количество: 2 шт.'), block('350 ₽'), block('', [], { menu: true })]);
    const wb = read('https://www.wildberries.ru/lk/myorders/delivery', block('', [block('В пути', [card])])).rows[0];
    assert.deepEqual([wb.id, wb.variant, wb.quantity, wb.articleSource, wb.fromImage, wb.uncertain], ['123', '456', 2, 'link', false, false]);
});

test('Ozon берёт этап конкретной посылки, а не срок под заголовком', () => {
    const sellers = [];
    function parcel(header) {
        const seller = block('Продавец Магазин');
        sellers.push(seller);
        return block(header, [block('Ожидаем завтра'), block('', [seller, block('400 ₽'), block('Датчик')])]);
    }
    const body = block('', [parcel('В службе\nдоставки'), parcel('В\nпути'), parcel('В службе доставки'),
        parcel('Можно забирать'), parcel(''), parcel('Отменено\nВ пути')]);
    const { rows } = read('https://www.ozon.ru/my/orderdetails/?order=123-45', body, sellers);
    assert.deepEqual(Array.from(rows, row => row.status),
        ['В пути', 'В пути', 'В пути', 'Можно забирать', 'Ожидаем завтра', undefined]);
});
