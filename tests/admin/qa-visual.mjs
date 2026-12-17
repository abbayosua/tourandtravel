// Dogfood layout admin: deteksi overlap, teks terpotong (clip/ellipsis),
// elemen keluar viewport, tombol mengecil, dan kolom sticky menutupi isi.
// Desktop + mobile untuk semua halaman admin.
//
// Jalankan dari worktree admin:
//   node tests/admin/qa-visual.mjs
// Env: QA_BASE_URL, QA_ADMIN_USER, QA_ADMIN_PASS (lihat README).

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
  .filter((f) => f.endsWith('.php') && !['login.php', 'logout.php', 'appearance.php'].includes(f))
  .sort();
const WIDTHS = [1920, 1440, 1280, 768, 390];

async function login(page) {
  await page.goto(`${BASE}/admin/login.php`);
  await page.fill('input[name="username"]', USER);
  await page.fill('input[name="password"]', PASS);
  await Promise.all([page.waitForURL(/dashboard\.php/), page.click('button[type="submit"]')]);
}

// Audit dijalankan di browser. Mengembalikan daftar masalah {kind, sel, text, detail}.
function auditInPage() {
  const vw = window.innerWidth;
  const vh = window.innerHeight;
  const issues = [];
  const clip = (s, n = 70) => (s || '').replace(/\s+/g, ' ').trim().slice(0, n);
  const visible = (el) => {
    const cs = getComputedStyle(el);
    const r = el.getBoundingClientRect();
    return cs.display !== 'none' && cs.visibility !== 'hidden' && r.width > 0 && r.height > 0;
  };
  const inOffcanvas = (el) => {
    const sb = document.getElementById('adminSidebar');
    if (!sb || !el.closest('#adminSidebar')) return false;
    return sb.getBoundingClientRect().right <= 1; // sidebar tersembunyi di mobile
  };
  const desc = (el) => el.tagName.toLowerCase() + (el.id ? '#' + el.id : '') + (el.className && typeof el.className === 'string' ? '.' + el.className.trim().split(/\s+/).slice(0, 2).join('.') : '');

  if (document.documentElement.scrollWidth > vw + 1) {
    issues.push({ kind: 'page-overflow-x', sel: 'html', detail: `${document.documentElement.scrollWidth}>${vw}` });
  }

  const textEls = document.querySelectorAll('td,th,.btn,.badge,label,h1,h2,h3,h4,h5,h6,.nav-link,.dropdown-item,p,.small,.form-label,.card-title,.fw-bold,.fw-semibold');
  for (const el of textEls) {
    if (!visible(el) || inOffcanvas(el)) continue;
    const cs = getComputedStyle(el);
    const txt = (el.innerText || el.textContent || '').trim();
    if (!txt) continue;
    // Sel tabel: bandingkan isi vs kotak sel.
    const clippedX = el.scrollWidth > el.clientWidth + 1;
    const hides = cs.overflowX === 'hidden' || cs.overflow === 'hidden' || cs.textOverflow === 'ellipsis';
    if (clippedX && hides && ['TD', 'TH'].includes(el.tagName)) {
      issues.push({ kind: 'cell-clip', sel: desc(el), text: clip(txt), detail: `${el.scrollWidth}>${el.clientWidth}` });
    } else if (clippedX && ['TD', 'TH'].includes(el.tagName) && !hides) {
      // Teks meluber keluar sel (menimpa kolom sebelah) walau tidak di-clip.
      issues.push({ kind: 'cell-overflow', sel: desc(el), text: clip(txt), detail: `${el.scrollWidth}>${el.clientWidth}` });
    } else if (clippedX && hides && el.classList.contains('btn')) {
      issues.push({ kind: 'btn-clip', sel: desc(el), text: clip(txt), detail: `${el.scrollWidth}>${el.clientWidth}` });
    } else if (cs.textOverflow === 'ellipsis' && clippedX && txt.length > 3) {
      issues.push({ kind: 'ellipsis', sel: desc(el), text: clip(txt), detail: `${el.scrollWidth}>${el.clientWidth}` });
    } else if (el.scrollHeight > el.clientHeight + 2 && cs.overflowY === 'hidden' && ['TD', 'TH'].includes(el.tagName) && el.clientHeight > 0) {
      issues.push({ kind: 'cell-clip-y', sel: desc(el), text: clip(txt), detail: `${el.scrollHeight}>${el.clientHeight}` });
    }
  }

  for (const el of document.querySelectorAll('.btn,button,[role="button"]')) {
    if (!visible(el) || inOffcanvas(el)) continue;
    const r = el.getBoundingClientRect();
    if (r.width < 20 || r.height < 16) issues.push({ kind: 'btn-tiny', sel: desc(el), text: clip(el.innerText), detail: `${Math.round(r.width)}x${Math.round(r.height)}` });
    if ((r.right > vw + 1 || r.left < -1) && !el.closest('.table-responsive')) {
      issues.push({ kind: 'btn-outside', sel: desc(el), text: clip(el.innerText), detail: `l=${Math.round(r.left)} r=${Math.round(r.right)} vw=${vw}` });
    }
  }

  // Overlap antar kontrol di sel aksi.
  for (const cell of document.querySelectorAll('.table-action,.col-action')) {
    const kids = [...cell.querySelectorAll(':scope > a, :scope > button, :scope > form, :scope > details, :scope > summary')].filter(visible);
    for (let i = 0; i < kids.length; i++) {
      for (let j = i + 1; j < kids.length; j++) {
        const a = kids[i].getBoundingClientRect();
        const b = kids[j].getBoundingClientRect();
        if (a.left < b.right - 0.5 && b.left < a.right - 0.5 && a.top < b.bottom - 0.5 && b.top < a.bottom - 0.5) {
          issues.push({ kind: 'action-overlap', sel: desc(cell), text: `${clip(kids[i].innerText)} x ${clip(kids[j].innerText)}` });
        }
      }
    }
  }

  // Kolom sticky tidak boleh menutupi isi sel lain (sampel titik di dalam area scroll).
  for (const wrap of document.querySelectorAll('.table-responsive')) {
    const wr = wrap.getBoundingClientRect();
    const rows = wrap.querySelectorAll('tbody tr');
    for (let i = 0; i < Math.min(rows.length, 10); i++) {
      for (const td of rows[i].children) {
        const r = td.getBoundingClientRect();
        if (r.height === 0 || r.width === 0) continue;
        for (const fx of [0.2, 0.5, 0.8]) {
          const x = r.left + r.width * fx;
          const y = r.top + r.height / 2;
          if (x < wr.left || x > wr.right || y < wr.top || y > wr.bottom || y < 0 || y > vh || x < 0 || x > vw) continue;
          const top = document.elementFromPoint(x, y);
          if (top && !td.contains(top)) {
            issues.push({ kind: 'cell-occluded', sel: desc(td), text: clip(td.innerText), detail: `oleh ${desc(top)}` });
            break;
          }
        }
      }
    }
  }

  // Dedup + batasi.
  const seen = new Set();
  const out = [];
  for (const it of issues) {
    const k = [it.kind, it.sel, it.text, it.detail].join('|');
    if (seen.has(k)) continue;
    seen.add(k);
    out.push(it);
  }
  return out;
}

