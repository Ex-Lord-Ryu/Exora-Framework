@extends('layouts.auth')

@section('title', __('Create account'))
@section('heading')
{{ __('Start in a minute.') }}
@endsection
@section('lead')
{{ __('Just a name, an email, and a password.') }}
@endsection

@section('form')
    <h2>{{ __('Create account') }}</h2>
    <form method="post" action="/register">
        {!! csrf_field() !!}
        @include('components.field', ['name' => 'name', 'label' => __('Name'), 'autocomplete' => 'name'])
        @include('components.field', ['name' => 'email', 'label' => __('Email'), 'type' => 'email', 'autocomplete' => 'username'])
        @include('components.field', ['name' => 'password', 'label' => __('Password'), 'type' => 'password', 'autocomplete' => 'new-password', 'hint' => __('At least 8 characters.')])
        @include('components.field', ['name' => 'password_confirmation', 'label' => __('Repeat password'), 'type' => 'password', 'autocomplete' => 'new-password'])
        <button type="submit" class="button button--block">{{ __('Create account') }}</button>
    </form>
    @include('auth.social')
    <p class="form-foot muted">{{ __('Already have an account?') }} <a href="/login">{{ __('Log in') }}</a></p>
@endsection
