@extends('layouts.base')

{{-- The signed-in area: its own side menu, topbar, and user menu. --}}
@section('body')
<a class="skip-link" href="#konten">{{ __('Skip to content') }}</a>

@php $admin = auth('session')->user()?->getAttribute('role') === 'admin'; @endphp
<div class="panel">
    <header class="side" id="menu-samping">
        <div class="side__top">
            <span class="side__title">{{ __('More') }}</span>
            <a class="brand" href="/dashboard"><span class="brand__mark" aria-hidden="true"></span>{{ config('app.name', 'Exora') }}</a>
            <button type="button" class="icon-button side__close" data-side-close hidden aria-label="{{ __('Close menu') }}">&times;</button>
        </div>
        <nav class="side__nav" aria-label="{{ __('Dashboard menu') }}">
            @include('components.nav-link', ['href' => '/dashboard', 'label' => __('Dashboard'), 'icon' => 'home', 'tab' => true])
            @include('components.nav-link', ['href' => '/profile', 'label' => __('Profile'), 'icon' => 'user', 'tab' => ! $admin])
            @include('components.nav-link', ['href' => '/account/security', 'label' => __('Security'), 'icon' => 'shield', 'tab' => true])
            @if($admin)
                <span class="side__label">{{ __('Admin') }}</span>
                @include('components.nav-link', ['href' => '/admin/users', 'label' => __('Users'), 'icon' => 'users', 'tab' => true])
                {{-- make:admin adds links here --}}
            @endif
        </nav>
        {{-- Phones: what the account menu holds, within reach of a thumb. --}}
        <div class="side__extra">
            @include('components.preferences')
            <a href="/">{{ __('View site') }}</a>
            <form method="post" action="/logout">
                {!! csrf_field() !!}
                <button type="submit">{{ __('Log out') }}</button>
            </form>
        </div>
    </header>
    <div class="side__backdrop" data-side-close></div>

    <div class="panel__body">
        <div class="topbar">
            <button type="button" class="icon-button topbar__collapse" data-side-collapse hidden aria-pressed="false"
                aria-label="{{ __('Collapse menu') }}" title="{{ __('Collapse menu') }}">@include('components.icon', ['name' => 'panel'])</button>
            <a class="brand topbar__brand" href="/dashboard"><span class="brand__mark" aria-hidden="true"></span>{{ config('app.name', 'Exora') }}</a>
            <div class="topbar__end">
                @include('components.user-menu')
            </div>
        </div>

        <main id="konten" class="panel__main">
            @php $status = session('status'); @endphp
            @if($status)
                @include('components.alert', ['message' => $status, 'toast' => true])
            @endif
            @yield('content')
        </main>

        {{-- Phones: the pages used most, within reach of a thumb. --}}
        <nav class="tabbar" aria-label="{{ __('Quick menu') }}">
            @include('components.nav-link', ['href' => '/dashboard', 'label' => __('Dashboard'), 'icon' => 'home'])
            @if($admin)
                @include('components.nav-link', ['href' => '/admin/users', 'label' => __('Users'), 'icon' => 'users'])
            @else
                @include('components.nav-link', ['href' => '/profile', 'label' => __('Profile'), 'icon' => 'user'])
            @endif
            @include('components.nav-link', ['href' => '/account/security', 'label' => __('Security'), 'icon' => 'shield'])
            {{-- make:crud and make:admin put one page here --}}
            <button type="button" data-side-open hidden aria-controls="menu-samping" aria-expanded="false">@include('components.icon', ['name' => 'more'])<span>{{ __('More') }}</span></button>
        </nav>
    </div>
</div>
@endsection
