<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield("title", "Exora Web")</title>
</head>
<body>
<header>
    <strong>Exora Web</strong>
    @if(auth("session")->check())
        <span>{{ auth("session")->user()->name }}</span>
        <form method="post" action="/logout" style="display:inline">
            {!! csrf_field() !!}
            <button type="submit">Logout</button>
        </form>
    @endif
</header>

@if(session()->get("_errors"))
    <ul class="errors">
        @foreach(session()->get("_errors") as $field => $messages)
            @foreach($messages as $message)
                <li>{{ $message }}</li>
            @endforeach
        @endforeach
    </ul>
@endif

<main>
    @yield("content")
</main>
</body>
</html>
