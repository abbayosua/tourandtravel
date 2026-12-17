<?php
// Sekali jalan per domain (idempoten): bersihkan post tes "ZH Admin Save Test".
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
$n = (int)db()->exec("DELETE FROM posts WHERE title LIKE 'ZH Admin Save Test%'");
echo "zh_test_deleted=$n\n";
