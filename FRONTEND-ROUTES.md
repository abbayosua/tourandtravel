# Frontend Routes (Halaman Pengguna)

Scan semua route frontend di project TourAndTravel (folder root, bukan `admin/`).
Routing memakai file PHP langsung; `.htaccess` hanya me-rewrite `/version` → `version.php`, `/robots.txt` → `robots.php`, dan 404 → `404.php`.

Legenda akses: 🌐 publik · 🔐 wajib login

## 1. Halaman Utama & Listing

| Route | Halaman | Akses |
|---|---|---|
| `/` (`index.php`) | Beranda | 🌐 |
| `tours.php` | Paket Tour (filter: `search`, `category`, `sort`, `promo`, `page`, `min_price`, `max_price`, `durasi`) | 🌐 |
| `hotels.php` | Hotel (filter: `city`, `checkin`, `checkout`, `guests`) | 🌐 |
| `flights.php` | Pesawat (filter: `from`, `to`, `date`, `passengers`, `trip_type`, `class`) | 🌐 |
| `ferries.php` | Ferry | 🌐 |
| `pelni.php` | Kapal PELNI | 🌐 |
| `trains.php` | Kereta KAI | 🌐 |
| `transfers.php` | Transfer Bandara | 🌐 |
| `attractions.php` | Tiket Tempat Wisata | 🌐 |
| `esim.php` | eSIM & Connectivity | 🌐 |
| `rental-cars.php` | Rental Mobil | 🌐 |
| `destinasi.php` | Destinasi | 🌐 |
| `collection.php?slug=` | Koleksi tour | 🌐 |
| `blog.php` | Blog | 🌐 |

## 2. Halaman Detail

| Route | Halaman | Akses |
|---|---|---|
| `tour-detail.php?slug=` | Detail paket tour | 🌐 |
| `hotel-detail.php?slug=` (opsional `live`, `src`, `checkin`, `checkout`, `guests`) | Detail hotel | 🌐 |
| `flight-detail.php?offer_id=` | Detail penerbangan | 🌐 |
| `train-detail.php?slug=` | Detail kereta | 🌐 |
| `transfer-detail.php?slug=` | Detail transfer | 🌐 |
| `attraction-detail.php?slug=` | Detail tiket atraksi | 🌐 |
| `esim-detail.php?slug=` | Detail produk eSIM | 🌐 |
| `rental-car-detail.php?slug=` | Detail rental mobil | 🌐 |
| `blog-detail.php?slug=` | Detail artikel blog | 🌐 |

## 3. Halaman Statis & Informasi

| Route | Halaman | Akses |
|---|---|---|
| `about.php` | Tentang Kami | 🌐 |
| `faq.php` | FAQ / Bantuan | 🌐 |
| `terms.php` | Ketentuan Layanan | 🌐 |
| `privacy.php` | Kebijakan Privasi | 🌐 |
| `refund-policy.php` | Kebijakan Refund | 🌐 |

## 4. Booking & Pembayaran

| Route | Halaman | Akses |
|---|---|---|
| `ferry-booking.php` | Form booking ferry | 🌐 |
| `pelni-booking.php` | Form booking kapal PELNI | 🌐 |
| `train-booking.php` | Form booking tiket KAI | 🌐 |
| `nusatrip-book.php` | Form booking hotel (NusaTrip) | 🌐 |
| `nusatrip-flight-book.php` | Form booking tiket pesawat (NusaTrip) | 🌐 |
| `booking-success.php` | Hasil booking (sukses / menunggu pembayaran) | 🌐 |
| `track.php` | Lacak booking berdasarkan kode | 🌐 |
| `reseller-booking.php` | Form booking reseller | 🔐 |
| `review-submit.php` | Handler submit review (POST) | 🔐 |
| `hotel-review-submit.php` | Handler submit review hotel (POST) | 🔐 |
| `itinerary-pdf.php?id=` | Download PDF itinerary | 🔐 |

## 5. Autentikasi

| Route | Halaman | Akses |
|---|---|---|
| `login.php` | Login | 🌐 |
| `register.php` | Daftar akun | 🌐 |
| `logout.php` | Logout (redirect ke beranda) | 🔐 |
| `forgot-password.php` | Lupa password | 🌐 |
| `reset-password.php` | Atur password baru | 🌐 |

## 6. Akun Pengguna

