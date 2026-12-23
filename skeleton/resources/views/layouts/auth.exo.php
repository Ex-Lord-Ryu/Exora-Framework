@extends('layouts.app')

{{-- Halaman akun: panel berwarna kebalikan di samping formulir. --}}
@section('content')
    <div class="auth">
        <div class="auth__panel invert grid-bg">
            <h1>@yield('heading')</h1>
            <p class="muted">@yield('lead')</p>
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
    </div>
@endsection
