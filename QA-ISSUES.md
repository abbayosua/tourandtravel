# QA Issues — Laporan Dogfooding Admin Tour and Travel

Sumber: `/Users/user/Downloads/tourandtravel-admin-qa-report.pdf`
Tanggal uji: Minggu, 7 Desember 2026, 10:01-10:37 WIB (dua putaran, satu sesi)
Akun: admin (Superadmin) — Cakupan: 35 halaman sidebar + halaman publik
Data uji: awalan QA-TEST-47

## FATAL (4) — fitur putus total / error tampil ke layar

- [x] F1 – Tambah Hotel tidak bisa: halaman tujuannya tidak ada (`141bc5d`)
- [x] F2 – Tambah Flight tidak bisa: halaman tujuannya tidak ada (`141bc5d`)
- [x] F3 – Simpan Transfer crash: error database mentah tampil ke layar (`141bc5d`)
- [x] F4 – Push Notifications: tab bahasa berisi peringatan PHP (`141bc5d`)

## HIGH (12) — hitungan salah, keamanan, data tercemar

- [ ] H1 – Tiga sumber, tiga total booking yang berbeda
- [ ] H2 – "Conversion 100%" dan rata-rata order Dashboard salah hitung
- [ ] H3 – Revenue Rp 154,9 juta tidak ditopang catatan pembayaran
- [ ] H4 – Hotel API "active" tetapi tes live gagal
- [ ] H5 – Status koneksi WhatsApp tidak pernah selesai dimuat
- [ ] H6 – Kredensial dan token tampil terbuka (plaintext)
- [ ] H7 – Delete/Toggle tidak bereaksi (BELUM TERBUKTI, tes ulang manual)
- [ ] H8 – "Run Check" Price Alerts tidak melakukan apa-apa
- [ ] H9 – Data produksi tercemar data pengujian lama
- [ ] H10 – Tour baru langsung tayang di halaman publik
- [ ] H11 – Harga kereta berubah antar-putaran tanpa jejak
- [x] H12 – Logout localhost melempar ke login produksi (`141bc5d`)

## MEDIUM (15) — validasi, konsistensi, kelengkapan fitur

- [ ] M1 – Tour Add: kategori wajib tanpa tanda, harga hilang saat gagal
- [ ] M2 – Train Add menerima data mustahil
- [ ] M3 – Dropdown mengubah data langsung tanpa tombol Save
- [ ] M4 – Ferries dan Rentals tidak punya tombol Add
- [ ] M5 – Tabel besar tanpa pagination
- [ ] M6 – Dropdown "Change Status" booking terpotong dan campur konsep
- [ ] M7 – Urutan daftar acak, tanpa sorting
- [ ] M8 – Item kedaluwarsa tetap berstatus aktif
- [ ] M9 – Email Log: "Sent" sebenarnya hanya tercatat
- [ ] M10 – Live Chat "inactive" padahal Property ID terisi
- [ ] M11 – Identitas brand sisa pengujian (.test, log dev)
- [ ] M12 – Form Add Admin terisi awal kredensial orang lain
- [ ] M13 – Format angka promo tidak konsisten
- [ ] M14 – Typo dan kapitalisasi label berulang
- [ ] M15 – Halaman publik: logo rusak dan klaim tidak sesuai data

## VISUAL (4 grup)

- [ ] V1 – Elemen menumpuk / tumpang tindih (11 sub-temuan)
- [ ] V2 – Button kegedean / tidak proporsional (5 sub-temuan)
- [ ] V3 – Button & elemen tidak presisi (5 sub-temuan)
- [ ] V4 – Layout dan grafik mengganggu keterbacaan
