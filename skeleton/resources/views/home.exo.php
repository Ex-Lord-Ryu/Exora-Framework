@extends('layouts.app')

@section('title', config('app.name', 'Exora'))

@section('content')
    <h1>{{ __('Selamat datang di :name', ['name' => $name]) }}</h1>
    <p>{{ __('Aplikasi Anda sudah berjalan di Exora :version.', ['version' => $version]) }}</p>

    <h2>{{ __('Langkah berikutnya') }}</h2>
    <ol class="steps">
        <li>{{ __('Buat tabel database.') }}<pre><code>php exora migrate</code></pre></li>
        <li>{{ __('Ubah halaman ini di resources/views/home.exo.php.') }}</li>
        <li>{{ __('Lihat semua route.') }}<pre><code>php exora route:list</code></pre></li>
    </ol>
@endsection
