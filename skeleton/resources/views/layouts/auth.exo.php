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
{{-- Halaman akun memakai seluruh layar: tanpa menu dan kaki halaman. --}}
<main class="auth">
    <div class="auth__panel invert grid-bg">
        <div class="auth__bar">
            <a class="brand" href="/"><span class="brand__mark" aria-hidden="true"></span>{{ config('app.name', 'Exora') }}</a>
            <button type="button" class="theme-toggle" data-theme-toggle hidden
                data-to-dark="{{ __('Tema gelap') }}" data-to-light="{{ __('Tema terang') }}"><span></span></button>
        </div>
        <div>
            <h1>@yield('heading')</h1>
            <p class="muted">@yield('lead')</p>
        </div>
    </div>
    <div class="auth__main">
        <div class="narrow">
            @php $status = session('status'); @endphp
            @if($status)
                @include('components.alert', ['message' => $status])
            @endif
            @yield('form')
        </div>
    </div>
</main>
</body>
</html>
