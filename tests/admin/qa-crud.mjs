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
  const hotelCoverFile = 'uploads/' + row.cover.split('/').pop();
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
  const frontEdit = await (await page.request.get(`${BASE}/hotels.php`)).text();
  expectTrue('hotel edit tampil di frontend', frontEdit.includes(name + ' EDIT'), 'nama edit tidak ada');

  const roomName = 'QA Room ' + TAG;
  await page.goto(`${BASE}/admin/hotel-rooms.php?hotel_id=${row.id}`);
  await page.fill('input[name="name"]', roomName);
  await page.fill('input[name="rate"]', '111111');
  await page.locator('form', { has: page.locator('input[name="rate"]') }).locator('button[type="submit"]').click();
  await page.waitForLoadState('domcontentloaded');
  const roomId = sql(`SELECT id FROM hotel_rooms WHERE hotel_id=${row.id} AND name='${sqlEs(roomName)}'`);
  expectTrue('kamar hotel dibuat', !!roomId, roomName);
  await page.goto(`${BASE}/admin/hotel-rooms.php?hotel_id=${row.id}&edit=${roomId}`);
  await page.fill('input[name="rate"]', '222222');
  await page.locator('form', { has: page.locator('input[name="rate"]') }).locator('button[type="submit"]').click();
  await page.waitForLoadState('domcontentloaded');
  expectEq('kamar hotel edit tersimpan', sql(`SELECT rate FROM hotel_rooms WHERE id=${roomId}`), '222222.00');
  await page.goto(`${BASE}/admin/hotel-rooms.php?hotel_id=${row.id}`);
  await confirmDelete(page, page.locator('tr', { hasText: roomName }).first().locator('button.btn-outline-danger').first());
  expectEq('kamar hotel terhapus', sql(`SELECT COUNT(*) FROM hotel_rooms WHERE id=${roomId}`), '0');

  await page.goto(`${BASE}/admin/hotels.php`);
  const tr = page.locator('tr', { hasText: name + ' EDIT' }).first();
  await confirmDelete(page, tr.locator('button.btn-danger').first());
  expectEq('hotel terhapus', sql(`SELECT COUNT(*) FROM hotels WHERE id=${row.id}`), '0');
  expectTrue('hotel cover ikut terhapus', !fs.existsSync(hotelCoverFile), hotelCoverFile);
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
  const applyPromo = async () => JSON.parse(await (await page.request.post(`${BASE}/apply-promo-ajax.php`, { form: { code, subtotal: '100000' } })).text());
  let ap = await applyPromo();
  expectTrue('promo berlaku di frontend', ap.success === true && ap.discount > 0, JSON.stringify(ap));
  await page.goto(`${BASE}/admin/promo-codes.php?edit=${id}`);
  await page.fill('input[name="discount_value"]', '15');
  await submit(page, 'button[name="save"]');
  expectEq('promo edit tersimpan', sql(`SELECT discount_value FROM promo_codes WHERE id=${id}`), '15.00');
  ap = await applyPromo();
  expectEq('diskon frontend ikut edit', ap.discount, 15000);
  await page.goto(`${BASE}/admin/promo-codes.php`);
  const tr = page.locator('tr', { hasText: code }).first();
  await confirmDelete(page, tr.locator('button.btn-danger').first());
  expectEq('promo terhapus', sql(`SELECT COUNT(*) FROM promo_codes WHERE id=${id}`), '0');
  ap = await applyPromo();
  expectTrue('promo terhapus tidak berlaku', ap.success === false, JSON.stringify(ap));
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
  const faqFront = await (await page.request.get(`${BASE}/faq.php`)).text();
  expectTrue('faq tampil di frontend', faqFront.includes(q), 'pertanyaan tidak ada di faq.php');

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
  await page.goto(`${BASE}/admin/admins.php?action=edit&id=${id}`);
  await page.check('#g-tours');
  await submit(page, '#adminForm button[type="submit"]');
  expectEq('grant tours ditambahkan', sql(`SELECT COUNT(*) FROM admin_permissions WHERE admin_id=${id} AND page_key='tours'`), '1');

  const ctx2 = await browser.newContext();
  const p2 = await ctx2.newPage();
  await login(p2, uname, 'qa-staff-123');
  const r1 = await p2.goto(`${BASE}/admin/bookings.php`);
  expectEq('staff bisa buka halaman granted', r1.status(), 200);
  await p2.goto(`${BASE}/admin/hotels.php`, { waitUntil: 'domcontentloaded' });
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
  const tourCoverFile = 'uploads/' + row.cover;
  expectEq('tour aktif', row.active, 1);
  const front = await (await page.request.get(`${BASE}/tours.php?search=${encodeURIComponent(title)}`)).text();
  expectTrue('tour tampil di frontend', front.includes(title), 'judul tidak ada di tours.php');

  await page.goto(`${BASE}/admin/tour-edit.php?id=${row.id}`);
  await page.fill('input[name="price"]', '275000');
  await submit(page, '#tourEditForm button[type="submit"]');
  expectEq('tour harga edit tersimpan', sql(`SELECT price FROM tours WHERE id=${row.id}`), '275000.00');
  const slug = sql(`SELECT slug FROM tours WHERE id=${row.id}`);
  const detailEdit = await (await page.request.get(`${BASE}/tour-detail.php?slug=${encodeURIComponent(slug)}`)).text();
  expectTrue('tour harga edit tampil di frontend', detailEdit.includes('275.000'), 'harga 275.000 tidak ada di detail');

  await page.goto(`${BASE}/admin/tour-edit.php?id=${row.id}`);
  await page.setInputFiles('input[name="gallery_images[]"]', COVER);
  await submit(page, 'button[name="add_gallery"]');
  expectEq('tour galeri ditambah', sql(`SELECT COUNT(*) FROM tour_images WHERE tour_id=${row.id}`), '1');
  await page.goto(`${BASE}/admin/tour-edit.php?id=${row.id}`);
  await confirmDelete(page, page.locator('form:has(input[name="delete_gallery"]) button').first());
  expectEq('tour galeri dihapus', sql(`SELECT COUNT(*) FROM tour_images WHERE tour_id=${row.id}`), '0');

  await page.goto(`${BASE}/admin/tour-edit.php?id=${row.id}`);
  await page.click('button[data-bs-target="#addItineraryForm"]');
  await page.fill('input[name="day"]', '1');
  await page.fill('input[name="it_title"]', 'QA Itinerary');
  await submit(page, 'button[name="add_itinerary"]');
  expectEq('itinerary ditambah', sql(`SELECT COUNT(*) FROM itineraries WHERE tour_id=${row.id} AND title='QA Itinerary'`), '1');
  await page.goto(`${BASE}/admin/tour-edit.php?id=${row.id}`);
  await page.click('button[data-bs-target="#addDateForm"]');
  const dep = new Date(Date.now() + 30 * 864e5).toISOString().slice(0, 10);
  const ret = new Date(Date.now() + 32 * 864e5).toISOString().slice(0, 10);
  await page.fill('input[name="departure_date"]', dep);
  await page.fill('input[name="return_date"]', ret);
  await page.fill('input[name="price_adult"]', '150000');
  await page.fill('input[name="slots"]', '5');
  await submit(page, 'button[name="add_date"]');
  expectEq('tanggal tour ditambah', sql(`SELECT COUNT(*) FROM tour_dates WHERE tour_id=${row.id} AND price_adult=150000`), '1');
  await page.goto(`${BASE}/admin/tour-edit.php?id=${row.id}`);
  await confirmDelete(page, page.locator('form:has(input[name="delete_itinerary"]) button').first());
  expectEq('itinerary dihapus', sql(`SELECT COUNT(*) FROM itineraries WHERE tour_id=${row.id}`), '0');
  await confirmDelete(page, page.locator('form:has(input[name="delete_date"]) button').first());
  expectEq('tanggal tour dihapus', sql(`SELECT COUNT(*) FROM tour_dates WHERE tour_id=${row.id} AND price_adult=150000`), '0');

  await page.goto(`${BASE}/admin/tours.php`, { waitUntil: 'domcontentloaded' });
  const tr = page.locator('tr', { hasText: title }).first();
  await confirmDelete(page, tr.locator('[data-testid="tour-trash"]').first());
  expectEq('tour terhapus', sql(`SELECT COUNT(*) FROM tours WHERE id=${row.id}`), '0');
  expectTrue('tour cover ikut terhapus', !fs.existsSync(tourCoverFile), tourCoverFile);
} catch (e) { fail('tour flow', e); }

