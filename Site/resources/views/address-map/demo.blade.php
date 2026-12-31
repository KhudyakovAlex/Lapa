<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Адресная карта · Лапа</title>
    @vite('resources/js/address-map/demo.js')
</head>
<body class="am-demo">
    <header class="am-demo-header">
        <h1>Адресная карта</h1>
        <div class="am-demo-actions">
            <button type="button" data-open-map="survey">Обзор</button>
            <button type="button" data-open-map="pick">Выбор адреса</button>
        </div>
    </header>
    <main id="map-workspace" aria-label="Панели карты"></main>
    <output id="map-pick-result" aria-live="polite"></output>
</body>
</html>
