{{-- The one settings button of pages without a user menu. --}}
<details class="menu" data-menu>
    <summary class="icon-button" aria-label="{{ __('Settings') }}" title="{{ __('Settings') }}">@include('components.icon', ['name' => 'settings'])</summary>
    <div class="menu__list">@include('components.preferences')</div>
</details>