// ---------------------------------------------------------------- BLOG POST
let postTitle = '';
try {
  postTitle = `${TAG} Post`;
  await page.goto(`${BASE}/admin/post-edit.php`);
  await page.fill('input[name="title"]', postTitle);
  await page.fill('textarea[name="excerpt"]', 'Ringkasan QA batch 2');
  await page.fill('textarea[name="body"]', 'Isi QA batch 2');
  await page.fill('input[name="category"]', 'QA');
  await page.selectOption('select[name="status"]', 'published');
  await page.fill('input[name="published_at"]', new Date().toISOString().slice(0, 16));
  await page.setInputFiles('input[name="cover"]', COVER);
  await submit(page, 'form button[type="submit"]');
  const row = JSON.parse(sql(`SELECT JSON_OBJECT('id',id,'status',status,'cover',cover_image) FROM posts WHERE title='${sqlEs(postTitle)}' LIMIT 1`));
  expectTrue('post dibuat', !!row.id, JSON.stringify(row));
  expectEq('post published', row.status, 'published');
  expectTrue('post cover terupload', !!row.cover, row.cover);
  const front = await (await page.request.get(`${BASE}/blog.php`)).text();
  expectTrue('post tampil di frontend', front.includes(postTitle), 'judul tidak ada di blog.php');

  await page.goto(`${BASE}/admin/posts.php`);
  const tr = page.locator('tr', { hasText: postTitle }).first();
  await tr.locator('button[title*="Draft"]').first().click();
  await page.waitForLoadState('domcontentloaded');
  expectEq('post toggle ke draft', sql(`SELECT status FROM posts WHERE id=${row.id}`), 'draft');
  const frontDraft = await (await page.request.get(`${BASE}/blog.php`)).text();
  expectTrue('post draft hilang dari frontend', !frontDraft.includes(postTitle), 'masih tampil');
  await page.locator('tr', { hasText: postTitle }).first().locator('button[title*="Draft"]').first().click();
  await page.waitForLoadState('domcontentloaded');
  expectEq('post restore ke published', sql(`SELECT status FROM posts WHERE id=${row.id}`), 'published');

  await page.goto(`${BASE}/admin/post-edit.php?id=${row.id}`);
  await page.fill('input[name="title"]', postTitle + ' EDIT');
  await submit(page, 'form button[type="submit"]');
  expectEq('post edit tersimpan', sql(`SELECT title FROM posts WHERE id=${row.id}`), postTitle + ' EDIT');
  await page.goto(`${BASE}/admin/posts.php`);
  await confirmDelete(page, page.locator('tr', { hasText: postTitle + ' EDIT' }).first().locator('button.btn-danger').first());
  expectEq('post terhapus', sql(`SELECT COUNT(*) FROM posts WHERE id=${row.id}`), '0');
  expectTrue('post cover ikut terhapus', !fs.existsSync(row.cover), row.cover);
} catch (e) { fail('post flow', e); }

