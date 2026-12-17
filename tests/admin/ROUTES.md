# Inventaris Route Admin

Sumber: `admin/*.php`, `admin/ajax/*`, dan sidebar `adminPages()` di
`admin/includes/admin-access.php`. Milik Session ADMIN (tidak menyentuh file frontend).

## Legenda status

| Status | Arti |
|---|---|
| ✅ Pass | Route dirender tanpa error PHP/JS dan aksi utama modul diuji otomatis di batch ini. |
| 🟡 Blocked | Butuh layanan/kredensial eksternal atau aksi finansial nyata; sengaja tidak dijalankan. |
| ⬜ Belum | Belum ada bukti otomatis; perlu dogfood manual/berikutnya. |

Bukti otomatis (semua di `tests/admin/`):

- `qa-admin.mjs` — jelajah semua route, error PHP/JS, link mati, gambar rusak, ID ganda, overlap tabel Booking di 1920/1440/1280/768/390.
- `qa-visual.mjs` — dogfood layout desktop+mobile (overlap, clip, ellipsis, tombol keluar viewport, sel tertutup sticky).
- `qa-crud.mjs` — CRUD hotel/kamar, promo, FAQ, nav, admin/RBAC, tour/cover/galeri/itinerary/tanggal, blog, flash sale, booking (catatan/status/hapus/pagination), alur frontend→admin→track→hapus, dashboard=list.
- `qa-verticals.mjs` — CRUD flight, ferry, train, transfer, rental, attraction, eSIM.
- `qa-settings.mjs` — semua halaman setting (simpan idempoten) + CRUD pengeluaran Accounting.
- `qa-misc.mjs` — koleksi, hero slide, ulasan, price alert, analytics, sales report/CSV, email log, payments, reseller pricing, corporate rates, logout.

## Auth & global

| Route | Parameter contoh | Modul | Status | Bukti/catatan |
|---|---|---|---|---|
| `admin/login.php` | `POST username=qa-admin&password=…` | Auth | ✅ Pass | Login dipakai semua skrip QA. |
| `admin/logout.php` | — | Auth | ✅ Pass | `qa-misc` memastikan redirect ke login. |

## Dashboard, Booking, Pembayaran

| Route | Parameter contoh | Modul | Status | Bukti/catatan |
|---|---|---|---|---|
| `admin/dashboard.php` | `?lang=en` | Dashboard | ✅ Pass | QA crawl 3 bahasa; KPI Total Booking = list = DB. |
| `admin/bookings.php` | `?type=tour&status=pending&q=TAT-&page=2` | Booking | ✅ Pass | Search/filter/status/catatan/hapus/pagination; overlap 5 lebar bersih. |
| `admin/bookings.php` aksi | `POST update_status / delete_booking / admin_note` | Booking | ✅ Pass | `qa-crud`. Approve refund (finansial) 🟡. |
| `admin/payments.php` | `?status=pending` | Pembayaran | ✅ Pass | Filter + tandai kedaluwarsa (POST+CSRF). Aksi gateway nyata 🟡. |
| `admin/accounting.php` | `?from=&to=` | Accounting | ✅ Pass | CRUD pengeluaran (`qa-settings`). Export CSV ⬜. |
| `admin/sales-report.php` | `?from=&to=&type=tour&status=confirmed&export=csv` | Laporan | ✅ Pass | `qa-misc` (CSV 200, text/csv). |
| `admin/analytics.php` | `?from=&to=&type=tour` | Analytics | ✅ Pass | `qa-misc` filter + chart. |
| `admin/ab-tests.php` | — | Analytics | ✅ Pass | Render bersih; tidak ada aksi tulis di halaman. |

## Tour

