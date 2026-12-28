@extends('layouts.app')

@section('title', __('About'))

@section('content')
    <div class="container page about">
        <h1>{{ __('About Exora') }}</h1>
        <p class="about__lead">{{ __('Exora is a lightweight PHP framework with a little JavaScript. It feels like Laravel, runs without a build step, and can work with AI tools.') }}</p>
        <p class="muted">{{ __('Your application is running on Exora :version.', ['version' => \Exora\Core\Application::VERSION]) }}</p>

        <h2>{{ __('What is inside') }}</h2>
        <div class="features">
            @foreach([
                [__('Web and API'), __('Routing, views, validation, and API resources.')],
                [__('Database'), __('Query builder, models, and migrations for SQLite, MySQL, and PostgreSQL.')],
                [__('Accounts'), __('Log in and register, two-factor codes, Google and GitHub, and an admin panel.')],
                [__('Background work'), __('Queues, scheduled tasks, mail, and file storage.')],
                [__('Documents and images'), __('Read and write Excel, make PDFs, and resize pictures.')],
                [__('Command line'), __('Generators for pages and code, plus optional AI help.')],
            ] as [$title, $text])
                <div>
                    <h3>{{ $title }}</h3>
                    <p>{{ $text }}</p>
                </div>
            @endforeach
        </div>

        <h2>{{ __('Start a new project') }}</h2>
        <pre class="about__code"><code>composer global require exora/installer
exora new my-app</code></pre>

        <h2>{{ __('Source code on GitHub') }}</h2>
        <p>{{ __('Exora is open source under the MIT license. Read the code, report a problem, or suggest an idea.') }}</p>
        <div class="actions">
            <a class="button" href="https://github.com/Ex-Lord-Ryu/Exora-Framework" target="_blank" rel="noopener">{{ __('Framework') }}</a>
            <a class="button button--secondary" href="https://github.com/Ex-Lord-Ryu/Exora-Skeleton" target="_blank" rel="noopener">{{ __('Project template') }}</a>
            <a class="button button--secondary" href="https://github.com/Ex-Lord-Ryu/Exora-Installer" target="_blank" rel="noopener">{{ __('Installer') }}</a>
            <a class="button button--secondary" href="https://github.com/Ex-Lord-Ryu/Exora-Framework/issues" target="_blank" rel="noopener">{{ __('Report a problem') }}</a>
        </div>

        <h2>{{ __('In this project') }}</h2>
        <p>{{ __('Edit the home page in resources/views/home.exo.php. Project documentation is in docs/README.md.') }}</p>
        <p>{{ __('List every route with') }} <code>php exora route:list</code></p>
    </div>
@endsection
