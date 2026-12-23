@extends('layouts.app')

@section('title', __('Tentang'))

@section('content')
    <h1>{{ __('Tentang') }}</h1>
    <p>{{ __('Dokumentasi proyek ada di docs/README.md.') }}</p>
@endsection
