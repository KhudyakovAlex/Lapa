@extends('pro.layout')
@section('title', ($kit->title ?? 'Новый комплект').' — Lapa Pro')
@section('content')
    @php
        $actor = auth()->user();
        $canEdit = $actor->hasPermission('kits', 'update');
        $canOpenHub = $actor->hasPanel('hubs') && $actor->hasPermission('hubs', 'read');
        $canOpenInstance = $actor->hasPanel('instances') && $actor->hasPermission('instances', 'read');
    @endphp
    <h1>{{ $kit->title ?? 'Новый комплект' }}</h1>
    @if ($errors->any()) <p class="errors">{{ $errors->first() }}</p> @endif
    <form method="post" action="{{ $kit->exists ? route('pro.kits.update', $kit) : route('pro.kits.store') }}">
        @csrf
        @if ($kit->exists) @method('put') @endif
        <fieldset @disabled(! $canEdit)>
            <label class="field">Название
                <input type="text" name="title" maxlength="255" required value="{{ old('title', $kit->title) }}">
            </label>
            @if ($canEdit)
                <label class="field">Хаб
                    <select name="hub_id" required>
                        <option value="">Выберите хаб</option>
                        @foreach ($hubs as $hub)
                            <option value="{{ $hub->id }}" @selected((int) old('hub_id', $kit->hub_id) === $hub->id)>{{ $hub->title }} · №{{ $hub->id }}</option>
                        @endforeach
                    </select>
                </label>
            @endif
            @if ($kit->exists && $canEdit)
                <label class="field">Причина замены хаба<input name="reason" maxlength="500"></label>
            @endif
            <label class="field">Комментарий
                <textarea name="notes" rows="3" maxlength="5000">{{ old('notes', $kit->notes) }}</textarea>
            </label>
            @if ($canEdit)
                <button class="btn btn-primary" @disabled($hubs->isEmpty())>{{ $kit->exists ? 'Сохранить' : 'Добавить комплект' }}</button>
            @endif
        </fieldset>
    </form>
    @if ($kit->exists)
        <p class="stock-history">Хаб
            @if ($canOpenHub)
                <a data-open-panel="hub" href="{{ route('pro.hubs.show', $kit->hub) }}">{{ $kit->hub->title }}</a>
            @else
                {{ $kit->hub->title }}
            @endif
        </p>
        <h2>Состав комплекта</h2>
        @if ($kit->instances->isEmpty())
            <p class="hint">В комплекте пока нет экземпляров.</p>
        @else
            <table>
                <thead><tr>
                    <th scope="col">Номер Lapa</th>
                    <th scope="col">Модель</th>
                    @if ($canEdit) <th scope="col" aria-label="Действия"></th> @endif
                </tr></thead>
                <tbody>
                    @foreach ($kit->instances as $instance)
                        @php($number = $instance::number($instance->id))
                        <tr>
                            <td>
                                @if ($canOpenInstance)
                                    <a data-open-panel="instance" href="{{ route('pro.instances.show', $instance) }}">{{ $number }}</a>
                                @else
                                    {{ $number }}
                                @endif
                            </td>
                            <td>{{ $instance->model->title }}</td>
                            @if ($canEdit)
                                <td>
                                    <form class="inline-form" method="post" action="{{ route('pro.kits.instances.destroy', [$kit, $instance]) }}">
                                        @csrf
                                        @method('delete')
                                        <input name="reason" placeholder="Причина исключения" maxlength="500" required>
                                        <button class="btn service-action" title="Исключить из комплекта" aria-label="Исключить {{ $number }} из комплекта"><i data-lucide="x"></i></button>
                                    </form>
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
        @if ($canEdit && $available->isNotEmpty())
            <form class="stock-history" method="post" action="{{ route('pro.kits.instances.store', $kit) }}">
                @csrf
                <label class="field">Добавить экземпляр
                    <select name="device_instance_id" required>
                        <option value="">Выберите экземпляр</option>
                        @foreach ($available as $instance)
                            <option value="{{ $instance->id }}" @selected((int) old('device_instance_id') === $instance->id)>{{ $instance::number($instance->id) }} · {{ $instance->model->title }}</option>
                        @endforeach
                    </select>
                </label>
                <button class="btn">Добавить в комплект</button>
            </form>
        @elseif ($canEdit)
            <p class="hint">Нет экземпляров, свободных для добавления.</p>
        @endif
    @elseif ($hubs->isEmpty())
        <p class="hint">Для создания комплекта сначала добавьте хаб.</p>
    @endif
    @include('pro._history',['record'=>$kit])
@endsection
