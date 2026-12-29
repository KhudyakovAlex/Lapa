<?php

namespace App\Http\Controllers\Pro;

use App\Http\Controllers\Controller;
use App\Models\DeviceModel;
use App\Models\DeviceOffer;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DeviceOfferController extends Controller
{
    public function store(Request $request, DeviceModel $model)
    {
        $data = $this->validateOffer($request);
        $data['sort_order'] = (int) DeviceOffer::where('device_model_id', $model->id)->max('sort_order') + 1;
        $model->offers()->create($data);

        return back()->with('status', 'Предложение добавлено.');
    }

    public function update(Request $request, DeviceOffer $offer)
    {
        $data = $this->validateOffer($request);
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

    /**
     * @return array<string, mixed>
     */
    private function validateOffer(Request $request): array
    {
        // Цену вводят по-русски: «1 990,50»; numeric принимает только точку.
        if (is_string($request->input('price'))) {
            $price = preg_replace('/\s+/u', '', $request->input('price'));
            $price = str_replace(',', '.', $price);
            $request->merge(['price' => $price === '' ? null : $price]);
        }

        $data = $request->validate([
            'shop' => ['nullable', Rule::in(array_keys(DeviceOffer::SHOPS))],
            'url' => ['required', 'string', 'max:2048', 'url:http,https'],
            'price' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'delivery_from' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'delivery_to' => ['nullable', 'integer', 'min:0', 'max:3650'],
        ]);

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
