// Dogfood aksesibilitas, fokus, kontras, performa, empty state, dan error state
// untuk seluruh route admin.
//
// Jalankan dari worktree admin:
//   node tests/admin/qa-a11y.mjs

import { chromium } from 'playwright';
import { execFileSync } from 'node:child_process';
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

function firstId(table) {
  try {
    return execFileSync('mysql', ['-uroot', 'tourandtravel', '-N', '-B', '-e', `SELECT id FROM ${table} ORDER BY id LIMIT 1`], { encoding: 'utf8' }).trim();
  } catch { return ''; }
}
const PARAM_PAGES = {
  'tour-edit.php': 'tours', 'hotel-edit.php': 'hotels', 'hotel-rooms.php': 'hotels',
  'attraction-edit.php': 'attractions', 'esim-edit.php': 'connectivity_products',
  'train-edit.php': 'trains', 'transfer-edit.php': 'transfers', 'flight-edit.php': 'flights',
  'ferry-edit.php': 'ferries', 'rental-car-edit.php': 'rental_cars', 'post-edit.php': 'posts',
  'faq-edit.php': 'faq_items', 'faq-category-edit.php': 'faq_categories', 'hero-slide-edit.php': 'hero_slides',
};

const issues = [];
function add(page, kind, detail) { issues.push({ page, kind, detail: String(detail).slice(0, 300) }); }

async function login(page) {
  await page.goto(`${BASE}/admin/login.php`);
  await page.fill('input[name="username"]', USER);
  await page.fill('input[name="password"]', PASS);
  await Promise.all([page.waitForURL(/dashboard\.php/), page.click('button[type="submit"]')]);
}

function auditInPage() {
  const res = { contrast: [], imgNoAlt: [], btnNoName: [], inputNoLabel: [], perf: null };
  const vw = window.innerWidth, vh = window.innerHeight;
  const vis = (el) => {
    const cs = getComputedStyle(el); const r = el.getBoundingClientRect();
    return cs.display !== 'none' && cs.visibility !== 'hidden' && r.width > 0 && r.height > 0 && r.bottom > 0 && r.top < vh && r.right > 0 && r.left < vw;
  };
  const desc = (el) => el.tagName.toLowerCase() + (el.id ? '#' + el.id : '') + (typeof el.className === 'string' && el.className ? '.' + el.className.trim().split(/\s+/).slice(0, 2).join('.') : '');
  const txt = (el) => (el.innerText || el.textContent || '').replace(/\s+/g, ' ').trim().slice(0, 60);

  const parse = (c) => { const m = String(c).match(/rgba?\(([\d.]+),\s*([\d.]+),\s*([\d.]+)(?:,\s*([\d.]+))?\)/); return m ? [+m[1], +m[2], +m[3], m[4] === undefined ? 1 : +m[4]] : null; };
  const lum = ([r, g, b]) => { const f = (v) => { v /= 255; return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4); }; return 0.2126 * f(r) + 0.7152 * f(g) + 0.0722 * f(b); };
  const ratio = (a, b) => { const l1 = lum(a), l2 = lum(b); return (Math.max(l1, l2) + 0.05) / (Math.min(l1, l2) + 0.05); };
  const bgOf = (el) => {
    // Komposit semua lapisan background (termasuk rgba) dari root ke elemen,
    // supaya mode gelap dengan kartu transparan tidak dihitung sebagai putih.
    const layers = [];
    let n = el;
    while (n) {
      const cs = getComputedStyle(n);
      if (cs.backgroundImage && cs.backgroundImage !== 'none') return null;
      const c = parse(cs.backgroundColor);
      if (c && c[3] > 0) layers.push(c);
      n = n.parentElement;
    }
    let bg = [255, 255, 255, 1];
    for (let i = layers.length - 1; i >= 0; i--) {
      const c = layers[i];
      const a = c[3];
      bg = [c[0] * a + bg[0] * (1 - a), c[1] * a + bg[1] * (1 - a), c[2] * a + bg[2] * (1 - a), 1];
    }
    return bg;
  };

  for (const el of document.querySelectorAll('#adminContent *')) {
    if (!vis(el)) continue;
    const cs = getComputedStyle(el);
    if (el.tagName === 'IMG' && !el.hasAttribute('alt')) res.imgNoAlt.push(desc(el));
    if (['BUTTON', 'A'].includes(el.tagName)) {
      const name = (el.getAttribute('aria-label') || el.getAttribute('title') || txt(el) || '').trim();
      if (!name) res.btnNoName.push(desc(el));
    }
    if (['INPUT', 'SELECT', 'TEXTAREA'].includes(el.tagName) && !['hidden', 'submit', 'button', 'checkbox', 'radio', 'file'].includes(el.type || '')) {
      const id = el.id;
      const has = (id && document.querySelector(`label[for="${CSS.escape(id)}"]`)) || el.closest('label') || el.getAttribute('aria-label') || el.getAttribute('aria-labelledby') || el.getAttribute('placeholder') || el.getAttribute('title');
      if (!has) res.inputNoLabel.push(desc(el) + '[' + (el.name || '') + ']');
    }
    // Kontras teks
    const hasText = [...el.childNodes].some((n) => n.nodeType === 3 && n.textContent.trim().length > 1);
    if (!hasText) continue;
    const fg = parse(cs.color);
    const bg = bgOf(el);
    if (!fg || !bg) continue;
    const fs = parseFloat(cs.fontSize);
    const bold = parseInt(cs.fontWeight, 10) >= 700;
    const large = fs >= 24 || (fs >= 18.66 && bold);
    const need = large ? 3 : 4.5;
    const rr = ratio(fg, bg);
    if (rr < need - 0.05) res.contrast.push({ sel: desc(el), text: txt(el), ratio: Math.round(rr * 100) / 100, need });
  }
  const nav = performance.getEntriesByType('navigation')[0];
  res.perf = nav ? { dcl: Math.round(nav.domContentLoadedEventEnd), load: Math.round(nav.loadEventEnd), nodes: document.querySelectorAll('*').length } : null;
  return res;
}

