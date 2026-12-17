<?php
// Sekali jalan per domain (idempoten) untuk konsistensi konten demo.
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';

$out = [];
// Nav: Blog tampil di menu & footer layanan (bila belum ada barisnya).
try {
    db()->exec("INSERT INTO nav_menus (label,url,icon,match_key,show_in_tabs,show_in_menu,sort_order,is_active)
                SELECT 'Blog','blog.php','bi-journal-text','blog',0,1,75,1 WHERE NOT EXISTS (SELECT 1 FROM nav_menus WHERE url='blog.php')");
    $out[] = 'nav_blog_ready=' . db()->query("SELECT COUNT(*) FROM nav_menus WHERE url='blog.php'")->fetchColumn();
} catch (Throwable $e) { $out[] = 'nav_skip=' . $e->getMessage(); }

// FAQ refund: satukan kebijakan (TravelPoints / metode asal), tanpa kode internal.
try {
    $st = db()->prepare("UPDATE faq_items SET answer = REPLACE(answer, 'rekening asal', 'saldo TravelPoints atau metode pembayaran asal') WHERE answer LIKE '%rekening asal%'");
    $st->execute(); $out[] = 'faq_refund_wallet=' . $st->rowCount();
    db()->exec("UPDATE faq_items SET answer = REPLACE(answer, 'full_refund', 'refund penuh') WHERE answer LIKE '%full_refund%'");
    db()->exec("UPDATE faq_items SET answer = REPLACE(answer, 'non_refundable', 'tidak dapat di-refund') WHERE answer LIKE '%non_refundable%'");
} catch (Throwable $e) { $out[] = 'faq_skip=' . $e->getMessage(); }

// FAQ tambahan nyata (idempoten per judul).
try {
    $cat = (int)db()->query("SELECT id FROM faq_categories ORDER BY id LIMIT 1")->fetchColumn();
    $adds = [
        ['Bisa refund ke mana?', 'Refund dikembalikan ke saldo TravelPoints atau metode pembayaran asal setelah disetujui, maksimal 3-7 hari kerja. Ajukan lewat halaman booking saya.'],
        ['Bagaimana cara membatalkan booking?', 'Buka Booking Saya, pilih booking, lalu Ajukan Refund/Batal. Status dan sisa refund tampil di Lacak Booking dengan kode Anda.'],
        ['Apakah harga sudah termasuk pajak?', 'Harga yang tampil adalah harga akhir per item; rincian subtotal, service charge, diskon, dan total selalu ditampilkan di ringkasan sebelum bayar.'],
        ['Bagaimana kebijakan privasi data saya?', 'Data hanya dipakai untuk memproses pesanan, dukungan, dan kewajiban hukum; rincian retensi dan hak Anda ada di Kebijakan Privasi.'],
    ];
    foreach ($adds as [$q, $a]) {
        $st = db()->prepare("SELECT COUNT(*) FROM faq_items WHERE question = ?"); $st->execute([$q]);
        if ((int)$st->fetchColumn() === 0) { db()->prepare("INSERT INTO faq_items (category_id, question, answer, sort_order, is_active) VALUES (?,?,?,0,1)")->execute([$cat, $q, $a]); $out[] = 'faq_added=' . $q; }
    }
} catch (Throwable $e) { $out[] = 'faq_add_skip=' . $e->getMessage(); }
echo implode("\n", $out) . "\n";
