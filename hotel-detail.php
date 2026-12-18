<?php
require_once 'includes/config.php';
require_once 'includes/db.php';
require_once 'includes/functions.php';
require_once 'includes/components/date-picker.php';
require_once 'includes/seo.php';
require_once 'includes/hotelapi.php';

// ============================================================
// Mode LIVE — detail hotel dari sumber live (Booking.com/OYO/NusaTrip).
// Lihat HOTEL-ENDPOINTS.md + includes/hotelapi.php.
// ============================================================
if (!empty($_GET['live'])) {
    $liveSrc = (string)($_GET['src'] ?? 'oyo');
    $liveCity = trim((string)($_GET['city'] ?? ''));
    $liveExtId = (string)($_GET['id'] ?? '');
    $checkin = $_GET['checkin'] ?? date('Y-m-d');
    $checkout = $_GET['checkout'] ?? date('Y-m-d', strtotime('+2 days'));
    $guests = (int)($_GET['guests'] ?? 2);

    if ($liveSrc === 'booking') {
        $cc = (string)($_GET['cc'] ?? '');
        $pg = (string)($_GET['pagename'] ?? '');
        $live = hotelApiBookingHotel($cc, $pg, $checkin, 7, $guests, 1, (int)($_GET['hotel_id'] ?? 0));
        if (!isset($live['error'])) $live['source'] = 'booking';
    } else {
        $live = hotelApiFind($liveSrc, $liveCity, $liveExtId, ['checkin' => $checkin, 'checkout' => $checkout, 'guests' => $guests]);
    }

    if (is_array($live) && empty($live['error'])) {
        $pageTitle = (string)($live['name'] ?? 'Hotel');
        $metaDesc = mb_substr(trim(strip_tags((string)($live['address'] ?? $live['desc'] ?? ''))), 0, 160);
        $isBooking = ($liveSrc === 'booking');
        $heroImgs = $isBooking ? ($live['images'] ?? []) : array_values(array_filter([$live['image'] ?? null]));
        $hero = $heroImgs[0] ?? ($hotel['cover_image'] ?? 'https://images.unsplash.com/photo-1566073771259-6a8506099945?auto=format&fit=crop&w=1600&q=80');
        $star = (int)($live['star'] ?? 0);
        $priceText = isset($live['price']) && $live['price'] ? formatCurrency((float)$live['price'], getActiveCurrency(), $live['currency'] ?? 'IDR') : '';
        $lat = !empty($live['lat']) ? (float)$live['lat'] : null;
        $lng = !empty($live['lng']) ? (float)$live['lng'] : null;
        $srcLabel = ['oyorooms' => 'OYO', 'nusatrip' => 'NusaTrip', 'booking' => 'Booking.com'][$live['source'] ?? ''] ?? (string)($live['source'] ?? '');
        $isNusatrip = (($live['source'] ?? $liveSrc) === 'nusatrip') && $liveExtId !== '' && nusaModuleEnabled();
        $nusaRooms = [];
        $nusaDetail = null;
        if ($isNusatrip) {
            $nusaDetail = nusaHotelDetail($liveExtId)['data'] ?? null;
            $nusaRooms = nusaHotelRates($liveExtId, $checkin, $checkout, max(1, $guests))['data']['rooms'] ?? [];
            if (is_array($nusaDetail)) {
                if (!empty($nusaDetail['description'])) $live['desc'] = $nusaDetail['description'];
                if (!empty($nusaDetail['address'])) $live['address'] = $nusaDetail['address'];
                if (!empty($nusaDetail['hotelFacilities'])) $live['facility_names'] = array_column($nusaDetail['hotelFacilities'], 'name');
            }
        }
        require_once 'includes/components/breadcrumb.php';
        require_once 'includes/header-shared.php';
        ?>
        <section class="py-4 bg-light">
            <div class="container">
                <?php renderBreadcrumb([
                    ['label' => t('Hotel'), 'url' => 'hotels.php'],
                    ['label' => $liveCity !== '' ? $liveCity : t('Hasil'), 'url' => 'hotels.php?city=' . urlencode($liveCity)],
                    ['label' => $pageTitle, 'url' => null],
                ]); ?>
                <div class="row g-3">
                    <div class="col-lg-8">
                        <div class="card border-0 shadow-sm overflow-hidden mb-3">
                            <img src="<?= e($hero) ?>" class="w-100" style="height: 340px; object-fit: cover;" alt="<?= e($pageTitle) ?>"
                                 onerror="this.onerror=null;this.src='https://images.unsplash.com/photo-1566073771259-6a8506099945?auto=format&fit=crop&w=1600&q=80'">
                            <?php if (count($heroImgs) > 1): ?>
                            <div class="d-flex gap-1 p-2 overflow-auto">
                                <?php foreach (array_slice($heroImgs, 1, 5) as $im): ?>
                                    <img src="<?= e($im) ?>" style="height:64px;width:88px;object-fit:cover;border-radius:6px;" loading="lazy" onerror="this.style.display='none'">
                                <?php endforeach; ?>
                            </div>
                            <?php endif; ?>
                        </div>
                        <div class="card border-0 shadow-sm mb-3">
                            <div class="card-body p-3">
                                <div class="d-flex justify-content-between align-items-start">
                                    <div>
                                        <h4 class="fw-bold mb-1"><?= e($pageTitle) ?></h4>
                                        <?php if ($star > 0): ?><div class="text-warning mb-1"><?= str_repeat('★', $star) ?><?= str_repeat('☆', max(0, 5 - $star)) ?></div><?php endif; ?>
                                        <?php if (!empty($live['address'])): ?>
                                            <small class="text-muted d-block"><i class="bi bi-geo-alt"></i> <?= e($live['address']) ?></small>
                                        <?php endif; ?>
                                        <?php if ($isBooking && !empty($live['score'])): ?>
                                            <span class="badge bg-primary mt-2"><?= e((string)$live['score']) ?> / 10 · <?= (int)($live['reviews_count'] ?? 0) ?> <?= t('review') ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <span class="badge bg-dark" style="font-size:11px;"><?= t('Data live') ?><?= $srcLabel ? ' · ' . e($srcLabel) : '' ?></span>
                                </div>
                                <?php if (!empty($live['desc'])): ?>
                                    <p class="text-muted small mt-3 mb-0"><?= nl2br(e((string)$live['desc'])) ?></p>
                                <?php endif; ?>
                                <?php if ($isBooking && !empty($live['facility_icons'])): ?>
                                    <div class="mt-3">
                                        <?php foreach (array_slice($live['facility_icons'], 0, 12) as $fc): ?>
                                            <span class="badge bg-light text-dark border mb-1" style="font-size:10px;"><?= e((string)$fc) ?></span>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                                <?php if (!empty($live['facility_names'])): ?>
                                    <div class="mt-3">
                                        <?php foreach (array_slice($live['facility_names'], 0, 12) as $fc): ?>
                                            <span class="badge bg-light text-dark border mb-1" style="font-size:10px;"><?= e((string)$fc) ?></span>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                        <?php if ($isNusatrip && !empty($nusaRooms)): ?>
                        <div class="card border-0 shadow-sm mb-3">
                            <div class="card-body p-3">
                                <h6 class="fw-semibold mb-2"><i class="bi bi-door-open me-1"></i><?= t('Pilih Kamar') ?> <span class="badge bg-dark" style="font-size:10px">NusaTrip</span></h6>
                                <?php foreach (array_slice($nusaRooms, 0, 10) as $ri => $rm): ?>
                                    <?php $rt = (float)($rm['display_average_rate'] ?? $rm['average_rate'] ?? 0); $avail = (int)($rm['available_count'] ?? $rm['available_room'] ?? 0); ?>
                                    <div class="d-flex justify-content-between align-items-center border-bottom py-2">
                                        <div>
                                            <div class="fw-semibold" style="font-size:14px"><?= e((string)($rm['room_category'] ?? 'Kamar')) ?></div>
                                            <small class="text-muted"><?= e((string)($rm['board_type'] ?? '')) ?><?php if ($avail > 0): ?> · <?= t('Sisa') ?> <?= $avail ?><?php endif; ?></small>
                                        </div>
                                        <div class="text-end">
                                            <div class="fw-bold text-primary"><?= $rt > 0 ? formatCurrencySpan($rt, 'IDR') : '-' ?></div>
                                            <a href="nusatrip-book.php?<?= e(http_build_query(['hotel_id' => $liveExtId, 'checkin' => $checkin, 'checkout' => $checkout, 'guests' => $guests, 'city' => $liveCity, 'hotel_name' => $pageTitle, 'room_combo' => (string)($rm['room_category'] ?? '') . '|' . (string)($rm['board_type'] ?? '') . '|' . (string)($rm['display_average_rate'] ?? $rm['average_rate'] ?? ''), 'room_idx' => $ri])) ?>" class="btn btn-sm btn-primary rounded-pill mt-1"><?= t('Pesan') ?></a>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <?php endif; ?>
                        <?php if ($isBooking && !empty($live['prices'])): ?>
                        <div class="card border-0 shadow-sm mb-3">
                            <div class="card-body p-3">
                                <h6 class="fw-semibold mb-2"><i class="bi bi-calendar3 me-1"></i><?= t('Kalender harga') ?></h6>
                                <?php foreach (array_slice($live['prices'], 0, 14) as $d): ?>
                                    <div class="d-flex justify-content-between border-bottom py-1">
                                        <span><?= e((string)($d['checkin'] ?? '')) ?> <?= !empty($d['available']) ? '✅' : '❌' ?></span>
                                        <b><?= e((string)($d['avgPriceFormatted'] ?? '-')) ?></b>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <?php endif; ?>
                        <?php if ($lat !== null && $lng !== null): ?>
                        <div class="card border-0 shadow-sm mb-3">
                            <div class="card-body p-3">
                                <h6 class="fw-semibold mb-2"><i class="bi bi-geo-alt me-1"></i><?= t('Lokasi') ?></h6>
                                <?php
                                require_once 'includes/components/map-leaflet.php';
                                renderMap('liveHotelMap', [['lat' => $lat, 'lng' => $lng, 'label' => $pageTitle, 'price' => $priceText, 'link' => null]], $lat, $lng, 14);
                                ?>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                    <div class="col-lg-4">
                        <div class="card border-0 shadow-sm sticky-lg-top" style="top: 80px;">
                            <div class="card-body p-3">
                                <h5 class="fw-bold text-primary mb-1"><?= $priceText !== '' ? $priceText : '-' ?></h5>
                                <small class="text-muted d-block mb-3"><?= t('/malam · harga live dari') ?> <?= e($srcLabel) ?></small>
                                <?php if ($isNusatrip && !empty($nusaRooms)): ?>
                                    <?php $cheapIdx = 0; $cheapRate = PHP_INT_MAX; foreach ($nusaRooms as $ri => $rm) { $rt = (float)($rm['display_average_rate'] ?? $rm['average_rate'] ?? PHP_INT_MAX); if ($rt < $cheapRate) { $cheapRate = $rt; $cheapIdx = $ri; } } ?>
                                    <a href="nusatrip-book.php?<?= e(http_build_query(['hotel_id' => $liveExtId, 'checkin' => $checkin, 'checkout' => $checkout, 'guests' => $guests, 'city' => $liveCity, 'hotel_name' => $pageTitle, 'room_combo' => (string)($nusaRooms[$cheapIdx]['room_category'] ?? '') . '|' . (string)($nusaRooms[$cheapIdx]['board_type'] ?? '') . '|' . (string)($nusaRooms[$cheapIdx]['display_average_rate'] ?? $nusaRooms[$cheapIdx]['average_rate'] ?? ''), 'room_idx' => $cheapIdx])) ?>" class="btn btn-primary rounded-pill w-100 mb-2"><?= t('Pesan Sekarang') ?></a>
                                    <small class="text-muted d-block mb-2"><?= count($nusaRooms) ?> <?= t('tipe kamar tersedia') ?> · <?= e($checkin) ?> → <?= e($checkout) ?></small>
                                <?php elseif (!empty($live['url'])): ?>
                                    <a href="<?= e($live['url']) ?>" target="_blank" rel="noopener nofollow" class="btn btn-primary rounded-pill w-100 mb-2"><?= t('Pesan di') ?> <?= e($srcLabel) ?></a>
                                <?php elseif ($isBooking && !empty($live['booking_url'])): ?>
                                    <a href="<?= e($live['booking_url']) ?>" target="_blank" rel="noopener nofollow" class="btn btn-primary rounded-pill w-100 mb-2"><?= t('Pesan di') ?> Booking.com</a>
                                <?php endif; ?>
                                <a href="hotels.php?city=<?= urlencode($liveCity) ?>" class="btn btn-outline-secondary rounded-pill w-100"><?= t('Kembali ke hasil') ?></a>
                                <p class="text-muted small mt-3 mb-0"><?= t('Harga & ketersediaan dapat berubah. Pembelian dilakukan di penyedia.') ?></p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>
        <?php
        require_once 'includes/footer-shared.php';
        exit;
    }

    // Live gagal → kembali ke daftar dengan pesan.
    header('Location: hotels.php?city=' . urlencode($liveCity) . '&live_error=1');
    exit;
}

