@php
    $columns = ['read' => 'Просмотр', 'update' => 'Изменение'];
    $proPanels = $panels->toBase()->where('origin_module', 'pro')->where('object_type', 'panel')->keyBy('object_key');
    $matchedPanels = $proPanels->only($resourceTypes->pluck('name')->all());
    $otherPanels = $panels->whereNotIn('id', $matchedPanels->pluck('id'));
    $selectedActions = (array) old('permissions', session()->hasOldInput('title') ? [] : $granted);
    $selectedPanels = (array) old('panels', session()->hasOldInput('title') ? [] : $grantedPanels);
@endphp
<div class="field">
    <table class="permission-matrix">
        <thead>
            <tr>
                <th scope="col" data-sort="text">Раздел</th>
                <th scope="col" data-sort="checkbox">Открыть панель</th>
                @foreach ($columns as $label)
                    <th scope="col" data-sort="checkbox">{{ $label }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($resourceTypes as $type)
                <tr>
                    <th scope="row">{{ $type->title }}</th>
                    <td>
                        @if ($panel = $matchedPanels->get($type->name))
                            <input type="checkbox" name="panels[]" value="{{ $panel->id }}" @disabled(! $canUpdate)
                                aria-label="{{ $type->title }} — открыть панель" @checked(in_array($panel->id, $selectedPanels))>
                        @else
                            —
                        @endif
                    </td>
                    @foreach ($columns as $key => $label)
                        <td>
                            @if ($action = $type->actions->firstWhere('name', $key))
                                <input type="checkbox" name="permissions[]" value="{{ $action->id }}" @disabled(! $canUpdate)
                                    aria-label="{{ $type->title }} — {{ $label }}" @checked(in_array($action->id, $selectedActions))>
                            @else
                                —
                            @endif
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
@foreach ($otherPanels as $panel)
    <label>
        <input type="checkbox" name="panels[]" value="{{ $panel->id }}" @disabled(! $canUpdate) @checked(in_array($panel->id, $selectedPanels))>
        Открыть панель «{{ $panel->title }}»
    </label>
@endforeach
@foreach ($resourceTypes as $type)
    @foreach ($type->actions->whereNotIn('name', array_keys($columns)) as $action)
        <label>
            <input type="checkbox" name="permissions[]" value="{{ $action->id }}" @disabled(! $canUpdate) @checked(in_array($action->id, $selectedActions))>
            {{ $type->title }} — {{ $action->title }}
        </label>
    @endforeach
@endforeach
