{{--
    Satu kolom formulir: label, input, dan pesan error.
    Wajib: $name, $label. Opsional: $type, $value, $hint, $autocomplete, $required.
--}}
@php
    $fieldType = $type ?? 'text';
    // Password tidak pernah diisi ulang.
    $fieldValue = $fieldType === 'password' ? '' : old($name, $value ?? '');
    $describedBy = trim((empty($hint) ? '' : $name . '-hint ') . ($errors->has($name) ? $name . '-error' : ''));
@endphp
<div class="field">
    <label for="{{ $name }}">{{ $label }}</label>
    <input id="{{ $name }}" name="{{ $name }}" type="{{ $fieldType }}" value="{{ $fieldValue }}"
        @if(!empty($autocomplete)) autocomplete="{{ $autocomplete }}" @endif
        @if($required ?? true) required @endif
        @if($errors->has($name)) aria-invalid="true" @endif
        @if($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif>
    @if(!empty($hint))
        <p class="field__hint" id="{{ $name }}-hint">{{ $hint }}</p>
    @endif
    @error($name)
        <p class="field__error" id="{{ $name }}-error">{{ $message }}</p>
    @enderror
</div>
