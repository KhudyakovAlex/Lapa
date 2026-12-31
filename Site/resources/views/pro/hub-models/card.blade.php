@extends('pro.layout')
@section('title', ($hubModel->title ?? 'Новая модель хаба').' — Lapa Pro')
@section('content')
    @php($canEdit = auth()->user()->hasPermission('hub-models', 'update'))
    <h1>{{ $hubModel->title ?? 'Новая модель хаба' }}</h1>
    @if ($errors->any()) <p class="errors">{{ $errors->first() }}</p> @endif
    <form method="post" action="{{ $hubModel->exists ? route('pro.hub-models.update', $hubModel) : route('pro.hub-models.store') }}">
        @csrf
        @if ($hubModel->exists) @method('put') @endif
        <fieldset @disabled(! $canEdit)>
            <label class="field">Название
                <input type="text" name="title" maxlength="255" required value="{{ old('title', $hubModel->title) }}">
            </label>
            <label class="field">Комментарий
                <textarea name="notes" rows="2" maxlength="5000">{{ old('notes', $hubModel->notes) }}</textarea>
            </label>
            <h2>Состав модели</h2>
            <p class="hint">Каждая выбранная модель комплектующего занимает одну позицию. Для повторяющихся деталей добавьте ещё одну позицию.</p>
            @forelse ($types as $type)
                <div class="field hub-slot-group">
                    <div class="models-head">
                        <strong>{{ $type->title }}</strong>
                        @if ($canEdit && $type->models->isNotEmpty())
                            <button type="button" class="btn" data-add-slot>+ позиция</button>
                        @endif
                    </div>
                    @foreach ((array) old('parts.'.$type->id, $selected->get($type->id, [null])) as $choice)
                        <select name="parts[{{ $type->id }}][]" aria-label="{{ $type->title }} · модель комплектующего">
                            <option value="">{{ $type->models->isEmpty() ? 'Нет моделей в каталоге' : 'Не входит' }}</option>
                            @foreach ($type->models as $part)
                                <option value="{{ $part->id }}" @selected((string) $choice === (string) $part->id)>{{ $part->displayTitle() }}</option>
                            @endforeach
                        </select>
                    @endforeach
                </div>
            @empty
                <p class="hint">В каталоге пока нет типов комплектующих хаба.</p>
            @endforelse
            @if ($canEdit)
                <button class="btn btn-primary" @disabled($types->isEmpty())>{{ $hubModel->exists ? 'Сохранить' : 'Добавить модель' }}</button>
            @endif
        </fieldset>
    </form>
@endsection
