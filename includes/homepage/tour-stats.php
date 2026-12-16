<!-- Stats Bar (angka nyata dari DB, bukan klaim statis) -->
<?php
$statTours = 0; $statCustomers = 0; $statDest = 0;
try { $statTours = (int)db()->query("SELECT COUNT(*) FROM tours WHERE is_active = 1")->fetchColumn(); } catch (Throwable $e) {}
try { $statCustomers = (int)db()->query("SELECT COUNT(DISTINCT COALESCE(NULLIF(user_id,0), email)) FROM bookings WHERE status IN ('confirmed','paid')")->fetchColumn(); } catch (Throwable $e) {}
try {
    // Satu sumber: kota yang benar-benar punya tour aktif (sama dengan kartu Destinasi Populer).
    $destCities = db()->query("SELECT DISTINCT location_city FROM tours WHERE is_active = 1 AND location_city IS NOT NULL AND location_city <> ''")->fetchAll(PDO::FETCH_COLUMN);
    $statDest = 0;
    foreach ($destCities as $dcn) { if (countToursByCity((string)$dcn) > 0) $statDest++; }
    if ($statDest <= 0) $statDest = (int)db()->query("SELECT COUNT(DISTINCT city) FROM hotels WHERE is_active = 1")->fetchColumn();
    // Selaraskan dengan section Kategori Wisata (11 kategori = destinasi tour): ambil yang lebih besar agar tak bertabrakan.
    try { $statCats = (int)db()->query("SELECT COUNT(DISTINCT category) FROM tours WHERE is_active=1 AND category IS NOT NULL AND category<>''")->fetchColumn(); if ($statCats > $statDest) $statDest = $statCats; } catch (Throwable $e) {}
} catch (Throwable $e) {}
?>
<section class="voyage-glass-sec border-bottom">
    <div class="container py-3">
        <div class="row text-center g-2">
            <div class="col-3"><div class="fw-bold text-primary fs-5"><?= number_format($statTours) ?></div><small class="text-muted"><?= t('Paket Tour') ?></small></div>
            <div class="col-3"><div class="fw-bold text-primary fs-5"><?= number_format($statCustomers) ?></div><small class="text-muted"><?= t('Pelanggan') ?></small></div>
            <div class="col-3"><div class="fw-bold text-primary fs-5"><?= number_format($statDest) ?></div><small class="text-muted"><?= t('Destinasi') ?></small></div>
            <div class="col-3"><div class="fw-bold text-primary fs-5">7</div><small class="text-muted"><?= t('Tahun') ?></small></div>
        </div>
    </div>
</section>

