{{-- One small line icon. Required: $name. --}}
@php
    $shapes = [
        'home' => '<path d="M4 11l8-7 8 7"/><path d="M6 10v10h12V10"/>',
        'user' => '<circle cx="12" cy="8" r="4"/><path d="M4 20c0-4 3.6-6 8-6s8 2 8 6"/>',
        'users' => '<circle cx="9" cy="8" r="3.5"/><path d="M3 20c0-3.5 2.7-5.5 6-5.5s6 2 6 5.5"/><path d="M16 5.5a3 3 0 0 1 0 6M18 15c2 .8 3 2.6 3 5"/>',
        'shield' => '<path d="M12 3l8 3v6c0 4.500-3.200 7.800-8 9-4.800-1.200-8-4.500-8-9V6z"/>',
        'box' => '<path d="M4 7l8-4 8 4v10l-8 4-8-4z"/><path d="M4 7l8 4 8-4M12 11v10"/>',
        'more' => '<path d="M5 12h.01M12 12h.01M19 12h.01" stroke-width="3"/>',
        'panel' => '<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M9 4v16"/>',
        'settings' => '<path d="M4 7h10M18 7h2M4 17h2M10 17h10"/><circle cx="16" cy="7" r="2"/><circle cx="8" cy="17" r="2"/>',
    ];
@endphp
<svg class="icon" viewBox="0 0 24 24" aria-hidden="true">{!! $shapes[$name] ?? $shapes['box'] !!}</svg>
