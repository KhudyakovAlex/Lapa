<?php

namespace App\Services;

use App\Models\DeviceOffer;
use App\Models\MarketplacePurchase;
use Illuminate\Support\Collection;

class PurchaseRules
{
    // Источником остаётся подтверждённая партия владельца. Отвязанные аккаунты не участвуют.
    public static function forAccount(int $user, int $account, string $shop, ?Collection $offers = null): Collection
    {
        $items = MarketplacePurchase::where('user_id', $user)->where('marketplace_account_id', $account)
            ->whereNotNull('product_id')->orderBy('id')
            ->get(['id', 'product_id', 'variant', 'seller', 'title', 'device_model_id', 'units_per_pack', 'trust_repeats']);
        if ($items->isEmpty()) {
            return collect();
        }
        $offers ??= DeviceOffer::get(['shop', 'url', 'device_model_id'])
            ->filter(fn ($offer) => $offer->marketplace() === $shop);
        $catalog = $offers->groupBy(fn ($offer) => self::offerKey($shop, $offer->url));

        return $items->groupBy(fn ($item) => self::key($item))->map(function ($group) use ($catalog, $shop) {
            $confirmed = $group->whereNotNull('units_per_pack');
            $source = $confirmed->firstWhere('trust_repeats', true) ?? $confirmed->first();
            if (! $source) {
                return null;
            }
            $models = $catalog->get($source->product_id.':'.$source->variant, collect())->pluck('device_model_id')->unique();
            $conflict = $group->pluck('device_model_id')->unique()->count() > 1
                || $confirmed->pluck('units_per_pack')->unique()->count() > 1
                || $models->diff([$source->device_model_id])->isNotEmpty();
            $eligible = filled($source->seller) && ! $conflict && $models->count() === 1 && ($shop !== 'aliexpress' || $source->variant);

            return [
                'product_id' => $source->product_id, 'variant' => $source->variant, 'seller' => $source->seller,
                'device_model_id' => $source->device_model_id, 'units_per_pack' => $source->units_per_pack,
                'conflict' => $conflict, 'eligible' => $eligible, 'source' => $source->id,
                'trusted' => (bool) $source->trust_repeats, 'title' => $source->title,
            ];
        })->filter();
    }

    public static function key(MarketplacePurchase $item): string
    {
        return $item->product_id.':'.$item->variant.':'.$item->seller;
    }

    private static function offerKey(string $shop, ?string $url): ?string
    {
        $host = preg_replace('/^(www|m)\./', '', strtolower((string) parse_url($url ?? '', PHP_URL_HOST)));
        $path = (string) parse_url($url ?? '', PHP_URL_PATH);
        parse_str((string) parse_url($url ?? '', PHP_URL_QUERY), $params);
        if ($shop === 'ozon' && $host === 'ozon.ru' && preg_match('~^/products?/(?:[^/]+-)?(\d+)/?$~', $path, $m)) {
            return $m[1].':';
        }
        if ($shop === 'wb' && in_array($host, ['wildberries.ru', 'wb.ru'], true)
            && preg_match('~^/catalog/(\d+)/detail\.aspx$~', $path, $m) && is_string($params['size'] ?? '')) {
            return $m[1].':'.($params['size'] ?? '');
        }
        if ($shop === 'aliexpress' && in_array($host, ['aliexpress.ru', 'aliexpress.com'], true)
            && preg_match('~^/item/(?:\d+_)?(\d+)\.html$~', $path, $m) && is_string($params['sku_id'] ?? null)) {
            return $m[1].':'.$params['sku_id'];
        }

        return null;
    }
}
