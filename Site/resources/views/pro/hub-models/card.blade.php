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
            <p class="hint">На каждую позицию устанавливают одну деталь. Для выбора из нескольких моделей отметьте допустимые замены. Для второй детали добавьте позицию.</p>
            @forelse ($types as $type)
                <div class="field hub-slot-group">
                    <div class="models-head">
                        <strong>{{ $type->title }}</strong>
                        @if ($canEdit && $type->models->isNotEmpty())
                            <button type="button" class="btn" data-add-slot>+ позиция</button>
                        @endif
                    </div>
                    @php($positions = $selected->get($type->id, collect()))
                    @foreach ((array) old('parts.'.$type->id, $positions->isEmpty() ? [null] : $positions->pluck('device_model_id')->all()) as $index => $choice)
                        <div data-slot>
                            <select name="parts[{{ $type->id }}][]" aria-label="{{ $type->title }} · модель комплектующего">
                                <option value="">{{ $type->models->isEmpty() ? 'Нет моделей в каталоге' : 'Не входит' }}</option>
                                @foreach ($type->models as $part)
                                    <option value="{{ $part->id }}" @selected((string) $choice === (string) $part->id)>{{ $part->displayTitle() }}</option>
                                @endforeach
                            </select>
                            @if ($type->models->count() > 1)
                                @php($options = session()->hasOldInput('parts') ? (array) old("alternatives.{$type->id}.$index", []) : ($positions->get($index)?->alternatives->modelKeys() ?? []))
                                <details @if (! $choice) hidden @endif>
                                    <summary>Допустимые замены ({{ count($options) }})</summary>
                                    @foreach ($type->models as $part)
                                        <label @if ($choice == $part->id) hidden @endif>
                                            <input type="checkbox" name="alternatives[{{ $type->id }}][{{ $index }}][]" value="{{ $part->id }}" @checked(in_array($part->id, $options))>
                                            {{ $part->displayTitle() }}
                                        </label>
                                    @endforeach
                                </details>
                            @endif
                        </div>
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
