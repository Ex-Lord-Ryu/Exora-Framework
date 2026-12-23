@extends("layouts.app")

@section("title", "Login")

@section("content")
    <h1>Login</h1>
    <form method="post" action="/login">
        {!! csrf_field() !!}
        <label>Email <input type="email" name="email" value="{{ old('email') }}" required></label>
        <label>Password <input type="password" name="password" required></label>
        <button type="submit">Login</button>
    </form>
    <p>Belum punya akun? <a href="/register">Daftar</a></p>
@endsection
