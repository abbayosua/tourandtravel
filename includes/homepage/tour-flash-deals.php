<!-- Flash Deals -->
<?php if (count($promoTours) > 0): ?>
<section class="py-4 voyage-glass-sec">
    <div class="container">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h2 class="h5 fw-bold mb-0"><i class="bi bi-lightning-charge-fill text-warning me-1"></i> <?= t('Promo Kilat') ?></h5>
            <a href="tours.php?promo=1" class="btn btn-sm btn-outline-danger rounded-pill px-3"><?= t('Lihat Semua') ?></a>
        </div>
        <div class="row g-3">
            <?php foreach (array_slice($promoTours, 0, 3) as $promo): ?>
            <div class="col-md-4">
                <a href="tour-detail.php?slug=<?= e($promo['slug']) ?>" class="text-decoration-none">
                    <div class="card overflow-hidden promo-card voyage-flash-card h-100">
                        <div class="voyage-flash-media">
                            <img src="<?= getTourImage($promo, 'medium') ?>" onerror="this.src='<?= getTourImageFallback($promo, 'medium') ?>'" alt="<?= e(tContent($promo, 'title')) ?>" loading="lazy">
                            <span class="voyage-flash-shade"></span>
                            <span class="badge bg-danger voyage-flash-hot"><?= t('Promo') ?></span>
                        </div>
                        <div class="card-body py-2 px-3">
                            <small class="text-muted"><?= t('Penawaran terbatas') ?></small>
                            <h6 class="fw-semibold small mb-1 text-dark"><?= e(tContent($promo, 'title')) ?></h6>
                            <?php if ($promo['price'] > 0): ?>
<?php $fsP = getFlashSalePrice((float)$promo['price'], 'tour', (int)$promo['id']); $fsDisc = !empty($fsP['flash']) ? (int)$fsP['flash']['discount_percent'] : 0; $origP = (float)($promo['original_price'] ?? 0); if ($origP <= (float)$promo['price']) $origP = $fsDisc ? (float)$promo['price'] : 0; ?>
                                <?php $pctShow = $fsDisc > 0 ? $fsDisc : ($origP > 0 && $origP > (float)$promo['price'] ? (int)round((1 - (float)$promo['price'] / $origP) * 100) : 0); ?>
                            <?php if ($pctShow > 0): ?><span class="badge bg-danger me-1">-<?= $pctShow ?>%</span><?php else: ?>
<section class="py-4 voyage-glass-sec"><div class="container"><h2 class="h5 fw-bold mb-3"><i class="bi bi-lightning-charge-fill text-warning me-1"></i> <?= t('Promo Kilat') ?></h5><p class="text-muted small mb-0"><?= t('Belum ada promo aktif saat ini.') ?></p></div></section>
<?php endif; ?>
                                <span class="fw-bold text-primary small"><?= formatCurrencySpan($fsP['price'], $promo['price_currency'] ?? 'IDR') ?></span>
                                <?php if ($origP > $fsP['price']): ?><small class="text-muted text-decoration-line-through ms-1"><?= formatCurrencySpan($origP, $promo['price_currency'] ?? 'IDR') ?></small><?php endif; ?>
                            <?php else: ?>
                                <span class="badge bg-info"><?= t('Hubungi Kami') ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                </a>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
</section>
<?php endif; ?>
