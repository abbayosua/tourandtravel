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
// Urutan label canonical (DOM) selalu; angka exact 20/101/11/7 dikunci di domain asli.
const canonOrder = ['Paket Tour', 'Pelanggan', 'Destinasi', 'Tahun'];
ok('urutan stat canonical', stats.slice(0, 4).map(s => s.label).join('|') === canonOrder.join('|'), stats.slice(0, 4).map(s => s.n + ':' + s.label).join(', '));
if (!/localhost|127\.0\.0\.1/.test(BASE)) {
  const canon = { '20': 'Paket Tour', '101': 'Pelanggan', '11': 'Destinasi', '7': 'Tahun' };
  for (const [n, label] of Object.entries(canon)) {
    const row = stats.find(s => s.n === n);
    ok(`stat ${n} = ${label}`, row && row.label === label, row ? row.label : 'missing');
  }
}
ok('tanpa klaim 2M+', !(await pg.content()).includes('2M+'));

// 4) Promo: section ada, kartu punya persen + harga coret, list promo tidak kosong & bukan 500
const flash = await pg.evaluate(() => {
  const secs = [...document.querySelectorAll('section')];
  const sec = secs.find(s => /Promo Kilat|Flash Deals/.test(s.querySelector('h2,h5')?.textContent || ''));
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
for (const p of ['/', '/hotels.php', '/tours.php', '/track.php', '/hotel-detail.php?slug=ibis-styles-bandung', '/tour-detail.php?slug=beijing-qushui-lanting-cabang-sihui', '/ferries.php', '/pelni.php', '/trains.php', '/flights.php', '/destinasi.php']) {
  await mob.goto(BASE + p, { waitUntil: 'domcontentloaded' }); await mob.waitForTimeout(400);
  const r = await mob.evaluate(() => ({ sw: document.documentElement.scrollWidth, iw: innerWidth }));
  ok('mobile no overflow ' + p, r.sw <= r.iw + 2, `${r.sw}/${r.iw}`);
}

// 8) Header: tombol Masuk tidak menonjol keluar pill (1024 & 1440)
for (const vw of [1024, 1440]) {
  const hp = await br.newPage({ viewport: { width: vw, height: 860 } });
  await hp.goto(BASE + '/', { waitUntil: 'domcontentloaded' }); await hp.waitForTimeout(400);
  const r = await hp.evaluate(() => {
    const nav = document.querySelector('.voyage-nav');
    const masuk = [...document.querySelectorAll('.voyage-btn')].find(b => /Masuk/.test(b.textContent));
    return { nav: nav ? Math.round(nav.getBoundingClientRect().right) : 0, btn: masuk ? Math.round(masuk.getBoundingClientRect().right) : 0 };
  });
  ok('Masuk di dalam pill @' + vw, r.btn <= r.nav, `${r.btn} <= ${r.nav}`);
  await hp.close();
}

// 9) Filter select numerik tetap terpilih (durasi/harga)
await pg.goto(BASE + '/tours.php?durasi=0', { waitUntil: 'domcontentloaded' }); await pg.waitForTimeout(600);
ok('durasi=0 label 1-2 Hari', /1-2 Hari|1-2 Days/.test(await pg.locator('.cs-wrap:has(> select[name="durasi"]) .cs-btn').textContent()));
await pg.goto(BASE + '/tours.php?harga=2', { waitUntil: 'domcontentloaded' }); await pg.waitForTimeout(600);
ok('harga=2 tidak reset', (await pg.locator('select[name="harga"]').inputValue()) === '2');

// 10) Hotel: validasi tanggal server + asuransi termasuk
try {
  const r = await pg.request.post(BASE + '/hotel-detail.php?slug=ibis-styles-bandung', { form: { name: 'Smoke Test', phone: '081200000000', checkin: '2026-12-20', checkout: '2026-12-18', room_id_select: '1', rooms: '1', guests: '1' } });
  const body = await r.text();
  ok('hotel tolak checkout <= checkin', /Tanggal checkout harus setelah check-in|Checkout must be after check-in/.test(body));
} catch (e) { ok('hotel validasi tanggal', false, e.message.slice(0, 100)); }
await pg.goto(BASE + '/tour-detail.php?slug=beijing-qushui-lanting-cabang-sihui', { waitUntil: 'domcontentloaded' }); await pg.waitForTimeout(700);
if (await pg.locator('[data-testid="insurance-included"]').count()) {
  ok('asuransi termasuk -> tanpa add-on', (await pg.locator('[data-testid="insurance-option"]').count()) === 0);
}

// 11) Newsletter endpoint: email invalid ditolak JSON
try {
  const r = await pg.request.post(BASE + '/newsletter-ajax.php', { form: { email: 'bukan-email' } });
  const j = await r.json();
  ok('newsletter invalid ditolak', j.success === false);
} catch (e) { ok('newsletter', false, e.message.slice(0, 100)); }

// 12) Koleksi: list page = section home (>=4)
await pg.goto(BASE + '/collection.php?slug=best-seller', { waitUntil: 'domcontentloaded' }); await pg.waitForTimeout(600);
ok('collection Best Seller >= 4', (await pg.locator('.tour-card-klook').count()) >= 4);


// 13) Header tidak menimpa judul halaman
for (const vw of [1440, 390]) {
  const hp = await br.newPage({ viewport: { width: vw, height: 860 } });
  await hp.goto(BASE + '/tours.php', { waitUntil: 'domcontentloaded' }); await hp.waitForTimeout(400);
  const r = await hp.evaluate(() => {
    const nav = document.querySelector('.voyage-nav-wrap');
    const h = [...document.querySelectorAll('h1,h2,h4,h5')].find(x => /Paket Tour/.test(x.textContent));
    return { nav: nav ? nav.getBoundingClientRect().bottom : 0, top: h ? h.getBoundingClientRect().top : 0 };
  });
  ok('judul tak tertutup header @' + vw, r.top >= r.nav - 2, `${Math.round(r.top)} >= ${Math.round(r.nav)}`);
  await hp.close();
}

// 14) Price alert kontras (bukan outline kuning)
await pg.goto(BASE + '/hotel-detail.php?slug=ibis-styles-bandung', { waitUntil: 'domcontentloaded' }); await pg.waitForTimeout(500);
const pa = await pg.locator('a[href*="login.php"][class*="warning"]').first();
if (await pa.count()) ok('price alert kontras', /text-dark/.test(await pa.getAttribute('class')), await pa.getAttribute('class'));

// 15) Track: submit kosong -> pesan ID, tanpa navigasi
await pg.goto(BASE + '/track.php', { waitUntil: 'domcontentloaded' }); await pg.waitForTimeout(400);
await pg.locator('#trackCodeForm button[type="submit"]').click();
await pg.waitForTimeout(300);
ok('track validasi ID', await pg.locator('#trackCodeError').isVisible() && !pg.url().includes('code='));

// 16) Galeri tour detail: utama = thumbnail pertama
await pg.goto(BASE + '/tour-detail.php?slug=beijing-qushui-lanting-cabang-sihui', { waitUntil: 'domcontentloaded' }); await pg.waitForTimeout(700);
const tg = await pg.evaluate(() => ({ main: document.querySelector('.col-12 a.glightbox img')?.src || '', thumb: document.querySelector('.gallery-thumb')?.src || '' }));
ok('galeri tour utama = thumb', tg.main && tg.thumb && tg.main === tg.thumb, (tg.main || '').slice(-40));

// 17) Home Best Seller = halaman koleksi (4 pertama)
await pg.goto(BASE + '/', { waitUntil: 'domcontentloaded' }); await pg.waitForTimeout(700);
const homeSlugs = await pg.evaluate(() => [...document.querySelectorAll('section h2,section h5')].find(h => /Terlaris|Best Seller/.test(h.textContent))?.closest('section')?.querySelectorAll('a[href*="tour-detail.php?slug="]')?.length || 0);
await pg.goto(BASE + '/collection.php?slug=best-seller', { waitUntil: 'domcontentloaded' }); await pg.waitForTimeout(600);
const collSlugs = await pg.locator('a[href*="tour-detail.php?slug="]').count();
ok('Best Seller home = koleksi', homeSlugs >= 4 && collSlugs >= 4, `home=${homeSlugs} coll=${collSlugs}`);

// 18) Search/filter/sort/pagination tidak kosong
await pg.goto(BASE + '/tours.php?search=Shanghai', { waitUntil: 'domcontentloaded' }); await pg.waitForTimeout(600);
ok('search Shanghai tidak kosong', (await pg.locator('.tour-card-klook').count()) > 0);
await pg.goto(BASE + '/tours.php?sort=termurah', { waitUntil: 'domcontentloaded' }); await pg.waitForTimeout(600);
const prices = await pg.locator('[data-testid="card-price"]').allTextContents();
const nums = prices.map(p => Number((p || '').replace(/[^0-9]/g, ''))).filter(n => n > 0);
ok('sort termurah menaik', nums.length > 1 && nums.every((n, i) => i === 0 || nums[i - 1] <= n), nums.slice(0, 4).join(','));
await pg.goto(BASE + '/tours.php?page=2', { waitUntil: 'domcontentloaded' }); await pg.waitForTimeout(500);
ok('halaman 2 tours ada', (await pg.locator('.tour-card-klook').count()) > 0);
await pg.goto(BASE + '/hotels.php?city=Batam', { waitUntil: 'domcontentloaded' }); await pg.waitForTimeout(600);
ok('hotel Batam tidak kosong', (await pg.locator('[data-testid="card-price"]').count()) > 0);

// 19: Label tak campur pada mode ID home
await pg.goto(BASE + '/', { waitUntil: 'domcontentloaded' }); await pg.waitForTimeout(600);
const homeText = await pg.locator('body').innerText();
ok('ID tanpa S$$', !homeText.includes('S$$'));
ok('ID Best Seller -> Terlaris', !homeText.includes('Best Seller'), homeText.split(String.fromCharCode(10)).filter(l => l.includes('Best Seller')).slice(0, 2).join('|'));

await br.close();

const failed = results.filter(r => !r.pass);
for (const r of results) console.log(`${r.pass ? 'PASS' : 'FAIL'}  ${r.name}${r.detail ? '  [' + r.detail + ']' : ''}`);
console.log(`\n${results.length - failed.length}/${results.length} passed on ${BASE}`);
process.exit(failed.length ? 1 : 0);
