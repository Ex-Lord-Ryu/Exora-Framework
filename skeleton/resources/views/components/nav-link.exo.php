@php $current = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) === $href; @endphp
<a href="{{ $href }}" @if($current) aria-current="page" @endif @if($tab ?? false) class="in-tabbar" @endif @if(isset($icon)) title="{{ $label }}" @endif>@if(isset($icon))@include('components.icon', ['name' => $icon])<span class="nav__label">{{ $label }}</span>@else{{ $label }}@endif</a>
