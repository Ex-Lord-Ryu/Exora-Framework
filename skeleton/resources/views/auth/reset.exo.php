@extends('layouts.auth')

@section('title', __('Password baru'))
@section('heading')
{{ __('Satu langkah lagi.') }}
@endsection
@section('lead')
{{ __('Setelah disimpan, perangkat lain akan keluar dari akun Anda.') }}
@endsection

@section('form')
    <h2>{{ __('Password baru') }}</h2>
    <form method="post" action="/reset-password">
        {!! csrf_field() !!}
        <input type="hidden" name="token" value="{{ old('token', $token ?? '') }}">
        @include('components.field', ['name' => 'email', 'label' => __('Email'), 'type' => 'email', 'value' => $email ?? '', 'autocomplete' => 'username'])
        @include('components.field', ['name' => 'password', 'label' => __('Password baru'), 'type' => 'password', 'autocomplete' => 'new-password', 'hint' => __('Minimal 8 karakter.')])
        @include('components.field', ['name' => 'password_confirmation', 'label' => __('Ulangi password'), 'type' => 'password', 'autocomplete' => 'new-password'])
        <button type="submit" class="button button--block">{{ __('Simpan password') }}</button>
    </form>
    <p class="form-foot muted"><a href="/forgot-password">{{ __('Minta tautan baru') }}</a></p>
@endsection
