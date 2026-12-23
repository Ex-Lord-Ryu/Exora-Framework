<nav class="tabs" aria-label="{{ __('Pengaturan akun') }}">
    @include('components.nav-link', ['href' => '/profile', 'label' => __('Profil')])
    @include('components.nav-link', ['href' => '/account/security', 'label' => __('Keamanan')])
</nav>
