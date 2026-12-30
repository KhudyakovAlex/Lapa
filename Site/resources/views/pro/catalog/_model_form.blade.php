@php $canUpdate ??= auth()->user()->hasPermission('catalog', 'update'); @endphp
<fieldset @disabled(! $canUpdate)>
<form id="model-save" method="post" enctype="multipart/form-data" data-model-id="{{ $model->id }}"
    action="{{ $model->exists ? route('pro.catalog.models.update', $model) : route('pro.catalog.models.store') }}">
    @csrf
    @if ($model->exists)
        @method('put')
    @endif
    @if ($errors->any() && ! old('_form'))
        <div class="errors">{{ $errors->first() }}</div>
    @endif

    <div class="field">
        <label for="title">Название модели</label>
        <input id="title" name="title" type="text" value="{{ old('title', $model->title) }}" autofocus>
    </div>

    <div class="two-col">
        <div class="field">
            <label for="category_id">Категория</label>
            <select id="category_id" name="category_id">
                @foreach ($categories as $category)
                    <option value="{{ $category->id }}" @selected((string) old('category_id', $selectedCategory) === (string) $category->id)>{{ $category->title }}</option>
                @endforeach
            </select>
        </div>
        <div class="field">
            <label for="protocol">Протокол</label>
            <select id="protocol" name="protocol">
                @foreach (\App\Models\DeviceModel::PROTOCOLS as $value => $label)
                    <option value="{{ $value }}" @selected(old('protocol', $model->protocol ?? 'none') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
    </div>

    <div class="field">
        <label for="description">Описание</label>
        <textarea id="description" name="description" rows="3">{{ old('description', $model->description) }}</textarea>
    </div>

</form>
    <div class="field">
        <label>Фото <span class="hint">(можно несколько; Ctrl+V — вставить из буфера)</span></label>
        <div class="photo-list" id="photo-list">
            @if ($model->exists)
                @foreach ($model->photos as $photo)
                    <div class="photo-item">
                        <img class="photo-preview" src="{{ asset($photo->path) }}" alt="">
                        <div class="photo-actions">
                            @unless ($loop->first)
                                <form class="inline-form" method="post" action="{{ route('pro.catalog.photos.main', $photo) }}">
                                    @csrf
                                    <button class="btn" type="submit" title="Сделать главным">★</button>
                                </form>
                            @endunless
                            <form class="inline-form" method="post" action="{{ route('pro.catalog.photos.move', $photo) }}">
                                @csrf
                                <input type="hidden" name="direction" value="up">
                                <button class="btn" type="submit" title="Выше" @disabled($loop->first)>↑</button>
                            </form>
                            <form class="inline-form" method="post" action="{{ route('pro.catalog.photos.move', $photo) }}">
                                @csrf
                                <input type="hidden" name="direction" value="down">
                                <button class="btn" type="submit" title="Ниже" @disabled($loop->last)>↓</button>
                            </form>
                            <form class="inline-form" method="post" action="{{ route('pro.catalog.photos.destroy', $photo) }}"
                                onsubmit="return confirm('Удалить фото?')">
                                @csrf
                                @method('delete')
                                <button class="btn btn-danger" type="submit" title="Удалить фото">×</button>
                            </form>
                        </div>
                        @if ($loop->first)
                            <span class="hint">главное</span>
                        @endif
                    </div>
                @endforeach
            @endif
            <div class="photo-add" id="photo-add">
                <button type="button" class="btn" id="photo-pick" title="Добавить из файла">📁</button>
                <button type="button" class="btn" id="photo-paste" title="Вставить из буфера">📋</button>
            </div>
        </div>
        <input form="model-save" id="photo" name="photos[]" type="file" accept="image/jpeg,image/png,image/webp" multiple class="hidden">
        <div id="photo-hint" class="hint">JPG, PNG или WebP до 4 МБ; до 10 за раз.</div>
    </div>

    <button class="btn btn-primary" form="model-save" type="submit">Сохранить</button>
    <a class="btn" href="{{ route('pro.catalog.models.index', ['category' => $selectedCategory]) }}">Назад к списку</a>
</fieldset>

@if ($model->exists)
    <a class="btn model-offers" data-open-offers
        href="{{ route('pro.catalog.models.index', ['category' => request()->integer('category') ?: $model->category_id, 'model' => $model->id]) }}#offers">
        Предложения ({{ $model->offers->count() }})
    </a>
    @include('pro.catalog._offers')
@endif
