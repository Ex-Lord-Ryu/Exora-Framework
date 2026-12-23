@extends('layouts.app')

@section('title', config('app.name', 'Exora'))

@section('content')
    <section class="hero grid-bg">
        <div class="container">
            <div>
                <h1>{{ __('Aplikasi Anda sudah jalan.') }}</h1>
                <p class="hero__lead">{{ __('Database, email, dan penyimpanan file sudah tersambung. Tinggal tulis fitur Anda.') }}</p>
                <div class="actions">
                    <a class="button" href="/about">{{ __('Mulai dari sini') }}</a>
                    <a class="button button--secondary" href="/api/health">{{ __('Cek API') }}</a>
                </div>
            </div>
            <div class="terminal invert">
                <div class="terminal__bar">{{ __('Terminal') }}</div>
                <pre><span><i>$</i> php exora migrate</span><span><i>Migrated: create_jobs_table</i></span><span><i>$</i> php exora serve</span><span><i>Server: http://127.0.0.1:8000</i></span></pre>
            </div>
        </div>
    </section>

    <div class="container">
        <div class="features">
            <div>
                <h3>{{ __('Tiga database') }}</h3>
                <p>{{ __('SQLite, MySQL, atau PostgreSQL.') }}</p>
            </div>
            <div>
                <h3>{{ __('Email dan file') }}</h3>
                <p>{{ __('Kirim lewat SMTP, simpan di luar folder public.') }}</p>
            </div>
            <div>
                <h3>{{ __('Terang dan gelap') }}</h3>
                <p>{{ __('Ikut pengaturan perangkat, bisa diganti kapan saja.') }}</p>
            </div>
        </div>
    </div>
@endsection
