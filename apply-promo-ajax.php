<?php
require_once 'includes/config.php';
require_once 'includes/db.php';
require_once 'includes/functions.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => t('Method not allowed')]);
    exit;
}

$code = strtoupper(trim($_POST['code'] ?? ''));
$subtotal = (float)($_POST['subtotal'] ?? 0);

if (!$code) {
    echo json_encode(['success' => false, 'message' => t('Masukkan kode promo')]);
    exit;
}

if ($subtotal <= 0) {
    echo json_encode(['success' => false, 'message' => t('Subtotal tidak valid')]);
    exit;
}

try {
    $promo = validatePromoCode((string)($_POST['code'] ?? ''), (float)($_POST['subtotal'] ?? 0));
    if (!$promo) {
        $row = db()->prepare("SELECT * FROM promo_codes WHERE code = ? LIMIT 1");
        $row->execute([strtoupper(trim($_POST['code'] ?? ''))]);
        $pr = $row->fetch();
        $reason = t('Kode promo tidak berlaku');
        if ($pr) {
            $today = date('Y-m-d');
            if (!$pr['is_active']) $reason = t('Kode promo tidak aktif');
            elseif ($today < $pr['valid_from'] || $today > $pr['valid_until']) $reason = t('Kode promo sudah kedaluwarsa atau belum berlaku');
            elseif ($pr['usage_limit'] !== null && (int)$pr['used_count'] >= (int)$pr['usage_limit']) $reason = t('Kuota kode promo sudah habis');
            elseif ($pr['min_purchase'] !== null && (float)$_POST['subtotal'] < (float)$pr['min_purchase']) $reason = t('Minimal belanja') . ' ' . formatRupiah((float)$pr['min_purchase']);
        }
        echo json_encode(['success' => false, 'message' => $reason]);
        exit;
    }
    echo json_encode([
        'success' => true,
        'message' => t('Kode promo berlaku!'),
        'code' => $promo['code'],
        'discount_type' => 'percentage',
        'discount_value' => (float)$promo['discount'],
        'discount' => $promo['discount'],
        'max_discount' => $promo['max_discount'] ?? null,
        'min_purchase' => $promo['min_purchase'] ?? null,
        'total' => (float)$_POST['subtotal'] - $promo['discount'],
    ]);
} catch (Throwable $e) {
    echo json_encode(['success' => false, 'message' => t('Terjadi kesalahan. Coba lagi nanti.')]);
}