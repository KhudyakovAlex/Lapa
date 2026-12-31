@extends('pro.layout')
@section('title', $title.' — Lapa Pro')
@section('content')
    @php($canUpdate = auth()->user()->hasPermission('directories', 'update'))
    <h1>{{ $title }}</h1>
    @if ($errors->any())
        <p class="errors" role="alert">{{ $errors->first() }}</p>
    @endif
    @if (!$canUpdate && $entries->isEmpty())
        <p class="hint">Версий пока нет.</p>
    @else
        <div class="directory-table">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Версия</th>
                        @if ($canUpdate)
                            <th scope="col">Действие</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($canUpdate ? $entries->concat([null]) : $entries as $entry)
                        <tr>
                            @if ($canUpdate)
                                @php($form = $directory.'-'.($entry?->id ?? 'new'))
                                <td>
                                    <form id="{{ $form }}" method="post" action="{{ $entry ? route('pro.'.$directory.'.update', $entry) : route('pro.'.$directory.'.store') }}">
                                        @csrf
                                        @if ($entry)
                                            @method('PUT')
                                        @endif
                                        <input type="hidden" name="_entry" value="{{ $form }}">
                                        <input type="text" name="title" required maxlength="255" spellcheck="false"
                                            aria-label="{{ $entry ? 'Версия · '.$entry->title : 'Новая версия' }}"
                                            value="{{ old('_entry') === $form ? old('title') : $entry?->title }}">
                                    </form>
                                </td>
                                <td>
                                    <button type="submit" form="{{ $form }}" class="btn {{ $entry ? '' : 'btn-primary' }}"
                                        aria-label="{{ $entry ? 'Сохранить · '.$entry->title : 'Добавить версию' }}">{{ $entry ? 'Сохранить' : 'Добавить' }}</button>
                                </td>
                            @else
                                <td>{{ $entry->title }}</td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
