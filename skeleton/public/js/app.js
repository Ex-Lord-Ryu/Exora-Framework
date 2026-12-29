// Loaded in <head> so a saved theme applies before the page paints.
(function () {
    var root = document.documentElement;

    function saved(key) {
        try { return localStorage.getItem(key); } catch (e) { return null; }
    }

    function current() {
        return root.dataset.theme || (matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
    }

    // Marks that JavaScript runs, for the side menu and dialogs.
    root.classList.add('js');

    var theme = saved('theme');
    if (theme === 'dark' || theme === 'light') { root.dataset.theme = theme; }

    // A side menu narrowed earlier stays narrow.
    if (saved('side') === 'mini') { root.classList.add('side-mini'); }

    // The visitor's colour theme, unless the application fixes it.
    var fallback = root.dataset.palette || 'mono';
    root.dataset.palette = fallback;
    var palette = saved('palette');
    if (!root.hasAttribute('data-palette-fixed') && /^[a-z0-9-]+$/.test(palette || '')) { root.dataset.palette = palette; }

    // The new theme spreads in a circle from the button, where supported.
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
        // The label names the theme the button will switch to.
        function label() {
            var text = current() === 'dark' ? button.dataset.toLight : button.dataset.toDark;
            button.setAttribute('aria-label', text);
            button.title = text;
            var name = button.querySelector('b');
            if (name) { name.textContent = text; }
        }

        label();
        // Another switch on the page may change it too.
        document.addEventListener('exora:look', label);
        button.hidden = false;
        button.addEventListener('click', function () {
            var next = current() === 'dark' ? 'light' : 'dark';

            spread(button, function () {
                root.dataset.theme = next;
                document.dispatchEvent(new Event('exora:look'));
            });

            try { localStorage.setItem('theme', next); } catch (e) { /* private mode */ }
        });
    }

    function palettePicker(picker) {
        var buttons = Array.prototype.slice.call(picker.querySelectorAll('[data-palette-value]'));

        function mark() {
            buttons.forEach(function (button) {
                button.setAttribute('aria-pressed', String(button.dataset.paletteValue === root.dataset.palette));
            });
        }

        // A saved theme that no longer exists falls back to the default.
        if (!buttons.some(function (button) { return button.dataset.paletteValue === root.dataset.palette; })) {
            root.dataset.palette = fallback;
        }

        mark();
        document.addEventListener('exora:look', mark);
        picker.hidden = false;
        buttons.forEach(function (button) {
            button.addEventListener('click', function () {
                spread(button, function () {
                    root.dataset.palette = button.dataset.paletteValue;
                    document.dispatchEvent(new Event('exora:look'));
                });

                try { localStorage.setItem('palette', button.dataset.paletteValue); } catch (e) { /* private mode */ }
            });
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

    // Shrinks a chosen picture before it is sent: quicker, and a phone photo
    // no longer hits the server's upload limit. The server checks it anyway.
    function shrink(input) {
        input.addEventListener('change', function () {
            var file = input.files[0];
            var limit = Number(input.dataset.resize);
            if (!file || !/^image\/(jpeg|png|webp)$/.test(file.type) || !window.createImageBitmap || !window.DataTransfer) { return; }

            var buttons = input.form.querySelectorAll('[type=submit]');
            function busy(state) { buttons.forEach(function (button) { button.disabled = state; }); }
            busy(true);

            createImageBitmap(file, { imageOrientation: 'from-image' }).then(function (bitmap) {
                var scale = Math.min(1, limit / Math.max(bitmap.width, bitmap.height));
                if (scale === 1) { return null; }

                var canvas = document.createElement('canvas');
                canvas.width = Math.round(bitmap.width * scale);
                canvas.height = Math.round(bitmap.height * scale);
                canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);

                // PNG and WebP keep their transparency.
                var type = file.type === 'image/jpeg' ? 'image/jpeg' : 'image/png';
                return new Promise(function (done) { canvas.toBlob(done, type, 0.9); });
            }).then(function (blob) {
                if (!blob || blob.size >= file.size || input.files[0] !== file) { return; }

                var list = new DataTransfer();
                var name = file.name.replace(/\.[^.]*$/, '') + (blob.type === 'image/jpeg' ? '.jpg' : '.png');
                list.items.add(new File([blob], name, { type: blob.type }));
                input.files = list.files;
            }).catch(function () { /* send the original */ }).then(function () { busy(false); });
        });
    }

    // Side menu drawer on narrow screens.
    function sideMenu(open) {
        var panel = open.closest('.panel');
        var side = document.getElementById(open.getAttribute('aria-controls'));
        var body = panel.querySelector('.panel__body');

        function toggle(shown) {
            panel.classList.toggle('side-open', shown);
            open.setAttribute('aria-expanded', String(shown));
            body.inert = shown;
            (shown ? side.querySelector('[data-side-close]') : open).focus();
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
        // Window widened with the drawer open: the page must not stay locked.
        matchMedia('(min-width: 821px)').addEventListener('change', function (query) {
            if (query.matches) {
                panel.classList.remove('side-open');
                open.setAttribute('aria-expanded', 'false');
                body.inert = false;
            }
        });
    }

    function collapse(button) {
        function mark() { button.setAttribute('aria-pressed', String(root.classList.contains('side-mini'))); }

        mark();
        button.hidden = false;
        button.addEventListener('click', function () {
            var mini = root.classList.toggle('side-mini');
            mark();

            try { localStorage.setItem('side', mini ? 'mini' : 'wide'); } catch (e) { /* private mode */ }
        });
    }

    // A success message leaves by itself; longer ones stay longer.
    function toast(message) {
        setTimeout(function () { message.remove(); }, 3500 + message.textContent.length * 50);
    }

    // The user menu closes on an outside click or Escape.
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

    // A long <select data-search="..."> gets a box that narrows its options.
    // With data-source the server is asked, so not every row is in the page.
    function searchSelect(select) {
        var source = select.getAttribute('data-source');
        if (select.options.length <= 10) { return; }

        var all = Array.prototype.slice.call(select.options);
        var box = document.createElement('input');
        var timer = null;
        var latest = 0;
        box.type = 'search';
        box.className = 'select-search';
        box.placeholder = select.getAttribute('data-search');
        box.setAttribute('aria-label', box.placeholder);

        // The empty entry and the chosen one always stay.
        function show(options) {
            var chosen = select.value;
            var keep = all.filter(function (option) { return option.value === ''; });
            var current = select.options[select.selectedIndex];

            if (current && current.value !== '' && !options.some(function (option) { return option.value === current.value; })) {
                keep.push(current);
            }

            while (select.firstChild) { select.removeChild(select.firstChild); }
            keep.concat(options.filter(function (option) { return option.value !== ''; }))
                .forEach(function (option) { select.appendChild(option); });
            select.value = chosen;
        }

        function ask() {
            var turn = ++latest;

            fetch(source + '?q=' + encodeURIComponent(box.value), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                .then(function (response) { return response.ok ? response.json() : Promise.reject(response.status); })
                .then(function (rows) {
                    // A slower, older answer must not replace a newer one.
                    if (turn !== latest) { return; }
                    show(rows.map(function (row) { return new Option(row.label, row.value); }));
                })
                .catch(function () { /* the list stays as it is */ });
        }

        box.addEventListener('input', function () {
            if (source) {
                clearTimeout(timer);
                timer = setTimeout(ask, 250);
                return;
            }

            var wanted = box.value.toLowerCase();
            show(all.filter(function (option) { return option.text.toLowerCase().indexOf(wanted) !== -1; }));
        });
        // Enter would send the form halfway through.
        box.addEventListener('keydown', function (event) {
            if (event.key === 'Enter') { event.preventDefault(); select.focus(); }
        });
        select.closest('.field').insertBefore(box, select.parentNode);
    }

    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('select[data-search]').forEach(searchSelect);
        document.querySelectorAll('[data-side-open]').forEach(sideMenu);
        document.querySelectorAll('[data-side-collapse]').forEach(collapse);
        document.querySelectorAll('[data-toast]').forEach(toast);
        document.querySelectorAll('[data-menu]').forEach(popup);
        document.querySelectorAll('dialog.modal').forEach(modal);
        document.querySelectorAll('[data-theme-toggle]').forEach(themeButton);
        document.querySelectorAll('[data-palette-picker]').forEach(palettePicker);
        document.querySelectorAll('[data-reveal]').forEach(revealButton);
        document.querySelectorAll('input[data-resize]').forEach(shrink);
    });
})();