| Route | Parameter contoh | Modul | Status | Bukti/catatan |
|---|---|---|---|---|
| `admin/tours.php` | `?q=qushui` | Tour | ✅ Pass | Search/bulk bahasa; hapus POST+CSRF. Bulk set bahasa ⬜. |
| `admin/tour-add.php` | — | Tour | ✅ Pass | `qa-crud` (cover upload, aktif default). |
| `admin/tour-edit.php` | `?id=61` | Tour | ✅ Pass | Edit utama, galeri tambah/hapus, itinerary tambah/hapus, tanggal tambah/hapus (`qa-crud`). |

## Hotel, Destinasi, Atraksi

| Route | Parameter contoh | Modul | Status | Bukti/catatan |
|---|---|---|---|---|
| `admin/hotels.php` | `?q=hyatt` | Hotel | ✅ Pass | Search + hapus. |
| `admin/hotel-add.php` | — | Hotel | ✅ Pass | `qa-crud` + upload cover. |
| `admin/hotel-edit.php` | `?id=1` | Hotel | ✅ Pass | Edit + ganti cover. |
| `admin/hotel-rooms.php` | `?hotel_id=1&edit=<id>` | Hotel | ✅ Pass | Tambah/edit/hapus kamar (`qa-crud`). |
| `admin/destinasi.php` | — | Destinasi | ✅ Pass | Halaman turunan kota hotel/tour (read-only by design). |
| `admin/attractions.php` | `?q=` | Atraksi | ✅ Pass | List + hapus. |
| `admin/attraction-edit.php` | `?id=1` | Atraksi | ✅ Pass | `qa-verticals` create/edit/delete + cover. |

## Transport & aktivitas

| Route | Parameter contoh | Modul | Status | Bukti/catatan |
|---|---|---|---|---|
| `admin/flights.php`, `flight-add.php`, `flight-edit.php` | `?id=1` | Flight | ✅ Pass | `qa-verticals`. |
| `admin/flight-api-settings.php` | — | Flight | ✅ Pass | Simpan idempoten (`qa-settings`); tombol tes API 🟡 eksternal. |
| `admin/ferries.php`, `ferry-add.php`, `ferry-edit.php` | `?id=1` | Ferry | ✅ Pass | `qa-verticals`. |
| `admin/trains.php`, `train-edit.php` | `?id=1` | Train | ✅ Pass | `qa-verticals`. |
| `admin/transfers.php`, `transfer-edit.php` | `?id=1` | Transfer | ✅ Pass | `qa-verticals`. |
| `admin/rental-cars.php`, `rental-car-add.php`, `rental-car-edit.php` | `?id=1` | Rental | ✅ Pass | `qa-verticals`. |
| `admin/esim.php`, `esim-edit.php` | `?id=1` | eSIM | ✅ Pass | `qa-verticals`. |
| `admin/hotel-api-settings.php` | — | Hotel | ✅ Pass | Simpan idempoten; tes API 🟡 eksternal. |

## Konten & promosi

| Route | Parameter contoh | Modul | Status | Bukti/catatan |
|---|---|---|---|---|
| `admin/posts.php` | `?q=` | Blog | ✅ Pass | Toggle draft/publish + hapus. |
| `admin/post-edit.php` | `?id=1` | Blog | ✅ Pass | `qa-crud` create/edit/cover + tampil di `blog.php`. |
| `admin/faq.php`, `faq-edit.php` | `?id=1` | FAQ | ✅ Pass | `qa-crud` CRUD + tampil di `faq.php`. |
| `admin/faq-category.php`, `faq-category-edit.php` | `?id=1` | FAQ | ✅ Pass | `qa-crud`. |
| `admin/promo-codes.php` | `?edit=<id>` | Promo | ✅ Pass | CRUD + berlaku di `apply-promo-ajax.php`; aktif default. |
| `admin/flash-sales.php` | `?edit=<id>` | Flash Sale | ✅ Pass | Create/edit/hapus; duplikat item kini pesan error, bukan diam. |
| `admin/collections.php` | `?edit=new` / `?edit=<id>` | Koleksi | ✅ Pass | `qa-misc` CRUD. |
| `admin/hero-slides.php`, `hero-slide-edit.php` | `?id=1` | Hero | ✅ Pass | `qa-misc` CRUD + toggle. |
| `admin/reviews.php` | — | Ulasan | ✅ Pass | `qa-misc` balas + hapus. |
| `admin/price-alerts.php` | `?q=` | Price Alert | ✅ Pass | `qa-misc` hapus. Cek harga sekarang 🟡 eksternal. |

