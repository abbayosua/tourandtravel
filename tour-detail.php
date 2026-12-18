<?php
require_once 'includes/config.php';
require_once 'includes/db.php';
require_once 'includes/functions.php';
require_once 'includes/components/date-picker.php';
require_once 'includes/payments.php';
require_once 'includes/seo.php';

$slug = $_GET['slug'] ?? '';
$tour = getTourBySlug($slug);

if (!$tour) {
    header('HTTP/1.0 404 Not Found');
    $pageTitle = t('Tour Tidak Ditemukan');
    require_once 'includes/header-shared.php';
    echo '<div class="container py-5 text-center"><h3>' . t('Tour tidak ditemukan') . '</h3><a href="tours.php" class="btn btn-primary mt-3">' . t('Kembali ke Catalog') . '</a></div>';
    require_once 'includes/footer-shared.php';
    exit;
}

$pageTitle = tContent($tour, 'title');
$detailWishlisted = isLoggedIn() ? isWishlistedItem((int)$_SESSION['user_id'], 'tour', (int)$tour['id']) : false;
$tourDates = getTourDates($tour['id']);
$itineraries = getItineraries($tour['id']);
$datePrices = [];
foreach (db()->query("SELECT date, price FROM price_calendar WHERE item_type = 'tour' AND item_id = " . (int)$tour['id'] . " AND date >= CURDATE() AND date <= CURDATE() + INTERVAL 90 DAY ORDER BY date")->fetchAll() as $pcRow) {
    $datePrices[$pcRow['date']] = (float)$pcRow['price'];
}
$priceCalendar = array_map(fn($d, $p) => ['date' => $d, 'price' => $p], array_keys($datePrices), $datePrices);
// Harga efektif = flash sale di atas harga kalender/dasar (sinkron dgn handler POST)
$effectivePrices = [];
foreach ($datePrices as $d => $p) {
    $effectivePrices[$d] = getFlashSalePrice((float)$p, 'tour', (int)$tour['id'])['price'];
}

// Proses booking form
$bookingMessage = '';
$bookingError = '';
$bookingCode = '';
$waitlistMessage = '';
$waitlistError = '';

