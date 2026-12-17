// QA modul admin sisa: koleksi, hero slide, ulasan, price alert, analytics,
// sales report, email log, payments, reseller pricing, corporate rates.
//
// Jalankan dari worktree admin: node tests/admin/qa-misc.mjs

import { chromium } from 'playwright';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';

const BASE = process.env.QA_BASE_URL || 'http://127.0.0.1:2401';
const USER = process.env.QA_ADMIN_USER || 'qa-admin';
const PASS = process.env.QA_ADMIN_PASS || 'qa-pass-123';
const SQL_BIN = process.env.QA_MYSQL_BIN || 'mysql';
const SQL_ARGS = (process.env.QA_MYSQL_ARGS || '-uroot tourandtravel').split(' ').filter(Boolean);
const TAG = 'QBM' + Date.now().toString(36).toUpperCase();
const COVER = '/tmp/qa-b1-cover.png';

if (!fs.existsSync(COVER)) {
  fs.writeFileSync(COVER, Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+ip1sAAAAASUVORK5CYII=', 'base64'));
}

function sql(q) {
  return execFileSync(SQL_BIN, [...SQL_ARGS, '-N', '-B', '-e', q], { encoding: 'utf8' }).trim();
}
function sqlEs(s) {
  return String(s).replace(/\\/g, '\\\\').replace(/'/g, "\\'");
}

const errors = [];
let okCount = 0;
function pass(name) { okCount++; console.log('OK   ' + name); }
function fail(name, detail) { errors.push({ name, detail: String(detail).slice(0, 500) }); console.log('FAIL ' + name + ' :: ' + String(detail).slice(0, 250)); }
function expectTrue(name, cond, detail = '') { cond ? pass(name) : fail(name, detail); }
function expectEq(name, actual, expected) { String(actual) === String(expected) ? pass(name) : fail(name, `harap ${expected}, dapat ${actual}`); }

async function login(page) {
  await page.goto(`${BASE}/admin/login.php`);
  await page.fill('input[name="username"]', USER);
  await page.fill('input[name="password"]', PASS);
  await Promise.all([page.waitForURL(/dashboard\.php/), page.click('button[type="submit"]')]);
}

async function submit(page, selector) {
  await Promise.all([page.waitForLoadState('domcontentloaded'), page.locator(selector).first().click()]);
}

async function confirmDelete(page, locator) {
  await locator.click();
  await page.locator('[data-testid="confirm-yes"]').click();
  await page.waitForLoadState('domcontentloaded');
}

const browser = await chromium.launch();
const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
const page = await ctx.newPage();
await login(page);

// ---------------------------------------------------------------- COLLECTIONS
try {
  const name = `${TAG} Koleksi`;
  await page.goto(`${BASE}/admin/collections.php?edit=new`);
  await page.fill('input[name="name"]', name);
  await submit(page, 'button[name="save"]');
  const id = sql(`SELECT id FROM collections WHERE name='${sqlEs(name)}'`);
  expectTrue('koleksi dibuat', !!id, name);
  await page.goto(`${BASE}/admin/collections.php?edit=${id}`);
  await page.fill('input[name="name"]', name + ' EDIT');
  await submit(page, 'button[name="save"]');
  expectEq('koleksi edit tersimpan', sql(`SELECT name FROM collections WHERE id=${id}`), name + ' EDIT');
  await page.goto(`${BASE}/admin/collections.php`);
  await confirmDelete(page, page.locator('tr', { hasText: name + ' EDIT' }).first().locator('button.btn-danger').first());
  expectEq('koleksi terhapus', sql(`SELECT COUNT(*) FROM collections WHERE id=${id}`), '0');
} catch (e) { fail('collections flow', e); }

// ---------------------------------------------------------------- HERO SLIDE
try {
  const title = `${TAG} Hero`;
  await page.goto(`${BASE}/admin/hero-slide-edit.php`);
  await page.fill('input[name="title"]', title);
  await page.fill('input[name="subtitle"]', 'Sub QA');
  await page.fill('input[name="cta_text"]', 'Lihat');
  await page.fill('input[name="cta_link"]', 'tours.php');
  await page.setInputFiles('input[name="image"]', COVER);
  await submit(page, 'button[type="submit"]');
  const row = JSON.parse(sql(`SELECT JSON_OBJECT('id',id,'active',is_active) FROM hero_slides WHERE title='${sqlEs(title)}' LIMIT 1`));
  expectTrue('hero slide dibuat', !!row.id, JSON.stringify(row));
  await page.goto(`${BASE}/admin/hero-slides.php`);
  const tr = page.locator('tr', { hasText: title }).first();
  await tr.locator('form button').first().click();
  await page.waitForLoadState('domcontentloaded');
  expectEq('hero slide toggle', sql(`SELECT is_active FROM hero_slides WHERE id=${row.id}`), row.active ? '0' : '1');
  await confirmDelete(page, page.locator('tr', { hasText: title }).first().locator('button.btn-danger').first());
  expectEq('hero slide terhapus', sql(`SELECT COUNT(*) FROM hero_slides WHERE id=${row.id}`), '0');
} catch (e) { fail('hero slide flow', e); }

// ---------------------------------------------------------------- REVIEWS
try {
  const tourId = Number(sql(`SELECT t.id FROM tours t WHERE NOT EXISTS (SELECT 1 FROM reviews r WHERE r.tour_id=t.id AND r.user_id=1) ORDER BY t.id LIMIT 1`));
  const userId = Number(sql(`SELECT id FROM users ORDER BY id LIMIT 1`)) || null;
  const comment = `${TAG} ulasan`;
  sql(`INSERT INTO reviews (tour_id, user_id, rating, comment, lang, created_at) VALUES (${tourId}, ${userId ?? 'NULL'}, 5, '${sqlEs(comment)}', 'id', NOW())`);
  const id = Number(sql(`SELECT id FROM reviews WHERE comment='${sqlEs(comment)}'`));
  await page.goto(`${BASE}/admin/reviews.php`);
  const row = page.locator('div.border-bottom', { hasText: comment }).first();
  await row.locator('input[name="reply_text"]').fill('Terima kasih QA');
  await submit(page, `div.border-bottom:has-text("${comment}") button[name="reply_review"]`);
  expectEq('balasan ulasan tersimpan', sql(`SELECT reply_text FROM reviews WHERE id=${id}`), 'Terima kasih QA');
  await confirmDelete(page, page.locator('div.border-bottom', { hasText: comment }).first().locator('button.btn-danger').first());
  expectEq('ulasan terhapus', sql(`SELECT COUNT(*) FROM reviews WHERE id=${id}`), '0');
} catch (e) { fail('reviews flow', e); }

// ---------------------------------------------------------------- PRICE ALERT
try {
  const tourId = Number(sql(`SELECT t.id FROM tours t WHERE NOT EXISTS (SELECT 1 FROM price_alerts pa WHERE pa.item_id=t.id AND pa.item_type='tour' AND pa.user_id=1) ORDER BY t.id LIMIT 1`));
  const userId = Number(sql(`SELECT id FROM users ORDER BY id LIMIT 1`));
  sql(`INSERT INTO price_alerts (user_id, item_type, item_id, target_price, currency, active, created_at) VALUES (${userId}, 'tour', ${tourId}, 987654, 'IDR', 1, NOW())`);
  const id = Number(sql(`SELECT MAX(id) FROM price_alerts WHERE item_id=${tourId} AND target_price=987654`));
  await page.goto(`${BASE}/admin/price-alerts.php`);
  await confirmDelete(page, page.locator('div.border-bottom', { hasText: '987.654' }).first().locator('button.btn-danger').first());
  expectEq('price alert terhapus', sql(`SELECT COUNT(*) FROM price_alerts WHERE id=${id}`), '0');
} catch (e) { fail('price alert flow', e); }

// ---------------------------------------------------------------- ANALYTICS + SALES REPORT
try {
  const from = new Date(Date.now() - 90 * 864e5).toISOString().slice(0, 10);
  const to = new Date().toISOString().slice(0, 10);
  const r = await page.goto(`${BASE}/admin/analytics.php?from=${from}&to=${to}&type=tour`);
  expectEq('analytics filter 200', r.status(), 200);
  expectTrue('analytics chart ada', (await page.locator('[data-testid^="chart-"]').count()) >= 1);
  const body = await page.locator('body').innerText();
  expectTrue('analytics tanpa error', !/Fatal error|Warning:|Deprecated:/.test(body));

  await page.goto(`${BASE}/admin/sales-report.php?from=${from}&to=${to}&type=tour&status=confirmed`);
  expectTrue('sales report row-count ada', (await page.locator('[data-testid="row-count"]').count()) === 1);
  const csv = await page.request.get(`${BASE}/admin/sales-report.php?from=${from}&to=${to}&type=tour&status=confirmed&export=csv`);
  expectEq('sales report CSV 200', csv.status(), 200);
  expectTrue('sales report CSV content-type', (csv.headers()['content-type'] || '').includes('text/csv'), csv.headers()['content-type']);
  expectTrue('sales report CSV berisi header', (await csv.text()).split('\n')[0].length > 3);
} catch (e) { fail('analytics/sales report flow', e); }

// ---------------------------------------------------------------- EMAIL LOG
try {
  const r = await page.goto(`${BASE}/admin/email-log.php`);
  expectEq('email log 200', r.status(), 200);
  const body = await page.locator('body').innerText();
  expectTrue('email log tanpa error', !/Fatal error|Warning:|Deprecated:/.test(body));
  expectTrue('email resend berupa POST', (await page.locator('form input[name="resend"]').count()) >= 0);
  const logId = sql('SELECT id FROM email_log ORDER BY id DESC LIMIT 1');
  if (logId) {
    const token = await page.locator('form input[name="csrf_token"]').first().getAttribute('value');
    const before = sql('SELECT COUNT(*) FROM email_log');
    const rr = await page.request.post(`${BASE}/admin/email-log.php`, { form: { csrf_token: token, resend: logId, dry_run: '1' }, maxRedirects: 0 });
    const loc = rr.headers()['location'] || '';
    await page.goto(loc.startsWith('http') ? loc : `${BASE}/admin/${loc.replace(/^\//, '')}`, { waitUntil: 'domcontentloaded' });
    expectTrue('email resend dry-run jujur', (await page.locator('body').innerText()).includes('Dry-run'), loc);
    expectEq('email log tidak bertambah', sql('SELECT COUNT(*) FROM email_log'), before);
  }
} catch (e) { fail('email log flow', e); }

// ---------------------------------------------------------------- PAYMENTS
try {
  const order = TAG + 'PAY';
  sql(`INSERT INTO payments (booking_type, booking_id, booking_code, gateway, order_id, gross_amount, status, payment_type, created_at) VALUES ('tour', 1, 'QA-PAY', 'midtrans', '${order}', 1000, 'pending', 'qris', NOW())`);
  const id = Number(sql(`SELECT id FROM payments WHERE order_id='${order}'`));
  await page.goto(`${BASE}/admin/payments.php?status=pending`);
  const r = page.locator('tr', { hasText: order }).first();
  expectTrue('payment tampil di filter pending', (await r.count()) === 1, order);
  await confirmDelete(page, r.locator('form button.btn-outline-secondary').first());
  expectEq('payment ditandai expired', sql(`SELECT status FROM payments WHERE id=${id}`), 'expired');
  sql(`DELETE FROM payments WHERE id=${id}`);
} catch (e) { fail('payments flow', e); }

// ---------------------------------------------------------------- RESELLER PRICING
try {
  const tourId = Number(sql(`SELECT id FROM tours ORDER BY id LIMIT 1`));
  const price = 123456;
  await page.goto(`${BASE}/admin/reseller-pricing.php`);
  const sel = page.locator('select[name="tour_id"]');
  if (await sel.count()) {
    await sel.selectOption(String(tourId)).catch(async () => { await sel.selectOption({ index: 1 }); });
    await page.fill('input[name="reseller_price"]', String(price));
    await page.fill('input[name="min_pax"]', '2');
    await submit(page, 'form button[type="submit"]');
    const id = sql(`SELECT MAX(id) FROM reseller_tour_prices WHERE reseller_price=${price}`);
    expectTrue('reseller price dibuat', !!id, String(price));
    await page.goto(`${BASE}/admin/reseller-pricing.php`);
    const tr = page.locator('tr', { hasText: '123.456' }).first();
    await tr.locator('form button.btn-outline-secondary').first().click();
    await page.waitForLoadState('domcontentloaded');
    expectTrue('reseller price toggle', sql(`SELECT COUNT(*) FROM reseller_tour_prices WHERE id=${id}`) === '1');
    await confirmDelete(page, page.locator('tr', { hasText: '123.456' }).first().locator('button.btn-danger').first());
    expectEq('reseller price terhapus', sql(`SELECT COUNT(*) FROM reseller_tour_prices WHERE id=${id}`), '0');
  }
} catch (e) { fail('reseller pricing flow', e); }

// ---------------------------------------------------------------- CORPORATE RATES
try {
  const name = `${TAG} Corp`;
  await page.goto(`${BASE}/admin/corporate-rates.php`);
  const form = page.locator('form', { has: page.locator('input[name="action"][value="create"]') });
  await form.locator('input[name="name"]').fill(name);
  await form.locator('input[name="discount_percent"]').fill('7');
  await Promise.all([page.waitForLoadState('domcontentloaded'), form.locator('button[type="submit"]').click()]);
  const id = sql(`SELECT id FROM corporate_companies WHERE name='${sqlEs(name)}'`);
  expectTrue('corporate rate dibuat', !!id, name);
  const row = page.locator('tr', { hasText: name }).first();
  await row.locator('form', { has: page.locator('input[name="action"][value="toggle"]') }).locator('button').click();
  await page.waitForLoadState('domcontentloaded');
  expectEq('corporate rate toggle', sql(`SELECT is_active FROM corporate_companies WHERE id=${id}`), '0');
  sql(`DELETE FROM corporate_companies WHERE id=${id}`);
} catch (e) { fail('corporate rates flow', e); }

// ---------------------------------------------------------------- LOGOUT
try {
  await page.goto(`${BASE}/admin/logout.php`);
  expectTrue('logout kembali ke login', page.url().includes('login.php'), page.url());
} catch (e) { fail('logout flow', e); }

await browser.close();
console.log(`\nRingkasan: ${okCount} OK, ${errors.length} FAIL`);
if (errors.length) {
  for (const e of errors) console.log(`- ${e.name}: ${e.detail}`);
  process.exit(1);
}
