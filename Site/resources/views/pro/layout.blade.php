@unless (request()->header('X-Pro-Panel'))
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="theme-color" content="#111419">
    <meta name="apple-mobile-web-app-title" content="Lapa Pro">
    <link rel="manifest" href="{{ route('pro.manifest') }}">
    <link rel="apple-touch-icon" href="/build/pro/icon-180.png">
    <title>@yield('title', 'Lapa Pro')</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, sans-serif; font-size: 13px; background: #f5f6f8; color: #1c1c1e; }
        main { max-width: 1280px; margin: 10px auto; padding: 0 12px; }
        h1 { font-size: 17px; margin: 0 0 8px; }
        table { width: 100%; border-collapse: collapse; background: #fff; }
        th, td { text-align: left; padding: 5px 7px; border-bottom: 1px solid #e4e4e7; vertical-align: top; }
        .card { background: #fff; padding: 10px 12px; border-radius: 6px; margin-bottom: 8px; }
        .field { margin-bottom: 8px; }
        label { display: block; margin-bottom: 3px; font-weight: 600; }
        input[type=text], input[type=password], input[type=url], select, textarea { width: 100%; max-width: 420px; padding: 5px 7px; border: 1px solid #c7c7cc; border-radius: 4px; font-size: 13px; font-family: inherit; }
        textarea { resize: vertical; }
        .two-col { display: flex; flex-wrap: wrap; gap: 8px 16px; }
        .two-col .field { flex: 1 1 200px; }
        .two-col select, .two-col input { max-width: 100%; }
        .photo-row { display: flex; gap: 10px; align-items: flex-start; }
        .photo-preview { width: 72px; height: 72px; object-fit: cover; border-radius: 4px; border: 1px solid #e4e4e7; flex: none; }
        .photo-list { display: flex; flex-wrap: wrap; gap: 8px; margin: 4px 0 8px; }
        .photo-item { display: flex; flex-direction: column; align-items: center; gap: 3px; }
        .photo-actions { display: flex; gap: 2px; }
        .photo-actions .btn { padding: 0 4px; font-size: 11px; }
        .photo-add { width: 72px; height: 72px; border: 1px dashed #c7c7cc; border-radius: 4px; display: flex; align-items: center; justify-content: center; gap: 4px; }
        .photo-add .btn { padding: 4px 6px; font-size: 14px; }
        .thumb-wrap { position: relative; display: inline-block; vertical-align: middle; }
        .thumb-wrap:hover .thumb-pop { display: block; }
        .thumb-pop { display: none; position: absolute; left: 0; top: 100%; z-index: 100; margin-top: 3px; padding: 4px; background: #fff; border: 1px solid #c7c7cc; border-radius: 6px; box-shadow: 0 4px 16px rgba(0, 0, 0, .22); }
        .thumb-pop img { display: block; max-width: 320px; max-height: 320px; }
        .hidden { display: none !important; }
        .nowrap { white-space: nowrap; }
        .model-thumb { width: 26px; height: 26px; object-fit: cover; border-radius: 3px; border: 1px solid #e4e4e7; vertical-align: middle; flex: none; }
        .badge { font-size: 11px; padding: 0 4px; border-radius: 3px; background: #eef2ff; color: #3730a3; }
        .model-desc { font-size: 11px; color: #6b6b70; max-width: 260px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .btn { display: inline-block; padding: 3px 8px; border: 1px solid #c7c7cc; border-radius: 4px; background: #fff; color: #1c1c1e; text-decoration: none; cursor: pointer; font-size: 12px; line-height: 1.35; }
        .btn-primary { background: #f95a30; border-color: #f95a30; color: #fff; }
        .btn-danger { color: #b00020; border-color: #b00020; }
        .inline-form { display: inline; }
        .errors { color: #b00020; margin: 6px 0; }
        .ok { color: #0a7a2f; margin: 6px 0; }
        .hint { color: #6b6b70; font-size: 12px; }

        /* Каталог: компактное дерево на details/summary */
        .tree-cat { margin: 1px 0; }
        .tree-cat > summary { list-style: none; display: flex; flex-wrap: wrap; align-items: center; gap: 5px; padding: 2px 4px; border-radius: 4px; cursor: pointer; }
        .tree-leaf > summary { cursor: default; }
        .tree-leaf > summary::before { visibility: hidden; }
        .tree-cat > summary::-webkit-details-marker { display: none; }
        .tree-cat > summary::before { content: '+'; display: inline-block; width: 12px; text-align: center; font-weight: 700; color: #f95a30; flex: none; }
        .tree-cat[open] > summary::before { content: '−'; }
        .tree-cat > summary:hover { background: #fff; }
        .cat-title { font-weight: 600; }
        .cat-body { margin-left: 11px; padding-left: 10px; border-left: 1px solid #dcdce0; }
        .tree-actions { margin: 2px 0 6px; }
        .models-layout { display: flex; gap: 10px; align-items: flex-start; }
        .models-main { flex: 1; min-width: 0; }
        .models-head { display: flex; justify-content: space-between; align-items: center; gap: 8px; margin-bottom: 6px; }
        .model-card-title { font-size: 15px; margin: 0 0 8px; }
        .models-table td { vertical-align: middle; }
        @media (max-width: 760px), (display-mode: standalone) {
            main[data-route="pro.login"] { padding: 8px 18px; }
            main[data-route="pro.login"] .card { padding: 22px; border-radius: 18px; }
            main[data-route="pro.login"] h1 { font-size: 23px; margin-bottom: 20px; }
            main[data-route="pro.login"] :is(input, button) { font-size: 16px; width: 100%; min-height: 46px; border-radius: 10px; margin: 4px 0 10px; }
            body:has(main[data-route="pro.login"]) { background: #111419; }
        }
    </style>
    @auth
        @unless (app()->runningUnitTests())
            @vite(request()->routeIs('pro.app') ? 'resources/js/pro-mobile.js' : 'resources/js/pro.js')
        @endunless
    @endauth
</head>
<body @if(request()->routeIs('pro.app')) class="mobile" @endif>
@auth
    @if (request()->routeIs('pro.app'))
        @include('pro.mobile.shell')
    @else
        @include('pro.workspace')
    @endif
@endauth
@endunless
<main data-route="{{ request()->route()->getName() }}">
    @if (session('status'))
        <div class="ok">{{ session('status') }}</div>
    @endif
    @if (session('error'))
        <div class="errors">{{ session('error') }}</div>
    @endif
    @yield('content')
</main>
@unless (request()->header('X-Pro-Panel'))
<script>
    if (window.isSecureContext && 'serviceWorker' in navigator) {
        navigator.serviceWorker.register('/pro/sw.js').catch(error => console.warn('Lapa Pro PWA', error));
    }
    if (matchMedia('(display-mode: standalone)').matches || navigator.standalone) {
        const standalone = document.querySelector('#standalone-login');
        if (standalone) standalone.disabled = false;
    }
</script>
</body>
</html>
@endunless
