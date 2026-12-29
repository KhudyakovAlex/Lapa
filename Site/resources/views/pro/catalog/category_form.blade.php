@extends('pro.layout')

@section('title', ($category->exists ? 'Категория' : 'Новая категория').' — Lapa Pro')

@section('content')
    <h1>{{ $category->exists ? 'Категория «'.$category->title.'»' : 'Новая категория' }}</h1>
    <div class="card">
        <form method="post" action="{{ $category->exists ? route('pro.catalog.categories.update', $category) : route('pro.catalog.categories.store') }}">
            @csrf
            @if ($category->exists)
                @method('put')
            @endif
            @if ($errors->any())
                <div class="errors">{{ $errors->first() }}</div>
            @endif

            <div class="field">
                <label for="category-title">Название</label>
                <input id="category-title" name="title" type="text" value="{{ old('title', $category->title) }}" autofocus>
            </div>

            <div class="field">
                <label for="parent_id">Родительская категория</label>
                <select id="parent_id" name="parent_id">
                    <option value="">— Корень —</option>
                    @foreach ($options as $option)
                        <option value="{{ $option['id'] }}" @selected((string) old('parent_id', $selectedParent) === (string) $option['id'])>{{ $option['label'] }}</option>
                    @endforeach
                </select>
            </div>

            <button class="btn btn-primary" type="submit">Сохранить</button>
            <a class="btn" href="{{ route('pro.catalog.index') }}">Назад</a>
        </form>
    </div>
@endsection
