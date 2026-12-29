<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ config('app.name', 'Lapa') }}</title>
        @if (is_file(public_path('favicon.ico')) && filesize(public_path('favicon.ico')) > 0)
            <link rel="icon" href="{{ asset('favicon.ico') }}">
        @endif
        <style>
            * { box-sizing: border-box; margin: 0; padding: 0; }
            html, body { cursor: default; user-select: none; }
            body {
                min-height: 100vh;
                display: flex;
                align-items: center;
                justify-content: center;
                background: #fff;
                padding: 24px;
            }
            img { max-width: min(360px, 100%); height: auto; -webkit-user-drag: none; }
            h1 { font: 700 48px system-ui, sans-serif; }
        </style>
    </head>
    <body>
        @if (is_file(public_path('images/lapa_logo_s.png')))
            <img src="{{ asset('images/lapa_logo_s.png') }}" alt="Lapa">
        @else
            <h1>Лапа</h1>
        @endif
    </body>
</html>
