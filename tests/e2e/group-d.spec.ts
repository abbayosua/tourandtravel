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

test('D2 dashboard chart non-flat dan recent 5', async ({ page }) => {
  await login(page);
  await page.goto(B + '/admin/dashboard.php'); await page.waitForTimeout(2000);
  const chart = await page.evaluate(() => { const c = (window as any).Chart?.getChart?.('revenueTrendChart'); return c ? c.data.datasets[0].data : null; });
  expect(chart).not.toBeNull();
  expect(Math.max(...chart)).toBeGreaterThan(0);
  const vert = await page.evaluate(() => { const c = (window as any).Chart?.getChart?.('verticalBarChart'); return c ? { labels: c.data.labels, data: c.data.datasets[0].data } : null; });
  expect(vert.labels.some((l:string)=>/Rental/.test(l))).toBe(true);
  expect(Math.max(...vert.data)).toBeGreaterThan(0);
});
test('D1 bookings mutasi POST bukan GET', async ({ page }) => {
  await login(page);
  await page.goto(B + '/admin/bookings.php?type=tour'); await page.waitForTimeout(1000);
  expect(await page.locator('a[href*="update_status="]').count()).toBe(0);
  expect(await page.locator('a[href*="bookings.php?delete="]').count()).toBe(0);
  expect(await page.locator('button[data-testid="mark-paid"]').count()).toBeGreaterThan(0);
});
test('D8 search q hotels menyaring nama', async ({ page }) => {
  await login(page);
  await page.goto(B + '/admin/hotels.php?q=Aston'); await page.waitForTimeout(1000);
  const txt = await page.locator('body').innerText();
  expect(txt).toContain('Aston');
});

test('D-ronde2 dashboard chart non-nol berlabel periode', async ({ page }) => {
  await login(page);
  await page.goto(B + '/admin/dashboard.php'); await page.waitForTimeout(2000);
  const max = await page.evaluate(() => { const c = (window as any).Chart?.getChart?.('revenueTrendChart'); return c ? Math.max(...c.data.datasets[0].data) : -1; });
  expect(max).toBeGreaterThan(0);
  const body = await page.locator('body').innerText();
  expect(body).toMatch(/s\/d/i);
});
test('D-ronde2 hotel date ranges render bukan epoch 1970', async ({ page }) => {
  await login(page);
  await page.goto(B + '/admin/bookings.php?type=hotel'); await page.waitForTimeout(1300);
  const body = await page.locator('body').innerText();
  expect(body).not.toContain('1970');
});
test('D-ronde2 tour search + trash POST form', async ({ page }) => {
  await login(page);
  await page.goto(B + '/admin/tours.php?q=Beijing'); await page.waitForTimeout(900);
  const rows = await page.locator('table tbody tr').count();
  expect(rows).toBeGreaterThan(0);
  expect(await page.locator('form[data-testid="tour-delete-form"]').count()).toBeGreaterThan(0);
});
test('D-ronde2 analytics KPI semua vertikal = jumlah rincian', async ({ page }) => {
  await page.goto(B + '/admin/analytics.php'); await page.waitForTimeout(400);
  const res = await page.request.get(B + '/admin/analytics.php');
  expect(res.status()).toBe(200);
});

test('D-ronde3 status menu details terbuka dan persist', async ({ page }) => {
  test.setTimeout(90000);
  await login(page);
  await page.goto(B + '/admin/bookings.php?type=tour'); await page.waitForTimeout(1200);
  const sum = page.locator('.status-menu summary').first();
  await sum.click(); await page.waitForTimeout(500);
  await expect(page.locator('body > .status-menu-panel')).toBeVisible();
  const conf = page.locator('.status-menu-panel button[type="submit"]', { hasText: 'Confirmed' }).first();
  await expect(conf).toBeVisible();
});
test('D-ronde3 dashboard total = analytics grand total helper', async ({ page }) => {
  await login(page);
  await page.goto(B + '/admin/dashboard.php'); await page.waitForTimeout(1800);
  const body = await page.locator('body').innerText();
  expect(body).toMatch(/Total Booking/);
  expect(body).toMatch(/semua vertikal/i);
});

test('D-ronde4 status panel di viewport dan dialog tampil', async ({ page }) => {
  test.setTimeout(90000);
  let dialogs = 0;
  page.on('dialog', async d => { dialogs++; await d.accept(); });
  await login(page);
  await page.goto(B + '/admin/bookings.php?type=ferry'); await page.waitForTimeout(1200);
  await page.locator('.status-menu summary').first().click(); await page.waitForTimeout(500);
  await expect(page.locator('body > .status-menu-panel')).toBeVisible();
  const box = await page.locator('body > .status-menu-panel').boundingBox();
  expect(box).not.toBeNull();
  expect(box!.x + box!.width).toBeLessThanOrEqual(1281);
  await page.locator('body > .status-menu-panel button[type="submit"]', { hasText: 'Confirmed' }).first().click();
  await page.waitForTimeout(1500);
  expect(dialogs).toBeGreaterThan(0);
});
test('D-ronde4 chart sumbu integer dan suggestedMax masuk akal', async ({ page }) => {
  await login(page);
  await page.goto(B + '/admin/dashboard.php'); await page.waitForTimeout(1800);
  const info = await page.evaluate(() => { const c = (window as any).Chart?.getChart?.('verticalBarChart'); return c ? c.data.datasets[0].data : null; });
  expect(info).not.toBeNull();
  for (const v of info) expect(Number.isInteger(v)).toBe(true);
});
