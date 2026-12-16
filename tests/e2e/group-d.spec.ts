import { test, expect } from '@playwright/test';
const B = process.env.E2E_BASE_URL || 'http://localhost:8100';
async function login(page: any) {
  await page.goto(B + '/admin/login.php'); await page.waitForTimeout(500);
  await page.locator('input[name="username"]').fill('admin');
  await page.locator('input[type="password"]').fill('tmpcheck123');
  await page.locator('button[type="submit"]').click(); await page.waitForTimeout(1500);
}
test('admin bookings search q menyaring', async ({ page }) => {
  await login(page);
  await page.goto(B + '/admin/bookings.php?q=TAT-1KVI6'); await page.waitForTimeout(1200);
  const rows = await page.locator('table tbody tr').count();
  expect(rows).toBe(1);
  const txt = await page.locator('table').innerText();
  expect(txt).toContain('TAT-1KVI6');
});
test('admin bookings tab ferry & rental ada', async ({ page }) => {
  await login(page);
  await page.goto(B + '/admin/bookings.php'); await page.waitForTimeout(1000);
  await expect(page.locator('[data-testid="tab-ferry"]')).toBeVisible();
  await expect(page.locator('[data-testid="tab-rental"]')).toBeVisible();
});
test('admin dashboard Booking Terbaru terisi', async ({ page }) => {
  await login(page);
  await page.goto(B + '/admin/dashboard.php'); await page.waitForTimeout(1500);
  const rows = await page.locator('table tbody tr').count();
  expect(rows).toBeGreaterThan(0);
});
test('tour trash adalah form POST bukan GET link', async ({ page }) => {
  await login(page);
  await page.goto(B + '/admin/tours.php'); await page.waitForTimeout(1000);
  const gets = await page.locator('a[href*="tours.php?delete="]').count();
  expect(gets).toBe(0);
  const forms = await page.locator('form[data-testid="tour-delete-form"]').count();
  expect(forms).toBeGreaterThan(0);
});
test('promo HEMAT10 cap 500000 di ajax', async ({ page }) => {
  const res = await page.request.post(B + '/apply-promo-ajax.php', { form: { code: 'HEMAT10', subtotal: '9000000' } });
  const j = await res.json();
  expect(j.success).toBe(true);
  expect(Number(j.discount)).toBe(500000);
  expect(Number(j.max_discount)).toBe(500000);
});
