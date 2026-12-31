@extends('pro.layout')
@section('title', 'Комплекты — Lapa Pro')
@section('content')
    @php($canOpenHub = auth()->user()->hasPanel('hubs') && auth()->user()->hasPermission('hubs', 'read'))
    <div class="models-head">
        <strong>Комплекты</strong>
        @if (auth()->user()->hasPermission('kits', 'update'))
            <a class="btn btn-primary" data-open-panel="kit" href="{{ route('pro.kits.create') }}">+ комплект</a>
        @endif
    </div>
    @if ($kits->isEmpty())
        <p class="hint">Комплектов пока нет.</p>
    @else
        <table>
            <thead><tr>
                <th scope="col" data-sort="text">Название</th>
                <th scope="col" data-sort="text">Хаб</th>
                <th scope="col" data-sort="number">Экземпляры</th>
            </tr></thead>
            <tbody>
                @foreach ($kits as $kit)
                    <tr>
                        <td><a data-open-panel="kit" href="{{ route('pro.kits.show', $kit) }}">{{ $kit->title }}</a></td>
                        <td>
                            @if ($canOpenHub)
                                <a data-open-panel="hub" href="{{ route('pro.hubs.show', $kit->hub) }}">{{ $kit->hub->title }}</a>
                            @else
                                {{ $kit->hub->title }}
                            @endif
                        </td>
                        <td>{{ $kit->instances_count }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
@endsection
