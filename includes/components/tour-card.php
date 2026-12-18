<?php
/**
 * renderTourCard — Klook-style tour card component
 * 
 * Retains existing class .tour-card-klook for backward E2E compatibility.
 * Adds new Klook-inspired classes alongside.
 *
 * @param array $tour       Tour row (id, title, slug, category, price, original_price, rating, total_reviews, description, cover_image, price_currency, content_language, instant_confirmation, free_cancellation, best_seller)
 * @param array $wishlistIds Array of wishlisted tour IDs for current user
 * @param array $options    Optional: 'show_description' => bool, 'show_wishlist' => bool, 'link_target' => string
 */
require_once __DIR__ . '/../tripay.php';
function renderTourCard($tour, $wishlistIds = [], $options = []) {
    $defaults = [
        'show_description' => true,
        'show_wishlist'    => true,
        'link_target'      => 'tour-detail.php?slug=' . e($tour['slug']),
    ];
    $flash = getFlashSalePrice((float)$tour['price'], 'tour', (int)$tour['id']);
    $flashSale = $flash['flash'];
    $displayPrice = $flash['price'];
    $opts = array_merge($defaults, $options);

    $isWishlisted = in_array($tour['id'], $wishlistIds);
    $diskon = getDiskonPersen($tour);
    ?>
    <div class="col-md-6 col-lg-4">
        <div class="card tour-card-klook border-0 shadow-sm h-100 klook-card">
            <div class="position-relative overflow-hidden rounded-top klook-card-img" style="height: 180px;">
                <img src="<?= getTourImage($tour, 'medium') ?>"
                     onerror="this.src='<?= getTourImageFallback($tour, 'medium') ?>'"
                     class="w-100 h-100"
                     style="object-fit: cover;"
                     alt="<?= e(tContent($tour, 'title')) ?>">

                <!-- Badge diskon -->
                <?php if ($diskon > 0): ?>
                    <span class="badge bg-danger position-absolute top-0 start-0 m-2 shadow-sm">-<?= $diskon ?>%</span>
                <?php elseif (!empty($tour['best_seller']) || !empty($opts['force_best_badge'])): ?>
                    <span class="badge bg-primary position-absolute top-0 start-0 m-2 shadow-sm"><?= t('Terlaris') ?></span>
                <?php endif; ?>

                <!-- Badge Instant Confirmation -->
                <?php if (!empty($tour['instant_confirmation']) && tripayInstantEnabled()): ?>
                    <span class="badge bg-success position-absolute top-0 start-0 m-2 shadow-sm" style="font-size: 10px; margin-top: 38px !important;">
                        <i class="bi bi-lightning-charge-fill me-1"></i><?= t('Instan') ?>
                    </span>
                <?php endif; ?>

                <!-- Badge Free Cancellation -->
                <?php if (!empty($tour['free_cancellation'])): ?>
                    <span class="badge bg-info text-dark position-absolute top-0 start-0 m-2 shadow-sm" style="font-size: 10px; margin-top: 64px !important;">
                        <i class="bi bi-shield-check me-1"></i><?= t('Batal Gratis') ?>
                    </span>
                <?php endif; ?>

                <!-- Wishlist button (kanan-atas, sama seperti landing) -->
                <?php if ($opts['show_wishlist']): ?>
                <button type="button" class="voyage-wish wishlist-btn <?= $isWishlisted ? 'on' : '' ?>"
                    data-tour-id="<?= $tour['id'] ?>"
                    onclick="return toggleWishlist(this, <?= $tour['id'] ?>, 'tour', event)"
                    title="<?= e(t('Simpan ke wishlist')) ?>" aria-label="<?= e(t('Wishlist')) ?>">
                    <i class="bi bi-heart<?= $isWishlisted ? '-fill' : '' ?>"></i>
                </button>
                <?php endif; ?>

                <!-- Category badge -->
                <span class="badge bg-white text-dark position-absolute bottom-0 start-0 m-2 shadow-sm"><?= e(tContent($tour, 'category')) ?></span>
                <?php $durD = (int)($tour['duration_days'] ?? 0); if ($durD <= 0) { try { $durD = (int)db()->query("SELECT COUNT(*) FROM itineraries WHERE tour_id=" . (int)$tour['id'])->fetchColumn(); } catch (Throwable $e) {} } if ($durD > 0): ?><span class="badge bg-dark position-absolute bottom-0 end-0 m-2 shadow-sm"><?= $durD ?><?= getCurrentLang() === 'en' ? 'D' : 'H' ?><?php $durN = (int)($tour['duration_nights'] ?? max(0, $durD - 1)); if ($durN > 0) echo $durN . (getCurrentLang() === 'en' ? 'N' : 'M'); ?></span><?php endif; ?>
            </div>

            <div class="card-body p-3 d-flex flex-column">
                <!-- Title -->
                <h6 class="fw-semibold mb-1 klook-card-title"><a class="text-decoration-none text-dark stretched-link" href="tour-detail.php?slug=<?= e($tour['slug'] ?? '') ?>"><?= e(tContent($tour, 'title')) ?></a></h6>
                
                <!-- Rating (nyata dari reviews; fallback kolom hanya bila helper tak ada) -->
                <?php $cardR = function_exists('getRealRating') ? getRealRating((int)$tour['id']) : (float)$tour['rating']; $cardC = function_exists('getReviewCount') ? getReviewCount((int)$tour['id']) : (int)$tour['total_reviews']; ?>
                <?php if ($cardC > 0): ?>
                <div class="d-flex align-items-center gap-2 small mb-1">
                    <?= renderStars($cardR) ?>
                    <span class="text-muted">(<?= $cardC ?>)</span>
                </div>
                <?php endif; ?>

                <!-- Description -->
                <?php if ($opts['show_description']): ?>
                <p class="small text-muted flex-grow-1 mb-2"><?= substr(e(tContent($tour, 'description')), 0, 100) ?>...</p>
                <?php endif; ?>

                <!-- Price + CTA -->
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 pt-2 border-top mt-auto">
                    <div style="min-width:0">
                        <span class="fw-bold text-primary klook-price" data-testid="card-price"><?= formatCurrencySpan($displayPrice, $tour['price_currency'] ?? 'IDR') ?></span>
                        <?php if ($flashSale): ?>
                            <small class="text-decoration-line-through text-muted ms-1"><?= formatCurrencySpan($tour['price'], $tour['price_currency'] ?? 'IDR') ?></small>
                            <span class="badge bg-danger ms-1">-<?= (int)$flashSale['discount_percent'] ?>%</span>
                            <?php if ($flashSale['stock_limit'] !== null): ?><small class="d-block text-danger" data-testid="card-flash-stock"><?= t('Sisa') ?> <?= max(0, (int)$flashSale['stock_limit'] - (int)$flashSale['sold_count']) ?> <?= t('slot') ?></small><?php endif; ?>
                            <?php if (!empty($flashSale['ends_at']) && strtotime($flashSale['ends_at']) > time()): ?><small class="d-block text-muted flash-countdown" data-deadline="<?= e(date('c', strtotime($flashSale['ends_at']))) ?>" data-testid="card-countdown"></small><?php endif; ?>
                        <?php elseif ($diskon > 0 && !empty($tour['original_price']) && (float)$tour['original_price'] > (float)$tour['price']): ?>
                            <small class="text-decoration-line-through text-muted ms-1"><?= formatCurrencySpan($tour['original_price'], $tour['price_currency'] ?? 'IDR') ?></small>
                        <?php endif; ?>
                        <small class="d-block text-muted">/<?= t('orang') ?></small>
                        <?php if (isLoggedIn()): $rp = getResellerTourPrice((int)$tour['id']); if ($rp): ?>
                        <small class="d-block text-success fw-semibold" data-testid="card-reseller-price"><i class="bi bi-tag me-1"></i><?= t('Reseller') ?>: <?= formatCurrencySpan($rp['price'], 'IDR') ?></small>
                        <?php endif; endif; ?>
                    </div>
                    <a href="<?= $opts['link_target'] ?>" class="btn btn-sm btn-primary rounded-pill px-3 klook-cta"><?= t('Detail') ?></a>
                </div>
            </div>
        </div>
    </div>
    <?php
}