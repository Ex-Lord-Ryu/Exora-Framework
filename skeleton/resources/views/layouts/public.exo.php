@extends('layouts.base')

{{-- The public site: home, about, and error pages. --}}
@section('body')
<a class="skip-link" href="#konten">{{ __('Skip to content') }}</a>

<header class="site-header">
    <div class="container">
        <a class="brand" href="/"><span class="brand__mark" aria-hidden="true"></span>{{ config('app.name', 'Exora') }}</a>
        @yield('nav')
        @include('components.language-switcher')
        @include('components.theme-picker')
        @include('components.theme-toggle')
    </div>
</header>

<main id="konten">
    @yield('content')
</main>

<footer class="site-footer">
    <div class="container">{{ config('app.name', 'Exora') }}</div>
</footer>
@endsection
