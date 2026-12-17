// QA CRUD vertikal Inventori: flights, ferries, trains, transfers, rental cars,
// attractions, eSIM. Mengisi form Tambah/Edit apa adanya lalu hapus barisnya.
// Jalankan dari worktree admin: node tests/admin/qa-verticals.mjs
// Prasyarat sama dengan qa-crud.mjs (lihat README).

import { chromium } from 'playwright';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';

const BASE = process.env.QA_BASE_URL || 'http://127.0.0.1:2401';
const USER = process.env.QA_ADMIN_USER || 'qa-admin';
const PASS = process.env.QA_ADMIN_PASS || 'qa-pass-123';
const SQL_BIN = process.env.QA_MYSQL_BIN || 'mysql';
const SQL_ARGS = (process.env.QA_MYSQL_ARGS || '-uroot tourandtravel').split(' ').filter(Boolean);
const TAG = 'QB' + Date.now().toString(36).toUpperCase();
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
function expectEq(name, actual, expected) { String(actual) === String(expected) ? pass(name) : fail(name, `harap ${expected}, dapat ${actual}`); }

async function login(page) {
  await page.goto(`${BASE}/admin/login.php`);
  await page.fill('input[name="username"]', USER);
  await page.fill('input[name="password"]', PASS);
  await Promise.all([page.waitForURL(/dashboard\.php/), page.click('button[type="submit"]')]);
}

async function submit(page) {
  const btn = page.locator('form button[type="submit"]').first();
  await Promise.all([page.waitForLoadState('domcontentloaded'), btn.click()]);
}

async function fillForm(page, unique) {
  const els = await page.locator('form input[name], form select[name], form textarea[name]').all();
  for (const el of els) {
    const name = await el.getAttribute('name');
    if (!name || /csrf|^_/.test(name)) continue;
    const tag = await el.evaluate((n) => n.tagName);
    const type = tag === 'INPUT' ? await el.getAttribute('type') : '';
    if (type === 'hidden' || type === 'file') continue;
    if (type === 'checkbox') {
      if (name === 'is_active' || name === 'instant_confirmation') await el.check().catch(() => {});
      continue;
    }
    if (type === 'time') { await el.fill(name.includes('arrival') || name.includes('to') ? '11:00' : '10:00'); continue; }
    if (type === 'date') { await el.fill(new Date().toISOString().slice(0, 10)); continue; }
    if (type === 'number') {
      const v = /price|rate|harga/.test(name) ? '123456' : /seats|participants|passengers|max/.test(name) ? '4' : /days|duration/.test(name) ? '3' : '2';
      await el.fill(v); continue;
    }
    if (tag === 'SELECT') continue; // biarkan default
    let v = 'QA ' + unique;
    if (/city/.test(name)) v = 'QA City';
    if (/route_from|from_city|from_type/.test(name)) v = 'QA Asal';
    if (/route_to|to_city|to_type/.test(name)) v = 'QA Tujuan';
    if (/description/.test(name)) v = 'Deskripsi ' + unique;
    if (/duration/.test(name)) v = '2h';
    if (/flight_number/.test(name)) v = unique.slice(0, 8).toUpperCase();
    if (/company/.test(name)) v = 'QA Ferry ' + unique;
    if (/airline/.test(name)) v = 'QA Air ' + unique;
    if (/country/.test(name)) v = 'QA';
    if (/coverage/.test(name)) v = 'QA Coverage';
    if (/data_quota/.test(name)) v = '1GB';
    await el.fill(v);
  }
  const file = page.locator('form input[name="cover_image"]');
  if (await file.count()) await file.setInputFiles(COVER);
}

const MODULES = [
  { label: 'flight', table: 'flights', add: 'flight-add.php', edit: 'flight-edit.php', list: 'flights.php', find: (u) => `flight_number='${sqlEs(u.slice(0, 8).toUpperCase())}'`, unique: (u) => 'QA Air ' + u },
  { label: 'ferry', table: 'ferries', add: 'ferry-add.php', edit: 'ferry-edit.php', list: 'ferries.php', find: (u) => `company='${sqlEs('QA Ferry ' + u)}'`, unique: (u) => u },
  { label: 'train', table: 'trains', add: 'train-edit.php', edit: 'train-edit.php', list: 'trains.php', find: (u) => `name='${sqlEs('QA ' + u)}'`, unique: (u) => u },
  { label: 'transfer', table: 'transfers', add: 'transfer-edit.php', edit: 'transfer-edit.php', list: 'transfers.php', find: (u) => `name='${sqlEs('QA ' + u)}'`, unique: (u) => u },
  { label: 'rental', table: 'rental_cars', priceDb: 'price_per_day', add: 'rental-car-add.php', edit: 'rental-car-edit.php', list: 'rental-cars.php', find: (u) => `name='${sqlEs('QA ' + u)}'`, unique: (u) => u },
  { label: 'attraction', table: 'attractions', add: 'attraction-edit.php', edit: 'attraction-edit.php', list: 'attractions.php', find: (u) => `name='${sqlEs('QA ' + u)}'`, unique: (u) => u },
  { label: 'esim', table: 'connectivity_products', add: 'esim-edit.php', edit: 'esim-edit.php', list: 'esim.php', find: (u) => `name='${sqlEs('QA ' + u)}'`, unique: (u) => u },
];

const browser = await chromium.launch();
const ctx = await browser.newContext({ viewport: { width: 1366, height: 900 } });
const page = await ctx.newPage();
await login(page);

for (const m of MODULES) {
  const u = `${TAG}${m.label}`.slice(0, 20);
  try {
    await page.goto(`${BASE}/admin/${m.add}`);
    await fillForm(page, u);
    await submit(page);
    const row = JSON.parse(sql(`SELECT JSON_OBJECT('id',id,'price',${m.priceDb || 'price'}) FROM ${m.table} WHERE ${m.find(u)} LIMIT 1`) || 'null');
    if (!row || !row.id) { fail(`${m.label} dibuat`, 'baris tidak ditemukan: ' + m.find(u)); continue; }
    pass(`${m.label} dibuat`);

    await page.goto(`${BASE}/admin/${m.edit}?id=${row.id}`);
    await page.locator('form input[name="price"]').first().fill('222222');
    await submit(page);
    expectEq(`${m.label} harga edit`, sql(`SELECT ${m.priceDb || 'price'} FROM ${m.table} WHERE id=${row.id}`), '222222.00');

    await page.goto(`${BASE}/admin/${m.list}`);
    const tr = page.locator('tr', { hasText: m.unique(u) }).first();
    if (!(await tr.count())) { fail(`${m.label} tampil di list`, m.unique(u)); }
    else {
      await tr.locator('form button.btn-danger').first().click();
      await page.locator('[data-testid="confirm-yes"]').click();
      await page.waitForLoadState('domcontentloaded');
      expectEq(`${m.label} terhapus`, sql(`SELECT COUNT(*) FROM ${m.table} WHERE id=${row.id}`), '0');
    }
  } catch (e) {
    fail(`${m.label} flow`, e);
  }
}

await browser.close();
console.log(`\nRingkasan: ${okCount} OK, ${errors.length} FAIL`);
if (errors.length) {
  for (const e of errors) console.log(`- ${e.name}: ${e.detail}`);
  process.exit(1);
}
