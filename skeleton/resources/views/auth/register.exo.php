@extends('layouts.auth')

@section('title', __('Buat akun'))
@section('heading')
{{ __('Mulai dalam satu menit.') }}
@endsection
@section('lead')
{{ __('Cukup nama, email, dan password.') }}
@endsection

@section('form')
    <h2>{{ __('Buat akun') }}</h2>
    <form method="post" action="/register">
        {!! csrf_field() !!}
        @include('components.field', ['name' => 'name', 'label' => __('Nama'), 'autocomplete' => 'name'])
        @include('components.field', ['name' => 'email', 'label' => __('Email'), 'type' => 'email', 'autocomplete' => 'username'])
        @include('components.field', ['name' => 'password', 'label' => __('Password'), 'type' => 'password', 'autocomplete' => 'new-password', 'hint' => __('Minimal 8 karakter.')])
        @include('components.field', ['name' => 'password_confirmation', 'label' => __('Ulangi password'), 'type' => 'password', 'autocomplete' => 'new-password'])
        <button type="submit" class="button button--block">{{ __('Buat akun') }}</button>
    </form>
    <p class="form-foot muted">{{ __('Sudah punya akun?') }} <a href="/login">{{ __('Masuk') }}</a></p>
@endsection
