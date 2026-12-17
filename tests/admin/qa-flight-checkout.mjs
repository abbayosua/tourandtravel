// Dogfood checkout pesawat NusaTrip (live API):
// breakdown tarif/biaya, bagasi, fare rules, kartu sembunyi saat VA,
// QRIS hanya bila penyedia menyediakan, validasi kartu server-side.
//
// Jalankan dari worktree admin (butuh internet):
//   node tests/admin/qa-flight-checkout.mjs

import { chromium } from 'playwright';

const BASE = process.env.QA_BASE_URL || 'http://127.0.0.1:2401';
const date = new Date(Date.now() + 7 * 864e5).toISOString().slice(0, 10);

const errors = [];
let ok = 0;
function pass(n) { ok++; console.log('OK   ' + n); }
function fail(n, d) { errors.push(n + ': ' + d); console.log('FAIL ' + n + ' :: ' + String(d).slice(0, 300)); }
function expectTrue(n, c, d = '') { c ? pass(n) : fail(n, d); }

const browser = await chromium.launch();
const page = await browser.newPage({ viewport: { width: 1366, height: 900 } });
try {
  await page.goto(`${BASE}/flights.php?search=1&from=CGK&to=DPS&date=${date}&passengers=1`, { waitUntil: 'domcontentloaded', timeout: 60000 });
  const pick = page.locator('a[href*="nusatrip-flight-book.php?of="]').first();
  await pick.waitFor({ timeout: 90000 });
  expectTrue('hasil penerbangan live tampil', true);
  await pick.click();
  await page.locator('#cardFields').waitFor({ timeout: 60000 });

  const body = await page.locator('body').innerText();
  expectTrue('breakdown total tervalidasi tampil', /Total tervalidasi/.test(body), body.slice(0, 200));
  expectTrue('breakdown tarif dasar tampil', /Tarif dasar/.test(body));
  expectTrue('fare rules refund/perubahan tampil', (await page.locator('details summary', { hasText: 'Aturan tiket' }).count()) === 1);
  expectTrue('bagasi tampil', (await page.locator('.badge', { hasText: 'Bagasi' }).count()) >= 1);

  expectTrue('field kartu tampil saat kartu dipilih', await page.locator('#cardFields').isVisible());
  const va = page.locator('input[name="pay_method"]:not([value="cc"])').first();
  if (await va.count()) {
    await va.check();
    expectTrue('field kartu sembunyi saat VA', !(await page.locator('#cardFields').isVisible()));
  }
  await page.check('#pmCC');
  expectTrue('field kartu muncul lagi saat kartu', await page.locator('#cardFields').isVisible());

  // Validasi kartu di server: isi kartu tidak valid, data lain lengkap.
  await page.fill('input[name="p_first[0]"]', 'QA');
  await page.fill('input[name="p_last[0]"]', 'Tester');
  await page.fill('input[name="c_first"]', 'QA');
  await page.fill('input[name="c_last"]', 'Tester');
  await page.fill('input[name="c_email"]', 'qa-flight@example.test');
  await page.fill('input[name="c_phone"]', '8123456789');
  await page.fill('input[name="card_no"]', '1');
  await page.fill('input[name="card_exp"]', '1');
  await page.fill('input[name="card_cvv"]', '1');
  await Promise.all([page.waitForLoadState('domcontentloaded'), page.locator('button:has-text("Bayar Sekarang")').click()]);
  const after = await page.locator('body').innerText();
  expectTrue('kartu tidak valid ditolak server', /Data kartu wajib diisi dengan benar/.test(after), (after.match(/[^\n]*kartu[^\n]*/gi) || []).join(' | ').slice(0, 300));

  await page.setViewportSize({ width: 390, height: 844 });
  const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
  expectTrue('checkout mobile tanpa overflow horizontal', overflow <= 1, String(overflow));
  await page.screenshot({ path: '/tmp/qa-flight-checkout.png', fullPage: false });
} catch (e) {
  fail('flight checkout flow', e);
}
await browser.close();
console.log(`\nRingkasan: ${ok} OK, ${errors.length} FAIL`);
if (errors.length) process.exit(1);
