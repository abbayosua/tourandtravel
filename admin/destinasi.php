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
try { $tourCities = db()->query("SELECT location_city city, COUNT(*) n FROM tours WHERE is_active=1 AND location_city IS NOT NULL AND location_city<>'' GROUP BY location_city ORDER BY n DESC")->fetchAll(PDO::FETCH_ASSOC); } catch (Throwable $e) {}
require_once 'includes/admin-header.php';
?>
<h4 class="fw-bold mb-3"><?= t('Destinasi') ?></h4>
<p class="small text-muted"><?= t('Destinasi mengikuti kota hotel/tour aktif — sama dengan kartu di situs. Tambah destinasi lewat menambah hotel/tour di kota tersebut.') ?></p>
<div class="row g-3">
<div class="col-md-6"><div class="card border-0 shadow-sm"><div class="card-body"><h6 class="fw-semibold"><?= t('Kota Hotel') ?></h6>
<?php foreach ($hotelCities as $c): ?><div class="d-flex justify-content-between py-1 border-bottom"><span><?= e($c['city']) ?></span><span class="badge bg-primary"><?= (int)$c['n'] ?> hotel</span></div><?php endforeach; ?>
<a class="btn btn-sm btn-primary mt-2" href="hotels.php"><?= t('Kelola Hotel') ?></a></div></div></div>
<div class="col-md-6"><div class="card border-0 shadow-sm"><div class="card-body"><h6 class="fw-semibold"><?= t('Kota Tour') ?></h6>
<?php foreach ($tourCities as $c): ?><div class="d-flex justify-content-between py-1 border-bottom"><span><?= e($c['city']) ?></span><span class="badge bg-success"><?= (int)$c['n'] ?> tour</span></div><?php endforeach; ?>
<a class="btn btn-sm btn-primary mt-2" href="tours.php"><?= t('Kelola Tour') ?></a></div></div></div>
</div>
<?php require_once __DIR__ . '/includes/admin-footer.php'; ?>
