// QA keamanan admin: auth/session, RBAC, CSRF, validasi upload, error jujur.
//
// Jalankan dari worktree admin: node tests/admin/qa-security.mjs

import { chromium } from 'playwright';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';

const BASE = process.env.QA_BASE_URL || 'http://127.0.0.1:2401';
const USER = process.env.QA_ADMIN_USER || 'qa-admin';
const PASS = process.env.QA_ADMIN_PASS || 'qa-pass-123';
const SQL_BIN = process.env.QA_MYSQL_BIN || 'mysql';
const SQL_ARGS = (process.env.QA_MYSQL_ARGS || '-uroot tourandtravel').split(' ').filter(Boolean);
const TAG = 'QBSEC' + Date.now().toString(36).toUpperCase();

function sql(q) {
  return execFileSync(SQL_BIN, [...SQL_ARGS, '-N', '-B', '-e', q], { encoding: 'utf8' }).trim();
}
function sqlEs(s) {
  return String(s).replace(/\\/g, '\\\\').replace(/'/g, "\\'");
}
function php(code) {
  return execFileSync('php', ['-r', code], { encoding: 'utf8' }).trim();
}

const errors = [];
let okCount = 0;
function pass(name) { okCount++; console.log('OK   ' + name); }
function fail(name, detail) { errors.push({ name, detail: String(detail).slice(0, 400) }); console.log('FAIL ' + name + ' :: ' + String(detail).slice(0, 250)); }
function expectTrue(name, cond, detail = '') { cond ? pass(name) : fail(name, detail); }
function expectEq(name, a, b) { String(a) === String(b) ? pass(name) : fail(name, `harap ${b}, dapat ${a}`); }

async function login(page, u = USER, p = PASS) {
  await page.goto(`${BASE}/admin/login.php`);
  await page.fill('input[name="username"]', u);
  await page.fill('input[name="password"]', p);
  await Promise.all([page.waitForURL(/dashboard\.php/), page.click('button[type="submit"]')]);
}

const browser = await chromium.launch();

// ---------------------------------------------------------------- UNAUTH
try {
  const files = [
    ...fs.readdirSync(path.resolve('admin')).filter((f) => f.endsWith('.php')),
    'ajax/send-push.php', 'ajax/tour-translate-ai.php',
  ].filter((f) => !['login.php'].includes(f));
  const ctx = await browser.newContext();
  const p = await ctx.newPage();
  const leaks = [];
  for (const f of files) {
    const r = await p.goto(`${BASE}/admin/${f}`, { waitUntil: 'domcontentloaded' });
    const url = p.url();
    const ok = r.status() === 200 ? url.includes('login.php') : [301, 302, 303, 401, 403].includes(r.status());
    if (!ok) leaks.push(`${f}: HTTP ${r.status()} ${url}`);
  }
  expectTrue(`unauth: ${files.length} route tertutup`, leaks.length === 0, leaks.slice(0, 5).join('; '));
  const rl = await p.goto(`${BASE}/admin/login.php`);
  expectEq('unauth: login tetap 200', rl.status(), 200);
  await ctx.close();
} catch (e) { fail('unauth flow', e); }

const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
const page = await ctx.newPage();
await login(page);

// ---------------------------------------------------------------- CSRF
try {
  const cases = [
    ['bookings.php', { delete_booking: 999999, type: 'tour' }],
    ['promo-codes.php', { delete_promo: 999999 }],
    ['hotels.php', { delete_id: 999999 }],
    ['tours.php', { delete_tour: 999999 }],
    ['nav-menus.php', { delete_id: 999999 }],
    ['admins.php', { form: 'save', username: 'x' }],
    [`tour-edit.php?id=${sql('SELECT id FROM tours LIMIT 1')}`, { delete_gallery: 999999 }],
  ];
  for (const [file, form] of cases) {
    const r = await page.request.post(`${BASE}/admin/${file}`, { form, maxRedirects: 0 });
    const body = await r.text();
    expectEq(`csrf: ${file} tanpa token ditolak`, r.status(), 403);
    expectTrue(`csrf: ${file} pesan singkat`, body.trim() === 'CSRF', body.slice(0, 80));
  }
} catch (e) { fail('csrf flow', e); }

// ---------------------------------------------------------------- RBAC
try {
  const uname = `${TAG.toLowerCase()}-staff`;
  const hash = php('echo password_hash("qa-staff-123", PASSWORD_DEFAULT);');
  sql(`INSERT INTO admins (username, password_hash, role) VALUES ('${sqlEs(uname)}', '${hash}', 'staff')`);
  const id = Number(sql(`SELECT id FROM admins WHERE username='${sqlEs(uname)}'`));
  const ctx2 = await browser.newContext();
  const p2 = await ctx2.newPage();
  await login(p2, uname, 'qa-staff-123');
  const r1 = await p2.goto(`${BASE}/admin/dashboard.php`);
  expectEq('rbac: staff boleh dashboard', r1.status(), 200);
  for (const f of ['bookings.php', 'tours.php', 'brand-settings.php', 'admins.php']) {
    await p2.goto(`${BASE}/admin/${f}`, { waitUntil: 'domcontentloaded' });
    expectTrue(`rbac: staff ditolak ${f}`, p2.url().includes('dashboard.php'), p2.url());
  }
  await ctx2.close();
  sql(`DELETE FROM admins WHERE id=${id}`);
} catch (e) { fail('rbac flow', e); }

// ---------------------------------------------------------------- UPLOAD VALIDATION
try {
  const badPhp = '/tmp/qa-evil.php';
  const fakePng = '/tmp/qa-fake.png';
  const realPng = '/tmp/qa-real.png';
  fs.writeFileSync(badPhp, '<?php echo "pwn";');
  fs.writeFileSync(fakePng, 'bukan gambar');
  fs.writeFileSync(realPng, Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+ip1sAAAAASUVORK5CYII=', 'base64'));
  const before = sql('SELECT COUNT(*) FROM hotels');
  const phpFilesBefore = fs.readdirSync('uploads').filter((f) => f.endsWith('.php')).length;

  for (const [label, file, name, mime] of [
    ['php berkedok png', badPhp, 'evil.png', 'image/png'],
    ['png palsu', fakePng, 'evil.png', 'image/png'],
  ]) {
    await page.goto(`${BASE}/admin/hotel-add.php`);
    await page.fill('input[name="name"]', `${TAG} ${label}`);
    await page.fill('input[name="city"]', 'QA City');
    await page.fill('input[name="price"]', '1000');
    await page.setInputFiles('input[name="cover_image"]', { name, mimeType: mime, buffer: fs.readFileSync(file) });
    await Promise.all([page.waitForLoadState('domcontentloaded'), page.click('button[type="submit"]')]);
    const body = await page.locator('body').innerText();
    expectTrue(`upload: ${label} ditolak`, /JPG\/PNG\/WebP/.test(body), body.slice(0, 120));
  }
  expectEq('upload: tidak ada hotel tersimpan', sql('SELECT COUNT(*) FROM hotels'), before);
  expectEq('upload: tidak ada file .php baru', fs.readdirSync('uploads').filter((f) => f.endsWith('.php')).length, phpFilesBefore);

  await page.goto(`${BASE}/admin/hotel-add.php`);
  const goodName = `${TAG} valid`;
  await page.fill('input[name="name"]', goodName);
  await page.fill('input[name="city"]', 'QA City');
  await page.fill('input[name="price"]', '1000');
  await page.setInputFiles('input[name="cover_image"]', { name: 'evil.php', mimeType: 'image/png', buffer: fs.readFileSync(realPng) });
  await Promise.all([page.waitForLoadState('domcontentloaded'), page.click('button[type="submit"]')]);
  const cover = sql(`SELECT cover_image FROM hotels WHERE name='${sqlEs(goodName)}'`);
  expectTrue('upload: gambar valid tersimpan', !!cover, cover);
  expectTrue('upload: ekstensi dipaksa aman', !cover.endsWith('.php'), cover);
  const hid = sql(`SELECT id FROM hotels WHERE name='${sqlEs(goodName)}'`);
  if (hid) {
    const fn = cover.split('/').pop();
    try { fs.unlinkSync(path.join('uploads', fn)); } catch {}
    sql(`DELETE FROM hotels WHERE id=${hid}`);
  }
} catch (e) { fail('upload flow', e); }

// ---------------------------------------------------------------- ERROR HONESTY
try {
  const leaks = [];
  for (const f of ['tour-edit.php', 'hotel-edit.php', 'post-edit.php', 'faq-edit.php', 'bookings.php']) {
    const r = await page.goto(`${BASE}/admin/${f}?id=99999999`, { waitUntil: 'domcontentloaded' });
    const body = await page.locator('body').innerText();
    if (/(Stack trace|SQLSTATE|PDOException|Fatal error|on line \d+)/.test(body)) leaks.push(f);
    if (r.status() >= 500) leaks.push(`${f}: HTTP ${r.status()}`);
  }
  expectTrue('error: tidak bocor stack/SQL', leaks.length === 0, leaks.join(', '));
} catch (e) { fail('error honesty flow', e); }

// ---------------------------------------------------------------- SESSION
try {
  await page.goto(`${BASE}/admin/logout.php`);
  await page.goto(`${BASE}/admin/bookings.php`, { waitUntil: 'domcontentloaded' });
  expectTrue('session: setelah logout tertutup', page.url().includes('login.php'), page.url());

  // ID sesi harus berganti setelah login (cegah session fixation).
  const ctx3 = await browser.newContext();
  const p3 = await ctx3.newPage();
  await p3.goto(`${BASE}/admin/login.php`);
  const sid = async () => (await ctx3.cookies()).find((c) => c.name === 'PHPSESSID')?.value || '';
  const before = await sid();
  await login(p3);
  const after = await sid();
  expectTrue('session: id berganti saat login', !!before && !!after && before !== after, `${before} -> ${after}`);
  await ctx3.close();
} catch (e) { fail('session flow', e); }

await browser.close();
console.log(`\nRingkasan: ${okCount} OK, ${errors.length} FAIL`);
if (errors.length) {
  for (const e of errors) console.log(`- ${e.name}: ${e.detail}`);
  process.exit(1);
}
