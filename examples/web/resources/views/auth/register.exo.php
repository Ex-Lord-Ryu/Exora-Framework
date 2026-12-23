@extends("layouts.app")

@section("title", "Register")

@section("content")
    <h1>Register</h1>
    <form method="post" action="/register">
        {!! csrf_field() !!}
        <label>Nama <input type="text" name="name" value="{{ old('name') }}" required></label>
        <label>Email <input type="email" name="email" value="{{ old('email') }}" required></label>
        <label>Password <input type="password" name="password" required></label>
        <label>Konfirmasi Password <input type="password" name="password_confirmation" required></label>
        <button type="submit">Daftar</button>
    </form>
@endsection
