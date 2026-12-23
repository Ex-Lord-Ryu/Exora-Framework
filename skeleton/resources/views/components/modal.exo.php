{{--
    Dialog. Wajib: $id, $title, $body (nama view isinya).
    Opsional: $failed, true untuk langsung membukanya lagi.
    Buka dengan tombol ber-atribut data-modal-open="id". Tanpa JavaScript
    isinya tampil langsung di halaman.
--}}
<dialog class="modal" id="{{ $id }}" open aria-labelledby="{{ $id }}-title" @if($failed ?? false) data-modal-show @endif>
    <h3 id="{{ $id }}-title">{{ $title }}</h3>
    @include($body)
    <button type="button" class="button button--secondary modal__close" data-modal-close hidden>{{ __('Batal') }}</button>
</dialog>
