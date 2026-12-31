<?php

namespace App\Http\Controllers\Pro;

use App\Http\Controllers\Controller;
use App\Models\DeviceModel;
use App\Models\MarketplacePurchase;
use App\Models\Warehouse;
use App\Services\PurchaseRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PurchaseController extends Controller
{
    private function today(): string
    {
        return now('Europe/Moscow')->toDateString();
    }

    public function show(Request $request, int $purchase): Response
    {
        $user = $request->user();
        $item = MarketplacePurchase::where('user_id', $user->id)->with('model:id,title,archived_at')->findOrFail($purchase);
        $excluded = fn ($q) => $q->whereIn('status', MarketplacePurchase::EXCLUDED);
        $item->loadCount(['instances as excluded_count' => $excluded])->loadSum(['instances as excluded_cost' => $excluded], 'unit_cost');
        $rule = $item->marketplace_account_id && $item->product_id
            ? PurchaseRules::forAccount($user->id, $item->marketplace_account_id, $item->shop)->get(PurchaseRules::key($item)) : null;

        return response()->view('pro.purchase', [
            'purchase' => $item, 'instances' => $item->instances()->with('warehouse:id,title')->simplePaginate(100),
            'warehouses' => Warehouse::choices($user),
            'rule' => $rule,
            'models' => DeviceModel::orderBy('title')->get(['id', 'title', 'archived_at']),
            'amountEvents' => DB::table('marketplace_amount_events')->where('marketplace_purchase_id', $item->id)
                ->latest('id')->limit(20)->get(),
            'canEditPickup' => $user->hasPermission('marketplaces', 'update'),
            'events' => DB::table('marketplace_status_events')->where('marketplace_purchase_id', $item->id)
                ->latest('id')->limit(20)->get(),
            'canUpdate' => $user->hasPermission('marketplaces', 'update') && $user->hasPermission('instances', 'update'),
            'today' => $this->today(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function repeats(Request $request, int $purchase): RedirectResponse
    {
        $fields = $request->validate(['enabled' => ['required', 'boolean'], 'source' => ['required', 'integer']]);
        $user = $request->user()->id;
        $item = MarketplacePurchase::where('user_id', $user)->whereNotNull('units_per_pack')->findOrFail($purchase);
        DB::transaction(function () use ($item, $fields, $user) {
            $account = DB::table('marketplace_accounts')->where('user_id', $user)
                ->lockForUpdate()->find($item->marketplace_account_id);
            abort_unless($account, 404);
            $rule = PurchaseRules::forAccount($user, $account->id, $account->shop)->get(PurchaseRules::key($item));
            if (! $rule || $rule['source'] != $fields['source'] || ($fields['enabled'] && (! $rule['eligible'] || $rule['trusted']))) {
                throw ValidationException::withMessages(['enabled' => 'Обновите закупку и проверьте соответствие предложению.']);
            }
            MarketplacePurchase::whereKey($fields['enabled'] ? $item->id : $rule['source'])
                ->where('user_id', $user)->where('marketplace_account_id', $account->id)
                ->update(['trust_repeats' => $fields['enabled']]);
        });

        return ($request->boolean('from_marketplaces')
            ? to_route('pro.marketplaces.index')
            : to_route('pro.marketplaces.purchase', $purchase))
            ->with('status', $fields['enabled'] ? 'Автосоздание разрешено.' : 'Автосоздание отключено.');
    }

    public function correct(Request $request, int $purchase): RedirectResponse
    {
        $data = $request->validate([
            'review_revision' => ['required', 'integer'], 'device_model_id' => ['required', 'integer', 'exists:device_models,id'],
            'quantity' => ['required', 'integer', 'between:1,10000'], 'units_per_pack' => ['nullable', 'integer', 'between:1,10000'],
            'reason' => ['required', 'string', 'max:1000'],
        ]);
        DB::transaction(function () use ($data, $request, $purchase) {
            $query = MarketplacePurchase::where('user_id', $request->user()->id)->whereKey($purchase);
            $account = $query->value('marketplace_account_id');
            if ($account) {
                DB::table('marketplace_accounts')->lockForUpdate()->find($account);
            }
            $query->lockForUpdate()->firstOrFail()->correct($data, $request->user()->login);
        }, 3);

        return to_route('pro.marketplaces.purchase', $purchase)->with('status', 'Закупка скорректирована. Проверьте разрешение на повторные закупки.');
    }

    public function amount(Request $request, int $purchase): RedirectResponse
    {
        $data = $request->validate(['accept' => ['required', 'boolean'], 'review_revision' => ['required', 'integer']]);
        DB::transaction(function () use ($request, $data, $purchase) {
            $item = MarketplacePurchase::where('user_id', $request->user()->id)->lockForUpdate()->findOrFail($purchase);
            if ($item->review_revision != $data['review_revision']) {
                throw ValidationException::withMessages(['amount' => 'Сумма изменилась. Обновите закупку.']);
            }
            $item->reviewAmount((bool) $data['accept'], $request->user()->login);
        });

        return to_route('pro.marketplaces.purchase', $purchase)->with('status', 'Сумма проверена.');
    }

    public function pickup(Request $request, int $purchase): RedirectResponse
    {
        $item = MarketplacePurchase::where('user_id', $request->user()->id)->findOrFail($purchase);
        $fields = $request->validate(['pickup_place' => ['present', 'nullable', 'string', 'max:120']]);
        $item->pickup_place = $fields['pickup_place'];
        $item->save();

        return to_route('pro.marketplaces.purchase', $purchase)->with('status', 'Место получения сохранено.');
    }

    public function store(Request $request, int $purchase): RedirectResponse
    {
        $created = DB::transaction(function () use ($request, $purchase) {
            $account = MarketplacePurchase::where('user_id', $request->user()->id)->whereKey($purchase)->value('marketplace_account_id');
            if ($account) {
                DB::table('marketplace_accounts')->lockForUpdate()->find($account);
            }
            $item = MarketplacePurchase::where('user_id', $request->user()->id)->lockForUpdate()->findOrFail($purchase);
            $data = $request->validate([
                'units_per_pack' => ['required', 'integer', 'min:1', 'max:'.MarketplacePurchase::MAX_UNITS],
                'amount' => ['required', 'regex:/^\d{1,10}([.,]\d{1,2})?$/D'],
                'occurred_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$this->today()],
            ]);

            $created = $item->registerUnits($data['units_per_pack'], str_replace(',', '.', $data['amount']),
                $data['occurred_on'], $request->user()->login);
            if ($created) {
                $item->markDispatched();
            }

            return $created;
        });

        return to_route('pro.marketplaces.purchase', $purchase)
            ->with('status', $created ? 'Экземпляры созданы.' : 'Партия уже создана.');
    }

    public function move(Request $request, int $purchase): RedirectResponse
    {
        $count = DB::transaction(function () use ($request, $purchase) {
            $item = MarketplacePurchase::where('user_id', $request->user()->id)->lockForUpdate()->findOrFail($purchase);
            $data = $request->validate([
                'units' => ['required', 'array', 'max:100'],
                'units.*' => ['required', 'integer', 'min:1'],
                'status' => ['required', Rule::in(['incoming', 'stored', 'cancelled', 'supplier_return'])],
                'occurred_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.$this->today()],
                'warehouse_id' => Warehouse::visibleTo($request->user()) ? ['nullable', 'integer', 'exists:warehouses,id'] : ['missing'],
                'location' => ['nullable', 'string', 'max:255'],
                'tracking' => ['nullable', 'string', 'max:255'],
            ], ['units.required' => 'Отметьте хотя бы один экземпляр.']);

            $units = $item->instances()->whereKey(array_keys($data['units']))->lockForUpdate()->get();
            abort_unless($units->count() === count($data['units']), 404);
            $fields = array_filter($request->only(['status', 'warehouse_id', 'location', 'tracking']), fn ($value) => $value !== null);
            foreach ($units as $unit) {
                abort_unless(isset($data['units'][$unit->id]), 404);
                $pending = in_array($unit->status, ['ordered', 'incoming'], true);
                if ((! $pending && $fields['status'] !== 'supplier_return') || $unit->status === $fields['status']) {
                    throw ValidationException::withMessages(['status' => 'Проверьте этапы отмеченных экземпляров.']);
                }
                $unit->saveRevision($fields, $data['units'][$unit->id], $request->user()->login, $data['occurred_on']);
            }

            return $units->count();
        });

        return to_route('pro.marketplaces.purchase', ['purchase' => $purchase, 'page' => max(1, $request->integer('page'))])
            ->with('status', 'Обновлено экземпляров — '.$count.'.');
    }
}
