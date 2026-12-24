@extends('layouts.auth')

@section('title', __('Verify your email'))
@section('heading')
{{ __('One more step.') }}
@endsection
@section('lead')
{{ __('Confirm your email address to open the dashboard.') }}
@endsection

@section('form')
    <h2>{{ __('Verify your email') }}</h2>
    <p>{{ __('Open the link we sent to :email.', ['email' => $email]) }}</p>
    <form method="post" action="/email/verify">
        {!! csrf_field() !!}
        @error('email')
            @include('components.alert', ['message' => $message, 'type' => 'danger'])
        @enderror
        <button type="submit" class="button button--block">{{ __('Send the link again') }}</button>
    </form>
    <p class="form-foot muted"><a href="/profile">{{ __('Wrong address? Change it') }}</a></p>
    <form method="post" action="/logout">
        {!! csrf_field() !!}
        <button type="submit" class="button button--secondary button--block">{{ __('Log out') }}</button>
    </form>
@endsection
