@extends('errors.layout')

@section('heading')
{{ __('Page not found') }}
@endsection

@section('explanation')
{{ __('The address may be mistyped, or the page has moved.') }}
@endsection
