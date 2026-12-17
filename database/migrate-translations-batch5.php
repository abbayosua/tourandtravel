<?php
/**
 * migrate-translations-batch5.php
 *
 * Seed en/zh untuk string frontend yang dilaporkan I18nKeysTest tanpa
 * terjemahan (setelah rebase ke main terbaru). Idempotent (upsert).
 *
 * Jalankan: php database/migrate-translations-batch5.php
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';

$dict = [
    'en' => [
        'Booking diterima (menunggu pembayaran). Kode:' => 'Booking received (awaiting payment). Code:',
        'Centang persetujuan syarat & kebijakan sebelum memesan.' => 'Check the terms & policy consent before booking.',
        'Email wajib diisi dengan format valid.' => 'Email is required in a valid format.',
        'Nama minimal 3 huruf dan hanya boleh huruf/spasi.' => 'Name must be at least 3 letters, letters/spaces only.',
        'No. telepon tidak valid (contoh 0812xxxx atau +62812xxxx).' => 'Invalid phone number (e.g. 0812xxxx or +62812xxxx).',
        'Pelabuhan asal dan tujuan wajib diisi.' => 'Origin and destination ports are required.',
        'Pesan Hotel Lain' => 'Book Another Hotel',
        'Pilih metode pembayaran.' => 'Choose a payment method.',
        'Saya menyetujui' => 'I agree to',
        'Selesaikan pembayaran untuk mengonfirmasi.' => 'Complete payment to confirm.',
        'Syarat' => 'Terms',
        'dan' => 'and',
        'Instruksi pembayaran belum tersedia dari penyedia. Simpan kode booking dan lacak status di halaman Lacak Booking.' => 'Payment instructions are not yet available from the provider. Save your booking code and track the status on the Track Booking page.',
    ],
    'zh' => [
        'Booking diterima (menunggu pembayaran). Kode:' => '预订已收到（等待付款）。代码：',
        'Centang persetujuan syarat & kebijakan sebelum memesan.' => '预订前请勾选同意条款与政策。',
        'Email wajib diisi dengan format valid.' => '请填写有效的电子邮箱。',
        'Nama minimal 3 huruf dan hanya boleh huruf/spasi.' => '姓名至少 3 个字母，且只能包含字母/空格。',
        'No. telepon tidak valid (contoh 0812xxxx atau +62812xxxx).' => '电话号码无效（例如 0812xxxx 或 +62812xxxx）。',
        'Pelabuhan asal dan tujuan wajib diisi.' => '请填写出发港和目的港。',
        'Pesan Hotel Lain' => '预订其他酒店',
        'Pilih metode pembayaran.' => '请选择付款方式。',
        'Saya menyetujui' => '我同意',
        'Selesaikan pembayaran untuk mengonfirmasi.' => '完成付款以确认。',
        'Syarat' => '条款',
        'dan' => '和',
        'Instruksi pembayaran belum tersedia dari penyedia. Simpan kode booking dan lacak status di halaman Lacak Booking.' => '支付说明尚未从支付提供商处获取。请保存预订代码，并在“查询预订”页面查看状态。',
    ],
];

$stmt = db()->prepare("INSERT INTO translations (`key`, lang, value) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE value = VALUES(value)");
$count = 0;
foreach ($dict as $lang => $rows) {
    foreach ($rows as $key => $value) {
        $stmt->execute([$key, $lang, $value]);
        $count++;
    }
}
echo "Upserted $count batch5 translation rows.\n";
