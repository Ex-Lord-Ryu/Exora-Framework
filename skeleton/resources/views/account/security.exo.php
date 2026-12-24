@extends('layouts.panel')

@section('title', __('Security'))

@section('content')
    <div class="panel__page">
        <div class="settings">
            <h2>{{ __('Security') }}</h2>

            <section class="card">
                <h3>{{ __('Change password') }}</h3>
                <form method="post" action="/account/password">
                    {!! csrf_field() !!}
                    @include('components.field', ['name' => 'current_password', 'label' => __('Current password'), 'type' => 'password', 'autocomplete' => 'current-password'])
                    @include('components.field', ['name' => 'password', 'label' => __('New password'), 'type' => 'password', 'autocomplete' => 'new-password', 'hint' => __('At least 8 characters.')])
                    @include('components.field', ['name' => 'password_confirmation', 'label' => __('Repeat password'), 'type' => 'password', 'autocomplete' => 'new-password'])
                    <button type="submit" class="button">{{ __('Save password') }}</button>
                </form>
            </section>

            <section class="card">
                <h3>{{ __('Sign out of other devices') }}</h3>
                <p class="muted">{{ __('This device stays signed in. The others have to log in again.') }}</p>
                <form method="post" action="/account/logout-others">
                    {!! csrf_field() !!}
                    @include('components.field', ['name' => 'logout_password', 'label' => __('Password'), 'type' => 'password', 'autocomplete' => 'current-password'])
                    <button type="submit" class="button button--secondary">{{ __('Sign out other devices') }}</button>
                </form>
            </section>

            <section class="card card--danger">
                <h3>{{ __('Delete account') }}</h3>
                <p class="muted">{{ __('You will be asked for your password before the account is deleted.') }}</p>
                <button type="button" class="button button--danger" data-modal-open="hapus-akun" hidden>{{ __('Delete my account') }}</button>
                @include('components.modal', ['id' => 'hapus-akun', 'title' => __('Delete account?'), 'body' => 'account.delete-form', 'failed' => $errors->has('delete_password')])
            </section>
        </div>
    </div>
@endsection
