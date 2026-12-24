@extends('layouts.base')

{{-- Area setelah masuk: menu samping, topbar, dan menu user sendiri. --}}
@section('body')
<a class="skip-link" href="#konten">{{ __('Lewati ke konten') }}</a>

<div class="panel">
    <header class="side invert" id="menu-samping">
        <div class="side__top">
            <a class="brand" href="/dashboard"><span class="brand__mark" aria-hidden="true"></span>{{ config('app.name', 'Exora') }}</a>
            <button type="button" class="icon-button side__close" data-side-close hidden aria-label="{{ __('Tutup menu') }}">&times;</button>
        </div>
        <nav class="side__nav" aria-label="{{ __('Menu dasbor') }}">
            @include('components.nav-link', ['href' => '/dashboard', 'label' => __('Dasbor')])
            @include('components.nav-link', ['href' => '/profile', 'label' => __('Profil')])
            @include('components.nav-link', ['href' => '/account/security', 'label' => __('Keamanan')])
        </nav>
    </header>
    <div class="side__backdrop" data-side-close></div>

    <div class="panel__body">
        <div class="topbar">
            <button type="button" class="icon-button topbar__menu" data-side-open hidden
                aria-controls="menu-samping" aria-expanded="false" aria-label="{{ __('Buka menu') }}">&#9776;</button>
            <div class="topbar__end">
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
