@extends('layouts.auth')

@section('title', __('Confirm your password'))
@section('heading')
{{ __('Confirm your password') }}
@endsection
@section('lead')
{{ __('Enter your password again to continue.') }}
@endsection

@section('form')
    <h2>{{ __('Confirm your password') }}</h2>
    <form method="post" action="/confirm-password">
        {!! csrf_field() !!}
        @include('components.field', ['name' => 'password', 'label' => __('Password'), 'type' => 'password', 'autocomplete' => 'current-password'])
        <button type="submit" class="button button--block">{{ __('Continue') }}</button>
    </form>
@endsection
