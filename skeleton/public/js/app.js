// Tema terang/gelap. Dimuat di <head> supaya pilihan diterapkan sebelum halaman tampil.
(function () {
    var root = document.documentElement;

    function read() {
        try { return localStorage.getItem('theme'); } catch (e) { return null; }
    }

    function current() {
        return root.dataset.theme || (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
    }

    var saved = read();
    if (saved === 'dark' || saved === 'light') { root.dataset.theme = saved; }

    document.addEventListener('DOMContentLoaded', function () {
        var button = document.querySelector('[data-theme-toggle]');
        if (!button) { return; }

        // Tulisan tombol menyebut tema yang akan dipakai.
        function label() {
            button.textContent = current() === 'dark' ? button.dataset.toLight : button.dataset.toDark;
        }

        label();
        button.hidden = false;
        button.addEventListener('click', function () {
            var next = current() === 'dark' ? 'light' : 'dark';
            root.dataset.theme = next;
            label();
            try { localStorage.setItem('theme', next); } catch (e) { /* mode privat */ }
        });
    });
})();
