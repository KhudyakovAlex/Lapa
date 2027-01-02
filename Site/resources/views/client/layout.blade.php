<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="robots" content="noindex, nofollow">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#fcfaf6">
    <title>@yield('title') — Лапа</title>
    <link rel="manifest" href="/client.webmanifest">
    <link rel="apple-touch-icon" href="/images/lapa_logo_s.png">
    @vite('resources/js/client.js')
</head>
<body>
<header>
    <div class="wrap bar">
        <a class="brand" href="/" aria-label="Лапа — на главную">
            <svg viewBox="0 0 42 42" width="38" height="38" fill="#ff5729" aria-hidden="true">
                <ellipse cx="6" cy="18" rx="4.6" ry="6.8" transform="rotate(-27 6 18)"/>
                <ellipse cx="15" cy="8" rx="5" ry="7" transform="rotate(-15 15 8)"/>
                <ellipse cx="27" cy="8" rx="5" ry="7" transform="rotate(15 27 8)"/>
                <ellipse cx="36" cy="18" rx="4.6" ry="6.8" transform="rotate(27 36 18)"/>
                <path d="M7 32Q8 28 15 21Q21 14 27 21Q37 30 35 35Q33 41 25 38Q21 36 17 38Q5 43 7 32"/>
            </svg>Лапа
        </a>
        <nav><a href="/#scenes">Возможности</a><a href="/#prices">Комплекты</a><a href="/#setup">Установка</a></nav>
        <button class="install" data-open="install"><i data-lucide="smartphone"></i>Установить приложение</button>
    </div>
</header>
<main class="wrap">
    @include('client.journey')
    @yield('content')
</main>
<footer class="wrap">Лапа · Умный дом <a href="/#prices">Примеры комплектов ↑</a></footer>
<dialog id="install" aria-labelledby="install-title">
    <button class="close" aria-label="Закрыть" data-close>×</button>
    <h2 id="install-title">Лапа на телефоне</h2>
    <p>Добавьте сайт на главный экран, чтобы быстро вернуться к подбору комплекта.</p>
    <p data-manual>В меню браузера выберите «Установить приложение» или «На экран Домой». На iPhone откройте «Поделиться» в Safari.</p>
    <button class="primary" data-install hidden>Установить приложение</button>
    <button class="secondary" data-close>Продолжить на сайте</button>
</dialog>
<dialog id="request" aria-labelledby="request-title">
    <button class="close" aria-label="Закрыть" data-close>×</button>
    <h2 id="request-title"></h2>
    <p data-visit hidden>Сначала приедем, подберём оборудование и согласуем с вами стоимость. Во второй раз привезём комплект, установим и настроим его. Для заявки достаточно телефона.</p>
    <p data-summary></p>
    <p class="notice">Демонстрация. Данные не отправляются, оплата не подключена.</p>
    <form method="dialog" autocomplete="off">
        <label>Телефон <input type="tel" required maxlength="24" pattern="\+?(?:[ \(\)\-]*[0-9]){7,15}" placeholder="+7 900 000-00-00"></label>
        <div data-details>
            <label>Имя <input maxlength="80"></label>
            <label><span data-address></span><input maxlength="240"></label>
            <label data-time>Удобное время первого выезда <input maxlength="80"></label>
        </div>
        <button class="primary">Проверить данные</button>
    </form>
    <div data-reviewed hidden>
        <p>Поля заполнены. Это предварительный просмотр, заявка не создана.</p>
        <button class="primary" data-preview>Посмотреть этапы в демо</button>
        <button class="secondary" data-close>Вернуться к выбору</button>
    </div>
</dialog>
</body>
</html>
