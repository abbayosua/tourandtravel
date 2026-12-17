# QA Admin (Session ADMIN)

Cek otomatis panel admin. Tidak menyentuh file milik Session Frontend.

## Prasyarat

- Server lokal dari worktree admin, mis. `php -S 127.0.0.1:2401`
- MySQL lokal (default `mysql -uroot tourandtravel`; tanpa password di mesin ini)
- `node_modules` utama tersedia (symlink boleh): `ln -s ../tourandtravel/node_modules node_modules`
- Akun admin QA di DB lokal:

```sql
INSERT INTO admins (username, password_hash, role)
VALUES ('qa-admin', '<hash password qa-pass-123>', 'superadmin')
ON DUPLICATE KEY UPDATE role='superadmin';
```

Buat hash: `php -r 'echo password_hash("qa-pass-123", PASSWORD_DEFAULT);'`

## Jalankan

```bash
# 1) Jelajah semua halaman admin + deteksi PHP/JS error, link mati,
#    gambar rusak, ID ganda, dan overlap tabel Booking di berbagai lebar.
node tests/admin/qa-admin.mjs

# Versi bahasa lain (opsional):
QA_LANG=en node tests/admin/qa-admin.mjs
QA_LANG=zh node tests/admin/qa-admin.mjs

# 2) CRUD nyata: hotel (+cover), promo, FAQ kategori/item, nav menu,
#    akun staff + RBAC, tour (+cover/galeri), booking (catatan/status/hapus),
#    dan alur frontend -> admin -> track -> hapus.
node tests/admin/qa-crud.mjs

# 3) CRUD semua vertikal inventori: flight, ferry, train, transfer,
#    rental, attraction, eSIM (tambah -> edit harga -> hapus).
node tests/admin/qa-verticals.mjs

# 4) Dogfood layout desktop+mobile+dark (1920/390): overlap, clip/ellipsis,
#    tombol keluar viewport, sel tertutup kolom sticky, di semua halaman.
node tests/admin/qa-visual.mjs

# 5) Settings/konfigurasi (simpan idempoten) + CRUD pengeluaran Accounting.
node tests/admin/qa-settings.mjs

# 6) Modul sisa: koleksi, hero slide, ulasan, price alert, analytics,
#    sales report/CSV, email log, payments, reseller pricing, corporate rates, logout.
node tests/admin/qa-misc.mjs

# 7) Route "blocked" dengan aman: dry-run WA/push/topup/AI + aksi baca-saja.
node tests/admin/qa-blocked.mjs

# 8) Aksesibilitas (nama tombol, label input, kontras terang+gelap), fokus
#    keyboard, performa, empty state, dan id error.
node tests/admin/qa-a11y.mjs

# 9) Inventaris 68 route lengkap + endpoint /version cocok HEAD.
#    Untuk domain terdeploy:
#    QA_VERSION_URLS=https://demo.tourandtravel.web.id/version,https://tourandtravel.web.id/version \
#      node tests/admin/qa-routes.mjs
node tests/admin/qa-routes.mjs

# 10) Keamanan admin: auth semua route, RBAC, CSRF, validasi upload,
#     error tanpa bocor stack/SQL, sesi setelah logout.
node tests/admin/qa-security.mjs

# 11) Checkout pesawat live (butuh internet): breakdown tarif/biaya, bagasi,
#     fare rules, kartu sembunyi saat VA, validasi kartu server, mobile overflow.
node tests/admin/qa-flight-checkout.mjs

# 12) Booking KAI live (butuh internet): total 2 penumpang, kursi/sisa jujur,
#     validasi nama/NIK/email, label kelas penyedia, mobile overflow.
node tests/admin/qa-kai-checkout.mjs
```

Inventaris seluruh route + status dogfood: `tests/admin/ROUTES.md`.
Jalankan semua suite sekaligus: `tests/admin/run-all.sh` (tambah `QA_LIVE=1` untuk checkout pesawat/KAI live).

Variabel opsional: `QA_BASE_URL` (default `http://127.0.0.1:2401`),
`QA_ADMIN_USER`/`QA_ADMIN_PASS`, `QA_MYSQL_BIN`, `QA_MYSQL_ARGS`.

Hasil JSON + screenshot: `tests/admin/out/` (diabaikan git).
