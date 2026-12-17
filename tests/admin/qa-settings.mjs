// QA halaman Settings/konfigurasi admin: submit form dengan nilai saat ini
// (idempoten), pastikan tidak error dan tidak mengubah jumlah setting.
// Plus CRUD pengeluaran Accounting.
//
// Jalankan dari worktree admin: node tests/admin/qa-settings.mjs

import { chromium } from 'playwright';
import { execFileSync } from 'node:child_process';

const BASE = process.env.QA_BASE_URL || 'http://127.0.0.1:2401';
const USER = process.env.QA_ADMIN_USER || 'qa-admin';
const PASS = process.env.QA_ADMIN_PASS || 'qa-pass-123';
const SQL_BIN = process.env.QA_MYSQL_BIN || 'mysql';
const SQL_ARGS = (process.env.QA_MYSQL_ARGS || '-uroot tourandtravel').split(' ').filter(Boolean);
const TAG = 'QBS' + Date.now().toString(36).toUpperCase();

function sql(q) {
  return execFileSync(SQL_BIN, [...SQL_ARGS, '-N', '-B', '-e', q], { encoding: 'utf8' }).trim();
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

const SETTINGS = [
  { page: 'brand-settings.php', btn: '[data-testid="brand-save"]', label: 'Brand' },
  { page: 'currency-settings.php', btn: 'button[name="save_currency"]', label: 'Mata uang' },
  { page: 'currency-settings.php', btn: 'button[name="save_fx_buffer"]', label: 'FX buffer' },
  { page: 'chat-settings.php', btn: '[data-testid="tawk-save"]', label: 'Chat' },
  { page: 'loyalty-settings.php', btn: 'button[name="save_loyalty"]', label: 'Loyalty' },
  { page: 'hotel-api-settings.php', btn: '[data-testid="hotel-api-save"]', label: 'Hotel API' },
  { page: 'flight-api-settings.php', btn: '[data-testid="flight-api-save"]', label: 'Flight API' },
  { page: 'wa-settings.php', btn: 'form button.btn-success', label: 'WA' },
];

const browser = await chromium.launch();
const ctx = await browser.newContext({ viewport: { width: 1366, height: 900 } });
const page = await ctx.newPage();
await login(page);

for (const s of SETTINGS) {
  try {
    await page.goto(`${BASE}/admin/${s.page}`);
    await Promise.all([page.waitForLoadState('domcontentloaded'), page.locator(s.btn).first().click()]);
    const body = await page.locator('body').innerText();
    const bad = body.match(/(Fatal error|Warning|Deprecated|Notice)[^\n]{0,160}/);
    expectTrue(`${s.label} tersimpan tanpa error`, !bad, bad ? bad[0] : '');
    // Simpan kedua harus idempoten (save pertama boleh menanam default baru).
    const after1 = sql('SELECT COUNT(*) FROM settings');
    await Promise.all([page.waitForLoadState('domcontentloaded'), page.locator(s.btn).first().click()]);
    expectEq(`${s.label} simpan kedua idempoten`, sql('SELECT COUNT(*) FROM settings'), after1);
  } catch (e) {
    fail(`${s.label} flow`, e);
  }
}

// ---------------------------------------------------------------- ACCOUNTING EXPENSE
try {
  await page.goto(`${BASE}/admin/accounting.php`);
  await page.click('[data-testid="add-expense-btn"]');
  await page.locator('#expenseModal.show').waitFor();
  await page.selectOption('#expenseCategory', { index: 1 });
  await page.fill('input[name="amount"]', '123456');
  await page.fill('input[name="description"]', `${TAG} biaya`);
  await Promise.all([page.waitForLoadState('domcontentloaded'), page.click('[data-testid="expense-submit"]')]);
  const id = sql(`SELECT id FROM expenses WHERE description='${TAG} biaya' ORDER BY id DESC LIMIT 1`);
  expectTrue('pengeluaran dibuat', !!id, TAG);
  await page.goto(`${BASE}/admin/accounting.php`);
  await page.locator('tr', { hasText: TAG + ' biaya' }).first().locator('[data-testid="delete-expense"]').click();
  await page.locator('[data-testid="confirm-yes"]').click();
  await page.waitForLoadState('domcontentloaded');
  expectEq('pengeluaran terhapus', sql(`SELECT COUNT(*) FROM expenses WHERE id=${id}`), '0');
} catch (e) { fail('accounting expense flow', e); }

await browser.close();
console.log(`\nRingkasan: ${okCount} OK, ${errors.length} FAIL`);
if (errors.length) {
  for (const e of errors) console.log(`- ${e.name}: ${e.detail}`);
  process.exit(1);
}
