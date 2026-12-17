<?php
require_once 'includes/config.php';
require_once 'includes/db.php';
require_once 'includes/functions.php';

$city = $_GET['city'] ?? '';
$cityClean = trim($city);

if (!$cityClean) {
    // Landing: daftar destinasi dari data nyata (link footer "Destinasi")
    $pageTitle = t('Destinasi');
    $destRows = [];
    try {
        // Satu sumber dengan kartu Destinasi Populer di home: kategori tour + kota hotel/lokasi.
        $citySet = [];
        foreach (db()->query("SELECT DISTINCT category FROM tours WHERE is_active=1 AND category IS NOT NULL AND category<>''")->fetchAll(PDO::FETCH_COLUMN) as $cn) $citySet[(string)$cn] = true;
        foreach (db()->query("SELECT DISTINCT city FROM hotels WHERE is_active=1")->fetchAll(PDO::FETCH_COLUMN) as $cn) $citySet[(string)$cn] = true;
        foreach (db()->query("SELECT DISTINCT location_city FROM tours WHERE is_active=1 AND location_city IS NOT NULL AND location_city<>''")->fetchAll(PDO::FETCH_COLUMN) as $cn) $citySet[(string)$cn] = true;
        foreach (array_keys($citySet) as $cn) { $n = countToursByCategoryOrTitle((string)$cn); if ($n > 0) $destRows[] = ['city' => $cn, 'n' => $n]; }
        usort($destRows, fn($a, $bb) => $bb['n'] <=> $a['n']);
        $destRows = array_slice($destRows, 0, 24);
    } catch (Throwable $e) { $destRows = []; }
    require_once 'includes/components/breadcrumb.php';
    require_once 'includes/header-shared.php';
    ?>
    <section class="py-5">
        <div class="container">
            <?php renderBreadcrumb([['label' => t('Destinasi'), 'url' => null]]); ?>
            <h1 class="fw-bold mb-3"><?= t('Destinasi') ?></h1>
            <?php if (!$destRows): ?>
                <p class="text-muted"><?= t('Belum ada destinasi tersedia.') ?></p>
            <?php else: ?>
                <div class="row g-3">
                    <?php foreach ($destRows as $d): ?>
                    <div class="col-md-4 col-lg-3">
                        <a href="destinasi.php?city=<?= urlencode($d['city']) ?>" class="card border-0 shadow-sm h-100 text-decoration-none">
                            <div class="card-body">
                                <h6 class="fw-bold mb-1"><?= e($d['city']) ?></h6>
                                <small class="text-muted"><?= (int)$d['n'] ?> <?= t('Paket Tour') ?></small>
                            </div>
                        </a>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </section>
    <?php require_once 'includes/footer-shared.php'; exit;
}

$pageTitle = str_replace(':city', $cityClean, t('Paket Tour ke :city'));
$tours = getToursByCity($cityClean);
$tourCount = count($tours);

$wishlistIds = [];
if (isLoggedIn()) {
    $wishlistIds = getWishlistIds($_SESSION['user_id']);
}

require_once 'includes/components/tour-card.php';
require_once 'includes/components/breadcrumb.php';
require_once 'includes/header-shared.php';
?>

<section class="py-4">
    <div class="container">
        <?php renderBreadcrumb([
            ['label' => t('Beranda'), 'url' => 'index.php'],
            ['label' => t('Paket Tour'), 'url' => 'tours.php'],
            ['label' => $cityClean, 'url' => null],
        ]); ?>

        <div class="d-flex align-items-center gap-3 mb-4">
            <div style="width: 60px; height: 60px; border-radius: 12px; background: url('<?= getDestinasiImage($cityClean) ?>') center/cover no-repeat;" class="shadow-sm flex-shrink-0"></div>
            <div>
                <h4 class="fw-bold mb-1"><?= e(str_replace(':city', $cityClean, t('Paket Tour ke :city'))) ?></h4>
                <p class="text-muted mb-0 small"><?= $tourCount ?> <?= t('paket tour tersedia') ?></p>
            </div>
        </div>

        <?php if ($tourCount > 0): ?>
        <div class="row g-3">
            <?php foreach ($tours as $tour): ?>
                <?php renderTourCard($tour, $wishlistIds); ?>
            <?php endforeach; ?>
        </div>
        <?php else: ?>
        <div class="text-center py-5">
            <i class="bi bi-geo-alt fs-1 text-muted"></i>
            <p class="mt-2 text-muted"><?= str_replace(':city', '<strong>' . e($cityClean) . '</strong>', t('Belum ada paket tour ke :city saat ini.')) ?></p>
            <a href="tours.php" class="btn btn-primary rounded-pill px-4"><?= t('Lihat Semua Tour') ?></a>
        </div>
        <?php endif; ?>
    </div>
</section>
<?php require_once 'includes/footer-shared.php'; ?>