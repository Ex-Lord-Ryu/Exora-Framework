@extends('layouts.base')

@section('title', $status . ' - ' . config('app.name', 'Exora'))

@section('content')
    <div class="error-page">
        <p class="error-page__code">{{ $status }}</p>
        <h1>@yield('heading')</h1>
        <p>@yield('explanation')</p>
        <p><a class="button" href="/">{{ __('Ke beranda') }}</a></p>
    </div>
@endsection
