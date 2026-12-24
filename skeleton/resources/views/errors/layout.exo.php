@extends('layouts.public')

@section('title', $status . ' - ' . config('app.name', 'Exora'))

@section('content')
    <div class="container error-page">
        <p class="error-page__code invert grid-bg">{{ $status }}</p>
        <h1>@yield('heading')</h1>
        <p class="muted">@yield('explanation')</p>
        <p><a class="button" href="/">{{ __('Go to home page') }}</a></p>
    </div>
@endsection
