@extends('layouts.auth')

@section('title', __('Two-factor authentication'))
@section('heading')
{{ __('Almost in.') }}
@endsection
@section('lead')
{{ __('Your account asks for a second step.') }}
@endsection

@section('form')
    <h2>{{ __('Enter your code') }}</h2>
    <form method="post" action="/two-factor">
        {!! csrf_field() !!}
        @include('components.field', ['name' => 'code', 'label' => __('Code'), 'autocomplete' => 'one-time-code', 'hint' => __('From your authenticator app, or one of your backup codes.')])
        <button type="submit" class="button button--block">{{ __('Log in') }}</button>
    </form>
    <p class="form-foot muted"><a href="/login">{{ __('Back to log in') }}</a></p>
@endsection
