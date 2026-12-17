// Dogfood booking KAI (live klikmbc, tanpa menyelesaikan pembayaran):
// total 2 penumpang tampil, kursi/sisa jujur, validasi nama/NIK/email,
// label kelas dari penyedia, mobile tanpa overflow.
//
// Jalankan dari worktree admin (butuh internet):
//   node tests/admin/qa-kai-checkout.mjs

import { chromium } from 'playwright';

const BASE = process.env.QA_BASE_URL || 'http://127.0.0.1:2401';
const date = new Date(Date.now() + 3 * 864e5).toISOString().slice(0, 10);

const errors = [];
let ok = 0;
function pass(n) { ok++; console.log('OK   ' + n); }
function fail(n, d) { errors.push(n + ': ' + d); console.log('FAIL ' + n + ' :: ' + String(d).slice(0, 300)); }
function expectTrue(n, c, d = '') { c ? pass(n) : fail(n, d); }

const browser = await chromium.launch();
const page = await browser.newPage({ viewport: { width: 1366, height: 900 } });
try {
  await page.goto(`${BASE}/trains.php?search=1&from=Jakarta&to=Bandung&date=${date}`, { waitUntil: 'domcontentloaded', timeout: 60000 });
  const pick = page.locator('a[href*="train-booking.php?sel="]').first();
  await pick.waitFor({ timeout: 90000 });
  const classBadges = await page.locator('.tour-card-klook .badge.bg-primary').allInnerTexts();
  expectTrue('hasil KAI tampil', classBadges.length > 0, String(classBadges.length));
  const fullLabels = ['Eksekutif', 'Bisnis', 'Ekonomi', 'Ekonomi Premium'];
  expectTrue('label kelas penuh dari penyedia', classBadges.every((x) => fullLabels.includes(x.trim()) || x.includes('tidak disebutkan')), classBadges.join(','));

  await pick.click();
  await page.locator('#paxCount').waitFor({ timeout: 60000 });

  await page.selectOption('#paxCount', '2');
  expectTrue('total 2 penumpang tampil', (await page.locator('#paxTotalLabel').innerText()) === '2');
  const harga = await page.locator('table tr', { hasText: 'Harga/orang' }).locator('td').last().innerText();
  const total = await page.locator('#totalPrice').innerText();
  const num = (s) => Number(String(s).replace(/[^\d]/g, ''));
  expectTrue('total = 2 x harga/orang', num(total) === 2 * num(harga), `${total} vs 2x${harga}`);

  const body = await page.locator('body').innerText();
  expectTrue('baris sisa kursi jujur', /Sisa kursi/.test(body));
  expectTrue('baris nomor kursi jujur', /Nomor kursi/.test(body));

  await page.fill('input[name="pname[0]"]', 'A');
  await page.fill('input[name="pid[0]"]', '123');
  await page.fill('input[name="email"]', 'bukan-email');
  await page.fill('input[name="phone"]', '081234567890');
  await page.evaluate(() => { const f = document.querySelector('form[data-submit-once]'); if (f) f.noValidate = true; });
  await Promise.all([page.waitForLoadState('domcontentloaded'), page.locator('button:has-text("Pesan Sekarang")').click()]);
  const after = await page.locator('body').innerText();
  expectTrue('validasi nama tampil', /Nama penumpang 1 minimal 3 huruf/.test(after));
  expectTrue('validasi NIK tampil', /NIK penumpang 1 harus 16 digit/.test(after));
  expectTrue('validasi email tampil', /Format email tidak valid/.test(after));

  await page.setViewportSize({ width: 390, height: 844 });
  const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
  expectTrue('booking KAI mobile tanpa overflow horizontal', overflow <= 1, String(overflow));
  await page.screenshot({ path: '/tmp/qa-kai-checkout.png', fullPage: false });
} catch (e) {
  fail('KAI checkout flow', e);
}
await browser.close();
console.log(`\nRingkasan: ${ok} OK, ${errors.length} FAIL`);
if (errors.length) process.exit(1);
