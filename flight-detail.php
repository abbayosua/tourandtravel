<?php
require_once 'includes/config.php';
require_once 'includes/db.php';
require_once 'includes/functions.php';
require_once 'includes/duffel.php';
require_once 'includes/flightlist.php';

$offerId = trim($_GET['offer_id'] ?? '');
$flOfferId = trim($_GET['fl_offer_id'] ?? '');
$scheduleId = (int)($_GET['schedule_id'] ?? 0);

$mode = null;
$offer = null;
$schedule = null;
$offerError = null;

if ($flOfferId) {
    $res = flightlistGetOffer($flOfferId);
    if (isset($res['error'])) {
        $offerError = $res['error'];
    } else {
        $offer = $res['offer'];
        $mode = 'flightlist';
        $offerId = $flOfferId; // unify for booking
    }
} elseif ($offerId) {
    $res = duffelGetOffer($offerId);
    if (isset($res['error'])) {
        $offerError = $res['error'];
    } else {
        $offer = $res['offer'];
        $mode = 'duffel';
    }
} elseif ($scheduleId) {
    $stmt = db()->prepare("SELECT fs.*, f.airline, f.flight_number, f.from_city, f.to_city, f.departure_time, f.arrival_time, f.duration, f.class FROM flight_schedules fs JOIN flights f ON fs.flight_id=f.id WHERE fs.id=? AND fs.is_active=1");
    $stmt->execute([$scheduleId]);
    $schedule = $stmt->fetch();
    if ($schedule) $mode='local';
}

if (!$mode) {
    if ($offerError) {
        $pageTitle=t('Penerbangan Tidak Tersedia');
        require_once 'includes/header-shared.php';
        echo '<div class="container py-5 text-center"><h5>'.t('Penerbangan tidak tersedia').'</h5><p class="text-muted small">'.e($offerError).'</p><a href="flights.php" class="btn btn-primary mt-3">'.t('Kembali Cari').'</a></div>';
        require_once 'includes/footer-shared.php'; exit;
    }
    header('Location: flights.php'); exit;
}

if ($mode==='duffel') $pageTitle = ($offer['slices'][0]['segments'][0]['marketing_carrier']['name']??'Penerbangan').' - Live';
elseif ($mode==='flightlist') $pageTitle = ($offer['airlines'][0] ?? 'Penerbangan').' - FlightList';
else $pageTitle = $schedule['airline'].' '.$schedule['flight_number'];

$bookingSuccess = '';
$bookingError = '';
$bookingResult = null;

