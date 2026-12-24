@extends('layouts.panel')

@section('title', __('Dashboard'))

@section('content')
    <div class="panel__page">
        <h2>{{ __('Hello, :name', ['name' => $user->name]) }}</h2>
        <p class="muted">{{ __('You are signed in as :email.', ['email' => $user->email]) }}</p>

        <div class="stats">
            <a class="stat invert grid-bg" href="/profile">
                <span class="muted">{{ __('Profile') }}</span>
                <strong>{{ $hasPhoto ? __('Complete') : __('Incomplete') }}</strong>
                <span class="muted">{{ $hasPhoto ? __('Change your name, email, or photo.') : __('Add a photo to complete it.') }}</span>
            </a>
            <a class="stat" href="/account/security">
                <span class="muted">{{ __('Security') }}</span>
                <strong>{{ __('Password') }}</strong>
                <span class="muted">{{ __('Change your password or sign out other devices.') }}</span>
            </a>
            <div class="stat">
                <span class="muted">{{ __('Member since') }}</span>
                <strong>{{ $joined }}</strong>
            </div>
        </div>

        <h3 class="section-title">{{ __('Recent activity') }}</h3>
        @include('components.table', [
            'caption' => __('Recent activity'),
            'headings' => [__('Event'), __('Device'), __('Time')],
            'rows' => $activities,
            'empty' => __('No activity yet. Changes to your account show up here.'),
        ])
    </div>
@endsection
