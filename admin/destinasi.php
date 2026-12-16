<?php
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';
require_once 'includes/admin-access.php';
requireAdminPage();
$pageTitle = t('Destinasi');
// Destinasi = kota dari hotel & tour (satu sumber dengan kartu situs). CRUD kota = tambah/ubah hotel atau tour di kota itu.
$hotelCities = [];
try { $hotelCities = db()->query("SELECT city, COUNT(*) n FROM hotels WHERE is_active=1 GROUP BY city ORDER BY n DESC")->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) {}
$tourCities = [];
try {
    // Kota tour dari location_city + judul (countToursByCity hanya judul) — gabung semua kota hotel/tour, tampilkan walau 0 tour.
    $seen = [];
    foreach ((array)($hotelCities ?? []) as $hc) $seen[(string)$hc['city']] = 0;
    $lc = db()->query("SELECT DISTINCT location_city FROM tours WHERE is_active=1 AND location_city IS NOT NULL AND location_city<>''")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($lc as $cn) $seen[(string)$cn] = 0;
    foreach (array_keys($seen) as $cn) $tourCities[] = ['city' => $cn, 'n' => countToursByCity($cn)];
    usort($tourCities, fn($a,$bb) => $bb['n'] <=> $a['n']);
} catch (Throwable $e) {}
require_once 'includes/admin-header.php';
?>
<h4 class="fw-bold mb-3"><?= t('Destinasi') ?></h4>
<p class="small text-muted"><?= t('Destinasi mengikuti kota hotel/tour aktif — sama dengan kartu di situs. Tambah destinasi lewat menambah hotel/tour di kota tersebut.') ?></p>
<div class="row g-3">
<div class="col-md-6"><div class="card border-0 shadow-sm"><div class="card-body"><h6 class="fw-semibold"><?= t('Kota Hotel') ?></h6>
<?php foreach ($hotelCities as $c): ?><div class="d-flex justify-content-between py-1 border-bottom"><span><?= e($c['city']) ?></span><span class="badge bg-primary"><?= (int)$c['n'] ?> hotel</span></div><?php endforeach; ?>
<a class="btn btn-sm btn-primary mt-2" href="hotels.php"><?= t('Kelola Hotel') ?></a></div></div></div>
<div class="col-md-6"><div class="card border-0 shadow-sm"><div class="card-body"><h6 class="fw-semibold"><?= t('Kota Tour') ?></h6>
<?php $shownTourCities = array_values(array_filter($tourCities, fn($c) => (int)$c['n'] > 0)); if (!$shownTourCities): ?><p class="small text-muted mb-0"><?= t('Belum ada kota dengan tour aktif.') ?></p><?php endif; ?><?php foreach ($shownTourCities as $c): ?><div class="d-flex justify-content-between py-1 border-bottom"><span><?= e($c['city']) ?></span><span class="badge bg-success"><?= (int)$c['n'] ?> tour</span></div><?php endforeach; ?>
<a class="btn btn-sm btn-primary mt-2" href="tours.php"><?= t('Kelola Tour') ?></a></div></div></div>
</div>
<?php require_once __DIR__ . '/includes/admin-footer.php'; ?>
