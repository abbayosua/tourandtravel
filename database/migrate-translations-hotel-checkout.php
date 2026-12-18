<?php
/**
 * migrate-translations-hotel-checkout.php
 *
 * Key UI baru untuk checkout hotel (review sebelum pesan, info pembayaran,
 * validasi) belum punya terjemahan zh. Seed zh; en ada di regenerate-en.php.
 *
 * Idempotent.
 * Jalankan: php database/migrate-translations-hotel-checkout.php
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';

$dict = [
    'Tinjau Pesanan' => '核对订单',
    'Periksa detail sebelum memesan.' => '预订前请核对详情。',
    'Konfirmasi & Pesan' => '确认并预订',
    'Transfer bank, Virtual Account, QRIS, atau kartu sesuai ketersediaan di halaman pembayaran.' => '银行转账、虚拟账户、QRIS 或银行卡，具体以支付页面提供的为准。',
    'Instruksi pembayaran dan kode booking tampil setelah pesan.' => '下单后将显示支付说明和订单编号。',
    'Konfirmasi transfer manual maksimal 1×24 jam kerja.' => '手动转账将在 1×24 个工作小时内确认。',
    'Form sudah dikirim. Muat ulang halaman lalu coba lagi.' => '表单已提交。请刷新页面后重试。',
    'Tanggal check-in tidak boleh di masa lalu.' => '入住日期不能早于今天。',
    'Nama minimal 3 huruf, tanpa angka.' => '姓名至少 3 个字母，且不能包含数字。',
    'Jumlah kamar atau tamu tidak valid.' => '房间数或住客人数无效。',
];

$stmt = db()->prepare("INSERT INTO translations (`key`, lang, value) VALUES (?, 'zh', ?) ON DUPLICATE KEY UPDATE value = VALUES(value)");
$count = 0;
foreach ($dict as $key => $value) {
    $stmt->execute([$key, $value]);
    $count++;
}
echo "Upserted $count zh translation rows.\n";
