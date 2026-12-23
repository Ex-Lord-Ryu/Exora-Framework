@extends("layouts.app")

@section("title", "Tambah Produk")

@section("content")
    <h1>Tambah Produk</h1>
    <form method="post" action="/products">
        {!! csrf_field() !!}
        <label>Nama <input type="text" name="name" value="{{ old('name') }}" required></label>
        <label>Harga <input type="number" step="0.01" name="price" value="{{ old('price') }}" required></label>
        <label>Deskripsi <textarea name="description">{{ old('description') }}</textarea></label>
        <button type="submit">Simpan</button>
    </form>
@endsection
