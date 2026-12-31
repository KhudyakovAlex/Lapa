<?php

namespace App\Services;

use DOMDocument;
use DOMXPath;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class OfferParser
{
    // Справочник распознаёт ссылки, а исходящие запросы разрешены только к проверенным адресам.
    private const FETCH_HOSTS = [
        'ozon.ru' => 'ozon', 'www.ozon.ru' => 'ozon', 'ozon.onelink.me' => 'ozon',
        'wildberries.ru' => 'wb', 'www.wildberries.ru' => 'wb', 'wb.ru' => 'wb',
        'aliexpress.ru' => 'aliexpress', 'www.aliexpress.ru' => 'aliexpress',
        'aliexpress.com' => 'aliexpress', 'www.aliexpress.com' => 'aliexpress',
        'a.aliexpress.com' => 'aliexpress', 'aliexpress.link' => 'aliexpress',
    ];

    public function preview(string $url, ?string $text = null): array
    {
        $shop = app(MarketplaceDirectory::class)->codeForUrl($url);
        $fields = $shop ? ['shop' => $shop] : [];

        if ($text !== null) {
            return $fields + $this->parseText($text);
        }

        if (! $shop) {
            return ['message' => 'Магазин не распознан. Можно вставить текст карточки.'];
        }

        $html = $this->fetch($url, $shop);
        if ($html === null) {
            return $fields + ['message' => 'Магазин не отдал карточку. Вставьте текст с ценой и доставкой.'];
        }

        $path = (string) parse_url($url, PHP_URL_PATH);
        $sku = $shop === 'ozon' && preg_match('~^/products?/(?:[^/]+-)?(\d+)/?$~', $path, $match) ? $match[1] : null;

        return $fields + $this->parseHtml($html, $sku);
    }

    private function fetch(string $url, string $shop): ?string
    {
        try {
            $uri = (new Uri($url))->withScheme('https')->withFragment('');
            // Проверяем каждый переход, включая короткие ссылки маркетплейсов.
            for ($attempt = 0; $attempt < 3; $attempt++) {
                if ($uri->getScheme() !== 'https' || $uri->getUserInfo() !== '' || $uri->getPort() !== null
                    || (self::FETCH_HOSTS[$uri->getHost()] ?? null) !== $shop) {
                    return null;
                }
                $response = Http::withoutRedirecting()->connectTimeout(3)->timeout(6)
                    ->withHeaders(['Accept' => 'text/html', 'Accept-Language' => 'ru-RU,ru;q=0.9'])
                    ->withOptions(['progress' => static function ($total, $received) {
                        if (max($total, $received) > 5_000_000) {
                            throw new \LengthException;
                        }
                    }])
                    ->get((string) $uri);

                if ($response->redirect() && $response->header('Location')) {
                    $uri = UriResolver::resolve($uri, new Uri($response->header('Location')));

                    continue;
                }

                return $response->ok() ? $response->body() : null;
            }
        } catch (ConnectionException|GuzzleException|\InvalidArgumentException|\LengthException $e) {
            return null;
        }

        return null;
    }

    private function parseHtml(string $html, ?string $ozonSku): array
    {
        if (trim($html) === '' || strlen($html) > 5_000_000) {
            return [];
        }

        $document = new DOMDocument;
        $document->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new DOMXPath($document);
        $fields = [];

        foreach ($xpath->query('//script[@type="application/ld+json"]') as $script) {
            $data = json_decode($script->textContent, true);
            if (! is_array($data)) {
                continue;
            }
            $nodes = $data['@graph'] ?? (array_is_list($data) ? $data : [$data]);
            foreach ((array) $nodes as $node) {
                if (! in_array('Product', (array) ($node['@type'] ?? []), true)) {
                    continue;
                }
                $offer = $node['offers'] ?? [];
                if (is_array($offer) && array_is_list($offer) && count($offer) === 1) {
                    $offer = $offer[0];
                }
                $fields += $this->aggregate($node['aggregateRating'] ?? null);
                $seller = $offer['seller'] ?? null;
                if (is_string($seller['name'] ?? null)) {
                    $fields['seller'] = $seller['name'];
                    $fields += $this->aggregate($seller['aggregateRating'] ?? null, true);
                }
                if (($offer['priceCurrency'] ?? '') === 'RUB') {
                    $fields += $this->price($offer['price'] ?? null);
                }
                break 2;
            }
        }

        $currency = $xpath->evaluate('string((//meta[@property="product:price:currency" or @itemprop="priceCurrency"]/@content)[1])');
        if ($currency === 'RUB') {
            $fields += $this->price($xpath->evaluate('string((//meta[@property="product:price:amount" or @itemprop="price"]/@content)[1])'));
        }

        foreach ($xpath->query('//script|//style|//noscript|//template') as $node) {
            $node->parentNode->removeChild($node);
        }
        if ($ozonSku !== null) {
            foreach ($xpath->query('//a[contains(@href, "/reviews")]') as $link) {
                $path = (string) parse_url($link->getAttribute('href'), PHP_URL_PATH);
                if (preg_match('~^/products?/(?:[^/]+-)?'.$ozonSku.'/reviews/?$~', $path)) {
                    $fields += $this->marketplaceDetails($link->textContent);
                }
            }
        }
        foreach ($xpath->query('//*[@data-widget="webPrice" or @data-widget="webDelivery" or @data-widget="webDeliverySummary" or @data-widget="webReviewProductScore"]') as $widget) {
            $fields += $this->parseText($widget->textContent);
        }
        $body = $xpath->evaluate('string(//body)');

        return $fields + $this->delivery($body);
    }

    private function aggregate(mixed $data, bool $seller = false): array
    {
        if (! is_array($data)) {
            return [];
        }
        $fields = [];
        $score = $data['ratingValue'] ?? null;
        $scale = $data['bestRating'] ?? 5;
        if (is_numeric($score) && is_numeric($scale) && $score >= 0 && $score <= $scale) {
            if ($seller && ($scale == 5 || $scale == 100)) {
                $fields = ['seller_rating' => round($score, 2), 'seller_rating_percent' => (int) ($scale == 100)];
            } elseif (! $seller && $scale == 5) {
                $fields['rating'] = round($score, 2);
            }
        }
        $count = $data['reviewCount'] ?? null;
        if (! $seller && is_numeric($count) && ctype_digit((string) $count) && $count <= 4294967295) {
            $fields['reviews_count'] = (int) $count;
        }

        return $fields;
    }

    private function price(mixed $value): array
    {
        if (! is_scalar($value) || is_bool($value)) {
            return [];
        }
        $number = str_replace(',', '.', preg_replace('/[\s\x{00a0}\x{202f}]/u', '', (string) $value));

        return preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D', $number) && (float) $number > 0
            ? ['price' => $number] : [];
    }

    private function parseText(string $text): array
    {
        $fields = $this->delivery($text) + $this->marketplaceDetails($text);
        preg_match_all('/(?<![\d.,])(\d{1,3}(?:[\h]\d{3})+|\d+)(?:[.,]\d{1,2})?\h*(?:₽|руб\b\.?|RUB\b)/iu', $text, $matches);
        $prices = [];
        foreach ($matches[0] as $match) {
            $price = $this->price(preg_replace('/\h*(?:₽|руб\.?|RUB)$/iu', '', $match));
            if ($price) {
                $prices[$price['price']] = $price;
            }
        }
        if (count($prices) === 1) {
            $fields += reset($prices);
        } elseif (count($prices) > 1) {
            $fields['message'] = 'В карточке несколько цен. Укажите нужную цену вручную.';
        }

        return $fields;
    }

    public function marketplaceDetails(string $text): array
    {
        $fields = [];
        $noReviews = preg_match('/Товар пока без\h+отзывов/iu', $text);
        $text = preg_split('/Рекомендуем также|Похожие товары|Продавец рекомендует/iu', $text, 2)[0];
        $count = '(\d{1,3}(?:\h\d{3})+|\d+)';
        $score = '([0-4](?:[.,]\d{1,2})?|5(?:[.,]0{1,2})?)';
        $number = fn ($value) => (float) str_replace(',', '.', $value);
        if (preg_match('/(?<![\d.,])(?!\d\h\d{3}\b)'.$score.'[★·•|\s]+'.$count.'\s+(отзыв(?:а|ов)?|оцен(?:ка|ок|ки))\b/iu', $text, $m)) {
            $fields['rating'] = $number($m[1]);
        } elseif (preg_match('/рейтинг товара\h*[:—-]?\s*'.$score.'(?![\d.,%])/iu', $text, $m)) {
            $fields['rating'] = $number($m[1]);
        }
        if (preg_match('/(?<![\d.,])'.$count.'\s+отзыв(?:а|ов)?\b/iu', $text, $m)) {
            $fields['reviews_count'] = (int) preg_replace('/\h/u', '', $m[1]);
        } elseif (preg_match('/\bнет отзывов\b/iu', $text) || ($noReviews && ! isset($fields['rating']))) {
            $fields['reviews_count'] = 0;
        }
        if (preg_match('/(?<![\d.,])'.$count.'\h+(?:купили|продаж(?:и|а)?)\b/iu', $text, $m)) {
            $fields['sales_count'] = (int) preg_replace('/\h/u', '', $m[1]);
        }
        if (preg_match('/^Продавец:\h*([^\r\n]+)/imu', $text, $m)) {
            $fields['seller'] = trim($m[1]);
        }
        if (preg_match('/^Магазин\R(?:[^\r\n]+\hподписчик[а-я]*\R)?(?:.\R)?([^\r\n]+)\RПерейти\R'.$score.'\h*$/imu', $text, $m)) {
            $fields['seller'] = trim($m[1]);
            $fields['seller_rating'] = $number($m[2]);
            $fields['seller_rating_percent'] = 0;
        } elseif (preg_match('/(?:^|\s)(\d{1,3}(?:[.,]\d{1,2})?)%\s+рейтинг продавца/iu', $text, $m)) {
            $fields['seller_rating'] = $number($m[1]);
            $fields['seller_rating_percent'] = 1;
            if (preg_match('/^([^\r\n]+)\R(?:(?:brand|official|в топе)\R)+[\d.,]+%\s+рейтинг продавца/imu', $text, $store)) {
                $fields['seller'] = trim($store[1]);
            }
        } elseif (preg_match('/^'.$score.'\s+рейтинг продавца\h*$/imu', $text, $m)
            || preg_match('/рейтинг продавца\h*[:—-]?\s*'.$score.'(?![\d.,%])/iu', $text, $m)) {
            $fields['seller_rating'] = $number($m[1]);
            $fields['seller_rating_percent'] = 0;
        }

        return $fields;
    }

    private function delivery(string $text): array
    {
        $pattern = '/(?:доставка|доставим|привезём|привезем|получить|самовывоз)\s*[:—-]?\s*'
            .'(?:(сегодня|завтра|послезавтра)\b|(?:(через|за|от|до|с)\s+)?(\d{1,3})'
            .'(?:\s*(?:[-–—]|до|по)\s*(\d{1,3}))?\s*(?:день|дня|дней|дн)\b)/iu';
        if (! preg_match($pattern, $text, $match)) {
            return [];
        }

        if ($match[1] !== '') {
            $from = ['сегодня' => 0, 'завтра' => 1, 'послезавтра' => 2][mb_strtolower($match[1])];
        } else {
            $from = (int) $match[3];
            if (! isset($match[4]) && in_array(mb_strtolower($match[2]), ['от', 'до'], true)) {
                return mb_strtolower($match[2]) === 'от'
                    ? ['delivery_from' => $from, 'delivery_to' => null]
                    : ['delivery_from' => null, 'delivery_to' => $from];
            }
        }
        $to = isset($match[4]) ? (int) $match[4] : $from;

        return $to >= $from ? ['delivery_from' => $from, 'delivery_to' => $to] : [];
    }
}
