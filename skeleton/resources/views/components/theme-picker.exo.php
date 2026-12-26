@if(config('app.theme_picker', true))
<details class="menu palette" data-menu data-palette-picker hidden>
    <summary class="icon-button palette__button" aria-label="{{ __('Color theme') }}" title="{{ __('Color theme') }}"><span></span></summary>
    <div class="menu__list">
        @foreach(['mono' => __('Monochrome'), 'ocean' => __('Ocean'), 'forest' => __('Forest'), 'teal' => __('Teal'), 'amber' => __('Honey'), 'orange' => __('Tangerine')] as $palette => $label)
            <button type="button" data-palette-value="{{ $palette }}" aria-pressed="false"><i class="swatch swatch--{{ $palette }}" aria-hidden="true"></i>{{ $label }}</button>
        @endforeach
    </div>
</details>
@endif
