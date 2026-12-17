// QA otomatis panel admin: login, jelajah semua halaman, deteksi error JS/PHP,
// dan deteksi overlap kolom tabel Booking (STATUS/QTY/Kontak/Aksi catatan+hapus).
//
// Jalankan dari worktree admin:
//   NODE_PATH=/path/ke/node_modules/utama node tests/admin/qa-admin.mjs
// Env:
//   QA_BASE_URL  default http://127.0.0.1:2401
//   QA_ADMIN_USER / QA_ADMIN_PASS  default qa-admin / qa-pass-123

import { chromium } from 'playwright';
import fs from 'node:fs';
import path from 'node:path';

const BASE = process.env.QA_BASE_URL || 'http://127.0.0.1:2401';
const USER = process.env.QA_ADMIN_USER || 'qa-admin';
const PASS = process.env.QA_ADMIN_PASS || 'qa-pass-123';
const OUT = path.resolve('tests/admin/out');
fs.mkdirSync(OUT, { recursive: true });

const PAGES = fs
  .readdirSync(path.resolve('admin'))
  .filter((f) => f.endsWith('.php') && !['login.php', 'logout.php'].includes(f))
  .sort();
const SKIP = new Set(['appearance.php']); // disembunyikan sengaja

const IGNORE_CONSOLE = [
  /favicon/i,
  /net::ERR_/i, // aset CDN eksternal saat offline bukan bug halaman
  /Failed to load resource/i,
  /cdn\.jsdelivr/i,
];

const errors = [];

function record(page, kind, text) {
  errors.push({ page, kind, text: String(text).slice(0, 500) });
}

function overlap(a, b) {
  if (!a || !b) return false;
  return a.left < b.right - 0.5 && b.left < a.right - 0.5 && a.top < b.bottom - 0.5 && b.top < a.bottom - 0.5;
}

async function login(page) {
  await page.goto(`${BASE}/admin/login.php`, { waitUntil: 'domcontentloaded' });
  await page.fill('input[name="username"]', USER);
  await page.fill('input[name="password"]', PASS);
  await Promise.all([page.waitForURL(/dashboard\.php/), page.click('button[type="submit"]')]);
}

