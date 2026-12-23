@php $current = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) === $href; @endphp
<a href="{{ $href }}" @if($current) aria-current="page" @endif>{{ $label }}</a>
