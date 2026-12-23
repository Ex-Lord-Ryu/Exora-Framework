@extends('layouts.base')

{{-- Area setelah masuk: menu sendiri, terpisah dari situs umum. --}}
@section('body')
<a class="skip-link" href="#konten">{{ __('Lewati ke konten') }}</a>

<div class="panel">
    <header class="side invert">
        <div class="side__top">
            <a class="brand" href="/dashboard"><span class="brand__mark" aria-hidden="true"></span>{{ config('app.name', 'Exora') }}</a>
            @include('components.theme-toggle')
        </div>
        <nav class="side__nav" aria-label="{{ __('Menu dasbor') }}">
            @include('components.nav-link', ['href' => '/dashboard', 'label' => __('Dasbor')])
            @include('components.nav-link', ['href' => '/profile', 'label' => __('Profil')])
            @include('components.nav-link', ['href' => '/account/security', 'label' => __('Keamanan')])
        </nav>
        <div class="side__foot">
            <span class="side__user">{{ auth('session')->user()->name ?? '' }}</span>
            <a href="/">{{ __('Lihat situs') }}</a>
            <form method="post" action="/logout">
                {!! csrf_field() !!}
                <button type="submit" class="button button--secondary button--small">{{ __('Keluar') }}</button>
            </form>
        </div>
    </header>

    <main id="konten" class="panel__main">
        @php $status = session('status'); @endphp
        @if($status)
            @include('components.alert', ['message' => $status])
        @endif
        @yield('content')
    </main>
</div>
@endsection
