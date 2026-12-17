<?php
// Manifest PWA dinamis — nama mengikuti setting Brand & Logo.
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/functions.php';
$name = function_exists('siteName') ? siteName() : (defined('SITE_NAME') ? SITE_NAME : 'TourAndTravel');
if ($name === 'TourAndTrave') $name = 'TourAndTravel';
$words = preg_split('/\s+/u', trim($name));
$short = count($words) > 1 ? mb_substr(implode('', array_map(fn($w) => mb_substr($w, 0, 1), array_slice($words, 0, 4))), 0, 12) : mb_substr((string)$words[0], 0, 12);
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
