<?php
/**
 * migrate-translations-pelni-booking.php
 *
 * Key UI baru PELNI (ketersediaan kursi, harga server-side, status/VA/deadline
 * jujur) belum punya terjemahan zh. Seed zh; en ada di regenerate-en.php.
 *
 * Idempotent.
 * Jalankan: php database/migrate-translations-pelni-booking.php
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';

$dict = [
    'Sisa kursi' => '剩余座位',
    'Kursi habis' => '已售罄',
    'Harga tidak tersedia' => '暂无票价',
    'Harga tiket tidak tersedia untuk jadwal ini. Kembali ke pencarian dan pilih jadwal lagi.' => '该班次暂无票价。请返回搜索并重新选择班次。',
    'Pesanan Belum Terkonfirmasi' => '订单尚未确认',
    'Pemesanan tiket ke penyedia belum berhasil. Kode booking tetap tersimpan; hubungi kami untuk tindak lanjut atau refund.' => '向供应商下单未成功。订单号已保存；如需跟进或退款请联系我们。',
    'estimasi' => '预估',
    'Batas waktu menyusul dari penyedia' => '付款期限将由供应商提供',
];

$stmt = db()->prepare("INSERT INTO translations (`key`, lang, value) VALUES (?, 'zh', ?) ON DUPLICATE KEY UPDATE value = VALUES(value)");
$count = 0;
foreach ($dict as $key => $value) {
    $stmt->execute([$key, $value]);
    $count++;
}
echo "Upserted $count zh translation rows.\n";
