<?php
// Sekali jalan di SERVER DEMO SAJA: isi versi ID post Mandarin id45 dengan terjemahan Indonesia.
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
$st = db()->prepare("UPDATE posts SET title=?, excerpt=?, body=? WHERE id=45");
$st->execute([
    'Panduan Lengkap Wisata Beijing',
    'Panduan lengkap musim terbaik, transportasi, kuliner, dan tempat wajib kunjung di Beijing.',
    "Beijing memiliki empat musim yang berbeda; musim semi (April-Mei) dan musim gugur (September-Oktober) paling nyaman.

Tempat wajib kunjung: Istana Musim Panas, Tembok Besar Badaling, Istana Musim Panas, dan Kuil Langit.

Tips transportasi: jaringan kereta bawah tanah menjangkau tempat utama; disarankan memiliki kartu perjalanan Yikatong.

Rekomendasi kuliner: bebek Peking, mi zhajiangmian, dan douzhir.",
]);
echo "post45_id_filled=" . db()->query("SELECT COUNT(*) FROM posts WHERE id=45 AND title LIKE 'Panduan Lengkap%'")->fetchColumn() . "
";
