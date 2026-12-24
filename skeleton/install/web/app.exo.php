@extends('layouts.public')

@section('nav')
    <nav class="site-nav" aria-label="{{ __('Menu utama') }}">
        @include('components.nav-link', ['href' => '/', 'label' => __('Beranda')])
        @include('components.nav-link', ['href' => '/about', 'label' => __('Tentang')])
    </nav>
@endsection
