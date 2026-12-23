// Dimuat di <head> supaya tema tersimpan diterapkan sebelum halaman tampil.
(function () {
    var root = document.documentElement;

    function saved() {
        try { return localStorage.getItem('theme'); } catch (e) { return null; }
    }

    function current() {
        return root.dataset.theme || (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
    }

    var theme = saved();
    if (theme === 'dark' || theme === 'light') { root.dataset.theme = theme; }

    // Tema baru menyebar melingkar dari tombol, bila browser mendukung.
    function spread(button, apply) {
        if (!document.startViewTransition || matchMedia('(prefers-reduced-motion: reduce)').matches) {
            apply();
            return;
        }

        var box = button.getBoundingClientRect();
        var x = box.left + box.width / 2;
        var y = box.top + box.height / 2;
        var radius = Math.hypot(Math.max(x, innerWidth - x), Math.max(y, innerHeight - y));

        document.startViewTransition(apply).ready.then(function () {
            root.animate(
                { clipPath: ['circle(0 at ' + x + 'px ' + y + 'px)', 'circle(' + radius + 'px at ' + x + 'px ' + y + 'px)'] },
                { duration: 550, easing: 'cubic-bezier(.3,.7,.2,1)', pseudoElement: '::view-transition-new(root)' }
            );
        });
    }

    function themeButton(button) {
        // Label tombol menyebut tema yang akan dipakai.
        function label() {
            var text = current() === 'dark' ? button.dataset.toLight : button.dataset.toDark;
            button.setAttribute('aria-label', text);
            button.title = text;
        }

        label();
        button.hidden = false;
        button.addEventListener('click', function () {
            var next = current() === 'dark' ? 'light' : 'dark';

            spread(button, function () {
                root.dataset.theme = next;
                label();
            });

            try { localStorage.setItem('theme', next); } catch (e) { /* mode privat */ }
        });
    }

    function revealButton(button) {
        var input = document.getElementById(button.getAttribute('aria-controls'));
        if (!input) { return; }

        button.hidden = false;
        button.addEventListener('click', function () {
            var hidden = input.type === 'password';
            input.type = hidden ? 'text' : 'password';
            button.textContent = hidden ? button.dataset.hide : button.dataset.show;
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('[data-theme-toggle]').forEach(themeButton);
        document.querySelectorAll('[data-reveal]').forEach(revealButton);
    });
})();