const browser = await chromium.launch();
const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
const page = await ctx.newPage();
await login(page);

const perf = [];
for (const file of PAGES) {
  if (file === 'wa-test.php') continue;
  if (file === 'logout.php') continue;
  const paramId = PARAM_PAGES[file] ? firstId(PARAM_PAGES[file]) : '';
  if (PARAM_PAGES[file] && !paramId) continue;
  const url = `${BASE}/admin/${file}${paramId ? `?id=${paramId}` : ''}`;
  const r = await page.goto(url, { waitUntil: 'domcontentloaded' });
  await page.waitForTimeout(150);
  if (!r || r.status() >= 400) { add(file, 'http', r ? r.status() : 'no response'); continue; }
  const a = await page.evaluate(auditInPage);
  for (const c of a.contrast.slice(0, 12)) add(file, 'contrast', `${c.sel} "${c.text}" ${c.ratio}<${c.need}`);
  for (const s of a.imgNoAlt.slice(0, 5)) add(file, 'img-no-alt', s);
  for (const s of a.btnNoName.slice(0, 5)) add(file, 'button-no-name', s);
  for (const s of a.inputNoLabel.slice(0, 5)) add(file, 'input-no-label', s);
  if (a.perf) perf.push({ page: file, ...a.perf });
}

// Dark mode: kontras teks desktop (1440) dan mobile (390).
for (const darkWidth of [1920, 1440, 1280, 768, 390]) {
  await page.setViewportSize({ width: darkWidth, height: 900 });
  for (const file of PAGES) {
    if (['wa-test.php', 'logout.php'].includes(file)) continue;
    const paramId = PARAM_PAGES[file] ? firstId(PARAM_PAGES[file]) : '';
    if (PARAM_PAGES[file] && !paramId) continue;
    const url = `${BASE}/admin/${file}${paramId ? `?id=${paramId}` : ''}`;
    const r = await page.goto(url, { waitUntil: 'domcontentloaded' });
    await page.addStyleTag({ content: '*{transition:none!important;animation:none!important}' });
    await page.evaluate(() => document.documentElement.setAttribute('data-theme', 'dark'));
    await page.waitForTimeout(150);
    if (!r || r.status() >= 400) continue;
    const a = await page.evaluate(auditInPage);
    for (const c of a.contrast.slice(0, 12)) add(file, `dark-contrast-${darkWidth}`, `${c.sel} "${c.text}" ${c.ratio}<${c.need}`);
  }
}

// Anggaran performa halaman berat (DCL, ms).
const budget = { 'bookings.php': 1500, 'tours.php': 1500, 'analytics.php': 1500, 'accounting.php': 1500, 'sales-report.php': 1500, 'dashboard.php': 1500, 'hotels.php': 1500, 'wa-settings.php': 3000 };
for (const p of perf) {
  if (budget[p.page] && p.dcl > budget[p.page]) add(p.page, 'slow', `dcl=${p.dcl}ms > ${budget[p.page]}ms`);
}

