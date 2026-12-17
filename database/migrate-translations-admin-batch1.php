<?php
/**
 * migrate-translations-admin-batch1.php
 *
 * Seed en/zh untuk string baru Batch Admin 1 (dashboard & upload cover hotel).
 * Idempotent (upsert).
 *
 * Jalankan: php database/migrate-translations-admin-batch1.php
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';

$dict = [
    'en' => [
        'Confirmed+Paid, %d vertikal' => 'Confirmed+Paid, %d verticals',
        'JPG/PNG/WebP. Kosongkan untuk tanpa cover.' => 'JPG/PNG/WebP. Leave empty for no cover.',
        'Kosongkan untuk mempertahankan cover saat ini.' => 'Leave empty to keep the current cover.',
    ],
    'zh' => [
        'Confirmed+Paid, %d vertikal' => '已确认+已支付，%d 个类别',
        'JPG/PNG/WebP. Kosongkan untuk tanpa cover.' => 'JPG/PNG/WebP。留空则不设封面。',
        'Kosongkan untuk mempertahankan cover saat ini.' => '留空则保留当前封面。',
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
echo "Upserted $count admin batch1 translation rows.\n";
