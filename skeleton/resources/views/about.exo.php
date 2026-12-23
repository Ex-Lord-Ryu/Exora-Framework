@extends('layouts.app')

@section('title', __('Tentang'))

@section('content')
    <div class="container page">
        <h1>{{ __('Tentang') }}</h1>
        <p class="muted">{{ __('Aplikasi Anda sudah berjalan di Exora :version.', ['version' => \Exora\Core\Application::VERSION]) }}</p>
        <p>{{ __('Ubah beranda di resources/views/home.exo.php. Dokumentasi proyek ada di docs/README.md.') }}</p>
        <p>{{ __('Lihat semua route dengan perintah') }} <code>php exora route:list</code></p>
    </div>
@endsection
