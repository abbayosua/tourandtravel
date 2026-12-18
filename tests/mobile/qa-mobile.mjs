// Dogfood mobile frontend: overflow horizontal, tap target, tabel/galeri/form,
// nav hamburger, dan filter. Jalankan dari worktree:
//   node tests/mobile/qa-mobile.mjs
// Env: BASE_URL (default http://127.0.0.1:2401)

import { chromium } from 'playwright';
import fs from 'node:fs';
import { execFileSync } from 'node:child_process';
import path from 'node:path';

const BASE = process.env.QA_BASE_URL || 'http://127.0.0.1:2401';
const WIDTHS = [390, 360];
const OUT = path.resolve('tests/mobile/out');
fs.mkdirSync(OUT, { recursive: true });

function firstId(sql) {
  try {
    const out = execFileSync('mysql', ['-uroot', 'tourandtravel', '-N', '-B', '-e', sql], { encoding: 'utf8' }).trim();
    return out;
  } catch { return ''; }
}
const tourSlug = firstId('SELECT slug FROM tours WHERE is_active=1 ORDER BY id LIMIT 1') || 'tours.php';
const hotelId = firstId('SELECT id FROM hotels WHERE is_active=1 ORDER BY id LIMIT 1');
const postSlug = firstId('SELECT slug FROM posts WHERE status="published" ORDER BY id LIMIT 1');
const attractionSlug = firstId('SELECT slug FROM attractions WHERE is_active=1 ORDER BY id LIMIT 1');

const PAGES = [
  ['home', 'index.php'],
  ['tours', 'tours.php'],
  ['tour-detail', `tour-detail.php?slug=${encodeURIComponent(tourSlug)}`],
  ['hotels', 'hotels.php'],
  ['hotel-detail', hotelId ? `hotel-detail.php?id=${hotelId}` : null],
  ['flights', 'flights.php'],
  ['trains', 'trains.php'],
  ['ferries', 'ferries.php'],
  ['pelni', 'pelni.php'],
  ['attractions', 'attractions.php'],
  ['attraction-detail', attractionSlug ? `attraction-detail.php?slug=${encodeURIComponent(attractionSlug)}` : null],
  ['rental-cars', 'rental-cars.php'],
  ['esim', 'esim.php'],
  ['transfers', 'transfers.php'],
  ['blog', 'blog.php'],
  ['blog-detail', postSlug ? `blog-detail.php?slug=${encodeURIComponent(postSlug)}` : null],
  ['about', 'about.php'],
  ['faq', 'faq.php'],
  ['track', 'track.php'],
  ['destinasi', 'destinasi.php'],
  ['refund-policy', 'refund-policy.php'],
].filter(([, u]) => u);

