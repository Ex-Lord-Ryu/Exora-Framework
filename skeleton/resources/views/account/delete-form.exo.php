<p class="muted">{{ __('Your account and photo are deleted for good.') }}</p>
<form method="post" action="/account/delete">
    {!! csrf_field() !!}
    @include('components.field', ['name' => 'delete_password', 'label' => __('Password'), 'type' => 'password', 'autocomplete' => 'current-password'])
    <button type="submit" class="button button--danger">{{ __('Yes, delete my account') }}</button>
</form>
