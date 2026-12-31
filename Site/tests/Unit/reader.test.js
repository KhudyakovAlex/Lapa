import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

const source = readFileSync(new URL('../../extension/reader.js', import.meta.url), 'utf8');

async function read(shop, pathname, innerText, links = [], delivery = '', sku = null, search = '') {
    const document = {
        body: { innerText },
        querySelectorAll: selector => selector.startsWith('a[') ? links :
            /delivery/i.test(selector) ? [{ innerText: delivery, getClientRects: () => [1] }] : [],
    };
    const reader = runInNewContext(source + '\nreadOffer', {
        document, location: { pathname, search }, setTimeout: resolve => resolve(),
        URLSearchParams, getComputedStyle: () => ({ visibility: 'visible' }),
    });
    return reader(shop, pathname, false, sku);
}

test('Для Ярославля сохраняются границы срока, в другом городе срок не переносится', async () => {
    const path = '/catalog/123/detail.aspx';
    for (const [label, from, to] of [['от 3 дней', 3, null], ['до 5 дней', null, 5], ['2–4 дня', 2, 4], ['сегодня', 0, 0]]) {
        const result = await read('wb', path, 'Ярославль\nЛампа', [], label);
        assert.deepEqual([result.delivery_from, result.delivery_to], [from, to]);
    }
    const other = await read('wb', path, 'Москва\nЛампа', [], 'завтра');
    assert.equal(other.delivery_from, undefined);
    assert.match(other.message, /Ярославль/);
});

test('AliExpress не переносит данные изменившегося или пропавшего варианта', async () => {
    for (const query of ['?sku_id=2', '']) {
        const result = await read('aliexpress', '/item/123.html', '5 • 9 отзывов', [], '', '1', query);
        assert.match(result.message, /Вариант/);
        assert.equal(result.rating, undefined);
    }
});

test('Ozon берёт отзывы нужного артикула и отдельно читает рейтинг магазина', async () => {
    const link = (id, innerText) => ({
        pathname: '/product/switch-' + id + '/reviews/', innerText, getClientRects: () => [1],
    });
    const result = await read('ozon', '/product/1911262595/', '5 • 99 отзывов\nМагазин\nNEYROSYNC\nПерейти\n4.8',
        [link(21911262595, '5 • 99 отзывов'), link(1911262595, '4.8 • 3 162 отзыва')]);
    assert.equal(result.rating, '4.8');
    assert.equal(result.reviews_count, 3162);
    assert.equal(result.seller_rating, '4.8');
});

test('WB различает оценку магазина, рейтинг товара и отзывы', async () => {
    const path = '/catalog/413302658/detail.aspx';
    const seller = await read('wb', path, 'Лампа\n4,8\nРейтинг продавца\nЗадать вопрос');
    assert.equal(seller.seller_rating, '4.8');
    assert.equal(seller.rating, undefined);
    const product = await read('wb', path, '4,9 · 34 оценки');
    assert.equal(product.rating, '4.9');
    assert.equal(product.reviews_count, undefined);
});

test('AliExpress показывает пустой блок отзывов после рекомендаций', async () => {
    const result = await read('aliexpress', '/item/123.html', 'Похожие товары\n5 • 9 отзывов\nОтзывы\nТовар пока без отзывов');
    assert.equal(result.reviews_count, 0);
    assert.equal(result.rating, undefined);
});
