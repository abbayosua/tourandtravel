import { test, expect } from '@playwright/test';
const B = process.env.E2E_BASE_URL || 'http://localhost:8100';
test('ferry Batam-Singapore tanpa banner kontradiktif', async ({ page }) => {
  await page.goto(B + '/ferries.php?from=Batam&to=Singapore&date=2026-12-20&search=1'); await page.waitForTimeout(1800);
  const body = await page.locator('body').innerText();
  expect(body).toContain('Batam Fast Ferry');
  expect(body).not.toContain('Kota asal/tujuan tidak ditemukan');
});
test('PELNI tanggal 2026-12-20 dihormati (hasil tgl itu atau empty jujur)', async ({ page }) => {
  test.setTimeout(60000);
  await page.goto(B + '/pelni.php?from=Batam&to=Jakarta&date=2026-12-20&search=1'); await page.waitForTimeout(4000);
  const body = await page.locator('body').innerText();
  expect(body).not.toContain('2M+');
  const wrong = /21 Dec 2026|27 Dec 2026/.test(body.split('Jadwal Kapal PELNI')[1] || '');
  expect(wrong).toBe(false);
});
test('KAI search kosong tervalidasi, filter tetap tampil', async ({ page }) => {
  await page.goto(B + '/trains.php?from=&to=&search=1'); await page.waitForTimeout(1500);
  let body = await page.locator('body').innerText();
  expect(body).toMatch(/wajib diisi/i);
  await page.goto(B + '/trains.php?from=Bandung&to=Jakarta&search=1&date=2026-12-20'); await page.waitForTimeout(2500);
  await expect(page.locator('select[name="from"]')).toBeVisible();
  body = await page.locator('body').innerText();
  expect(body).toContain('Bandung');
});
test('nav+footer PELNI dan KAI ada', async ({ page }) => {
  await page.goto(B + '/'); await page.waitForTimeout(700);
  expect(await page.locator('a[href*="pelni.php"]').count()).toBeGreaterThan(0);
  expect(await page.locator('a[href*="trains.php"]').count()).toBeGreaterThan(0);
});
