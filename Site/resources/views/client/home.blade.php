@extends('client.layout')
@section('title', 'Умный дом')
@section('content')
    @include('client.art')
    <section id="scenes">
        <h1>Что даёт Лапа?</h1>
        <p class="intro">Один день котёнка Лапы в умном доме</p>
        <div class="stories">
            @foreach(config('showcase.scenes') as $id => $scene)
                <button class="story" data-story="{{ $id }}" data-first="{{ $scene['frames'][0] }}" data-last="{{ $scene['frames'][1] }}">
                    <svg class="art" viewBox="0 0 420 315" aria-hidden="true"><use href="#{{ $id }}-scene"/></svg>
                    <span class="time"><i data-lucide="{{ $scene['icon'] }}"></i>{{ $scene['time'] }}</span>
                    <span class="caption"><span class="play"><i data-lucide="play"></i></span><span>{{ $scene['title'] }}</span></span>
                </button>
            @endforeach
        </div>
    </section>
    <section id="prices">
        <h2>Сколько стоит?</h2>
        <p class="intro">В цену входят хаб, устройства и настройка для самостоятельной установки.</p>
        <div class="prices">
            @foreach(config('showcase.homes') as $key => $item)
                <a class="price" href="{{ route('offer', $key) }}">
                    @include('client.miniature')
                    <span>{{ $item['title'] }}</span>
                    <strong>{{ number_format($item['price'], 0, ',', ' ') }} ₽</strong>
                    <i data-lucide="arrow-up-right"></i>
                </a>
            @endforeach
            <button class="price custom" data-open="custom">
                <i data-lucide="sliders-horizontal"></i>
                <span>Свой вариант</span>
                <strong>Рассчитать</strong>
                <i data-lucide="arrow-up-right"></i>
            </button>
        </div>
        <p class="note">Цены условные. Доставка и монтаж оплачиваются отдельно. Для дома взят пример с двумя этажами, площадью около 150 м² и тремя спальнями.</p>
    </section>
    <section id="setup">
        <h2>Как получить у себя?</h2>
        <div class="paths">
            <article>
                <i data-lucide="package-open"></i>
                <h3>Установлю сам</h3>
                <p>Мы проверим и настроим комплект, подпишем, куда что поставить. Вам останется разместить устройства по инструкции и подключить хаб.</p>
                <a class="primary" href="#prices" data-choose>Выбрать комплект <i data-lucide="arrow-right"></i></a>
            </article>
            <article>
                <i data-lucide="house"></i>
                <h3>Приедем и сделаем всё сами</h3>
                <p>Обсудим вашу квартиру и стоимость, привезём оборудование, установим и вместе проверим, как всё работает.</p>
                <div class="actions"><button class="secondary" data-request="visit">Оставить заявку</button>
                    <a href="tel:+712345678">+7 123 45 678</a> <small>пример</small></div>
            </article>
        </div>
    </section>
    <dialog id="story" aria-labelledby="story-title">
        <button class="close" aria-label="Закрыть" data-close>×</button>
        <svg viewBox="0 0 420 250" class="art" aria-hidden="true"><use/></svg>
        <h2 id="story-title"></h2>
        <p aria-live="polite"></p>
        <p class="note" data-socket hidden>Нужна умная розетка за 1 500 ₽. Она добавляется к комплекту отдельно.</p>
        <div class="actions">
            <button class="secondary" data-frame></button>
            <a class="primary" href="#prices" data-close>Выбрать комплект</a>
        </div>
    </dialog>
    <dialog id="custom" aria-labelledby="custom-title">
        <button class="close" aria-label="Закрыть" data-close>×</button>
        <h2 id="custom-title">Свой вариант</h2>
        <p>Для какого жилья подбираем комплект?</p>
        @foreach(config('showcase.homes') as $key => $item)
            <a class="secondary" href="{{ route('offer', $key) }}#customize">{{ $item['title'] }} <i data-lucide="arrow-right"></i></a>
        @endforeach
    </dialog>
@endsection
