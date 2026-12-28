@extends('layouts.panel')

@section('title', __('Security'))

@section('content')
    <div class="panel__page">
            <h2>{{ __('Security') }}</h2>

        <section class="section">
            <div class="section__intro">
                <h3>{{ __('Change password') }}</h3>
            </div>
            <div class="section__body">
                <form method="post" action="/account/password">
                    {!! csrf_field() !!}
                    @include('components.field', ['name' => 'current_password', 'label' => __('Current password'), 'type' => 'password', 'autocomplete' => 'current-password'])
                    @include('components.field', ['name' => 'password', 'label' => __('New password'), 'type' => 'password', 'autocomplete' => 'new-password', 'hint' => __('At least 8 characters.')])
                    @include('components.field', ['name' => 'password_confirmation', 'label' => __('Repeat password'), 'type' => 'password', 'autocomplete' => 'new-password'])
                    <button type="submit" class="button">{{ __('Save password') }}</button>
                </form>
            </div>
        </section>

        <section class="section">
            <div class="section__intro">
                <h3>{{ __('Sign out of other devices') }}</h3>
                <p>{{ __('This device stays signed in. The others have to log in again.') }}</p>
            </div>
            <div class="section__body">
                <form method="post" action="/account/logout-others">
                    {!! csrf_field() !!}
                    @include('components.field', ['name' => 'logout_password', 'label' => __('Password'), 'type' => 'password', 'autocomplete' => 'current-password'])
                    <button type="submit" class="button button--secondary">{{ __('Sign out other devices') }}</button>
                </form>
            </div>
        </section>

            @if($services !== [])
        <section class="section">
            <div class="section__intro">
                <h3>{{ __('Connected accounts') }}</h3>
                <p>{{ __('Signed up with Google or GitHub? To get a password, log out and use "Forgot your password?".') }}</p>
            </div>
            <div class="section__body">
                    @php $unconnected = array_diff_key($services, array_flip($connected)); @endphp
                    @php $linked = array_intersect_key($services, array_flip($connected)); @endphp
                    @if($linked !== [])
                        <form method="post" action="/account/social/{{ array_key_first($linked) }}/disconnect">
                            {!! csrf_field() !!}
                            @foreach($linked as $name => $label)
                                <p>{{ __(':service is connected.', ['service' => $label]) }}</p>
                            @endforeach
                            @include('components.field', ['name' => 'disconnect_password', 'label' => __('Password'), 'type' => 'password', 'autocomplete' => 'current-password'])
                            <div class="buttons">
                                @foreach($linked as $name => $label)
                                    <button type="submit" class="button button--secondary" formaction="/account/social/{{ $name }}/disconnect">{{ __('Disconnect :service', ['service' => $label]) }}</button>
                                @endforeach
                            </div>
                        </form>
                    @endif
                    {{-- One password, then the button of the service to add. --}}
                    @if($unconnected !== [])
                        <form method="post" action="/account/social/{{ array_key_first($unconnected) }}">
                            {!! csrf_field() !!}
                            @include('components.field', ['name' => 'connect_password', 'label' => __('Password'), 'type' => 'password', 'autocomplete' => 'current-password'])
                            <div class="buttons">
                                @foreach($unconnected as $name => $label)
                                    <button type="submit" class="button button--secondary" formaction="/account/social/{{ $name }}">{{ __('Connect :service', ['service' => $label]) }}</button>
                                @endforeach
                            </div>
                        </form>
                    @endif
            </div>
        </section>
            @endif

            @if($showTwoFactor)
        <section class="section">
            <div class="section__intro">
                <h3>{{ __('Two-factor authentication') }}</h3>
            </div>
            <div class="section__body">
                    @if($backupCodes !== [])
                        <p><strong>{{ __('Save these backup codes now. They are shown only once, and each works once.') }}</strong></p>
                        <ul class="codes">
                            @foreach($backupCodes as $backupCode)
                                <li><code>{{ $backupCode }}</code></li>
                            @endforeach
                        </ul>
                    @endif
                    @if($twoFactor)
                        <p class="muted">{{ __('On. Logging in asks for a code from your app.') }}</p>
                        <form method="post" action="/account/two-factor/codes">
                            {!! csrf_field() !!}
                            @include('components.field', ['name' => 'codes_password', 'label' => __('Password'), 'type' => 'password', 'autocomplete' => 'current-password'])
                            <button type="submit" class="button button--secondary">{{ __('Make new backup codes') }}</button>
                        </form>
                        <form method="post" action="/account/two-factor/disable">
                            {!! csrf_field() !!}
                            @include('components.field', ['name' => 'disable_password', 'label' => __('Password'), 'type' => 'password', 'autocomplete' => 'current-password'])
                            <button type="submit" class="button button--danger">{{ __('Turn off') }}</button>
                        </form>
                    @else
                        <p class="muted">{{ __('Ask for a code from your phone at login, so a stolen password is not enough. Other devices will be signed out.') }}</p>
                        <form method="post" action="/account/two-factor">
                            {!! csrf_field() !!}
                            @include('components.field', ['name' => 'two_factor_password', 'label' => __('Password'), 'type' => 'password', 'autocomplete' => 'current-password'])
                            <button type="submit" class="button">{{ __('Set up') }}</button>
                        </form>
                    @endif
            </div>
        </section>
            @endif

        <section class="section">
            <div class="section__intro">
                <h3>{{ __('Delete account') }}</h3>
                <p>{{ __('You will be asked for your password before the account is deleted.') }}</p>
            </div>
            <div class="section__body">
                <button type="button" class="button button--danger" data-modal-open="hapus-akun" hidden>{{ __('Delete my account') }}</button>
                @include('components.modal', ['id' => 'hapus-akun', 'title' => __('Delete account?'), 'body' => 'account.delete-form', 'failed' => $errors->has('delete_password')])
            </div>
        </section>
    </div>
@endsection