// ---------------------------------------------------------------- FLASH SALE
let flashId = 0;
try {
  const tourId = Number(sql(`SELECT id FROM tours WHERE id NOT IN (SELECT item_id FROM flash_sales WHERE item_type='tour') ORDER BY id LIMIT 1`));
  await page.goto(`${BASE}/admin/flash-sales.php`);
  await page.selectOption('select[name="item_type"]', 'tour');
  await page.fill('input[name="item_id"]', String(tourId));
  await page.fill('input[name="discount_percent"]', '12');
  await page.fill('input[name="ends_at"]', new Date(Date.now() + 7 * 864e5).toISOString().slice(0, 16));
  await submit(page, 'form button[type="submit"]');
  flashId = Number(sql(`SELECT MAX(id) FROM flash_sales WHERE item_id=${tourId} AND discount_percent=12`));
  expectTrue('flash sale dibuat', !!flashId, String(flashId));
  await page.goto(`${BASE}/admin/flash-sales.php?edit=${flashId}`);
  await page.fill('input[name="discount_percent"]', '20');
  await submit(page, 'form button[type="submit"]');
  expectEq('flash sale edit tersimpan', sql(`SELECT discount_percent FROM flash_sales WHERE id=${flashId}`), '20');
  await page.goto(`${BASE}/admin/flash-sales.php`);
  const tr = page.locator('tr', { hasText: '-20%' }).first();
  await confirmDelete(page, tr.locator('button.btn-outline-danger').first());
  expectEq('flash sale terhapus', sql(`SELECT COUNT(*) FROM flash_sales WHERE id=${flashId}`), '0');
} catch (e) { fail('flash sale flow', e); }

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

  await page.goto(`${BASE}/admin/bookings.php?type=tour&page=1`, { waitUntil: 'domcontentloaded' });
  const first1 = (await page.locator('.booking-table tbody tr').first().innerText()).trim().split(/\s+/)[0];
  const pageInfo = await page.locator('.pagination').first().innerText();
  expectTrue('pagination tampil', /1 \//.test(pageInfo), pageInfo);
  await page.goto(`${BASE}/admin/bookings.php?type=tour&page=2`, { waitUntil: 'domcontentloaded' });
  const first2 = (await page.locator('.booking-table tbody tr').first().innerText()).trim().split(/\s+/)[0];
  expectTrue('halaman 2 beda isi', first1 !== first2, `${first1} vs ${first2}`);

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

// ---------------------------------------------------------------- DASHBOARD = LIST
try {
  const union = '(SELECT COUNT(*) FROM bookings)+(SELECT COUNT(*) FROM attraction_bookings)+(SELECT COUNT(*) FROM transfer_bookings)+(SELECT COUNT(*) FROM train_bookings)+(SELECT COUNT(*) FROM connectivity_bookings)+(SELECT COUNT(*) FROM hotel_bookings)+(SELECT COUNT(*) FROM flight_bookings)+(SELECT COUNT(*) FROM ferry_bookings)+(SELECT COUNT(*) FROM rental_bookings)';
  const totalDb = Number(sql(`SELECT ${union}`));
  await page.goto(`${BASE}/admin/dashboard.php`);
  const dash = await page.locator('body').innerText();
  const m = dash.match(/Total Booking\s+([\d.]+)/);
  const dashTotal = Number((m ? m[1] : '0').replace(/\./g, ''));
  expectEq('dashboard Total Booking = DB', dashTotal, totalDb);
  await page.goto(`${BASE}/admin/bookings.php`);
  const listTxt = await page.locator('body').innerText();
  const lm = listTxt.match(/([\d.]+) booking/);
  expectEq('dashboard Total Booking = list', dashTotal, Number((lm ? lm[1] : '0').replace(/\./g, '')));
} catch (e) { fail('dashboard konsistensi', e); }

await browser.close();

console.log(`\nRingkasan: ${ok.length} OK, ${errors.length} FAIL`);
if (errors.length) {
  for (const e of errors) console.log(`- ${e.name}: ${e.detail}`);
  process.exit(1);
}