$slug = $_GET['slug'] ?? '';
$stmt = db()->prepare("SELECT * FROM hotels WHERE slug = ? AND is_active = 1");
$stmt->execute([$slug]);
$hotel = $stmt->fetch();
if (!$hotel) { header('Location: hotels.php'); exit; }

$pageTitle = tContent($hotel, 'name');
$checkin = $_GET['checkin'] ?? date('Y-m-d');
$checkout = $_GET['checkout'] ?? date('Y-m-d', strtotime('+2 days'));
$guests = (int)($_GET['guests'] ?? 2);

$bookingSuccess = '';
$bookingError = '';
$prefillName = (string)(getUser()['name'] ?? '');
$prefillPhone = (string)(getUser()['phone'] ?? '');
$prefillEmail = (string)(getUser()['email'] ?? '');
$prefillRoomId = 0;
$prefillRooms = 1;
$prefillPromo = '';
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    if (!empty($_SESSION['hotel_form_prefill']['name'])) {
        $f = $_SESSION['hotel_form_prefill'];
        $prefillName = (string)$f['name'];
        $prefillPhone = (string)$f['phone'];
        $prefillEmail = (string)$f['email'];
        $prefillRoomId = (int)$f['room_id'];
        $prefillRooms = max(1, (int)$f['rooms']);
        $prefillPromo = (string)$f['promo_code'];
        $guests = max(1, (int)$f['guests']);
        unset($_SESSION['hotel_form_prefill']);
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ci = $_POST['checkin'] ?? $checkin;
    $co = $_POST['checkout'] ?? $checkout;
    $rooms = (int)($_POST['rooms'] ?? 1);
    $g = (int)($_POST['guests'] ?? $guests);
    $name = trim($_POST['name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $roomId = (int)($_POST['room_id'] ?? 0);
    if ($roomId <= 0) $roomId = (int)($_POST['room_id_select'] ?? 0);
    $room = null;
    if ($roomId > 0) {
        $roomStmt = db()->prepare("SELECT * FROM hotel_rooms WHERE id = ? AND hotel_id = ? AND is_active = 1");
        $roomStmt->execute([$roomId, $hotel['id']]);
        $room = $roomStmt->fetch();
    }
    $tokenValid = isset($_SESSION['hotel_booking_token'], $_POST['booking_token'])
        && is_string($_POST['booking_token'])
        && hash_equals($_SESSION['hotel_booking_token'], $_POST['booking_token']);

    // Telepon Indonesia: 08xx / +62 8xx / 62 8xx → normalisasi 628xx (E.164 lokal).
    $phoneClean = preg_replace('/[\s\-().]/', '', $phone);
    $phoneCharsOk = preg_match('/^\+?[0-9]+$/', $phoneClean) === 1;
    $phoneDigits = preg_replace('/\D/', '', $phoneClean);
    if (str_starts_with($phoneDigits, '0')) {
        $phoneDigits = '62' . substr($phoneDigits, 1);
    } elseif (str_starts_with($phoneDigits, '8')) {
        $phoneDigits = '62' . $phoneDigits;
    }
    $phoneOk = $phoneCharsOk && preg_match('/^628[0-9]{8,11}$/', $phoneDigits) === 1;
    if ($phoneOk) $phone = '+' . $phoneDigits;

    $nameOk = mb_strlen($name) >= 3
        && !preg_match('/[0-9]/', $name)
        && preg_match('/^\p{L}[\p{L}\s.\'\-]*$/u', $name) === 1;

    if ($ci && $co && strtotime($co) <= strtotime($ci)) {
        $bookingError = t('Tanggal checkout harus setelah check-in.');
    } elseif ($ci && strtotime($ci) < strtotime(date('Y-m-d'))) {
        $bookingError = t('Tanggal check-in tidak boleh di masa lalu.');
    } elseif (!$nameOk) {
        $bookingError = t('Nama minimal 3 huruf, tanpa angka.');
    } elseif (!$phoneOk) {
        $bookingError = t('No. telepon tidak valid (contoh 0812xxxx atau +62812xxxx).');
    } elseif ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $bookingError = t('Email wajib diisi dengan format valid.');
    } elseif ($rooms < 1 || $rooms > 5 || $g < 1 || $g > 10) {
        $bookingError = t('Jumlah kamar atau tamu tidak valid.');
    } elseif (empty($_POST['agree_terms'])) {
        $bookingError = t('Centang persetujuan syarat & kebijakan sebelum memesan.');
    } elseif ($ci && $co && $name && $phone && $roomId <= 0) {
        $bookingError = t('Pilih tipe kamar terlebih dahulu.');
    } elseif ($ci && $co && $name && $phone && $room && $g > (int)$room['max_guest'] * max(1, $rooms)) {
        $bookingError = t('Jumlah tamu melebihi kapasitas kamar.');
    } elseif (!$tokenValid) {
        $bookingError = t('Form sudah dikirim. Muat ulang halaman lalu coba lagi.');
    } elseif ($ci && $co && $name && $phone) {
        unset($_SESSION['hotel_booking_token']);
        // Hanya booking aktif yang menempati stok kamar (batal/selesai tidak).
        $overlapStmt = db()->prepare("SELECT COALESCE(SUM(rooms),0) FROM hotel_bookings WHERE hotel_id = ? AND room_id = ? AND status IN ('pending','confirmed','paid') AND ? < checkout AND checkin < ?");
        $overlapStmt->execute([$hotel['id'], $room ? (int)$room['id'] : 0, $ci, $co]);
        $bookedRooms = (int)$overlapStmt->fetchColumn();
        $stockLeft = $room ? max(0, (int)$room['stock'] - $bookedRooms) : 0;
        if ($room && $rooms > $stockLeft) {
            $bookingError = t('Kamar tidak tersedia untuk tanggal itu (sisa') . ' ' . $stockLeft . t('). Pilih tanggal atau kamar lain.');
        } else {
            $nights = max(1, (strtotime($co) - strtotime($ci)) / 86400);
            $nightly = [];
            $cur = strtotime($ci);
            while ($cur < strtotime($co)) {
                $d = date('Y-m-d', $cur);
                $nightly[] = $room ? (float)$room['rate'] : (float)getPriceForDate('hotel', $hotel['id'], $d, $hotel['price_per_night']);
                $cur = strtotime('+1 day', $cur);
            }
            $total = array_sum($nightly) * $rooms;
            // Promo: divalidasi dari server dengan basis TOTAL transaksi (bukan per malam)
            $promoCode = strtoupper(trim((string)($_POST['promo_code'] ?? '')));
            $discount = 0.0;
            if ($promoCode !== '') {
                $promo = validatePromoCode($promoCode, $total);
                if ($promo) {
                    $discount = (float)$promo['discount'];
                    $total = max(0, $total - $discount);
                }
            }
            $walletDeduct = 0;
            if (!empty($_SESSION['user_id']) && !empty($_POST['use_wallet'])) {
                require_once 'includes/wallet.php';
                $balance = getWalletBalance($_SESSION['user_id']);
                if ($balance > 0) {
                    $walletDeduct = min($balance, $total);
                    $total -= $walletDeduct;
                }
            }
            $subtotalBeforePromo = $total + $discount;
            $insert = db()->prepare("INSERT INTO hotel_bookings (hotel_id, room_id, user_id, checkin, checkout, rooms, guests, name, phone, email, total_price, booking_code, promo_code, discount_amount, subtotal) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            $insert->execute([$hotel['id'], $room['id'] ?? null, $_SESSION['user_id'] ?? null, $ci, $co, $rooms, $g, $name, $phone, $email ?: null, $total, null, $promoCode !== '' ? $promoCode : null, $discount, $subtotalBeforePromo]);
            $bookingId = (int)db()->lastInsertId();
            db()->prepare("UPDATE hotel_bookings SET booking_code = ? WHERE id = ?")->execute(['HTB-' . $bookingId, $bookingId]);
            if (!empty($_SESSION['user_id'])) {
                require_once 'includes/notifications.php';
                $hbDetail = $ci . ' → ' . $co . ' • ' . $rooms . ' ' . t('Kamar');
                notifyBookingCreated((int)$_SESSION['user_id'], t('Hotel'), tContent($hotel, 'name'), $hbDetail, 'HTB-' . $bookingId, 'booking-success.php?code=HTB-' . $bookingId . '&btype=hotel');
            }
            if ($walletDeduct > 0 && !empty($_SESSION['user_id'])) {
                require_once 'includes/wallet.php';
                spendWallet($_SESSION['user_id'], $walletDeduct, 'hotel_booking', $bookingId);
            }
            // PRG: hindari re-submit saat refresh — simpan pesan lalu redirect ke GET.
            $_SESSION['hotel_booking_flash'] = t('Booking diterima (menunggu pembayaran). Kode:') . ' HTB-' . $bookingId . ' — ' . t('Total:') . ' ' . formatRupiah($total) . ($discount > 0 ? ' (' . t('Diskon:') . ' ' . formatRupiah($discount) . ')' : '') . '. ' . t('Selesaikan pembayaran untuk mengonfirmasi.');

            // Save passenger profile if checkbox checked
            if (!empty($_SESSION['user_id']) && !empty($_POST['save_passenger'])) {
                $hasProfile = db()->prepare("SELECT COUNT(*) FROM passenger_profiles WHERE user_id = ? AND full_name = ?");
                $hasProfile->execute([(int)$_SESSION['user_id'], $name]);
                if ((int)$hasProfile->fetchColumn() === 0) {
                    db()->prepare("INSERT INTO passenger_profiles (user_id, full_name, phone, is_default) VALUES (?, ?, ?, 0)")
                        ->execute([(int)$_SESSION['user_id'], $name, $phone ?: null]);
                }
            }

            header('Location: hotel-detail.php?' . http_build_query([
                'slug' => $hotel['slug'],
                'checkin' => $ci,
                'checkout' => $co,
                'booking' => 'success',
            ]));
            exit;
        }
    }
}

// PRG: tampilkan pesan sukses sekali dari session setelah redirect.
if (($_GET['booking'] ?? '') === 'success' && !empty($_SESSION['hotel_booking_flash'])) {
    $bookingSuccess = $_SESSION['hotel_booking_flash'];
    unset($_SESSION['hotel_booking_flash']);
}

// Token sekali pakai: cegah dobel submit walau dua request datang bersamaan.
if (empty($_SESSION['hotel_booking_token'])) {
    $_SESSION['hotel_booking_token'] = bin2hex(random_bytes(16));
}

// Similar hotels
$similar = db()->prepare("SELECT * FROM hotels WHERE city = ? AND id != ? AND is_active = 1 LIMIT 3");
$similar->execute([$hotel['city'], $hotel['id']]);
$similar = $similar->fetchAll();

$nights = max(1, (strtotime($checkout) - strtotime($checkin)) / 86400);
$nightlyPrices = [];
$cur = strtotime($checkin);
while ($cur < strtotime($checkout)) {
    $d = date('Y-m-d', $cur);
    $nightlyPrices[$d] = (float)getPriceForDate('hotel', $hotel['id'], $d, $hotel['price_per_night']);
    $cur = strtotime('+1 day', $cur);
}
$totalPrice = array_sum($nightlyPrices);
$hotelRooms = db()->prepare("SELECT * FROM hotel_rooms WHERE hotel_id = ? AND is_active = 1 ORDER BY rate ASC");
$hotelRooms->execute([$hotel['id']]);
$hotelRooms = $hotelRooms->fetchAll();
$hotelCalendar = [];
foreach (db()->query("SELECT date, price FROM price_calendar WHERE item_type = 'hotel' AND item_id = " . (int)$hotel['id'] . " AND date >= CURDATE() AND date <= CURDATE() + INTERVAL 90 DAY ORDER BY date")->fetchAll() as $pcRow) {
    $hotelCalendar[] = ['date' => $pcRow['date'], 'price' => (float)$pcRow['price']];
}

require_once 'includes/components/breadcrumb.php';
// SEO
$metaDesc = mb_substr(trim(strip_tags((string)tContent($hotel, 'description'))), 0, 160);
$jsonLd = seoHotel($hotel);
// SEO
$metaDesc = mb_substr(trim(strip_tags((string)tContent($hotel, 'description'))), 0, 160);
$jsonLd = seoHotel($hotel);
require_once 'includes/header-shared.php';
?>
<section class="py-4 bg-light">
    <div class="container">
        <?php renderBreadcrumb([
            ['label' => t('Hotel'), 'url' => 'hotels.php'],
            ['label' => $hotel['city'], 'url' => 'hotels.php?city=' . urlencode($hotel['city'])],
            ['label' => tContent($hotel, 'name'), 'url' => null],
        ]); ?>

        <div class="row">
            <!-- Gallery Grid -->
            <div class="col-12 mb-3">
                <div class="row g-2">
                    <div class="col-md-8">
                        <a href="<?= e($hotel['cover_image'] ?: 'https://images.unsplash.com/photo-1566073771259-6a8506099945?auto=format&fit=crop&w=1600&q=80') ?>" class="glightbox" data-glightbox="type: image" data-gallery="hotel-gallery" data-title="<?= e(tContent($hotel, 'name')) ?>">
                            <img src="<?= e($hotel['cover_image'] ?: 'https://images.unsplash.com/photo-1566073771259-6a8506099945?auto=format&fit=crop&w=1600&q=80') ?>" class="w-100 rounded-4 shadow-sm lazy-image" style="height: 350px; object-fit: cover;" alt="<?= e(tContent($hotel, 'name')) ?>" loading="lazy">
                        </a>
                    </div>
                    <div class="col-md-4">
                        <div class="row g-2">
                            <?php
                            $coverH = (string)($hotel['cover_image'] ?? '');
                            if ($coverH === '') $coverH = getDestinasiImage((string)$hotel['city']);
                            $galleryExtra = [$coverH];
                            $galleryPool = [
                                'https://images.unsplash.com/photo-1542314831-068cd1dbfeeb?auto=format&fit=crop&w=800&q=80',
                                'https://images.unsplash.com/photo-1571896349842-33c89424de2d?auto=format&fit=crop&w=800&q=80',
                                'https://images.unsplash.com/photo-1520250497591-112f2f40a3f4?auto=format&fit=crop&w=800&q=80',
                                'https://images.unsplash.com/photo-1551882547-ff40c63fe5fa?auto=format&fit=crop&w=800&q=80',
                                'https://images.unsplash.com/photo-1445019980597-93fa8acb246c?auto=format&fit=crop&w=800&q=80',
                                'https://images.unsplash.com/photo-1571003123894-1f0594d2b5d9?auto=format&fit=crop&w=800&q=80',
                            ];
                            $seed = (int)$hotel['id'];
                            $sideImgs = [$coverH];
                            for ($gi = 0; $gi < 2; $gi++) {
                                $cand = $galleryPool[($seed + $gi) % count($galleryPool)];
                                if ($cand !== $coverH && !in_array($cand, $sideImgs, true)) $sideImgs[] = $cand;
                            }
                            foreach ($sideImgs as $gImg):
                            ?>
                            <div class="col-6 col-md-12">
                                <a href="<?= e($gImg) ?>" class="glightbox" data-glightbox="type: image" data-gallery="hotel-gallery" data-title="<?= e(tContent($hotel, 'name')) ?>">
                                    <img src="<?= e($gImg) ?>" class="w-100 rounded-3 shadow-sm lazy-image" style="height: 170px; object-fit: cover;" alt="<?= e(tContent($hotel, 'name')) ?>" loading="lazy">
                                </a>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Info -->
            <div class="col-lg-8">
                <div class="card border-0 shadow-sm mb-3">
                    <div class="card-body p-4">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <h1 class="h4 fw-bold mb-1"><?= e(tContent($hotel, 'name')) ?></h1>
                                <div class="d-flex gap-3 align-items-center">
                                    <span class="text-warning"><?= str_repeat('★', $hotel['star_rating']) ?><?= str_repeat('☆', 5 - $hotel['star_rating']) ?></span>
                                    <small class="text-muted"><i class="bi bi-geo-alt"></i> <?= e($hotel['city']) ?></small>
                                </div>
                            </div>
                        </div>
                        <hr>
                        <h6 class="fw-semibold"><?= t('Fasilitas Hotel') ?></h6>
                        <div class="row g-2 mb-3">
                            <?php 
                            $fasilitas = [t('WiFi Gratis'),t('Kolam Renang'),t('AC'),t('Restoran'),t('Parkir'),t('Gym'),t('Spa'),t('Layanan Kamar'),t('Sarapan'),t('Bandara')];
                            foreach ($fasilitas as $f): ?>
                            <div class="col-6 col-md-4 col-lg-3">
                                <div class="d-flex align-items-center gap-1">
                                    <i class="bi bi-check-circle-fill text-success" style="font-size: 12px;"></i>
                                    <small><?= $f ?></small>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <p class="text-muted small"><?= nl2br(e(tContent($hotel, 'description'))) ?></p>
                    </div>
                </div>

                <!-- Room Types -->
                <div class="card border-0 shadow-sm mb-3">
                    <div class="card-body p-4">
                        <h6 class="fw-semibold mb-3"><i class="bi bi-door-open me-2"></i><?= t('Pilih Tipe Kamar') ?></h6>
                        <?php if (count($hotelRooms) > 0): ?>
                        <div class="table-responsive">
                            <table class="table align-middle mb-0" data-testid="room-types-table">
                                <thead><tr class="small text-muted">
                                    <th><?= t('Tipe Kamar') ?></th>
                                    <th><?= t('Tipe Kasur') ?></th>
                                    <th><?= t('Kapasitas') ?></th>
                                    <th><?= t('Fasilitas') ?></th>
                                    <th class="text-end"><?= t('Harga/Malam') ?> <span data-currency-symbol>(<?= e(getCurrencySymbol(getActiveCurrency())) ?>)</span></th>
                                    <th></th>
                                </tr></thead>
                                <tbody>
                                <?php foreach ($hotelRooms as $hr): ?>
                                    <tr data-room-id="<?= $hr['id'] ?>" data-room-rate="<?= (float)$hr['rate'] ?>" data-room-stock="<?= (int)$hr['stock'] ?>" data-room-breakfast="<?= (int)$hr['breakfast'] ?>" data-room-refundable="<?= (int)$hr['refundable'] ?>" data-room-max-guest="<?= (int)$hr['max_guest'] ?>">
                                        <td>
                                            <strong><?= e(match(true) { getCurrentLang() === 'zh' && !empty($hr['name_zh']) => $hr['name_zh'], getCurrentLang() === 'en' && !empty($hr['name_en']) => $hr['name_en'], default => $hr['name'] }) ?></strong>
                                            <?php if ($hr['stock'] <= 2): ?><span class="badge bg-warning text-dark ms-1"><?= str_replace(':n', (string)$hr['stock'], t('Sisa :n')) ?></span><?php endif; ?>
                                        </td>
                                        <td class="small"><?= t(ucfirst($hr['bed_type'])) ?></td>
                                        <td class="small"><?= (int)$hr['max_guest'] ?> <?= t('Tamu') ?></td>
                                        <td class="small">
                                            <?php if ($hr['breakfast']): ?><span class="badge bg-success-subtle text-success me-1"><?= t('Sarapan') ?></span><?php endif; ?>
                                            <?php if ($hr['refundable']): ?><span class="badge bg-primary-subtle text-primary"><?= t('Bisa refund') ?></span><?php else: ?><span class="badge bg-secondary-subtle text-secondary"><?= t('Tidak bisa refund') ?></span><?php endif; ?>
                                        </td>
                                        <td class="text-end fw-bold text-primary"><?= formatCurrencySpan($hr['rate'], 'IDR') ?></td>
                                        <td class="text-end">
                                            <button type="button" class="btn btn-sm btn-outline-primary room-select-btn" data-room="<?= $hr['id'] ?>" <?= $hr['stock'] < 1 ? 'disabled' : '' ?>>
                                                <?= $hr['stock'] < 1 ? t('Habis') : t('Pilih') ?>
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php else: ?>
                            <div class="text-muted small"><?= t('Belum ada tipe kamar') ?></div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Map -->
                <div class="card border-0 shadow-sm mb-3">
                    <div class="card-body p-4">
                        <h6 class="fw-semibold mb-3"><i class="bi bi-geo-alt me-2"></i><?= t('Lokasi') ?></h6>
                        <div class="rounded-3 overflow-hidden border" data-testid="hotel-map">
                        <?php if ($hotel['lat'] !== null && $hotel['lng'] !== null): ?>
                            <?php
                            require_once 'includes/components/map-leaflet.php';
                            renderMap('hotelMap', [
                                ['lat' => (float)$hotel['lat'], 'lng' => (float)$hotel['lng'], 'label' => tContent($hotel, 'name'), 'price' => formatCurrency((float)(db()->query("SELECT rate FROM hotel_rooms WHERE hotel_id = " . (int)$hotel['id'] . " AND is_active = 1 AND stock >= 1 ORDER BY rate ASC LIMIT 1")->fetchColumn() ?: $hotel['price_per_night']), getActiveCurrency(), 'IDR'), 'link' => null],
                            ], (float)$hotel['lat'], (float)$hotel['lng'], 14);
                            ?>
                        <?php else: ?>
                            <!-- Fallback static map (tanpa koordinat) -->
                            <iframe width="100%" height="250" frameborder="0" style="border:0;" data-testid="static-map-fallback"
                                src="https://www.google.com/maps/embed/v1/place?key=AIzaSyBFw0Qbyq9zTFTd-tUY6dZWTgaQzuU17R8&q=<?= urlencode($hotel['name'] . ' ' . $hotel['city']) ?>&zoom=14"
                                allowfullscreen loading="lazy">
                            </iframe>
                        <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Similar Hotels -->
                <?php if (count($similar) > 0): ?>
                <h5 class="fw-bold mb-3"><?= str_replace(':city', e($hotel['city']), t('Hotel Lain di :city')) ?></h5>
                <div class="row g-3 mb-4">
                    <?php foreach ($similar as $s): ?>
                    <div class="col-md-4">
                        <a href="hotel-detail.php?slug=<?= e($s['slug']) ?>" class="text-decoration-none">
                            <div class="card border-0 shadow-sm h-100">
                                <img src="<?= e($s['cover_image'] ?: 'https://images.unsplash.com/photo-1566073771259-6a8506099945?auto=format&fit=crop&w=800&q=80') ?>" class="card-img-top" style="height: 140px; object-fit: cover;" alt="" loading="lazy">
                                <div class="card-body p-2">
                                    <h6 class="fw-semibold small mb-0 text-dark"><?= e($s['name']) ?></h6>
                                    <span class="text-warning" style="font-size: 11px;"><?= str_repeat('★', $s['star_rating']) ?></span>
                                    <div class="fw-bold text-primary small mt-1"><?= formatCurrencySpan($s['price_per_night'], 'IDR') ?><small class="fw-normal text-muted">/<?= t('malam') ?></small></div>
                                </div>
                            </div>
                        </a>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

            <!-- Hotel Reviews -->
            <?php if (isset($_GET['review']) && $_GET['review'] === 'success'): ?>
                <div class="alert alert-success py-2" data-testid="review-success"><?= t('Ulasan berhasil dikirim, terima kasih!') ?></div>
            <?php endif; ?>
            <h5 class="fw-bold mt-4 mb-3"><i class="bi bi-chat-square-text me-2"></i><?= t('Ulasan') ?></h5>
            <?php
                $hotelReviews = [];
                try {
                    $hrStmt = db()->prepare("SELECT r.*, u.name AS user_name FROM reviews r LEFT JOIN users u ON r.user_id = u.id WHERE r.hotel_id = ? AND r.lang = ? ORDER BY r.created_at DESC");
                    $hrStmt->execute([(int)$hotel['id'], getCurrentLang()]);
                    $hotelReviews = $hrStmt->fetchAll();
                } catch (Throwable $e) {}
            ?>
            <?php if (count($hotelReviews) > 0): ?>
                <?php
                $hSubAvg = [];
                try {
                    $hsStmt = db()->prepare("SELECT aspect, AVG(rating) AS avg_r, COUNT(*) AS cnt FROM review_subratings sr JOIN reviews r ON sr.review_id = r.id WHERE r.hotel_id = ? GROUP BY aspect ORDER BY FIELD(aspect, 'cleanliness','location','staff','value','facilities','comfort')");
                    $hsStmt->execute([(int)$hotel['id']]);
                    $hSubAvg = $hsStmt->fetchAll();
                } catch (Throwable $e) {}
                $hSubLabels = ['cleanliness' => 'Kebersihan', 'location' => 'Lokasi', 'staff' => 'Staff', 'value' => 'Nilai', 'facilities' => 'Fasilitas', 'comfort' => 'Kenyamanan'];
                ?>
                <?php if (count($hSubAvg) > 0): ?>
                <div class="mb-3">
                    <small class="fw-semibold text-muted d-block mb-2"><?= t('Rating per Aspek') ?></small>
                    <?php foreach ($hSubAvg as $hsa): ?>
                    <div class="d-flex align-items-center gap-2 mb-1">
                        <small class="text-muted" style="width:80px;"><?= t($hSubLabels[$hsa['aspect']] ?? $hsa['aspect']) ?></small>
                        <div class="progress flex-grow-1" style="height:6px;"><div class="progress-bar bg-warning" style="width:<?= (int)($hsa['avg_r'] / 5 * 100) ?>%"></div></div>
                        <small class="text-muted" style="width:30px;"><?= number_format((float)$hsa['avg_r'], 1) ?></small>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
                <div class="row g-3 mb-4">
                <?php foreach ($hotelReviews as $hr): ?>
                    <div class="col-md-6">
                        <div class="card border-0 shadow-sm h-100">
                            <div class="card-body p-3">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <span class="fw-semibold small"><?= e($hr['user_name'] ?? t('Tamu')) ?></span>
                                    <span class="text-warning small"><?= renderStars($hr['rating']) ?></span>
                                </div>
                                <p class="small text-muted mb-2"><?= nl2br(e($hr['comment'])) ?></p>
                                <small class="text-muted" style="font-size: 10px;"><?= formatDate($hr['created_at']) ?></small>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="text-muted small mb-4"><?= t('Belum ada ulasan untuk hotel ini.') ?></p>
            <?php endif; ?>

            <!-- Hotel Review Form -->
            <?php if (isLoggedIn()): ?>
                <div class="card border-0 shadow-sm mb-4 bg-light">
                    <div class="card-body p-3">
                        <h6 class="fw-semibold mb-2"><?= t('Tulis Ulasan') ?></h6>
                        <form method="POST" action="hotel-review-submit.php" enctype="multipart/form-data" data-submit-once>
                            <input type="hidden" name="hotel_id" value="<?= $hotel['id'] ?>">
                            <input type="hidden" name="slug" value="<?= e($hotel['slug']) ?>">
                            <div class="mb-2">
                                <label class="form-label small fw-semibold"><?= t('Rating per Aspek') ?></label>
                                <?php $hAspects = ['cleanliness' => 'Kebersihan', 'location' => 'Lokasi', 'staff' => 'Staff', 'value' => 'Nilai', 'facilities' => 'Fasilitas', 'comfort' => 'Kenyamanan']; ?>
                                <?php foreach ($hAspects as $akey => $alabel): ?>
                                <div class="d-flex align-items-center gap-2 mb-1 rating-aspects">
                                    <small class="text-muted" style="width:90px;"><?= t($alabel) ?></small>
                                    <?php for ($s = 1; $s <= 5; $s++): ?>
                                    <label class="text-warning" style="cursor:pointer;font-size:14px;">
                                        <input type="radio" name="subrating[<?= $akey ?>]" value="<?= $s ?>" class="d-none">
                                        <i class="bi bi-star"></i>
                                    </label>
                                    <?php endfor; ?>
                                </div>
                                <?php endforeach; ?>
                            </div>
                            <div class="mb-2">
                                <label class="form-label small"><?= t('Rating') ?></label>
                                <div class="rating-input">
                                    <?php for ($i = 5; $i >= 1; $i--): ?>
                                    <input type="radio" name="rating" value="<?= $i ?>" id="hstar<?= $i ?>" <?= $i === 5 ? 'required' : '' ?>>
                                    <label for="hstar<?= $i ?>" class="text-warning fs-5" style="cursor: pointer;"><i class="bi bi-star"></i></label>
                                    <?php endfor; ?>
                                </div>
                            </div>
                            <div class="mb-2">
                                <textarea name="comment" class="form-control form-control-sm" rows="3" placeholder="<?= t('Bagikan pengalaman Anda...') ?>" required></textarea>
                                <input type="file" name="review_photo[]" class="form-control form-control-sm mt-2" accept="image/*" multiple>
                                <select name="review_lang" class="form-select form-select-sm mt-2" aria-label="<?= t('Bahasa ulasan') ?>">
                                    <?php foreach (getSupportedLanguages() as $langCode => $langMeta): ?>
                                    <option value="<?= e($langCode) ?>" <?= getCurrentLang() === $langCode ? 'selected' : '' ?>><?= $langMeta['flag'] ?> <?= e($langMeta['label']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <button type="submit" class="btn btn-primary btn-sm"><?= t('Kirim Ulasan') ?></button>
                        </form>
                        <script>
                        document.querySelectorAll('.rating-input, .rating-aspects').forEach(function(group) {
                            group.querySelectorAll('input[type="radio"]').forEach(function(inp) {
                                inp.addEventListener('change', function() {
                                    var val = parseInt(inp.value, 10) || 0;
                                    group.querySelectorAll('input[type="radio"]').forEach(function(r2) {
                                        var sib = r2.nextElementSibling;
                                        var ic = sib ? (sib.tagName === 'I' ? sib : sib.querySelector('i')) : null;
                                        if (ic) ic.className = 'bi bi-star' + (parseInt(r2.value, 10) <= val ? '-fill' : '');
                                    });
                                });
                            });
                        });
                        </script>
                    </div>
                </div>
            <?php endif; ?>
            </div>

            <!-- Booking Sidebar -->
            <div class="col-lg-4">
                <div class="card border-0 shadow-sm sticky-top" style="top: 100px;">
                    <div class="card-body p-4">
                        <?php
                        $headRoomId = 0; $headRoomRate = 0.0;
                        foreach ($hotelRooms as $hr0) { if ((int)$hr0['stock'] >= 1 && ($headRoomRate <= 0 || (float)$hr0['rate'] < $headRoomRate)) { $headRoomRate = (float)$hr0['rate']; $headRoomId = (int)$hr0['id']; } }
                        if ($headRoomRate <= 0) $headRoomRate = (float)$hotel['price_per_night'];
                        if ($prefillRoomId > 0) { foreach ($hotelRooms as $hr0) { if ((int)$hr0['id'] === $prefillRoomId) { $headRoomId = $prefillRoomId; $headRoomRate = (float)$hr0['rate']; break; } } }
                        ?>
                        <h5 class="fw-bold text-primary mb-3"><span id="roomRateHeading"><?= formatCurrencySpan($headRoomRate, 'IDR') ?></span> <small class="fw-normal text-muted fs-6"><?= t('/malam') ?></small></h5>

                        <!-- Price Alert -->
                        <?php if (isLoggedIn()): ?>
                        <div class="mb-3">
                            <button type="button" class="btn btn-warning text-dark btn-sm w-100" data-bs-toggle="modal" data-bs-target="#priceAlertModalHotel">
                                <i class="bi bi-bell me-1"></i><?= t('Set Price Alert') ?>
                            </button>
                        </div>
                        <?php else: ?>
                        <div class="mb-3">
                            <a href="login.php?redirect=<?= urlencode('hotel-detail.php?slug=' . e($hotel['slug'])) ?>" class="btn btn-warning text-dark btn-sm w-100">
                                <i class="bi bi-bell me-1"></i><?= t('Masuk untuk Set Price Alert') ?>
                            </a>
                        </div>
                        <?php endif; ?>

                        <?php if ($bookingSuccess): ?>
                            <div class="alert alert-success py-2 small" data-testid="hotel-booking-success"><?= $bookingSuccess ?>
                                <div class="mt-1 d-flex gap-2 flex-wrap"><a class="btn btn-sm btn-primary rounded-pill" href="<?= BASE_URL ?>/track.php?code=<?= e(preg_match('/HTB-[0-9]+/', $bookingSuccess, $__m) ? $__m[0] : '') ?>"><?= t('Lacak Booking') ?></a><a class="btn btn-sm btn-outline-secondary rounded-pill" href="<?= BASE_URL ?>/hotels.php"><?= t('Pesan Hotel Lain') ?></a></div>
                            </div>
                        <?php endif; ?>
                        <?php if ($bookingError): ?>
                            <div class="alert alert-danger py-2 small"><?= $bookingError ?></div>
                        <?php endif; ?>

                        <?php if (!isLoggedIn()): ?>
                            <div class="alert alert-warning py-2 small mb-2"><i class="bi bi-info-circle me-1"></i><?= t('Anda dapat booking sebagai tamu.') ?></div>
                        <?php endif; ?>
                        <script>
                        (function(){
                            var KEY = 'hotelForm:' + window.location.pathname;
                            function snapshot() {
                                var d = {
                                    name: (document.getElementById('hotelBookingName')||{}).value || '',
                                    phone: (document.getElementById('hotelBookingPhone')||{}).value || '',
                                    email: (document.querySelector('input[name="email"]')||{}).value || '',
                                    room_id: (document.getElementById('roomSelect')||{}).value || '',
                                    promo_code: (document.getElementById('promoCodeHotel')||{}).value || '',
                                    rooms: (document.getElementById('roomsSelect')||{}).value || '',
                                    guests: (document.getElementById('guestsSelect')||{}).value || ''
                                };
                                try { sessionStorage.setItem(KEY, JSON.stringify(d)); } catch(e) {}
                            }
                            document.addEventListener('DOMContentLoaded', function(){
                                var form = document.getElementById('hotelBookingForm');
                                if (form) {
                                    form.addEventListener('input', snapshot);
                                    form.addEventListener('change', snapshot);
                                }
                                var _hf = null;
                                try { _hf = JSON.parse(sessionStorage.getItem(KEY) || 'null'); } catch(e) {}
                                if (_hf) {
                                    var nm = document.getElementById('hotelBookingName'); if (nm && _hf.name) nm.value = _hf.name;
                                    var ph = document.getElementById('hotelBookingPhone'); if (ph && _hf.phone) ph.value = _hf.phone;
                                    var em = document.querySelector('input[name="email"]'); if (em && _hf.email) em.value = _hf.email;
                                    var rm = document.getElementById('roomSelect'); if (rm && _hf.room_id) rm.value = _hf.room_id;
                                    var pr = document.getElementById('promoCodeHotel'); if (pr && _hf.promo_code) pr.value = _hf.promo_code;
                                    var rs = document.getElementById('roomsSelect'); if (rs && _hf.rooms) rs.value = _hf.rooms;
                                    var gs = document.getElementById('guestsSelect'); if (gs && _hf.guests) gs.value = _hf.guests;
                                    if (typeof updateTotal === 'function') updateTotal();
                                }
                            });
                        })();
                        </script>
                        <?php if (!$bookingSuccess): ?>
                        <form method="POST" id="hotelBookingForm" data-submit-once novalidate>
                            <input type="hidden" name="room_id" id="roomIdInput" value="<?= $prefillRoomId ?>">
                            <input type="hidden" name="promo_code_rate" id="promoRateInput" value="0">
                            <input type="hidden" name="booking_token" value="<?= e($_SESSION['hotel_booking_token']) ?>">
                            <div class="mb-2">
                                <label class="form-label small"><?= t('Tipe Kamar') ?></label>
                                <select name="room_id_select" id="roomSelect" class="form-select form-select-sm auto-filter-select" data-testid="room-select" required>
                                    <option value=""><?= t('Pilih tipe kamar') ?></option>
                                    <?php $cheapestRoomId = 0; $cheapestRate = PHP_INT_MAX; foreach ($hotelRooms as $hr) { if ($hr['stock'] >= 1 && (float)$hr['rate'] < $cheapestRate) { $cheapestRate = (float)$hr['rate']; $cheapestRoomId = (int)$hr['id']; } } ?>
                                    <?php foreach ($hotelRooms as $hr): if ($hr['stock'] < 1) continue; ?>
                                        <option value="<?= $hr['id'] ?>" <?= ((int)$hr['id'] === ($prefillRoomId > 0 ? $prefillRoomId : $cheapestRoomId)) ? 'selected' : '' ?> data-rate="<?= (float)$hr['rate'] ?>" data-breakfast="<?= (int)$hr['breakfast'] ?>" data-refundable="<?= (int)$hr['refundable'] ?>" data-max-guest="<?= (int)$hr['max_guest'] ?>" data-stock="<?= (int)$hr['stock'] ?>">
                                            <?= e(match(true) { getCurrentLang() === 'zh' && !empty($hr['name_zh']) => $hr['name_zh'], getCurrentLang() === 'en' && !empty($hr['name_en']) => $hr['name_en'], default => $hr['name'] }) ?> — <?= formatCurrencySpan($hr['rate'], 'IDR') ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="small text-muted mt-1" id="roomBadges" data-testid="room-badges"></div>
                            </div>
                            <div class="mb-2">
                                <label class="form-label small"><?= t('Kode Promo (opsional)') ?></label>
                                <div class="input-group input-group-sm">
                                    <input type="text" name="promo_code" class="form-control klook-promo-input" placeholder="<?= t('Masukkan kode promo') ?>" id="promoCodeHotel" autocomplete="off" value="<?= e($prefillPromo) ?>">
                                    <button type="button" class="btn btn-outline-primary klook-promo-btn" onclick="applyPromoHotel()"><?= t('Pakai') ?></button>
                                </div>
                                <div class="klook-promo-result small mt-1" id="promoResultHotel"></div>
                            </div>
                            <div class="mb-2">
                                <label class="form-label small"><?= t('Check-in') ?></label>
                                <?php renderDatePicker(['name' => 'checkin', 'value' => $checkin, 'cls' => 'form-control', 'bare' => true, 'prices' => $hotelCalendar, 'priceBase' => 'avg', 'onChange' => 'updateTotal']); ?>
                            </div>
                            <div class="mb-2">
                                <label class="form-label small"><?= t('Check-out') ?></label>
                                <?php renderDatePicker(['name' => 'checkout', 'value' => $checkout, 'cls' => 'form-control', 'bare' => true, 'prices' => $hotelCalendar, 'priceBase' => 'avg', 'onChange' => 'updateTotal']); ?>
                            </div>
                            <div class="row g-2 mb-3">
                                <div class="col-6">
                                    <label class="form-label small"><?= t('Kamar') ?></label>
                                    <select name="rooms" id="roomsSelect" class="form-select" onchange="updateTotal()">
                                        <?php for ($r=1; $r<=5; $r++): ?>
                                        <option value="<?= $r ?>" <?= $prefillRooms === $r ? 'selected' : '' ?>><?= $r ?> <?= getCurrentLang() === 'en' ? ($r === 1 ? 'Room' : 'Rooms') : t('Kamar') ?></option>
                                        <?php endfor; ?>
                                    </select>
                                </div>
                                <div class="col-6">
                                    <label class="form-label small"><?= t('Tamu') ?></label>
                                    <select name="guests" id="guestsSelect" class="form-select">
                                        <?php for ($g=1; $g<=10; $g++): ?>
                                        <option value="<?= $g ?>" <?= $guests === $g ? 'selected' : '' ?>><?= $g ?> <?= getCurrentLang() === 'en' ? ($g === 1 ? 'Guest' : 'Guests') : t('Tamu') ?></option>
                                        <?php endfor; ?>
                                    </select>
                                    <div class="small text-danger d-none mt-1" id="guestOverflow" data-testid="guest-overflow"><?= t('Jumlah tamu melebihi kapasitas kamar') ?></div>
                                </div>
                            </div>

                            <!-- Price Breakdown: Subtotal → Diskon → Total -->
                            <div class="bg-light rounded-3 p-3 mb-3">
                                <div class="d-flex justify-content-between small mb-1">
                                    <span class="text-muted d-inline-block text-nowrap"><?= t('Subtotal') ?> — <?= t('Harga') ?> × <span id="nightsDisplay"><?= $nights ?></span> <?= getCurrentLang() === 'en' ? ((int)$nights === 1 ? 'night' : 'nights') : t('malam') ?></span>
                                    <span id="nightlySummary"><?= formatCurrencySpan(array_sum($nightlyPrices), 'IDR') ?><?= count($nightlyPrices) > 1 && count(array_unique($nightlyPrices)) > 1 ? ' (' . t('harga bervariasi per tanggal') . ')' : '' ?></span>
                                </div>
                                <div class="d-flex justify-content-between small mt-1 text-success" id="promoDiscountRow" style="display:none">
                                    <span><?= t('Diskon promo') ?></span>
                                    <span id="promoDiscountDisplay">—</span>
                                </div>
                                <div class="d-flex justify-content-between fw-bold border-top pt-2">
                                    <span><?= t('Total') ?></span>
                                    <span class="text-primary fs-5" id="totalDisplay"><?= formatCurrencySpan($totalPrice, 'IDR') ?></span>
                                </div>
                            </div>

                            <?php if (isLoggedIn()): ?>
                            <div class="mb-2">
                                <label class="form-label small"><?= t('Gunakan Profil Tersimpan') ?></label>
                                <select id="passengerSelectHotel" class="form-select form-select-sm" onchange="fillPassengerHotel(this)">
                                    <option value=""><?= t('-- Pilih Profil --') ?></option>
                                </select>
                            </div>
                            <?php endif; ?>
                            <div class="mb-2">
                                <label class="form-label small"><?= t('Nama Lengkap') ?></label>
                                <input type="text" name="name" class="form-control" id="hotelBookingName" placeholder="<?= e(t('Nama lengkap')) ?>" value="<?= e($prefillName) ?>" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label small"><?= t('No. Telepon') ?></label>
                                <input type="text" name="phone" class="form-control" id="hotelBookingPhone" placeholder="0812xxxx atau +62812xxxx" value="<?= e($prefillPhone) ?>" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label small"><?= t('Email') ?></label>
                                <input type="email" name="email" class="form-control" value="<?= e($prefillEmail) ?>" placeholder="<?= e(t('email@contoh.com')) ?>" required>
                            </div>
                            <?php if (!empty($_SESSION['user_id'])): require_once 'includes/wallet.php'; $walletBal = getWalletBalance($_SESSION['user_id']); ?>
                                <?php if ($walletBal > 0): ?>
                                <div class="form-check mb-3">
                                    <input class="form-check-input" type="checkbox" name="use_wallet" value="1" id="useWalletHotel">
                                    <label class="form-check-label small" for="useWalletHotel"><?= t('Gunakan TravelPoints') ?> <strong><?= formatCurrencySpan($walletBal, 'IDR') ?></strong></label>
                                </div>
                                <?php endif; ?>
                            <?php endif; ?>
                            <?php if (isLoggedIn()): ?>
                            <div class="form-check mb-3">
                                <input class="form-check-input" type="checkbox" name="save_passenger" value="1" id="savePassengerHotel">
                                <label class="form-check-label small" for="savePassengerHotel">
                                    <i class="bi bi-person-plus me-1"></i><?= t('Simpan sebagai profil penumpang') ?>
                                </label>
                            </div>
                            <?php endif; ?>
                            <?php $totalRoomStock = 0; foreach ($hotelRooms as $hr) { $totalRoomStock += max(0, (int)$hr['stock']); } ?>
                            <?php if ($totalRoomStock < 1): ?>
                            <button type="button" class="btn btn-danger w-100 fw-semibold py-2" disabled data-testid="hotel-full-btn"><i class="bi bi-x-circle me-1"></i><?= t('Penuh') ?></button>
                            <div class="alert alert-warning py-2 small mt-2 mb-0"><i class="bi bi-info-circle me-1"></i><?= t('Semua tipe kamar sudah habis. Silakan pilih tanggal lain.') ?></div>
                            <?php else: ?>
                            <div class="border rounded-3 p-3 mb-2 small bg-light" data-testid="hotel-payment-info">
                                <div class="fw-semibold mb-1"><i class="bi bi-credit-card me-1"></i><?= t('Metode Pembayaran') ?></div>
                                <div class="text-muted mb-1"><?= t('Transfer bank, Virtual Account, QRIS, atau kartu sesuai ketersediaan di halaman pembayaran.') ?></div>
                                <div class="text-muted mb-1"><?= t('Instruksi pembayaran dan kode booking tampil setelah pesan.') ?></div>
                                <div class="text-muted"><?= t('Konfirmasi transfer manual maksimal 1×24 jam kerja.') ?></div>
                            </div>
                            <div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="agree_terms" id="hotelAgreeTerms" required><label class="form-check-label small" for="hotelAgreeTerms"><?= t('Saya menyetujui') ?> <a href="terms.php" target="_blank"><?= t('Syarat') ?></a>, <a href="privacy.php" target="_blank"><?= t('Kebijakan Privasi') ?></a> <?= t('dan') ?> <a href="refund-policy.php" target="_blank"><?= t('Kebijakan Refund') ?></a>.</label></div>
                            <button type="submit" class="btn btn-primary w-100 fw-semibold py-2" id="bookingSubmitBtn"><?= t('Pesan Sekarang') ?></button>
                            <?php endif; ?>
                        </form>
                        <?php endif; ?>

                        <script>
                        var pricePerNight = <?= $hotel['price_per_night'] ?>;
                        var HOTEL_CAL = <?= json_encode($hotelCalendar) ?>;
                        var checkinInput = document.querySelector('input[name="checkin"]');
                        var checkoutInput = document.querySelector('input[name="checkout"]');
                        var roomsSelect = document.querySelector('select[name="rooms"]');

                        function calcNightTotal(ciStr, coStr, rooms, roomRate) {
                            var sum = 0, n = 0;
                            if (!ciStr || !coStr) return { total: 0, nights: 0, valid: false };
                            var ciD = new Date(ciStr + 'T00:00:00'), coD = new Date(coStr + 'T00:00:00');
                            if (isNaN(ciD.getTime()) || isNaN(coD.getTime()) || coD <= ciD) return { total: 0, nights: 0, valid: false };
                            var byDate = {};
                            HOTEL_CAL.forEach(function(r) { byDate[r.date] = r.price; });
                            var cur = new Date(ciStr);
                            var end = new Date(coStr);
                            while (cur < end && n < 60) {
                                var key = cur.getFullYear() + '-' + String(cur.getMonth() + 1).padStart(2, '0') + '-' + String(cur.getDate()).padStart(2, '0');
                                sum += (typeof roomRate === 'number' && roomRate > 0) ? roomRate : ((typeof byDate[key] === 'number') ? byDate[key] : pricePerNight);
                                cur.setDate(cur.getDate() + 1);
                                n++;
                            }
                            return { total: sum * rooms, nights: n, valid: n > 0 };
                        }
                        function fmtHotelIDR(n) {
                            try {
                                if (window.CurrencySwitcher && CurrencySwitcher.rates) {
                                    var c = CurrencySwitcher.currentCurrency;
                                    var v = CurrencySwitcher.convert(n, 'IDR', c);
                                    return CurrencySwitcher.format(v, c);
                                }
                            } catch(e) {}
                            if (window.CurrencySwitcher && window.CurrencySwitcher.currentCurrency && window.CurrencySwitcher.currentCurrency !== 'IDR' && window.CurrencySwitcher.rates) { var _c = window.CurrencySwitcher.currentCurrency; return window.CurrencySwitcher.format(window.CurrencySwitcher.convert(n, 'IDR', _c), _c); }
                            if (window.CurrencySwitcher && window.CurrencySwitcher.currentCurrency && window.CurrencySwitcher.currentCurrency !== 'IDR') { var _c2 = window.CurrencySwitcher.currentCurrency; var _r = window.CurrencySwitcher.rates || { IDR: 20566, SGD: 1.48, USD: 1.09 }; var _v = n / (_r.IDR || 20566) * (_r[_c2] || 1); return window.CurrencySwitcher.format(_v, _c2); }
                            return 'Rp ' + Math.round(n).toLocaleString(window.I18N ? window.I18N.locale : 'id-ID');
                        }
                        document.addEventListener('currency:changed', function(){ updateTotal(); });
                        var hotelPromo = { code: '', discount: 0 };
                        function resetHotelPromo(keepInput) {
                            hotelPromo = { code: '', discount: 0 };
                            var row = document.getElementById('promoDiscountRow');
                            if (row) row.style.display = 'none';
                            var rowDisp = document.getElementById('promoDiscountDisplay');
                            if (rowDisp) rowDisp.textContent = '—';
                            if (!keepInput) {
                                var inp = document.getElementById('promoCodeHotel');
                                if (inp) inp.value = '';
                                var res = document.getElementById('promoResultHotel');
                                if (res) res.textContent = '';
                            }
                            // Total kembali ke subtotal riil (konsisten, tak ada angka basi)
                            var selR = document.getElementById('roomSelect');
                            var optR = selR ? selR.options[selR.selectedIndex] : null;
                            var rateR = (optR && optR.value) ? parseFloat(optR.dataset.rate) : NaN;
                            var rr = calcNightTotal(checkinInput.value, checkoutInput.value, parseInt(roomsSelect.value), rateR);
                            var td = document.getElementById('totalDisplay');
                            if (td) td.textContent = fmtHotelIDR(rr.total);
                        }
                        function applyPromoHotel() {
                            var code = (document.getElementById('promoCodeHotel').value || '').trim().toUpperCase();
                            var result = document.getElementById('promoResultHotel');
                            if (!code) { result.textContent = '<?= t('Masukkan kode promo') ?>'; result.className = 'klook-promo-result small mt-1 text-danger'; return; }
                            var r = currentSubtotal();
                            if (!r.valid) { result.textContent = '<?= t('Tanggal tidak valid') ?>'; result.className = 'klook-promo-result small mt-1 text-danger'; paintTotals(0, 0, 0, false); return; }
                            var sub = r.total;
                            result.textContent = '<?= t('Memeriksa kode promo') ?>...';
                            result.className = 'klook-promo-result small mt-1 text-muted';
                            fetch('apply-promo-ajax.php', { method: 'POST', headers: {'Content-Type':'application/x-www-form-urlencoded'}, body: 'code=' + encodeURIComponent(code) + '&subtotal=' + encodeURIComponent(sub) })
                            .then(function(r2){ return r2.json(); })
                            .then(function(d){
                                var rNow = currentSubtotal();
                                if (d.success) {
                                    hotelPromo = { code: code, discount: parseFloat(d.discount) || 0 };
                                    paintTotals(rNow.total, hotelPromo.discount, rNow.nights, rNow.valid);
                                    result.innerHTML = '<i class="bi bi-check-circle-fill text-success me-1"></i>' + (d.message || '<?= t('Kode promo berlaku!') ?>') + ' <strong>' + fmtHotelIDR(hotelPromo.discount) + '</strong>' + (d.max_discount ? ' <span class="text-muted">(<?= t('maks.') ?> ' + fmtHotelIDR(parseFloat(d.max_discount)) + ')</span>' : '') + ' — <?= t('Total setelah diskon') ?> ' + fmtHotelIDR(Math.max(0, rNow.total - hotelPromo.discount));
                                    result.className = 'klook-promo-result small mt-1 text-success';
                                } else {
                                    hotelPromo = { code: '', discount: 0 };
                                    paintTotals(rNow.total, 0, rNow.nights, rNow.valid);
                                    result.innerHTML = '<i class="bi bi-x-circle-fill text-danger me-1"></i>' + (d.message || '<?= t('Kode promo tidak berlaku') ?>');
                                    result.className = 'klook-promo-result small mt-1 text-danger';
                                }
                            })
                            .catch(function(){ result.textContent = '<?= t('Terjadi kesalahan. Coba lagi nanti.') ?>'; result.className = 'klook-promo-result small mt-1 text-danger'; });
                        }
                        function paintTotals(subtotal, discount, nights, datesValid) {
                            var nd = document.getElementById('nightsDisplay');
                            var ns = document.getElementById('nightlySummary');
                            var td = document.getElementById('totalDisplay');
                            var prow = document.getElementById('promoDiscountRow');
                            var pdisp = document.getElementById('promoDiscountDisplay');
                            if (!datesValid) {
                                var msg = '<?= t('Tanggal tidak valid') ?>';
                                if (nd) nd.textContent = '0';
                                if (ns) ns.textContent = msg;
                                if (td) td.textContent = msg;
                                return;
                            }
                            if (nd) nd.textContent = nights;
                            var nightLabel = document.documentElement.lang && document.documentElement.lang.indexOf('en') === 0 ? (nights === 1 ? 'night' : 'nights') : '<?= t('malam') ?>';
                            if (ns) ns.textContent = nights > 1 ? fmtHotelIDR(subtotal / nights) + ' × ' + nights + ' ' + nightLabel + ' = ' + fmtHotelIDR(subtotal) : fmtHotelIDR(subtotal);
                            if (discount > 0) {
                                if (prow) prow.style.display = 'flex';
                                if (pdisp) pdisp.textContent = '- ' + fmtHotelIDR(discount);
                            } else {
                                if (prow) prow.style.display = 'none';
                                if (pdisp) pdisp.textContent = '—';
                            }
                            if (td) td.textContent = fmtHotelIDR(Math.max(0, subtotal - discount));
                        }
                        function currentSubtotal() {
                            var sel = document.getElementById('roomSelect');
                            var opt = sel ? sel.options[sel.selectedIndex] : null;
                            var roomRate = (opt && opt.value) ? parseFloat(opt.dataset.rate) : NaN;
                            return calcNightTotal(checkinInput.value, checkoutInput.value, parseInt(roomsSelect.value, 10) || 1, roomRate);
                        }
                        function revalidatePromoQuiet() {
                            if (!hotelPromo.code) return Promise.resolve();
                            var code = hotelPromo.code;
                            var r = currentSubtotal();
                            if (!r.valid) { paintTotals(0, 0, 0, false); return Promise.resolve(); }
                            var sub = r.total;
                            return fetch('apply-promo-ajax.php', { method: 'POST', headers: {'Content-Type':'application/x-www-form-urlencoded'}, body: 'code=' + encodeURIComponent(code) + '&subtotal=' + encodeURIComponent(sub) })
                                .then(function(r2){ return r2.json(); })
                                .then(function(d){
                                    if (d && d.success) {
                                        hotelPromo.discount = parseFloat(d.discount) || 0;
                                    } else {
                                        hotelPromo = { code: '', discount: 0 };
                                        var inp = document.getElementById('promoCodeHotel'); if (inp) inp.value = '';
                                        var rr2 = document.getElementById('promoResultHotel'); if (rr2) { rr2.innerHTML = '<i class="bi bi-x-circle-fill text-danger me-1"></i>' + ((d && d.message) || '<?= t('Kode promo tidak berlaku') ?>'); rr2.className = 'klook-promo-result small mt-1 text-danger'; }
                                    }
                                    var r3 = currentSubtotal();
                                    paintTotals(r3.total, hotelPromo.discount, r3.nights, r3.valid);
                                })
                                .catch(function(){
                                    var r4 = currentSubtotal();
                                    paintTotals(r4.total, hotelPromo.discount, r4.nights, r4.valid);
                                });
                        }
                        function updateTotal() {
                            // Halaman sukses tidak merender form: jangan hitung apa pun.
                            if (!document.getElementById('hotelBookingForm')) return;
                            var r = currentSubtotal();
                            if (!r.valid) { paintTotals(0, 0, 0, false); syncRoomUI(); return; }
                            if (hotelPromo.code) {
                                paintTotals(r.total, hotelPromo.discount, r.nights, true);
                                revalidatePromoQuiet();
                            } else {
                                paintTotals(r.total, 0, r.nights, true);
                            }
                            syncRoomUI();
                        }
                        function syncRoomUI() {
                            var sel = document.getElementById('roomSelect');
                            var opt = sel ? sel.options[sel.selectedIndex] : null;
                            var badges = document.getElementById('roomBadges');
                            var hidden = document.getElementById('roomIdInput');
                            var overflow = document.getElementById('guestOverflow');
                            var headEl = document.getElementById('roomRateHeading');
                            if (headEl) {
                                if (opt && opt.value) headEl.textContent = fmtHotelIDR(parseFloat(opt.dataset.rate) || 0);
                                else headEl.textContent = fmtHotelIDR(pricePerNight);
                            }
                            if (opt && opt.value) {
                                hidden.value = opt.value;
                                var tags = [];
                                if (opt.dataset.breakfast === '1') tags.push('<?= t('Sarapan') ?>');
                                tags.push(opt.dataset.refundable === '1' ? '<?= t('Bisa refund') ?>' : '<?= t('Tidak bisa refund') ?>');
                                badges.textContent = tags.join(' · ');
                            } else {
                                hidden.value = '';
                                badges.textContent = '';
                            }
                            var guestsSel = document.getElementById('guestsSelect');
                            var maxGuest = (opt && opt.value) ? parseInt(opt.dataset.maxGuest) : 99;
                            var over = parseInt(guestsSel.value) > maxGuest;
                            overflow.classList.toggle('d-none', !over);
                            document.getElementById('bookingSubmitBtn').disabled = over;
                        }
                        document.addEventListener('DOMContentLoaded', function() {
                            var sel = document.getElementById('roomSelect');
                            if (sel) {
                                sel.addEventListener('change', updateTotal);
                                document.getElementById('guestsSelect').addEventListener('change', syncRoomUI);
                            }
                            updateTotal();
                            var preCode = (document.getElementById('promoCodeHotel')||{}).value || '';
                            if (preCode.trim() !== '') applyPromoHotel();
                        });
                        document.querySelectorAll('.room-select-btn').forEach(function(btn) {
                            btn.addEventListener('click', function() {
                                var roomId = btn.dataset.room;
                                var sel = document.getElementById('roomSelect');
                                sel.value = roomId;
                                sel.dispatchEvent(new Event('change', { bubbles: true }));
                                document.querySelector('#hotelBookingForm').scrollIntoView({ behavior: 'smooth' });
                                updateTotal();
                            });
                        });
                        // ===== Passenger Profile Auto-fill =====
                        (function() {
                            var sel = document.getElementById('passengerSelectHotel');
                            if (!sel) return;
                            <?php if (isLoggedIn()): ?>
                            fetch('profile-ajax.php').then(function(r){return r.json()}).then(function(d){
                                (d.profiles||[]).forEach(function(p){
                                    var opt = document.createElement('option');
                                    opt.value = JSON.stringify(p);
                                    opt.textContent = p.full_name + (p.passport_no ? ' ('+p.passport_no+')' : '');
                                    sel.appendChild(opt);
                                });
                            });
                            <?php endif; ?>
                        })();
                        function fillPassengerHotel(sel) {
                            if (!sel.value) return;
                            try {
                                var p = JSON.parse(sel.value);
                                var nameEl = document.getElementById('hotelBookingName');
                                var phoneEl = document.getElementById('hotelBookingPhone');
                                if (nameEl) nameEl.value = p.full_name || '';
                                if (phoneEl) phoneEl.value = p.phone || '';
                            } catch(e) { console.warn('profile parse error', e); }
                        }
                        // Review sebelum pesan: ringkas detail + total, baru kirim.
                        (function() {
                            function rvSet(id, v) { var el = document.getElementById(id); if (el) el.textContent = v; }
                            function initReview() {
                                var form = document.getElementById('hotelBookingForm');
                                var modalEl = document.getElementById('hotelReviewModal');
                                var confirmBtn = document.getElementById('hotelReviewConfirm');
                                if (!form || !modalEl || !confirmBtn || !window.bootstrap) return;
                                var modal = new bootstrap.Modal(modalEl);
                                var confirmed = false;
                                form.addEventListener('submit', function(e) {
                                    if (confirmed) return;
                                    if (!form.checkValidity()) { e.preventDefault(); form.reportValidity(); return; }
                                    e.preventDefault();
                                    var r = currentSubtotal();
                                    var sel = document.getElementById('roomSelect');
                                    var opt = sel ? sel.options[sel.selectedIndex] : null;
                                    var isEn = document.documentElement.lang && document.documentElement.lang.indexOf('en') === 0;
                                    var nightLabel = isEn ? (r.nights === 1 ? 'night' : 'nights') : '<?= t('malam') ?>';
                                    rvSet('rvRoom', opt ? opt.textContent.trim() : '-');
                                    rvSet('rvDates', checkinInput.value + ' → ' + checkoutInput.value + ' · ' + r.nights + ' ' + nightLabel);
                                    rvSet('rvGuests', ((document.getElementById('guestsSelect') || {}).value || '') + ' / ' + ((document.getElementById('roomsSelect') || {}).value || ''));
                                    rvSet('rvName', (document.getElementById('hotelBookingName') || {}).value || '');
                                    rvSet('rvPhone', (document.getElementById('hotelBookingPhone') || {}).value || '');
                                    var em = document.querySelector('#hotelBookingForm input[name="email"]');
                                    rvSet('rvEmail', em ? em.value : '');
                                    rvSet('rvSubtotal', fmtHotelIDR(r.total));
                                    var disc = (hotelPromo && hotelPromo.discount) ? hotelPromo.discount : 0;
                                    var rowD = document.getElementById('rvDiscountRow');
                                    if (rowD) rowD.style.display = disc > 0 ? 'flex' : 'none';
                                    rvSet('rvDiscount', '- ' + fmtHotelIDR(disc));
                                    var td = document.getElementById('totalDisplay');
                                    rvSet('rvTotal', td ? td.textContent : fmtHotelIDR(Math.max(0, r.total - disc)));
                                    modal.show();
                                });
                                confirmBtn.addEventListener('click', function() {
                                    confirmed = true;
                                    confirmBtn.disabled = true;
                                    modal.hide();
                                    if (form.requestSubmit) form.requestSubmit(); else form.submit();
                                });
                            }
                            if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initReview); else initReview();
                        })();
                        </script>

                        <!-- GLightbox Initialization -->
                        <script>
                        document.addEventListener('DOMContentLoaded', function() {
                            GLightbox({
                                selector: '.glightbox',
                                touchNavigation: true,
                                loop: true,
                                autoplayVideos: true
                            });
                        });
                        </script>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Review sebelum pesan: ringkasan detail + total, lalu konfirmasi -->
<div class="modal fade" id="hotelReviewModal" tabindex="-1" aria-labelledby="hotelReviewTitle" aria-hidden="true" data-testid="hotel-review-modal">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title fw-bold" id="hotelReviewTitle"><i class="bi bi-clipboard-check me-2"></i><?= t('Tinjau Pesanan') ?></h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= e(t('Tutup')) ?>"></button>
            </div>
            <div class="modal-body small">
                <p class="text-muted mb-2"><?= t('Periksa detail sebelum memesan.') ?></p>
                <div class="fw-semibold mb-2"><?= e(tContent($hotel, 'name')) ?></div>
                <table class="table table-sm table-borderless mb-2">
                    <tr><td class="text-muted ps-0"><?= t('Kamar') ?></td><td class="text-end" id="rvRoom">-</td></tr>
                    <tr><td class="text-muted ps-0"><?= t('Check-in') ?> / <?= t('Check-out') ?></td><td class="text-end" id="rvDates">-</td></tr>
                    <tr><td class="text-muted ps-0"><?= t('Tamu') ?> / <?= t('Kamar') ?></td><td class="text-end" id="rvGuests">-</td></tr>
                    <tr><td class="text-muted ps-0"><?= t('Nama Lengkap') ?></td><td class="text-end" id="rvName">-</td></tr>
                    <tr><td class="text-muted ps-0"><?= t('No. Telepon') ?></td><td class="text-end" id="rvPhone">-</td></tr>
                    <tr><td class="text-muted ps-0"><?= t('Email') ?></td><td class="text-end" id="rvEmail">-</td></tr>
                </table>
                <div class="bg-light rounded-3 p-2">
                    <div class="d-flex justify-content-between"><span><?= t('Subtotal') ?></span><span id="rvSubtotal">-</span></div>
                    <div class="d-flex justify-content-between text-success" id="rvDiscountRow" style="display:none"><span><?= t('Diskon promo') ?></span><span id="rvDiscount">-</span></div>
                    <div class="d-flex justify-content-between fw-bold"><span><?= t('Total') ?></span><span class="text-primary" id="rvTotal">-</span></div>
                </div>
                <div class="mt-2 text-muted" style="font-size:11px"><?= t('Instruksi pembayaran dan kode booking tampil setelah pesan.') ?></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal"><?= t('Ubah') ?></button>
                <button type="button" class="btn btn-primary btn-sm" id="hotelReviewConfirm" data-testid="hotel-review-confirm"><?= t('Konfirmasi & Pesan') ?></button>
            </div>
        </div>
    </div>
</div>
<?php $siteFocus = 'hotel'; require_once 'includes/homepage/trust.php'; ?>

<!-- Price Alert Modal — di luar kartu sticky (z-index) agar tidak tertutup modal-backdrop -->
<?php if (isLoggedIn()): ?>
<div class="modal fade" id="priceAlertModalHotel" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" action="price-alert-ajax.php" id="priceAlertFormHotel">
                <div class="modal-header">
                    <h6 class="modal-title fw-bold"><i class="bi bi-bell me-2"></i><?= t('Price Alert') ?></h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted mb-3"><?= t('Kami akan memberi tahu Anda jika harga turun ke target.') ?></p>
                    <input type="hidden" name="action" value="create">
                    <input type="hidden" name="item_type" value="hotel">
                    <input type="hidden" name="item_id" value="<?= (int)$hotel['id'] ?>">
                    <input type="hidden" name="currency" value="IDR">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold"><?= t('Harga Target per Malam') ?></label>
                        <input type="number" name="target_price" class="form-control" min="1" step="1" required
                            placeholder="<?= t('Masukkan harga target') ?>"
                            value="<?= (int)($hotel['price_per_night'] * 0.9) ?>">
                        <small class="text-muted"><?= t('Harga saat ini') ?>: <?= formatCurrencySpan($hotel['price_per_night'], 'IDR') ?><?= t('/malam') ?></small>
                    </div>
                    <div class="alert d-none py-2 small mb-0" id="priceAlertMsgHotel" role="status"></div>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-warning" id="priceAlertSubmitHotel"><?= t('Simpan Alert') ?></button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>
<script>
// Price alert: submit via AJAX agar user tidak diarahkan ke halaman JSON mentah.
document.addEventListener('DOMContentLoaded', function() {
    var form = document.getElementById('priceAlertFormHotel');
    if (!form) return;
    var msg = document.getElementById('priceAlertMsgHotel');
    var btn = document.getElementById('priceAlertSubmitHotel');
    var original = btn ? btn.innerHTML : '';

    form.addEventListener('submit', function(e) {
        e.preventDefault();
        if (btn) { btn.disabled = true; btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span><?= t('Memproses...') ?>'; }
        if (msg) { msg.className = 'alert d-none py-2 small mb-0'; msg.textContent = ''; }

        fetch(form.getAttribute('action'), { method: 'POST', body: new FormData(form), headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function(r) { return r.json().then(function(d) { return { ok: r.ok, status: r.status, data: d }; }); })
            .then(function(res) {
                if (res.status === 401) {
                    window.location.href = 'login.php?redirect=' + encodeURIComponent(window.location.pathname + window.location.search);
                    return;
                }
                if (res.ok && res.data && res.data.success) {
                    if (msg) { msg.className = 'alert alert-success py-2 small mb-0'; msg.textContent = '<?= t('Alert harga disimpan!') ?>'; }
                    setTimeout(function() {
                        var modal = bootstrap.Modal.getInstance(document.getElementById('priceAlertModalHotel'));
                        if (modal) modal.hide();
                    }, 900);
                } else {
                    if (msg) { msg.className = 'alert alert-danger py-2 small mb-0'; msg.textContent = '<?= t('Gagal menyimpan alert. Coba lagi.') ?>'; }
                }
            })
            .catch(function() {
                if (msg) { msg.className = 'alert alert-danger py-2 small mb-0'; msg.textContent = '<?= t('Gagal menyimpan alert. Coba lagi.') ?>'; }
            })
            .finally(function() {
                if (btn) { btn.disabled = false; btn.innerHTML = original; }
            });
    });
});
</script>
<?php require_once 'includes/footer-shared.php'; ?>