@extends('layouts.panel')

@section('title', __('Two-factor authentication'))

@section('content')
    <div class="panel__page">
        <div class="settings">
            <h2>{{ __('Two-factor authentication') }}</h2>

            <section class="card">
                <h3>{{ __('Scan with your authenticator app') }}</h3>
                <p class="muted">{{ __('Google Authenticator, Microsoft Authenticator, Aegis, and similar apps work.') }}</p>
                <p>{!! $qr !!}</p>
                <p>{{ __('Cannot scan? Type this key:') }} <code>{{ $secret }}</code></p>
                <form method="post" action="/account/two-factor/confirm">
                    {!! csrf_field() !!}
                    @include('components.field', ['name' => 'code', 'label' => __('The 6 digits the app shows'), 'autocomplete' => 'one-time-code'])
                    <button type="submit" class="button">{{ __('Turn on') }}</button>
                </form>
            </section>
        </div>
    </div>
@endsection
