@if(config('app.theme_picker', true))
<div class="palette" data-palette-picker hidden role="group" aria-label="{{ __('Color theme') }}">
    @foreach(['mono' => __('Monochrome'), 'ocean' => __('Ocean'), 'forest' => __('Forest'), 'teal' => __('Teal'), 'amber' => __('Honey'), 'orange' => __('Tangerine')] as $palette => $label)
        <button type="button" data-palette-value="{{ $palette }}" aria-pressed="false" aria-label="{{ $label }}" title="{{ $label }}"><i class="swatch swatch--{{ $palette }}" aria-hidden="true"></i></button>
    @endforeach
</div>
@endif
