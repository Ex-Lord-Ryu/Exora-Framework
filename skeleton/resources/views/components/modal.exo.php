{{--
    Dialog. Required: $id, $title, $body (name of the view inside).
    Optional: $failed, true to reopen it straight away.
    Open it with a button carrying data-modal-open="id". Without JavaScript
    its content shows directly on the page.
--}}
<dialog class="modal" id="{{ $id }}" open aria-labelledby="{{ $id }}-title" @if($failed ?? false) data-modal-show @endif>
    <h3 id="{{ $id }}-title">{{ $title }}</h3>
    @include($body)
    <button type="button" class="button button--secondary modal__close" data-modal-close hidden>{{ __('Cancel') }}</button>
</dialog>
