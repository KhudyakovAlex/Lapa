<?php

namespace App\Services;

use App\Models\DeviceModel;
use App\Models\DeviceOffer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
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
            DeviceModel::whereKey($model->id)->lockForUpdate()->firstOrFail();
            if ($skipDuplicate) {
                $sku = self::ozonSku($data['url']);
                $existing = $model->offers()->get()->first(fn (DeviceOffer $offer) =>
                    $offer->url === $data['url'] || ($sku && self::ozonSku($offer->url) === $sku));
                if ($existing) {
                    return $existing;
                }
            }

            $data['sort_order'] = (int) $model->offers()->max('sort_order') + 1;

            return $model->offers()->create($data);
        });
    }

    private static function ozonSku(string $url): ?string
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

        $data = Validator::make($input, [
            'shop' => ['nullable', Rule::in(array_keys(DeviceOffer::SHOPS))],
            'url' => ['required', 'string', 'max:2048', 'url:http,https'],
            'price' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'delivery_from' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'delivery_to' => ['nullable', 'integer', 'min:0', 'max:3650'],
        ])->validate();

        $data += ['shop' => null, 'price' => null, 'delivery_from' => null, 'delivery_to' => null];

        if ($data['delivery_from'] !== null && $data['delivery_to'] !== null
            && (int) $data['delivery_to'] < (int) $data['delivery_from']) {
            throw ValidationException::withMessages([
                'delivery_to' => 'Верхняя граница срока меньше нижней.',
            ]);
        }

        return $data;
    }
}
