@extends('pro.layout')

@section('title', 'Дерево категорий — Lapa Pro')

@section('content')
    <h1>Дерево категорий</h1>
    @php $canUpdate = auth()->user()->hasPermission('catalog', 'update'); @endphp
    @if ($canUpdate)
        <p>
            <a data-open-panel="category" class="btn btn-primary" href="{{ route('pro.catalog.categories.create') }}">Добавить категорию</a>
        </p>
    @endif

    <a data-open-panel="models" class="cat-title all-models" href="{{ route('pro.catalog.models.index') }}">Все модели</a>
    @forelse ($roots as $category)
        @include('pro.catalog._category', ['category' => $category])
    @empty
        <div class="card"><p class="hint">Каталог пуст. Добавьте первую категорию.</p></div>
    @endforelse
@endsection
