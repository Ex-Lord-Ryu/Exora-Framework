@extends('errors.layout')

@section('heading')
{{ __('You do not have access') }}
@endsection

@section('explanation')
{{ __('Your account is not allowed to open this page.') }}
@endsection
