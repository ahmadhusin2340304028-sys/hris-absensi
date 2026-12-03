<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') | {{ config('app.name') }}</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 1.5rem; background: #eef3f1; color: #15221e; font-family: "Plus Jakarta Sans", system-ui, -apple-system, "Segoe UI", sans-serif; }
        main { max-width: 480px; width: 100%; }
        .code { font-size: 4.5rem; font-weight: 600; line-height: 1; color: #0e5a4b; font-variant-numeric: tabular-nums; }
        h1 { font-size: 1.5rem; margin: .75rem 0 .5rem; }
        p { margin: 0 0 1.5rem; color: #5b6b66; line-height: 1.55; }
        a.button { display: inline-block; padding: .65rem 1.1rem; border-radius: .5rem; background: #0e5a4b; color: #fff; text-decoration: none; font-weight: 500; }
        a.button:hover, a.button:focus-visible { background: #0b3f35; }
        .brand { margin-bottom: 2rem; font-weight: 600; }
    </style>
</head>
<body>
    <main>
        <div class="brand">{{ config('app.name') }}</div>
        <div class="code" aria-hidden="true">@yield('code')</div>
        <h1>@yield('title')</h1>
        <p>@yield('message')</p>
        <a class="button" href="{{ url('/') }}">Kembali ke beranda</a>
    </main>
</body>
</html>