## Reseller, korporat, admin, setting

| Route | Parameter contoh | Modul | Status | Bukti/catatan |
|---|---|---|---|---|
| `admin/resellers.php` | — | Reseller | ✅ Pass | Render bersih (read-only). |
| `admin/reseller-pricing.php` | `?edit=<id>` | Reseller | ✅ Pass | `qa-misc` create/toggle/delete. |
| `admin/reseller-topups.php` | `?user_id=` | Reseller | ✅ Pass | `qa-blocked` dry-run: approve tidak mengubah status/saldo dan tidak kirim email. Approve nyata sengaja tidak dijalankan. |
| `admin/corporate-rates.php` | — | Korporat | ✅ Pass | `qa-misc` create/toggle. |
| `admin/admins.php` | `?action=create|edit&id=` | Users/Admin | ✅ Pass | `qa-crud` create/edit grant/hapus + RBAC staff. |
| `admin/nav-menus.php` | `?edit=new|`<id>` | Nav | ✅ Pass | `qa-crud` CRUD + toggle. |
| `admin/brand-settings.php` | — | Setting | ✅ Pass | `qa-settings` simpan idempoten. |
| `admin/currency-settings.php` | — | Setting | ✅ Pass | Simpan kurs & FX buffer; refresh kurs 🟡 eksternal. |
| `admin/chat-settings.php`, `loyalty-settings.php` | — | Setting | ✅ Pass | `qa-settings`. |
| `admin/wa-settings.php` | — | Setting | ✅ Pass | Simpan idempoten. Connect/disconnect & QR 🟡 butuh server WA. |
| `admin/wa-test.php` | `POST test_phone=&dry_run=1` | Setting | ✅ Pass | `qa-blocked` dry-run: tidak kirim WA, pesan jujur tampil. |
| `admin/wa-ajax.php` | `?action=status` | Setting | ✅ Pass | `qa-blocked` aksi baca-saja; connect/QR tidak dijalankan. |
| `admin/push-notifications.php` | — | Setting | ✅ Pass | Render + JS bersih. Kirim push 🟡 butuh FCM. |
| `admin/email-log.php` | `?event=` | Email | ✅ Pass | Render/filter. Resend kini POST; pengiriman nyata 🟡. |
| `admin/appearance.php` | — | Setting | ✅ Pass | Render 200 untuk superadmin (halaman tersembunyi dari sidebar). |
| `admin/panduan.php` | — | Panduan | ✅ Pass | Render bersih. |
| `admin/ajax/send-push.php` | `POST` `dry_run=1` | AJAX | ✅ Pass | `qa-blocked` validasi + dry-run; kirim FCM nyata sengaja tidak dijalankan. |
| `admin/ajax/tour-translate-ai.php` | `POST` `dry_run=1` | AJAX | ✅ Pass | `qa-blocked` validasi + dry-run; API AI nyata sengaja tidak dipanggil. |

## Ringkasan

- Cakupan: seluruh 68 file route admin (66 halaman + 2 AJAX) ada di tabel.
- ✅ Pass: 68 file route.
- 🟡 Blocked: 0 route. Aksi nyata yang tetap sengaja TIDAK dijalankan (hanya dry-run/baca-saja): kirim WA, kirim push FCM, approve/reject topup, panggil API AI, connect/QR WA.
- ⬜ Belum: 0 route. Aksi minor yang belum diotomasi: bulk set bahasa di `tours.php`, export CSV `accounting.php`.
