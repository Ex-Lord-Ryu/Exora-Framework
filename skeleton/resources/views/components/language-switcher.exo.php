@foreach(\Exora\Core\Support\Locale::available() as $code)
    @if($code !== config('app.locale'))
        <a class="language" href="/locale/{{ $code }}" hreflang="{{ $code }}" rel="nofollow"
            aria-label="{{ __('Language') }}: {{ strtoupper($code) }}">{{ strtoupper($code) }}</a>
    @endif
@endforeach
