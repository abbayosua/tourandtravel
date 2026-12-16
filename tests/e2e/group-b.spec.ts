import { test, expect } from '@playwright/test';
const B = process.env.E2E_BASE_URL || 'http://localhost:8100';
test('home tanpa 2M+ palsu dan Best Seller 4 kartu', async ({ page }) => {
  await page.goto(B + '/'); await page.waitForTimeout(900);
  const body = await page.locator('body').innerText();
  expect(body).not.toContain('2M+');
  await expect(page.locator('.voyage-proof-rate').first()).toContainText(/20 (paket tour|Tour Packages)/);
  const bs = page.locator('section', { has: page.locator('h5', { hasText: 'Best Seller' }) }).first();
  await expect(bs.locator('.klook-card-title')).toHaveCount(4);
});
test('katalog: skeleton hilang cepat, pagination tak tampil bersama infinite', async ({ page }) => {
  await page.goto(B + '/tours.php'); await page.waitForTimeout(800);
  const sk = await page.locator('#tourSkeleton').evaluate(e => getComputedStyle(e).display).catch(() => 'gone');
  expect(sk).toBe('none');
  const pagVisible = await page.locator('.pagination').isVisible().catch(() => false);
  expect(pagVisible).toBe(false);
});
test('Spectrum rating/durasi/subtotal konsisten', async ({ page }) => {
  await page.goto(B + '/tour-detail.php?slug=pelayaran-spectrum-of-the-seas-ke-korea-selatan-dari-shanghai-oleh-royal-caribbean-international');
  await page.waitForTimeout(1200);
  const body = await page.locator('body').innerText();
  expect(body).toMatch(/0 (ulasan|Reviews)/i);
  expect(body).toMatch(/5 (hari|days)/i);
  const base = await page.locator('#sumBase').textContent();
  expect(base?.trim().length).toBeGreaterThan(3);
  expect(base).not.toContain('—');
});
test('track RC42A3A242DF di server tes (Agya 400rb)', async ({ page }) => {
  test.skip(!process.env.LIVE_TRACK, 'only live server');
  await page.goto('https://tourandtravel.web.id/track.php?code=RC42A3A242DF'); await page.waitForTimeout(1000);
  const body = await page.locator('body').innerText();
  expect(body).toContain('Toyota Agya');
  expect(body).toContain('400.000');
  expect(body).not.toContain('Avanza');
});
