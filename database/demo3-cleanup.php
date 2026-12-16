<?php
// Sekali jalan di SERVER DEMO SAJA. Konsistensi data frontend demo ronde 5.
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
$out = [];
// Beijing: includes belum memuat asuransi padahal amenitas/add-on mengasumsikannya termasuk.
// Tambahkan baris asuransi ke includes demo (idempoten).
try {
    $r = db()->query("SELECT id, includes FROM tours WHERE slug='beijing-qushui-lanting-cabang-sihui'")->fetch(PDO::FETCH_ASSOC);
    if ($r && stripos((string)$r['includes'], 'asuransi') === false) {
        $new = trim((string)$r['includes']) . "\nAsuransi perjalanan";
        $st = db()->prepare("UPDATE tours SET includes=? WHERE id=?");
        $st->execute([$new, $r['id']]);
        $out[] = "beijing_includes_asuransi_added=1";
    } else $out[] = "beijing_includes_asuransi_added=0";
} catch (Throwable $e) { $out[] = "beijing_skip=".$e->getMessage(); }
// Hotel best_seller: tandai 3 hotel termurah-aktif sebagai Best Seller agar filter memfilter nyata (demo)
try {
    $n = (int)db()->exec("UPDATE hotels SET best_seller=1 WHERE id IN (SELECT id FROM (SELECT id FROM hotels WHERE is_active=1 ORDER BY price_per_night ASC LIMIT 3) x)");
    $out[] = "hotels_best_flagged=$n";
} catch (Throwable $e) { $out[] = "best_skip=".$e->getMessage(); }
echo implode("\n", $out) . "\n";
