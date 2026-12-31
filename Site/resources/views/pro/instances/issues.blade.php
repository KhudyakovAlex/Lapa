@extends('pro.layout')
@section('title', 'Проблемы экземпляра — Lapa Pro')
@section('content')
    @php $canEdit = auth()->user()->hasPermission('instances', 'update'); @endphp
    <div class="stock">
        <h2>Проблемы · {{ $instance::number($instance->id) }}</h2>
        <p>{{ $instance->model->displayTitle() }}</p>
        @if ($errors->any()) <p class="errors">{{ $errors->first() }}</p> @endif
        @if ($instance->issues->isEmpty()) <p class="hint">Проблем не зарегистрировано.</p> @endif
        @foreach ($instance->issues->concat($canEdit ? [new \App\Models\DeviceIssue] : []) as $issue)
            @php
                $key = $issue->id ?? 'new';
                $active = (string) old('_issue') === (string) $key;
                $field = fn ($name, $default = null) => $active ? old($name) : ($issue->$name ?? $default);
            @endphp
            <details class="stock-issue" @if ($active) open @endif>
                <summary>
                    @if ($issue->exists)
                        <span class="badge">{{ $issue::STATES[$issue->status] }}</span>
                        {{ $issue->kind }} · {{ $issue->detected_on }} · {{ $instance::STAGES[$issue->stage] }}
                    @else
                        + Зарегистрировать проблему
                    @endif
                </summary>
                <form method="post" action="{{ $issue->exists ? route('pro.instances.issues.update', [$instance, $issue]) : route('pro.instances.issues.store', $instance) }}">
                    @csrf
                    @if ($issue->exists) @method('put') @endif
                    <input type="hidden" name="_issue" value="{{ $key }}">
                    <input type="hidden" name="revision" value="{{ $field('revision') }}">
                    <fieldset @disabled(! $canEdit)>
                        <div class="two-col">
                            <label class="field">Этап обнаружения
                                <select name="stage">
                                    @foreach ($instance::STAGES as $value => $title)
                                        <option value="{{ $value }}" @selected($field('stage', $instance->status) === $value)>{{ $title }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="field">Обнаружена
                                <input name="detected_on" type="date" required max="{{ $today }}" value="{{ $field('detected_on', $today) }}">
                            </label>
                        </div>
                        <label><input type="checkbox" name="blocking" value="1" @checked($field('blocking'))> Блокирует использование до решения</label>
                        <label class="field">Тип проблемы
                            <input name="kind" type="text" required maxlength="100" placeholder="Например, потеря связи" value="{{ $field('kind') }}">
                        </label>
                        <label class="field">Описание
                            <textarea name="description" rows="2" required maxlength="5000">{{ $field('description') }}</textarea>
                        </label>
                        <label class="field">Статус
                            <select name="status">
                                @foreach ($issue::STATES as $value => $title)
                                    <option value="{{ $value }}" @selected($field('status', 'open') === $value)>{{ $title }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="field">Решение {{ $issue->resolved_on }}
                            <textarea name="solution" rows="2" maxlength="5000">{{ $field('solution') }}</textarea>
                        </label>
                        @if ($canEdit)<button class="btn btn-primary">Сохранить проблему</button>@endif
                    </fieldset>
                </form>
                @include('pro._history', ['record' => $issue, 'history' => $histories->get($issue->id, collect())])
            </details>
        @endforeach
    </div>
@endsection
