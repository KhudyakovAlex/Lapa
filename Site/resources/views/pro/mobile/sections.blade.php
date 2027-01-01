@extends('pro.layout')
@section('title', 'Lapa Pro')
@section('content')
    <p class="empty">{{ $sections ? 'Загрузка…' : 'Пока нет доступных разделов.' }}</p>
@endsection
