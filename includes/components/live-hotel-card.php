<?php
/**
 * renderLiveHotelCard — kartu hotel untuk hasil LIVE (Booking.com/OYO/NusaTrip).
 * Bentuk data mengikuti normalisasi includes/hotelapi.php:
 *   ['source','external_id','name','star','price','currency','price_formatted',
 *    'image','lat','lng','address','desc','url']
 *
 * @param array  $h        Hotel ternormalisasi
 * @param string $city     Kota pencarian (untuk halaman detail live)
 * @param string $checkin
 * @param string $checkout
 * @param int    $guests
 */
function renderLiveHotelCard(array $h, string $city = '', string $checkin = '', string $checkout = '', int $guests = 2): void {
    $name = (string)($h['name'] ?? '');
    if (empty($h['image']) && !empty($h['hotel_id'])) { try { $stI = db()->prepare("SELECT cover_image FROM hotels WHERE id=?"); $stI->execute([(int)$h['hotel_id']]); $cov = (string)$stI->fetchColumn(); if ($cov !== '') $h['image'] = $cov; } catch (Throwable $e) {} }
    if (empty($h['image'])) { $GLOBALS['__hotelImgSeq'] = ($GLOBALS['__hotelImgSeq'] ?? 0) + 1; $poolH = ['https://images.unsplash.com/photo-1542314831-068cd1dbfeeb?auto=format&fit=crop&w=800&q=80','https://images.unsplash.com/photo-1571896349842-33c89424de2d?auto=format&fit=crop&w=800&q=80','https://images.unsplash.com/photo-1520250497591-112f2f40a3f4?auto=format&fit=crop&w=800&q=80','https://images.unsplash.com/photo-1551882547-ff40c63fe5fa?auto=format&fit=crop&w=800&q=80','https://images.unsplash.com/photo-1566073771259-6a8506099945?auto=format&fit=crop&w=800&q=80','https://images.unsplash.com/photo-1582719508461-905c673771fd?auto=format&fit=crop&w=800&q=80']; $h['image'] = $poolH[abs(crc32($name)) % count($poolH)]; }
    $img = $h['image'];
    $star = (int)($h['star'] ?? 0);
    $price = isset($h['price']) && $h['price'] ? formatCurrencySpan((float)$h['price'], $h['currency'] ?? 'IDR') : '-';
    $sourceLabel = ['oyorooms' => 'OYO', 'nusatrip' => t('Mitra'), 'booking' => 'Booking.com'][$h['source'] ?? ''] ?? ($h['source'] ?? '');
    $detailParams = http_build_query(array_filter([
        'live' => 1,
        'src' => $h['source'] ?? '',
        'city' => $city,
        'id' => $h['external_id'] ?? '',
        'checkin' => $checkin,
        'checkout' => $checkout,
        'guests' => $guests,
    ], fn($v) => $v !== '' && $v !== null));
    ?>
    <div class="card border-0 shadow-sm mb-3 overflow-hidden klook-hover-card position-relative js-live-hotel" data-hotel-star="<?= (int)($h['star'] ?? 0) ?>" data-hotel-price="<?= (float)($h['price'] ?? 0) ?>">
        <?php if ($sourceLabel && ($h['source'] ?? '') !== 'nusatrip'): ?>
            <span class="badge bg-dark position-absolute top-0 start-0 m-2" style="z-index:5;font-size:10px;"><?= e($sourceLabel) ?></span>
        <?php endif; ?>
        <div class="row g-0">
            <div class="col-md-3 col-4" style="min-height: 160px;">
                <a href="hotel-detail.php?<?= e($detailParams) ?>" class="d-block h-100" aria-label="<?= e($name) ?>">
                <img src="<?= e($img) ?>" class="w-100 h-100" style="object-fit: cover;" alt="<?= e($name) ?>" loading="lazy" onerror="this.onerror=null;this.src='https://images.unsplash.com/photo-1566073771259-6a8506099945?auto=format&fit=crop&w=800&q=80'">
                </a>
            </div>
            <div class="col-md-9 col-8">
                <div class="card-body p-3 d-flex flex-column h-100">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <h6 class="fw-semibold mb-1"><a class="text-decoration-none text-dark stretched-link" href="hotel-detail.php?<?= e($detailParams) ?>"><?= e($name) ?></a></h6>
                            <?php if ($star > 0): ?><div class="small text-warning mb-1"><?= str_repeat('★', $star) ?></div><?php endif; ?>
                            <?php if (!empty($h['address'])): ?>
                                <small class="text-muted d-block"><i class="bi bi-geo-alt me-1"></i><?= e(mb_substr((string)$h['address'], 0, 80)) ?></small>
                            <?php endif; ?>
                        </div>
                        <div class="text-end">
                            <span class="fw-bold text-primary fs-5" data-testid="card-price"><?= $price ?></span>
                            <small class="d-block text-muted" style="font-size: 11px;"><?= t('/malam') ?></small>
                        </div>
                    </div>
                    <div class="mt-auto pt-2 d-flex gap-2">
                        <a href="hotel-detail.php?<?= e($detailParams) ?>" class="btn btn-primary rounded-pill px-4 py-1" style="font-size: 13px;"><?= t('Lihat') ?></a>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php
}