async function auditPage(page, file) {
  const url = `${BASE}/admin/${file}`;
  const pageErrors = [];
  const consoleErrors = [];
  const onPageError = (e) => pageErrors.push(e.message);
  const onConsole = (m) => {
    if (m.type() !== 'error') return;
    const t = m.text();
    if (IGNORE_CONSOLE.some((r) => r.test(t))) return;
    consoleErrors.push(t);
  };
  page.on('pageerror', onPageError);
  page.on('console', onConsole);
  let res;
  try {
    res = await page.goto(url, { waitUntil: 'domcontentloaded', timeout: 30000 });
  } catch (e) {
    record(file, 'navigate', e.message);
  }
  await page.waitForTimeout(250);
  const body = await page.locator('body').innerText().catch(() => '');
  for (const m of body.matchAll(/(Fatal error|Warning|Deprecated|Notice|Uncaught [A-Za-z]+)[^\n]{0,200}/g)) {
    record(file, 'php', m[0]);
  }
  if (res && res.status() >= 400) record(file, 'http', `HTTP ${res.status()}`);
  for (const e of pageErrors) record(file, 'js', e);
  for (const e of consoleErrors) record(file, 'console', e);
  page.off('pageerror', onPageError);
  page.off('console', onConsole);

  // ID ganda merusak modal/label JS.
  const dupIds = await page.evaluate(() => {
    const seen = new Set();
    const dup = new Set();
    for (const el of document.querySelectorAll('[id]')) {
      if (seen.has(el.id)) dup.add(el.id);
      seen.add(el.id);
    }
    return [...dup];
  });
  for (const id of dupIds) record(file, 'dup-id', id);

  // Link internal yang menunjuk file tidak ada (tanpa mengeksekusi link mutasi).
  const hrefs = await page.evaluate(() =>
    [...document.querySelectorAll('a[href]')].map((a) => a.getAttribute('href')).filter(Boolean)
  );
  for (const href of new Set(hrefs)) {
    if (/^(#|javascript:|mailto:|tel:|https?:)/i.test(href)) continue;
    let p = href.split(/[?#]/)[0];
    if (!p || p.endsWith('logout.php')) continue;
    if (!p.endsWith('.php') && !p.endsWith('.html')) continue;
    if (p.startsWith('/')) p = p.slice(1);
    else p = path.posix.join('admin', p);
    const target = path.resolve(p);
    if (!target.startsWith(path.resolve('.'))) continue;
    if (!fs.existsSync(target)) record(file, 'dead-link', href);
  }

  // Gambar/aset internal yang 404 (thumbnail rusak).
  const srcs = await page.evaluate(() =>
    [...document.querySelectorAll('img[src]')].map((i) => i.getAttribute('src')).filter(Boolean)
  );
  for (const src of new Set(srcs)) {
    if (/^(data:|https?:)/i.test(src)) continue;
    const abs = new URL(src, url).href;
    const r = await page.request.get(abs).catch(() => null);
    if (r && r.status() >= 400) record(file, 'broken-img', `${src} → ${r.status()}`);
  }
}

async function auditBookingsOverlap(page, width) {
  await page.setViewportSize({ width, height: 900 });
  await page.goto(`${BASE}/admin/bookings.php`, { waitUntil: 'networkidle' });
  const rows = await page.locator('.booking-table tbody tr').count();
  const bad = [];
  for (let i = 0; i < Math.min(rows, 15); i++) {
    const row = page.locator('.booking-table tbody tr').nth(i);
    const boxes = {};
    for (const [name, sel] of [
      ['statusCell', '.col-status'],
      ['contactCell', '.col-contact'],
      ['actionCell', '.col-action'],
      ['statusPill', '.col-status .badge'],
      ['statusMenu', '.col-action summary'],
      ['noteBtn', '.col-action button[data-bs-target^="#noteModal"]'],
      ['deleteBtn', '.col-action form button.btn-danger'],
    ]) {
      const el = row.locator(sel).first();
      boxes[name] = (await el.count()) ? await el.boundingBox() : null;
    }
    const pairs = [
      ['statusPill', 'statusMenu'],
      ['statusPill', 'noteBtn'],
      ['statusPill', 'deleteBtn'],
      ['statusCell', 'actionCell'],
      ['contactCell', 'actionCell'],
      ['statusMenu', 'noteBtn'],
      ['noteBtn', 'deleteBtn'],
    ];
    for (const [a, b] of pairs) {
      if (overlap(boxes[a], boxes[b])) bad.push({ row: i + 1, pair: `${a} x ${b}` });
    }
    // Tombol harus punya ukuran nyata (bukan 0x0 / terpotong)
    for (const k of ['statusMenu', 'noteBtn', 'deleteBtn']) {
      const b = boxes[k];
      if (!b || b.width < 12 || b.height < 12) bad.push({ row: i + 1, pair: `${k} tidak utuh`, box: b });
    }
    // Isi kolom Aksi tidak boleh meluber keluar sel (menutupi STATUS/Kontak).
    const ac = boxes.actionCell;
    if (ac) {
      for (const k of ['statusMenu', 'noteBtn', 'deleteBtn']) {
        const b = boxes[k];
        if (!b) continue;
        if (b.left < ac.left - 0.5 || b.right > ac.right + 0.5 || b.top < ac.top - 0.5 || b.bottom > ac.bottom + 0.5) {
          bad.push({ row: i + 1, pair: `${k} keluar sel aksi`, box: b, cell: ac });
        }
      }
    }
    const sc = boxes.statusCell;
    if (sc && boxes.statusPill) {
      const b = boxes.statusPill;
      if (b.left < sc.left - 0.5 || b.right > sc.right + 0.5) bad.push({ row: i + 1, pair: 'statusPill keluar sel status' });
    }
  }
  // Okulasi: titik sampel di tiap sel harus tetap milik sel itu, baik saat
  // tabel di posisi awal maupun digeser penuh (kolom sticky rawan menutupi).
  const occluded = await page.evaluate(() => {
    const wrap = document.querySelector('.table-responsive');
    const res = [];
    function scan(tag) {
      document.querySelectorAll('.booking-table tbody tr').forEach((tr, idx) => {
        if (idx >= 15) return;
        for (const [name, sel] of [
          ['qty', 'td:nth-child(7)'],
          ['contact', '.col-contact'],
          ['status', '.col-status'],
          ['action', '.col-action'],
        ]) {
          const el = tr.querySelector(sel);
          if (!el) continue;
          const r = el.getBoundingClientRect();
          for (const fx of [0.15, 0.5, 0.85]) {
            const x = r.left + r.width * fx;
            const y = r.top + r.height / 2;
            const wr = wrap ? wrap.getBoundingClientRect() : null;
            if (x < 0 || x > window.innerWidth || y < 0 || y > window.innerHeight) continue;
            if (wr && (x < wr.left || x > wr.right || y < wr.top || y > wr.bottom)) continue;
            const top = document.elementFromPoint(x, y);
            if (!top || !el.contains(top)) {
              res.push({ row: idx + 1, tag, name, top: top ? String(top.className || top.tagName) : 'null' });
              break;
            }
          }
        }
      });
    }
    scan('awal');
    if (wrap) {
      wrap.scrollLeft = wrap.scrollWidth;
      scan('scroll');
      wrap.scrollLeft = 0;
    }
    return res;
  });
  for (const o of occluded) bad.push({ row: o.row, pair: `${o.name} tertutup (${o.tag})`, by: o.top.slice(0, 80) });
  // Horizontal scroll: pastikan total lebar konten tidak memaksa overlap sticky
  const scroll = await page.evaluate(() => {
    const el = document.querySelector('.table-responsive');
    return el ? { scrollWidth: el.scrollWidth, clientWidth: el.clientWidth } : null;
  });
  return { width, rows, bad, scroll };
}

const browser = await chromium.launch();
const ctx = await browser.newContext({ viewport: { width: 1920, height: 1080 } });
const page = await ctx.newPage();
await login(page);
const QA_LANG = process.env.QA_LANG || '';
if (QA_LANG) await page.goto(`${BASE}/admin/dashboard.php?lang=${encodeURIComponent(QA_LANG)}`);

for (const file of PAGES) {
  if (SKIP.has(file)) continue;
  await auditPage(page, file);
}

const overlaps = [];
for (const w of [1920, 1440, 1280, 768, 390]) {
  overlaps.push(await auditBookingsOverlap(page, w));
}

await page.setViewportSize({ width: 1920, height: 1080 });
await page.goto(`${BASE}/admin/bookings.php`, { waitUntil: 'networkidle' });
await page.screenshot({ path: path.join(OUT, 'bookings-1920.png'), fullPage: false });

await browser.close();

const report = { base: BASE, pages: PAGES.length, errors, overlaps };
fs.writeFileSync(path.join(OUT, 'qa-admin.json'), JSON.stringify(report, null, 2));

let fail = 0;
if (errors.length) {
  fail++;
  console.log(`ERROR halaman (${errors.length}):`);
  for (const e of errors) console.log(`  [${e.kind}] ${e.page}: ${e.text}`);
} else {
  console.log(`Halaman: ${PAGES.length} bersih (tanpa PHP/JS error).`);
}
for (const o of overlaps) {
  const n = o.bad.length;
  if (n) fail++;
  console.log(`Booking overlap @${o.width}px: ${n ? n + ' masalah' : 'bersih'} (baris ${o.rows})`);
  for (const b of o.bad.slice(0, 10)) console.log(`  baris ${b.row}: ${b.pair}`);
}
process.exit(fail ? 1 : 0);
