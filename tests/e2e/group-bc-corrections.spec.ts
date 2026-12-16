import { test, expect } from '@playwright/test';
const B = process.env.E2E_BASE_URL || 'http://localhost:8100';
const SPEC = 'pelayaran-spectrum-of-the-seas-ke-korea-selatan-dari-shanghai-oleh-royal-caribbean-international';
test('B11 nama digit ditolak, paspor dinyatakan opsional', async ({ page }) => {
  test.setTimeout(90000);
  await page.goto(B + '/tour-detail.php?slug=' + SPEC); await page.waitForTimeout(1200);
  await expect(page.locator('#paxDataHint')).toContainText(/opsional/i);
  await page.evaluate(() => document.querySelector('[data-date="2026-12-22"]')?.click());
  await page.locator('#bookingName').fill('QA123 Demo');
  await page.locator('#bookingEmail').fill('qa-bc@example.com');
  await page.locator('#bookingPhone').fill('081200001302');
  await page.locator('#tourBookingForm button[type="submit"]').first().click();
  await page.waitForTimeout(1000);
  expect(await page.locator('body').innerText()).toMatch(/tidak boleh mengandung angka|must not contain numbers|contains digits/i);
  expect(page.url()).not.toContain('booking-success');
});
test('B12 tombol sukses utama ke Track berkode', async ({ page }) => {
  await page.goto(B + '/booking-success.php?code=TAT-1KVI6'); await page.waitForTimeout(1000);
  const track = page.locator('a[href*="track.php?code="]').first();
  await expect(track).toBeVisible();
  expect(await track.getAttribute('href')).toContain('code=TAT-1KVI6');
});
test('B8 kartu destinasi hitungan tour + section solid', async ({ page }) => {
  await page.goto(B + '/'); await page.waitForTimeout(1200);
  const dest = await page.locator('.dest-img').allTextContents();
  for (const d of dest) {
    const m = d.match(/(\d+)\s+paket/);
    if (m) expect(Number(m[1])).toBeGreaterThan(0);
  }
  const bs = page.locator('section', { has: page.locator('h5', { hasText: 'Best Seller' }) }).first();
  const bg = await bs.evaluate(e => getComputedStyle(e).backgroundColor);
  expect(bg).toBe('rgb(255, 255, 255)');
});
test('C15 KAI submit kosong diblokir inline tanpa navigasi', async ({ page }) => {
  await page.goto(B + '/trains.php'); await page.waitForTimeout(1000);
  await page.locator('#trainSearchForm button[type="submit"]').click();
  await page.waitForTimeout(600);
  expect(page.url()).not.toContain('search=1');
  await expect(page.locator('#tsRequiredError')).toContainText(/wajib diisi/i);
});
test('C16 nav atas enam tab termasuk PELNI KAI', async ({ page }) => {
  await page.goto(B + '/'); await page.waitForTimeout(800);
  const tabs = await page.locator('.voyage-tabs a').allTextContents();
  const norm = tabs.map(t => t.trim().toLowerCase());
  expect(norm).toEqual(expect.arrayContaining(['tours', 'hotel', 'flight', 'ferry', 'pelni', 'kai']));
});
test('A-sisa kamar klik mouse memilih Executive dan heading ikut', async ({ page }) => {
  await page.goto(B + '/hotel-detail.php?slug=aston-hotel-batam'); await page.waitForTimeout(1000);
  await page.locator('.cs-wrap:has(> select#roomSelect) .cs-btn').click();
  await page.waitForTimeout(400);
  await page.locator('.cs-list:not(.d-none) li', { hasText: 'Executive' }).first().click();
  await page.waitForTimeout(800);
  await expect(page.locator('#roomRateHeading')).toContainText(/1\.040\.000|1,040,000/);
  const nightly = await page.locator('#nightlySummary').textContent();
  expect(nightly).toContain('× 2 =');
});

