<?php

namespace App\Models;

use App\Services\MarketplaceDirectory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeviceOffer extends Model
{
    protected $fillable = [
        'device_model_id', 'shop', 'price', 'delivery_from', 'delivery_to', 'url', 'sort_order',
        'rating', 'reviews_count', 'sales_count', 'seller', 'seller_rating', 'seller_rating_percent', 'checked_on',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'delivery_from' => 'integer',
            'delivery_to' => 'integer',
            'rating' => 'decimal:2',
            'seller_rating' => 'decimal:2',
            'seller_rating_percent' => 'boolean',
            'checked_on' => 'date',
            'reviews_count' => 'integer',
            'sales_count' => 'integer',
        ];
    }

    public function revision(): string
    {
        $fields = $this->getRawOriginal();
        ksort($fields);

        return hash('sha256', json_encode($fields, JSON_THROW_ON_ERROR));
    }

    public function model(): BelongsTo
    {
        return $this->belongsTo(DeviceModel::class, 'device_model_id');
    }

    public function marketplace(): ?string
    {
        $directory = app(MarketplaceDirectory::class);
        if ($directory->entries->has($this->shop)) {
            return $this->shop;
        }

        return $directory->codeForUrl($this->url);
    }

    public function shopLabel(): ?string
    {
        return $this->shop ? app(MarketplaceDirectory::class)->label($this->shop, short: true) : null;
    }

    public function label(): string
    {
        return $this->shopLabel() ?: (parse_url($this->url, PHP_URL_HOST) ?: 'ссылка');
    }

    public static function ratingLabel(?string $rating, bool $percent = false): string
    {
        if ($rating === null) {
            return '—';
        }

        $value = number_format((float) $rating, 2, ',', '');

        return rtrim(rtrim($value, '0'), ',').($percent ? '%' : ' ★');
    }

    public function deliveryLabel(): ?string
    {
        $from = $this->delivery_from;
        $to = $this->delivery_to;

        if ($from !== null && $to !== null) {
            if ($from === $to) {
                return $from.' '.$this->daysWord($from);
            }

            return 'с '.$from.' по '.$to.' дн.';
        }
        if ($from !== null) {
            return 'от '.$from.' дн.';
        }
        if ($to !== null) {
            return 'до '.$to.' дн.';
        }

        return null;
    }

    private function daysWord(int $days): string
    {
        $mod100 = $days % 100;
        if ($mod100 >= 11 && $mod100 <= 14) {
            return 'дней';
        }
        $mod10 = $days % 10;

        return $mod10 === 1 ? 'день' : ($mod10 >= 2 && $mod10 <= 4 ? 'дня' : 'дней');
    }
}
