@extends('client.layout')
@section('title', $offer['title'])
@section('content')
    <section id="offer" data-home="{{ $home }}" data-price="{{ $offer['price'] }}">
        <a class="back" href="/#prices"><i data-lucide="arrow-left"></i> Все варианты</a>
        <h1>{{ $offer['title'] }}</h1>
        @if($home === 'house')<p>{{ config('showcase.description') }}</p>@endif
        <p class="intro"><span data-intro>Свет во всех помещениях с ночным режимом.</span> Комплект уже настроен и работает без интернета.</p>
        <a class="mobile-total" href="#total" hidden></a>
        <div class="columns">
            <div>
                <article>
                    <h2>Что входит в комплект</h2>
                    <p>Один хаб на всё жильё. <span data-light>В каждом помещении — лампа, датчик и беспроводная кнопка. Ночью свет приглушён.</span></p>
                    <div class="plan" aria-label="Схема помещений">
                        @foreach($offer['rooms'] as $room)
                            <button data-room="{{ $room }}" aria-pressed="true" disabled>
                                <i data-lucide="{{ config("showcase.icons.$room") }}"></i>{{ config("showcase.rooms.$room")[0] }}
                                <i class="lamp" data-lucide="lightbulb"></i>
                            </button>
                        @endforeach
                    </div>
                    <div class="editing" hidden>
                        <p>Нажмите на помещение, чтобы убрать или вернуть в нём свет. Цена за помещение — <b data-unit></b>.</p>
                        <div class="actions">
                            <button class="secondary" data-layout>Другая планировка</button>
                            <button class="secondary" data-mirror aria-pressed="false">Озеркалить</button>
                        </div>
                    </div>
                    @foreach($offer['rooms'] as $room)
                        <div class="room" data-info="{{ $room }}">
                            <b>{{ config("showcase.rooms.$room")[0] }}</b>
                            <span>{{ config("showcase.rooms.$room")[1] }}</span>
                        </div>
                    @endforeach
                </article>
                <article id="customize">
                    <h2>Сценарии из дня Лапы</h2>
                    <p data-entry>{{ config('showcase.scenes.entry.title') }} · <b>включено</b></p>
                    <p data-sleep>{{ config('showcase.scenes.sleep.title') }} · <b>включено</b></p>
                    <label class="option"><input type="checkbox" name="iron">
                        <span>{{ config('showcase.scenes.iron.title') }} <small>Умная розетка в гостиной · +1 500 ₽</small></span>
                    </label>
                    <div class="editing" hidden>
                        <label class="option"><input type="checkbox" name="motion">
                            <span>Подсветка при подъёме с кровати <small>Дополнительный датчик в комнате для сна · +900 ₽</small></span>
                        </label>
                        <label class="option"><input type="checkbox" name="finish">
                            <span>Матовые кнопки вместо глянцевых <small>По 300 ₽ за помещение. Сценарии останутся прежними.</small></span>
                        </label>
                        <button class="secondary" data-reset>Вернуть готовый комплект</button>
                    </div>
                </article>
            </div>
            <article class="total" id="total">
                <h2>Ваш комплект</h2>
                <strong class="sum" aria-live="polite">{{ number_format($offer['price'], 0, ',', ' ') }} ₽</strong>
                <small data-diff aria-live="polite"></small>
                <button class="edit" data-edit><i data-lucide="sliders-horizontal"></i>Изменить под себя</button>
                <div class="line"><span>Доставка</span><b>500 ₽</b></div>
                <div class="line"><span>Установлю сам</span><b>0 ₽</b></div>
                <div class="line"><span>Монтаж под ключ</span><b data-work></b></div>
                <p class="note">Цены для примера. Доставка и монтаж в стоимость комплекта не входят.</p>
                <button class="primary" data-request="order">Заказать <i data-lucide="arrow-right"></i></button>
                <button class="secondary" data-request="quick">Заказать в один клик</button>
                <button class="edit" data-request="call">Проконсультироваться</button>
                <a class="edit" href="/#setup">Как получить у себя?</a>
            </article>
        </div>
    </section>
@endsection
