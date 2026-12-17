<?php
/**
 * migrate-policy-consistency.php
 *
 * Satu kebijakan refund: refund disetujui → saldo TravelPoints (bukan metode
 * pembayaran asal). Memperbarui FAQ yang bertentangan dan membersihkan kode
 * internal full_refund/non_refundable dari teks yang dibaca pengguna.
 * Idempotent.
 *
 * Jalankan: php database/migrate-policy-consistency.php
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';

$canonical = [
    6 => [
        'id' => 'Refund yang disetujui dikreditkan ke saldo TravelPoints (wallet) akun Anda, bukan ke metode pembayaran asal, dan diproses maksimal 3–7 hari kerja setelah pembatalan disetujui. Besaran mengikuti Kebijakan Refund.',
        'en' => 'Approved refunds are credited to your TravelPoints (wallet) balance, not the original payment method, within 3-7 business days after the cancellation is approved. The amount follows the Refund Policy.',
        'zh' => '退款获批后将存入您的 TravelPoints（钱包）余额，而不是原支付方式，并在取消获批后 3-7 个工作日内处理。金额规则见退款政策。',
    ],
    70 => [
        'id' => 'Refund yang disetujui dikreditkan ke saldo TravelPoints (wallet) akun Anda, bukan ke metode pembayaran asal, maksimal 3–7 hari kerja. Ajukan lewat halaman Booking Saya; besaran mengikuti Kebijakan Refund.',
        'en' => 'Approved refunds are credited to your TravelPoints (wallet) balance, not the original payment method, within 3-7 business days. Request it on the My Bookings page; the amount follows the Refund Policy.',
        'zh' => '退款获批后将存入您的 TravelPoints（钱包）余额，而不是原支付方式，最长 3-7 个工作日。请在“我的预订”页面申请；金额规则见退款政策。',
    ],
];

$stmt = db()->prepare("UPDATE faq_items SET answer = ?, answer_en = ?, answer_zh = ? WHERE id = ?");
foreach ($canonical as $id => $t) {
    $stmt->execute([$t['id'], $t['en'], $t['zh'], $id]);
}

// Bersihkan kode internal dari teks yang tampil.
$cleanups = [
    ["UPDATE faq_items SET answer = REPLACE(answer, 'full_refund', 'refund penuh') WHERE answer LIKE '%full_refund%'", []],
    ["UPDATE faq_items SET answer = REPLACE(answer, 'non_refundable', 'tidak dapat di-refund') WHERE answer LIKE '%non_refundable%'", []],
    ["UPDATE faq_items SET answer_en = REPLACE(answer_en, 'full_refund', 'full refund') WHERE answer_en LIKE '%full_refund%'", []],
    ["UPDATE faq_items SET answer_en = REPLACE(answer_en, 'non_refundable', 'non-refundable') WHERE answer_en LIKE '%non_refundable%'", []],
    ["UPDATE faq_items SET answer_zh = REPLACE(answer_zh, 'full_refund', '全额退款') WHERE answer_zh LIKE '%full_refund%'", []],
    ["UPDATE faq_items SET answer_zh = REPLACE(answer_zh, 'non_refundable', '不可退款') WHERE answer_zh LIKE '%non_refundable%'", []],
];
$n = 0;
foreach ($cleanups as [$sql]) $n += (int)db()->exec($sql);
echo "Policy FAQ updated; internal-code cleanups: $n rows.\n";

// De-brand label transport kereta di navigasi (tetap satu sumber DB).
try { db()->exec("UPDATE nav_menus SET label='Kereta' WHERE url='trains.php' AND label='KAI'"); } catch (Throwable $e) {}
