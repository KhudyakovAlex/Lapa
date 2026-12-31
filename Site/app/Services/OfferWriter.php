<?php

namespace App\Services;

use App\Models\DeviceModel;
use App\Models\DeviceOffer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class OfferWriter
{
    public static function rejection(int $userId, int $modelId): ?array
    {
        return Cache::store(app()->environment('testing') ? 'array' : 'file')
            ->get("offer-rejection:$userId:$modelId");
    }

    public static function reportRejection(int $userId, int $modelId, string $check, string $reason): void
    {
        Cache::store(app()->environment('testing') ? 'array' : 'file')
            ->put("offer-rejection:$userId:$modelId", compact('check', 'reason'), now()->addMinutes(15));
    }

    public static function append(DeviceModel $model, array $input, bool $skipDuplicate = false): DeviceOffer
    {
        $data = self::validate($input);

        return DB::transaction(function () use ($model, $data, $skipDuplicate) {
            $model = DeviceModel::whereKey($model->id)->lockForUpdate()->firstOrFail();
            if ($model->archived_at) {
                $model->archived_at = null;
                $model->save();
            }
            if ($existing = self::duplicate($model, $data)) {
                if ($skipDuplicate) {
                    return $existing;
                }
                throw ValidationException::withMessages(['url' => 'Предложение №'.$existing->id.' уже есть. Откройте его и обновите условия.']);
            }

            $data['sort_order'] = (int) $model->offers()->max('sort_order') + 1;

            return $model->offers()->create($data);
        });
    }

    public static function duplicate(DeviceModel $model, array $data, ?int $except = null): ?DeviceOffer
    {
        $key = self::identity($data['url']);
        $seller = mb_strtolower(trim($data['seller'] ?? ''));

        return $model->offers()->when($except, fn ($query) => $query->whereKeyNot($except))->lockForUpdate()->get()
            ->first(function ($offer) use ($key, $seller) {
                $known = mb_strtolower(trim($offer->seller ?? ''));

                return self::identity($offer->url) === $key && (! $known || ! $seller || $seller === $known);
            });
    }

    private static function identity(string $url): string
    {
        if ($sku = self::ozonSku($url)) {
            return 'ozon:'.$sku;
        }
        $host = preg_replace('/^(www|m)\./', '', strtolower((string) parse_url($url, PHP_URL_HOST)));
        $path = rtrim((string) parse_url($url, PHP_URL_PATH), '/');
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        if (in_array($host, ['aliexpress.ru', 'aliexpress.com'], true) && preg_match('~/item/(?:\d+_)?(\d+)\.html$~', $path, $m)) {
            return 'ali:'.$m[1].':'.json_encode($query['sku_id'] ?? null);
        }
        if (in_array($host, ['wildberries.ru', 'wb.ru'], true) && preg_match('~/catalog/(\d+)/detail\.aspx$~', $path, $m)) {
            return 'wb:'.$m[1].':'.json_encode($query['size'] ?? null);
        }
        ksort($query);

        return $host.$path.'?'.http_build_query($query);
    }

    public static function remove(DeviceOffer $offer): ?int
    {
        return DB::transaction(function () use ($offer) {
            // Та же блокировка, что при добавлении предложения.
            $model = DeviceModel::lockForUpdate()->findOrFail($offer->device_model_id);
            $model->offers()->findOrFail($offer->id)->delete();

            return $model->deleteFromCatalog(onlyIfEmpty: true) ? $model->category_id : null;
        });
    }

    public static function ozonSku(string $url): ?string
    {
        return preg_match('~^https?://(?:www\.)?ozon\.ru/product/(?:[^/?]+-)?(\d+)/?(?:[?#]|$)~i', $url, $parts)
            ? $parts[1] : null;
    }

    /**
     * @return array<string, mixed>
     */
    public static function validate(array $input): array
    {
        // Цену вводят по-русски: «1 990,50»; numeric принимает только точку.
        if (is_string($input['price'] ?? null)) {
            $price = preg_replace('/\s+/u', '', $input['price']);
            $price = str_replace(',', '.', $price);
            $input['price'] = $price === '' ? null : $price;
        }

        foreach (['rating', 'seller_rating'] as $field) {
            if (is_string($input[$field] ?? null)) {
                $input[$field] = str_replace(',', '.', $input[$field]);
            }
        }
        foreach (['reviews_count', 'sales_count'] as $field) {
            if (is_string($input[$field] ?? null)) {
                $input[$field] = preg_replace('/\h+/u', '', $input[$field]);
            }
        }
        $sellerMax = ! empty($input['seller_rating_percent']) ? 100 : 5;
        $today = now('Europe/Moscow')->toDateString();
        $data = Validator::make($input, [
            'shop' => ['nullable', 'string', 'exists:marketplaces,code'],
            'url' => ['required', 'string', 'max:2048', 'url:http,https'],
            'price' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'delivery_from' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'delivery_to' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'rating' => ['nullable', 'numeric', 'decimal:0,2', 'between:0,5'],
            'reviews_count' => ['nullable', 'integer', 'between:0,4294967295'],
            'sales_count' => ['nullable', 'integer', 'between:0,4294967295'],
            'seller' => ['nullable', 'string', 'max:255'],
            'seller_rating' => ['nullable', 'numeric', 'decimal:0,2', 'between:0,'.$sellerMax],
            'seller_rating_percent' => ['sometimes', 'boolean'],
            'checked_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.$today],
        ])->validate();

        $data += ['shop' => null, 'price' => null, 'delivery_from' => null, 'delivery_to' => null];

        if ($data['delivery_from'] !== null && $data['delivery_to'] !== null
            && (int) $data['delivery_to'] < (int) $data['delivery_from']) {
            throw ValidationException::withMessages([
                'delivery_to' => 'Верхняя граница срока меньше нижней.',
            ]);
        }

        $data += ['checked_on' => $today];

        return $data;
    }
}
