@extends('layouts.app')

@section('title', __('Keamanan'))

@section('content')
    <div class="container page">
        <div class="settings">
            @include('components.account-tabs')
            @php $status = session('status'); @endphp
            @if($status)
                @include('components.alert', ['message' => $status])
            @endif

            <section class="card">
                <h3>{{ __('Ganti password') }}</h3>
                <form method="post" action="/account/password">
                    {!! csrf_field() !!}
                    @include('components.field', ['name' => 'current_password', 'label' => __('Password sekarang'), 'type' => 'password', 'autocomplete' => 'current-password'])
                    @include('components.field', ['name' => 'password', 'label' => __('Password baru'), 'type' => 'password', 'autocomplete' => 'new-password', 'hint' => __('Minimal 8 karakter.')])
                    @include('components.field', ['name' => 'password_confirmation', 'label' => __('Ulangi password'), 'type' => 'password', 'autocomplete' => 'new-password'])
                    <button type="submit" class="button">{{ __('Simpan password') }}</button>
                </form>
            </section>

            <section class="card">
                <h3>{{ __('Keluar dari perangkat lain') }}</h3>
                <p class="muted">{{ __('Perangkat ini tetap masuk. Yang lain harus masuk lagi.') }}</p>
                <form method="post" action="/account/logout-others">
                    {!! csrf_field() !!}
                    @include('components.field', ['name' => 'logout_password', 'label' => __('Password'), 'type' => 'password', 'autocomplete' => 'current-password'])
                    <button type="submit" class="button button--secondary">{{ __('Keluarkan perangkat lain') }}</button>
                </form>
            </section>

            <section class="card card--danger">
                <h3>{{ __('Hapus akun') }}</h3>
                <p class="muted">{{ __('Akun dan foto Anda dihapus permanen.') }}</p>
                <form method="post" action="/account/delete">
                    {!! csrf_field() !!}
                    @include('components.field', ['name' => 'delete_password', 'label' => __('Password'), 'type' => 'password', 'autocomplete' => 'current-password'])
                    <button type="submit" class="button button--danger">{{ __('Hapus akun saya') }}</button>
                </form>
            </section>
        </div>
    </div>
@endsection
