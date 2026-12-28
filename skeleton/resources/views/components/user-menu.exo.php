@php $account = auth('session')->user(); @endphp
<details class="menu" data-menu>
    <summary>
        <span class="menu__avatar invert">
            @if((string) $account->avatar !== '')
                <img src="/profile/photo" alt="">
            @else
                {{ mb_strtoupper(mb_substr($account->name, 0, 1)) }}
            @endif
        </span>
        <span class="menu__name">{{ $account->name }}</span>
    </summary>
    <div class="menu__list">
        <a href="/profile">{{ __('Profile') }}</a>
        <a href="/account/security">{{ __('Security') }}</a>
        <a href="/">{{ __('View site') }}</a>
        @include('components.preferences')
        <form method="post" action="/logout">
            {!! csrf_field() !!}
            <button type="submit">{{ __('Log out') }}</button>
        </form>
    </div>
</details>
