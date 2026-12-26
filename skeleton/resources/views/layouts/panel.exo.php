@extends('layouts.base')

{{-- The signed-in area: its own side menu, topbar, and user menu. --}}
@section('body')
<a class="skip-link" href="#konten">{{ __('Skip to content') }}</a>

<div class="panel">
    <header class="side" id="menu-samping">
        <div class="side__top">
            <a class="brand" href="/dashboard"><span class="brand__mark" aria-hidden="true"></span>{{ config('app.name', 'Exora') }}</a>
            <button type="button" class="icon-button side__close" data-side-close hidden aria-label="{{ __('Close menu') }}">&times;</button>
        </div>
        <nav class="side__nav" aria-label="{{ __('Dashboard menu') }}">
            @include('components.nav-link', ['href' => '/dashboard', 'label' => __('Dashboard')])
            @include('components.nav-link', ['href' => '/profile', 'label' => __('Profile')])
            @include('components.nav-link', ['href' => '/account/security', 'label' => __('Security')])
            @if(auth('session')->user()?->getAttribute('role') === 'admin')
                <span class="side__label">{{ __('Admin') }}</span>
                @include('components.nav-link', ['href' => '/admin/users', 'label' => __('Users')])
                {{-- make:admin adds links here --}}
            @endif
        </nav>
    </header>
    <div class="side__backdrop" data-side-close></div>

    <div class="panel__body">
        <div class="topbar">
            <button type="button" class="icon-button topbar__menu" data-side-open hidden
                aria-controls="menu-samping" aria-expanded="false" aria-label="{{ __('Open menu') }}">&#9776;</button>
            <div class="topbar__end">
                @include('components.language-switcher')
                @include('components.theme-picker')
                @include('components.theme-toggle')
                @include('components.user-menu')
            </div>
        </div>

        <main id="konten" class="panel__main">
            @php $status = session('status'); @endphp
            @if($status)
                @include('components.alert', ['message' => $status])
            @endif
            @yield('content')
        </main>
    </div>
</div>
@endsection
