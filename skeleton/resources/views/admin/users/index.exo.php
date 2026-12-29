@extends('layouts.panel')

@section('title', __('Users'))

@section('content')
    <div>
        <h2>{{ __('Users') }}</h2>

        <form class="search" method="get" action="/admin/users" role="search">
            <div class="field__control">
                <input type="search" name="q" value="{{ $search }}" placeholder="{{ __('Search') }}" aria-label="{{ __('Search') }}">
            </div>
            <button type="submit" class="button button--secondary">{{ __('Search') }}</button>
        </form>

        @if($users->total() === 0)
            <p class="empty">{{ __('Nothing found.') }}</p>
        @else
            <div class="table table--people" tabindex="0" role="region" aria-label="{{ __('Users') }}">
                <table>
                    <thead>
                        <tr>
                            <th scope="col">{{ __('Name') }}</th>
                            <th scope="col">{{ __('Email') }}</th>
                            <th scope="col">{{ __('Role') }}</th>
                            <th scope="col">{{ __('Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($users as $user)
                            <tr>
                                <td><span class="person__avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($user['name'], 0, 1)) }}</span>{{ $user['name'] }}</td>
                                <td>{{ $user['email'] }}</td>
                                <td><span class="chip">{{ $user['role'] === 'admin' ? __('Administrator') : ($user['role'] === 'user' ? __('User') : ucfirst($user['role'])) }}</span></td>
                                <td>
                                    @if((string) $user['id'] === (string) $self)
                                        <span class="muted">{{ __('You') }}</span>
                                    @else
                                        <button type="button" class="icon-button row-menu__open" popovertarget="user-{{ $user['id'] }}" aria-label="{{ __('Actions for :name', ['name' => $user['name']]) }}">@include('components.icon', ['name' => 'more'])</button>
                                        <div class="row-menu row-actions" id="user-{{ $user['id'] }}" popover>
                                            <p class="row-menu__title">{{ $user['name'] }}</p>
                                            <form method="post" action="/admin/users/{{ $user['id'] }}/role">
                                                {!! csrf_field() !!}
                                                @if(count($roles) > 2)
                                                    <label class="field__control">
                                                        <select name="role" aria-label="{{ __('Role') }}">
                                                            @foreach($roles as $role)
                                                                <option value="{{ $role }}" @selected($role === $user['role'])>{{ $role === 'admin' ? __('Administrator') : ($role === 'user' ? __('User') : ucfirst($role)) }}</option>
                                                            @endforeach
                                                        </select>
                                                    </label>
                                                    <button type="submit" class="button button--secondary button--small">{{ __('Save') }}</button>
                                                @else
                                                    <input type="hidden" name="role" value="{{ $user['role'] === 'admin' ? 'user' : 'admin' }}">
                                                    <button type="submit" class="button button--secondary button--small">{{ $user['role'] === 'admin' ? __('Remove admin') : __('Make admin') }}</button>
                                                @endif
                                            </form>
                                            <button type="button" class="button button--secondary button--small button--ask" popovertarget="delete-{{ $user['id'] }}">{{ __('Delete') }}</button>
                                        </div>
                                        <div class="confirm" id="delete-{{ $user['id'] }}" popover role="dialog" aria-labelledby="delete-{{ $user['id'] }}-title">
                                            <h3 id="delete-{{ $user['id'] }}-title">{{ __('Delete :name?', ['name' => $user['name']]) }}</h3>
                                            <p class="muted">{{ __('This cannot be undone.') }}</p>
                                            <form method="post" action="/admin/users/{{ $user['id'] }}/delete">
                                                {!! csrf_field() !!}
                                                <button type="submit" class="button button--danger">{{ __('Yes, delete it') }}</button>
                                            </form>
                                            <button type="button" class="button button--secondary" popovertarget="delete-{{ $user['id'] }}" popovertargetaction="hide">{{ __('Cancel') }}</button>
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {!! $users->links() !!}
        @endif
    </div>
@endsection
