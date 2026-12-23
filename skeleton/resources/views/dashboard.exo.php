@extends('layouts.app')

@section('title', __('Dasbor'))

@section('content')
    <div class="container page">
        <h2>{{ __('Halo, :name', ['name' => $user->name]) }}</h2>
        <p class="muted">{{ __('Anda masuk sebagai :email.', ['email' => $user->email]) }}</p>

        <div class="stats">
            <a class="stat invert grid-bg" href="/profile">
                <span class="muted">{{ __('Profil') }}</span>
                <strong>{{ $hasPhoto ? __('Lengkap') : __('Belum lengkap') }}</strong>
                <span class="muted">{{ $hasPhoto ? __('Ubah nama, email, atau foto.') : __('Tambahkan foto untuk melengkapi.') }}</span>
            </a>
            <a class="stat" href="/account/security">
                <span class="muted">{{ __('Keamanan') }}</span>
                <strong>{{ __('Password') }}</strong>
                <span class="muted">{{ __('Ganti password atau keluarkan perangkat lain.') }}</span>
            </a>
            <div class="stat">
                <span class="muted">{{ __('Anggota sejak') }}</span>
                <strong>{{ $joined }}</strong>
            </div>
        </div>
    </div>
@endsection