// Halaman edit butuh id nyata dari DB lokal.
function firstId(table) {
  try {
    return execFileSync('mysql', ['-uroot', 'tourandtravel', '-N', '-B', '-e', `SELECT id FROM ${table} ORDER BY id LIMIT 1`], { encoding: 'utf8' }).trim();
  } catch { return ''; }
}
const PARAM_PAGES = {
  'tour-edit.php': 'tours',
  'hotel-edit.php': 'hotels',
  'hotel-rooms.php': 'hotels',
  'attraction-edit.php': 'attractions',
  'esim-edit.php': 'connectivity_products',
  'train-edit.php': 'trains',
  'transfer-edit.php': 'transfers',
  'flight-edit.php': 'flights',
  'ferry-edit.php': 'ferries',
  'rental-car-edit.php': 'rental_cars',
  'post-edit.php': 'posts',
  'faq-edit.php': 'faq_items',
  'faq-category-edit.php': 'faq_categories',
  'hero-slide-edit.php': 'hero_slides',
};

const browser = await chromium.launch();
const ctx = await browser.newContext({ viewport: { width: 1920, height: 1080 } });
const page = await ctx.newPage();
await login(page);

const report = [];
async function crawl(width, dark) {
  await page.setViewportSize({ width, height: 900 });
  for (const file of PAGES) {
    if (file === 'wa-test.php') continue;
    const paramId = PARAM_PAGES[file] ? firstId(PARAM_PAGES[file]) : '';
    if (PARAM_PAGES[file] && !paramId) continue;
    const url = `${BASE}/admin/${file}${paramId ? `?id=${paramId}` : ''}`;
    await page.goto(url, { waitUntil: 'domcontentloaded' });
    if (dark) await page.evaluate(() => document.documentElement.setAttribute('data-theme', 'dark'));
    await page.waitForTimeout(120);
    const issues = await page.evaluate(auditInPage);
    if (issues.length) report.push({ width, dark, page: file, issues });
  }
}
for (const width of WIDTHS) await crawl(width, false);
for (const width of [1920, 390]) await crawl(width, true);

await browser.close();
fs.writeFileSync(path.join(OUT, 'qa-visual.json'), JSON.stringify(report, null, 2));

let total = 0;
for (const r of report) {
  total += r.issues.length;
  console.log(`== ${r.width}px ${r.dark ? 'dark ' : ''}${r.page} (${r.issues.length})`);
  for (const it of r.issues.slice(0, 8)) console.log(`  [${it.kind}] ${it.sel} :: ${it.text} ${it.detail ? '(' + it.detail + ')' : ''}`);
}
console.log(`\nTotal masalah: ${total} di ${report.length} halaman/lebar. Detail: tests/admin/out/qa-visual.json`);
process.exit(total ? 1 : 0);