// Handle waitlist join
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'join_waitlist') {
    if (!csrfCheck()) {
        $waitlistError = t('Sesi tidak valid, silakan muat ulang halaman.');
    } else {
        $wlName = trim($_POST['waitlist_name'] ?? '');
        $wlEmail = trim($_POST['waitlist_email'] ?? '');
        $wlPhone = trim($_POST['waitlist_phone'] ?? '');

        if (!$wlName) $waitlistError = t('Nama harus diisi');
        elseif (!filter_var($wlEmail, FILTER_VALIDATE_EMAIL)) $waitlistError = t('Email tidak valid');
        elseif (strlen($wlPhone) < 8) $waitlistError = t('No. WhatsApp tidak valid');
        else {
            // Check if already in waitlist
            $checkWl = db()->prepare("SELECT id FROM tour_waitlist WHERE tour_id = ? AND email = ?");
            $checkWl->execute([$tour['id'], $wlEmail]);
            if ($checkWl->fetch()) {
                $waitlistError = t('Email Anda sudah terdaftar di waitlist.');
            } else {
                db()->prepare("INSERT INTO tour_waitlist (tour_id, name, email, phone, created_at) VALUES (?, ?, ?, ?, NOW())")
                    ->execute([$tour['id'], $wlName, $wlEmail, $wlPhone]);
                $waitlistMessage = t('Berhasil join waitlist! Kami akan memberi tahu Anda jika ada slot tersedia.');
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['form_submitted'])) {
    $tourDateId = (int)($_POST['tour_date_id'] ?? 0);
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $participants = (int)($_POST['participants'] ?? 0);
    $notes = trim($_POST['notes'] ?? '');

    $errors = [];
    if (!csrfCheck()) $errors[] = t('Sesi tidak valid, silakan muat ulang halaman.');
    if (!$name) $errors[] = t('Nama harus diisi');
    elseif (strlen($name) < 3) $errors[] = t('Nama minimal 3 karakter');
    elseif (preg_match('/\d/', $name)) $errors[] = t('Nama tidak boleh mengandung angka');
    if (!$phone) $errors[] = t('No. WhatsApp harus diisi');
    elseif (!preg_match('/^08\d{8,11}$/', $phone)) $errors[] = t('No. WhatsApp tidak valid (format: 08xxxxxxxxxx)');
    if (!$email) $errors[] = t('Email harus diisi');
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = t('Email tidak valid');
    if ($participants < 1) $errors[] = t('Jumlah peserta minimal 1');
    if ($participants > (int)$tour['max_participants']) $errors[] = t('Jumlah peserta melebihi kapasitas tour');

    $sisaSlot = getSisaSlot($tourDateId);
    if ($sisaSlot < $participants) {
        $errors[] = t('Maaf, sisa slot hanya') . " $sisaSlot " . t('kursi');
    }

    $stmtDate = db()->prepare("SELECT * FROM tour_dates WHERE id = ? AND tour_id = ?");
    $stmtDate->execute([$tourDateId, $tour['id']]);
    $selectedDate = $stmtDate->fetch();
    if (!$selectedDate) $errors[] = t('Tanggal keberangkatan tidak valid');
    if ($selectedDate && $selectedDate['departure_date'] < date('Y-m-d')) $errors[] = t('Tanggal keberangkatan sudah lewat, silakan pilih tanggal lain');

    require_once 'includes/participants.php';
    $selfIncluded = !empty($_POST['self_included']);
    $paxNames = collectParticipantNames($participants, $selfIncluded, $name, $errors);
    $passportFiles = empty($errors) ? collectPassportFiles($participants, $errors) : [];
    $passportFile = $passportFiles[1] ?? '';

    if (empty($errors)) {
        $unitPrice = getPriceForDate('tour', $tour['id'], $selectedDate['departure_date'], $tour['price']);
        // Flash sale berlaku pada harga final (kalender atau dasar)
        $unitPrice = getFlashSalePrice((float)$unitPrice, 'tour', (int)$tour['id'])['price'];
        $totalPrice = $unitPrice * $participants;

        // Group discount: tiered discount for larger groups
        $groupDiscountPct = 0.0;
        if ($participants >= 20) {
            $groupDiscountPct = 15.0;
        } elseif ($participants >= 10) {
            $groupDiscountPct = 10.0;
        } elseif ($participants >= 5) {
            $groupDiscountPct = 5.0;
        }
        $groupDiscountAmount = 0.0;
        if ($groupDiscountPct > 0) {
            $groupDiscountAmount = $totalPrice * ($groupDiscountPct / 100);
            $totalPrice -= $groupDiscountAmount;
        }

        // Corporate rate (FOLLOW item 5): diskon % untuk user korporat
        $corporateDiscountPct = !empty($_SESSION['user_id']) ? getCorporateDiscount((int)$_SESSION['user_id']) : 0.0;
        if ($corporateDiscountPct > 0) {
            $totalPrice = applyCorporateDiscount((int)$_SESSION['user_id'], $totalPrice);
        }

        // Promo code — validasi server-side (source of truth), dipotong dari total
        $promoCode = strtoupper(trim($_POST['promo_code'] ?? ''));
        $promoDiscount = 0.0;
        if ($promoCode !== '') {
            $promo = validatePromoCode($promoCode, $totalPrice);
            if ($promo) {
                $promoDiscount = $promo['discount'];
                $totalPrice -= $promoDiscount;
            }
        }

        // FX buffer (persen, global) — bantalan margin terhadap pergerakan kurs.
        $bufferPct = getFxBufferPct();
        $bufferAmount = $bufferPct > 0 ? round($totalPrice * $bufferPct / 100, 2) : 0.0;
        if ($bufferAmount > 0) $totalPrice += $bufferAmount;

        $bookingCode = generateBookingCode();

        // Points redeem sederhana: checkbox use_points → tukar maksimal 100 point (Rp 10.000)
        $pointsUsed = 0;
        if (!empty($_SESSION['user_id']) && !empty($_POST['use_points'])) {
            require_once 'includes/points.php';
            $avail = getPointsBalance((int)$_SESSION['user_id']);
            $pts = min(100, $avail);
            $value = $pts * 100; // 1 point = Rp 100
            if ($pts > 0 && redeemPoints((int)$_SESSION['user_id'], $pts, 'tour', null, 'Redeem checkout')) {
                $pointsUsed = $pts;
                $totalPrice = max(0, $totalPrice - $value);
            }
        }

        // TravelPoints: kurangi total jika user memakai saldo
        $walletDeduct = 0;
        if (!empty($_SESSION['user_id']) && !empty($_POST['use_wallet'])) {
            require_once 'includes/wallet.php';
            $balance = getWalletBalance($_SESSION['user_id']);
            if ($balance > 0) {
                $walletDeduct = min($balance, $totalPrice);
                $totalPrice -= $walletDeduct;
            }
        }

        // Fase 4: Travel insurance add-on — premi 3% ditambahkan SETELAH semua diskon
        $insurancePremi = 0.0;
        if (!empty($_POST['add_insurance']) && $totalPrice > 0) {
            require_once 'includes/insurance.php';
            $insurancePremi = calculateInsurancePremium((float)$totalPrice);
            $totalPrice += $insurancePremi;
        }

        // Rate-lock: kunci kurs saat booking (source -> IDR) untuk pembayaran & audit.
        $srcCurrency = $tour['price_currency'] ?? 'IDR';
        $fxRate = ($srcCurrency === 'IDR') ? 1.0 : (getFxRate($srcCurrency, 'IDR') ?? 1.0);
        $chargedAmount = round($totalPrice * $fxRate, 2);

        $stmt = db()->prepare("INSERT INTO bookings (booking_code, tour_id, tour_date_id, name, email, phone, participants, total_price, notes, passport_photo, user_id, status, source_amount, source_currency, charged_amount, charged_currency, fx_rate, rate_locked_at, fx_buffer_amount) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?, ?, ?, 'IDR', ?, NOW(), ?)");
        $stmt->execute([$bookingCode, $tour['id'], $tourDateId, $name, $email, $phone, $participants, $totalPrice, $notes, $passportFile, $_SESSION['user_id'] ?? null, $totalPrice, $srcCurrency, $chargedAmount, $fxRate, $bufferAmount]);

        // Flash sale: catat penjualan (stok berkurang)
        $fsNow = getActiveFlashSale('tour', (int)$tour['id']);
        if ($fsNow && $fsNow['stock_limit'] !== null) {
            db()->prepare("UPDATE flash_sales SET sold_count = sold_count + ? WHERE id = ?")->execute([$participants, $fsNow['id']]);
        }
        $bookingId = (int)db()->lastInsertId();

        // Simpan data peserta (nama + foto paspor) — peserta 1 = pemesan bila "saya ikut tour"
        saveBookingParticipants($bookingId, $paxNames, $passportFiles, $name);

        // Catat pemakaian promo (idempotent per booking)
        if ($promoDiscount > 0) {
            db()->prepare("UPDATE promo_codes SET used_count = used_count + 1 WHERE code = ?")->execute([$promoCode]);
        }

        // Fase 4: simpan add-on insurance (idempotent)
        if ($insurancePremi > 0) {
            require_once 'includes/insurance.php';
            addInsuranceAddon('tour', $bookingId, $insurancePremi);
        }

        // Process wallet spend
        if ($walletDeduct > 0 && !empty($_SESSION['user_id'])) {
            require_once 'includes/wallet.php';
            spendWallet($_SESSION['user_id'], $walletDeduct, 'tour_booking', $bookingId);
        }

        require_once 'includes/send-wa.php';
        sendBookingNotification($tour, $bookingCode, $name, $phone, $participants, $totalPrice, tglIndonesia($selectedDate['departure_date']));

        // Push notification ke admin
        if (defined('FCM_SERVER_KEY') && FCM_SERVER_KEY !== '') {
            $adminIds = [];
            try {
                $admStmt = db()->query("SELECT id FROM admins LIMIT 10");
                $adminIds = $admStmt->fetchAll(PDO::FETCH_COLUMN);
            } catch (Throwable $e) {}
            if (!empty($adminIds)) {
                sendPushNotification($adminIds, 'Booking Baru!', "Booking #{$bookingCode} dari {$name}", ['type' => 'booking', 'deeplink' => '/admin/bookings']);
            }
        }

        // Save passenger profile if checkbox checked
        if (!empty($_SESSION['user_id']) && !empty($_POST['save_passenger'])) {
            $hasProfile = db()->prepare("SELECT COUNT(*) FROM passenger_profiles WHERE user_id = ? AND full_name = ?");
            $hasProfile->execute([(int)$_SESSION['user_id'], $name]);
            if ((int)$hasProfile->fetchColumn() === 0) {
                db()->prepare("INSERT INTO passenger_profiles (user_id, full_name, phone, is_default) VALUES (?, ?, ?, 0)")
                    ->execute([(int)$_SESSION['user_id'], $name, $phone ?: null]);
            }
        }

        // Notifikasi in-app utk user (bila login)
        require_once 'includes/notifications.php';
        if (!empty($_SESSION['user_id'])) {
            $notifDetail = tglIndonesia($selectedDate['departure_date']) . ' • ' . $participants . ' ' . t('pax');
            notifyBookingCreated((int)$_SESSION['user_id'], t('Tour'), tContent($tour, 'title'), $notifDetail, $bookingCode, 'my-bookings.php');
        }

        // Email booking_created ke pemesan (tidak pernah throw)
        require_once 'includes/email.php';
        sendEmailTemplate($email, 'booking-created', [
            'booking_code' => $bookingCode,
            'total' => formatCurrencySpan($totalPrice, 'IDR'),
            'tour_title' => tContent($tour, 'title'),
            'departure_date' => tglIndonesia($selectedDate['departure_date']),
            'participants' => $participants,
            'meeting_point' => tContent($tour, 'meeting_point'),
            'includes' => tContent($tour, 'includes'),
            'notes' => $notes,
            'pay_link' => BASE_URL . '/booking-success.php?code=' . $bookingCode,
            'track_link' => BASE_URL . '/track.php?code=' . $bookingCode,
        ], null);

        header("Location: booking-success.php?code=$bookingCode");
        exit;
    } else {
        $bookingError = implode('<br>', $errors);
    }
}

// SEO: meta + JSON-LD TouristTrip
$metaDesc = mb_substr(trim(strip_tags((string)tContent($tour, 'description'))), 0, 160);
$jsonLd = seoTour($tour);
require_once 'includes/components/breadcrumb.php';
require_once 'includes/header-shared.php';
?>
<div class="container py-4">
    <?php renderBreadcrumb([
        ['label' => t('Beranda'), 'url' => 'index.php'],
        ['label' => t('Paket Tour'), 'url' => 'tours.php'],
        ['label' => tContent($tour, 'title'), 'url' => null],
    ]); ?>

    <div class="row">
        <!-- Main Content -->
        <div class="col-lg-8">
            <!-- Gallery Grid: 1 large + thumbs row -->
            <?php $galleryImages = getTourGalleryUrls($tour); ?>
            <div class="row g-2 mb-4">
                <?php if (count($galleryImages) > 0): ?>
                <div class="col-12">
                    <a href="<?= e($galleryImages[0]) ?>" class="glightbox" data-glightbox="type: image" data-gallery="tour-gallery" data-title="<?= e(tContent($tour, 'title')) ?>">
                        <img src="<?= e($galleryImages[0]) ?>" onerror="this.src='<?= getTourImageFallback($tour, 'large') ?>'" class="w-100 rounded-4 lazy-image" style="max-height: 450px; object-fit: cover; cursor: pointer;" alt="<?= e(tContent($tour, 'title')) ?>" loading="lazy">
                    </a>
                </div>
                <?php if (count($galleryImages) > 1): ?>
                <div class="col-12">
                    <div class="row g-2">
                        <?php foreach (array_slice($galleryImages, 0, 4) as $i => $galleryUrl):
                            $thumbUrl = str_contains($galleryUrl, 'loremflickr.com') ? str_replace('800/600', '320/240', $galleryUrl) : $galleryUrl;
                        ?>
                        <div class="col-3">
                            <a href="<?= e($galleryUrl) ?>" class="glightbox" data-glightbox="type: image" data-gallery="tour-gallery" data-title="<?= e(tContent($tour, 'title')) ?> - <?= $i + 1 ?>">
                                <img src="<?= e($thumbUrl) ?>" class="w-100 rounded-3 gallery-thumb lazy-image" style="height: 100px; object-fit: cover; cursor: pointer;" alt="<?= e(tContent($tour, 'title')) ?>" loading="lazy" onerror="this.remove()">
                            </a>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <?php endif; ?>
                <?php endif; ?>
            </div>

            <!-- Gallery Modal (dipertahankan) -->
            <div class="modal fade" id="galleryModal" tabindex="-1">
                <div class="modal-dialog modal-xl modal-dialog-centered">
                    <div class="modal-content bg-dark border-0">
                        <div class="modal-header border-0">
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body text-center py-2">
                            <div id="galleryCarousel" class="carousel slide">
                                <div class="carousel-inner">
                                    <?php foreach ($galleryImages as $i => $img): ?>
                                    <div class="carousel-item <?= $i === 0 ? 'active' : '' ?>">
                                        <img src="<?= $img ?>" class="img-fluid rounded" style="max-height: 75vh; object-fit: contain;" alt="<?= e(tContent($tour, 'title')) ?> <?= $i + 1 ?>">
                                    </div>
                                    <?php endforeach; ?>
                                </div>
                                <button class="carousel-control-prev" type="button" data-bs-target="#galleryCarousel" data-bs-slide="prev">
                                    <span class="carousel-control-prev-icon"></span>
                                </button>
                                <button class="carousel-control-next" type="button" data-bs-target="#galleryCarousel" data-bs-slide="next">
                                    <span class="carousel-control-next-icon"></span>
                                </button>
                            </div>
                        </div>
                        <div class="modal-footer border-0 justify-content-center">
                            <div class="d-flex gap-2">
                                <?php foreach ($galleryImages as $i => $img): ?>
                                <img src="<?= $img ?>" class="rounded-2 gallery-dot <?= $i === 0 ? 'active' : '' ?>" style="width: 50px; height: 40px; object-fit: cover; cursor: pointer; opacity: 0.6;" alt="<?= e(tContent($tour, 'title')) ?> <?= $i + 1 ?>" onerror="this.remove()" onclick="slideTo(<?= $i ?>)">
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Info Tour -->
            <div class="d-flex align-items-start gap-2">
                <h1 class="h2 fw-bold flex-grow-1 mb-0"><?= e(tContent($tour, 'title')) ?></h2>
                <button type="button" class="voyage-wish wishlist-btn <?= $detailWishlisted ? 'on' : '' ?>" style="position:static;flex:none;width:38px;height:38px;font-size:16px;" data-tour-id="<?= (int)$tour['id'] ?>" data-testid="detail-wishlist-btn" onclick="return toggleWishlist(this, <?= (int)$tour['id'] ?>, 'tour', event)" title="<?= e(t('Simpan ke wishlist')) ?>" aria-label="<?= e(t('Wishlist')) ?>" aria-pressed="<?= $detailWishlisted ? 'true' : 'false' ?>"><i class="bi bi-heart<?= $detailWishlisted ? '-fill' : '' ?>"></i></button>
            </div>
            <div class="d-flex flex-wrap gap-3 mb-3">
                <span class="badge bg-primary"><?= e(tContent($tour, 'category')) ?></span>
                <span class="text-muted"><i class="bi bi-people-fill me-1"></i> <?= t('Max') ?> <?= $tour['max_participants'] ?> <?= t('peserta') ?></span>
                <?php $realR = getRealRating($tour['id']); $realC = getReviewCount($tour['id']); ?><span class="text-muted"><?= renderStars($realR) ?> <?= $realR ?> (<?= $realC ?> <?= t('ulasan') ?>)</span>
                <?php $durDays = (int)($tour['duration_days'] ?? 0); if ($durDays <= 0) $durDays = count($itineraries); $durNights = (int)($tour['duration_nights'] ?? 0); if ($durNights <= 0 && $durDays > 1) $durNights = $durDays - 1; if ($durDays > 0): ?><span class="text-muted"><i class="bi bi-calendar3 me-1"></i><?= $durDays ?> <?= t('hari') ?><?= $durNights > 0 ? ' / ' . $durNights . ' ' . t('malam') : '' ?> (<?= $durDays ?>D<?= $durNights > 0 ? $durNights . 'N' : '' ?>)</span><?php endif; ?>
            </div>
            <p class="lead"><?= nl2br(e(str_replace('\\n', "\n", tContent($tour, 'description')))) ?></p>

            <!-- Fasilitas -->
            <h5 class="fw-bold mt-4 mb-3"><i class="bi bi-check2-square me-2"></i><?= t('Fasilitas Termasuk') ?></h5>
            <div class="row g-2 mb-4">
                <?php foreach (getTourFacilities() as $f): ?>
                <div class="col-6 col-md-4">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi <?= $f['icon'] ?> text-primary"></i>
                        <small><?= $f['label'] ?></small>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>

            <?php $flightInfo = tContent($tour, 'flight_info'); $meetPoint = tContent($tour, 'meeting_point'); ?>
            <?php if ($flightInfo !== ''): ?>
            <!-- Jadwal Penerbangan -->
            <h5 class="fw-bold mt-4 mb-3"><i class="bi bi-airplane me-2"></i><?= t('Jadwal Penerbangan') ?></h5>
            <div class="alert alert-primary py-2 small mb-4"><?= nl2br(e($flightInfo)) ?><?= $meetPoint !== '' ? '<br><strong>' . t('Titik kumpul') . ':</strong> ' . e($meetPoint) : '' ?></div>
            <?php endif; ?>

            <?php $incTxt = tContent($tour, 'includes'); $excTxt = tContent($tour, 'excludes'); ?>
            <?php if ($incTxt !== '' || $excTxt !== ''): ?>
            <!-- Termasuk / Tidak Termasuk -->
            <div class="row g-3 mb-4">
                <?php if ($incTxt !== ''): ?>
                <div class="col-md-6">
                    <h5 class="fw-bold mb-2 text-success"><i class="bi bi-check-circle me-2"></i><?= t('Paket Termasuk') ?></h5>
                    <ul class="small mb-0"><?php foreach (preg_split('/\r?\n/', $incTxt) as $ln): $ln = trim($ln); if ($ln === '') continue; ?>
                        <li><?= e(ltrim($ln, '-•* ')) ?></li><?php endforeach; ?>
                    </ul>
                </div>
                <?php endif; ?>
                <?php if ($excTxt !== ''): ?>
                <div class="col-md-6">
                    <h5 class="fw-bold mb-2 text-danger"><i class="bi bi-x-circle me-2"></i><?= t('Tidak Termasuk') ?></h5>
                    <ul class="small mb-0"><?php foreach (preg_split('/\r?\n/', $excTxt) as $ln): $ln = trim($ln); if ($ln === '') continue; ?>
                        <li><?= e(ltrim($ln, '-•* ')) ?></li><?php endforeach; ?>
                    </ul>
                </div>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <?php $notesTxt = tContent($tour, 'important_notes'); ?>
            <?php if ($notesTxt !== ''): ?>
            <!-- Catatan Penting -->
            <h5 class="fw-bold mt-4 mb-2"><i class="bi bi-exclamation-triangle me-2"></i><?= t('Catatan Penting') ?></h5>
            <ul class="small text-muted mb-4"><?php foreach (preg_split('/\r?\n/', $notesTxt) as $ln): $ln = trim($ln); if ($ln === '') continue; ?>
                <li><?= e(ltrim($ln, '-•* ')) ?></li><?php endforeach; ?>
            </ul>
            <?php endif; ?>

            <!-- [HIDDEN] Peta Lokasi — dihide sementara, jangan dihapus
            <h5 class="fw-bold mt-4 mb-3"><i class="bi bi-geo-alt me-2"></i><?= t('Lokasi') ?></h5>
            <div class="rounded-3 overflow-hidden mb-4 border" data-testid="tour-map">
                <?php
                    $mapKw = urlencode(preg_replace('/\d+[dD]\d+[nN]?/i', '', $tour['title']));
                    $lat = -6.2 + (crc32($tour['id']) % 1000) / 1000;
                    $lng = 106.8 + (crc32($tour['id'] + 999) % 1000) / 1000;
                    require_once 'includes/components/map-leaflet.php';
                    renderMap('tourMap', [
                        ['lat' => $lat, 'lng' => $lng, 'label' => tContent($tour, 'title'), 'price' => formatCurrencySpan($tour['price'], $tour['price_currency'] ?? 'IDR', 'IDR'), 'link' => null],
                    ], $lat, $lng, 5);
                ?>
            </div>
            -->

            <!-- Itinerary Accordion -->
            <?php if (count($itineraries) > 0): ?>
            <div class="d-flex align-items-center justify-content-between mt-5 mb-3">
                <h4 class="fw-bold mb-0"><i class="bi bi-journal-text me-2"></i><?= t('Itinerary') ?></h4>
                <div class="d-flex gap-2">
                <a href="tour-itinerary-pdf.php?slug=<?= e($tour['slug']) ?>&pdf_lang=<?= getCurrentLang() ?>" class="btn btn-sm btn-outline-primary" target="_blank" data-testid="pdf-download"><i class="bi bi-download me-1"></i><?= t('PDF') ?> (<?= strtoupper(getCurrentLang()) ?>)</a>
                <?php $otherLangs = array_filter(array_keys(getSupportedLanguages()), fn($l) => $l !== getCurrentLang()); ?>
                <?php foreach ($otherLangs as $ol): ?>
                <a href="tour-itinerary-pdf.php?slug=<?= e($tour['slug']) ?>&pdf_lang=<?= $ol ?>" class="btn btn-sm btn-outline-secondary" target="_blank"><?= t('PDF') ?> (<?= strtoupper($ol) ?>)</a>
                <?php endforeach; ?>
                </div>
            </div>
            <div class="accordion mb-4" id="itineraryAccordion">
                <?php foreach ($itineraries as $idx => $it): ?>
                <div class="accordion-item border-0 shadow-sm mb-3 rounded-3">
                    <h2 class="accordion-header">
                        <button class="accordion-button <?= $idx > 0 ? 'collapsed' : '' ?>" type="button" data-bs-toggle="collapse" data-bs-target="#itineraryDay<?= $idx ?>">
                            <strong><?= $it['day_number'] ?>. <?= e(tContent($it, 'title')) ?></strong>
                        </button>
                    </h2>
                    <div id="itineraryDay<?= $idx ?>" class="accordion-collapse collapse <?= $idx === 0 ? 'show' : '' ?>" data-bs-parent="#itineraryAccordion">
                        <div class="accordion-body">
                            <p><?= nl2br(e(tContent($it, 'description'))) ?></p>
                            <?php $itMeals = tContent($it, 'meals'); $itAcc = tContent($it, 'accommodation'); ?>
                            <?php if ($itMeals !== ''): ?>
                                <span class="badge bg-success me-1"><i class="bi bi-cup-hot"></i> <?= e($itMeals) ?></span>
                            <?php endif; ?>
                            <?php if ($itAcc !== ''): ?>
                                <span class="badge bg-info"><i class="bi bi-building"></i> <?= e($itAcc) ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <!-- Reviews -->
            <?php if (isset($_GET['review']) && $_GET['review'] === 'success'): ?>
                <div class="alert alert-success py-2"><?= t('Ulasan berhasil dikirim, terima kasih!') ?></div>
            <?php endif; ?>
            <h5 class="fw-bold mt-5 mb-3"><i class="bi bi-chat-square-text me-2"></i><?= t('Ulasan') ?></h5>
            <?php
                $revSort = ($_GET['rev_sort'] ?? 'new') === 'high' ? 'high' : 'new';
                $revStar = (int)($_GET['rev_star'] ?? 0);
                $reviews = getTourReviews($tour['id']);
                // Backlog #9: auto-generate terjemahan untuk review bahasa lain + fallback tampil
                require_once 'includes/review-translations.php';
                foreach ($reviews as &$rv) { rtGenerateForReview((int)$rv['id'], $rv['comment'], $rv['lang']); }
                unset($rv);
                // tambahkan review bahasa lain yang punya terjemahan ke $lang saat ini
                $otherLangStmt = db()->prepare("SELECT r.*, u.name AS user_name FROM reviews r JOIN users u ON u.id = r.user_id
                    WHERE r.tour_id = ? AND r.lang <> ? AND EXISTS (SELECT 1 FROM review_translations rt WHERE rt.review_id = r.id AND rt.lang = ?)");
                $otherLangStmt->execute([$tour['id'], getCurrentLang(), getCurrentLang()]);
                foreach ($otherLangStmt->fetchAll() as $orv) {
                    $orv['display_comment'] = rtDisplayText($orv, getCurrentLang());
                    $reviews[] = $orv;
                }
                if ($revSort === 'high') usort($reviews, fn($a, $b) => $b['rating'] <=> $a['rating']);
                if ($revStar >= 1 && $revStar <= 5) $reviews = array_values(array_filter($reviews, fn($r) => (int)$r['rating'] === $revStar));
                $realRating = getRealRating($tour['id']);
                $realCount = getReviewCount($tour['id']);
                // foto review
                $reviewImages = [];
                try {
                    $ri = db()->query("SELECT ri.review_id, ri.path FROM review_images ri JOIN reviews rv ON rv.id = ri.review_id WHERE rv.tour_id = " . (int)$tour['id']);
                    foreach ($ri as $im) $reviewImages[$im['review_id']][] = $im['path'];
                } catch (Throwable $e) {}
            ?>
            <?php if ($realCount > 0): ?>
                <div class="d-flex align-items-center gap-2 mb-3">
                    <span class="fs-4 fw-bold text-warning"><?= $realRating ?></span>
                    <span class="text-warning"><?= renderStars($realRating) ?></span>
                    <span class="text-muted small"><?= t('dari') ?> <?= $realCount ?> <?= t('ulasan') ?></span>
                </div>
                <?php
                // Distribusi bintang
                $dist = [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0];
                foreach ($reviews as $r) $dist[(int)$r['rating']] = ($dist[(int)$r['rating']] ?? 0) + 1;
                ?>
                <div class="row g-2 mb-3">
                    <?php foreach ($dist as $star => $n): $pct = $realCount ? (int)($n / $realCount * 100) : 0; ?>
                    <div class="col-md-2 col-4">
                        <a href="?rev_sort=<?= e($revSort) ?>&rev_star=<?= $star ?>" class="text-decoration-none d-block">
                            <div class="d-flex align-items-center gap-1 small <?= $revStar === $star ? 'fw-bold' : 'text-muted' ?>">
                                <span><?= $star ?>★</span>
                                <div class="progress flex-grow-1" style="height:6px;"><div class="progress-bar bg-warning" style="width:<?= $pct ?>%"></div></div>
                                <span><?= $n ?></span>
                            </div>
                        </a>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php
                // Sub-rating averages
                $subAvg = [];
                try {
                    $srStmt = db()->prepare("SELECT aspect, AVG(rating) AS avg_r, COUNT(*) AS cnt FROM review_subratings sr JOIN reviews r ON sr.review_id = r.id WHERE r.tour_id = ? GROUP BY aspect ORDER BY FIELD(aspect, 'cleanliness','location','staff','value','facilities','comfort')");
                    $srStmt->execute([(int)$tour['id']]);
                    $subAvg = $srStmt->fetchAll();
                } catch (Throwable $e) {}
                $subLabels = ['cleanliness' => t('Kebersihan'), 'location' => t('Lokasi'), 'staff' => t('Staff'), 'value' => t('Nilai'), 'facilities' => t('Fasilitas'), 'comfort' => t('Kenyamanan')];
                ?>
                <?php if (count($subAvg) > 0): ?>
                <div class="mb-3">
                    <small class="fw-semibold text-muted d-block mb-2"><?= t('Rating per Aspek') ?></small>
                    <?php foreach ($subAvg as $sa): ?>
                    <div class="d-flex align-items-center gap-2 mb-1">
                        <small class="text-muted" style="width:80px;"><?= t($subLabels[$sa['aspect']] ?? $sa['aspect']) ?></small>
                        <div class="progress flex-grow-1" style="height:6px;"><div class="progress-bar bg-warning" style="width:<?= (int)($sa['avg_r'] / 5 * 100) ?>%"></div></div>
                        <small class="text-muted" style="width:30px;"><?= number_format((float)$sa['avg_r'], 1) ?></small>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
                <div class="d-flex gap-2 mb-3">
                    <a href="?rev_sort=new&rev_star=<?= $revStar ?>" class="btn btn-sm <?= $revSort === 'new' ? 'btn-primary' : 'btn-outline-secondary' ?> rounded-pill"><?= t('Terbaru') ?></a>
                    <a href="?rev_sort=high&rev_star=<?= $revStar ?>" class="btn btn-sm <?= $revSort === 'high' ? 'btn-primary' : 'btn-outline-secondary' ?> rounded-pill"><?= t('Rating Tertinggi') ?></a>
                    <?php if ($revStar): ?><a href="?rev_sort=<?= e($revSort) ?>" class="btn btn-sm btn-outline-danger rounded-pill"><?= t('Reset Filter') ?></a><?php endif; ?>
                </div>
                <div class="row g-3 mb-4">
                <?php foreach ($reviews as $r): ?>
                    <div class="col-md-6">
                        <div class="card border-0 shadow-sm h-100">
                            <div class="card-body p-3">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <span class="fw-semibold small"><?= e($r['user_name']) ?></span>
                                    <span class="text-warning small"><?= renderStars($r['rating']) ?></span>
                                </div>
                                <p class="small text-muted mb-2"><?php if (isset($r['display_comment']) && $r['display_comment']['translated']): ?><span class="badge bg-info-subtle text-info me-1" data-testid="review-translated"><?= t('Diterjemahkan') ?></span><?php endif; ?><?= nl2br(e(isset($r['display_comment']) ? $r['display_comment']['text'] : $r['comment'])) ?></p>
                                <?php if (!empty($reviewImages[$r['id']])): ?>
                                <div class="d-flex gap-1 mb-2">
                                    <?php foreach ($reviewImages[$r['id']] as $img): ?>
                                        <a href="<?= e($img) ?>" class="glightbox" data-gallery="review-gallery" data-title="<?= e($r['user_name']) ?> - <?= t('Foto Ulasan') ?>">
                                            <img src="<?= e($img) ?>" style="width:60px;height:60px;object-fit:cover;" class="rounded lazy-image" alt="" loading="lazy">
                                        </a>
                                    <?php endforeach; ?>
                                </div>
                                <?php endif; ?>
                                <?php if (!empty($r['reply_text'])): ?>
                                <div class="bg-light rounded-3 p-2 mt-2">
                                    <small class="fw-semibold"><i class="bi bi-shield-check text-primary me-1"></i><?= siteName() ?></small>
                                    <p class="small mb-0"><?= nl2br(e($r['reply_text'])) ?></p>
                                </div>
                                <?php endif; ?>
                                <small class="text-muted" style="font-size: 10px;"><?= date('d M Y', strtotime($r['created_at'])) ?></small>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="text-muted small mb-4"><?= t('Belum ada ulasan untuk tour ini.') ?></p>
            <?php endif; ?>

            <!-- Review Form -->
            <?php if (isLoggedIn() && canReview($_SESSION['user_id'], $tour['id'])): ?>
                <div class="card border-0 shadow-sm mb-4 bg-light">
                    <div class="card-body p-3">
                        <h6 class="fw-semibold mb-2"><?= t('Tulis Ulasan') ?></h6>
                        <form method="POST" action="review-submit.php" enctype="multipart/form-data" data-submit-once>
                            <input type="hidden" name="tour_id" value="<?= $tour['id'] ?>">
                            <input type="hidden" name="slug" value="<?= e($tour['slug']) ?>">
                            <div class="mb-2">
                                <label class="form-label small fw-semibold"><?= t('Rating per Aspek') ?></label>
                                <?php $aspects = ['cleanliness' => 'Kebersihan', 'location' => 'Lokasi', 'staff' => 'Staff', 'value' => 'Nilai', 'facilities' => 'Fasilitas', 'comfort' => 'Kenyamanan']; ?>
                                <?php foreach ($aspects as $akey => $alabel): ?>
                                <div class="d-flex align-items-center gap-2 mb-1 rating-aspects">
                                    <small class="text-muted" style="width:90px;"><?= t($alabel) ?></small>
                                    <?php for ($s = 1; $s <= 5; $s++): ?>
                                    <label class="text-warning" style="cursor:pointer;font-size:14px;">
                                        <input type="radio" name="subrating[<?= $akey ?>]" value="<?= $s ?>" class="d-none" <?= $s === 5 ? 'checked' : '' ?>>
                                        <i class="bi bi-star-fill"></i>
                                    </label>
                                    <?php endfor; ?>
                                </div>
                                <?php endforeach; ?>
                            </div>
                            <div class="mb-2">
                                <label class="form-label small"><?= t('Rating') ?></label>
                                <div class="rating-input">
                                    <?php for ($i = 5; $i >= 1; $i--): ?>
                                    <input type="radio" name="rating" value="<?= $i ?>" id="star<?= $i ?>" <?= $i === 5 ? 'checked' : '' ?>>
                                    <label for="star<?= $i ?>" class="text-warning fs-5" style="cursor: pointer;"><i class="bi bi-star<?= $i === 5 ? '-fill' : '' ?>"></i></label>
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
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <!-- Sidebar Booking -->
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm mb-4 sticky-top" style="top: 80px; z-index: 100;">
                <div class="card-body">
                    <div class="d-flex align-items-center gap-2 small mb-2">
                        <?= renderStars($realR) ?>
                        <span class="text-muted">(<?= $realC ?> <?= t('ulasan') ?>)</span>
                    </div>
                    <?php $diskon = getDiskonPersen($tour); ?>
                    <?php $flashDetail = getFlashSalePrice((float)$tour['price'], 'tour', (int)$tour['id']); ?>
                    <h4 class="fw-bold text-primary mb-0" data-testid="detail-price"><?= formatCurrencySpan($flashDetail['price'], $tour['price_currency'] ?? 'IDR', 'IDR') ?></h4>
                    <?php if ($flashDetail['flash']): ?>
                    <div class="mb-1">
                        <small class="text-decoration-line-through text-muted"><?= formatCurrencySpan($tour['price'], $tour['price_currency'] ?? 'IDR', 'IDR') ?></small>
                        <span class="badge bg-danger">-<?= (int)$flashDetail['flash']['discount_percent'] ?>%</span>
                        <span class="badge bg-warning text-dark"><i class="bi bi-lightning-charge"></i> <?= t('Flash Sale') ?></span>
                        <?php if ($flashDetail['flash']['stock_limit'] !== null): ?><small class="d-block text-danger"><?= t('Sisa') ?> <?= max(0, (int)$flashDetail['flash']['stock_limit'] - (int)$flashDetail['flash']['sold_count']) ?> <?= t('slot') ?></small><?php endif; ?>
                        <small class="d-block text-muted flash-countdown" data-deadline="<?= e(date('c', strtotime($flashDetail['flash']['ends_at']))) ?>" data-testid="detail-countdown"></small>
                    </div>
                    <?php endif; ?>
                    <?php if ($diskon > 0 && !$flashDetail['flash'] && (float)$tour['original_price'] > (float)$tour['price']): ?>
                        <small class="text-decoration-line-through text-muted"><?= formatCurrencySpan($tour['original_price'], 'IDR') ?></small>
                        <span class="badge bg-danger ms-1">-<?= $diskon ?>%</span>
                    <?php endif; ?>
                    <p class="text-muted">/ <?= t('orang') ?></p>

                    <?php
                    $resPrice = null;
                    if (isLoggedIn()) {
                        $resPrice = getResellerTourPrice((int)$tour['id']);
                    }
                    ?>
                    <?php if ($resPrice): ?>
                    <div class="alert alert-info py-2 mb-3 small" data-testid="reseller-price">
                        <i class="bi bi-tag me-1"></i>
                        <strong><?= t('Harga Reseller') ?>:</strong> <?= formatCurrencySpan($resPrice['price'], 'IDR') ?><?= t('/pax') ?>
                        (<?= t('Min') ?> <?= $resPrice['min_pax'] ?> <?= t('pax') ?>)
                        <a href="reseller-booking.php?tour_id=<?= $tour['id'] ?>" class="btn btn-sm btn-info text-white ms-2"><?= t('Booking Reseller') ?></a>
                    </div>
                    <?php endif; ?>

                    <!-- Price Alert -->
                    <?php if (isLoggedIn()): ?>
                    <div class="mb-3">
                        <button type="button" class="btn btn-outline-warning btn-sm w-100" data-bs-toggle="modal" data-bs-target="#priceAlertModal" id="priceAlertBtn">
                            <i class="bi bi-bell me-1"></i><?= t('Set Price Alert') ?>
                        </button>
                    </div>
                    <?php else: ?>
                    <div class="mb-3">
                        <a href="login.php?redirect=<?= urlencode('tour-detail.php?slug=' . e($tour['slug'])) ?>" class="btn btn-outline-warning btn-sm w-100">
                            <i class="bi bi-bell me-1"></i><?= t('Login untuk Set Price Alert') ?>
                        </a>
                    </div>
                    <?php endif; ?>

                    <!-- Harga per tanggal (price_calendar) -->
                    <?php if (!empty($priceCalendar)): ?>
                    <div class="mb-3 p-2 rounded border bg-light" id="priceDatePicker">
                        <label class="form-label small fw-semibold mb-1" for="datePriceInput"><?= t('Cek Harga per Tanggal') ?></label>
                        <?php renderDatePicker(['id' => 'datePriceInput', 'cls' => 'form-control form-control-sm', 'noName' => true, 'bare' => true, 'months' => 2, 'min' => !empty($priceCalendar) ? $priceCalendar[0]['date'] : 'today', 'prices' => $priceCalendar, 'priceBase' => (float)$tour['price'], 'priceCurrency' => $tour['price_currency'] ?? 'IDR', 'resultId' => 'datePriceResult', 'resultBaseLabel' => t('Harga normal')]); ?>
                        <div class="small mt-1" id="datePriceResult" aria-live="polite"></div>
                    </div>
                    <?php endif; ?>

                    <!-- Pilih Tanggal -->
                    <?php if (count($tourDates) > 0): ?>
                    <style>
                        .date-item--link{cursor:pointer; transition:background-color .15s}
                        .date-item--link:hover{background-color:var(--bs-tertiary-bg)}
                        .date-item.active{background-color:var(--bs-primary-bg-subtle)}
                    </style>
                    <hr>
                    <h6 class="fw-semibold"><?= t('Jadwal Keberangkatan') ?></h6>
                    <div class="mb-3">
                        <?php foreach ($tourDates as $td): ?>
                            <?php $sisa = getSisaSlot($td['id']); ?>
                            <div class="d-flex justify-content-between align-items-center py-2 border-bottom date-item<?= $sisa > 0 ? ' date-item--link' : ' opacity-50' ?>" data-date="<?= $td['departure_date'] ?>"<?= $sisa > 0 ? ' data-selectable="1"' : '' ?>>
                                <div>
                                    <strong><?= formatDate($td['departure_date']) ?></strong>
                                    <span class="d-block small text-muted"><?= formatDate($td['return_date']) ?></span>
                                </div>
                                <div class="text-end">
                                    <span class="d-block small fw-semibold text-primary"><?= formatCurrencySpan($effectivePrices[$td['departure_date']] ?? getFlashSalePrice((float)$tour['price'], 'tour', (int)$tour['id'])['price'], $tour['price_currency'] ?? 'IDR') ?></span>
                                    <span class="badge <?= $sisa > 0 ? 'bg-success' : 'bg-danger' ?>">
                                        <?= $sisa > 0 ? "$sisa " . t('slot') : t('Penuh') ?>
                                    </span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <!-- Form Booking -->
                    <hr>
                    <h6 class="fw-semibold"><?= t('Booking Sekarang') ?></h6>
                    <?php if ($bookingError): ?>
                        <div class="alert alert-danger py-2 small"><?= $bookingError ?></div>
                    <?php endif; ?>
                    <?php if ($bookingMessage): ?>
                        <div class="alert alert-success py-2 small"><?= $bookingMessage ?></div>
                    <?php endif; ?>
                    <form method="POST" enctype="multipart/form-data" id="tourBookingForm" data-submit-once>
                        <input type="hidden" name="form_submitted" value="1">
                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                        <?php $totalSisa = 0; foreach ($tourDates as $td) { $totalSisa += max(0, getSisaSlot($td['id'])); } ?>
                        <?php if ($totalSisa >= 1): ?>
                        <div class="mb-2">
                            <label class="form-label small"><?= t('Pilih Tanggal') ?></label>
                            <?php if (count($tourDates) > 0): ?>
                            <div class="mb-2 p-2 rounded border bg-light" id="bookingCalendar">
                                <label class="form-label small fw-semibold mb-1"><?= t('Kalender Ketersediaan') ?></label>
                                <?php
                                $calPrices = [];
                                $calDateIds = [];
                                foreach ($tourDates as $td) {
                                    $sisa = getSisaSlot($td['id']);
                                    if ($sisa > 0) {
                                        $calPrices[$td['departure_date']] = $effectivePrices[$td['departure_date']] ?? getFlashSalePrice((float)$tour['price'], 'tour', (int)$tour['id'])['price'];
                                        $calDateIds[$td['departure_date']] = (int)$td['id'];
                                    }
                                }
                                $calPriceCalendar = array_map(fn($d, $p) => ['date' => $d, 'price' => $p], array_keys($calPrices), $calPrices);
                                renderDatePicker(['id' => 'bookingDateCal', 'cls' => 'form-control form-control-sm', 'noName' => true, 'bare' => true, 'months' => 2, 'min' => !empty($calPriceCalendar) ? $calPriceCalendar[0]['date'] : 'today', 'enable' => array_column($calPriceCalendar, 'date'), 'prices' => $calPriceCalendar, 'priceBase' => (float)$tour['price'], 'priceCurrency' => $tour['price_currency'] ?? 'IDR', 'resultId' => 'bookingDateResult', 'resultBaseLabel' => t('Pilih tanggal di kalender'), 'onChange' => 'onBookingDateSelect']);
                                ?>
                                <input type="hidden" name="tour_date_id" id="tourDateId" value="">
                                <div class="small mt-1" id="bookingDateResult" aria-live="polite"></div>
                                <div class="small text-danger mt-1 d-none" id="bookingDateError"><?= t('Pilih tanggal keberangkatan.') ?></div>
                            </div>
                            <?php endif; ?>
                        </div>
                        <?php if (isLoggedIn()): ?>
                        <div class="mb-2 d-none" id="savedProfileWrap">
                            <label class="form-label small"><?= t('Gunakan Profil Tersimpan') ?></label>
                            <select id="passengerSelect" class="form-select form-select-sm" onchange="fillPassenger(this)">
                                <option value=""><?= t('-- Pilih Profil --') ?></option>
                            </select>
                        </div>
                        <?php endif; ?>
                        <div class="mb-2">
                            <label class="form-label small"><?= t('Nama Lengkap') ?></label>
                            <input type="text" name="name" class="form-control form-control-sm" id="bookingName" required>
                        </div>
                        <?php
                        $bookingEmailDefault = '';
                        if (isLoggedIn()) {
                            $_u = getUser();
                            if ($_u) {
                                $_hp = db()->prepare("SELECT COUNT(*) FROM passenger_profiles WHERE user_id = ?");
                                $_hp->execute([(int)$_SESSION['user_id']]);
                                if ((int)$_hp->fetchColumn() === 0) $bookingEmailDefault = (string)$_u['email'];
                            }
                        }
                        ?>
                        <div class="mb-2">
                            <label class="form-label small"><?= t('Email') ?></label>
                            <input type="email" name="email" id="bookingEmail" class="form-control form-control-sm" placeholder="<?= e(t('email@contoh.com')) ?>" value="<?= e($bookingEmailDefault) ?>" required>
                        </div>
                        <div class="mb-2">
                            <label class="form-label small"><?= t('No. WhatsApp') ?></label>
                            <input type="text" name="phone" class="form-control form-control-sm" id="bookingPhone" placeholder="0812xxxx" required>
                        </div>
                        <div class="mb-2">
                            <label class="form-label small"><?= t('Jumlah Peserta') ?></label>
                            <input type="number" name="participants" class="form-control form-control-sm" min="1" max="<?= (int)$tour['max_participants'] ?>" value="1" data-testid="input-participants" required>
                        </div>
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="checkbox" name="self_included" value="1" id="selfIncludedTour" checked>
                            <label class="form-check-label small" for="selfIncludedTour">
                                <i class="bi bi-person-check me-1"></i><?= t('Saya ikut tour ini') ?>
                                <span class="d-block text-muted"><?= t('Nama Anda otomatis jadi peserta pertama.') ?></span>
                            </label>
                        </div>
                        <div class="mb-3">
                            <button type="button" class="btn btn-outline-primary btn-sm w-100" id="paxDataBtn" data-testid="open-pax-modal">
                                <i class="bi bi-people me-1"></i><?= t('Isi Data Peserta') ?> <span class="badge bg-secondary ms-1" id="paxDataCount">1</span>
                            </button>
                            <div class="form-text" id="paxDataHint"><?= t('Lengkapi nama setiap peserta. Foto paspor opsional — boleh menyusul, tidak memblokir pemesanan.') ?></div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small"><?= t('Catatan (opsional)') ?></label>
                            <textarea name="notes" class="form-control form-control-sm" rows="2"></textarea>
                        </div>
                        <?php $insIncluded = stripos((string)tContent($tour,'includes'), 'asuransi') !== false || stripos((string)tContent($tour,'description'), 'asuransi') !== false || !empty($tour['best_seller']) && stripos((string)tContent($tour,'includes'), 'proteksi') !== false; ?>
                        <?php if ($insIncluded): ?><div class="alert alert-success py-2 small mb-3" data-testid="insurance-included"><i class="bi bi-shield-check me-1"></i><?= t('Asuransi perjalanan sudah termasuk dalam paket ini.') ?></div><?php else: ?>
                        <div class="form-check mb-3" data-testid="insurance-option">
                            <input class="form-check-input" type="checkbox" name="add_insurance" value="1" id="addInsuranceTour">
                            <label class="form-check-label small" for="addInsuranceTour">
                                <i class="bi bi-shield-check text-success me-1"></i><?= t('Tambah Asuransi Perjalanan') ?> (+3%)
                                <span class="d-block text-muted"><?= t('Perlindungan pembatalan, keterlambatan, dan kehilangan barang.') ?></span>
                            </label>
                        </div>
                        <?php endif; ?>
                        <?php
                        $formBasePrice = (float)($tour['price']);
                        $formCurrency = $tour['price_currency'] ?? 'IDR';
                        ?>
                        <div class="border rounded p-2 mb-3 bg-light small" data-testid="booking-summary">
                            <div class="d-flex justify-content-between"><span><?= t('Subtotal') ?></span><span id="sumBase"><?= formatCurrency($formBasePrice, getActiveCurrency(), $formCurrency) ?></span></div>
                            <div class="d-flex justify-content-between text-success d-none" id="sumGroupRow"><span><?= t('Diskon Grup') ?> <span id="sumGroupPct"></span></span><span id="sumGroup">-Rp 0</span></div>
                            <div class="d-flex justify-content-between text-success d-none" id="sumCorporateRow"><span><?= t('Diskon korporat') ?> <span id="sumCorporatePct"></span></span><span id="sumCorporate">-Rp 0</span></div>
                            <div class="d-flex justify-content-between text-success d-none" id="sumPromoRow"><span><?= t('Diskon promo') ?></span><span id="sumPromo">-Rp 0</span></div>
                            <div class="d-flex justify-content-between text-secondary d-none" id="sumBufferRow"><span><?= t('Service charge') ?> <span id="sumBufferPct"></span></span><span id="sumBuffer">+Rp 0</span></div>
                            <div class="d-flex justify-content-between text-success d-none" id="sumPointsRow"><span><?= t('Poin') ?></span><span id="sumPoints">-Rp 0</span></div>
                            <div class="d-flex justify-content-between text-success d-none" id="sumWalletRow"><span><?= t('Saldo') ?></span><span id="sumWallet">-Rp 0</span></div>
                            <div class="d-flex justify-content-between text-success d-none" id="sumInsRow" data-testid="insurance-row"><span><?= t('Asuransi perjalanan') ?> (3%)</span><span id="sumIns">Rp 0</span></div>
                            <hr class="my-1">
                            <div class="d-flex justify-content-between fw-bold"><span><?= t('Total') ?></span><span id="sumTotal" data-testid="summary-total"><?= formatCurrency($formBasePrice, getActiveCurrency(), $formCurrency) ?></span></div>
                        </div>
                        <?php $corporatePct = isLoggedIn() ? getCorporateDiscount((int)$_SESSION['user_id']) : 0.0; ?>
                        <?php if (!empty($_SESSION['user_id'])): require_once 'includes/wallet.php'; $walletBal = getWalletBalance($_SESSION['user_id']); else: $walletBal = 0; endif; ?>
                        <script>
                        (function () {
                            var loc = (window.I18N && window.I18N.locale) || 'id-ID';
                            var fromCurrency = <?= json_encode($formCurrency) ?>;
                            var fmt = function (n) {
                                var cs = window.CurrencySwitcher;
                                if (cs && typeof cs.convert === 'function' && typeof cs.format === 'function') {
                                    var cur = cs.currentCurrency || fromCurrency;
                                    return cs.format(cs.convert(n, fromCurrency, cur), cur);
                                }
                                return 'Rp ' + Math.round(n).toLocaleString(loc);
                            };
                            var dateIds = <?= json_encode($calDateIds ?? []) ?>;
                            var datePrices = <?= json_encode($calPrices ?? []) ?>;
                            var paxEl = document.querySelector('input[name="participants"]');
                            var insEl = document.getElementById('addInsuranceTour');
                            var ptsEl = document.getElementById('usePointsTour');
                            var walletEl = document.getElementById('useWalletTour');
                            var base = <?= json_encode($formBasePrice) ?>;
                            var unitPrice = base;
                            var corporatePct = <?= json_encode($corporatePct) ?>;
                            var pointsValue = 100 * 100; // 100 point = Rp 10.000 (maks, sinkron dgn backend)
                            var walletBal = <?= json_encode($walletBal) ?>;
                            var promoDiscount = 0;
                            var bufferPct = <?= json_encode(getFxBufferPct()) ?>;
                            var currentSubtotal = base;
                            function recalc() {
                                var pax = Math.max(1, parseInt(paxEl && paxEl.value, 10) || 1);
                                var gross = unitPrice * pax;
                                currentSubtotal = gross;

                                // Group discount (tiered)
                                var groupPct = 0;
                                if (pax >= 20) groupPct = 15;
                                else if (pax >= 10) groupPct = 10;
                                else if (pax >= 5) groupPct = 5;
                                var groupDiscount = gross * groupPct / 100;
                                var after = gross - groupDiscount;

                                // Corporate discount (%)
                                var corporateAmount = corporatePct > 0 ? after * corporatePct / 100 : 0;
                                after -= corporateAmount;
                                // Promo code
                                var promoAmount = Math.min(promoDiscount, Math.max(0, after));
                                after -= promoAmount;
                                // FX buffer (global, %) — sinkron dgn backend
                                var bufferAmount = bufferPct > 0 ? after * bufferPct / 100 : 0;
                                after += bufferAmount;
                                // Points (maks 100 point)
                                var ptsDeduct = 0;
                                if (ptsEl && ptsEl.checked) {
                                    ptsDeduct = Math.min(pointsValue, after);
                                    after -= ptsDeduct;
                                }
                                // Wallet (TravelPoints)
                                var walletDeduct = 0;
                                if (walletEl && walletEl.checked) {
                                    walletDeduct = Math.min(walletBal, after);
                                    after -= walletDeduct;
                                }
                                after = Math.max(0, after);
                                // Asuransi 3% dari total setelah semua diskon (sinkron dgn backend)
                                var premi = insEl && insEl.checked ? Math.round(after * 0.03 / 100) * 100 : 0;
                                document.getElementById('sumBase').textContent = fmt(gross);
                                document.getElementById('sumGroupPct').textContent = groupPct > 0 ? '(' + groupPct + '%)' : '';
                                document.getElementById('sumGroup').textContent = '-' + fmt(groupDiscount);
                                document.getElementById('sumGroupRow').classList.toggle('d-none', groupPct === 0);
                                document.getElementById('sumCorporatePct').textContent = corporateAmount > 0 ? '(' + corporatePct + '%)' : '';
                                document.getElementById('sumCorporate').textContent = '-' + fmt(corporateAmount);
                                document.getElementById('sumCorporateRow').classList.toggle('d-none', corporateAmount === 0);
                                document.getElementById('sumPromo').textContent = '-' + fmt(promoAmount);
                                document.getElementById('sumPromoRow').classList.toggle('d-none', promoAmount === 0);
                                document.getElementById('sumBufferPct').textContent = bufferPct > 0 ? '(' + bufferPct + '%)' : '';
                                document.getElementById('sumBuffer').textContent = '+' + fmt(bufferAmount);
                                document.getElementById('sumBufferRow').classList.toggle('d-none', bufferAmount === 0);
                                document.getElementById('sumPoints').textContent = '-' + fmt(ptsDeduct);
                                document.getElementById('sumPointsRow').classList.toggle('d-none', ptsDeduct === 0);
                                document.getElementById('sumWallet').textContent = '-' + fmt(walletDeduct);
                                document.getElementById('sumWalletRow').classList.toggle('d-none', walletDeduct === 0);
                                document.getElementById('sumIns').textContent = fmt(premi);
                                document.getElementById('sumInsRow').classList.toggle('d-none', premi === 0);
                                document.getElementById('sumTotal').textContent = fmt(after + premi);
                            }
                            window.onBookingDateSelect = function (dateStr) {
                                var hid = document.getElementById('tourDateId');
                                var errEl = document.getElementById('bookingDateError');
                                if (dateIds[dateStr]) {
                                    if (hid) hid.value = dateIds[dateStr];
                                    unitPrice = parseFloat(datePrices[dateStr]) || base;
                                } else {
                                    if (hid) hid.value = '';
                                    unitPrice = base;
                                }
                                if (errEl) errEl.classList.add('d-none');
                                recalc();
                                highlightDateItems();
                            };
                            function highlightDateItems() {
                                var hid = document.getElementById('tourDateId');
                                var val = hid ? hid.value : '';
                                document.querySelectorAll('.date-item').forEach(function (el) {
                                    var on = val && dateIds[el.dataset.date] && String(dateIds[el.dataset.date]) === String(val);
                                    el.classList.toggle('active', !!on);
                                });
                            }
                            window.selectTourDate = function (dateStr) {
                                if (!dateIds[dateStr]) return;
                                var cal = document.getElementById('bookingDateCal');
                                if (cal) {
                                    cal.value = dateStr;
                                    if (cal._flatpickr && cal._flatpickr.setDate) { try { cal._flatpickr.setDate(dateStr, false); } catch (e) {} }
                                }
                                window.onBookingDateSelect(dateStr);
                                highlightDateItems();
                            };
                            window.applyTourPromo = function () {
                                var input = document.getElementById('promoCodeTour');
                                var result = document.getElementById('promoResultTour');
                                if (!input || !result) return;
                                var code = input.value.trim();
                                if (!code) { result.textContent = I18N.t('Masukkan kode promo'); return; }
                                result.textContent = I18N.t('Memeriksa kode promo...');
                                result.className = 'klook-promo-result small mt-1 text-muted';
                                fetch('apply-promo-ajax.php', {
                                    method: 'POST',
                                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                                    body: 'code=' + encodeURIComponent(code) + '&subtotal=' + encodeURIComponent(currentSubtotal)
                                })
                                .then(function (r) { return r.json(); })
                                .then(function (d) {
                                    if (d.success) {
                                        promoDiscount = parseFloat(d.discount) || 0;
                                        result.innerHTML = '<i class="bi bi-check-circle-fill text-success me-1"></i>' + d.message +
                                            ' ' + I18N.t('Diskon:') + ' <strong>' + fmt(promoDiscount) + '</strong>';
                                        result.className = 'klook-promo-result small mt-1 text-success';
                                    } else {
                                        promoDiscount = 0;
                                        result.innerHTML = '<i class="bi bi-x-circle-fill text-danger me-1"></i>' + (d.message || I18N.t('Kode promo tidak valid'));
                                        result.className = 'klook-promo-result small mt-1 text-danger';
                                    }
                                    recalc();
                                })
                                .catch(function () { result.textContent = I18N.t('Terjadi kesalahan. Coba lagi nanti.'); });
                            };
                            var vMsg = {
                                nameMin: <?= json_encode(t('Nama minimal 3 karakter')) ?>,
                                nameDigits: <?= json_encode(t('Nama tidak boleh mengandung angka')) ?>,
                                phoneBad: <?= json_encode(t('No. WhatsApp tidak valid (format: 08xxxxxxxxxx)')) ?>,
                                emailReq: <?= json_encode(t('Email harus diisi')) ?>,
                                emailBad: <?= json_encode(t('Email tidak valid')) ?>,
                                paxName: <?= json_encode(t('Nama penumpang')) ?>,
                                paxRequired: <?= json_encode(t('wajib diisi')) ?>,
                                passport: <?= json_encode(t('Foto paspor peserta')) ?>,
                                passportRequired: <?= json_encode(t('wajib diupload')) ?>
                            };
                            function validateBookingForm() {
                                var errs = [];
                                var firstEl = null;
                                function add(msg, el) { errs.push(msg); if (!firstEl && el) firstEl = el; }
                                var nameEl = document.getElementById('bookingName');
                                var name = nameEl ? nameEl.value.trim() : '';
                                if (name.length < 3) add(vMsg.nameMin, nameEl);
                                else if (/\d/.test(name)) add(vMsg.nameDigits, nameEl);
                                
                                var phoneEl = document.getElementById('bookingPhone');
                                var phone = phoneEl ? phoneEl.value.trim() : '';
                                if (!/^08\d{8,11}$/.test(phone)) add(vMsg.phoneBad, phoneEl);
                                var emailEl = document.getElementById('bookingEmail');
                                var email = emailEl ? emailEl.value.trim() : '';
                                if (!email) add(vMsg.emailReq, emailEl);
                                else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) add(vMsg.emailBad, emailEl);
                                var paxCount = Math.max(1, parseInt(paxEl && paxEl.value, 10) || 1);
                                var selfChk = document.getElementById('selfIncludedTour');
                                var selfIncl = !selfChk || selfChk.checked;
                                for (var i = 1; i <= paxCount; i++) {
                                    var pe = document.querySelector('input[name="pax_name_' + i + '"]');
                                    if (!(i === 1 && selfIncl) && (!pe || !pe.value.trim())) {
                                        add(vMsg.paxName + ' #' + i + ' ' + vMsg.paxRequired, pe);
                                    }
                                    // Paspor opsional (menyusul) — tidak memblokir demo/order
                                }
                                return { errs: errs, firstEl: firstEl };
                            }
                            var tourForm = document.getElementById('tourBookingForm');
                            if (tourForm) {
                                tourForm.addEventListener('submit', function (e) {
                                    var errEl = document.getElementById('bookingClientError');
                                    var dateErrEl = document.getElementById('bookingDateError');
                                    var hid = document.getElementById('tourDateId');
                                    var dateMissing = !hid || !hid.value;
                                    var res = validateBookingForm();
                                    if (dateMissing || res.errs.length) {
                                        e.preventDefault();
                                        if (dateErrEl) dateErrEl.classList.toggle('d-none', !dateMissing);
                                        if (errEl) {
                                            if (res.errs.length) {
                                                errEl.innerHTML = res.errs.map(function (m) { return '<div>' + m + '</div>'; }).join('');
                                                errEl.classList.remove('d-none');
                                            } else {
                                                errEl.classList.add('d-none');
                                            }
                                        }
                                        var target = dateMissing ? document.getElementById('bookingDateCal') : res.firstEl;
                                        if (target && target.scrollIntoView) target.scrollIntoView({ block: 'center', behavior: 'smooth' });
                                        if (target && target.focus) { try { target.focus(); } catch (er) {} }
                                    } else {
                                        if (errEl) errEl.classList.add('d-none');
                                        if (dateErrEl) dateErrEl.classList.add('d-none');
                                    }
                                }, true);
                                tourForm.addEventListener('change', function (e) {
                                    if (e.target && e.target.id === 'hasPromoTour') {
                                        var promoWrap = document.getElementById('promoWrapTour');
                                        if (promoWrap) promoWrap.classList.toggle('d-none', !e.target.checked);
                                        if (!e.target.checked) {
                                            var promoInput = document.getElementById('promoCodeTour');
                                            var promoRes = document.getElementById('promoResultTour');
                                            if (promoInput) promoInput.value = '';
                                            if (promoRes) { promoRes.textContent = ''; promoRes.className = 'klook-promo-result small mt-1'; }
                                            promoDiscount = 0;
                                            recalc();
                                        }
                                    }
                                });
                            }
                            document.querySelectorAll('.date-item[data-selectable="1"]').forEach(function (el) {
                                el.setAttribute('role', 'button');
                                el.setAttribute('tabindex', '0');
                                el.addEventListener('click', function () { window.selectTourDate(el.dataset.date); });
                                el.addEventListener('keydown', function (e) {
                                    if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); window.selectTourDate(el.dataset.date); }
                                });
                            });
                            if (paxEl) paxEl.addEventListener('input', recalc);
                            if (insEl) insEl.addEventListener('change', recalc);
                            if (ptsEl) ptsEl.addEventListener('change', recalc);
                            if (walletEl) walletEl.addEventListener('change', recalc);
                            document.addEventListener('currency:changed', recalc);
                            recalc();
                        })();
                        </script>
                        <?php $corporatePct = isLoggedIn() ? getCorporateDiscount((int)$_SESSION['user_id']) : 0.0; ?>
                        <?php if ($corporatePct > 0): ?>
                        <div class="alert alert-success py-2 small" data-testid="corporate-discount-note">
                            <i class="bi bi-building me-1"></i><?= t('Diskon korporat') ?> -<?= $corporatePct ?>% <?= t('diterapkan') ?>
                        </div>
                        <?php endif; ?>
                        <?php if (!empty($_SESSION['user_id'])): require_once 'includes/wallet.php'; $walletBal = getWalletBalance($_SESSION['user_id']); ?>
                            <?php if ($walletBal > 0): ?>
                            <?php $ptBal = $_SESSION['user_id'] ?? null ? getPointsBalance((int)$_SESSION['user_id']) : 0; ?>
                            <?php if ($ptBal >= 100): ?>
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="checkbox" name="use_points" value="1" id="usePointsTour">
                                <label class="form-check-label small" for="usePointsTour">
                                    <?= t('Gunakan') ?> 100 <?= t('points') ?> (<?= formatCurrencySpan(10000, 'IDR') ?> <?= t('diskon') ?>) · <?= t('Saldo') ?>: <?= $ptBal ?>
                                </label>
                            </div>
                            <?php endif; ?>
                            <div class="form-check mb-3">
                                <input class="form-check-input" type="checkbox" name="use_wallet" value="1" id="useWalletTour">
                                <label class="form-check-label small" for="useWalletTour">
                                    <?= t('Gunakan TravelPoints') ?> <strong><?= formatCurrencySpan($walletBal, 'IDR') ?></strong>
                                </label>
                            </div>
                            <?php endif; ?>
                        <?php endif; ?>
                        <?php if (isLoggedIn()): ?>
                        <div class="form-check mb-3">
                            <input class="form-check-input" type="checkbox" name="save_passenger" value="1" id="savePassengerTour">
                            <label class="form-check-label small" for="savePassengerTour">
                                <i class="bi bi-person-plus me-1"></i><?= t('Simpan sebagai profil penumpang') ?>
                            </label>
                        </div>
                        <?php endif; ?>
                        <?php if (isLoggedIn() && isReseller((int)($_SESSION['user_id'] ?? 0)) && $resPrice): ?>
                        <div class="alert alert-info py-2 small mb-2 d-flex justify-content-between align-items-center">
                            <span><i class="bi bi-wallet2 me-1"></i><?= t('Saldo Reseller') ?>: <strong><?= formatCurrencySpan(getResellerBalance((int)$_SESSION['user_id'])) ?></strong></span>
                            <a href="reseller-booking.php?tour_id=<?= $tour['id'] ?>" class="btn btn-sm btn-info text-white"><?= t('Bayar dari Saldo') ?></a>
                        </div>
                        <?php endif; ?>
                        <div class="form-check mb-2">
                            <input class="form-check-input" type="checkbox" value="1" id="hasPromoTour">
                            <label class="form-check-label small" for="hasPromoTour">
                                <i class="bi bi-tag me-1"></i><?= t('Saya punya Kode promo') ?>
                            </label>
                        </div>
                        <div class="mb-3 d-none" id="promoWrapTour">
                            <label class="form-label small"><?= t('Kode Promo (opsional)') ?></label>
                            <div class="input-group input-group-sm">
                                <input type="text" name="promo_code" class="form-control klook-promo-input" placeholder="HEMAT10" id="promoCodeTour" autocomplete="off">
                                <button type="button" class="btn btn-outline-primary klook-promo-btn" onclick="applyTourPromo()"><?= t('Pakai') ?></button>
                            </div>
                            <div class="klook-promo-result small mt-1" id="promoResultTour"></div>
                        </div>
                        <div class="alert alert-danger py-2 small d-none" id="bookingClientError" role="alert"></div>
                        <button type="submit" class="btn btn-primary w-100 fw-semibold" id="bookingSubmitBtn"><?= t(abVariant('tour_cta_text') === 'B' ? 'Booking Sekarang — Gratis Batal' : 'Pesan Sekarang') ?></button>
                        <?php if (!isLoggedIn()): ?>
                        <div class="alert alert-warning py-2 small mt-2 mb-0"><i class="bi bi-info-circle me-1"></i><?= t('Anda booking sebagai tamu. Masuk akun untuk melacak booking.') ?></div>
                        <?php endif; ?>
                        <?php endif; ?>
                    <?php else: ?>
                    <div class="alert alert-warning py-2 small mb-0">
                        <i class="bi bi-exclamation-triangle me-1"></i> <?= t('Belum ada jadwal keberangkatan tersedia') ?>
                    </div>
                    <?php endif; ?>
                    </form>
                    <?php if ($totalSisa < 1 && !empty($tourDates)): ?>
                    <div class="alert alert-warning py-3 text-center mb-0">
                        <i class="bi bi-x-circle me-1"></i><?= t('Semua jadwal keberangkatan sudah penuh.') ?>
                        <div class="mt-2"><a href="tours.php" class="btn btn-sm btn-outline-primary"><?= t('Lihat Tour Lain') ?></a></div>
                    </div>
                    <!-- Waitlist Form (di luar #tourBookingForm agar tidak nested) -->
                    <div class="mt-3 p-3 rounded border bg-light">
                        <h6 class="fw-semibold mb-2"><i class="bi bi-bell me-1"></i><?= t('Join Waitlist') ?></h6>
                        <?php if ($waitlistMessage): ?>
                        <div class="alert alert-success py-2 small mb-2"><?= e($waitlistMessage) ?></div>
                        <?php endif; ?>
                        <?php if ($waitlistError): ?>
                        <div class="alert alert-danger py-2 small mb-2"><?= e($waitlistError) ?></div>
                        <?php endif; ?>
                        <p class="small text-muted mb-2"><?= t('Kami akan memberi tahu Anda jika ada slot yang tersedia.') ?></p>
                        <form method="POST" class="waitlist-form">
                            <input type="hidden" name="action" value="join_waitlist">
                            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                            <div class="mb-2">
                                <input type="text" name="waitlist_name" class="form-control form-control-sm" placeholder="<?= t('Nama Lengkap') ?>" required>
                            </div>
                            <div class="mb-2">
                                <input type="email" name="waitlist_email" class="form-control form-control-sm" placeholder="<?= t('Email') ?>" required>
                            </div>
                            <div class="mb-2">
                                <input type="text" name="waitlist_phone" class="form-control form-control-sm" placeholder="<?= t('No. WhatsApp') ?>" required>
                            </div>
                            <button type="submit" class="btn btn-warning btn-sm w-100"><?= t('Join Waitlist') ?></button>
                        </form>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>
<?php
$paxForm = 'tourBookingForm';
$paxCountSelector = 'input[name="participants"]';
$paxShowSelf = true;
$paxSelfChecked = true;
require __DIR__ . '/includes/components/pax-modal.php';
?>
<!-- Itinerary Builder (FOLLOW item 2) -->
<div class="modal fade" id="itinBuilderModal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title"><i class="bi bi-calendar-week me-2"></i><?= t('Simpan ke Itinerary Saya') ?></h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= t('Tutup') ?>"></button>
      </div>
      <div class="modal-body">
        <div id="itinLoginHint" class="alert alert-warning d-none">
          <?= t('Silakan') ?> <a href="login.php?redirect=tour-detail.php?id=<?= (int)$tour['id'] ?>"><?= t('Masuk') ?></a> <?= t('untuk menyimpan itinerary') ?>.
        </div>
        <div id="itinMain">
          <div class="input-group input-group-sm mb-2">
            <input type="text" class="form-control" id="itinTitle" placeholder="<?= t('Nama itinerary, mis: Trip Bali 3 Hari') ?>">
            <button class="btn btn-primary" id="itinCreateBtn" type="button"><?= t('Buat Itinerary') ?></button>
          </div>
          <div id="itinDays"></div>
          <div id="itinStatus" class="alert alert-danger py-1 small d-none mt-2" data-testid="itin-status"></div>
          <div class="input-group input-group-sm mt-2">
            <input type="text" class="form-control" id="itinItemTitle" placeholder="<?= t('Aktivitas, mis: Kintamani Tour 08:00') ?>">
            <button class="btn btn-outline-primary" id="itinAddItemBtn" type="button"><?= t('Tambah Item') ?></button>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<?php $siteFocus = 'tour'; require_once 'includes/homepage/trust.php'; ?>

<!-- Price Alert Modal — di luar kartu sticky (z-index) agar tidak tertutup modal-backdrop -->
<?php if (isLoggedIn()): ?>
<div class="modal fade" id="priceAlertModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" action="price-alert-ajax.php" id="priceAlertForm">
                <div class="modal-header">
                    <h6 class="modal-title fw-bold"><i class="bi bi-bell me-2"></i><?= t('Price Alert') ?></h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted mb-3"><?= t('Kami akan memberi tahu Anda jika harga turun ke target.') ?></p>
                    <input type="hidden" name="action" value="create">
                    <input type="hidden" name="item_type" value="tour">
                    <input type="hidden" name="item_id" value="<?= (int)$tour['id'] ?>">
                    <input type="hidden" name="currency" value="<?= e($tour['price_currency'] ?? 'IDR') ?>">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold"><?= t('Harga Target') ?></label>
                        <input type="number" name="target_price" class="form-control" min="1" step="1" required
                            placeholder="<?= t('Masukkan harga target') ?>"
                            value="<?= (int)($flashDetail['price'] * 0.9) ?>">
                        <small class="text-muted"><?= t('Harga saat ini') ?>: <?= formatCurrencySpan($flashDetail['price'], $tour['price_currency'] ?? 'IDR', 'IDR') ?></small>
                    </div>
                    <div class="alert d-none py-2 small mb-0" id="priceAlertMsg" role="status"></div>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="btn btn-warning" id="priceAlertSubmit"><?= t('Simpan Alert') ?></button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php endif; ?>
<?php require_once 'includes/footer-shared.php'; ?>

<script>
(function () {
  var tourId = <?= (int)$tour['id'] ?>;
  var tourTitle = <?= json_encode(tContent($tour, 'title')) ?>;
  var modalEl = document.getElementById('itinBuilderModal');
  var btn = document.createElement('button');
  btn.className = 'btn btn-outline-primary btn-sm rounded-pill px-3 mb-3';
  btn.innerHTML = '<i class="bi bi-calendar-plus me-1"></i><?= t('Simpan ke Itinerary') ?>';
  btn.setAttribute('data-bs-toggle', 'modal');
  btn.setAttribute('data-bs-target', '#itinBuilderModal');
  modalEl.parentNode.insertBefore(btn, modalEl);

  var currentItin = null, selectedDay = null;
  function itinStatus(show) {
    var el = document.getElementById('itinStatus');
    if (!el) return;
    el.textContent = show ? '<?= t('Terjadi kesalahan. Coba lagi.') ?>' : '';
    el.classList.toggle('d-none', !show);
  }
  function api(data, cb) {
    itinStatus(false);
    var xhr = new XMLHttpRequest();
    function fail() { itinStatus(true); cb(null, 0); }
    function ok(resp, status) {
      try { cb(JSON.parse(resp), status); } catch (e) { console.warn('itinerary-ajax parse error', e); fail(); }
    }
    if (data && data.action) {
      xhr.open('POST', 'itinerary-ajax.php');
      xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
      xhr.onload = function () { ok(xhr.responseText, xhr.status); };
      xhr.onerror = fail;
      xhr.send(new URLSearchParams(data));
    } else {
      var qs = data && data.itinerary_id ? '?action=get&itinerary_id=' + data.itinerary_id : '?action=list';
      xhr.open('GET', 'itinerary-ajax.php' + qs);
      xhr.onload = function () { ok(xhr.responseText, xhr.status); };
      xhr.onerror = fail;
      xhr.send();
    }
  }
  function esc(s) { var d = document.createElement('div'); d.textContent = s || ''; return d.innerHTML; }
  function loadDays(itinId) {
    api({ itinerary_id: itinId }, function (res) {
      if (!res) return;
      var rows = (res.itinerary && res.itinerary.days) || [];
      var byDay = {};
      rows.forEach(function (r) { (byDay[r.day_id] = byDay[r.day_id] || { day_number: r.day_number, items: [] }).items.push(r); });
      var html = '';
      Object.keys(byDay).forEach(function (k) {
        var d = byDay[k];
        html += '<div class="border rounded p-2 mb-2 itin-day" data-day="' + k + '"><strong><?= t('Hari') ?> ' + d.day_number + '</strong>';
        d.items.filter(function (i) { return i.item_id; }).forEach(function (i) {
          html += '<div class="d-flex justify-content-between align-items-center small"><span>' + (i.time_label ? '<span class="badge bg-secondary me-1">' + esc(i.time_label) + '</span>' : '') + esc(i.title) + '</span>' +
            '<button class="btn btn-sm btn-link text-danger p-0 itin-del" data-item="' + i.item_id + '" title="<?= t('Hapus') ?>">&times;</button></div>';
        });
        html += '</div>';
      });
      document.getElementById('itinDays').innerHTML = html;
      var firstDay = document.querySelector('#itinDays .itin-day');
      if (firstDay) firstDay.classList.add('border-primary');
      selectedDay = firstDay ? firstDay.getAttribute('data-day') : null;
      document.querySelectorAll('#itinDays .itin-day').forEach(function (el) {
        el.addEventListener('click', function () {
          document.querySelectorAll('#itinDays .itin-day').forEach(function (x) { x.classList.remove('border-primary'); });
          el.classList.add('border-primary');
          selectedDay = el.getAttribute('data-day');
        });
      });
      document.querySelectorAll('#itinDays .itin-del').forEach(function (el) {
        el.addEventListener('click', function (e) {
          e.stopPropagation();
          if (!confirm('<?= t('Hapus item ini dari itinerary?') ?>')) return;
          api({ action: 'delete_item', item_id: el.getAttribute('data-item') }, function (res) { if (res && res.ok) loadDays(currentItin); });
        });
      });
    });
  }
  document.getElementById('itinCreateBtn').addEventListener('click', function () {
    var btn = this;
    var title = document.getElementById('itinTitle').value.trim();
    if (!title || btn.disabled) return;
    btn.disabled = true;
    api({ action: 'create_itinerary', title: title }, function (res) {
      if (!res || !res.ok) { btn.disabled = false; return; }
      currentItin = res.itinerary_id;
      api({ itinerary_id: currentItin }, function (det) {
        var firstDay = det.itinerary && det.itinerary.days && det.itinerary.days.length ? det.itinerary.days[0].day_id : null;
        if (!firstDay) { btn.disabled = false; return; }
        api({ action: 'add_item', day_id: firstDay, title: tourTitle, item_type: 'tour', tour_id: tourId }, function (added) {
          btn.disabled = false;
          if (added) loadDays(currentItin);
        });
      });
    });
  });
  document.getElementById('itinAddItemBtn').addEventListener('click', function () {
    var btn = this;
    var title = document.getElementById('itinItemTitle').value.trim();
    if (!title || !selectedDay || btn.disabled) return;
    btn.disabled = true;
    api({ action: 'add_item', day_id: selectedDay, title: title, item_type: 'custom' }, function (res) {
      btn.disabled = false;
      if (!res || !res.ok) return;
      document.getElementById('itinItemTitle').value = '';
      loadDays(currentItin);
    });
  });
  modalEl.addEventListener('show.bs.modal', function () {
    var logged = <?= isset($_SESSION['user_id']) ? 'true' : 'false' ?>;
    document.getElementById('itinLoginHint').classList.toggle('d-none', logged);
    document.getElementById('itinMain').classList.toggle('d-none', !logged);
    if (logged) {
      api(null, function (res) {
        if (!res) return;
        var list = res.user_itineraries || [];
        if (list.length) { currentItin = list[0].id; loadDays(currentItin); }
      });
    }
  });
})();
</script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    if (typeof bootstrap === 'undefined') return;
    window._galleryModal = new bootstrap.Modal(document.getElementById('galleryModal'));
    window._galleryCarousel = new bootstrap.Carousel(document.getElementById('galleryCarousel'), { interval: false });
    var el = document.getElementById('galleryCarousel');
    if (el) {
        el.addEventListener('slid.bs.carousel', function(e) {
            updateDots(e.to);
        });
    }
});
function openGallery(index) {
    if (!window._galleryCarousel) return;
    window._galleryCarousel.to(index);
    window._galleryModal.show();
    updateDots(index);
}
function slideTo(index) {
    if (!window._galleryCarousel) return;
    window._galleryCarousel.to(index);
    updateDots(index);
}
function updateDots(index) {
    document.querySelectorAll('.gallery-dot').forEach(function(el, i) {
        el.style.opacity = i === index ? '1' : '0.6';
    });
}
// ===== Harga per tanggal ditangani komponen date-picker (resultId datePriceResult) =====
document.addEventListener('DOMContentLoaded', function() {
    var sel = document.querySelector('select[name="tour_date_id"]');
    if (sel) {
        var hint = document.createElement('div');
        hint.className = 'small text-primary fw-semibold mt-1';
        hint.setAttribute('data-testid', 'selected-date-price');
        sel.closest('.mb-2').appendChild(hint);
        var updSel = function() {
            var opt = sel.options[sel.selectedIndex];
            if (!opt || !opt.value) { hint.textContent = ''; return; }
            var txt = formatPriceLocal(parseFloat(opt.dataset.price), PRICE_CUR);
            if (opt.dataset.cal !== '1') txt += ' · ' + PRICE_CAL_LABEL;
            hint.textContent = txt;
        };
        sel.addEventListener('change', updSel);
        updSel();
    }
});
// ===== Passenger Profile Auto-fill =====
<?php if (isLoggedIn()): ?>
(function() {
    var sel = document.getElementById('passengerSelect');
    if (!sel) return;
    fetch('profile-ajax.php').then(function(r){return r.json()}).then(function(d){
        var profiles = d.profiles || [];
        if (profiles.length) {
            var wrap = document.getElementById('savedProfileWrap');
            if (wrap) wrap.classList.remove('d-none');
        }
        profiles.forEach(function(p){
            var opt = document.createElement('option');
            opt.value = JSON.stringify(p);
            opt.textContent = p.full_name + (p.passport_no ? ' ('+p.passport_no+')' : '');
            sel.appendChild(opt);
        });
    }).catch(function(e){ console.warn('profile fetch error', e); });
})();
function fillPassenger(sel) {
    if (!sel.value) return;
    try {
        var p = JSON.parse(sel.value);
        var nameEl = document.getElementById('bookingName');
        var phoneEl = document.getElementById('bookingPhone');
        var emailEl = document.getElementById('bookingEmail');
        if (nameEl) nameEl.value = p.full_name || '';
        if (phoneEl) phoneEl.value = p.phone || '';
        if (emailEl) emailEl.value = p.email || '';
    } catch(e) { console.warn('profile parse error', e); }
}
<?php endif; ?>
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
<script>
// Price alert: submit via AJAX agar user tidak diarahkan ke halaman JSON mentah.
document.addEventListener('DOMContentLoaded', function() {
    var form = document.getElementById('priceAlertForm');
    if (!form) return;
    var msg = document.getElementById('priceAlertMsg');
    var btn = document.getElementById('priceAlertSubmit');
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
                        var modal = bootstrap.Modal.getInstance(document.getElementById('priceAlertModal'));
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