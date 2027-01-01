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
        <h2>Примеры комплектов</h2>
        <p class="intro">Во всех комплектах есть автоматическое освещение с ночным режимом. В цену входят хаб, устройства и настройка.</p>
        <div class="prices">
            @foreach(config('showcase.homes') as $key => $item)
                <a class="price" href="{{ route('offer', $key) }}">
                    @include('client.miniature')
                    <span>{{ $item['label'] }}</span>
                    <strong>{{ number_format($item['price'], 0, ',', ' ') }} ₽</strong>
                    <i data-lucide="arrow-up-right"></i>
                </a>
            @endforeach
        </div>
        <p class="note">Цены условные. Доставка и монтаж оплачиваются отдельно. Для дома взят пример с двумя этажами, площадью около 150 м² и тремя спальнями.</p>
    </section>
    <section id="setup">
        <h2>Как получить у себя?</h2>
        <div class="paths">
            <article>
                <i data-lucide="house"></i>
                <h3>Сделайте всё за меня</h3>
                <p>Приезжайте, подберите оборудование, согласуйте со мной стоимость. Затем привезите, установите и настройте.</p>
                <div class="actions">
                    <button class="primary" data-request="visit">Оставить заявку</button>
                    <span><a href="tel:+712345678">+7 123 45 678</a> <small>пример</small></span>
                </div>
            </article>
            <article>
                <i data-lucide="package-open"></i>
                <h3>Подберу комплект и установлю сам</h3>
                <p>Настройте, проверьте и пришлите мне комплект с инструкцией.</p>
                <button class="primary" data-open="choose">Подобрать комплект <i data-lucide="arrow-right"></i></button>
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
            <a class="primary" href="#setup" data-close>Хочу у себя</a>
        </div>
    </dialog>
    <dialog id="choose" aria-labelledby="choose-title">
        <button class="close" aria-label="Закрыть" data-close>×</button>
        <h2 id="choose-title">Подобрать комплект</h2>
        <a class="resume" data-resume hidden>Продолжить подбор <strong></strong></a>
        <fieldset>
            <legend>С чего начать?</legend>
            <label><input type="radio" name="mode" value="ready" checked> Готовый комплект</label>
            <label><input type="radio" name="mode" value="customize"> Свой вариант</label>
        </fieldset>
        <p>Для какого жилья?</p>
        @foreach(config('showcase.homes') as $key => $item)
            <a class="secondary" href="{{ route('offer', $key) }}" data-kit>{{ $item['title'] }} <i data-lucide="arrow-right"></i></a>
        @endforeach
    </dialog>
@endsection
