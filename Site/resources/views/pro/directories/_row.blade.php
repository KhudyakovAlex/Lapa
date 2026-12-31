@php
    $form = $directory.'-'.($entry?->code ?? 'new-entry');
    $previous = old('_entry') === $form;
    $name = $entry?->title ?? 'Новая запись';
    $logo = $entry?->logo;
    $domains = $hasDomains ? $entry?->domains->pluck('host')->implode("\n") : null;
@endphp
<tr>
    <td>
        @if ($canUpdate)
            <form id="{{ $form }}" method="post" action="{{ $entry ? route('pro.'.$directory.'.update', $entry) : route('pro.'.$directory.'.store') }}">
                @csrf
                <input type="hidden" name="_entry" value="{{ $form }}">
                @if ($entry)
                    @method('PUT')
                @endif
            </form>
        @endif
        @if ($entry)
            <code>{{ $entry->code }}</code>
        @else
            <input form="{{ $form }}" name="code" type="text" required maxlength="16" spellcheck="false"
                placeholder="код" aria-label="Код новой записи" value="{{ $previous ? old('code') : '' }}">
        @endif
    </td>
    <td>
        @if ($canUpdate)
            <input form="{{ $form }}" name="title" type="text" required maxlength="120"
                aria-label="Название · {{ $name }}" value="{{ $previous ? old('title') : $entry?->title }}">
        @else
            {{ $entry->title }}
        @endif
    </td>
    @if ($hasDomains)
        <td>
            @if ($canUpdate)
                <input form="{{ $form }}" name="short_title" type="text" maxlength="120"
                    aria-label="Короткое название · {{ $name }}" value="{{ $previous ? old('short_title') : $entry?->short_title }}">
            @else
                {{ $entry->short_title ?? '—' }}
            @endif
        </td>
        <td>
            @if ($canUpdate)
                <textarea form="{{ $form }}" name="domains" rows="{{ $entry ? 3 : 2 }}" maxlength="5000"
                    spellcheck="false" aria-label="Домены · {{ $name }}">{{ $previous ? old('domains') : $domains }}</textarea>
            @else
                {{ $entry->domains->pluck('host')->implode(', ') ?: '—' }}
            @endif
        </td>
    @endif
    <td>
        @if ($logo)
            <img class="catalog-logo" src="{{ asset('logos/'.$logo) }}" alt="" width="18" height="18">
        @endif
        @if ($canUpdate)
            <select form="{{ $form }}" name="logo" aria-label="Логотип · {{ $name }}">
                <option value="">Без логотипа</option>
                @foreach ($logos as $file)
                    <option value="{{ $file }}" @selected(($previous ? old('logo') : $logo) === $file)>{{ pathinfo($file, PATHINFO_FILENAME) }}</option>
                @endforeach
            </select>
        @elseif (! $logo)
            —
        @endif
    </td>
    @if ($canUpdate)
        <td>
            <button type="submit" form="{{ $form }}" class="btn {{ $entry ? '' : 'btn-primary' }}"
                aria-label="{{ $entry ? 'Сохранить · '.$name : 'Добавить запись' }}">{{ $entry ? 'Сохранить' : 'Добавить' }}</button>
        </td>
    @endif
</tr>
