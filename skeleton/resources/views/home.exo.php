@extends('layouts.app')

@section('title', config('app.name', 'Exora'))

@section('content')
    <section class="hero grid-bg">
        <div class="container">
            <div>
                <h1>{{ __('Your application is running.') }}</h1>
                <p class="hero__lead">{{ __('Database, mail, and file storage are wired up. All that is left is your features.') }}</p>
                <div class="actions">
                    <a class="button" href="/about">{{ __('Start here') }}</a>
                    <a class="button button--secondary" href="/api/health">{{ __('Check the API') }}</a>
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
                <h3>{{ __('Three databases') }}</h3>
                <p>{{ __('SQLite, MySQL, or PostgreSQL.') }}</p>
            </div>
            <div>
                <h3>{{ __('Mail and files') }}</h3>
                <p>{{ __('Send over SMTP, store outside the public folder.') }}</p>
            </div>
            <div>
                <h3>{{ __('Light and dark') }}</h3>
                <p>{{ __('Follows the device setting, switchable any time.') }}</p>
            </div>
        </div>
    </div>
@endsection
