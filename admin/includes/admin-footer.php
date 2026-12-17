        </div><!-- /#adminContent -->
    </div><!-- /#adminWrapper -->
</div><!-- /.container-fluid -->

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Voyage theme toggle (localStorage, pola sama seperti navbar publik)
(function () {
    var btn = document.getElementById('adminThemeToggle');
    function icon() { return document.documentElement.getAttribute('data-theme') === 'dark' ? 'bi-sun' : 'bi-moon-stars'; }
    function paint() { if (btn) btn.innerHTML = '<i class="bi ' + icon() + '"></i>'; }
    paint();
    if (btn) btn.addEventListener('click', function () {
        var dark = document.documentElement.getAttribute('data-theme') === 'dark';
        var next = dark ? 'light' : 'dark';
        if (next === 'dark') document.documentElement.setAttribute('data-theme', 'dark');
        else document.documentElement.removeAttribute('data-theme');
        try { localStorage.setItem('theme', next); } catch (e) {}
        paint();
    });
})();
</script>
<script>
const toggleBtn = document.getElementById('sidebarToggle');
const sidebar = document.getElementById('adminSidebar');
const overlay = document.getElementById('sidebarOverlay');
const body = document.body;

if (toggleBtn && sidebar) {
    // Tooltip mode ikon: isi title dari label agar ikon terbaca saat kecil.
    sidebar.querySelectorAll('.nav-link').forEach(function (a) {
        var lbl = a.querySelector('.nav-label');
        if (lbl && !a.getAttribute('title')) a.setAttribute('title', lbl.textContent.trim());
    });
    // Menu aktif selalu terlihat: scroll sidebar secukupnya (halaman tak ikut geser).
    var activeLink = sidebar.querySelector('.nav-link.active');
    if (activeLink) {
        var pad = 12;
        var top = activeLink.offsetTop - pad;
        var bottom = activeLink.offsetTop + activeLink.offsetHeight + pad;
        if (top < sidebar.scrollTop) sidebar.scrollTop = top;
        else if (bottom > sidebar.scrollTop + sidebar.clientHeight) sidebar.scrollTop = bottom - sidebar.clientHeight;
    }
    // Mobile: sidebar = off-canvas drawer; mulai tertutup agar tidak menutupi konten.
    if (window.innerWidth < 768) sidebar.classList.add('collapsed');
    toggleBtn.addEventListener('click', function(e) {
        e.stopPropagation();
        if (window.innerWidth >= 768) {
            // Desktop: toggle icon-only mode
            sidebar.classList.toggle('icon-only');
        } else {
            // Mobile: toggle collapsed (off-canvas)
            sidebar.classList.toggle('collapsed');
            if (overlay) overlay.classList.toggle('show');
        }
    });

    // Click overlay to close sidebar on mobile
    if (overlay) {
        overlay.addEventListener('click', function() {
            sidebar.classList.add('collapsed');
            overlay.classList.remove('show');
        });
    }

    // Close sidebar on Escape key (mobile)
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape' && sidebar && !sidebar.classList.contains('collapsed') && window.innerWidth < 768) {
            sidebar.classList.add('collapsed');
            if (overlay) overlay.classList.remove('show');
        }
    });
}
</script>
<script>
// Anti double-submit: form bertanda data-submit-once menonaktifkan tombolnya
// dan menampilkan spinner saat dikirim (pola sama seperti footer publik).
document.addEventListener('submit', function (e) {
    var form = e.target;
    if (!form || form.tagName !== 'FORM' || !form.hasAttribute('data-submit-once')) return;
    if (e.defaultPrevented) return;
    var btn = (e.submitter && e.submitter.form === form) ? e.submitter : form.querySelector('button[type="submit"], input[type="submit"]');
    if (!btn || btn.disabled) return;
    if (btn.name) {
        var h = document.createElement('input');
        h.type = 'hidden';
        h.name = btn.name;
        h.value = btn.value;
        form.appendChild(h);
    }
    btn.disabled = true;
    if (btn.tagName === 'BUTTON') {
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>' + (window.I18N ? window.I18N.t('Memproses...') : '');
    }
});
</script>
<script>
// A11y: nama aksesibel untuk kontrol ikon-only + input tanpa label eksplisit.
(function () {
    var labels = <?= json_encode([
        'bi-pencil' => t('Edit'), 'bi-trash' => t('Hapus'), 'bi-eye' => t('Lihat'),
        'bi-plus-lg' => t('Tambah'), 'bi-search' => t('Cari'), 'bi-arrow-clockwise' => t('Muat ulang'),
        'bi-x-lg' => t('Tutup'), 'bi-chevron-left' => t('Sebelumnya'), 'bi-chevron-right' => t('Berikutnya'),
    ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    document.querySelectorAll('#adminContent a.btn, #adminContent button.btn, #adminContent button.btn-close').forEach(function (el) {
        if ((el.getAttribute('aria-label') || '').trim() || (el.getAttribute('title') || '').trim() || (el.innerText || '').trim()) return;
        var icon = el.querySelector('i.bi');
        var cls = icon ? Array.prototype.find.call(icon.classList, function (c) { return c.indexOf('bi-') === 0 && c !== 'bi'; }) : '';
        el.setAttribute('aria-label', labels[cls] || (el.classList.contains('btn-close') ? labels['bi-x-lg'] : '<?= e(t('Aksi')) ?>'));
    });
    document.querySelectorAll('#adminContent input, #adminContent select, #adminContent textarea').forEach(function (el) {
        if (['hidden', 'submit', 'button'].indexOf(el.type) !== -1) return;
        if (el.getAttribute('aria-label') || el.getAttribute('aria-labelledby') || el.closest('label')) return;
        if (el.id && document.querySelector('label[for="' + CSS.escape(el.id) + '"]')) return;
        var name = (el.getAttribute('placeholder') || el.getAttribute('name') || '').replace(/[\[\]_]+/g, ' ').trim();
        if (name) el.setAttribute('aria-label', name);
    });
})();
</script>
<script>
// CSRF: token otomatis untuk semua form POST dan fetch POST (guard di admin-access.php).
(function () {
    var token = <?= json_encode(csrfToken(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    document.querySelectorAll('form').forEach(function (f) {
        var m = (f.getAttribute('method') || 'GET').toUpperCase();
        if (m !== 'POST' || f.querySelector('input[name="csrf_token"]')) return;
        var i = document.createElement('input');
        i.type = 'hidden'; i.name = 'csrf_token'; i.value = token;
        f.appendChild(i);
    });
    var origFetch = window.fetch;
    if (origFetch) {
        window.fetch = function (input, init) {
            init = init || {};
            var method = String(init.method || (input && input.method) || 'GET').toUpperCase();
            if (method === 'POST') {
                var h = new Headers(init.headers || {});
                if (!h.has('X-CSRF-Token')) h.set('X-CSRF-Token', token);
                init.headers = h;
            }
            return origFetch.call(this, input, init);
        };
    }
})();
</script>
</body>
</html>
