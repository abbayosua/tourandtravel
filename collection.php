<?php
require_once 'includes/config.php';
require_once 'includes/db.php';
require_once 'includes/functions.php';

$slug = $_GET['slug'] ?? '';
$stmt = db()->prepare("SELECT * FROM collections WHERE slug = ? AND is_active = 1");
$stmt->execute([$slug]);
$collection = $stmt->fetch();

if (!$collection && $slug === '') {
    $pageTitle = t('Koleksi');
    require_once 'includes/header-shared.php';
    echo '<div class="container py-5"><h1 class="h3 fw-bold mb-4">' . t('Koleksi') . '</h1><div class="row g-3">';
    try { foreach (db()->query("SELECT name, slug FROM collections WHERE is_active=1 ORDER BY sort_order") as $cl) { echo '<div class="col-md-4"><a class="card border-0 shadow-sm h-100 text-decoration-none" href="collection.php?slug=' . urlencode($cl['slug']) . '"><div class="card-body"><h6 class="fw-bold mb-0 text-dark">' . e($cl['name']) . '</h6></div></a></div>'; } } catch (Throwable $e) {}
    echo '</div></div>';
    require_once 'includes/footer-shared.php';
    exit;
}
if (!$collection) {
    header('HTTP/1.0 404 Not Found');
    $pageTitle = t('Collection Tidak Ditemukan');
    require_once 'includes/header-shared.php';
    echo '<div class="container py-5 text-center"><h3>' . t('Collection tidak ditemukan') . '</h3><a href="index.php" class="btn btn-primary mt-3">' . t('Kembali ke Beranda') . '</a></div>';
    require_once 'includes/footer-shared.php';
    exit;
}

$pageTitle = $collName = $collection['name'] === 'Best Seller' ? t('Terlaris') : tContent($collection, 'name');
$collDesc = tContent($collection, 'description');

// Ambil item collection (tours dulu, fallback attraction)
$items = db()->prepare("SELECT item_type, item_id FROM collection_items WHERE collection_id = ? ORDER BY sort_order ASC");
$items->execute([$collection['id']]);
$tourIds = [];
foreach ($items->fetchAll() as $it) {
    if ($it['item_type'] === 'tour') $tourIds[] = (int)$it['item_id'];
}

// Sumber list SAMA dengan section home: isi koleksi + lengkapi ke minimal 4.
$tours = getCollectionTours($collection, 4, 24);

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
            ['label' => $collName, 'url' => null],
        ]); ?>

        <!-- Header Collection -->
        <?php
        $collCover = trim((string)($collection['cover_image'] ?? ''));
        if ($collCover === '' && !empty($tours[0])) $collCover = getTourImage($tours[0], 'large');
        $collHeaderStyle = $collCover !== ''
            ? "background-image:linear-gradient(rgba(15,23,42,.55),rgba(15,23,42,.55)),url('" . e($collCover) . "');background-size:cover;background-position:center;"
            : 'background:linear-gradient(135deg,#0f172a 0%,#334155 100%);';
        ?>
        <div class="card border-0 shadow-sm mb-4 overflow-hidden">
            <div style="height: 180px; <?= $collHeaderStyle ?>" class="d-flex align-items-center">
                <div class="container py-4">
                    <h1 class="h3 fw-bold text-white mb-1"><?= e($collName) ?></h1>
                    <?php if ($collDesc): ?>
                        <p class="text-white mb-0"><?= e($collDesc) ?></p>
                    <?php endif; ?>
                    <small class="text-white"><?= count($tours) ?> <?= t('tour') ?></small>
                </div>
            </div>
        </div>

        <?php if (count($tours) > 0): ?>
        <div class="row g-3">
            <?php foreach ($tours as $tour): ?>
                <?php renderTourCard($tour, $wishlistIds); ?>
            <?php endforeach; ?>
        </div>
        <?php else: ?>
        <div class="text-center py-5">
            <i class="bi bi-collection fs-1 text-muted"></i>
            <p class="mt-2 text-muted"><?= t('Belum ada item di collection ini.') ?></p>
            <a href="tours.php" class="btn btn-primary rounded-pill px-4"><?= t('Jelajahi Tour') ?></a>
        </div>
        <?php endif; ?>
    </div>
</section>
<?php require_once 'includes/footer-shared.php'; ?>