<?php
// Manifest PWA dinamis — nama mengikuti setting Brand & Logo.
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
$name = function_exists('siteName') ? siteName() : (defined('SITE_NAME') ? SITE_NAME : 'TourAndTravel');
if ($name === 'TourAndTrave') $name = 'TourAndTravel';
$words = preg_split('/\s+/u', trim($name));
if (count($words) > 1) {
    $short = mb_substr(implode('', array_map(fn($w) => mb_substr($w, 0, 1), array_slice($words, 0, 4))), 0, 12);
} elseif (mb_strlen($name) > 12) {
    // Kata tunggal panjang (TourAndTravel): inisial bagian CamelCase.
    preg_match_all('/[A-Z][a-z]*/', $name, $mm);
    $short = !empty($mm[0]) ? implode('', array_map(fn($w) => $w[0], array_slice($mm[0], 0, 4))) : mb_substr($name, 0, 8);
} else {
    $short = $name;
}
if ($short === '') $short = 'TAT';
$basePath = rtrim((string)parse_url(defined('BASE_URL') ? BASE_URL : '', PHP_URL_PATH), '/');
header('Content-Type: application/manifest+json; charset=utf-8');
echo json_encode([
    'name' => $name,
    'short_name' => $short,
    'start_url' => ($basePath !== '' ? $basePath : '') . '/index.php',
    'display' => 'standalone',
    'background_color' => siteThemeColor(),
    'theme_color' => siteThemeColor(),
    'icons' => [
        ['src' => ($basePath !== '' ? $basePath : '') . '/assets/img/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png'],
        ['src' => ($basePath !== '' ? $basePath : '') . '/assets/img/icon-512.png', 'sizes' => '512x512', 'type' => 'image/png'],
    ],
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
