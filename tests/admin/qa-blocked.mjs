// Dogfood aman untuk route "Blocked": kirim WA/push/topup TIDAK benar-benar
// dijalankan. Memakai dry-run / aksi baca-saja / error validasi yang jujur.
//
// Jalankan dari worktree admin: node tests/admin/qa-blocked.mjs

import { chromium } from 'playwright';
import { execFileSync } from 'node:child_process';

const BASE = process.env.QA_BASE_URL || 'http://127.0.0.1:2401';
const USER = process.env.QA_ADMIN_USER || 'qa-admin';
const PASS = process.env.QA_ADMIN_PASS || 'qa-pass-123';
const SQL_BIN = process.env.QA_MYSQL_BIN || 'mysql';
const SQL_ARGS = (process.env.QA_MYSQL_ARGS || '-uroot tourandtravel').split(' ').filter(Boolean);
const TAG = 'QBK' + Date.now().toString(36).toUpperCase();

function sql(q) {
  return execFileSync(SQL_BIN, [...SQL_ARGS, '-N', '-B', '-e', q], { encoding: 'utf8' }).trim();
}

const errors = [];
let okCount = 0;
function pass(name) { okCount++; console.log('OK   ' + name); }
function fail(name, detail) { errors.push({ name, detail: String(detail).slice(0, 500) }); console.log('FAIL ' + name + ' :: ' + String(detail).slice(0, 250)); }
function expectTrue(name, cond, detail = '') { cond ? pass(name) : fail(name, detail); }
function expectEq(name, a, b) { String(a) === String(b) ? pass(name) : fail(name, `harap ${b}, dapat ${a}`); }

async function login(page) {
  await page.goto(`${BASE}/admin/login.php`);
  await page.fill('input[name="username"]', USER);
  await page.fill('input[name="password"]', PASS);
  await Promise.all([page.waitForURL(/dashboard\.php/), page.click('button[type="submit"]')]);
}

const browser = await chromium.launch();
const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
const page = await ctx.newPage();
await login(page);

await page.goto(`${BASE}/admin/bookings.php`);
const csrf = await page.locator('input[name="csrf_token"]').first().getAttribute('value');

// ---------------------------------------------------------------- SEND PUSH (dry-run)
try {
  let r = await page.request.post(`${BASE}/admin/ajax/send-push.php`, { headers: { 'X-CSRF-Token': csrf }, data: '{bukan json' });
  expectEq('push: body invalid ditolak', r.status(), 400);
  r = await page.request.post(`${BASE}/admin/ajax/send-push.php`, { headers: { 'X-CSRF-Token': csrf }, data: { target: 'all' } });
  expectEq('push: judul kosong ditolak', r.status(), 400);
  expectTrue('push: pesan error jujur', /wajib diisi/.test(await r.text()));

  sql(`INSERT INTO fcm_tokens (user_id, token, platform, lang, created_at, updated_at) VALUES (1, '${TAG}-TOKEN', 'android', 'id', NOW(), NOW())`);
  const tid = sql(`SELECT id FROM fcm_tokens WHERE token='${TAG}-TOKEN'`);
  r = await page.request.post(`${BASE}/admin/ajax/send-push.php`, { headers: { 'X-CSRF-Token': csrf }, data: { target: 'all', title_id: 'QA', body_id: 'QA dry', dry_run: true } });
  const j = JSON.parse(await r.text());
  expectTrue('push: dry-run tidak mengirim', j.ok === true && j.dry_run === true && Number(j.tokens) >= 1, JSON.stringify(j));
  expectEq('push: dry-run tidak membuat log', sql(`SELECT COUNT(*) FROM push_log WHERE title='QA'`), '0');
  sql(`DELETE FROM fcm_tokens WHERE id=${tid}`);
} catch (e) { fail('send-push route', e); }

// ---------------------------------------------------------------- TRANSLATE AI (dry-run)
try {
  let r = await page.request.post(`${BASE}/admin/ajax/tour-translate-ai.php`, { headers: { 'X-CSRF-Token': csrf }, data: '{bukan json' });
  expectEq('translate: body invalid ditolak', r.status(), 400);
  r = await page.request.post(`${BASE}/admin/ajax/tour-translate-ai.php`, { headers: { 'X-CSRF-Token': csrf }, data: { source_lang: 'id', fields: {} } });
  expectEq('translate: tanpa field ditolak', r.status(), 400);
  r = await page.request.post(`${BASE}/admin/ajax/tour-translate-ai.php`, { headers: { 'X-CSRF-Token': csrf }, data: { source_lang: 'id', fields: { title: 'QA Judul' }, dry_run: true } });
  const j = JSON.parse(await r.text());
  expectTrue('translate: dry-run tanpa panggil AI', j.ok === true && j.dry_run === true && j.fields.includes('title'), JSON.stringify(j));
} catch (e) { fail('tour-translate-ai route', e); }

