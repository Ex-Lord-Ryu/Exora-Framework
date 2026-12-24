@extends('errors.layout')

@section('heading')
{{ __('Something went wrong on the server') }}
@endsection

@section('explanation')
{{ __('Try again in a little while. The problem has been logged.') }}
@endsection
