@extends('layouts.auth')

@section('title', __('Log in'))
@section('heading')
{{ __('Welcome back.') }}
@endsection
@section('lead')
{{ __('Pick up where you left off.') }}
@endsection

@section('form')
    <h2>{{ __('Log in') }}</h2>
    <form method="post" action="/login">
        {!! csrf_field() !!}
        @include('components.field', ['name' => 'email', 'label' => __('Email'), 'type' => 'email', 'autocomplete' => 'username'])
        @include('components.field', ['name' => 'password', 'label' => __('Password'), 'type' => 'password', 'autocomplete' => 'current-password'])
        <div class="form-row">
            <label class="check"><input type="checkbox" name="remember" value="1"> {{ __('Remember me') }}</label>
            <a href="/forgot-password">{{ __('Forgot your password?') }}</a>
        </div>
        <button type="submit" class="button button--block">{{ __('Log in') }}</button>
    </form>
    @include('auth.social')
    @if(config('auth.registration', true))
        <p class="form-foot muted">{{ __('No account yet?') }} <a href="/register">{{ __('Register') }}</a></p>
    @endif
@endsection
