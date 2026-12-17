<?php
/**
 * Seed data tes FRONTEND (idempoten, aman diulang) untuk demo & domain utama.
 * Tujuan: Promo Kilat punya diskon nyata (persen + harga coret) tanpa mengubah
 * harga booking: hanya original_price (harga acuan tampilan) yang diisi bila kosong.
 * Jalankan: php database/seed-frontend-demo.php
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';

$out = [];
try {
    $ids = db()->query("SELECT id, price FROM tours WHERE is_active = 1 AND price > 0 AND (original_price IS NULL OR original_price <= price) ORDER BY id ASC LIMIT 3")->fetchAll(PDO::FETCH_ASSOC);
    $n = 0;
    foreach ($ids as $r) {
        $st = db()->prepare("UPDATE tours SET original_price = ? WHERE id = ? AND (original_price IS NULL OR original_price <= price)");
        $st->execute([round((float)$r['price'] * 1.15), (int)$r['id']]);
        $n += $st->rowCount();
    }
    $out[] = "tour_original_price_seeded=$n";
} catch (Throwable $e) { $out[] = 'tour_seed_skip=' . $e->getMessage(); }

try {
    $has = (int)db()->query("SELECT COUNT(*) FROM hotels WHERE is_active = 1 AND best_seller = 1")->fetchColumn();
    if ($has === 0) {
        $n = (int)db()->exec("UPDATE hotels SET best_seller = 1 WHERE id IN (SELECT id FROM (SELECT id FROM hotels WHERE is_active = 1 ORDER BY price_per_night ASC LIMIT 3) x)");
        $out[] = "hotel_best_seller_seeded=$n";
    } else {
        $out[] = "hotel_best_seller_seeded=0 (sudah $has)";
    }
} catch (Throwable $e) { $out[] = 'hotel_seed_skip=' . $e->getMessage(); }

echo implode("\n", $out) . "\n";
