@extends('layouts.panel')

@section('title', __('Dashboard'))

@section('content')
    <h2>{{ __('Hello, :name', ['name' => $user->name]) }}</h2>
    <p class="lead">{{ __(':email, member since :date', ['email' => $user->email, 'date' => $joined]) }}</p>

    <div class="overview">
        <div class="overview__item">
            <svg class="ring" viewBox="0 0 40 40" aria-hidden="true">
                <circle cx="20" cy="20" r="17"/>
                <path d="{{ $hasPhoto ? 'M20 3a17 17 0 1 1 -0.01 0' : 'M20 3a17 17 0 0 1 0 34' }}"/>
            </svg>
            <div>
                <h3>{{ $hasPhoto ? __('Profile complete') : __('Profile half complete') }}</h3>
                <p class="muted">{{ $hasPhoto ? __('Change your name, email, or photo.') : __('Add a photo to complete it.') }}</p>
            </div>
            <a class="button button--secondary button--small" href="/profile">{{ $hasPhoto ? __('Edit') : __('Complete it') }}</a>
        </div>
        <div class="overview__item">
            @include('components.icon', ['name' => 'shield'])
            <div>
                <h3>{{ __('Security') }}</h3>
                @if($twoFactor === null)
                    <p class="muted">{{ __('Change your password or sign out other devices.') }}</p>
                @else
                    <p class="muted">{{ $twoFactor ? __('Two-factor authentication is on.') : __('Two-factor authentication is off.') }}</p>
                @endif
            </div>
            <a class="button button--secondary button--small" href="/account/security">{{ __('Manage') }}</a>
        </div>
    </div>

    <h3 class="section-title">{{ __('Recent activity') }}</h3>
    @include('components.table', [
        'caption' => __('Recent activity'),
        'headings' => [__('Event'), __('Device'), __('Time')],
        'rows' => $activities,
        'empty' => __('No activity yet. Changes to your account show up here.'),
        'stack' => true,
    ])
@endsection
