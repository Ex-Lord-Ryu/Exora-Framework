{{--
    One form field: label, input, and error message.
    Required: $name, $label. Optional: $type, $value, $hint, $autocomplete, $required, $accept,
    $resize (shrink a picture to this many pixels before it is sent).
--}}
@php
    $fieldType = $type ?? 'text';
    // Passwords and files are never refilled.
    $fieldValue = in_array($fieldType, ['password', 'file'], true) ? '' : old($name, $value ?? '');
    $describedBy = trim((empty($hint) ? '' : $name . '-hint ') . ($errors->has($name) ? $name . '-error' : ''));
@endphp
<div class="field @if($errors->has($name)) field--invalid @endif">
    <label for="{{ $name }}">{{ $label }}</label>
    <div class="field__control">
        <input id="{{ $name }}" name="{{ $name }}" type="{{ $fieldType }}" value="{{ $fieldValue }}"
            @if(!empty($autocomplete)) autocomplete="{{ $autocomplete }}" @endif
            @if($required ?? true) required @endif
            @if(!empty($accept)) accept="{{ $accept }}" @endif
            @if(!empty($resize)) data-resize="{{ $resize }}" @endif
            @if($errors->has($name)) aria-invalid="true" @endif
            @if($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif>
        @if($fieldType === 'password')
            <button type="button" class="field__reveal" data-reveal aria-controls="{{ $name }}" hidden
                data-show="{{ __('Show') }}" data-hide="{{ __('Hide') }}">{{ __('Show') }}</button>
        @endif
    </div>
    @if(!empty($hint))
        <p class="field__hint" id="{{ $name }}-hint">{{ $hint }}</p>
    @endif
    @error($name)
        <p class="field__error" id="{{ $name }}-error">{{ $message }}</p>
    @enderror
</div>
