@extends('layouts.base')

{{-- Halaman akun memakai seluruh layar: tanpa menu dan kaki halaman. --}}
@section('body')
<main class="auth">
    <div class="auth__panel invert grid-bg">
        <div class="auth__bar">
            <a class="brand" href="/"><span class="brand__mark" aria-hidden="true"></span>{{ config('app.name', 'Exora') }}</a>
            @include('components.theme-toggle')
        </div>
        <div>
            <h1>@yield('heading')</h1>
            <p class="muted">@yield('lead')</p>
        </div>
    </div>
    <div class="auth__main">
        <div class="narrow">
            @php $status = session('status'); @endphp
            @if($status)
                @include('components.alert', ['message' => $status])
            @endif
            @yield('form')
        </div>
    </div>
</main>
@endsection
