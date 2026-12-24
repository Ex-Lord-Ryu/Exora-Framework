<p class="muted">{{ __('Akun dan foto Anda dihapus permanen.') }}</p>
<form method="post" action="/account/delete">
    {!! csrf_field() !!}
    @include('components.field', ['name' => 'delete_password', 'label' => __('Password'), 'type' => 'password', 'autocomplete' => 'current-password'])
    <button type="submit" class="button button--danger">{{ __('Ya, hapus akun saya') }}</button>
</form>
