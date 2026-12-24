// Dimuat di <head> supaya tema tersimpan diterapkan sebelum halaman tampil.
(function () {
    var root = document.documentElement;

    function saved() {
        try { return localStorage.getItem('theme'); } catch (e) { return null; }
    }

    function current() {
        return root.dataset.theme || (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
    }

    // Menandai bahwa JavaScript jalan, untuk menu samping dan dialog.
    root.classList.add('js');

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

    // Laci menu samping di layar sempit.
    function sideMenu(open) {
        var panel = open.closest('.panel');
        var side = document.getElementById(open.getAttribute('aria-controls'));
        var body = panel.querySelector('.panel__body');

        function toggle(shown) {
            panel.classList.toggle('side-open', shown);
            open.setAttribute('aria-expanded', String(shown));
            body.inert = shown;
            (shown ? side.querySelector('nav a') : open).focus();
        }

        open.hidden = false;
        open.addEventListener('click', function () { toggle(true); });
        panel.querySelectorAll('[data-side-close]').forEach(function (close) {
            close.hidden = false;
            close.addEventListener('click', function () { toggle(false); });
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && panel.classList.contains('side-open')) { toggle(false); }
        });
        // Jendela dilebarkan saat laci terbuka: halaman tidak boleh tetap terkunci.
        matchMedia('(min-width: 821px)').addEventListener('change', function (query) {
            if (query.matches) {
                panel.classList.remove('side-open');
                open.setAttribute('aria-expanded', 'false');
                body.inert = false;
            }
        });
    }

    // Menu user tertutup saat klik di luar atau menekan Escape.
    function popup(menu) {
        document.addEventListener('click', function (event) {
            if (!menu.contains(event.target)) { menu.open = false; }
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && menu.open) {
                menu.open = false;
                menu.querySelector('summary').focus();
            }
        });
    }

    function modal(dialog) {
        if (!dialog.showModal) {
            dialog.classList.remove('modal');
            return;
        }

        dialog.removeAttribute('open');
        document.querySelectorAll('[data-modal-open="' + dialog.id + '"]').forEach(function (button) {
            button.hidden = false;
            button.addEventListener('click', function () { dialog.showModal(); });
        });
        dialog.querySelectorAll('[data-modal-close]').forEach(function (button) {
            button.hidden = false;
            button.addEventListener('click', function () { dialog.close(); });
        });

        if (dialog.hasAttribute('data-modal-show')) { dialog.showModal(); }
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('[data-side-open]').forEach(sideMenu);
        document.querySelectorAll('[data-menu]').forEach(popup);
        document.querySelectorAll('dialog.modal').forEach(modal);
        document.querySelectorAll('[data-theme-toggle]').forEach(themeButton);
        document.querySelectorAll('[data-reveal]').forEach(revealButton);
    });
})();
