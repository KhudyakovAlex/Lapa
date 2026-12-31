<?php

namespace App\Models;

use App\Services\MarketplaceDirectory;
use App\Services\ProHistory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MarketplacePurchase extends Model
{
    public const ORDER_PAGES = [
        'ozon' => 'https://www.ozon.ru/my/orderlist/',
        'wb' => 'https://www.wildberries.ru/lk/myorders/delivery',
        'aliexpress' => 'https://aliexpress.ru/order-list',
    ];

    public const MAX_UNITS = 10000;

    public const PICKUP = ['Готов к выдаче', 'Ждёт вас', 'Можно забирать', 'Ожидает в месте вручения'];

    public const EXCLUDED = ['cancelled', 'supplier_return'];

    private const SHIPPED = ['Отправлен', 'В пути', 'В сортировочном центре', 'Прошёл таможню', ...self::PICKUP];

    // Номер заказа и ключ строки берём только из закупки владельца, произвольные URL не храним.
    public function orderLink(): ?array
    {
        if (! $this->marketplace_account_id) {
            return null;
        }
        $connection = DB::table('marketplace_accounts')->where([
            'id' => $this->marketplace_account_id, 'user_id' => $this->user_id, 'shop' => $this->shop,
        ])->value('connection_key');
        if (! $connection) {
            return null;
        }

        $number = (string) $this->order_number;
        if ($this->shop === 'wb' && preg_match('/^[a-f0-9]{64}$/D', $this->line_key)) {
            return ['url' => self::ORDER_PAGES['wb'], 'label' => 'Открыть доставку на '.$this->shopLabel(false), 'connection' => $connection];
        }

        $url = match (true) {
            $this->shop === 'ozon' && preg_match('/^[0-9]+-[0-9]+$/D', $number) => 'https://www.ozon.ru/my/orderdetails/?orderNumber='.$number,
            $this->shop === 'aliexpress' && preg_match('/^[0-9]+$/D', $number) => 'https://aliexpress.ru/order-list/'.$number,
            default => null,
        };

        return $url ? ['url' => $url, 'label' => 'Открыть заказ на '.$this->shopLabel(false)] : null;
    }

    public function shopLabel(bool $short = true): string
    {
        return app(MarketplaceDirectory::class)->label($this->shop, $short) ?? $this->shop;
    }

    public function canRepeat(array $rule): bool
    {
        $count = $this->quantity * $rule['units_per_pack'];
        $total = self::kopecks($this->suggestedAmount() ?? '0');

        return filled($this->seller) && $rule['trusted'] && $rule['eligible'] && $rule['title'] === $this->title
            && $count <= self::MAX_UNITS && $total > 0 && $total <= min(999999999999, 9999999999 * $count)
            && in_array($this->status, ['Оформлен', 'Собран', 'Ожидает отправки', 'Ожидаем', 'Доставим',
                'Задерживается', 'Заказ задерживается', ...self::SHIPPED], true);
    }

    public function observeOrder(array $row): void
    {
        if ($this->review_revision != $row['review_revision']) {
            return;
        }
        $amount = $row['amount'] ?? null;
        if ($amount === null && isset($row['price'], $row['quantity'])) {
            $amount = self::rubles(self::kopecks($row['price']) * $row['quantity']);
        }
        if (isset($row['quantity'])) {
            $this->observed_quantity = $row['quantity'];
        }
        if ($amount !== null && self::kopecks($amount) <= 999999999999
            && ($this->observed_amount === null || self::kopecks($this->observed_amount) !== self::kopecks($amount))) {
            $this->observed_amount = $amount;
            $this->amount_reviewed = false;
        }
        if ($this->isDirty()) {
            $this->review_revision++;
            $this->save();
        }
    }

    public function differences(): array
    {
        $issues = [];
        $active = $this->quantity * $this->units_per_pack - $this->excluded_count;
        if ($active && in_array(self::normalizeStatus($this->observed_status ?? $this->status), ['Отменён', 'Отменено', 'Заказ отменён'], true)) {
            $issues['cancelled'] = 'Площадка сообщает об отмене. В учёте осталось '.$active.' шт.';
        }
        if ($this->observed_quantity !== null && $this->observed_quantity != $this->quantity
            && $this->observed_quantity * $this->units_per_pack !== $active) {
            $issues['quantity'] = 'На площадке '.$this->observed_quantity.' уп., в учёте осталось '.$active.' шт.';
        }
        if ($this->observed_amount !== null && ! $this->amount_reviewed
            && self::kopecks($this->observed_amount) !== self::kopecks($this->confirmed_amount)) {
            $issues['amount'] = 'Сумма на площадке — '.number_format($this->observed_amount, 2, ',', ' ').' ₽.';
        }

        return $issues;
    }

    public function activeAmount(): string
    {
        return self::rubles(self::kopecks($this->confirmed_amount) - (int) round($this->excluded_cost * 100));
    }

    public function canReprice(): bool
    {
        return ! $this->excluded_count && ! array_intersect(['quantity', 'cancelled'], array_keys($this->differences()));
    }

    // Под блокировкой закупки. После частичного выбытия сумма строки может быть уже за вычетом возврата.
    public function reviewAmount(bool $accept, string $actor): void
    {
        $this->loadCount(['instances as excluded_count' => fn ($q) => $q->whereIn('status', self::EXCLUDED)]);
        $count = $this->quantity * $this->units_per_pack;
        if (! $count || ! isset($this->differences()['amount']) || ($accept && ! $this->canReprice())) {
            throw ValidationException::withMessages(['amount' => 'Обновите закупку и проверьте состав партии.']);
        }
        DB::table('marketplace_amount_events')->insert([
            'marketplace_purchase_id' => $this->id, 'previous_amount' => $this->confirmed_amount,
            'observed_amount' => $this->observed_amount, 'accepted' => $accept, 'actor' => $actor, 'created_at' => now(),
        ]);
        if ($accept) {
            $total = self::kopecks($this->observed_amount);
            if ($total > 9999999999 * $count) {
                throw ValidationException::withMessages(['amount' => 'Слишком высокая стоимость экземпляра.']);
            }
            $base = intdiv($total, $count);
            $remainder = $total % $count;
            foreach (['<=' => 1, '>' => 0] as $operator => $extra) {
                $this->instances()->reorder()->where('purchase_unit', $operator, $remainder)
                    ->increment('revision', 1, ['unit_cost' => self::rubles($base + $extra)]);
            }
            $this->confirmed_amount = $this->observed_amount;
        }
        $this->amount_reviewed = true;
        $this->review_revision++;
        $this->save();
    }

    // Только подтверждённое наблюдение. Закупка уже заблокирована транзакцией.
    public function markDispatched(): int
    {
        if (! $this->units_per_pack || ! $this->marketplace_account_id ||
            ! in_array($this->observed_status, self::SHIPPED, true)) {
            return 0;
        }

        $today = now('Europe/Moscow')->toDateString();
        $event = ['status' => 'incoming', 'actor' => 'Автопроверка · '.$this->shop,
            'occurred_on' => $today, 'created_at' => now(), 'updated_at' => now()];
        $moved = 0;
        // Не делаем отдельный запрос на каждый экземпляр партии до 10 000 штук.
        $this->instances()->reorder()->where('status', 'ordered')->lockForUpdate()
            ->select(['id', 'location', 'tracking'])->chunkById(500, function ($units) use ($event, &$moved) {
                $moved += DeviceInstance::whereKey($units->modelKeys())->increment('revision', 1, ['status' => 'incoming']);
                DeviceInstanceEvent::insert($units->map(fn ($unit) => $event + [
                    'device_instance_id' => $unit->id, 'tracking' => $unit->tracking, 'location' => $unit->location,
                ])->all());
            });

        return $moved;
    }

    public static function normalizeStatus(?string $value): ?string
    {
        $text = str_replace('ё', 'е', mb_strtolower(trim($value ?? '')));
        $labels = [
            'Оформлен', 'Собран', 'Ожидает отправки', 'Отправлен', 'В пути', 'В сортировочном центре',
            'Прошёл таможню', 'Задерживается', 'Заказ задерживается', 'Ожидает в месте вручения',
            'Готов к выдаче', 'Ждёт вас', 'Можно забирать', 'Доставлен', 'Получен', 'Получено',
            'Отменён', 'Отменено', 'Заказ отменён', 'Заказ завершён', 'Завершён', 'Ожидаем', 'Доставим',
        ];
        foreach ($labels as $label) {
            $key = str_replace('ё', 'е', mb_strtolower($label));
            if ($text === $key) {
                return $label;
            }
        }
        if (preg_match('/^(ожидаем|доставим|получено|отменено)\s+/u', $text, $match)) {
            return mb_strtoupper(mb_substr($match[1], 0, 1)).mb_substr($match[1], 1);
        }

        return null;
    }

    public function model(): BelongsTo
    {
        return $this->belongsTo(DeviceModel::class, 'device_model_id');
    }

    public function instances(): HasMany
    {
        return $this->hasMany(DeviceInstance::class)->whereNotNull('purchase_unit')->orderBy('purchase_unit');
    }

    private static function kopecks(string $amount): int
    {
        [$rubles, $fraction] = array_pad(explode('.', $amount), 2, '');

        return (int) $rubles * 100 + (int) str_pad($fraction, 2, '0');
    }

    private static function rubles(int $kopecks): string
    {
        return sprintf('%d.%02d', intdiv($kopecks, 100), $kopecks % 100);
    }

    public function suggestedAmount(): ?string
    {
        if ($this->amount !== null) {
            return self::rubles(self::kopecks($this->amount));
        }

        return $this->price === null ? null : self::rubles(self::kopecks($this->price) * $this->quantity);
    }

    // Вся партия вместе с событиями создаётся в транзакции под блокировкой закупки.
    public function registerUnits(int $size, string $amount, string $date, string $actor): bool
    {
        $count = $this->quantity * $size;
        $total = self::kopecks($amount);
        if ($this->units_per_pack !== null) {
            if ($this->units_per_pack != $size || self::kopecks($this->confirmed_amount) !== $total) {
                throw ValidationException::withMessages(['amount' => 'Партия уже создана с другими параметрами.']);
            }

            return false;
        }
        if ($count > self::MAX_UNITS || $total > 9999999999 * $count) {
            throw ValidationException::withMessages(['amount' => 'Допустимо до 10 000 устройств и до 99 999 999,99 ₽ за штуку.']);
        }

        $this->model()->lockForUpdate()->firstOrFail()->archiveIfUnlisted();
        $this->units_per_pack = $size;
        $this->confirmed_amount = self::rubles($total);
        $this->save();

        $this->addUnits(0, $count, $total, $actor, $date);

        return true;
    }

    private function addUnits(int $existing, int $count, int $total, string $actor, string $date): void
    {
        $base = intdiv($total, $count);
        $remainder = $total % $count;
        $common = ['status' => 'ordered', 'created_at' => now(), 'updated_at' => now()];
        $unit = $common + [
            'device_model_id' => $this->device_model_id, 'marketplace_purchase_id' => $this->id,
            'supplier' => $this->seller ?: $this->shopLabel(),
            'purchase_order' => 'Закупка №'.$this->id,
        ];
        for ($start = $existing; $start < $count; $start += 500) {
            $rows = [];
            for ($i = $start; $i < min($start + 500, $count); $i++) {
                $rows[] = $unit + [
                    'purchase_unit' => $i + 1,
                    'unit_cost' => self::rubles($base + ($i < $remainder ? 1 : 0)),
                ];
            }
            DeviceInstance::insert($rows);
        }

        $this->instances()->where('purchase_unit', '>', $existing)->select('id')->chunk(500, function ($items) use ($common, $actor, $date) {
            DeviceInstanceEvent::insert($items->map(fn ($item) => $common + [
                'device_instance_id' => $item->id, 'actor' => $actor, 'occurred_on' => $date,
            ])->all());
        });

    }

    // Заказ и подключение заблокированы вызывающим кодом. Существующие номера не удаляем.
    public function correct(array $data, string $actor): void
    {
        $model = DeviceModel::lockForUpdate()->findOrFail($data['device_model_id']);
        $size = $this->units_per_pack ? (int) ($data['units_per_pack'] ?? 0) : null;
        $count = (int) $data['quantity'] * $size;
        if ($this->review_revision != (int) $data['review_revision'] || ($this->units_per_pack && ! $size) || $count > self::MAX_UNITS) {
            throw ValidationException::withMessages(['quantity' => 'Проверьте версию и число устройств в партии.']);
        }
        $old = ['Модель' => $this->device_model_id, 'Упаковок' => $this->quantity, 'В упаковке' => $this->units_per_pack];
        if ($this->marketplace_account_id && $this->product_id) {
            self::where('marketplace_account_id', $this->marketplace_account_id)->where('product_id', $this->product_id)
                ->where('variant', $this->variant)->where('seller', $this->seller)->update(['trust_repeats' => false]);
        }
        $this->device_model_id = $model->id;
        $this->quantity = (int) $data['quantity'];
        $this->units_per_pack = $size;
        $this->trust_repeats = false;
        $this->review_revision++;
        $this->save();
        $cancelled = [];
        if ($count) {
            $units = $this->instances()->lockForUpdate()->get();
            $total = self::kopecks($this->confirmed_amount);
            if ($total > 9999999999 * $count) {
                throw ValidationException::withMessages(['quantity' => 'Слишком высокая стоимость единицы.']);
            }
            $model->archiveIfUnlisted();
            $today = now('Europe/Moscow')->toDateString();
            $ids = $units->modelKeys();
            if (DB::table('kit_device_instances')->whereIn('device_instance_id', $ids)->lockForUpdate()->exists()
                || DB::table('hub_device_instances')->whereIn('device_instance_id', $ids)->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['quantity' => 'Сначала исключите экземпляры из сборок.']);
            }
            foreach ($units as $unit) {
                if (! in_array($unit->status, ['ordered', 'incoming', 'stored'], true)) {
                    throw ValidationException::withMessages(['quantity' => 'Есть выбывшие или занятые экземпляры. Сначала сверьте их состояние.']);
                }
                if ($unit->purchase_unit > $count) {
                    if ($unit->status === 'stored' || $unit->firstReceipt()->exists()) {
                        throw ValidationException::withMessages(['quantity' => 'Корректировка затрагивает уже принятый номер '.DeviceInstance::number($unit->id).'.']);
                    }
                    $cancelled[] = DeviceInstance::number($unit->id);
                    $unit->purchase_unit = null;
                    $unit->unit_cost = '0.00';
                    $unit->saveRevision(['status' => 'cancelled'], $unit->revision, $actor, $today);

                    continue;
                }
                $unit->device_model_id = $model->id;
                $unit->unit_cost = self::rubles(intdiv($total, $count) + ($unit->purchase_unit <= $total % $count ? 1 : 0));
                $unit->revision++;
                $unit->save();
            }
            if ($count > $units->count()) {
                $this->addUnits($units->count(), $count, $total, $actor, $today);
            }
        }
        ProHistory::record($this, 'Корректировка закупки', $old + [
            'Новая модель' => $model->id, 'Теперь упаковок' => $this->quantity, 'Теперь в упаковке' => $size,
            'Сняты с учёта' => $cancelled, 'Причина' => $data['reason'],
        ]);
    }
}
