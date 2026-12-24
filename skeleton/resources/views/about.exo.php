@extends('layouts.app')

@section('title', __('About'))

@section('content')
    <div class="container page">
        <h1>{{ __('About') }}</h1>
        <p class="muted">{{ __('Your application is running on Exora :version.', ['version' => \Exora\Core\Application::VERSION]) }}</p>
        <p>{{ __('Edit the home page in resources/views/home.exo.php. Project documentation is in docs/README.md.') }}</p>
        <p>{{ __('List every route with') }} <code>php exora route:list</code></p>
    </div>
@endsection
