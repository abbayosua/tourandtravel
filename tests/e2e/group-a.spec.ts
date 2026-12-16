import { test, expect } from '@playwright/test';
const B = process.env.E2E_BASE_URL || 'http://localhost:8100';
test('SGD label+filter konsisten tanpa S$$', async ({ page }) => {
  await page.goto(B + '/hotels.php'); await page.waitForTimeout(600);
  await page.locator('#currencyDropdown').click();
  await page.locator('.currency-btn[data-currency="SGD"]').click();
  await page.waitForTimeout(1800);
  await expect(page.locator('#currencyLabel')).toHaveText('SGD');
  const card = await page.locator('[data-testid="card-price"]').first().textContent();
  expect(card).toContain('S$'); expect(card).not.toContain('S$$');
  const mn = await page.locator('#hPriceMinLabel').textContent();
  expect(mn).toContain('S$');
  await page.reload(); await page.waitForTimeout(800);
  await expect(page.locator('#currencyLabel')).toHaveText('SGD');
});
test('hotel detail total sinkron promo bertahan', async ({ page }) => {
  await page.goto(B + '/hotel-detail.php?slug=aston-hotel-batam'); await page.waitForTimeout(800);
  await expect(page.locator('#totalDisplay')).toContainText('1,105,000');
  await page.locator('#promoCodeHotel').fill('HEMAT10');
  await page.locator('.klook-promo-btn').click(); await page.waitForTimeout(1200);
  await expect(page.locator('#promoDiscountRow')).toBeVisible();
  const t1 = await page.locator('#totalDisplay').textContent();
  await page.locator('.room-select-btn').nth(2).click(); await page.waitForTimeout(1500);
  await expect(page.locator('#promoCodeHotel')).toHaveValue('HEMAT10');
  const t2 = await page.locator('#totalDisplay').textContent();
  expect(t2).not.toEqual(t1);
});
test('suggest Aston menemukan hotel', async ({ page }) => {
  await page.goto(B + '/hotels.php'); await page.waitForTimeout(500);
  await page.locator('#voyageHotelCity').fill('Aston'); await page.waitForTimeout(1200);
  await expect(page.locator('#voyageHotelCityDrop')).toContainText('Aston');
});
test('tour sort termurah via pilihan', async ({ page }) => {
  await page.goto(B + '/tours.php'); await page.waitForTimeout(500);
  await page.locator('select[name="sort"]').selectOption('termurah');
  await page.waitForTimeout(1200);
  expect(page.url()).toContain('sort=termurah');
  const v = await page.locator('select[name="sort"]').inputValue();
  expect(v).toBe('termurah');
});
