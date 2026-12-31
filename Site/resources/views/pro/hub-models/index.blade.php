@extends('pro.layout')
@section('title', 'Модели хабов — Lapa Pro')
@section('content')
    <div class="models-head">
        <strong>Модели хабов</strong>
        @if (auth()->user()->hasPermission('hub-models', 'update'))
            <a class="btn btn-primary" data-open-panel="hub-model" href="{{ route('pro.hub-models.create') }}">+ модель хаба</a>
        @endif
    </div>
    @if ($models->isEmpty())
        <p class="hint">Моделей хабов пока нет.</p>
    @else
        <table>
            <thead><tr>
                <th scope="col" data-sort="text">Название</th>
                <th scope="col" data-sort="number">Позиций</th>
                <th scope="col" data-sort="text">Комментарий</th>
            </tr></thead>
            <tbody>
                @foreach ($models as $model)
                    <tr>
                        <td><a data-open-panel="hub-model" href="{{ route('pro.hub-models.show', $model) }}">{{ $model->title }}</a></td>
                        <td data-value="{{ $model->slots_count }}">{{ $model->slots_count ?: 'Состав не задан' }}</td>
                        <td>{{ $model->notes ?? '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
@endsection
