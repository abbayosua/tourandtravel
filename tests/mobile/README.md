# QA Mobile Frontend

Dogfood mobile untuk halaman publik: overflow horizontal, tap target, form,
tabel/galeri, media, sticky header, dan toggle menu.

```bash
# Server lokal dari worktree (default http://127.0.0.1:2401)
node tests/mobile/qa-mobile.mjs

# Arahkan ke domain lain (mis. demo):
QA_BASE_URL=https://demo.tourandtravel.web.id node tests/mobile/qa-mobile.mjs
```

Catatan: jangan memakai variabel `BASE_URL` dari environment shell (di mesin ini
terisi domain produksi); script membaca `QA_BASE_URL`.

Hasil JSON + screenshot halaman bermasalah: `tests/mobile/out/` (diabaikan git).
