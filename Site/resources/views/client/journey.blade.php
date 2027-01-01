@php($steps = config('showcase.journey'))
<section id="journey" aria-labelledby="journey-title">
    <div class="journey-head">
        <h2 id="journey-title">Путь к вашему умному дому <small>Демо</small></h2>
        <div class="journey-mode" role="group" aria-label="Способ установки">
            <button aria-pressed="true" data-mode="self">Установлю сам</button>
            <button aria-pressed="false" data-mode="turnkey">Под ключ</button>
        </div>
    </div>
    <ol class="journey-steps">
        @foreach($steps as $key => $step)
            <li>
                <button data-step="{{ $key }}" data-self="{{ $step['self'] }}" data-turnkey="{{ $step['turnkey'] ?? $step['self'] }}"
                        aria-label="{{ $step['title'] }}" @if($loop->first) aria-current="step" @endif>
                    <span><i data-lucide="{{ $step['icon'] }}"></i></span>
                    <b>{{ $step['title'] }}</b>
                </button>
            </li>
        @endforeach
    </ol>
    <div class="journey-detail">
        <div aria-live="polite" aria-atomic="true">
            <strong data-stage>1 из {{ count($steps) }} · {{ $steps['choice']['title'] }}</strong>
            <span data-explanation>{{ $steps['choice']['self'] }}</span>
            <span data-devices hidden></span>
        </div>
        <div class="actions">
            <button aria-label="Предыдущий этап" data-prev disabled><i data-lucide="arrow-left"></i></button>
            <button aria-label="Следующий этап" data-next><i data-lucide="arrow-right"></i></button>
        </div>
    </div>
</section>
