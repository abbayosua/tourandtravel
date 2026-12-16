<?php
// Sekali jalan di SERVER DEMO SAJA.
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
$n = (int)db()->exec("DELETE FROM tours WHERE id=442 AND title LIKE '%QA-DEMO%'");
echo "tour442_deleted=$n\n";
echo "t442_left=" . db()->query("SELECT COUNT(*) FROM tours WHERE id=442")->fetchColumn() . "\n";
