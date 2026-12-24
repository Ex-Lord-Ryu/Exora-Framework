@extends('errors.layout')

@section('heading')
{{ __('Too many attempts') }}
@endsection

@section('explanation')
{{ __('Wait a moment, then try again.') }}
@endsection
