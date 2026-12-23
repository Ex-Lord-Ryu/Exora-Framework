@extends('layouts.auth')

@section('title', __('Lupa password'))
@section('heading')
{{ __('Tidak apa-apa.') }}
@endsection
@section('lead')
{{ __('Kami kirim tautan untuk membuat password baru.') }}
@endsection

@section('form')
    <h2>{{ __('Lupa password') }}</h2>
    <form method="post" action="/forgot-password">
        {!! csrf_field() !!}
        @include('components.field', ['name' => 'email', 'label' => __('Email'), 'type' => 'email', 'autocomplete' => 'username'])
        <button type="submit" class="button button--block">{{ __('Kirim tautan') }}</button>
    </form>
    <p class="form-foot muted"><a href="/login">{{ __('Kembali ke halaman masuk') }}</a></p>
@endsection
