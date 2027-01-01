<?php

namespace App\Http\Controllers\Pro;

use App\Http\Controllers\Controller;
use App\Models\DeviceOffer;
use App\Models\MarketplacePurchase;
use App\Services\MarketplaceDirectory;
use App\Services\PurchaseRules;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class MarketplaceController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $accounts = DB::table('marketplace_accounts')->where('user_id', $user->id)
            ->orderBy('id')->get()->groupBy('shop');

        $mobilePurchases = $request->header('X-Pro-Panel') === 'mobile' && ! $request->boolean('accounts');

        return response()->view($mobilePurchases ? 'pro.mobile.purchases' : 'pro.marketplaces', [
            'shops' => $this->shops(),
            'accounts' => $accounts,
            'canUpdate' => $user->hasPermission('marketplaces', 'update'),
            'canReadCatalog' => $user->hasPermission('catalog', 'read'),
            'overview' => $user->hasPermission('catalog', 'read') && $user->hasPanel('instances') && $user->hasPermission('instances', 'read')
                ? $this->overview($user->id) : null,
            'purchases' => $user->hasPermission('catalog', 'read') ? $this->history($user->id) : [],
        ])->header('Cache-Control', 'private, no-store');
    }

    private function shops(): array
    {
        $directory = app(MarketplaceDirectory::class);
        $shops = [];
        foreach (MarketplacePurchase::ORDER_PAGES as $code => $url) {
            $shops[$code] = [$directory->label($code) ?? $code, $url];
        }

        return $shops;
    }

    private function overview(int $user): array
    {
        $rows = DB::table('marketplace_purchases as p')
            ->join('device_models as m', 'm.id', '=', 'p.device_model_id')
            ->leftJoin('device_instances as i', fn ($join) => $join->on('i.marketplace_purchase_id', '=', 'p.id')->whereNotNull('i.purchase_unit'))
            ->where('p.user_id', $user)
            ->select('p.id', 'p.shop', 'p.account_name', 'p.pickup_place', 'p.marketplace_account_id', 'm.title', 'm.archived_at',
                'p.observed_status', 'p.status', 'i.status as stage')
            ->selectRaw('count(i.id) as units, sum(i.unit_cost) as cost')
            ->groupBy('p.id', 'p.shop', 'p.account_name', 'p.pickup_place', 'p.marketplace_account_id', 'm.title', 'm.archived_at',
                'p.observed_status', 'p.status', 'i.status')
            ->orderBy('p.id')->get();

        $expected = $transit = $kopecks = $received = $unregistered = 0;
        $pickup = [];
        foreach ($rows as $row) {
            if ($row->stage === null) {
                $unregistered++;
            } elseif (in_array($row->stage, ['ordered', 'incoming'], true)) {
                $expected += $row->units;
                $status = MarketplacePurchase::normalizeStatus($row->observed_status ?? $row->status);
                if ($row->marketplace_account_id && in_array($status, MarketplacePurchase::PICKUP, true)) {
                    if (! isset($pickup[$row->id])) {
                        $pickup[$row->id] = $row;
                    } else {
                        $pickup[$row->id]->units += $row->units;
                    }
                } elseif ($row->stage === 'incoming') {
                    $transit += $row->units;
                    $kopecks += (int) round($row->cost * 100);
                }
            } elseif (! in_array($row->stage, ['cancelled', 'supplier_return'], true)) {
                $received += $row->units;
            }
        }

        $differences = MarketplacePurchase::where('user_id', $user)->whereNotNull('units_per_pack')
            ->withCount(['instances as excluded_count' => fn ($q) => $q->whereIn('status', MarketplacePurchase::EXCLUDED)])
            ->orderByDesc('id')->get()->mapWithKeys(fn ($item) => [$item->id => $item->differences()])->filter();

        return compact('expected', 'transit', 'kopecks', 'received', 'unregistered', 'pickup', 'differences');
    }

    public function summary(Request $request): JsonResponse
    {
        $user = $request->user()->id;

        return response()->json(['user' => $user, 'html' => view('pro._purchase_summary', [
            'overview' => $this->overview($user), 'shops' => $this->shops(),
        ])->render()])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request): RedirectResponse
    {
        $fields = $request->validate([
            'shop' => ['required', Rule::in(array_keys(MarketplacePurchase::ORDER_PAGES))],
            'name' => ['required', 'string', 'max:80'],
            'connection_key' => ['required', 'uuid:4'],
        ]);
        $fields['user_id'] = $request->user()->id;
        $fields['connection_key'] = strtolower($fields['connection_key']);

        try {
            DB::table('marketplace_accounts')->insert($fields + ['created_at' => now(), 'updated_at' => now()]);
        } catch (UniqueConstraintViolationException) {
            return to_route('pro.marketplaces.index')->with('error', 'Этот аккаунт или название уже используется на площадке.');
        }

        return to_route('pro.marketplaces.index')->with('status', 'Аккаунт подключён.');
    }

    private function history(int $user)
    {
        return DB::table('marketplace_purchases as p')->join('device_models as m', 'm.id', '=', 'p.device_model_id')
            ->where('p.user_id', $user)->orderByDesc('p.id')
            ->simplePaginate(30, ['p.*', 'm.title as model', 'm.archived_at'])->withPath(route('pro.marketplaces.index'));
    }

    public function preview(Request $request, int $account): JsonResponse
    {
        $user = $request->user()->id;
        $record = DB::table('marketplace_accounts')->where('user_id', $user)->find($account);
        abort_unless($record, 404);
        $offers = DeviceOffer::get(['shop', 'url', 'device_model_id'])
            ->filter(fn ($offer) => $offer->marketplace() === $record->shop)->values();
        $actor = $request->user();
        $canReconcile = $actor->hasPanel('instances') && $actor->hasPermission('instances', 'read')
            && $actor->hasPermission('instances', 'update');

        return response()->json([
            'key' => $record->connection_key,
            'models' => DB::table('device_models')->orderBy('title')->get(['id', 'title', 'archived_at']),
            'offers' => $offers,
            'reconcile' => $canReconcile ? route('pro.marketplaces.reconcile', $account) : null,
            'rules' => $canReconcile ? PurchaseRules::forAccount($user, $account, $record->shop, $offers)
                ->map(fn ($rule) => $rule + ['manage' => route('pro.marketplaces.repeats', $rule['source'])])->values() : [],
            'runs' => DB::table('marketplace_sync_runs')->where('marketplace_account_id', $account)
                ->latest('id')->limit(30)->get(['created_at', 'discover', 'checked', 'changed', 'added', 'skipped', 'failure']),
            'imported' => DB::table('marketplace_purchases')->where('user_id', $user)
                ->where('marketplace_account_id', $account)
                ->get(['line_key', 'device_model_id', 'product_id', 'quantity', 'status_revision', 'review_revision'])->keyBy('line_key'),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function recordRun(Request $request, int $account): JsonResponse
    {
        $count = ['required', 'integer', 'between:0,1000000'];
        $data = $request->validate([
            'discover' => ['required', 'boolean'], 'checked' => $count, 'changed' => $count,
            'added' => $count, 'skipped' => $count,
            'failure' => ['nullable', Rule::in(['extension', 'account', 'read', 'reconcile', 'tracking'])],
        ]);
        DB::transaction(function () use ($request, $account, $data) {
            $record = DB::table('marketplace_accounts')->where('user_id', $request->user()->id)
                ->lockForUpdate()->find($account);
            abort_unless($record && $record->connection_key === $request->input('connection_key'), 404);
            $runs = DB::table('marketplace_sync_runs')->where('marketplace_account_id', $account);
            $runs->insert($data + ['marketplace_account_id' => $account, 'created_at' => now()]);
            $cutoff = (clone $runs)->latest('id')->offset(29)->limit(1)->value('id');
            if ($cutoff) {
                $runs->where('id', '<', $cutoff)->delete();
            }
        });

        return response()->json(['saved' => true])->header('Cache-Control', 'private, no-store');
    }

    private function rowValidation(string $shop, bool $automatic): array
    {
        $money = ['nullable', 'regex:/^\d{1,10}([.]\d{1,2})?$/D'];

        return [
            'rows' => [$automatic ? 'sometimes' : 'required', 'array', 'list', 'max:100'],
            'rows.*' => ['array:line_key,device_model_id,order_number,product_id,variant,title,seller,quantity,price,amount,status'],
            'rows.*.line_key' => ['required', 'distinct', 'regex:/^[a-f0-9]{64}$/D'],
            'rows.*.device_model_id' => $automatic ? ['missing'] : ['required', 'integer', 'exists:device_models,id'],
            'rows.*.order_number' => [Rule::requiredIf($shop !== 'wb'), 'nullable', 'string', 'max:64',
                $shop === 'ozon' ? 'regex:/^\d+-\d+$/' : 'regex:/^\d+$/'],
            'rows.*.product_id' => [$automatic ? 'required' : 'nullable', 'string', 'regex:/^\d{1,40}$/'],
            'rows.*.variant' => ['nullable', 'string', 'regex:/^\d{1,40}$/'],
            'rows.*.title' => ['required', 'string', 'max:500'],
            'rows.*.seller' => ['nullable', 'string', 'max:255'],
            'rows.*.quantity' => ['required', 'integer', 'between:1,10000'],
            'rows.*.price' => $money,
            'rows.*.amount' => $money,
            'rows.*.status' => ['nullable', 'string', 'max:100'],
            'observations' => [$automatic ? 'sometimes' : 'missing', 'array', 'list', 'max:500'],
            'observations.*' => ['array:line_key,review_revision,quantity,price,amount'],
            'observations.*.line_key' => ['required', 'distinct', 'regex:/^[a-f0-9]{64}$/D'],
            'observations.*.review_revision' => ['required', 'integer', 'min:0'],
            'observations.*.quantity' => ['nullable', 'integer', 'between:0,10000'],
            'observations.*.price' => $money,
            'observations.*.amount' => $money,
        ];
    }

    // Сериализуем импорт владельца по площадке, в том числе из разных подключений.
    private function priorLines(int $user, object $record, array $rows)
    {
        DB::table('users')->lockForUpdate()->find($user);

        return MarketplacePurchase::where('user_id', $user)->where('shop', $record->shop)
            ->where(fn ($q) => $q->whereNull('marketplace_account_id')->orWhere('marketplace_account_id', '!=', $record->id))
            ->whereIn('line_key', array_column($rows, 'line_key'))->lockForUpdate()->pluck('id', 'line_key');
    }

    public function reconcile(Request $request, int $account): JsonResponse
    {
        $user = $request->user()->id;
        [$created, $changed] = DB::transaction(function () use ($request, $account, $user) {
            $record = DB::table('marketplace_accounts')->where('user_id', $user)->lockForUpdate()->find($account);
            abort_unless($record && $record->connection_key === $request->input('connection_key'), 404);
            $data = $request->validate($this->rowValidation($record->shop, true));
            $rows = $data['rows'] ?? [];
            $observations = collect($data['observations'] ?? [])->keyBy('line_key');
            $known = MarketplacePurchase::where('user_id', $user)->where('marketplace_account_id', $account)
                ->whereIn('line_key', [...$observations->keys(), ...array_column($rows, 'line_key')])
                ->lockForUpdate()->get()->keyBy('line_key');
            $changed = [];
            foreach ($observations as $key => $row) {
                if ($item = $known->get($key)) {
                    $item->observeOrder($row);
                    if ($item->units_per_pack && $item->wasChanged('review_revision')) {
                        $changed[] = $item->id;
                    }
                }
            }
            $created = [];
            if (! $rows) {
                return [$created, $changed];
            }
            $prior = $this->priorLines($user, $record, $rows);
            $rules = PurchaseRules::forAccount($user, $account, $record->shop);
            $remaining = MarketplacePurchase::MAX_UNITS;
            foreach ($rows as $row) {
                if ($known->has($row['line_key']) || $prior->has($row['line_key'])) {
                    continue;
                }
                $item = (new MarketplacePurchase)->forceFill($row + [
                    'user_id' => $user, 'marketplace_account_id' => $account, 'automatic' => true,
                    'shop' => $record->shop, 'account_name' => $record->name,
                ]);
                $rule = $rules->get(PurchaseRules::key($item));
                if (! $rule || ! $item->canRepeat($rule) || $item->quantity * $rule['units_per_pack'] > $remaining) {
                    continue;
                }
                $item->device_model_id = $rule['device_model_id'];
                $item->observed_status = $item->status;
                $item->status_checked_at = now();
                $item->registerUnits($rule['units_per_pack'], $item->suggestedAmount(),
                    now('Europe/Moscow')->toDateString(), 'Автоучёт · '.$item->shop);
                $item->markDispatched();
                $remaining -= $item->quantity * $rule['units_per_pack'];
                $created[$item->line_key] = $item->device_model_id;
            }

            return [$created, $changed];
        });

        return response()->json(['created' => $created, 'changed' => $changed,
            'history' => $created ? view('pro._purchases', ['purchases' => $this->history($user)])->render() : null,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function import(Request $request, int $account): JsonResponse
    {
        $user = $request->user()->id;
        $added = DB::transaction(function () use ($request, $account, $user) {
            $record = DB::table('marketplace_accounts')->where('user_id', $user)->lockForUpdate()->find($account);
            abort_unless($record && $record->connection_key === $request->input('connection_key'), 404);
            $rows = $request->validate($this->rowValidation($record->shop, false))['rows'];

            // Блокировка подключения сериализует параллельные подтверждения из разных вкладок.
            $known = DB::table('marketplace_purchases')->where('marketplace_account_id', $account)
                ->whereIn('line_key', array_column($rows, 'line_key'))->pluck('device_model_id', 'line_key');
            $prior = $this->priorLines($user, $record, $rows);
            $count = 0;
            foreach ($rows as $row) {
                if ($previous = $prior->get($row['line_key'])) {
                    throw ValidationException::withMessages(['rows' => 'Позиция уже есть в истории, закупка №'.$previous.'. Сверьте её перед импортом.']);
                }
                if (isset($known[$row['line_key']])) {
                    if ($known[$row['line_key']] != $row['device_model_id']) {
                        throw ValidationException::withMessages(['rows' => 'Позиция уже привязана к другой модели. Повторите синхронизацию.']);
                    }

                    continue;
                }
                DB::table('marketplace_purchases')->insert($row + [
                    'user_id' => $user, 'marketplace_account_id' => $account,
                    'shop' => $record->shop, 'account_name' => $record->name,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $count++;
            }

            return $count;
        });

        return response()->json([
            'added' => $added,
            'history' => view('pro._purchases', ['purchases' => $this->history($user)])->render(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function destroy(Request $request, int $account): RedirectResponse
    {
        $query = DB::table('marketplace_accounts')
            ->where('user_id', $request->user()->id)->where('id', $account);
        $record = $query->first();
        abort_unless($record && $query->delete(), 404);

        return to_route('pro.marketplaces.index')->with('status', 'Аккаунт отключён.')
            ->with('detached.'.$record->shop, $record->connection_key);
    }
}
