<?php

namespace App\Http\Controllers\Pro;

use App\Http\Controllers\Controller;
use App\Models\Warehouse;
use App\Services\AddressMap\AddressSelection;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class WarehouseController extends Controller
{
    public function index()
    {
        return view('pro.warehouses.index', ['warehouses' => Warehouse::orderBy('id')->get()]);
    }

    public function create()
    {
        return view('pro.warehouses.card', ['warehouse' => new Warehouse]);
    }

    public function show(Request $request, Warehouse $warehouse)
    {
        $user = $request->user();
        if ($user->hasPanel('hubs') && $user->hasPermission('hubs', 'read')) {
            $warehouse->load(['hubs' => fn ($q) => $q->with('hubModel')->orderBy('title')]);
        }
        if ($user->hasPanel('instances') && $user->hasPermission('instances', 'read')) {
            $warehouse->load(['instances' => fn ($q) => $q->with(['model.category', 'hubs:id,title'])->orderBy('id')]);
        }

        return view('pro.warehouses.card', compact('warehouse'));
    }

    public function store(Request $request)
    {
        $warehouse = Warehouse::create($this->fields($request));

        return to_route('pro.warehouses.show', $warehouse)->with('status', 'Склад добавлен.');
    }

    public function update(Request $request, Warehouse $warehouse)
    {
        $warehouse->update($this->fields($request, $warehouse));

        return to_route('pro.warehouses.show', $warehouse)->with('status', 'Склад сохранён.');
    }

    private function fields(Request $request, ?Warehouse $warehouse = null): array
    {
        $data = $request->validate(AddressSelection::rules() + [
            'title' => ['required', 'string', 'max:255', Rule::unique('warehouses')->ignore($warehouse?->id)],
            'latitude' => ['required', 'numeric', 'between:-85.051128,85.051128'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ], [
            'title.unique' => 'Склад с таким названием уже есть.',
            'address_key.required' => 'Выберите здание из подсказок адресной базы.',
            'address_version.required' => 'Выберите здание из подсказок адресной базы.',
            'unit_type.required_with' => 'Укажите тип помещения.',
            'latitude.required' => 'Выберите точку на карте или укажите координаты.',
            'longitude.required' => 'Выберите точку на карте или укажите координаты.',
        ]);

        return $request->only(['title', 'latitude', 'longitude']) + AddressSelection::resolve($data);
    }
}
