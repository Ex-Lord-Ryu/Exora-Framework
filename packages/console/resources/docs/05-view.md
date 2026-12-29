# View

Template berada di `resources/views/*.exo.php` (atau `.php`). Dirender lewat `view('home', ['name' => 'Exora'])`; controller boleh mengembalikan `View` langsung.

## Sintaks

```html
<h1>{{ $title }}</h1>          {{-- escape otomatis --}}
<div>{!! $html !!}</div>       {{-- raw, hanya untuk konten tepercaya --}}
<p>{{ $name ?? 'Tamu' }}</p>

@if($age >= 18) dewasa @elseif($age >= 13) remaja @else anak @endif
@foreach($items as $item) {{ $item->name }} @endforeach
@forelse($items as $item) {{ $item }} @empty kosong @endforelse

@php $x = 1 + 2; @endphp
@json($data)
@verbatim {{ tidak diproses }} @endverbatim
@{{ mustache }}
@@directive
{{-- komentar --}}
```

## Layout, section, partial, component

```html
{{-- resources/views/layouts/app.exo.php --}}
<html><head><title>@yield("title", "Exora")</title></head>
<body>@yield("content") @stack("scripts")</body></html>

{{-- resources/views/home.exo.php --}}
@extends("layouts.app")
@section("title", "Home")
@section("content")
    <h1>{{ $title }}</h1>
    @include("partials.header", ["label" => "Hi"])
    @push("scripts")<script>app()</script>@endpush
@endsection
```

- `@parent` di dalam section mewarisi isi section dari layout.
- `@component("card")...@endcomponent` menyediakan `$slot` (sudah berupa HTML aman).
- `@method("PUT")` mencetak `<input type="hidden" name="_method" value="PUT">`.

## Error validasi

Setiap view punya `$errors` (error dari request sebelumnya; kosong bila tidak ada). Di dalam `@error` tersedia `$message`:

```blade
<input type="email" name="email" value="{{ old('email') }}">
@error('email')
    <p role="alert">{{ $message }}</p>
@enderror
```

Nilai password tidak ikut disimpan untuk `old()`.

## Terjemahan

`__('Simpan perubahan')` mencari baris itu di `lang/{APP_LOCALE}.php` (array `'teks asli' => 'terjemahan'`). Kalau tidak ada, teks aslinya yang dipakai, jadi bahasa utama tidak perlu file. Placeholder: `__('Halo :name', ['name' => $user->name])`.

## Halaman error

Buat `resources/views/errors/{status}.exo.php` (mis. `404`) untuk mengganti halaman error bawaan; variabel `$status` tersedia. Saat `APP_DEBUG=true`, error 500 tetap menampilkan jejak errornya.

## Helper

- `e($value)` — escape HTML (`Htmlable` / `html()` tidak di-escape ulang).
- `html('<b>ok</b>')` — tandai string sebagai HTML aman.
- `view('name', $data)`, `view()` — factory.
- `php exora view:clear` menghapus cache kompilasi.

## Atribut form, @once, dan komponen sebagai tag

```
<option value="new" @selected($car->state === 'new')>
<input type="checkbox" @checked($car->active) @disabled($locked)>   {{-- juga @readonly, @required --}}

@once
    <script src="/js/chart.js"></script>
@endonce

<x-alert type="success" :message="$message" />
```

Saat `APP_DEBUG=true`, `@kata` yang mirip direktif tetapi tidak dikenal
(misalnya `@forech`) dicatat sebagai peringatan di log ketika view dikompilasi.
Tulis `@@kata` bila memang ingin tampil apa adanya.

`<x-alert />` memanggil `resources/views/components/alert.exo.php`. Atribut biasa
dikirim sebagai teks, yang berawalan `:` sebagai ekspresi PHP.
