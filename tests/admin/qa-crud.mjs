// QA CRUD admin end-to-end (create/edit/delete + upload + sinkron frontend).
// Jalankan dari worktree admin:
//   node tests/admin/qa-crud.mjs
// Prasyarat: server lokal di QA_BASE_URL dan DB lokal MySQL root tanpa password.

import { chromium } from 'playwright';
import { execFileSync } from 'node:child_process';
import fs from 'node:fs';

const BASE = process.env.QA_BASE_URL || 'http://127.0.0.1:2401';
const USER = process.env.QA_ADMIN_USER || 'qa-admin';
const PASS = process.env.QA_ADMIN_PASS || 'qa-pass-123';
const SQL_BIN = process.env.QA_MYSQL_BIN || 'mysql';
const SQL_ARGS = (process.env.QA_MYSQL_ARGS || '-uroot tourandtravel').split(' ').filter(Boolean);
const TAG = 'QA-B1-' + Date.now();
const COVER = '/tmp/qa-b1-cover.png';

function sql(q) {
  return execFileSync(SQL_BIN, [...SQL_ARGS, '-N', '-B', '-e', q], { encoding: 'utf8' }).trim();
}
function sqlEs(s) {
  return String(s).replace(/\\/g, '\\\\').replace(/'/g, "\\'");
}

fs.writeFileSync(COVER, Buffer.from('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+ip1sAAAAASUVORK5CYII=', 'base64'));

const errors = [];
const ok = [];
function pass(name) { ok.push(name); console.log('OK   ' + name); }
function fail(name, detail) { errors.push({ name, detail: String(detail).slice(0, 600) }); console.log('FAIL ' + name + ' :: ' + String(detail).slice(0, 300)); }
function expectEq(name, actual, expected) { String(actual) === String(expected) ? pass(name) : fail(name, `harap ${expected}, dapat ${actual}`); }
function expectTrue(name, cond, detail = '') { cond ? pass(name) : fail(name, detail); }

async function login(page, u = USER, p = PASS) {
  await page.goto(`${BASE}/admin/login.php`);
  await page.fill('input[name="username"]', u);
  await page.fill('input[name="password"]', p);
  await Promise.all([page.waitForURL(/dashboard\.php/), page.click('button[type="submit"]')]);
}

async function submit(page, selector) {
  await Promise.all([page.waitForLoadState('domcontentloaded'), page.click(selector)]);
}

async function confirmDelete(page, locator) {
  await locator.click();
  await page.locator('[data-testid="confirm-yes"]').click();
  await page.waitForLoadState('domcontentloaded');
}

const browser = await chromium.launch();
const ctx = await browser.newContext({ viewport: { width: 1920, height: 1080 } });
const page = await ctx.newPage();
await login(page);

// ---------------------------------------------------------------- HOTEL
try {
  const name = `${TAG} Hotel`;
  await page.goto(`${BASE}/admin/hotel-add.php`);
  await page.fill('input[name="name"]', name);
  await page.fill('input[name="city"]', 'QA City');
  await page.fill('input[name="price"]', '123456');
  await page.fill('textarea[name="description"]', 'Deskripsi QA batch 1');
  await page.setInputFiles('input[name="cover_image"]', COVER);
  await submit(page, 'button[type="submit"]');
  const row = JSON.parse(sql(`SELECT JSON_OBJECT('id',id,'cover',cover_image,'active',is_active) FROM hotels WHERE name='${sqlEs(name)}'`));
  expectTrue('hotel dibuat', !!row.id, JSON.stringify(row));
  expectTrue('hotel cover terupload', !!row.cover && row.cover.startsWith(BASE + '/uploads/') && fs.existsSync('uploads/' + row.cover.split('/').pop()), row.cover);
  expectEq('hotel default aktif', row.active, 1);
  const front = await (await page.request.get(`${BASE}/hotels.php`)).text();
  expectTrue('hotel tampil di frontend', front.includes(name), 'nama tidak ada di hotels.php');
  const adminList = await (await page.request.get(`${BASE}/admin/hotels.php`)).text();
  expectTrue('hotel tampil di admin list', adminList.includes(name));

  await page.goto(`${BASE}/admin/hotel-edit.php?id=${row.id}`);
  await page.fill('input[name="name"]', name + ' EDIT');
  await page.fill('input[name="price"]', '654321');
  await submit(page, 'button[type="submit"]');
  expectEq('hotel edit tersimpan', sql(`SELECT price_per_night FROM hotels WHERE id=${row.id}`), '654321.00');

  await page.goto(`${BASE}/admin/hotels.php`);
  const tr = page.locator('tr', { hasText: name + ' EDIT' }).first();
  await confirmDelete(page, tr.locator('button.btn-danger').first());
  expectEq('hotel terhapus', sql(`SELECT COUNT(*) FROM hotels WHERE id=${row.id}`), '0');
} catch (e) { fail('hotel flow', e); }

// ---------------------------------------------------------------- PROMO
try {
  const code = `${TAG.replace(/-/g, '')}`.slice(0, 30);
  await page.goto(`${BASE}/admin/promo-codes.php`);
  await page.fill('input[name="code"]', code);
  await page.fill('input[name="discount_value"]', '10');
  await submit(page, 'button[name="save"]');
  const id = sql(`SELECT id FROM promo_codes WHERE code='${sqlEs(code)}'`);
  expectTrue('promo dibuat', !!id, code);
  await page.goto(`${BASE}/admin/promo-codes.php?edit=${id}`);
  await page.fill('input[name="discount_value"]', '15');
  await submit(page, 'button[name="save"]');
  expectEq('promo edit tersimpan', sql(`SELECT discount_value FROM promo_codes WHERE id=${id}`), '15.00');
  await page.goto(`${BASE}/admin/promo-codes.php`);
  const tr = page.locator('tr', { hasText: code }).first();
  await confirmDelete(page, tr.locator('button.btn-danger').first());
  expectEq('promo terhapus', sql(`SELECT COUNT(*) FROM promo_codes WHERE id=${id}`), '0');
} catch (e) { fail('promo flow', e); }

// ---------------------------------------------------------------- FAQ
try {
  const cat = `${TAG} Kategori`;
  await page.goto(`${BASE}/admin/faq-category-edit.php`);
  await page.fill('input[name="name"]', cat);
  await submit(page, 'button[type="submit"]');
  const catId = sql(`SELECT id FROM faq_categories WHERE name='${sqlEs(cat)}'`);
  expectTrue('faq kategori dibuat', !!catId, cat);

  const q = `${TAG} Pertanyaan?`;
  await page.goto(`${BASE}/admin/faq-edit.php`);
  await page.fill('input[name="question"]', q);
  await page.fill('textarea[name="answer"]', 'Jawaban QA batch 1.');
  await page.selectOption('select[name="category_id"]', String(catId));
  await submit(page, 'button[type="submit"]');
  const itemId = sql(`SELECT id FROM faq_items WHERE question='${sqlEs(q)}'`);
  expectTrue('faq item dibuat', !!itemId, q);

  await page.goto(`${BASE}/admin/faq-edit.php?id=${itemId}`);
  await page.fill('input[name="question"]', q + ' EDIT');
  await submit(page, 'button[type="submit"]');
  expectEq('faq item edit tersimpan', sql(`SELECT question FROM faq_items WHERE id=${itemId}`), q + ' EDIT');

  await page.goto(`${BASE}/admin/faq.php`);
  const tr = page.locator('tr', { hasText: q + ' EDIT' }).first();
  await confirmDelete(page, tr.locator('button.btn-danger').first());
  expectEq('faq item terhapus', sql(`SELECT COUNT(*) FROM faq_items WHERE id=${itemId}`), '0');
  await page.goto(`${BASE}/admin/faq-category.php`);
  const trc = page.locator('tr', { hasText: cat }).first();
  await confirmDelete(page, trc.locator('button.btn-danger').first());
  expectEq('faq kategori terhapus', sql(`SELECT COUNT(*) FROM faq_categories WHERE id=${catId}`), '0');
} catch (e) { fail('faq flow', e); }

// ---------------------------------------------------------------- NAV MENU
try {
  const label = `${TAG} Menu`;
  await page.goto(`${BASE}/admin/nav-menus.php?edit=new`);
  await page.fill('input[name="label"]', label);
  await page.fill('input[name="url"]', 'tours.php');
  await submit(page, 'button[name="save"]');
  const id = sql(`SELECT id FROM nav_menus WHERE label='${sqlEs(label)}'`);
  expectTrue('nav menu dibuat', !!id, label);
  await page.goto(`${BASE}/admin/nav-menus.php`);
  const tr = page.locator('tr', { hasText: label }).first();
  await tr.locator('form button[type="submit"]').first().click();
  await page.waitForLoadState('domcontentloaded');
  expectEq('nav menu toggle nonaktif', sql(`SELECT is_active FROM nav_menus WHERE id=${id}`), '0');
  const tr2 = page.locator('tr', { hasText: label }).first();
  await confirmDelete(page, tr2.locator('button.btn-danger').first());
  expectEq('nav menu terhapus', sql(`SELECT COUNT(*) FROM nav_menus WHERE id=${id}`), '0');
} catch (e) { fail('nav flow', e); }

// ---------------------------------------------------------------- ADMIN AKUN STAFF
try {
  const uname = `qa-staff-${Date.now()}`;
  await page.goto(`${BASE}/admin/admins.php?action=create`);
  await page.click('input[name="username"]');
  await page.fill('input[name="username"]', uname);
  await page.fill('input[name="password"]', 'qa-staff-123');
  await page.selectOption('select[name="role"]', 'staff');
  await page.check('#g-bookings');
  await submit(page, '#adminForm button[type="submit"]');
  const id = sql(`SELECT id FROM admins WHERE username='${sqlEs(uname)}'`);
  expectTrue('admin staff dibuat', !!id, uname);
  expectEq('grant bookings tersimpan', sql(`SELECT COUNT(*) FROM admin_permissions WHERE admin_id=${id} AND page_key='bookings'`), '1');

  const ctx2 = await browser.newContext();
  const p2 = await ctx2.newPage();
  await login(p2, uname, 'qa-staff-123');
  const r1 = await p2.goto(`${BASE}/admin/bookings.php`);
  expectEq('staff bisa buka halaman granted', r1.status(), 200);
  await p2.goto(`${BASE}/admin/tours.php`);
  expectTrue('staff dipantulkan dari halaman tak granted', p2.url().includes('dashboard.php'), p2.url());
  await ctx2.close();

  await page.goto(`${BASE}/admin/admins.php`);
  const tr = page.locator('tr', { hasText: uname }).first();
  await confirmDelete(page, tr.locator('button.btn-outline-danger').first());
  expectEq('admin staff terhapus', sql(`SELECT COUNT(*) FROM admins WHERE id=${id}`), '0');
} catch (e) { fail('admin akun flow', e); }

// ---------------------------------------------------------------- TOUR
try {
  const title = `${TAG} Tour`;
  await page.goto(`${BASE}/admin/tour-add.php`);
  await page.fill('input[name="title"]', title);
  await page.fill('textarea[name="description"]', 'Deskripsi QA tour batch 1.');
  await page.fill('input[name="category"]', 'QA');
  await page.fill('input[name="price"]', '250000');
  await page.fill('input[name="max_participants"]', '7');
  await page.setInputFiles('input[name="cover_image"]', COVER);
  const active = page.locator('input[name="is_active"]');
  if (!(await active.isChecked())) await active.check();
  await submit(page, 'button[type="submit"]');
  const row = JSON.parse(sql(`SELECT JSON_OBJECT('id',id,'cover',cover_image,'active',is_active) FROM tours WHERE title='${sqlEs(title)}'`));
  expectTrue('tour dibuat', !!row.id, JSON.stringify(row));
  expectTrue('tour cover terupload', !!row.cover, row.cover);
  expectEq('tour aktif', row.active, 1);
  const front = await (await page.request.get(`${BASE}/tours.php?search=${encodeURIComponent(title)}`)).text();
  expectTrue('tour tampil di frontend', front.includes(title), 'judul tidak ada di tours.php');

  await page.goto(`${BASE}/admin/tour-edit.php?id=${row.id}`);
  await page.fill('input[name="price"]', '275000');
  await submit(page, '#tourEditForm button[type="submit"]');
  expectEq('tour harga edit tersimpan', sql(`SELECT price FROM tours WHERE id=${row.id}`), '275000.00');

  await page.goto(`${BASE}/admin/tour-edit.php?id=${row.id}`);
  await page.setInputFiles('input[name="gallery_images[]"]', COVER);
  await submit(page, 'button[name="add_gallery"]');
  expectEq('tour galeri ditambah', sql(`SELECT COUNT(*) FROM tour_images WHERE tour_id=${row.id}`), '1');
  await page.goto(`${BASE}/admin/tour-edit.php?id=${row.id}`);
  page.once('dialog', (d) => d.accept());
  await page.click('a[href*="delete_gallery="]');
  await page.waitForLoadState('domcontentloaded');
  expectEq('tour galeri dihapus', sql(`SELECT COUNT(*) FROM tour_images WHERE tour_id=${row.id}`), '0');

  await page.goto(`${BASE}/admin/tours.php`, { waitUntil: 'domcontentloaded' });
  const tr = page.locator('tr', { hasText: title }).first();
  await confirmDelete(page, tr.locator('[data-testid="tour-trash"]').first());
  expectEq('tour terhapus', sql(`SELECT COUNT(*) FROM tours WHERE id=${row.id}`), '0');
} catch (e) { fail('tour flow', e); }

// ---------------------------------------------------------------- BOOKING (catatan, cari, filter, hapus)
try {
  const tourId = Number(sql(`SELECT id FROM tours ORDER BY id LIMIT 1`));
  const dateId = Number(sql(`SELECT id FROM tour_dates WHERE tour_id=${tourId} LIMIT 1`));
  const code = ('QB1' + Date.now().toString(36).toUpperCase()).slice(0, 10);
  const name = `${TAG} Penumpang`;
  sql(`INSERT INTO bookings (booking_code, tour_id, tour_date_id, name, email, phone, participants, total_price, status, created_at) VALUES ('${code}', ${tourId}, ${dateId}, '${sqlEs(name)}', 'qa@example.test', '081200000001', 2, 500000, 'pending', NOW())`);
  const bid = Number(sql(`SELECT id FROM bookings WHERE booking_code='${code}'`));

  await page.goto(`${BASE}/admin/bookings.php?type=tour&q=${encodeURIComponent(code)}`);
  expectTrue('booking baru tampil di admin', (await page.locator('body').innerText()).includes(code), code);
  expectEq('hasil search hanya 1 baris', await page.locator('.booking-table tbody tr').count(), 1);

  await page.goto(`${BASE}/admin/bookings.php?type=tour&status=pending&q=${encodeURIComponent(code)}`);
  expectEq('filter status pending memuat baris', await page.locator('.booking-table tbody tr').count(), 1);
  await page.goto(`${BASE}/admin/bookings.php?type=tour&status=confirmed&q=${encodeURIComponent(code)}`);
  expectTrue('filter status confirmed kosong', (await page.locator('body').innerText()).includes('Tidak ada hasil untuk pencarian Anda.'), 'baris pending ikut tampil');

  await page.goto(`${BASE}/admin/bookings.php?type=tour&q=${encodeURIComponent(code)}`);
  await page.locator('button[data-bs-target^="#noteModal"]').first().click();
  const noteModal = page.locator('.modal.show');
  await noteModal.locator('textarea[name="admin_note"]').fill('QA catatan batch 1');
  await Promise.all([page.waitForLoadState('domcontentloaded'), noteModal.locator('button[type="submit"]').click()]);
  expectEq('catatan tersimpan', sql(`SELECT admin_note FROM bookings WHERE id=${bid}`), 'QA catatan batch 1');

  await page.goto(`${BASE}/admin/bookings.php?type=tour&q=${encodeURIComponent(code)}`);
  await page.locator('button[data-bs-target^="#noteModal"]').first().click();
  const noteModal2 = page.locator('.modal.show');
  await noteModal2.locator('textarea[name="admin_note"]').fill('');
  await Promise.all([page.waitForLoadState('domcontentloaded'), noteModal2.locator('button[type="submit"]').click()]);
  expectEq('catatan bisa dikosongkan', sql(`SELECT COALESCE(admin_note,'') FROM bookings WHERE id=${bid}`), '');

  await page.goto(`${BASE}/admin/bookings.php?type=tour&q=${encodeURIComponent(code)}`);
  const statusRow = page.locator('.booking-table tbody tr').first();
  await statusRow.locator('summary').click();
  await page.locator('.status-menu-panel form', { has: page.locator('input[value="confirmed"]') }).locator('button').first().click();
  await page.locator('[data-testid="confirm-yes"]').click();
  await page.waitForLoadState('domcontentloaded');
  expectEq('status admin berubah', sql(`SELECT status FROM bookings WHERE id=${bid}`), 'confirmed');
  const track = await (await page.request.get(`${BASE}/track.php?code=${code}`)).text();
  expectTrue('status tampil di track frontend', track.includes('Dikonfirmasi'), 'track tidak memuat Dikonfirmasi');

  await page.goto(`${BASE}/admin/bookings.php?type=tour&q=${encodeURIComponent(code)}`);
  const row = page.locator('.booking-table tbody tr').first();
  await confirmDelete(page, row.locator('form button.btn-danger').first());
  expectEq('booking terhapus', sql(`SELECT COUNT(*) FROM bookings WHERE id=${bid}`), '0');
} catch (e) { fail('booking flow', e); }

// ---------------------------------------------------------------- FRONTEND → ADMIN
try {
  const pick = JSON.parse(sql(`SELECT JSON_OBJECT('slug',t.slug,'date',td.id,'tour',t.id) FROM tours t JOIN tour_dates td ON td.tour_id=t.id WHERE t.is_active=1 AND td.departure_date >= CURDATE() ORDER BY td.departure_date LIMIT 1`));
  const email = `qa-fe-${Date.now()}@example.test`;
  const detail = await (await page.request.get(`${BASE}/tour-detail.php?slug=${encodeURIComponent(pick.slug)}`)).text();
  const token = (detail.match(/name="csrf_token" value="([^"]+)"/) || [])[1];
  expectTrue('form booking frontend punya CSRF', !!token, 'token tidak ditemukan');
  const res = await page.request.post(`${BASE}/tour-detail.php?slug=${encodeURIComponent(pick.slug)}`, {
    form: {
      form_submitted: '1', csrf_token: token, tour_date_id: String(pick.date),
      name: 'QA Front User', email, phone: '081234567890', participants: '1',
      self_included: '1', notes: 'QA frontend ke admin',
    },
    maxRedirects: 0,
  }).catch(() => null);
  const inserted = JSON.parse(sql(`SELECT JSON_OBJECT('id',id,'code',booking_code,'status',status) FROM bookings WHERE email='${sqlEs(email)}' ORDER BY id DESC LIMIT 1`));
  expectTrue('booking frontend tersimpan', !!inserted.id, JSON.stringify(inserted));
  await page.goto(`${BASE}/admin/bookings.php?type=tour&q=${encodeURIComponent(inserted.code)}`);
  const body = await page.locator('body').innerText();
  expectTrue('booking frontend tampil di admin', body.includes(inserted.code) && body.includes('QA Front User'), inserted.code);
  await confirmDelete(page, page.locator('.booking-table tbody tr').first().locator('form button.btn-danger').first());
  expectEq('booking frontend terhapus dari admin', sql(`SELECT COUNT(*) FROM bookings WHERE id=${inserted.id}`), '0');
} catch (e) { fail('frontend → admin flow', e); }

await browser.close();

console.log(`\nRingkasan: ${ok.length} OK, ${errors.length} FAIL`);
if (errors.length) {
  for (const e of errors) console.log(`- ${e.name}: ${e.detail}`);
  process.exit(1);
}
