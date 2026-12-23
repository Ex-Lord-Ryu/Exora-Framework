@extends('layouts.panel')

@section('title', __('Profil'))

@section('content')
    <div class="panel__page">
        <div class="settings">
            <h2>{{ __('Profil') }}</h2>

            <section class="card">
                <h3>{{ __('Data diri') }}</h3>
                <form method="post" action="/profile" enctype="multipart/form-data">
                    {!! csrf_field() !!}
                    <div class="avatar invert">
                        @if((string) $user->avatar !== '')
                            <img src="/profile/photo" alt="{{ __('Foto profil Anda') }}">
                        @else
                            <span aria-hidden="true">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span>
                        @endif
                    </div>
                    @include('components.field', ['name' => 'avatar', 'label' => __('Foto'), 'type' => 'file', 'required' => false, 'accept' => 'image/jpeg,image/png,image/webp', 'hint' => __('JPG, PNG, atau WebP, paling besar 2 MB.')])
                    @include('components.field', ['name' => 'name', 'label' => __('Nama'), 'value' => $user->name, 'autocomplete' => 'name'])
                    @include('components.field', ['name' => 'email', 'label' => __('Email'), 'type' => 'email', 'value' => $user->email, 'autocomplete' => 'email'])
                    @include('components.field', ['name' => 'profile_password', 'label' => __('Password'), 'type' => 'password', 'required' => false, 'autocomplete' => 'current-password', 'hint' => __('Hanya perlu diisi bila email diganti.')])
                    <button type="submit" class="button">{{ __('Simpan profil') }}</button>
                </form>
            </section>
        </div>
    </div>
@endsection
