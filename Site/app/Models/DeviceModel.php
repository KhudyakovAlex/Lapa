<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DeviceModel extends Model
{
    public const SEGMENTS = [
        'standard' => 'Стандарт',
        'premium' => 'Премиум',
    ];

    protected $attributes = ['segment' => 'standard'];

    protected $fillable = ['category_id', 'title', 'description', 'protocol', 'segment', 'sort_order'];

    protected $casts = ['archived_at' => 'datetime'];

    public function displayTitle(): string
    {
        return $this->title.($this->archived_at ? ' · В архиве' : '');
    }

    // Вызывается для используемой модели под блокировкой её строки.
    public function archiveIfUnlisted(): void
    {
        // В транзакции импорта до блокировки модели уже могли читать старый список предложений.
        if (! $this->archived_at && ! $this->offers()->lockForUpdate()->first(['id'])) {
            $this->archived_at = now();
            $this->save();
        }
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(CatalogCategory::class, 'category_id');
    }

    public function protocolLabel(): string
    {
        return $this->protocolEntry?->title ?? $this->protocol;
    }

    public function protocolEntry(): BelongsTo
    {
        return $this->belongsTo(DeviceProtocol::class, 'protocol', 'code');
    }

    public function instances(): HasMany
    {
        return $this->hasMany(DeviceInstance::class);
    }

    public function offers(): HasMany
    {
        return $this->hasMany(DeviceOffer::class)->orderBy('sort_order')->orderBy('id');
    }

    // Показатели независимы. При равной или неизвестной цене оставляем первую ссылку магазина.
    public function offerSummary(): array
    {
        $minPrice = $minDays = $rating = $reviewCount = null;
        $knownReviews = 0;
        $links = $prices = [];
        foreach ($this->offers as $offer) {
            $price = $offer->price;
            $days = $offer->delivery_from;
            $stars = $offer->rating;
            $reviews = $offer->reviews_count;
            if ($price !== null && ($minPrice === null || $price < $minPrice)) {
                $minPrice = $price;
            }
            if ($days !== null && ($minDays === null || $days < $minDays)) {
                $minDays = $days;
            }
            if ($stars !== null && ($rating === null || $stars > $rating)) {
                $rating = $stars;
            }
            if ($reviews !== null) {
                $knownReviews++;
                $reviewCount = ($reviewCount ?? 0) + $reviews;
            }
            $shop = $offer->marketplace();
            if ($shop !== null && (! isset($links[$shop]) || ($price !== null && $price < $prices[$shop]))) {
                $links[$shop] = $offer->url;
                $prices[$shop] = $price ?? INF;
            }
        }

        return compact('minPrice', 'minDays', 'rating', 'reviewCount', 'knownReviews', 'links');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(DevicePhoto::class)->orderBy('sort_order')->orderBy('id');
    }

    public function deleteFromCatalog(bool $onlyIfEmpty = false): bool
    {
        return DB::transaction(function () use ($onlyIfEmpty) {
            $model = self::lockForUpdate()->findOrFail($this->id);
            if ($onlyIfEmpty && $model->offers()->exists()) {
                return false;
            }
            if ($model->hasExternalReferences()) {
                if ($onlyIfEmpty) {
                    $model->archiveIfUnlisted();
                }

                return false;
            }

            $paths = $model->photos()->pluck('path');
            $model->delete();
            foreach ($paths as $path) {
                DevicePhoto::removeFileAfterCommit($path);
            }

            return true;
        });
    }

    private function hasExternalReferences(): bool
    {
        // Защищаем в том числе связи с каскадным удалением в будущих заказах и комплектах.
        if (DB::connection()->getDriverName() === 'mysql') {
            $keys = DB::table('information_schema.KEY_COLUMN_USAGE')
                ->where('TABLE_SCHEMA', DB::getDatabaseName())
                ->where('REFERENCED_TABLE_SCHEMA', DB::getDatabaseName())
                ->where('REFERENCED_TABLE_NAME', $this->getTable())
                ->where('REFERENCED_COLUMN_NAME', $this->getKeyName())
                ->whereNotIn('TABLE_NAME', ['device_offers', 'device_photos'])
                ->get(['TABLE_NAME', 'COLUMN_NAME']);

            return $keys->contains(fn ($key) => DB::table($key->TABLE_NAME)->where($key->COLUMN_NAME, $this->id)->exists());
        }

        foreach (Schema::getTableListing(schemaQualified: false) as $table) {
            if (in_array($table, ['device_offers', 'device_photos'], true)) {
                continue;
            }
            foreach (Schema::getForeignKeys($table) as $key) {
                if ($key['foreign_table'] !== $this->getTable()) {
                    continue;
                }
                $index = array_search($this->getKeyName(), $key['foreign_columns'], true);
                if ($index !== false && DB::table($table)->where($key['columns'][$index], $this->id)->exists()) {
                    return true;
                }
            }
        }

        return false;
    }
}
