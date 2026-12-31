@if ($record->exists)
    @php $events = $history ?? \App\Services\ProHistory::query($record)->latest('id')->get(); @endphp
    @if ($events->isNotEmpty())
        <details class="stock-history">
            <summary>История изменений ({{ $events->count() }})</summary>
            @foreach ($events as $event)
                <p><strong>{{ $event->action }}</strong> · {{ \Illuminate\Support\Carbon::parse($event->created_at)->timezone('Europe/Moscow')->format('d.m.Y H:i') }} · {{ $event->actor }}
                    @foreach (json_decode($event->details, true) as $field => $value)
                        @if ($value !== null && $value !== '')
                            <br>{{ $field }} · {{ is_array($value) ? implode(', ', $value) : $value }}
                        @endif
                    @endforeach
                </p>
            @endforeach
        </details>
    @endif
@endif
