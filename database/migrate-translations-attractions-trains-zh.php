<?php
/**
 * migrate-translations-attractions-trains-zh.php
 *
 * Label dinamis attractions/trains yang dirender via t($var) belum punya
 * terjemahan zh (durasi atraksi, kelas kereta KAI, dan tiga key UI lama
 * /pax, PDF, QRIS). Seed zh; en untuk key yang sama ada di regenerate-en.php.
 *
 * Idempotent.
 * Jalankan: php database/migrate-translations-attractions-trains-zh.php
 */
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';

$dict = [
    '1 hari' => '1 天',
    '1-2 jam' => '1-2 小时',
    '2-3 jam' => '2-3 小时',
    '3 jam' => '3 小时',
    'Eksekutif' => '头等舱',
    '/pax' => '/人',
    'PDF' => 'PDF',
    'QRIS' => 'QRIS',
    'IDR — Rupiah' => 'IDR — 印尼盾',
    'SGD — Singapore Dollar' => 'SGD — 新加坡元',
    'USD — US Dollar' => 'USD — 美元',
];

$stmt = db()->prepare("INSERT INTO translations (`key`, lang, value) VALUES (?, 'zh', ?) ON DUPLICATE KEY UPDATE value = VALUES(value)");
$count = 0;
foreach ($dict as $key => $value) {
    $stmt->execute([$key, $value]);
    $count++;
}
echo "Upserted $count zh translation rows.\n";
