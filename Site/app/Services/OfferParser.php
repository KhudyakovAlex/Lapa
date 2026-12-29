<?php

namespace App\Services;

use DOMDocument;
use DOMXPath;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class OfferParser
{
    private const SHOPS = [
        'ozon.ru' => 'ozon', 'www.ozon.ru' => 'ozon', 'ozon.onelink.me' => 'ozon',
        'wildberries.ru' => 'wb', 'www.wildberries.ru' => 'wb', 'wb.ru' => 'wb',
        'aliexpress.ru' => 'aliexpress', 'www.aliexpress.ru' => 'aliexpress',
        'aliexpress.com' => 'aliexpress', 'www.aliexpress.com' => 'aliexpress',
        'a.aliexpress.com' => 'aliexpress', 'aliexpress.link' => 'aliexpress',
    ];

    public function preview(string $url, ?string $text = null): array
    {
        $shop = self::SHOPS[strtolower((string) parse_url($url, PHP_URL_HOST))] ?? null;
        $fields = $shop ? ['shop' => $shop] : [];

        if ($text !== null) {
            return $fields + $this->parseText($text);
        }

        if (!$shop) {
            return ['message' => 'Магазин не распознан. Можно вставить текст карточки.'];
        }

        $html = $this->fetch($url, $shop);
        if ($html === null) {
            return $fields + ['message' => 'Магазин не отдал карточку. Вставьте текст с ценой и доставкой.'];
        }

        return $fields + $this->parseHtml($html);
    }

    private function fetch(string $url, string $shop): ?string
    {
        try {
            $uri = (new Uri($url))->withScheme('https')->withFragment('');
            // Проверяем каждый переход, включая короткие ссылки маркетплейсов.
            for ($attempt = 0; $attempt < 3; $attempt++) {
                if ($uri->getScheme() !== 'https' || $uri->getUserInfo() !== '' || $uri->getPort() !== null
                    || (self::SHOPS[$uri->getHost()] ?? null) !== $shop) {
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
        } catch (ConnectionException|\GuzzleHttp\Exception\GuzzleException|\InvalidArgumentException|\LengthException $e) {
            return null;
        }

        return null;
    }

    private function parseHtml(string $html): array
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
            if (!is_array($data)) {
                continue;
            }
            $nodes = $data['@graph'] ?? (array_is_list($data) ? $data : [$data]);
            foreach ((array) $nodes as $node) {
                if (!in_array('Product', (array) ($node['@type'] ?? []), true)) {
                    continue;
                }
                $offer = $node['offers'] ?? [];
                if (isset($offer[0]) && count($offer) === 1) {
                    $offer = $offer[0];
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
        foreach ($xpath->query('//*[@data-widget="webPrice" or @data-widget="webDelivery" or @data-widget="webDeliverySummary"]') as $widget) {
            $fields += $this->parseText($widget->textContent);
        }
        $body = $xpath->evaluate('string(//body)');

        return $fields + $this->delivery($body);
    }

    private function price(mixed $value): array
    {
        if (!is_scalar($value) || is_bool($value)) {
            return [];
        }
        $number = str_replace(',', '.', preg_replace('/[\s\x{00a0}\x{202f}]/u', '', (string) $value));

        return preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D', $number) && (float) $number > 0
            ? ['price' => $number] : [];
    }

    private function parseText(string $text): array
    {
        $fields = $this->delivery($text);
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

    private function delivery(string $text): array
    {
        $pattern = '/(?:доставка|доставим|привезём|привезем|получить|самовывоз)\s*[:—-]?\s*'
            .'(?:(сегодня|завтра|послезавтра)\b|(?:через\s+|за\s+|от\s+|с\s+)?(\d{1,3})'
            .'(?:\s*(?:[-–—]|до|по)\s*(\d{1,3}))?\s*(?:день|дня|дней|дн)\b)/iu';
        if (!preg_match($pattern, $text, $match)) {
            return [];
        }

        if ($match[1] !== '') {
            $from = ['сегодня' => 0, 'завтра' => 1, 'послезавтра' => 2][mb_strtolower($match[1])];
        } else {
            $from = (int) $match[2];
        }
        $to = isset($match[3]) ? (int) $match[3] : $from;

        return $to >= $from ? ['delivery_from' => $from, 'delivery_to' => $to] : [];
    }
}
