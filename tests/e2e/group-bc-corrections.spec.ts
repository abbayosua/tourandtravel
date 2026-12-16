import { test, expect } from '@playwright/test';
const B = process.env.E2E_BASE_URL || 'http://localhost:8100';
const SPEC = 'pelayaran-spectrum-of-the-seas-ke-korea-selatan-dari-shanghai-oleh-royal-caribbean-international';
test('B11 nama digit ditolak, paspor dinyatakan opsional', async ({ page }) => {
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
