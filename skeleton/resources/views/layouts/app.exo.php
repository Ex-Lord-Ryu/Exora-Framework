@extends('layouts.base')

@section('nav')
    @php $signedIn = auth('session')->check(); @endphp
    <nav class="site-nav" aria-label="{{ __('Menu utama') }}">
        @include('components.nav-link', ['href' => '/', 'label' => __('Beranda')])
        @include('components.nav-link', ['href' => '/about', 'label' => __('Tentang')])
        @if($signedIn)
            @include('components.nav-link', ['href' => '/dashboard', 'label' => __('Dasbor')])
            @include('components.nav-link', ['href' => '/profile', 'label' => __('Profil')])
            <form method="post" action="/logout">
                {!! csrf_field() !!}
                <button type="submit" class="button button--secondary button--small">{{ __('Keluar') }}</button>
            </form>
        @else
            @include('components.nav-link', ['href' => '/login', 'label' => __('Masuk')])
            <a class="button button--small" href="/register">{{ __('Daftar') }}</a>
        @endif
    </nav>
@endsection
