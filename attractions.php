<?php
require_once 'includes/config.php';
require_once 'includes/db.php';
require_once 'includes/functions.php';

$pageTitle = t('Tiket Tempat Wisata');
$city = $_GET['city'] ?? '';
$category = $_GET['category'] ?? '';

$cities = db()->query("SELECT DISTINCT city FROM attractions WHERE is_active = 1 ORDER BY city")->fetchAll(PDO::FETCH_COLUMN);
$categories = db()->query("SELECT DISTINCT category FROM attractions WHERE is_active = 1 AND category IS NOT NULL ORDER BY category")->fetchAll(PDO::FETCH_COLUMN);

$sql = "SELECT * FROM attractions WHERE is_active = 1";
$params = [];
if ($city) { $sql .= " AND city = ?"; $params[] = $city; }
if ($category) { $sql .= " AND category = ?"; $params[] = $category; }
$sql .= " ORDER BY best_seller DESC, price ASC";
$attractionWishlistIds = isLoggedIn() ? (getUserWishlistItems($_SESSION['user_id'])['attraction'] ?? []) : [];
$attractions = db()->prepare($sql);
$attractions->execute($params);
$attractions = $attractions->fetchAll();

require_once 'includes/components/breadcrumb.php';
require_once 'includes/header-shared.php';
?>
<section class="py-4">
    <div class="container">
        <?php renderBreadcrumb([['label' => t('Tiket Tempat Wisata'), 'url' => null]]); ?>
        <h1 class="h3 fw-bold mb-3"><?= t('Tiket Tempat Wisata') ?></h1>

        <div class="row">
            <div class="col-lg-3 mb-3">
                <div class="card border-0 shadow-sm klook-filter-sidebar sticky-lg-top" style="top: 80px;">
                    <div class="card-body p-3">
                        <button class="btn btn-outline-primary btn-sm w-100 d-lg-none mb-2" type="button" data-bs-toggle="collapse" data-bs-target="#filterCollapse">
                            <i class="bi bi-funnel me-1"></i><?= t('Filter') ?>
                        </button>
                        <div class="collapse d-lg-block" id="filterCollapse">
                            <form method="GET">
                                <h6 class="fw-semibold mb-2"><?= t('Kota') ?></h6>
                                <select name="city" class="form-select form-select-sm mb-3 auto-filter-select">
                                    <option value=""><?= t('Semua Kota') ?></option>
                                    <?php foreach ($cities as $c): ?>
                                        <option value="<?= e($c) ?>" <?= $city === $c ? 'selected' : '' ?>><?= e(t($c)) ?></option>
                                    <?php endforeach; ?>
                                </select>

                                <h6 class="fw-semibold mb-2"><?= t('Kategori') ?></h6>
                                <select name="category" class="form-select form-select-sm auto-filter-select">
                                    <option value=""><?= t('Semua Kategori') ?></option>
                                    <?php foreach ($categories as $cat): ?>
                                        <option value="<?= e($cat) ?>" <?= $category === $cat ? 'selected' : '' ?>><?= e(t($cat)) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </form>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-9">
                <?php if (count($attractions) > 0): ?>
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <small class="text-muted"><?= count($attractions) ?> <?= t('tiket ditemukan') ?></small>
                </div>
                <div class="row g-3">
                    <?php foreach ($attractions as $a): ?>
                    <div class="col-md-6 col-lg-4">
                        <div class="card tour-card-klook border-0 shadow-sm h-100">
                            <div class="position-relative overflow-hidden rounded-top" style="height: 180px;">
                                <img src="<?= e($a['cover_image'] ?: 'https://images.unsplash.com/photo-1449965408869-eaa3f722e40d?auto=format&fit=crop&w=800&q=80') ?>" class="w-100 h-100" style="object-fit: cover;" alt="<?= e(tContent($a, 'name')) ?>">
                                <button class="btn btn-sm position-absolute top-0 end-0 m-1 like-btn wishlist-btn klook-wishlist-btn text-white <?= in_array((int)$a['id'], $attractionWishlistIds) ? 'text-danger' : '' ?>" style="margin-top: 38px !important; z-index:5;"
                                    onclick="return toggleWishlist(this, <?= (int)$a['id'] ?>, 'attraction', event)" title="<?= t('Simpan ke wishlist') ?>">
                                    <i class="bi bi-heart<?= in_array((int)$a['id'], $attractionWishlistIds) ? '-fill' : '' ?>"></i>
                                </button>
                                <?php if (!empty($a['best_seller'])): ?>
                                    <span class="badge bg-primary position-absolute top-0 start-0 m-2 shadow-sm"><?= t('Terlaris') ?></span>
                                <?php endif; ?>
                                <?php if (!empty($a['instant_confirmation'])): ?>
                                    <span class="badge bg-success position-absolute top-0 end-0 m-2 shadow-sm" style="font-size: 10px;"><i class="bi bi-lightning-charge-fill me-1"></i><?= t('Instan') ?></span>
                                <?php endif; ?>
                                <?php if (!empty($a['free_cancellation'])): ?>
                                    <span class="badge bg-info text-white position-absolute top-0 end-0 m-2 shadow-sm" style="font-size: 10px; margin-top: 28px !important;"><i class="bi bi-shield-check me-1"></i><?= t('Batal Gratis') ?></span>
                                <?php endif; ?>
                                <?php if ($a['category']): ?>
                                    <span class="badge bg-white text-dark position-absolute top-0 start-0 m-2 shadow-sm" style="margin-top: 38px;"><?= e(t($a['category'])) ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="card-body p-3 d-flex flex-column">
                                <h6 class="fw-semibold mb-1"><?= e(tContent($a, 'name')) ?></h6>
                                <p class="small text-muted flex-grow-1 mb-2"><?= e(t($a['city'])) ?> · <?= e(!empty($a['duration']) ? t($a['duration']) : '') ?></p>
                                <div class="d-flex justify-content-between align-items-center pt-2 border-top mt-auto">
                                    <div>
                                        <span class="fw-bold text-primary"><?= formatCurrencySpan($a['price'], $a['price_currency'] ?? 'IDR') ?></span>
                                        <small class="d-block text-muted">/ <?= t('orang') ?></small>
                                    </div>
                                    <a href="attraction-detail.php?slug=<?= e($a['slug']) ?>" class="btn btn-sm btn-primary rounded-pill px-3"><?= t('Pesan') ?></a>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php else: ?>
                <div class="text-center py-5">
                    <i class="bi bi-ticket fs-1 text-muted"></i>
                    <p class="mt-2 text-muted"><?= t('Tidak ada tiket ditemukan.') ?></p>
                    <a href="attractions.php" class="btn btn-primary rounded-pill px-4"><?= t('Reset Filter') ?></a>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>

<!-- Peta harga -->
<section class="pb-4 bg-light">
    <div class="container">
        <div class="card border-0 shadow-sm">
            <div class="card-body p-3">
                <h6 class="fw-semibold mb-2"><i class="bi bi-geo-alt me-1"></i><?= t('Peta harga atraksi') ?></h6>
                <?php
                require_once 'includes/components/map-leaflet.php';
                $mapPoints = [];
                foreach ($attractions as $a) {
                    if ($a['lat'] === null || $a['lng'] === null) continue;
                    $mapPoints[] = ['lat' => (float)$a['lat'], 'lng' => (float)$a['lng'], 'label' => tContent($a, 'name'), 'price' => formatCurrencySpan($a['price'], $a['price_currency'] ?? 'IDR'), 'link' => 'attraction-detail.php?slug=' . urlencode($a['slug'])];
                }
                renderMap('attractionsMap', $mapPoints, -6.2, 106.8, 10);
                ?>
            </div>
        </div>
    </div>
</section>
<?php require_once 'includes/footer-shared.php'; ?>