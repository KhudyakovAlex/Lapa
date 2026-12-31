<?php

namespace App\Http\Controllers\Pro;

use App\Http\Controllers\Controller;
use App\Models\CatalogCategory;
use App\Models\DeviceModel;
use App\Models\DevicePhoto;
use App\Models\DeviceProtocol;
use App\Models\HubModelSlot;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DeviceModelController extends Controller
{
    public function index(Request $request)
    {
        $protocols = $this->protocols();
        if ($request->header('X-Pro-Panel') === 'model') {
            $selectedModel = DeviceModel::with(['offers', 'photos'])->findOrFail($request->integer('model'));
            $categories = CatalogCategory::orderBy('sort_order')->orderBy('id')->get();

            return view('pro.catalog.model_panel', compact('selectedModel', 'categories', 'protocols'));
        }

        $categories = CatalogCategory::orderBy('sort_order')->orderBy('id')->get()->keyBy('id');
        $selectedModel = $request->integer('model') ? DeviceModel::find($request->integer('model')) : null;
        $category = $categories->get($request->integer('category') ?: $selectedModel?->category_id);
        $selectedCategory = $category?->id;

        $allModels = DeviceModel::with(['offers', 'photos'])
            ->when($category?->hub_part_key && $request->user()->hasPanel('instances') && $request->user()->hasPermission('instances', 'read'),
                fn ($query) => $query->withCount([
                    'instances as available_count' => fn ($q) => $q->where('status', 'stored')->doesntHave('hubs')->doesntHave('blockingIssues'),
                    'instances as installed_count' => fn ($q) => $q->has('hubs'),
                    'instances as expected_count' => fn ($q) => $q->whereIn('status', ['ordered', 'incoming']),
                ]))
            ->when($category, fn ($query) => $query->whereIn('category_id', $category->descendantIds($categories)))
            ->orderBy('category_id')->orderBy('sort_order')->orderBy('id')
            ->get();
        foreach ($allModels as $model) {
            $model->setRelation('protocolEntry', $protocols->get($model->protocol));
        }
        if ($selectedModel) {
            $selectedModel = $allModels->find($selectedModel->id) ?? $selectedModel->load(['offers', 'photos']);
        }
        foreach ($allModels->groupBy('category_id') as $siblings) {
            $siblings = $siblings->values();
            $count = $siblings->count();
            foreach ($siblings as $i => $item) {
                $item->canMoveUp = $i > 0;
                $item->canMoveDown = $i < $count - 1;
            }
        }

        $categoryPath = [];
        for ($node = $category; $node && ! isset($categoryPath[$node->id]); $node = $categories->get($node->parent_id)) {
            $categoryPath[$node->id] = $node;
        }

        return view('pro.catalog.models_index', [
            'models' => $allModels,
            'protocols' => $protocols,
            'selectedCategory' => $selectedCategory,
            'categoryPath' => array_reverse($categoryPath),
            'selectedModel' => $selectedModel,
            'categories' => $categories,
        ]);
    }

    private function protocols()
    {
        return DeviceProtocol::orderByRaw("case when code = 'none' then 0 else 1 end")
            ->orderBy('title')->get()->keyBy('code');
    }

    public function create(Request $request)
    {
        $categories = CatalogCategory::orderBy('sort_order')->orderBy('id')->get();

        return view('pro.catalog.model_form', [
            'model' => new DeviceModel,
            'protocols' => $this->protocols(),
            'categories' => $categories,
            'selectedCategory' => $request->integer('category_id') ?: null,
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validateModel($request);
        $data['sort_order'] = (int) DeviceModel::where('category_id', $data['category_id'])->max('sort_order') + 1;

        $model = DeviceModel::create($data);
        $this->savePhotos($model, $request->file('photos', []));

        return redirect()->route('pro.catalog.models.index', [
            'category' => $model->category_id,
            'model' => $model->id,
        ])->with('status', 'Модель создана.');
    }

    public function edit(DeviceModel $model)
    {
        return redirect()->route('pro.catalog.models.index', [
            'category' => $model->category_id,
            'model' => $model->id,
        ]);
    }

    public function update(Request $request, DeviceModel $model)
    {
        $data = $this->validateModel($request);
        if ((int) $data['category_id'] !== (int) $model->category_id) {
            if (HubModelSlot::where('device_model_id', $model->id)->exists()) {
                throw ValidationException::withMessages(['category_id' => 'Нельзя менять тип комплектующего в конфигурации хаба.']);
            }
            $target = CatalogCategory::findOrFail($data['category_id']);
            if ((bool) $model->category->hub_part_key !== (bool) $target->hub_part_key && $model->instances()->exists()) {
                throw ValidationException::withMessages(['category_id' => 'Нельзя менять назначение модели с экземплярами между устройством и комплектующим.']);
            }
            $data['sort_order'] = (int) DeviceModel::where('category_id', $data['category_id'])->max('sort_order') + 1;
        }

        $model->update($data);
        $this->savePhotos($model, $request->file('photos', []));

        return redirect()->route('pro.catalog.models.index', [
            'category' => $model->category_id,
            'model' => $model->id,
        ])->with('status', 'Модель сохранена.');
    }

    public function move(Request $request, DeviceModel $model)
    {
        $data = $request->validate(['direction' => ['required', 'in:up,down']]);

        $siblings = DeviceModel::query()
            ->where('category_id', $model->category_id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->values();

        $index = $siblings->search(fn (DeviceModel $item) => $item->id === $model->id);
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

    public function destroy(DeviceModel $model)
    {
        if (! $model->deleteFromCatalog()) {
            return back()->with('error', 'Модель используется в других записях. Удаление невозможно.');
        }

        return redirect()->route('pro.catalog.models.index', ['category' => $model->category_id])
            ->with('status', 'Модель удалена.');
    }

    public function destroyPhoto(DevicePhoto $photo)
    {
        $photo->delete();
        DevicePhoto::removeFileAfterCommit($photo->path);

        return back()->with('status', 'Фото удалено.');
    }

    public function movePhoto(Request $request, DevicePhoto $photo)
    {
        $data = $request->validate(['direction' => ['required', 'in:up,down']]);

        $siblings = DevicePhoto::query()
            ->where('device_model_id', $photo->device_model_id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->values();

        $index = $siblings->search(fn (DevicePhoto $item) => $item->id === $photo->id);
        $target = $data['direction'] === 'up' ? $index - 1 : $index + 1;
        if ($index === false || $target < 0 || $target >= $siblings->count()) {
            return back();
        }

        $items = $siblings->all();
        [$items[$index], $items[$target]] = [$items[$target], $items[$index]];
        $this->renumberPhotos($items);

        return back();
    }

    public function mainPhoto(DevicePhoto $photo)
    {
        $siblings = DevicePhoto::query()
            ->where('device_model_id', $photo->device_model_id)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->reject(fn (DevicePhoto $item) => $item->id === $photo->id)
            ->prepend($photo)
            ->values()
            ->all();

        $this->renumberPhotos($siblings);

        return back()->with('status', 'Главное фото выбрано.');
    }

    /**
     * @param  array<int, DevicePhoto>  $items
     */
    private function renumberPhotos(array $items): void
    {
        foreach ($items as $position => $item) {
            if ($item->sort_order !== $position + 1) {
                $item->update(['sort_order' => $position + 1]);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function validateModel(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'category_id' => ['required', 'integer', Rule::exists('catalog_categories', 'id')
                ->where(fn ($query) => $query->whereNull('hub_part_key')->orWhere('hub_part_key', '!=', 'root'))],
            'protocol' => ['required', 'string', 'exists:device_protocols,code'],
            'segment' => ['sometimes', 'required', Rule::in(array_keys(DeviceModel::SEGMENTS))],
            'description' => ['nullable', 'string', 'max:5000'],
            'photos' => ['nullable', 'array', 'max:10'],
            'photos.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
        ]);

        unset($data['photos']);

        return $data;
    }

    /**
     * @param  array<int, UploadedFile>  $files
     */
    private function savePhotos(DeviceModel $model, array $files): void
    {
        foreach ($files as $file) {
            $model->photos()->create([
                'path' => $this->storePhoto($file),
                'sort_order' => (int) $model->photos()->max('sort_order') + 1,
            ]);
        }
    }

    private function storePhoto(UploadedFile $file): string
    {
        $dir = public_path('uploads/catalog');
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $name = Str::random(24).'.'.$file->extension();
        $file->move($dir, $name);

        return 'uploads/catalog/'.$name;
    }
}
