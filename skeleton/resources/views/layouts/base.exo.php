<!doctype html>
<html lang="{{ config('app.locale', 'id') }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', config('app.name', 'Exora'))</title>
    <link rel="stylesheet" href="/css/app.css">
    <script src="/js/app.js"></script>
</head>
<body>
<a class="skip-link" href="#konten">{{ __('Lewati ke konten') }}</a>

<header class="site-header">
    <div class="container">
        <a class="brand" href="/"><span class="brand__mark" aria-hidden="true"></span>{{ config('app.name', 'Exora') }}</a>
        @yield('nav')
        <button type="button" class="theme-toggle" data-theme-toggle hidden
            data-to-dark="{{ __('Tema gelap') }}" data-to-light="{{ __('Tema terang') }}"><span></span></button>
    </div>
</header>

<main id="konten">
    @yield('content')
</main>

<footer class="site-footer">
    <div class="container">{{ config('app.name', 'Exora') }}</div>
</footer>
</body>
</html>
