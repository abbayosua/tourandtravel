<?php
require_once 'includes/config.php';
require_once 'includes/db.php';
require_once 'includes/functions.php';

$slug = $_GET['slug'] ?? '';
$stmt = db()->prepare("SELECT * FROM rental_cars WHERE slug = ? AND is_active = 1");
$stmt->execute([$slug]);
$car = $stmt->fetch();
if (!$car) { header('Location: rental-cars.php'); exit; }

$pageTitle = tContent($car, 'name');

$bookingSuccess = '';
$bookingError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $days = (int)($_POST['days'] ?? 1);
    $name = trim($_POST['name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $pickup = trim((string)($_POST['pickup_date'] ?? ''));
    if ($pickup === '' || $pickup < date('Y-m-d')) $bookingError = t('Tanggal pickup wajib diisi dan tidak boleh hari lampau');
    elseif ($name && $phone && $days > 0) {
        $total = $car['price_per_day'] * $days;
        $code = 'RC' . strtoupper(bin2hex(random_bytes(5)));
        $ins = db()->prepare("INSERT INTO rental_bookings (booking_code, car_id, user_id, pickup_date, days, price_per_day, total_price, name, phone, email, car_name, city, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending')");
        $ins->execute([$code, (int)$car['id'], $_SESSION['user_id'] ?? null, $pickup, $days, (float)$car['price_per_day'], $total, $name, $phone, $email ?: null, $car['name'], $car['city'] ?? null]);
        $rentalId = (int)db()->lastInsertId();
        $walletDeduct = 0;
        if (!empty($_SESSION['user_id']) && !empty($_POST['use_wallet'])) {
            require_once 'includes/wallet.php';
            $balance = getWalletBalance($_SESSION['user_id']);
            if ($balance > 0) {
                $walletDeduct = min($balance, $total);
                $total -= $walletDeduct;
            }
        }
        if ($walletDeduct > 0 && !empty($_SESSION['user_id'])) {
            require_once 'includes/wallet.php';
            spendWallet($_SESSION['user_id'], $walletDeduct, 'rental_booking', $rentalId);
        }
        $_SESSION['rental_booking_flash'] = t('Booking berhasil! Kode:') . ' ' . $code . ' — ' . t('Total:') . ' ' . formatRupiah($total) . ' (' . $days . ' ' . t('hari') . ', ' . t('Pickup:') . ' ' . $pickup . ') <a href="track.php?code=' . $code . '">' . t('Lacak booking') . '</a>';
        header('Location: rental-car-detail.php?' . http_build_query(['slug' => $car['slug'], 'booking' => 'success']));
        exit;
    }
}

// PRG: tampilkan pesan sukses sekali dari session setelah redirect.
if (($_GET['booking'] ?? '') === 'success' && !empty($_SESSION['rental_booking_flash'])) {
    $bookingSuccess = $_SESSION['rental_booking_flash'];
    unset($_SESSION['rental_booking_flash']);
}

require_once 'includes/components/breadcrumb.php';
require_once 'includes/header-shared.php';
?>
<section class="py-4">
    <div class="container">
        <?php renderBreadcrumb([
            ['label' => t('Rental Mobil'), 'url' => 'rental-cars.php'],
            ['label' => tContent($car, 'name'), 'url' => null],
        ]); ?>
        <div class="row">
            <div class="col-lg-8">
                <img src="<?= e($car['cover_image'] ?: 'https://images.unsplash.com/photo-1449965408869-eaa3f722e40d?auto=format&fit=crop&w=1200&q=80') ?>" class="w-100 rounded-4 shadow-sm mb-3" style="max-height: 400px; object-fit: cover;" alt="<?= e($car['name']) ?>" onerror="this.onerror=null;this.src='https://images.unsplash.com/photo-1449965408869-eaa3f722e40d?auto=format&fit=crop&w=1200&q=80'">
                <h1 class="h4 fw-bold"><?= e(tContent($car, 'name')); ?></h1>
                <div class="d-flex flex-wrap gap-3 mb-2 small">
                    <span><i class="bi bi-geo-alt text-primary"></i> <?= e($car['city']) ?></span>
                    <span><i class="bi bi-car-front text-primary"></i> <?= e($car['car_type']) ?></span>
                    <span><i class="bi bi-people text-primary"></i> <?= $car['passenger_capacity'] ?> <?= t('kursi') ?></span>
                    <span><i class="bi bi-gear text-primary"></i> <?= ucfirst($car['transmission']) ?></span>
                </div>
                <p><?= str_replace(':car', e($car['name']), t('Nikmati perjalanan Anda dengan :car. Mobil dalam kondisi prima, terawat, dan siap pakai. Harga sudah termasuk asuransi dasar dan bantuan darurat 24 jam.')) ?></p>
                <h6 class="fw-semibold"><?= t('Termasuk') ?></h6>
                <div class="row g-2">
                    <?php foreach ([t('Asuransi Dasar'),t('AC'),t('Bantuan Darurat 24 Jam'),t('Bensin Penuh')] as $f): ?>
                    <div class="col-6"><i class="bi bi-check-circle text-success me-1"></i><small><?= $f ?></small></div>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="card border-0 shadow-sm sticky-top" style="top: 100px;">
                    <div class="card-body">
                        <h5 class="fw-bold text-primary"><?= formatRupiah($car['price_per_day']) ?> <small class="fw-normal text-muted">/<?= t('hari') ?></small></h5>
                        <?php if ($bookingSuccess): ?><div class="alert alert-success py-2 small"><?= $bookingSuccess ?></div><?php endif; ?>
                        <?php if ($bookingError): ?><div class="alert alert-danger py-2 small"><?= e($bookingError) ?></div><?php endif; ?>
                        <?php if (!isLoggedIn()): ?>
                            <div class="alert alert-warning py-2 small mb-2"><i class="bi bi-info-circle me-1"></i><?= t('Anda dapat booking sebagai tamu.') ?></div>
                        <?php endif; ?>
                        <form method="POST" data-submit-once>
                            <div class="mb-2"><label class="form-label small"><?= t('Kode Promo (opsional)') ?></label>
                                <div class="input-group input-group-sm">
                                    <input type="text" name="promo_code" class="form-control klook-promo-input" placeholder="<?= t('Masukkan kode promo') ?>" id="promoCodeRental" autocomplete="off">
                                    <button type="button" class="btn btn-outline-primary klook-promo-btn" onclick="applyPromo('promoCodeRental','promoResultRental',<?= (float)$car['price_per_day'] ?>)"><?= t('Pakai') ?></button>
                                </div>
                                <div class="klook-promo-result small mt-1" id="promoResultRental"></div>
                            </div>
                            <div class="mb-2"><label class="form-label small"><?= t('Tanggal Pickup') ?> <span class="text-danger">*</span></label><?php require_once 'includes/components/date-picker.php'; renderDatePicker(['name' => 'pickup_date', 'value' => date('Y-m-d', strtotime('+1 day')), 'min' => 'today', 'required' => true, 'cls' => 'form-control form-control-sm']); ?></div>
                            <div class="mb-2"><label class="form-label small"><?= t('Jumlah Hari') ?></label><input type="number" name="days" id="rentalDays" class="form-control form-control-sm" min="1" value="1" required></div>
                            <div class="bg-light rounded p-2 mb-2 small d-flex justify-content-between"><span id="rentalBreakdown"><?= formatRupiah($car['price_per_day']) ?> × 1 <?= t('hari') ?></span><strong class="text-primary" id="rentalTotal"><?= formatRupiah($car['price_per_day']) ?></strong></div>
                            <div class="mb-2"><label class="form-label small"><?= t('Nama') ?></label><input type="text" name="name" class="form-control form-control-sm" required></div>
                            <div class="mb-2"><label class="form-label small"><?= t('Email') ?></label><input type="email" name="email" class="form-control form-control-sm"></div>
                            <div class="mb-2"><label class="form-label small"><?= t('No. Telepon') ?></label><input type="text" name="phone" class="form-control form-control-sm" required></div>
                            <button type="submit" class="btn btn-primary w-100 mt-2"><?= t('Sewa Sekarang') ?></button>
                            <?php if (!empty($_SESSION['user_id'])): require_once 'includes/wallet.php'; $walletBal = getWalletBalance($_SESSION['user_id']); ?>
                                <?php if ($walletBal > 0): ?>
                                <div class="form-check mt-2">
                                    <input class="form-check-input" type="checkbox" name="use_wallet" value="1" id="useWalletRental">
                                    <label class="form-check-label small" for="useWalletRental"><?= t('Gunakan TravelPoints') ?> <strong><?= formatCurrencySpan($walletBal, 'IDR') ?></strong></label>
                                </div>
                                <?php endif; ?>
                            <?php endif; ?>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>
<?php require_once 'includes/footer-shared.php'; ?>
<script>
(function(){var d=document.getElementById('rentalDays');if(!d)return;var f=function(){var n=Math.max(1,parseInt(d.value||1,10));var t=document.getElementById('rentalTotal');var b=document.getElementById('rentalBreakdown');if(t)t.textContent='Rp '+Math.round(<?= (float)$car['price_per_day'] ?>*n).toLocaleString('id-ID');if(b)b.textContent='Rp '+Math.round(<?= (float)$car['price_per_day'] ?>).toLocaleString('id-ID')+' × '+n+' <?= t('hari') ?>';};d.addEventListener('input',f);f();})();
</script>
