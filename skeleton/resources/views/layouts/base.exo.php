<!doctype html>
<html lang="{{ config('app.locale', 'id') }}"@if(config('app.theme', 'mono') !== 'mono') data-palette="{{ config('app.theme') }}"@endif{{ config('app.theme_picker', true) ? '' : ' data-palette-fixed' }}>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', config('app.name', 'Exora'))</title>
    <link rel="stylesheet" href="/css/app.css">
    <script src="/js/app.js"></script>
</head>
<body>
@yield('body')
</body>
</html>