// [HIDDEN] FlightList booking — dihide, redirect ke Kiwi
/*
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['book_fl'])) {
    if ($mode!=='flightlist' || !$offer) {
        $bookingError=t('Sesi penerbangan tidak valid. Silakan cari ulang.');
    } elseif (!isLoggedIn()) {
        $bookingError=t('Silakan login terlebih dahulu.');
    } else {
        $name = trim($_POST['name']??''); $phone = trim($_POST['phone']??''); $email = trim($_POST['email']?? (getUser()['email']??''));
        if (!$name || !$phone) $bookingError=t('Nama dan telepon wajib diisi.');
        else {
            $deep = $offer['deep_link'] ?? null;
            $price = $offer['price'] ?? 0;
            $bookingSuccess = t('Penerbangan FlightList dipilih!') . ' ' . ($deep ? t('Lanjutkan di Kiwi: ') . $deep : t('Harga: ') . '$'.number_format($price,0));
            $bookingResult = ['id'=>$offer['id'], 'deep_link'=>$deep, 'price'=>$price];
        }
    }
}
*/
if ($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['book_duffel'])) {
    if ($mode!=='duffel' || !$offer) {
        $bookingError=t('Sesi penerbangan tidak valid. Silakan cari ulang.');
    } elseif (!isLoggedIn()) {
        $bookingError=t('Silakan login terlebih dahulu.');
    } else {
        $name = trim($_POST['name']??'');
        $phone = trim($_POST['phone']??'');
        $email = trim($_POST['email']?? (getUser()['email']??''));
        $passengersCount = (int)($_POST['passengers']??1);
        if (!$name || !$phone) $bookingError=t('Nama dan telepon wajib diisi.');
        else {
            $offerPassengers = $offer['passengers'] ?? [];
            if (empty($offerPassengers)) $bookingError=t('Data penumpang tidak tersedia.');
            else {
                $parts = preg_split('/\s+/', trim($name), 2);
                $given = $parts[0]; $family = $parts[1] ?? $given;
                $passengersData = [];
                foreach($offerPassengers as $op) {
                    $passengersData[] = ['id'=>$op['id'],'title'=>'mr','given_name'=>$given,'family_name'=>$family,'born_on'=>'','email'=>$email,'phone_number'=>preg_match('/^\+/', $phone)?$phone:('+62'.ltrim(preg_replace('/[^0-9]/','',$phone),'0') ?: ''),'gender'=>'m'];
                }
                if ($passengersCount !== count($passengersData)) {
                    if ($passengersCount!==1) $bookingError=t('Untuk multi-penumpang, silakan cari dengan jumlah penumpang yang sesuai.');
                }
                if (!$bookingError) {
                    $orderRes = duffelCreateOrder($offerId, $passengersData);
                    if (isset($orderRes['error'])) $bookingError = t('Gagal memesan: ').$orderRes['error'];
                    else {
                        $order = $orderRes['order'];
                        // Backlog #6: tambah ancillary services (seat/baggage) yang dipilih user (array services[])
                        $selectedServices = isset($_POST['services']) && is_array($_POST['services'])
                            ? array_values(array_filter(array_map('trim', $_POST['services'])))
                            : [];
                        if (!empty($selectedServices) && !empty($order['id'])) {
                            $svcRes = duffelAddServicesToOrder((string)$order['id'], $selectedServices);
                            if (!empty($svcRes['error'])) {
                                $bookingSuccess = t('Penerbangan berhasil dipesan! Booking ref: ') . ($order['booking_reference'] ?? $order['id']) . ' — ' . t('add-on gagal: ') . $svcRes['error'];
                            } else {
                                $order = $svcRes['order'] ?? $order;
                                $bookingSuccess = t('Penerbangan berhasil dipesan (dengan add-on)! Booking ref: ') . ($order['booking_reference'] ?? $order['id']);
                            }
                        } else {
                            $bookingSuccess = t('Penerbangan berhasil dipesan! Booking ref: ') . ($order['booking_reference'] ?? $order['id']);
                        }
                        $bookingResult = $order;
                        // Simpan order Duffel agar muncul di my-bookings (Duffel = bayar instan → paid).
                        try {
                            $seg = $offer['slices'][0]['segments'][0] ?? [];
                            $depDate = substr((string)($seg['departing_at'] ?? ''), 0, 10) ?: date('Y-m-d');
                            $carrier = (string)($seg['marketing_carrier']['name'] ?? 'Penerbangan');
                            $flNo = (string)($seg['marketing_carrier_flight_number'] ?? '');
                            $orig = (string)($offer['slices'][0]['origin']['iata_code'] ?? '');
                            $dest = (string)($offer['slices'][0]['destination']['iata_code'] ?? '');
                            $title = trim($carrier . ' ' . $flNo . ($orig && $dest ? " $orig→$dest" : ''));
                            $bc = (string)($order['booking_reference'] ?? $order['id'] ?? '');
                            db()->prepare("INSERT INTO flight_bookings (schedule_id, provider, title, booking_code, offer_id, user_id, name, email, phone, departure_date, seats, total_price, status, payment_status) VALUES (NULL, 'duffel', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'confirmed', 'paid')")
                                ->execute([$title, $bc, $offerId, $_SESSION['user_id'], $name, $email, $phone, $depDate, count($passengersData), (float)($offer['total_amount'] ?? 0)]);
                            if (!empty($_SESSION['user_id'])) {
                                require_once 'includes/notifications.php';
                                notifyBookingCreated((int)$_SESSION['user_id'], t('Pesawat'), $title, $depDate . ' • ' . count($passengersData) . ' ' . t('pax'), $bc !== '' ? $bc : 'DUFFEL', 'my-bookings.php');
                            }
                        } catch (Throwable $e) {
                            error_log('flight_bookings (duffel) persist gagal: ' . $e->getMessage());
                        }
                    }
                }
            }
        }
    }
} elseif ($_SERVER['REQUEST_METHOD']==='POST' && $mode==='local') {
    $name = trim($_POST['name']??'');
    $phone = trim($_POST['phone']??'');
    $passengers = (int)($_POST['passengers']??1);
    if ($name && $phone && $passengers>0) {
        $total = $schedule['price'] * $passengers;
        if (isLoggedIn()) {
            $title = trim(($schedule['airline'] ?? '') . ' ' . ($schedule['flight_number'] ?? '') . ' ' . ($schedule['from_city'] ?? '') . '→' . ($schedule['to_city'] ?? ''));
            $insFb = db()->prepare("INSERT INTO flight_bookings (schedule_id, provider, title, user_id, name, email, phone, departure_date, seats, total_price, status, payment_status) VALUES (?, 'local', ?, ?, ?, ?, ?, ?, ?, ?, 'confirmed', 'unpaid')");
            $insFb->execute([$schedule['id'], $title, $_SESSION['user_id'], $name, getUser()['email'] ?? '', $phone, $schedule['departure_date'], $passengers, $total]);
            $newFbId = (int)db()->lastInsertId();
            $bookingCode = 'FLB-' . $newFbId;
            db()->prepare("UPDATE flight_bookings SET booking_code = ? WHERE id = ?")->execute([$bookingCode, $newFbId]);
            require_once 'includes/notifications.php';
            notifyBookingCreated((int)$_SESSION['user_id'], t('Pesawat'), $title, $schedule['departure_date'] . ' • ' . $passengers . ' ' . t('pax'), $bookingCode, 'booking-success.php?code=' . urlencode($bookingCode) . '&btype=flight');
            header('Location: booking-success.php?code=' . urlencode($bookingCode) . '&btype=flight');
            exit;
        }
        $bookingSuccess = t('Penerbangan berhasil dipesan! Total: ').formatCurrencySpan($total, 'IDR');
    }
}

