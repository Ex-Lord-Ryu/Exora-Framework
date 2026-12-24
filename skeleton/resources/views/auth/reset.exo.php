@extends('layouts.auth')

@section('title', __('New password'))
@section('heading')
{{ __('One more step.') }}
@endsection
@section('lead')
{{ __('Once saved, your other devices are signed out.') }}
@endsection

@section('form')
    <h2>{{ __('New password') }}</h2>
    <form method="post" action="/reset-password">
        {!! csrf_field() !!}
        <input type="hidden" name="token" value="{{ old('token', $token ?? '') }}">
        @include('components.field', ['name' => 'email', 'label' => __('Email'), 'type' => 'email', 'value' => $email ?? '', 'autocomplete' => 'username'])
        @include('components.field', ['name' => 'password', 'label' => __('New password'), 'type' => 'password', 'autocomplete' => 'new-password', 'hint' => __('At least 8 characters.')])
        @include('components.field', ['name' => 'password_confirmation', 'label' => __('Repeat password'), 'type' => 'password', 'autocomplete' => 'new-password'])
        <button type="submit" class="button button--block">{{ __('Save password') }}</button>
    </form>
    <p class="form-foot muted"><a href="/forgot-password">{{ __('Request a new link') }}</a></p>
@endsection
