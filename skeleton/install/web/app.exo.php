@extends('layouts.public')

@section('nav')
    <nav class="site-nav" aria-label="{{ __('Main menu') }}">
        @include('components.nav-link', ['href' => '/', 'label' => __('Home')])
        @include('components.nav-link', ['href' => '/about', 'label' => __('About')])
    </nav>
@endsection
