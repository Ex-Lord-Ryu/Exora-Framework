@extends("layouts.app")

@section("title", "Produk")

@section("content")
    <h1>Produk Saya</h1>
    <p><a href="/products/create">+ Tambah produk</a></p>

    @if(count($products) === 0)
        <p>Belum ada produk.</p>
    @else
        <table>
            <thead>
            <tr><th>Nama</th><th>Harga</th><th>Aksi</th></tr>
            </thead>
            <tbody>
            @foreach($products as $product)
                <tr>
                    <td>{{ $product->name }}</td>
                    <td>{{ number_format($product->price, 2, ',', '.') }}</td>
                    <td>
                        <a href="/products/{{ $product->id }}/edit">Edit</a>
                        <form method="post" action="/products/{{ $product->id }}" style="display:inline">
                            {!! csrf_field() !!}
                            @method("DELETE")
                            <button type="submit">Hapus</button>
                        </form>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif
@endsection
