/**
 * Cek otomatis frontend (headless) untuk satu domain.
 * Pakai: node tests/frontend-smoke.mjs https://demo.tourandtravel.web.id
 *       node tests/frontend-smoke.mjs https://tourandtravel.web.id
 * Butuh: npx playwright (sudah devDependency).
 */
import { chromium } from 'playwright';

const BASE = (process.argv[2] || process.env.SMOKE_BASE || 'http://localhost:8100').replace(/\/$/, '');
const results = [];
const ok = (name, cond, detail = '') => results.push({ name, pass: !!cond, detail });

const br = await chromium.launch();
const pg = await br.newPage({ viewport: { width: 1280, height: 860 } });
pg.on('pageerror', e => results.push({ name: 'pageerror', pass: false, detail: e.message.slice(0, 160) }));

// 1) Endpoint versi publik
try {
  const res = await pg.request.get(BASE + '/version.php');
  const j = await res.json();
  ok('version.php 200 + commit', res.status() === 200 && /^[0-9a-f]{7,40}$/.test(String(j.commit)), j.short);
  if (!/localhost|127\.0\.0\.1/.test(BASE)) ok('version domain sesuai', String(j.domain || '').includes('tourandtravel'), j.domain);
} catch (e) { ok('version.php', false, e.message.slice(0, 120)); }

// 2) Halaman kunci 200
for (const p of ['/', '/tours.php', '/hotels.php', '/hotel-detail.php?slug=ibis-styles-bandung', '/ferries.php', '/pelni.php', '/trains.php', '/flights.php', '/track.php', '/destinasi.php', '/tours.php?promo=1']) {
  try { const r = await pg.request.get(BASE + p, { maxRedirects: 5 }); ok('HTTP 200 ' + p, r.status() === 200, r.status()); }
  catch (e) { ok('HTTP ' + p, false, e.message.slice(0, 100)); }
}

// 3) Home: statistik canonical (label menempel pada nilai yang sama) + tanpa klaim 2M+
await pg.goto(BASE + '/', { waitUntil: 'domcontentloaded' }); await pg.waitForTimeout(900);
const stats = await pg.evaluate(() => [...document.querySelectorAll('.voyage-glass-sec .fs-5')].map(v => ({
  n: v.textContent.trim(), label: v.parentElement.querySelector('small')?.textContent.trim() || ''
})));
const canon = { '20': 'Paket Tour', '101': 'Pelanggan', '11': 'Destinasi', '7': 'Tahun' };
for (const [n, label] of Object.entries(canon)) {
  const row = stats.find(s => s.n === n);
  ok(`stat ${n} = ${label}`, row && row.label === label, row ? row.label : 'missing');
}
ok('tanpa klaim 2M+', !(await pg.content()).includes('2M+'));

// 4) Promo: section ada, kartu punya persen + harga coret, list promo tidak kosong & bukan 500
const flash = await pg.evaluate(() => {
  const secs = [...document.querySelectorAll('section')];
  const sec = secs.find(s => /Promo Kilat|Flash Deals/.test(s.querySelector('h5')?.textContent || ''));
  if (!sec) return null;
  const cards = [...sec.querySelectorAll('.voyage-flash-card, .card')];
  return { cards: cards.length, badges: [...sec.querySelectorAll('.badge')].map(b => b.textContent.trim()).filter(t => /^-?\d+%$/.test(t)).length,
           strike: sec.querySelectorAll('.text-decoration-line-through').length };
});
ok('Promo Kilat section ada', flash !== null);
if (flash) ok('Promo Kilat persen+coret', flash.badges > 0 && flash.strike > 0, JSON.stringify(flash));
try {
  const r = await pg.request.get(BASE + '/tours.php?promo=1');
  const body = await r.text();
  const cards = (body.match(/tour-card-klook/g) || []).length;
  ok('promo=1 200 dan tidak kosong', r.status() === 200 && cards > 0, 'cards=' + cards);
} catch (e) { ok('promo=1', false, e.message.slice(0, 100)); }

// 5) Ibis: harga peta = harga kartu (daftar hotel memakai rate termurah sama)
try {
  await pg.goto(BASE + '/hotel-detail.php?slug=ibis-styles-bandung', { waitUntil: 'domcontentloaded' }); await pg.waitForTimeout(800);
  const pts = await pg.evaluate(() => JSON.parse(document.querySelector('[data-testid="leaflet-map"]')?.dataset.points || '[]'));
  const mapPrice = pts[0]?.price || '';
  const heading = await pg.locator('#roomRateHeading').textContent().catch(() => '');
  const norm = s => (s || '').replace(/[^0-9]/g, '');
  ok('peta Ibis = heading', norm(mapPrice) !== '' && norm(mapPrice) === norm(heading), mapPrice + ' vs ' + heading);
  // galeri: gambar utama = thumbnail pertama
  const gal = await pg.evaluate(() => ({
    main: document.querySelector('.col-md-8 .glightbox img')?.src || '',
    thumbs: [...document.querySelectorAll('.col-md-4 .glightbox img')].map(i => i.src)
  }));
  ok('galeri utama = thumb pertama', gal.thumbs[0] === gal.main, gal.main.slice(-40));
  // lightbox memuat gambar nyata
  await pg.locator('.col-md-4 .glightbox').first().click({ force: true });
  await pg.waitForTimeout(900);
  const lb = await pg.evaluate(() => { const i = document.querySelector('.gslide img'); return i ? i.naturalWidth : 0; });
  ok('lightbox memuat gambar', lb > 0, 'naturalWidth=' + lb);
} catch (e) { ok('Ibis checks', false, e.message.slice(0, 120)); }

// 6) Nav: PELNI & KAI ada
await pg.goto(BASE + '/', { waitUntil: 'domcontentloaded' }); await pg.waitForTimeout(600);
ok('nav PELNI', await pg.locator('.voyage-tabs a[href*="pelni.php"]').count() > 0);
ok('nav KAI', await pg.locator('.voyage-tabs a[href*="trains.php"]').count() > 0);

// 7) Mobile: tidak ada overflow horizontal di halaman kunci
const mob = await br.newPage({ viewport: { width: 390, height: 800 } });
for (const p of ['/', '/hotels.php', '/tours.php', '/track.php']) {
  await mob.goto(BASE + p, { waitUntil: 'domcontentloaded' }); await mob.waitForTimeout(400);
  const r = await mob.evaluate(() => ({ sw: document.documentElement.scrollWidth, iw: innerWidth }));
  ok('mobile no overflow ' + p, r.sw <= r.iw + 2, `${r.sw}/${r.iw}`);
}
await br.close();

const failed = results.filter(r => !r.pass);
for (const r of results) console.log(`${r.pass ? 'PASS' : 'FAIL'}  ${r.name}${r.detail ? '  [' + r.detail + ']' : ''}`);
console.log(`\n${results.length - failed.length}/${results.length} passed on ${BASE}`);
process.exit(failed.length ? 1 : 0);
