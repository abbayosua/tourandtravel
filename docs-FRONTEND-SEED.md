# Frontend seed & smoke (Batch Frontend 1)

## Menjalankan cek otomatis
```bash
node tests/frontend-smoke.mjs https://demo.tourandtravel.web.id
node tests/frontend-smoke.mjs https://tourandtravel.web.id
# lokal:
node tests/frontend-smoke.mjs http://localhost:8100
```
Cek: `/version.php` (commit aktif), 11 halaman kunci HTTP 200, statistik canonical
(20 Paket Tour / 101 Pelanggan / 11 Destinasi / 7 Tahun), tanpa klaim 2M+,
Promo Kilat persen+coret, `tours.php?promo=1` tidak kosong & bukan 500,
harga peta Ibis = heading kamar, galeri utama = thumbnail pertama, lightbox
memuat gambar, nav PELNI+KAI, dan tanpa overflow horizontal mobile di
`/`, `/hotels.php`, `/tours.php`, `/track.php`.

## Seed data tes frontend
```bash
php database/seed-frontend-demo.php
```
Idempoten. Mengisi `tours.original_price` (harga acuan tampilan, BUKAN harga
transaksi) pada 3 tour aktif pertama bila kosong agar Promo Kilat punya
persen + harga coret nyata, dan menandai 3 hotel termurah `best_seller=1`
bila belum ada. Aman diulang; tidak menyentuh harga booking.

## Endpoint versi
`GET /version.php` → JSON `{domain, commit, short, branch, time}`,
format sama di demo dan domain utama.
