@extends('errors.layout')

@section('heading')
{{ __('Upload too large') }}
@endsection

@section('explanation')
{{ __('Use a smaller file, then try again.') }}
@endsection
