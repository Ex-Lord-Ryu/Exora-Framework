<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield("title", config("app.name", "Exora"))</title>
</head>
<body>
<header>
    <strong>{{ config("app.name", "Exora") }}</strong>
    <a href="/">Home</a>
    <a href="/about">About</a>
</header>

<main>
    @yield("content")
</main>
</body>
</html>