require_once 'includes/header-shared.php';
?>
<section class="py-4 bg-light" style="min-height: 80vh;">
    <div class="container">
        <nav aria-label="<?= e(t('breadcrumb')) ?>"><ol class="breadcrumb">
            <li class="breadcrumb-item"><a href="flights.php"><?= t('Pesawat') ?></a></li>
            <li class="breadcrumb-item active"><?= $mode==='duffel' ? e($offer['slices'][0]['segments'][0]['marketing_carrier']['iata_code']??'Live').' '.e($offer['slices'][0]['segments'][0]['marketing_carrier_flight_number']??'') : ($mode==='flightlist' ? e(($offer['airlines'][0]??'FL').' '.($offer['route'][0]['flight_no']??'')) : e($schedule['flight_number'])); ?></li>
        </ol></nav>
        <div class="row justify-content-center">
            <div class="col-md-8">
                <?php if ($mode==='flightlist' && $offer):
                    $route0 = $offer['route'][0] ?? $offer; $airlineCode = $offer['airlines'][0] ?? ($route0['airline'] ?? 'JT');
                    $dep = date('H:i', strtotime($offer['local_departure'] ?? $route0['local_departure'] ?? '')); $arr = date('H:i', strtotime($offer['local_arrival'] ?? $route0['local_arrival'] ?? ''));
                    $duration = flightlistFormatDuration($offer['duration']['departure'] ?? $offer['duration']['total'] ?? 0);
                    $cc = 'economy'; $stops = count($offer['route']) > 1 ? count($offer['route'])-1 : 0;
                ?>
                <div class="card border-0 shadow-sm mb-4">
                    <div class="card-body p-4 text-center">
                        <span class="badge bg-primary mb-2"><?= t('FlightList (Real)') ?></span>
                        <h4 class="fw-bold"><?= e($airlineCode) ?> <?= e($route0['flight_no'] ?? '') ?></h4>
                        <span class="badge bg-primary"><?= e($airlineCode.' '.($route0['flight_no'] ?? '')) ?></span>
                        <span class="badge bg-success ms-1"><?= t('Ekonomi') ?></span>
                        <div class="d-flex justify-content-center align-items-center gap-4 my-4">
                            <div class="text-center"><div class="fs-3 fw-bold"><?= $dep ?></div><small class="text-muted"><?= e($offer['flyFrom'] ?? $route0['flyFrom'] ?? '') ?></small><div class="small text-muted"><?= e($offer['cityFrom'] ?? '') ?></div></div>
                            <div class="text-center"><i class="bi bi-airplane-fill fs-3 text-primary d-block mb-1"></i><span class="text-muted small"><?= e($duration) ?></span><div class="text-muted small"><?= e(date('d M Y', strtotime($offer['local_departure'] ?? ''))) ?></div><small class="text-muted"><?= $stops>0 ? $stops.' '.t('transit') : t('Langsung') ?></small></div>
                            <div class="text-center"><div class="fs-3 fw-bold"><?= $arr ?></div><small class="text-muted"><?= e($offer['flyTo'] ?? $route0['flyTo'] ?? '') ?></small><div class="small text-muted"><?= e($offer['cityTo'] ?? '') ?></div></div>
                        </div>
                        <?php if ($stops > 0): ?>
                        <!-- Rincian semua segmen FlightList -->
                        <div class="text-start mt-3 pt-3 border-top" data-testid="fl-segments-detail">
                            <h6 class="fw-semibold mb-3"><?= t('Rincian segmen') ?></h6>
                            <?php foreach ($offer['route'] as $sg2): ?>
                                <div class="d-flex justify-content-between small border-bottom py-1">
                                    <span><?= e($sg2['airline'] ?? '') ?> <?= e($sg2['flight_no'] ?? '') ?> · <?= e($sg2['flyFrom'] ?? '') ?> → <?= e($sg2['flyTo'] ?? '') ?></span>
                                    <span class="text-muted"><?= e(date('d M H:i', strtotime($sg2['local_departure'] ?? ''))) ?> → <?= e(date('H:i', strtotime($sg2['local_arrival'] ?? ''))) ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <!-- [HIDDEN] FlightList booking form — dihide, redirect ke Kiwi
                <div class="card border-0 shadow-sm">
                    <div class="card-body p-4">
                        <h5 class="fw-bold mb-3"><?= t('Pesan Penerbangan') ?></h5>
                        <div class="d-flex justify-content-between align-items-center mb-3 pb-3 border-bottom"><span class="fw-semibold"><?= e($airlineCode.' '.($route0['flight_no'] ?? '')) ?></span><span class="fw-bold text-primary fs-5"><?= flightlistFormatPrice($offer['price']) ?></span></div>
                        <?php if ($bookingSuccess): ?><div class="alert alert-success py-2" id="bookingSuccess"><?= e($bookingSuccess) ?><?php if($bookingResult && !empty($bookingResult['deep_link'])): ?><br><a href="<?= e($bookingResult['deep_link']) ?>" target="_blank" class="btn btn-sm btn-success mt-2"><?= t('Buka di Kiwi.com') ?></a><?php endif; ?></div><?php endif; ?>
                        <?php if ($bookingError): ?><div class="alert alert-danger py-2" id="bookingError"><?= e($bookingError) ?></div><?php endif; ?>
                        <?php if ($bookingSuccess && $bookingResult): ?>
                            <a href="flights.php" class="btn btn-primary w-100"><?= t('Cari Lagi') ?></a>
                        <?php elseif (!isLoggedIn()): ?>
                            <div class="text-center py-3"><p class="fw-semibold mb-2"><?= t('Login untuk Memesan') ?></p><a href="login.php?redirect=<?= urlencode($_SERVER['REQUEST_URI']) ?>" class="btn btn-primary w-100"><?= t('Masuk / Daftar') ?></a></div>
                        <?php else: ?>
                        <form method="POST" id="flBookingForm" data-submit-once>
                            <div class="row g-2">
                                <div class="col-md-6"><input type="text" name="name" class="form-control" placeholder="<?= t('Nama Lengkap') ?>" value="<?= e(getUser()['name'] ?? '') ?>" required></div>
                                <div class="col-md-6"><input type="text" name="phone" class="form-control" placeholder="<?= t('No. Telepon') ?>" value="<?= e(getUser()['phone'] ?? '') ?>" required></div>
                                <div class="col-md-6"><input type="email" name="email" class="form-control" placeholder="<?= t('Email') ?>" value="<?= e(getUser()['email'] ?? '') ?>" required></div>
                                <div class="col-md-3"><select name="passengers" class="form-select"><option value="1">1 <?= t('Penumpang') ?></option></select></div>
                                <div class="col-md-3 d-grid"><button type="submit" name="book_fl" value="1" class="btn btn-primary fw-semibold"><?= t('Pesan Sekarang') ?><?= isset($schedule['price']) ? ' · ' . formatCurrencySpan((float)$schedule['price'], $schedule['price_currency'] ?? 'IDR') : '' ?></button></div>
                            </div>
                            <small class="text-muted d-block mt-2"><?= t('FlightList: klik Pesan menampilkan link Kiwi.com (affiliate).') ?></small>
                        </form>
                        <?php endif; ?>
                    </div>
                </div>
                -->
                <?php elseif ($mode==='duffel' && $offer):
                    $allSlices = $offer['slices'] ?? [];
                    $slice = $allSlices[0] ?? ['segments' => []]; $seg = $slice['segments'][0] ?? []; $carrier = $seg['marketing_carrier'] ?? $seg['operating_carrier'] ?? [];
                    $dep = !empty($seg) ? date('H:i', strtotime($seg['departing_at'])) : '--:--'; $arr = !empty($seg) ? date('H:i', strtotime($seg['arriving_at'])) : '--:--';
                    $duration = duffelFormatDuration($slice['duration'] ?? $seg['duration'] ?? 'PT0H');
                    $cc = $seg['passengers'][0]['cabin_class'] ?? 'economy';
                    $totalStops = 0;
                    foreach ($allSlices as $sl) { $totalStops += max(0, count($sl['segments'] ?? []) - 1); }
                ?>
                <div class="card border-0 shadow-sm mb-4">
                    <div class="card-body p-4 text-center">
                        <span class="badge bg-success mb-2"><?= t('Live via Duffel (Test Mode)') ?></span>
                        <h4 class="fw-bold"><?= e($carrier['name'] ?? 'Duffel Airways') ?></h4>
                        <span class="badge bg-primary"><?= e(($carrier['iata_code']??'ZZ').' '.($seg['marketing_carrier_flight_number']??'')) ?></span>
                        <span class="badge bg-<?= $cc==='economy'?'success':($cc==='business'?'warning text-dark':'danger') ?> ms-1"><?= ucfirst($cc) ?></span>
                        <?php if (count($allSlices) > 1): ?>
                            <div class="mt-2" data-testid="multileg-badges">
                                <span class="badge bg-info"><?= count($allSlices) ?> <?= t('leg') ?></span>
                                <span class="badge bg-secondary"><?= $totalStops ?> <?= t('transit') ?></span>
                            </div>
                        <?php endif; ?>
                        <div class="d-flex justify-content-center align-items-center gap-4 my-4">
                            <div class="text-center"><div class="fs-3 fw-bold"><?= $dep ?></div><small class="text-muted"><?= e($seg['origin']['iata_code'] ?? '') ?></small><div class="small text-muted"><?= e($seg['origin']['name'] ?? '') ?></div></div>
                            <div class="text-center"><i class="bi bi-airplane-fill fs-3 text-primary d-block mb-1"></i><span class="text-muted small"><?= e($duration) ?></span><div class="text-muted small"><?= !empty($seg) ? e(date('d M Y', strtotime($seg['departing_at']))) : '' ?></div></div>
                            <div class="text-center"><div class="fs-3 fw-bold"><?= $arr ?></div><small class="text-muted"><?= e($seg['destination']['iata_code'] ?? '') ?></small><div class="small text-muted"><?= e($seg['destination']['name'] ?? '') ?></div></div>
                        </div>
                        <div class="d-flex justify-content-center gap-4 text-muted small mb-3">
                            <span><?php if(count($slice['segments'])>1) echo (count($slice['segments'])-1).' '.t('transit'); else echo t('Langsung'); ?></span>
                            <span><?= e($offer['total_currency'].' '.number_format((float)$offer['total_amount'],2)) ?> <?= t('total') ?></span>
                        </div>
                        <?php $fbBase=(float)($offer['base_amount'] ?? 0); $fbTax=(float)($offer['tax_amount'] ?? 0); if ($fbBase>0 || $fbTax>0): ?>
                        <div class="text-start small text-muted border-top pt-2" data-testid="flight-price-breakdown">
                            <div class="d-flex justify-content-between"><span><?= t('Harga dasar') ?></span><span><?= e($offer['total_currency'].' '.number_format($fbBase,2)) ?></span></div>
                            <div class="d-flex justify-content-between"><span><?= t('Pajak & biaya') ?></span><span><?= e($offer['total_currency'].' '.number_format($fbTax,2)) ?></span></div>
                            <div class="d-flex justify-content-between fw-bold text-dark"><span><?= t('Total') ?></span><span><?= e($offer['total_currency'].' '.number_format((float)$offer['total_amount'],2)) ?></span></div>
                        </div>
                        <?php endif; ?>
                        <div class="d-none">
                        </div>
                        <?php if (count($allSlices) > 1): ?>
                        <!-- Rincian semua leg -->
                        <div class="text-start mt-3 pt-3 border-top" data-testid="multileg-detail">
                            <h6 class="fw-semibold mb-3"><?= t('Rute multi-kota') ?></h6>
                            <?php $legNo = 0; foreach ($allSlices as $sl): $legNo++; ?>
                                <div class="mb-3">
                                    <div class="small fw-semibold text-primary mb-1"><?= t('Leg') ?> <?= $legNo ?></div>
                                    <?php foreach ($sl['segments'] as $sg2):
                                        $c2 = $sg2['marketing_carrier'] ?? $sg2['operating_carrier'] ?? []; ?>
                                        <div class="d-flex justify-content-between small border-bottom py-1">
                                            <span><?= e(($c2['iata_code'] ?? 'ZZ') . ' ' . ($sg2['marketing_carrier_flight_number'] ?? '')) ?> · <?= e($sg2['origin']['iata_code'] ?? '') ?> → <?= e($sg2['destination']['iata_code'] ?? '') ?></span>
                                            <span class="text-muted"><?= e(date('d M H:i', strtotime($sg2['departing_at']))) ?> → <?= e(date('H:i', strtotime($sg2['arriving_at']))) ?></span>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="card border-0 shadow-sm">
                    <div class="card-body p-4">
                        <h5 class="fw-bold mb-3"><?= t('Pesan Penerbangan') ?></h5>
                        <div class="d-flex justify-content-between align-items-center mb-3 pb-3 border-bottom">
                            <span class="fw-semibold"><?= e($carrier['name'] ?? '') ?> · <?= e($seg['marketing_carrier_flight_number'] ?? '') ?></span>
                            <span class="fw-bold text-primary fs-5"><?= duffelFormatPrice($offer['total_amount'], $offer['total_currency']) ?><small class="fw-normal fs-6 text-muted">/<?= t('org') ?></small></span>
                        </div>
                        <?php if ($bookingSuccess): ?><div class="alert alert-success py-2" id="bookingSuccess"><?= e($bookingSuccess) ?><?php if($bookingResult): ?><br><small><?= t('Order ID: ') ?><?= e($bookingResult['id']) ?> · <?= t('Ref: ') ?><?= e($bookingResult['booking_reference'] ?? '-') ?></small><?php endif; ?></div><?php endif; ?>
                        <?php if ($bookingError): ?><div class="alert alert-danger py-2" id="bookingError"><?= e($bookingError) ?></div><?php endif; ?>
                        <?php if ($bookingSuccess && $bookingResult): ?>
                            <a href="flights.php" class="btn btn-primary w-100"><?= t('Cari Penerbangan Lain') ?></a>
                        <?php elseif (!isLoggedIn()): ?>
                            <div class="text-center py-3"><p class="fw-semibold mb-2"><?= t('Login untuk Memesan') ?></p><a href="login.php?redirect=<?= urlencode($_SERVER['REQUEST_URI']) ?>" class="btn btn-primary w-100"><?= t('Masuk / Daftar') ?></a></div>
                        <?php else: ?>
                        <?php if (isLoggedIn() && isReseller((int)($_SESSION['user_id'] ?? 0))): ?>
                        <div class="alert alert-info py-2 small mb-2 d-flex justify-content-between align-items-center" data-testid="reseller-balance-flight">
                            <span><i class="bi bi-wallet2 me-1"></i><?= t('Saldo Reseller') ?>: <strong><?= formatRupiah(getResellerBalance((int)$_SESSION['user_id'])) ?></strong></span>
                            <a href="reseller-topup.php" class="btn btn-sm btn-outline-info"><?= t('Topup') ?></a>
                        </div>
                        <?php endif; ?>
                        <form method="POST" id="duffelBookingForm" data-submit-once>
                            <div class="row g-2">
                                <div class="col-md-6"><input type="text" name="name" class="form-control" placeholder="<?= t('Nama Lengkap') ?>" value="<?= e(getUser()['name'] ?? '') ?>" required></div>
                                <div class="col-md-6"><input type="text" name="phone" class="form-control" placeholder="<?= t('No. Telepon') ?>" value="<?= e(getUser()['phone'] ?? '') ?>" required></div>
                                <div class="col-md-6"><input type="email" name="email" class="form-control" placeholder="<?= t('Email') ?>" value="<?= e(getUser()['email'] ?? '') ?>" required></div>
                                <div class="col-md-3"><select name="passengers" class="form-select"><option value="1">1 <?= t('Penumpang') ?></option></select></div>
                                <div class="col-md-3 d-grid"><button type="submit" name="book_duffel" value="1" class="btn btn-primary fw-semibold"><?= t('Pesan Sekarang') ?></button></div>
                            </div>
                            <?php
                            // Backlog #6: tampilkan ancillary services (seat/baggage) dari Duffel
                            $duffelServices = [];
                            $duffelServicesError = null;
                            if ($mode === 'duffel' && $offerId) {
                                $svcRes = duffelGetOfferServices((string)$offerId);
                                $duffelServices = $svcRes['services'] ?? [];
                                $duffelServicesError = $svcRes['error'] ?? null;
                            }
                            ?>
                            <?php if (!empty($duffelServices)): ?>
                            <div class="border rounded-3 p-2 mt-2" data-testid="duffel-services">
                                <small class="fw-semibold d-block mb-1"><i class="bi bi-bag-plus me-1"></i><?= t('Add-on: Kursi & Bagasi') ?></small>
                                <?php foreach ($duffelServices as $svc): ?>
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="services[]" value="<?= e($svc['id']) ?>" id="svc-<?= e($svc['id']) ?>">
                                    <label class="form-check-label small" for="svc-<?= e($svc['id']) ?>">
                                        <?= e(ucfirst($svc['type'])) ?> — <?= e($svc['name']) ?> (<?= duffelFormatPrice($svc['total_amount'], $svc['total_currency']) ?>)
                                    </label>
                                </div>
                                <?php endforeach; ?>
                            </div>
                            <?php elseif ($duffelServicesError && defined('DUFFEL_TOKEN') && DUFFEL_TOKEN): ?>
                            <small class="text-muted d-block mt-2"><?= t('Add-on tidak tersedia untuk penerbangan ini.') ?></small>
                            <?php endif; ?>
                            <small class="text-muted d-block mt-2"><?= t('Test mode: booking akan membuat order Duffel Airways dummy.') ?></small>
                        </form>
                        <?php endif; ?>
                    </div>
                </div>
                <?php else: ?>
                <div class="card border-0 shadow-sm mb-4">
                    <div class="card-body p-4 text-center">
                        <h4 class="fw-bold"><?= e($schedule['airline']) ?></h4>
                        <span class="badge bg-primary"><?= e($schedule['flight_number']) ?></span>
                        <span class="badge bg-<?= $schedule['class'] === 'economy' ? 'success' : ($schedule['class'] === 'business' ? 'warning text-dark' : 'danger') ?> ms-1"><?= ucfirst($schedule['class']) ?></span>
                        <div class="d-flex justify-content-center align-items-center gap-4 my-4">
                            <div class="text-center"><div class="fs-3 fw-bold"><?= date('H:i', strtotime($schedule['departure_time'])) ?></div><small class="text-muted"><?= e(explode('(', $schedule['from_city'])[0]) ?></small></div>
                            <div class="text-center"><i class="bi bi-airplane-fill fs-3 text-primary d-block mb-1"></i><span class="text-muted small"><?= e($schedule['duration']) ?></span><div class="text-muted small"><?= formatDate($schedule['departure_date']) ?></div></div>
                            <div class="text-center"><div class="fs-3 fw-bold"><?= date('H:i', strtotime($schedule['arrival_time'])) ?></div><small class="text-muted"><?= e(explode('(', $schedule['to_city'])[0]) ?></small></div>
                        </div>
                        <div class="d-flex justify-content-center gap-4 text-muted small mb-3"><span><?= t('Langsung') ?></span><span><?= t('Sisa') ?> <?= $schedule['available_seats'] ?> <?= t('kursi') ?></span></div>
                    </div>
                </div>
                <div class="card border-0 shadow-sm">
                    <div class="card-body p-4">
                        <h5 class="fw-bold mb-3"><?= t('Pesan Penerbangan') ?></h5>
                        <div class="d-flex justify-content-between align-items-center mb-3 pb-3 border-bottom"><span class="fw-semibold"><?= e($schedule['airline']) ?> · <?= e($schedule['flight_number']) ?></span><span class="fw-bold text-primary fs-5"><?= formatCurrencySpan($schedule['price'], 'IDR') ?><small class="fw-normal fs-6 text-muted">/<?= t('org') ?></small></span></div>
                        <?php if ($bookingSuccess): ?><div class="alert alert-success py-2"><?= $bookingSuccess ?></div><?php endif; ?>
                        <?php if (!isLoggedIn()): ?><div class="text-center py-3"><p class="fw-semibold mb-2"><?= t('Login untuk Memesan') ?></p><a href="login.php?redirect=<?= urlencode($_SERVER['REQUEST_URI']) ?>" class="btn btn-primary w-100"><?= t('Masuk / Daftar') ?></a></div><?php elseif ($schedule['available_seats'] < 1): ?><div class="alert alert-danger py-2"><?= t('Kursi penuh untuk jadwal ini.') ?></div><?php else: ?>
                        <form method="POST" data-submit-once><div class="row g-2"><div class="col-md-6"><input type="text" name="name" class="form-control" placeholder="<?= t('Nama Lengkap') ?>" value="<?= e(getUser()['name'] ?? '') ?>" required></div><div class="col-md-6"><input type="text" name="phone" class="form-control" placeholder="<?= t('No. Telepon') ?>" value="<?= e(getUser()['phone'] ?? '') ?>" required></div><div class="col-md-4"><select name="passengers" class="form-select"><?php for ($i=1; $i<=min(9, $schedule['available_seats']); $i++): ?><option value="<?= $i ?>"><?= $i ?> <?= t('Penumpang') ?></option><?php endfor; ?></select></div><div class="col-md-8 d-grid"><button type="submit" class="btn btn-primary fw-semibold"><?= t('Pesan Sekarang') ?></button></div></div></form><?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>
<?php $siteFocus = 'flight'; require_once 'includes/homepage/trust.php'; ?>
<?php require_once 'includes/footer-shared.php'; ?>
