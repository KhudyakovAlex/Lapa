<?php

namespace App\Http\Controllers\Pro;

use App\Http\Controllers\Controller;
use App\Models\DeviceModel;
use App\Models\DeviceOffer;
use App\Services\OfferParser;
use App\Services\OfferWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeviceOfferController extends Controller
{
    public function ozonModels(Request $request): JsonResponse
    {
        $request->validate(['sku' => ['sometimes', 'regex:/^\d{1,20}$/D']]);
        $sku = $request->input('sku');
        $matches = $sku ? DeviceOffer::where('url', 'like', '%'.$sku.'%')->get()
            ->filter(fn (DeviceOffer $offer) => OfferWriter::ozonSku($offer->url) === $sku)->values() : collect();
        if ($request->boolean('check')) {
            return response()->json(['exists' => $matches->isNotEmpty()]);
        }
        $models = DeviceModel::with(['category:id,title', 'protocolEntry:code,title'])
            ->orderBy('title')->get(['id', 'category_id', 'title', 'archived_at', 'protocol']);

        return response()->json([
            'models' => $models->map(fn (DeviceModel $model) => $this->ozonModel($model)),
            'matches' => $matches->map(fn (DeviceOffer $offer) => $offer->only([
                'id', 'device_model_id', 'price', 'delivery_from', 'delivery_to', 'rating', 'reviews_count',
                'sales_count', 'seller', 'seller_rating', 'seller_rating_percent',
            ]) + ['revision' => $offer->revision(), 'checked_on' => $offer->checked_on?->toDateString()]),
        ]);
    }

    private function ozonModel(DeviceModel $model): array
    {
        return [
            'id' => $model->id,
            'title' => $model->title,
            'archived' => (bool) $model->archived_at,
            'category' => $model->category?->title,
            'protocol' => $model->protocolLabel(),
        ];
    }

    public function storeOzon(Request $request, DeviceModel $model): JsonResponse
    {
        if ($request->input('model') !== $this->ozonModel($model)) {
            return response()->json(['message' => 'Модель изменилась. Откройте окно добавления заново.'], 409);
        }

        $data = $request->validate([
            'url' => ['required', 'string', 'max:2048', 'regex:~^https://(?:www\.)?ozon\.ru/product/(?:[a-zA-Z0-9_-]+-)?[0-9]+/?$~D'],
            'price' => ['required', 'numeric', 'min:0.01', 'decimal:0,2'],
            'delivery_from' => ['nullable', 'integer'],
            'delivery_to' => ['nullable', 'integer'],
            'verified' => ['sometimes', 'boolean'],
        ]);
        if ($request->boolean('verified') && ! isset($data['delivery_from']) && ! isset($data['delivery_to'])) {
            abort(422);
        }
        unset($data['verified']);
        $data += $request->only(['rating', 'reviews_count', 'sales_count', 'seller', 'seller_rating']);
        $updating = $request->has('offer_id');
        if ($updating) {
            $input = $request->validate([
                'offer_id' => ['required', 'integer', 'min:1'],
                'revision' => ['required', 'string', 'size:64'],
                'verified' => ['required', 'boolean'],
            ]);
            $offer = DB::transaction(function () use ($model, $input, $data) {
                $current = $model->offers()->lockForUpdate()->find($input['offer_id']);
                abort_if(! $current || $current->revision() !== $input['revision']
                    || OfferWriter::ozonSku($current->url) !== OfferWriter::ozonSku($data['url']), 409);
                $changes = array_filter($data, fn ($value) => $value !== null);
                if ($current->seller && isset($changes['seller'])) {
                    abort_if(mb_strtolower($current->seller) !== mb_strtolower($changes['seller']), 409);
                }
                if (isset($changes['delivery_from']) || isset($changes['delivery_to'])) {
                    $changes += ['delivery_from' => null, 'delivery_to' => null];
                }
                if (isset($changes['seller_rating'])) {
                    $changes['seller_rating_percent'] = false;
                }
                $changes['checked_on'] = $input['verified'] ? now('Europe/Moscow')->toDateString() : $current->checked_on?->toDateString();
                $changes['url'] = $current->url;
                $validated = OfferWriter::validate($changes + $current->only(['shop', 'delivery_from', 'delivery_to']));
                $current->update(array_intersect_key($validated, $changes));

                return $current;
            });
        } else {
            if (! $request->boolean('verified')) {
                $data['checked_on'] = null;
            }
            $offer = OfferWriter::append($model, ['shop' => 'ozon'] + $data, skipDuplicate: true);
        }

        return response()->json([
            'id' => $offer->id,
            'created' => $offer->wasRecentlyCreated,
            'updated' => $updating,
            'panel' => view('pro.catalog._offers', ['model' => $model->fresh('offers'), 'canUpdate' => true])->render(),
        ]);
    }

    public function preview(Request $request, OfferParser $parser): JsonResponse
    {
        $data = $request->validate([
            'url' => ['required', 'string', 'max:2048', 'url:http,https'],
            'text' => ['nullable', 'string', 'max:12000'],
        ]);

        return response()->json($parser->preview($data['url'], $data['text'] ?? null));
    }

    public function rows(Request $request, DeviceModel $model)
    {
        if ($request->filled('check') && app()->environment('local', 'testing')) {
            $rejection = OfferWriter::rejection($request->user()->id, $model->id);
            if ($rejection && $rejection['check'] === $request->query('check')) {
                return response()->json(['reason' => $rejection['reason']]);
            }
        }

        if (! $model->offers()->where('id', '>', $request->integer('after'))->exists()) {
            return response()->noContent();
        }

        return view('pro.catalog._offers', ['model' => $model->load('offers'), 'canUpdate' => true]);
    }

    public function store(Request $request, DeviceModel $model)
    {
        OfferWriter::append($model, $request->all());

        return back()->with('status', 'Предложение добавлено.');
    }

    public function update(Request $request, DeviceOffer $offer)
    {
        $data = OfferWriter::validate($request->all());
        DB::transaction(function () use ($offer, $data, $request) {
            $model = DeviceModel::lockForUpdate()->findOrFail($offer->device_model_id);
            $current = $model->offers()->lockForUpdate()->findOrFail($offer->id);
            if ($request->input('revision') !== $current->revision()) {
                throw ValidationException::withMessages(['revision' => 'Предложение изменилось. Откройте его заново и сравните условия.']);
            }
            if ($existing = OfferWriter::duplicate($model, $data, $offer->id)) {
                throw ValidationException::withMessages(['url' => 'Откройте для обновления предложение №'.$existing->id.'.']);
            }
            if (! $request->has('checked_on')) {
                unset($data['checked_on']);
            }
            $current->update($data);
        });

        return back()->with('status', 'Предложение сохранено.');
    }

    public function move(Request $request, DeviceOffer $offer)
    {
        $data = $request->validate(['direction' => ['required', 'in:up,down']]);

        $siblings = DeviceOffer::query()
            ->where('device_model_id', $offer->device_model_id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->values();

        $index = $siblings->search(fn (DeviceOffer $item) => $item->id === $offer->id);
        $target = $data['direction'] === 'up' ? $index - 1 : $index + 1;
        if ($index === false || $target < 0 || $target >= $siblings->count()) {
            return back();
        }

        $items = $siblings->all();
        [$items[$index], $items[$target]] = [$items[$target], $items[$index]];
        foreach ($items as $position => $item) {
            if ($item->sort_order !== $position + 1) {
                $item->update(['sort_order' => $position + 1]);
            }
        }

        return back();
    }

    public function destroy(DeviceOffer $offer)
    {
        $categoryId = OfferWriter::remove($offer);
        if ($categoryId !== null) {
            return redirect()->route('pro.catalog.models.index', ['category' => $categoryId])
                ->with('status', 'Последнее предложение и модель удалены.');
        }

        $archived = DeviceModel::whereKey($offer->device_model_id)->whereNotNull('archived_at')->exists();

        return back()->with('status', $archived ? 'Последнее предложение снято. Модель в архиве.' : 'Предложение удалено.');
    }
}
