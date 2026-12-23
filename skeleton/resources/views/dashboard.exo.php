@extends('layouts.panel')

@section('title', __('Dasbor'))

@section('content')
    <div class="panel__page">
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

        <h3 class="section-title">{{ __('Aktivitas terakhir') }}</h3>
        @include('components.table', [
            'caption' => __('Aktivitas terakhir'),
            'headings' => [__('Kejadian'), __('Perangkat'), __('Waktu')],
            'rows' => $activities,
            'empty' => __('Belum ada aktivitas. Perubahan pada akun Anda akan muncul di sini.'),
        ])
    </div>
@endsection
