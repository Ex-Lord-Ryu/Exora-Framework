@extends('layouts.panel')

@section('title', __('Profile'))

@section('content')
    <div class="panel__page">
            <h2>{{ __('Profile') }}</h2>

            <section class="section">
                <div class="section__intro">
                    <h3>{{ __('Your details') }}</h3>
                </div>
                <div class="section__body">
                <form method="post" action="/profile" enctype="multipart/form-data">
                    {!! csrf_field() !!}
                    <div class="avatar invert">
                        @if((string) $user->avatar !== '')
                            <img src="/profile/photo" alt="{{ __('Your profile photo') }}">
                        @else
                            <span aria-hidden="true">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span>
                        @endif
                    </div>
                    @include('components.field', ['name' => 'avatar', 'label' => __('Photo'), 'type' => 'file', 'required' => false, 'accept' => 'image/jpeg,image/png,image/webp', 'resize' => 1024, 'hint' => __('JPG, PNG, or WebP, :size MB at most.', ['size' => $photoMegabytes])])
                    @include('components.field', ['name' => 'name', 'label' => __('Name'), 'value' => $user->name, 'autocomplete' => 'name'])
                    @include('components.field', ['name' => 'email', 'label' => __('Email'), 'type' => 'email', 'value' => $user->email, 'autocomplete' => 'email'])
                    @include('components.field', ['name' => 'profile_password', 'label' => __('Password'), 'type' => 'password', 'required' => false, 'autocomplete' => 'current-password', 'hint' => __('Only needed when you change the email.')])
                    <button type="submit" class="button">{{ __('Save profile') }}</button>
                </form>
                </div>
            </section>
    </div>
@endsection
