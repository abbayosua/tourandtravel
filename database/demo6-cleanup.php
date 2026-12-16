<?php
// Sekali jalan di SERVER DEMO SAJA.
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
$out=[];
// Nav: pastikan KAI + PELNI ada & tampil di tab (sbagai label KAI)
try {
    db()->exec("INSERT INTO nav_menus (label,url,icon,match_key,show_in_tabs,show_in_menu,sort_order,is_active) SELECT 'KAI','trains.php','bi-train-front','train',1,1,65,1 WHERE NOT EXISTS (SELECT 1 FROM nav_menus WHERE url='trains.php')");
    db()->exec("UPDATE nav_menus SET label='KAI', show_in_tabs=1, is_active=1 WHERE url='trains.php'");
    db()->exec("UPDATE nav_menus SET show_in_tabs=1, is_active=1 WHERE url IN ('ferries.php','pelni.php')");
    $out[] = 'nav_kai_pelni_synced=1';
} catch (Throwable $e) { $out[] = 'nav_skip=' . $e->getMessage(); }
// Flash sale items: (nama ditampilkan kode; data tidak diubah)
// Blog ZH tes: nonaktifkan post Published berbahasa zh berisi tes (judul mengandung TES/test)
try {
    $n = (int)db()->exec("UPDATE posts SET status='draft' WHERE status='published' AND (LOWER(title) LIKE '%tes%' AND content_language='zh')");
    $out[] = "blog_zh_test_draft=$n";
} catch (Throwable $e) { $out[] = 'blog_skip=' . $e->getMessage(); }
// Reviews bereview 'x' tanpa tanggal: hapus review demo berisi persis 'x'
try {
    $n = (int)db()->exec("DELETE FROM reviews WHERE TRIM(comment)='x'");
    $out[] = "reviews_x_deleted=$n";
} catch (Throwable $e) { $out[] = 'reviews_skip=' . $e->getMessage(); }
echo implode("
", $out) . "
";
