<?php

namespace App\Http\Controllers\Pro;

use App\Http\Controllers\Controller;
use App\Models\MarketplacePurchase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MarketplaceTrackingController extends Controller
{
    private function json(array $data): JsonResponse
    {
        return response()->json($data)->header('Cache-Control', 'private, no-store');
    }

    public function targets(Request $request, int $account): JsonResponse
    {
        $user = $request->user()->id;
        $record = DB::table('marketplace_accounts')->where('user_id', $user)->find($account);
        abort_unless($record, 404);

        return $this->json([
            'user' => $user, 'key' => $record->connection_key, 'shop' => $record->shop,
            'journal' => route('pro.marketplaces.runs', $account),
            'targets' => MarketplacePurchase::where('user_id', $user)->where('marketplace_account_id', $account)
                ->orderBy('status_checked_at')->orderByDesc('id')
                ->get(['line_key', 'order_number', 'status_revision']),
        ]);
    }

    public function record(Request $request, int $account): JsonResponse
    {
        $actor = $request->user();
        $user = $actor->id;
        $canMove = $actor->hasPanel('instances') && $actor->hasPermission('instances', 'read')
            && $actor->hasPermission('instances', 'update');

        return DB::transaction(function () use ($request, $account, $user, $canMove) {
            $record = DB::table('marketplace_accounts')->where('user_id', $user)->lockForUpdate()->find($account);
            abort_unless($record && $record->connection_key === $request->input('connection_key'), 404);
            $rows = $request->validate([
                'rows' => ['required', 'array', 'list', 'max:500'],
                'rows.*' => ['array:line_key,status_revision,status'],
                'rows.*.line_key' => ['required', 'distinct', 'regex:/^[a-f0-9]{64}$/D'],
                'rows.*.status_revision' => ['required', 'integer', 'min:0'],
                'rows.*.status' => ['required', 'string', 'max:100'],
            ])['rows'];
            $items = MarketplacePurchase::where('user_id', $user)->where('marketplace_account_id', $account)
                ->whereIn('line_key', array_column($rows, 'line_key'))->lockForUpdate()->get()->keyBy('line_key');
            abort_unless($items->count() === count($rows), 404);

            $checked = $changed = [];
            $moved = [];
            foreach ($rows as $row) {
                $item = $items[$row['line_key']];
                $status = MarketplacePurchase::normalizeStatus($row['status']);
                if (! $status || $item->status_revision != $row['status_revision']) {
                    continue;
                }

                $before = $item->observed_status ?? MarketplacePurchase::normalizeStatus($item->status);
                if ($before !== $status) {
                    DB::table('marketplace_status_events')->insert([
                        'marketplace_purchase_id' => $item->id, 'previous_status' => $before, 'status' => $status,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                    $changed[] = $item->id;
                }
                $item->observed_status = $status;
                $item->status_checked_at = now();
                $item->status_revision++;
                $item->save();
                if ($canMove && ($count = $item->markDispatched())) {
                    $moved[$item->id] = $count;
                }
                $checked[$item->id] = $status;
            }

            return $this->json(['checked' => $checked, 'changed' => count($changed), 'moved' => $moved]);
        });
    }

    public function alerts(Request $request): JsonResponse
    {
        $user = $request->user()->id;
        $events = DB::table('marketplace_status_events as e')
            ->join('marketplace_purchases as p', 'p.id', '=', 'e.marketplace_purchase_id')
            ->join('device_models as m', 'm.id', '=', 'p.device_model_id')
            ->where('p.user_id', $user)->whereNull('e.read_at');
        $count = $events->count();

        return $this->json([
            'user' => $user, 'count' => $count,
            'events' => $events->orderByDesc('e.id')->limit(20)->get([
                'e.id', 'p.id as purchase', 'm.title', 'm.archived_at', 'p.account_name', 'p.shop',
                'e.previous_status', 'e.status', 'e.created_at',
            ]),
        ]);
    }

    public function read(Request $request): JsonResponse
    {
        $ids = $request->validate([
            'ids' => ['required', 'array', 'list', 'max:20'],
            'ids.*' => ['required', 'integer', 'min:1'],
        ])['ids'];
        DB::table('marketplace_status_events')->whereIn('id', $ids)->whereNull('read_at')
            ->whereIn('marketplace_purchase_id', MarketplacePurchase::where('user_id', $request->user()->id)->select('id'))
            ->update(['read_at' => now(), 'updated_at' => now()]);

        return $this->alerts($request);
    }
}
