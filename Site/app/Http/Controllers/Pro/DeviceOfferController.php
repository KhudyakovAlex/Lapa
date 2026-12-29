<?php

namespace App\Http\Controllers\Pro;

use App\Http\Controllers\Controller;
use App\Models\DeviceModel;
use App\Models\DeviceOffer;
use App\Services\OfferParser;
use App\Services\OfferWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DeviceOfferController extends Controller
{
    public function ozonModels(): JsonResponse
    {
        $models = DeviceModel::with('category')->orderBy('title')->get();

        return response()->json(['models' => $models->map(fn (DeviceModel $model) => $this->ozonModel($model))]);
    }

    private function ozonModel(DeviceModel $model): array
    {
        return [
            'id' => $model->id,
            'title' => $model->title,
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
        ]);
        $offer = OfferWriter::append($model, ['shop' => 'ozon'] + $data, skipDuplicate: true);

        return response()->json([
            'id' => $offer->id,
            'created' => $offer->wasRecentlyCreated,
            'panel' => view('pro.catalog._offers', ['model' => $model->load('offers'), 'canUpdate' => true])->render(),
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
        $offer->update($data);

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
        $offer->delete();

        return back()->with('status', 'Предложение удалено.');
    }
}
