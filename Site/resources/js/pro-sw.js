// Только открытие страниц. Запросы панелей, формы и фотографии идут прямо на сервер.
self.addEventListener('fetch', event => {
    const request = event.request;
    if (request.method !== 'GET' || request.mode !== 'navigate') return;
    const url = new URL(request.url);
    if (url.origin !== self.location.origin || !url.pathname.startsWith('/pro/')) return;

    event.respondWith(fetch(request).catch(() => new Response(`<!doctype html>
        <html lang="ru"><head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Нет связи — Lapa Pro</title>
        <style>
            body { margin: 12vh auto; padding: 24px; max-width: 28rem; font: 16px/1.5 system-ui;
                background: #111419; color: #e3e8f0; }
            a { display: inline-block; padding: 12px 0; color: #ff845d; }
        </style></head>
        <body><h1>Lapa Pro</h1><p>Нет связи с сервером. Проверьте подключение к интернету.</p>
        <a href="">Повторить попытку</a></body></html>`, {
        status: 503,
        headers: { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store' },
    })));
});
