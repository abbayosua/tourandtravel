// Smooth scroll
document.querySelectorAll('a[href^="#"]').forEach(anchor => {
    // Skip link harus pakai navigasi native agar fokus pindah ke #mainContent.
    if (anchor.classList.contains('skip-link')) return;
    anchor.addEventListener('click', function (e) {
        e.preventDefault();
        const href = this.getAttribute('href');
        if (!href || href === '#') return;
        let target = null;
        try { target = document.querySelector(href); } catch (err) { return; }
        if (target) {
            target.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    });
});

// Auto-hide alert after 5 seconds
document.querySelectorAll('.alert-dismissible').forEach(alert => {
    setTimeout(() => {
        const bsAlert = bootstrap.Alert.getOrCreateInstance(alert);
        bsAlert.close();
    }, 5000);
});

// Lazy-load hero video after page load
window.addEventListener('load', function () {
    var video = document.getElementById('heroVideo');
    if (!video) return;

    var source = document.createElement('source');
    source.src = 'backgroundvideo.mp4';
    source.type = 'video/mp4';
    video.appendChild(source);

    video.addEventListener('canplay', function () {
        video.classList.add('loaded');
        // Hilangkan background image statis setelah video siap
        var bg = document.querySelector('.hero-bg');
        if (bg) bg.style.opacity = '0';
        video.play().catch(function () {});
    });

    video.load();
});

// Autocomplete Search
function initSearchAutocomplete(inputId, dropdownId) {
    var input = document.getElementById(inputId);
    var dropdown = document.getElementById(dropdownId);
    if (!input || !dropdown) return;

    var debounceTimer;

    function tr(key) {
        return (window.I18N && typeof window.I18N.t === 'function') ? window.I18N.t(key) : key;
    }
    function showMessage(text) {
        dropdown.innerHTML = '<div class="search-item text-muted"><div class="flex-grow-1 small">' + escapeHtml(text) + '</div></div>';
        dropdown.classList.add('show');
    }

    input.addEventListener('input', function () {
        clearTimeout(debounceTimer);
        var q = this.value.trim();
        if (q.length < 2) {
            dropdown.classList.remove('show');
            dropdown.innerHTML = '';
            return;
        }
        debounceTimer = setTimeout(function () {
            showMessage(tr('Mencari...'));
            fetch('search-ajax.php?q=' + encodeURIComponent(q))
                .then(function (r) {
                    if (!r.ok) throw new Error('HTTP ' + r.status);
                    return r.json();
                })
                .then(function (data) {
                    if (!data || !data.length) {
                        showMessage(tr('Tidak ada hasil ditemukan'));
                        return;
                    }
                    var html = '';
                    data.forEach(function (item) {
                        var url, icon, label2;
                        if (item.type === 'category') {
                            url = 'tours.php?category=' + encodeURIComponent(item.label);
                            icon = 'bi-tag';
                            label2 = I18N.t('Kategori');
                        } else {
                            url = 'tour-detail.php?slug=' + item.slug;
                            icon = 'bi-geo-alt';
                            label2 = I18N.t('Mulai dari') + ' ' + (item.price ? 'Rp' + Number(item.price).toLocaleString(I18N.locale) : '-');
                        }
                        html += '<a href="' + url + '" class="search-item">' +
                            '<div class="search-icon bg-light text-primary"><i class="bi ' + icon + '"></i></div>' +
                            '<div class="flex-grow-1"><div class="fw-semibold small">' + escapeHtml(item.label) + '</div>' +
                            '<div class="text-muted" style="font-size: 11px;">' + label2 + '</div></div></a>';
                    });
                    dropdown.innerHTML = html;
                    dropdown.classList.add('show');
                })
                .catch(function () {
                    showMessage(tr('Gagal memuat hasil. Coba lagi.'));
                });
        }, 300);
    });

    document.addEventListener('click', function (e) {
        if (!input.parentElement.contains(e.target)) {
            dropdown.classList.remove('show');
        }
    });

    input.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') dropdown.classList.remove('show');
    });
}

function escapeHtml(str) {
    var div = document.createElement('div');
    div.textContent = str;
    return div.innerHTML;
}

document.addEventListener('DOMContentLoaded', function () {
    initSearchAutocomplete('heroSearch', 'heroSearchDropdown');
    initSearchAutocomplete('catalogSearch', 'catalogSearchDropdown');
    initSearchAutocomplete('navSearch', 'navSearchDropdown');
});

// Toggle navbar search on scroll
var navbar = document.querySelector('.sticky-top');
if (navbar) {
    var hero = document.querySelector('.hero-klook');
    if (!hero) {
        // Not on landing page — always show search
        navbar.classList.add('navbar-scrolled');
    }
    window.addEventListener('scroll', function () {
        var scrollY = window.scrollY;
        var heroBottom = hero ? hero.offsetTop + hero.offsetHeight : 400;
        if (scrollY > heroBottom - 80) {
            navbar.classList.add('navbar-scrolled');
        } else {
            navbar.classList.remove('navbar-scrolled');
        }
    });
}

// Custom filter select: tombol + daftar opsi (klik mouse selalu memilih, tak revert).
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('select.auto-filter-select').forEach(function (sel) {
        if (sel.dataset.csInit) return; sel.dataset.csInit = '1';
        var wrap = document.createElement('div'); wrap.className = 'cs-wrap';
        var btn = document.createElement('button');
        btn.type = 'button'; btn.className = 'form-select form-select-sm text-start cs-btn'; btn.setAttribute('aria-haspopup', 'listbox');
        var list = document.createElement('ul'); list.className = 'cs-list d-none'; list.setAttribute('role', 'listbox');
        function syncLabel() { var o = sel.options[sel.selectedIndex]; btn.textContent = o ? o.textContent.trim() : ''; }
        function close() { list.classList.add('d-none'); btn.setAttribute('aria-expanded', 'false'); }
        function submitForm() { if (sel.form) sel.form.submit(); }
        Array.prototype.forEach.call(sel.options, function (opt) {
            var li = document.createElement('li');
            li.textContent = opt.textContent.trim(); li.setAttribute('role', 'option');
            li.tabIndex = 0;
            function pick() {
                if (sel.value !== opt.value) { sel.value = opt.value; sel.dispatchEvent(new Event('change', { bubbles: true })); }
                close(); syncLabel();
                if (sel.id === 'roomSelect') { if (typeof updateTotal === 'function') updateTotal(); }
                else if (typeof onHotelFilterChange === 'function' && sel.form && sel.form.id === 'hotelFilterForm') { onHotelFilterChange(); }
                else submitForm();
            }
            li.addEventListener('click', function (ev) { ev.stopPropagation(); pick(); });
            li.addEventListener('keydown', function (ev) { if (ev.key === 'Enter' || ev.key === ' ') { ev.preventDefault(); pick(); } });
            list.appendChild(li);
        });
        btn.addEventListener('click', function (ev) {
            ev.stopPropagation();
            var open = list.classList.contains('d-none');
            document.querySelectorAll('.cs-list').forEach(function (el) { el.classList.add('d-none'); });
            if (open) { list.classList.remove('d-none'); btn.setAttribute('aria-expanded', 'true'); }
        });
        document.addEventListener('click', function (ev) { if (!wrap.contains(ev.target)) close(); });
        sel.addEventListener('change', syncLabel);
        wrap.appendChild(btn); wrap.appendChild(list);
        sel.style.display = 'none'; sel.setAttribute('aria-hidden', 'true'); sel.tabIndex = -1;
        sel.parentNode.insertBefore(wrap, sel);
        wrap.appendChild(sel);
        syncLabel();
    });
});
