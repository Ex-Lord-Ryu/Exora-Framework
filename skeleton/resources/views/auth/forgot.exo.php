@extends('layouts.auth')

@section('title', __('Forgot password'))
@section('heading')
{{ __('No problem.') }}
@endsection
@section('lead')
{{ __('We will send a link to choose a new password.') }}
@endsection

@section('form')
    <h2>{{ __('Forgot password') }}</h2>
    <form method="post" action="/forgot-password">
        {!! csrf_field() !!}
        @include('components.field', ['name' => 'email', 'label' => __('Email'), 'type' => 'email', 'autocomplete' => 'username'])
        <button type="submit" class="button button--block">{{ __('Send link') }}</button>
    </form>
    <p class="form-foot muted"><a href="/login">{{ __('Back to log in') }}</a></p>
@endsection
