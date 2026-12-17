<?php
require_once 'includes/config.php';
require_once 'includes/db.php';
require_once 'includes/functions.php';
require_once __DIR__ . '/includes/payments.php';
require_once __DIR__ . '/includes/tripay.php';

$code = trim($_GET['code'] ?? '');

// QR voucher disembunyikan sementara (belum ada fitur scan). Ubah ke true untuk menampilkan kembali.
$showTrackQr = false;

// Lookup multi-vertikal: tour (booking_code), ferry (FB*), hotel (HTB-{id}), flight (FLB-{id}), rental (RC*)
$booking = null;
$trackType = '';
$trackItem = '';
$trackDate = '';
$trackDate2 = '';
$trackQty = '';
if ($code !== '') {
    $stmt = db()->prepare("
        SELECT b.*, t.title as tour_title, t.title_en as tour_title_en, t.title_zh as tour_title_zh, t.slug as tour_slug, t.price as tour_price,
               td.departure_date, td.return_date
        FROM bookings b
        JOIN tours t ON b.tour_id = t.id
        JOIN tour_dates td ON b.tour_date_id = td.id
        WHERE b.booking_code = ?
    ");
    $stmt->execute([$code]);
    $booking = $stmt->fetch();
    if ($booking) {
        $trackType = 'tour';
        $trackItem = tContent(['title' => $booking['tour_title'], 'title_en' => $booking['tour_title_en'] ?? '', 'title_zh' => $booking['tour_title_zh'] ?? ''], 'title');
        $trackDate = $booking['departure_date'];
        $trackDate2 = $booking['return_date'] ?? '';
        $trackQty = $booking['participants'] . ' ' . t('orang');
    }
}

if (!$booking && preg_match('/^FB[A-F0-9]{10}$/i', $code)) {
    try {
        $st = db()->prepare("SELECT * FROM ferry_bookings WHERE booking_code = ? LIMIT 1");
        $st->execute([strtoupper($code)]);
        $r = $st->fetch();
        if ($r) {
            $booking = $r;
            $booking['tour_title'] = trim($r['company'] . ($r['vessel_name'] ? ' ' . $r['vessel_name'] : ''));
            $booking['tour_slug'] = 'ferries.php';
            $booking['participants'] = $r['passengers'];
            $trackType = 'ferry';
            $trackItem = ($r['route_from'] ?: $r['company']) . ' → ' . ($r['route_to'] ?: '');
            $trackDate = $r['departure_date'];
            $trackQty = $r['passengers'] . ' ' . t('orang');
        }
    } catch (Throwable $e) {}
}

if (!$booking && preg_match('/^HTB-(\d+)$/', $code, $hm)) {
    try {
        $st = db()->prepare("SELECT hb.*, h.name AS hotel_name, hr.name AS room_name FROM hotel_bookings hb JOIN hotels h ON hb.hotel_id = h.id LEFT JOIN hotel_rooms hr ON hb.room_id = hr.id WHERE hb.id = ? LIMIT 1");
        $st->execute([(int)$hm[1]]);
        $r = $st->fetch();
        if ($r) {
            $booking = $r;
            $booking['tour_title'] = $r['hotel_name'];
            $booking['tour_slug'] = 'hotels.php';
            $booking['participants'] = $r['guests'];
            $trackType = 'hotel';
            $trackItem = $r['hotel_name'] . ($r['room_name'] ? ' — ' . $r['room_name'] : '');
            $trackDate = $r['checkin'];
            $trackDate2 = $r['checkout'];
            $trackQty = ($r['rooms'] ?? 1) . ' ' . t('Kamar') . ' · ' . ($r['guests'] ?? 0) . ' ' . t('Tamu');
        }
    } catch (Throwable $e) {}
}

if (!$booking && preg_match('/^FLB-(\d+)$/', $code, $fm)) {
    try {
        $st = db()->prepare("SELECT fb.*, f.airline, f.flight_number, fs.departure_date FROM flight_bookings fb JOIN flight_schedules fs ON fb.schedule_id = fs.id JOIN flights f ON fs.flight_id = f.id WHERE fb.id = ? LIMIT 1");
        $st->execute([(int)$fm[1]]);
        $r = $st->fetch();
        if ($r) {
            $booking = $r;
            $booking['tour_title'] = trim(($r['airline'] ?? '') . ' ' . ($r['flight_number'] ?? ''));
            $booking['tour_slug'] = 'flights.php';
            $booking['participants'] = $r['pax'] ?? 1;
            $trackType = 'flight';
            $trackItem = $booking['tour_title'];
            $trackDate = $r['departure_date'];
            $trackQty = ($r['pax'] ?? 1) . ' pax';
        }
    } catch (Throwable $e) {}
}

if (!$booking && preg_match('/^RC[A-F0-9]{10}$/i', $code)) {
    try {
        $st = db()->prepare("SELECT * FROM rental_bookings WHERE booking_code = ? LIMIT 1");
        $st->execute([strtoupper($code)]);
        $r = $st->fetch();
        if ($r) {
            $booking = $r;
            $booking['tour_title'] = $r['car_name'] ?? t('Rental Mobil');
            $booking['tour_slug'] = 'rental-cars.php';
            $booking['participants'] = $r['days'];
            $trackType = 'rental';
            $trackItem = $r['car_name'] ?? t('Rental Mobil');
            $trackDate = $r['pickup_date'];
            $trackDate2 = date('Y-m-d', strtotime($r['pickup_date'] . ' +' . max(1, (int)$r['days']) . ' days'));
            $trackQty = $r['days'] . ' ' . t('Hari');
        }
    } catch (Throwable $e) {}
}

$participants = [];
if ($booking) {
    $booking['tour_title'] = tContent(['title' => $booking['tour_title'], 'title_en' => $booking['tour_title_en'] ?? '', 'title_zh' => $booking['tour_title_zh'] ?? ''], 'title');
    try {
        $pq = db()->prepare("SELECT full_name, passport_photo FROM booking_participants WHERE booking_id = ? ORDER BY id ASC");
        $pq->execute([(int)$booking['id']]);
        $participants = $pq->fetchAll();
    } catch (Throwable $e) { $participants = []; }
}

// Pembayaran manual (transfer bank): pending tanpa gateway instant → tampilkan rekening + konfirmasi.
$isPending = $booking && ($booking['status'] ?? '') === 'pending';
$manualPending = $isPending && !tripayInstantEnabled();

$pageTitle = $booking ? t('Lacak') . ': ' . $booking['booking_code'] : t('Lacak Booking');
require_once 'includes/components/breadcrumb.php';
require_once 'includes/qrcode.php';
require_once 'includes/header-shared.php';
?>

<section class="py-4 bg-light">
    <div class="container">
        <?php if ($booking): ?>
        <div class="row justify-content-center">
            <div class="col-md-8 col-lg-6">
                <div class="card border-0 shadow-sm mb-4">
                    <div class="card-body p-4 text-center">
                        <h1 class="h5 fw-bold mb-1"><?= t('Lacak Booking') ?></h1>
                        <div class="fs-3 fw-bold text-primary my-2"><?= e($booking['booking_code']) ?></div>

                        <!-- Status Timeline -->
                        <div class="d-flex justify-content-center align-items-center my-4 klook-tracker">
                            <div class="text-center">
                                <div class="rounded-circle bg-<?= $booking['status'] === 'pending' || $booking['status'] === 'confirmed' ? 'success' : 'secondary' ?> d-flex align-items-center justify-content-center mx-auto mb-1" style="width: 40px; height: 40px;">
                                    <i class="bi bi-check-lg text-white"></i>
                                </div>
                                <small class="d-block" style="font-size: 10px;"><?= t('Booking') ?></small>
                                <small style="font-size: 10px;" class="text-muted"><?= date('d/m', strtotime($booking['created_at'])) ?></small>
                            </div>
                            <div class="d-flex align-items-center" style="width: 50px;"><div class="border-top border-2 <?= $booking['status'] === 'confirmed' ? 'border-success' : 'border-secondary' ?> w-100"></div></div>
                            <div class="text-center">
                                <div class="rounded-circle bg-<?= $booking['status'] === 'confirmed' ? 'success' : ($booking['status'] === 'pending' ? 'warning' : 'secondary') ?> d-flex align-items-center justify-content-center mx-auto mb-1" style="width: 40px; height: 40px;">
                                    <i class="bi bi-clock text-white"></i>
                                </div>
                                <small class="d-block" style="font-size: 10px;"><?= t('Konfirmasi') ?></small>
                            </div>
                            <div class="d-flex align-items-center" style="width: 50px;"><div class="border-top border-2 <?= $booking['status'] === 'confirmed' ? 'border-success' : 'border-secondary' ?> w-100"></div></div>
                            <div class="text-center">
                                <div class="rounded-circle bg-<?= $booking['status'] === 'confirmed' ? 'success' : 'secondary' ?> d-flex align-items-center justify-content-center mx-auto mb-1" style="width: 40px; height: 40px;">
                                    <i class="bi bi-credit-card text-white"></i>
                                </div>
                                <small class="d-block" style="font-size: 10px;"><?= t('Pembayaran') ?></small>
                            </div>
                            <div class="d-flex align-items-center" style="width: 50px;"><div class="border-top border-2 border-secondary w-100"></div></div>
                            <div class="text-center">
                                <div class="rounded-circle bg-secondary d-flex align-items-center justify-content-center mx-auto mb-1" style="width: 40px; height: 40px;">
                                    <i class="bi bi-check2-all text-white"></i>
                                </div>
                                <small class="d-block" style="font-size: 10px;"><?= t('Selesai') ?></small>
                            </div>
                        </div>

                        <?php if ($showTrackQr): ?>
                        <!-- QR Voucher (kode booking dari DB) -->
                        <div class="d-flex justify-content-center mb-3">
                            <div class="bg-white border rounded-3 p-3 text-center" style="width: 140px;">
                                <img src="<?= e(qrCodeUrl($booking['booking_code'], 200)) ?>" width="100" height="100" alt="<?= e(t('QR Voucher') . ' ' . $booking['booking_code']) ?>" loading="lazy">
                                <small class="d-block text-muted mt-2" style="font-size: 10px;"><?= t('Scan voucher') ?></small>
                            </div>
                        </div>
                        <?php endif; ?>

                        <div class="mb-0">
                            <?php if ($booking['status'] === 'pending'): ?>
                                <span class="badge bg-warning text-dark fs-6 px-4 py-2"><?= t('Menunggu Konfirmasi') ?></span>
                            <?php elseif ($booking['status'] === 'confirmed'): ?>
                                <span class="badge bg-success fs-6 px-4 py-2">✓ <?= t('Dikonfirmasi') ?></span>
                            <?php elseif ($booking['status'] === 'cancelled'): ?>
                                <span class="badge bg-danger fs-6 px-4 py-2">✕ <?= t('Dibatalkan') ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="card border-0 shadow-sm">
                    <div class="card-body p-4">
                        <h6 class="fw-semibold mb-3"><?= t('Detail Pesanan') ?></h6>
                        <table class="table table-borderless mb-0 small">
                            <tr><td class="text-muted ps-0"><?= $trackType === 'tour' ? t('Paket Tour') : ($trackType === 'ferry' ? t('Ferry') : ($trackType === 'hotel' ? t('Hotel') : ($trackType === 'rental' ? t('Rental Mobil') : t('Pesawat')))) ?></td><td class="fw-semibold"><?= e($trackItem) ?></td></tr>
                            <tr><td class="text-muted ps-0"><?= t('Nama') ?></td><td class="fw-semibold"><?= e($booking['name'] ?? '') ?></td></tr>
                            <tr><td class="text-muted ps-0"><?= t('WhatsApp') ?></td><td class="fw-semibold"><?= e($booking['phone'] ?? '') ?></td></tr>
                            <?php if ($trackType === 'hotel'): ?><tr><td class="text-muted ps-0"><?= t('Check-in') ?></td><td class="fw-semibold"><?= $trackDate ? formatDate($trackDate) : '-' ?></td></tr><tr><td class="text-muted ps-0"><?= t('Check-out') ?></td><td class="fw-semibold"><?= $trackDate2 ? formatDate($trackDate2) : '-' ?></td></tr>
<?php elseif ($trackType === 'rental'): ?><tr><td class="text-muted ps-0"><?= t('Tanggal Pickup') ?></td><td class="fw-semibold"><?= $trackDate ? formatDate($trackDate) : '-' ?></td></tr><tr><td class="text-muted ps-0"><?= t('Tanggal Kembali') ?></td><td class="fw-semibold"><?= $trackDate2 ? formatDate($trackDate2) : '-' ?></td></tr>
<?php else: ?><tr><td class="text-muted ps-0"><?= t('Keberangkatan') ?></td><td class="fw-semibold"><?= $trackDate ? formatDate($trackDate) : '-' ?><?= $trackDate2 ? ' → ' . formatDate($trackDate2) : '' ?></td></tr><?php endif; ?>
                            <tr><td class="text-muted ps-0"><?= t('Peserta') ?></td><td class="fw-semibold"><?= e($trackQty) ?></td></tr>
                            <tr><td class="text-muted ps-0"><?= t('Total') ?></td><td class="fw-semibold text-primary"><?= formatCurrency($booking['total_price'], getActiveCurrency(), 'IDR') ?></td></tr>
                            <?php if ($participants): ?>
                            <tr><td class="text-muted ps-0"><?= t('Data Peserta') ?></td><td>
                                <?php foreach ($participants as $pi => $p): ?>
                                <div class="d-flex justify-content-between align-items-center border-bottom py-1">
                                    <span class="fw-semibold small"><?= $pi + 1 ?>. <?= e($p['full_name']) ?></span>
                                    <?php if ($p['passport_photo']): ?><button type="button" class="btn btn-sm btn-outline-primary py-0" data-passport="uploads/passports/<?= e($p['passport_photo']) ?>"><?= t('Lihat') ?></button><?php endif; ?>
                                </div>
                                <?php endforeach; ?>
                            </td></tr>
                            <?php elseif ($booking['passport_photo']): ?>
                            <tr><td class="text-muted ps-0"><?= t('Foto Paspor') ?></td>
                                <td><button type="button" class="btn btn-sm btn-outline-primary" data-passport="uploads/passports/<?= e($booking['passport_photo']) ?>"><?= t('Lihat') ?> <i class="bi bi-eye ms-1"></i></button></td>
                            </tr>
                            <?php endif; ?>
                            <?php if ($booking['notes']): ?>
                            <tr><td class="text-muted ps-0"><?= t('Catatan') ?></td><td class="fw-semibold"><?= nl2br(e($booking['notes'])) ?></td></tr>
                            <?php endif; ?>
                        </table>

                        <?php if ($manualPending): $manualBanks = getManualBankAccounts(); $manualNote = getManualPaymentNote(); ?>
                        <div class="bg-warning bg-opacity-10 border border-warning rounded-4 p-3 mt-4 text-start" data-testid="track-manual-payment">
                            <h6 class="fw-semibold mb-3"><i class="bi bi-bank me-1"></i><?= t('Instruksi Pembayaran') ?></h6>
                            <p class="small mb-2"><?= t('Silakan transfer tepat sebesar') ?> <strong class="text-primary"><?= formatCurrency($booking['total_price'], getActiveCurrency(), 'IDR') ?></strong><?= !empty($manualBanks) ? ' ' . t('ke rekening berikut:') : '.' ?></p>
                            <?php if (!empty($manualBanks)): ?>
                            <ul class="list-unstyled mb-2 small">
                                <?php foreach ($manualBanks as $mb): ?>
                                <li class="mb-1"><span class="text-muted"><?= t('Bank') ?>:</span> <strong><?= e($mb['bank']) ?></strong> — <span class="text-muted"><?= t('Nomor Rekening') ?>:</span> <strong><?= e($mb['number']) ?></strong><?= $mb['holder'] !== '' ? ' (' . e($mb['holder']) . ')' : '' ?></li>
                                <?php endforeach; ?>
                            </ul>
                            <?php endif; ?>
                            <p class="small mb-0 text-muted"><?= t('Setelah transfer, konfirmasi melalui WhatsApp dengan mengirim bukti transfer dan kode booking.') ?></p>
                            <?php if ($manualNote !== ''): ?><p class="small mb-0 mt-1"><i class="bi bi-info-circle me-1"></i><?= e($manualNote) ?></p><?php endif; ?>
                            <?php $waNum = preg_replace('/[^0-9]/', '', (string)siteContact('wa')); ?>
                            <?php if ($waNum !== ''): ?>
                            <a href="https://wa.me/<?= e($waNum) ?>?text=<?= rawurlencode('Konfirmasi pembayaran booking ' . ($booking['booking_code'] ?? '') . ' sebesar ' . formatRupiah($booking['total_price'])) ?>" target="_blank" rel="noopener" class="btn btn-success btn-sm mt-3" data-testid="track-wa-confirm"><i class="bi bi-whatsapp me-1"></i><?= t('Hubungi Kami') ?></a>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>

                <p class="text-center mt-3">
                    <a href="tour-detail.php?slug=<?= e($booking['tour_slug']) ?>" class="text-decoration-none small"><i class="bi bi-arrow-left"></i> <?= t('Kembali ke halaman tour') ?></a>
                </p>
            </div>
        </div>
        <?php else: ?>
        <div class="row justify-content-center">
            <div class="col-md-6 text-center py-5">
                <i class="bi bi-search fs-1 text-muted"></i>
                <h1 class="h5 mt-3 fw-bold"><?= t('Cari Booking') ?></h1>
                <?php if ($code !== ''): ?>
                <div class="alert alert-danger py-2 small mt-3" data-testid="track-not-found"><?= t('Kode booking tidak ditemukan. Periksa kembali kode Anda.') ?></div>
                <?php endif; ?>
                <p class="text-muted small"><?= t('Masukkan kode booking untuk cek status pemesanan') ?></p>
                <form method="GET" class="mt-3" id="trackCodeForm" novalidate>
                    <div id="trackCodeError" class="alert alert-warning py-2 small d-none"><?= t('Masukkan kode booking terlebih dahulu.') ?></div>
                    <div class="input-group">
                        <input type="text" name="code" class="form-control" value="<?= e($code) ?>" placeholder="<?= t('Contoh: TAT-7A2B1') ?>">
                        <button class="btn btn-primary" type="submit"><?= t('Cari') ?></button>
                    </div>
                </form>
            </div>
        </div>
        <?php endif; ?>
    </div>
</section>

<script>
document.getElementById('trackCodeForm')?.addEventListener('submit', function (e) {
    var inp = this.querySelector('input[name="code"]');
    if (!inp.value.trim()) { e.preventDefault(); document.getElementById('trackCodeError').classList.remove('d-none'); inp.focus(); }
});
</script>
<?php require_once 'includes/components/passport-modal.php'; ?>
<?php require_once 'includes/footer-shared.php'; ?>
