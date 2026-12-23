@extends("layouts.app")

@section("title", "Edit Produk")

@section("content")
    <h1>Edit Produk</h1>
    <form method="post" action="/products/{{ $product->id }}">
        {!! csrf_field() !!}
        @method("PUT")
        <label>Nama <input type="text" name="name" value="{{ old('name', $product->name) }}" required></label>
        <label>Harga <input type="number" step="0.01" name="price" value="{{ old('price', $product->price) }}" required></label>
        <label>Deskripsi <textarea name="description">{{ old('description', $product->description) }}</textarea></label>
        <button type="submit">Simpan</button>
    </form>
@endsection
