<?php
// Sekali jalan di SERVER DEMO SAJA.
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
$n = (int)db()->exec("DELETE FROM posts WHERE title LIKE 'ZH Admin Save Test%'");
echo "zh_test_deleted=$n
";
echo "zh_test_left=" . db()->query("SELECT COUNT(*) FROM posts WHERE title LIKE 'ZH Admin Save Test%'")->fetchColumn() . "
";
