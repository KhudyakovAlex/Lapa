<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeviceOffer extends Model
{
    public const SHOPS = [
        'ozon' => 'Озон',
        'wb' => 'ВБ',
        'aliexpress' => 'АлиЭкспресс',
    ];

    protected $fillable = ['device_model_id', 'shop', 'price', 'delivery_from', 'delivery_to', 'url', 'sort_order'];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'delivery_from' => 'integer',
            'delivery_to' => 'integer',
        ];
    }

    public function model(): BelongsTo
    {
        return $this->belongsTo(DeviceModel::class, 'device_model_id');
    }

    public function shopLabel(): ?string
    {
        return $this->shop ? (self::SHOPS[$this->shop] ?? null) : null;
    }

    public function label(): string
    {
        return $this->shopLabel() ?: (parse_url($this->url, PHP_URL_HOST) ?: 'ссылка');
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
