<?php
// Sekali jalan di SERVER DEMO SAJA (php database/demo2-cleanup.php dari root demo).
// Membersihkan data QA tertinggal & menyelaraskan konsistensi demo.
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';

$out = [];
// 1) Tour QA id441 (dan judul QA-DEMO-16DES) yang nonaktif tertinggal
$n = (int)db()->exec("DELETE FROM tours WHERE id=441 AND title LIKE '%QA-DEMO%'");
$out[] = "tour441_deleted=$n";
// 2) Promo kedaluwarsa tetap aktif di DB -> nonaktifkan (badge UI juga jujur)
try {
    $n2 = (int)db()->exec("UPDATE promo_codes SET is_active=0 WHERE is_active=1 AND valid_until < CURDATE()");
    $out[] = "promo_expired_deactivated=$n2";
} catch (Throwable $e) { $out[] = "promo_skip=".$e->getMessage(); }
// 3) Beijing excludes: buang baris Asuransi (sudah termasuk di includes) agar tidak kontradiktif
try {
    $rows = db()->query("SELECT id, excludes FROM tours WHERE slug='beijing-qushui-lanting-cabang-sihui'")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $r) {
        $lines = array_values(array_filter(array_map('trim', preg_split("/\r\n|\n|\r/", (string)$r['excludes'])), fn($l) => stripos($l, 'asuransi') === false));
        $st = db()->prepare("UPDATE tours SET excludes=? WHERE id=?");
        $st->execute([implode("\n", $lines), $r['id']]);
        $out[] = "beijing_excludes_cleaned=1";
    }
} catch (Throwable $e) { $out[] = "beijing_skip=".$e->getMessage(); }
// 4) Spectrum: samakan tour_dates jadi 5 hari mengikuti itinerary (departure +4 hari = return)
try {
    $st = db()->query("SELECT id, departure_date, return_date FROM tour_dates WHERE tour_id=143 AND departure_date >= CURDATE()");
    $changed = 0;
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $td) {
        $newRet = date('Y-m-d', strtotime($td['departure_date'] . ' +4 days'));
        $up = db()->prepare("UPDATE tour_dates SET return_date=? WHERE id=?");
        $up->execute([$newRet, $td['id']]); $changed++;
    }
    $out[] = "spectrum_dates_aligned=$changed";
    $dur = db()->query("SELECT COUNT(*) FROM itineraries WHERE tour_id=143")->fetchColumn();
    db()->exec("UPDATE tours SET duration_days=$dur, duration_nights=" . max(0, (int)$dur - 1) . " WHERE id=143");
    $out[] = "spectrum_duration_set=$dur";
} catch (Throwable $e) { $out[] = "spectrum_skip=".$e->getMessage(); }
echo implode("\n", $out) . "\n";