| Route | Halaman | Akses |
|---|---|---|
| `profile.php` | Profil saya | 🔐 |
| `my-bookings.php` | Riwayat booking | 🔐 |
| `my-itinerary.php` | Itinerary saya | 🔐 |
| `my-alerts.php` | Price alert saya | 🔐 |
| `my-coupons.php` | Kupon saya | 🔐 |
| `my-points.php` | Poin & loyalitas | 🔐 |
| `my-profiles.php` | Profil penumpang | 🔐 |
| `notifications.php` | Notifikasi | 🔐 |
| `wallet.php` | TravelPoints saya (saldo) | 🔐 |
| `wishlist.php` | Wishlist saya | 🔐 |
| `referral.php` | Referral saya | 🔐 |
| `reseller-dashboard.php` | Dashboard reseller | 🔐 |
| `reseller-topup.php` | Topup saldo reseller | 🔐 |

## 7. Endpoint AJAX (dipakai frontend)

| Route | Fungsi |
|---|---|
| `apply-promo-ajax.php` | Validasi & terapkan kode promo (POST) |
| `city-search-ajax.php` | Autocomplete kota/bandara pesawat |
| `flights-ajax.php` | Pagination/infinite scroll listing pesawat |
| `hotels-ajax.php` | Pagination/infinite scroll listing hotel |
| `hotel-suggest-ajax.php` | Autosuggest kota hotel |
| `tours-ajax.php` | Pagination/infinite scroll listing tour |
| `search-ajax.php` | Autocomplete pencarian global |
| `itinerary-ajax.php` | CRUD itinerary builder (POST) |
| `newsletter-ajax.php` | Subscribe newsletter (POST) |
| `pax-upload-ajax.php` | Upload foto paspor peserta |
| `price-alert-ajax.php` | CRUD price alert |
| `profile-ajax.php` | CRUD profil penumpang |
| `social-proof-ajax.php` | Data social proof (booking terbaru) |
| `wishlist-ajax.php` | Toggle wishlist (POST) |
| `hotel-api.php` | JSON proxy live hotel API |
| `ajax/create-payment.php` | Mulai pembayaran booking (Midtrans/Tripay/Xendit) |
| `ajax/payment-status.php` | Polling status pembayaran |
| `ajax/paypal-checkout.php` | Buat order PayPal |
| `ajax/saved-payments.php` | Kelola metode bayar tersimpan + 1-click charge |
| `ajax/currency-rates.php` | Kurs mata uang |
| `ajax/notifications.php` | List notifikasi user |
| `ajax/ferry-place-search.php` | Autocomplete pelabuhan ferry |
| `ajax/pelni-port-search.php` | Autocomplete pelabuhan PELNI |
| `ajax/kereta-station-search.php` | Autocomplete stasiun kereta |
| `api/oauth-google.php` | Login Google OAuth (POST) |
| `api/fcm-token.php` | Simpan token push notification (POST) |

## 8. Utility, SEO & PWA

| Route | Fungsi |
|---|---|
| `sitemap.php` | XML sitemap dinamis |
| `robots.php` (rewrite `/robots.txt`) | File robots.txt |
| `manifest.php` | Manifest PWA dinamis |
| `version.php` (rewrite `/version`) | Info versi publik (JSON) |
| `tour-itinerary-pdf.php?slug=` | Download PDF brosur tour (publik) |
| `404.php` | Halaman error 404 (ErrorDocument) |
| `sw.js` | Service worker PWA |
| `webhook-midtrans.php` | Webhook Midtrans (server-to-server) |
| `webhook-tripay.php` | Webhook Tripay (server-to-server) |
| `webhook-xendit.php` | Webhook Xendit (server-to-server) |
| `webhook-singapay.php` | Webhook SingaPay (server-to-server) |
| `webhook-wa.php` | Webhook WhatsApp (server-to-server) |

## Ringkasan

- Halaman pengguna: **57 route** (halaman publik, detail, booking, auth, akun)
- Endpoint AJAX/API pendukung: **26 route** (15 di root, 9 di `ajax/`, 2 di `api/`)
- Utility/SEO/webhook: **12 route** (11 PHP + `sw.js`)
- Total file PHP frontend di root: **83 file** (+ `sw.js` + 11 endpoint di `ajax/` & `api/`)

Admin (`/admin/*`) tidak termasuk dalam daftar ini.