// Fokus keyboard: setiap elemen yang menerima Tab harus punya indikator fokus
// dan tidak boleh berada di area tersembunyi (sidebar off-canvas mobile).
async function checkFocus(file, width, steps) {
  await page.setViewportSize({ width, height: 900 });
  await page.goto(`${BASE}/admin/${file}`, { waitUntil: 'domcontentloaded' });
  await page.evaluate(() => document.body.focus());
  for (let i = 0; i < steps; i++) {
    await page.keyboard.press('Tab');
    const f = await page.evaluate(() => {
      const el = document.activeElement;
      if (!el || el === document.body) return null;
      const cs = getComputedStyle(el);
      const r = el.getBoundingClientRect();
      const has = (cs.outlineStyle !== 'none' && parseFloat(cs.outlineWidth) > 0) || cs.boxShadow !== 'none';
      return { tag: el.tagName, id: el.id, cls: String(el.className).slice(0, 50), text: (el.innerText || el.getAttribute('aria-label') || '').trim().slice(0, 30), has, visible: r.width > 0 && r.height > 0, x: Math.round(r.left), y: Math.round(r.top) };
    });
    if (!f) continue;
    if (!f.has) add(file, 'focus-no-indicator', `${width}px ${f.tag}${f.id ? '#' + f.id : ''}.${f.cls} "${f.text}"`);
    if (!f.visible || f.x < 0 || f.y < 0) add(file, 'focus-offscreen', `${width}px ${f.tag}.${f.cls} "${f.text}" @${f.x},${f.y}`);
  }
}
for (const file of ['dashboard.php', 'bookings.php', 'tours.php']) await checkFocus(file, 1440, 25);
await checkFocus('dashboard.php', 390, 15);

// Empty state: pencarian tanpa hasil harus jujur, bukan tabel kosong tanpa pesan.
for (const file of ['bookings.php', 'tours.php', 'hotels.php', 'attractions.php', 'flights.php', 'ferries.php', 'trains.php', 'transfers.php', 'rental-cars.php', 'esim.php', 'promo-codes.php', 'posts.php', 'faq.php', 'nav-menus.php', 'collections.php']) {
  await page.goto(`${BASE}/admin/${file}`, { waitUntil: 'domcontentloaded' });
  if (!(await page.locator('input[name="q"]').count())) continue;
  await page.goto(`${BASE}/admin/${file}?q=zzzz_no_match_zz`, { waitUntil: 'domcontentloaded' });
  const body = await page.locator('body').innerText();
  const empty = /(Tidak ada|Belum ada|tidak ditemukan|No .*(found|results?|data))/i.test(body);
  if (!empty) add(file, 'empty-state', 'tidak ada pesan kosong saat pencarian tanpa hasil');
}

// Error state: id tidak ada harus redirect/pesan jelas, bukan 500/fatal.
for (const [file, table] of Object.entries(PARAM_PAGES)) {
  if (!firstId(table)) continue;
  const r = await page.goto(`${BASE}/admin/${file}?id=99999999`, { waitUntil: 'domcontentloaded' });
  const body = await page.locator('body').innerText().catch(() => '');
  if ((r && r.status() >= 500) || /(Fatal error|Uncaught|SQLSTATE)/.test(body)) add(file, 'bad-id-crash', `HTTP ${r ? r.status() : '?'}`);
  else if (page.url().includes(file) && !/(tidak ditemukan|tidak ada|not found|invalid)/i.test(body)) add(file, 'bad-id-silent', 'tetap di halaman edit tanpa pesan error');
}

await browser.close();

perf.sort((a, b) => b.dcl - a.dcl);
const slow = perf.filter((p) => p.dcl > 3000 || p.nodes > 8000);
fs.writeFileSync(path.join(OUT, 'qa-a11y.json'), JSON.stringify({ issues, perf }, null, 2));

const byKind = {};
for (const i of issues) byKind[i.kind] = (byKind[i.kind] || 0) + 1;
console.log('Perf terberat:', perf.slice(0, 5).map((p) => `${p.page} dcl=${p.dcl}ms nodes=${p.nodes}`).join(' | '));
console.log('Kategori masalah:', byKind);
for (const i of issues.slice(0, 40)) console.log(`  [${i.kind}] ${i.page}: ${i.detail}`);
console.log(`\nTotal masalah: ${issues.length}. Detail: tests/admin/out/qa-a11y.json`);
process.exit(issues.length ? 1 : 0);
