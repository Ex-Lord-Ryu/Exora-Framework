@extends('layouts.auth')

@section('title', __('Masuk'))
@section('heading')
{{ __('Selamat datang kembali.') }}
@endsection
@section('lead')
{{ __('Lanjutkan pekerjaan Anda dari tempat terakhir.') }}
@endsection

@section('form')
    <h2>{{ __('Masuk') }}</h2>
    <form method="post" action="/login">
        {!! csrf_field() !!}
        @include('components.field', ['name' => 'email', 'label' => __('Email'), 'type' => 'email', 'autocomplete' => 'username'])
        @include('components.field', ['name' => 'password', 'label' => __('Password'), 'type' => 'password', 'autocomplete' => 'current-password'])
        <div class="form-row">
            <label class="check"><input type="checkbox" name="remember" value="1"> {{ __('Ingat saya') }}</label>
            <a href="/forgot-password">{{ __('Lupa password?') }}</a>
        </div>
        <button type="submit" class="button button--block">{{ __('Masuk') }}</button>
    </form>
    <p class="form-foot muted">{{ __('Belum punya akun?') }} <a href="/register">{{ __('Daftar') }}</a></p>
@endsection
