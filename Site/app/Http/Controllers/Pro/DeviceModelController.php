<?php

namespace App\Http\Controllers\Pro;

use App\Http\Controllers\Controller;
use App\Models\CatalogCategory;
use App\Models\DeviceModel;
use App\Models\DevicePhoto;
use App\Models\DeviceProtocol;
use App\Models\HubModelSlot;
use App\Services\MarketplaceDirectory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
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
        $canUpdate = $request->user()->hasPermission('catalog', 'update');
        $canViewInstances = $request->user()->hasPanel('instances') && $request->user()->hasPermission('instances', 'read');

        $allModels = DeviceModel::with(['offers', 'photos'])
            ->when($category?->hub_part_key && $canViewInstances,
                fn ($query) => $query->withCount([
                    'instances as available_count' => fn ($q) => $q->where('status', 'stored')->doesntHave('hubs')->doesntHave('blockingIssues'),
                    'instances as installed_count' => fn ($q) => $q->has('hubs'),
                    'instances as expected_count' => fn ($q) => $q->whereIn('status', ['ordered', 'incoming']),
                ]))
            ->when($category, fn ($query) => $query->whereIn('category_id', $category->descendantIds($categories)))
            ->orderBy('category_id')->orderBy('sort_order')->orderBy('id')
            ->get();

        $validator = null;
        $version = null;
        if ($request->header('X-Pro-Panel') === '1' && ! $selectedModel
            && ! $request->session()->hasOldInput() && ! $request->session()->hasAny(['status', 'errors', 'error'])) {
            $version = $this->listVersion($request, $allModels, $categories, $protocols, $canUpdate, $canViewInstances);
            $tag = hash('sha256', serialize([$version, $request->user()->id, $request->session()->token()]));
            $validator = response('', 200, ['Cache-Control' => 'private, no-store'])->setEtag($tag, true);
            if ($validator->isNotModified($request)) {
                return $validator;
            }
        }

        if ($selectedModel) {
            $selectedModel = $allModels->find($selectedModel->id) ?? $selectedModel->load(['offers', 'photos']);
        }

        $categoryPath = [];
        for ($node = $category; $node && ! isset($categoryPath[$node->id]); $node = $categories->get($node->parent_id)) {
            $categoryPath[$node->id] = $node;
        }

        $data = [
            'canUpdate' => $canUpdate,
            'canViewInstances' => $canViewInstances,
            'models' => $allModels,
            'protocols' => $protocols,
            'selectedCategory' => $selectedCategory,
            'categoryPath' => array_reverse($categoryPath),
            'selectedModel' => $selectedModel,
            'categories' => $categories,
        ];
        if ($request->header('X-Pro-Panel') === 'mobile') {
            return view('pro.mobile.models', $data);
        }
        $data['tableRows'] = $this->tableRows($data, $version);
        $view = view('pro.catalog.models_index', $data);

        return $validator ? $validator->setContent($view) : $view;
    }

    // Проверяем снимок до Blade. Сравнение по updated_at пропустило бы правки в ту же секунду.
    private function listVersion(Request $request, Collection $models, Collection $categories, Collection $protocols, bool $canUpdate, bool $canViewInstances): string
    {
        $hash = hash_init('sha256');
        hash_update($hash, serialize([
            $request->fullUrl(), asset(''), filemtime(__FILE__),
            $canUpdate, $canViewInstances, DeviceModel::SEGMENTS, now('Europe/Moscow')->toDateString(),
            is_dir(public_path('build/catalog')) ? filemtime(public_path('build/catalog')) : null,
        ]));
        foreach (['layout', 'catalog/models_index', 'catalog/_model_rows', 'catalog/_model_card', 'catalog/_model_form',
            'catalog/_category_options', 'catalog/_offers', 'catalog/_offer_fields', 'catalog/_shop_logo'] as $template) {
            hash_update($hash, (string) filemtime(resource_path("views/pro/$template.blade.php")));
        }
        foreach ([$models, $categories, $protocols, app(MarketplaceDirectory::class)->entries] as $rows) {
            foreach ($rows as $row) {
                hash_update($hash, serialize($row->getRawOriginal()));
                // Загруженные связи: предложения, фотографии, домены магазинов.
                foreach ($row->getRelations() as $related) {
                    foreach ($related as $item) {
                        hash_update($hash, serialize($item->getRawOriginal()));
                    }
                }
            }
        }

        return hash_final($hash);
    }

    private function tableRows(array $data, ?string $version): string
    {
        $models = $data['models'];
        // По одной версии на категорию и набор прав. Формы, токены и карточки остаются вне кеша.
        $cacheable = $version && $models->count() >= 40 && function_exists('gzencode');
        if ($cacheable) {
            $key = 'catalog.rows.'.($data['selectedCategory'] ?? 'all').'.'.(int) $data['canUpdate'].(int) $data['canViewInstances'];
            $cached = Cache::get($key);
            if (($cached['version'] ?? null) === $version) {
                return gzdecode(base64_decode($cached['html']));
            }
        }

        // Модели упорядочены по категории, границы группы видны по соседним строкам.
        foreach ($models as $i => $model) {
            $model->setRelation('protocolEntry', $data['protocols']->get($model->protocol));
            if ($data['canUpdate']) {
                $model->canMoveUp = $i > 0 && $models[$i - 1]->category_id === $model->category_id;
                $model->canMoveDown = isset($models[$i + 1]) && $models[$i + 1]->category_id === $model->category_id;
            }
        }
        $data['thumbnails'] = DevicePhoto::thumbnails();
        $html = view('pro.catalog._model_rows', $data)->render();
        // Убираем текстовые узлы между ячейками, оставляем пробелы между ссылками магазинов.
        $html = preg_replace(['~>\s+<(?=/?(?:tr|td)\b)~', '~>\s+<~'], ['><', '> <'], $html);
        if ($cacheable) {
            Cache::put($key, ['version' => $version, 'html' => base64_encode(gzencode($html, 1))], 600);
        }

        return $html;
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
            if (HubModelSlot::where('device_model_id', $model->id)
                ->orWhereHas('alternatives', fn ($query) => $query->whereKey($model->id))->exists()) {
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