function auditInPage() {
  const vw = innerWidth;
  const issues = [];
  const clip = (s, n = 50) => String(s || '').replace(/\s+/g, ' ').trim().slice(0, n);
  const vis = (el) => { const cs = getComputedStyle(el); const r = el.getBoundingClientRect(); return cs.display !== 'none' && cs.visibility !== 'hidden' && r.width > 0 && r.height > 0; };
  const inScroll = (el) => !!el.closest('.table-responsive,.overflow-auto,.overflow-x-auto,.carousel,.modal,.dropdown-menu,[style*="overflow-x"],.swiper');

  const over = document.documentElement.scrollWidth - vw;
  if (over > 1) issues.push({ kind: 'page-overflow-x', detail: String(over) });

  const targets = document.querySelectorAll('a,button,input,select,textarea,[role="button"],summary,.filter-chip,.chip');
  for (const el of targets) {
    if (!vis(el) || inScroll(el) || el.closest('.leaflet-container')) continue;
    if (el.matches('input[type=checkbox], input[type=radio]')) continue;
    const r = el.getBoundingClientRect();
    const isNav = !!el.closest('nav,header,footer');
    const isCtrl = ['BUTTON', 'INPUT', 'SELECT', 'TEXTAREA'].includes(el.tagName) || el.classList.contains('btn') || el.getAttribute('role') === 'button' || el.classList.contains('filter-chip') || el.classList.contains('chip') || el.tagName === 'SUMMARY';
    const hasText = (el.innerText || '').trim().length > 0;
    // Teks link biasa bukan "tap target" khusus; fokus kontrol & ikon nav.
    if (!isCtrl && !(isNav && !hasText)) continue;
    if (r.width < 32 || r.height < 32) issues.push({ kind: 'tap-small', detail: `${el.tagName.toLowerCase()}${el.className ? '.' + String(el.className).trim().split(/\s+/).slice(0, 2).join('.') : ''} "${clip(el.innerText || el.getAttribute('aria-label') || el.getAttribute('name'))}" ${Math.round(r.width)}x${Math.round(r.height)}` });
    if (r.right > vw + 1 || r.left < -1) issues.push({ kind: 'target-outside', detail: `${clip(el.innerText || el.name)} l=${Math.round(r.left)} r=${Math.round(r.right)}` });
  }

  const inClip = (el) => { let n = el.parentElement; while (n) { const cs = getComputedStyle(n); if (['hidden', 'auto', 'scroll', 'clip'].includes(cs.overflowX)) return true; n = n.parentElement; } return false; };
  for (const el of document.querySelectorAll('img,iframe,video')) {
    if (!vis(el) || inClip(el)) continue;
    const r = el.getBoundingClientRect();
    if (r.right > vw + 1) issues.push({ kind: 'media-overflow', detail: `${el.tagName} ${clip(el.getAttribute('src'))} r=${Math.round(r.right)}` });
  }

  for (const el of document.querySelectorAll('input[type=text],input[type=email],input[type=date],input[type=number],select,textarea')) {
    if (!vis(el) || inScroll(el)) continue;
    const r = el.getBoundingClientRect();
    if (r.width > vw || r.right > vw + 1) issues.push({ kind: 'form-overflow', detail: `${el.name || el.id} r=${Math.round(r.right)} w=${Math.round(r.width)}` });
  }

  // Konten yang tertutup elemen fixed/sticky (header) saat posisi awal.
  const header = document.querySelector('header,nav.fixed-top,.navbar, .voyage-nav');
  if (header) {
    const hr = header.getBoundingClientRect();
    const main = document.querySelector('main') || document.querySelector('section');
    if (main) {
      const mr = main.getBoundingClientRect();
      if (mr.top < hr.bottom - 2 && hr.height > 0 && getComputedStyle(header).position !== 'static') issues.push({ kind: 'content-under-header', detail: `main.top=${Math.round(mr.top)} header.bottom=${Math.round(hr.bottom)}` });
    }
  }

  const seen = new Set();
  return issues.filter((i) => { const k = i.kind + i.detail; if (seen.has(k)) return false; seen.add(k); return true; });
}

const browser = await chromium.launch();
const ctx = await browser.newContext({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true });
const page = await ctx.newPage();
const report = [];

for (const width of WIDTHS) {
  await page.setViewportSize({ width, height: 844 });
  for (const [name, url] of PAGES) {
    try {
      const r = await page.goto(`${BASE}/${url}`, { waitUntil: 'domcontentloaded', timeout: 45000 });
      // Tunggu stylesheet lokal termuat agar pengukuran tap target tidak balapan.
      await page.waitForFunction(() => [...document.styleSheets].every((s) => { try { return !s.href || s.cssRules.length > 0; } catch { return true; } }), { timeout: 10000 }).catch(() => {});
      await page.waitForTimeout(250);
      if (!r || r.status() >= 400) { report.push({ width, name, issues: [{ kind: 'http', detail: String(r ? r.status() : 'no response') }] }); continue; }
      const issues = await page.evaluate(auditInPage);
      if (issues.length) {
        report.push({ width, name, url, issues });
        await page.screenshot({ path: path.join(OUT, `${width}-${name}.png`) });
      }
    } catch (e) {
      report.push({ width, name, issues: [{ kind: 'error', detail: String(e.message).slice(0, 200) }] });
    }
  }
}

// Nav hamburger harus membuka menu mobile.
try {
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto(`${BASE}/index.php`, { waitUntil: 'domcontentloaded' });
  const toggle = page.locator('[data-bs-toggle="collapse"], .navbar-toggler, [aria-controls*="nav"], .voyage-burger, #navToggle, .menu-toggle').first();
  if (await toggle.count()) {
    await toggle.click();
    await page.waitForTimeout(400);
    const open = await page.locator('#voyageMenu').isVisible().catch(() => false);
    if (!open) report.push({ width: 390, name: 'nav-toggle', issues: [{ kind: 'nav-not-open', detail: 'menu tidak terlihat setelah toggle' }] });
  }
} catch (e) { report.push({ width: 390, name: 'nav-toggle', issues: [{ kind: 'error', detail: e.message }] }); }

await browser.close();
fs.writeFileSync(path.join(OUT, 'qa-mobile.json'), JSON.stringify(report, null, 2));

let total = 0;
for (const r of report) {
  total += r.issues.length;
  console.log(`== ${r.width} ${r.name} (${r.issues.length})`);
  for (const i of r.issues.slice(0, 8)) console.log(`  [${i.kind}] ${i.detail}`);
}
console.log(`\nTotal masalah: ${total} di ${report.length} halaman/lebar. Detail: tests/mobile/out/qa-mobile.json`);
process.exit(total ? 1 : 0);
