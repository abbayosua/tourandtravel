<?php
require_once __DIR__ . '/includes/config.php';
header('Content-Type: text/plain; charset=utf-8');
echo "User-agent: *\nAllow: /\nDisallow: /admin/\nDisallow: /ajax/\nDisallow: /includes/\nSitemap: " . BASE_URL . "/sitemap.php\n";
