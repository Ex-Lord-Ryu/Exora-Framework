@extends('layouts.panel')

@section('title', __('Users'))

@section('content')
    <div class="panel__page">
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
            <div class="table" tabindex="0" role="region" aria-label="{{ __('Users') }}">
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
                                <td>{{ $user['name'] }}</td>
                                <td>{{ $user['email'] }}</td>
                                <td>{{ $user['role'] === 'admin' ? __('Administrator') : __('User') }}</td>
                                <td>
                                    @if((string) $user['id'] === (string) $self)
                                        <span class="muted">{{ __('You') }}</span>
                                    @else
                                        <div class="row-actions">
                                            <form method="post" action="/admin/users/{{ $user['id'] }}/role">
                                                {!! csrf_field() !!}
                                                <input type="hidden" name="role" value="{{ $user['role'] === 'admin' ? 'user' : 'admin' }}">
                                                <button type="submit" class="button button--secondary button--small">{{ $user['role'] === 'admin' ? __('Remove admin') : __('Make admin') }}</button>
                                            </form>
                                            <details>
                                                <summary>{{ __('Delete') }}</summary>
                                                <form method="post" action="/admin/users/{{ $user['id'] }}/delete">
                                                    {!! csrf_field() !!}
                                                    <button type="submit" class="button button--danger button--small">{{ __('Yes, delete it') }}</button>
                                                </form>
                                            </details>
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if($users->lastPage() > 1)
                <nav class="pager" aria-label="{{ __('Pages') }}">
                    @if($users->currentPage() > 1)
                        <a class="button button--secondary button--small" href="/admin/users?{{ http_build_query(['q' => $search, 'page' => $users->currentPage() - 1]) }}">{{ __('Previous') }}</a>
                    @endif
                    <span class="muted">{{ __('Page :page of :last', ['page' => $users->currentPage(), 'last' => $users->lastPage()]) }}</span>
                    @if($users->hasMorePages())
                        <a class="button button--secondary button--small" href="/admin/users?{{ http_build_query(['q' => $search, 'page' => $users->currentPage() + 1]) }}">{{ __('Next') }}</a>
                    @endif
                </nav>
            @endif
        @endif
    </div>
@endsection
