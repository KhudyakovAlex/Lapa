@extends('pro.layout')
@section('title', $title.' — Lapa Pro')
@section('content')
    @php
        $canUpdate = auth()->user()->hasPermission('directories', 'update');
        $hasDomains = $directory === 'marketplace-directory';
    @endphp
    <h1>{{ $title }}</h1>
    @if ($errors->any())
        <p class="errors" role="alert">{{ $errors->first() }}</p>
    @endif
    <div class="directory-table">
        <table>
            <thead>
                <tr>
                    <th scope="col">Код</th>
                    <th scope="col">Название</th>
                    @if ($hasDomains)
                        <th scope="col">Короткое название</th>
                        <th scope="col">Домены</th>
                    @endif
                    <th scope="col">Логотип</th>
                    @if ($canUpdate)
                        <th scope="col">Действие</th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @foreach ($entries as $entry)
                    @include('pro.directories._row')
                @endforeach
            </tbody>
            @if ($canUpdate)
                <tfoot>
                    @include('pro.directories._row', ['entry' => null])
                </tfoot>
            @endif
        </table>
    </div>
@endsection
