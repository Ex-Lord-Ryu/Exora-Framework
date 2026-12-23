@extends("layouts.app")

@section("title", "Home")

@section("content")
    <h1>Selamat datang di {{ $name }}</h1>
    <p>Exora versi {{ $version }} berjalan.</p>
    <p>Coba <code>GET /api/health</code> atau perintah <code>php exora list</code>.</p>
@endsection
