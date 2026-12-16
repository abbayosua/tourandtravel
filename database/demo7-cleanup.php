<?php
// Sekali jalan di SERVER DEMO SAJA.
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
$n = (int)db()->exec("DELETE FROM posts WHERE id=84 AND title LIKE '%QA%'");
echo "post84_deleted=$n\n";
echo "p84_left=" . db()->query("SELECT COUNT(*) FROM posts WHERE id=84")->fetchColumn() . "\n";
