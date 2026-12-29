@extends('layouts.public')

@section('nav')
    <nav class="site-nav" aria-label="{{ __('Main menu') }}">
        @include('components.nav-link', ['href' => '/', 'label' => __('Home')])
        @include('components.nav-link', ['href' => '/about', 'label' => __('About')])
        @if(auth('session')->check())
            <a class="button button--small" href="/dashboard">{{ __('Open dashboard') }}</a>
        @else
            @include('components.nav-link', ['href' => '/login', 'label' => __('Log in')])
            @if(config('auth.registration', true))
                <a class="button button--small" href="/register">{{ __('Register') }}</a>
            @endif
        @endif
    </nav>
@endsection
