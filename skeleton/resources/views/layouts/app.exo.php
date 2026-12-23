@extends('layouts.public')

@section('nav')
    <nav class="site-nav" aria-label="{{ __('Menu utama') }}">
        @include('components.nav-link', ['href' => '/', 'label' => __('Beranda')])
        @include('components.nav-link', ['href' => '/about', 'label' => __('Tentang')])
        @if(auth('session')->check())
            <a class="button button--small" href="/dashboard">{{ __('Buka dasbor') }}</a>
        @else
            @include('components.nav-link', ['href' => '/login', 'label' => __('Masuk')])
            <a class="button button--small" href="/register">{{ __('Daftar') }}</a>
        @endif
    </nav>
@endsection
