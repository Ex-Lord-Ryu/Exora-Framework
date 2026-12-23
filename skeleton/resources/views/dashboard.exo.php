@extends('layouts.app')

@section('title', __('Dasbor'))

@section('content')
    <div class="container page">
        <h2>{{ __('Halo, :name', ['name' => $user->name]) }}</h2>
        <p class="muted">{{ __('Anda masuk sebagai :email.', ['email' => $user->email]) }}</p>
    </div>
@endsection
