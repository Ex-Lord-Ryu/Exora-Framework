@extends('errors.layout')

@section('heading')
{{ __('This page has expired') }}
@endsection

@section('explanation')
{{ __('Reload the previous page, then send the form again.') }}
@endsection
