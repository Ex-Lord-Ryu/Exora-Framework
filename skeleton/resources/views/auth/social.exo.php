@php $services = app(\Exora\Auth\OAuth\SocialLogin::class)->enabled(); @endphp
@if($services !== [])
    <div class="social">
        @foreach($services as $name => $label)
            <a class="button button--secondary button--block" href="/auth/{{ $name }}" rel="nofollow">{{ __('Continue with :service', ['service' => $label]) }}</a>
        @endforeach
    </div>
@endif