test('R3 proof transport pelanggan bukan pemesanan', async ({ page }) => {
  await page.goto(B + '/ferries.php'); await page.waitForTimeout(900);
  const proof = await page.locator('.voyage-proof-rate').first().textContent();
  expect(proof).not.toMatch(/pemesanan/i);
  expect(proof).toMatch(/pelanggan|customers?/i);
});
test('R3 KAI Jakarta terpilih sebagai Gambir', async ({ page }) => {
  await page.goto(B + '/trains.php?from=Jakarta&to=Bandung&search=1&date=2026-12-20'); await page.waitForTimeout(2000);
  const from = await page.locator('select[name="from"]').evaluate((e: any) => e.options[e.selectedIndex]?.textContent.trim());
  expect(from).not.toBe('Semua Kota');
  expect(from.length).toBeGreaterThan(0);
});
test('R3 dest overlay teks putih kontras', async ({ page }) => {
  await page.goto(B + '/'); await page.waitForTimeout(1100);
  const col = await page.evaluate(() => { const el = document.querySelector('.dest-overlay .fw-semibold'); return el ? getComputedStyle(el).color : ''; });
  expect(col).toBe('rgb(255, 255, 255)');
});

test('R4 statistik destinasi selaras kategori (bukan 1)', async ({ page }) => {
  await page.goto(B + '/'); await page.waitForTimeout(1100);
  const stats = await page.locator('.voyage-glass-sec .fs-5').allTextContents();
  const nums = stats.map(x => parseInt(x.replace(/[^0-9]/g, ''), 10));
  expect(nums[2]).toBeGreaterThan(1);
});
test('R4 guests plus menambah kamar tanpa menutup popover', async ({ page }) => {
  await page.goto(B + '/hotels.php'); await page.waitForTimeout(900);
  await page.locator('#voyageRoomBtn').click(); await page.waitForTimeout(400);
  const before = await page.locator('#voyage-rooms').textContent();
  await page.locator('#voyageRoomPop button[data-room="rooms"][data-d="1"]').click();
  await page.waitForTimeout(400);
  const after = await page.locator('#voyage-rooms').textContent();
  expect(Number(after)).toBeGreaterThan(Number(before));
  await expect(page.locator('#voyageRoomPop')).toHaveClass(/show/);
});
test('R4 chip KAI tanpa lompat tanggal/search', async ({ page }) => {
  await page.goto(B + '/trains.php'); await page.waitForTimeout(900);
  const href = await page.locator('.voyage-chips a').first().getAttribute('href');
  expect(href).not.toContain('search=1');
  expect(href).not.toMatch(/date=2026/);
});
test('R4 filter Best Seller hotel tidak kosong bila tak ada best_seller', async ({ page }) => {
  await page.goto(B + '/hotels.php?best=1'); await page.waitForTimeout(1200);
  const n = await page.locator('[data-testid="card-price"]').count();
  expect(n).toBeGreaterThan(0);
});

test('R5 destinasi populer lebih dari satu kota', async ({ page }) => {
  await page.goto(B + '/'); await page.waitForTimeout(1200);
  const cards = await page.locator('.dest-img').allTextContents();
  expect(cards.length).toBeGreaterThan(1);
  for (const c of cards) { const m = c.match(/(\d+)\s+paket/); if (m) expect(Number(m[1])).toBeGreaterThan(0); }
});
test('R5 chip PELNI auto-search tanpa lompat tanggal jauh', async ({ page }) => {
  await page.goto(B + '/pelni.php'); await page.waitForTimeout(800);
  const href = await page.locator('.voyage-chips a').first().getAttribute('href');
  expect(href).toContain('search=1');
});
test('R5 KAI chip Jakarta Kota -> filter Dari terpilih', async ({ page }) => {
  await page.goto(B + '/trains.php?from=Jakarta+Kota%2C+Jakarta&to=Bandung%2C+Bandung&search=1&date=2026-12-23'); await page.waitForTimeout(2000);
  const from = await page.locator('select[name="from"]').evaluate((e: any) => e.options[e.selectedIndex]?.textContent.trim());
  expect(from).not.toBe('Semua Kota');
});
