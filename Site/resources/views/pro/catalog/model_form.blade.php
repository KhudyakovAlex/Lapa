@extends('pro.layout')

@section('title', 'Новая модель — Lapa Pro')

@section('content')
    <h1>Новая модель</h1>
    <div class="card">
        @include('pro.catalog._model_form', [
            'model' => $model,
            'categories' => $categories,
            'selectedCategory' => $selectedCategory,
        ])
    </div>
@endsection