// ---------------------------------------------------------------- WA TEST (dry-run)
try {
  await page.goto(`${BASE}/admin/wa-settings.php`);
  const before = sql(`SELECT COUNT(*) FROM settings`);
  const wr = await page.request.post(`${BASE}/admin/wa-test.php`, { headers: { 'X-CSRF-Token': csrf }, form: { test_phone: '628123456789', dry_run: '1' }, maxRedirects: 0 });
  const loc = wr.headers()['location'] || '';
  await page.goto(loc.startsWith('http') ? loc : `${BASE}/admin/${loc.replace(/^\//, '')}`, { waitUntil: 'domcontentloaded' });
  const body = await page.locator('body').innerText();
  expectTrue('wa-test: dry-run jujur', /Dry-run/i.test(body), body.slice(0, 160));
  expectEq('wa-test: tidak mengubah setting', sql(`SELECT COUNT(*) FROM settings`), before);
} catch (e) { fail('wa-test route', e); }

// ---------------------------------------------------------------- WA AJAX (baca-saja)
try {
  const r = await page.request.get(`${BASE}/admin/wa-ajax.php?action=status`);
  const j = JSON.parse(await r.text());
  expectTrue('wa-ajax: status JSON jujur', typeof j.success === 'boolean', JSON.stringify(j).slice(0, 200));
  if (j.success === false) expectTrue('wa-ajax: error punya pesan', typeof j.error === 'string' && j.error.length > 0, JSON.stringify(j));
  await page.goto(`${BASE}/admin/wa-settings.php`);
  const fr = await page.evaluate(async () => {
    const res = await fetch('wa-ajax.php', { method: 'POST', body: new URLSearchParams({ action: 'status' }) });
    return { status: res.status, text: (await res.text()).slice(0, 200) };
  });
  expectTrue('wa-ajax: POST dari halaman tidak 403', fr.status === 200, JSON.stringify(fr));
} catch (e) { fail('wa-ajax route', e); }

// ---------------------------------------------------------------- RESELLER TOPUP (dry-run)
try {
  const uid = Number(sql(`SELECT id FROM users LIMIT 1`));
  const walletBefore = sql(`SELECT COALESCE(SUM(amount),0) FROM wallet_transactions WHERE user_id=${uid}`);
  sql(`INSERT INTO reseller_topups (user_id, amount, payment_method, status, created_at) VALUES (${uid}, 1000, 'bank_transfer', 'pending', NOW())`);
  const tid = Number(sql(`SELECT MAX(id) FROM reseller_topups WHERE user_id=${uid} AND status='pending'`));
  await page.goto(`${BASE}/admin/reseller-topups.php`);
  const row = page.locator('div.card', { hasText: 'Rp 1.000' }).first();
  expectTrue('topup QA tampil', (await row.count()) >= 1, String(tid));
  const tr = await page.request.post(`${BASE}/admin/reseller-topups.php`, { headers: { 'X-CSRF-Token': csrf }, form: { action: 'approved', topup_id: String(tid), admin_note: 'QA dry-run', dry_run: '1' }, maxRedirects: 0 });
  const loc = tr.headers()['location'] || '';
  await page.goto(loc.startsWith('http') ? loc : `${BASE}/admin/${loc.replace(/^\//, '')}`, { waitUntil: 'domcontentloaded' });
  const body = await page.locator('body').innerText();
  expectTrue('topup: dry-run jujur', /Dry-run/i.test(body), body.slice(0, 160));
  expectEq('topup: status tidak berubah', sql(`SELECT status FROM reseller_topups WHERE id=${tid}`), 'pending');
  expectEq('topup: saldo tidak berubah', sql(`SELECT COALESCE(SUM(amount),0) FROM wallet_transactions WHERE user_id=${uid}`), walletBefore);
  sql(`DELETE FROM reseller_topups WHERE id=${tid}`);
} catch (e) { fail('reseller-topups route', e); }

// ---------------------------------------------------------------- APPEARANCE (hidden)
try {
  const r = await page.goto(`${BASE}/admin/appearance.php`, { waitUntil: 'domcontentloaded' });
  expectTrue('appearance: redirect ke dashboard (by design)', page.url().includes('dashboard.php'), page.url());
  const body = await page.locator('body').innerText();
  expectTrue('appearance: tanpa error', !/(Fatal error|Warning:|Uncaught)/.test(body));
} catch (e) { fail('appearance route', e); }

await browser.close();
console.log(`\nRingkasan: ${okCount} OK, ${errors.length} FAIL`);
if (errors.length) {
  for (const e of errors) console.log(`- ${e.name}: ${e.detail}`);
  process.exit(1);
}
