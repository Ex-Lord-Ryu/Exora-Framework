@php $languages = ['en' => 'English', 'id' => 'Bahasa Indonesia']; @endphp
@foreach(\Exora\Core\Support\Locale::available() as $code)
    @if($code !== config('app.locale'))
        <a class="language" href="/locale/{{ $code }}" hreflang="{{ $code }}" rel="nofollow"
            title="{{ __('Language') }}">{{ $languages[$code] ?? strtoupper($code) }}</a>
    @endif
@endforeach
