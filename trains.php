<?php
require_once 'includes/config.php';
require_once 'includes/db.php';
require_once 'includes/functions.php';
require_once 'includes/kereta.php';

// Pencarian KAI memanggil API penyedia (bisa lambat) — beri waktu lebih.
@set_time_limit(60);

$pageTitle = t('Kereta');
$routeFrom = $_GET['from'] ?? '';
$routeTo = $_GET['to'] ?? '';
$date = $_GET['date'] ?? date('Y-m-d', strtotime('+3 days'));
$search = isset($_GET['search']);
$class = $_GET['class'] ?? '';
$sort = $_GET['sort'] ?? 'price';

$fromCities = array_values(array_unique(array_filter(db()->query("SELECT DISTINCT route_from FROM trains WHERE is_active = 1 ORDER BY route_from")->fetchAll(PDO::FETCH_COLUMN))));
// Chip "Jakarta Kota, Jakarta" dinormalisasi ke opsi nyata yang ada (Gambir) agar selected cocok persis.
$jkMap = ['jakarta kota' => 'Gambir', 'jakarta' => 'Gambir'];
$normCity = function ($v, array $cities) use ($jkMap) {
    $v = trim((string)$v);
    if ($v === '') return $v;
    if (in_array($v, $cities, true)) return $v;
    $key = strtolower(explode(',', $v)[0]);
    if (isset($jkMap[$key]) && in_array($jkMap[$key], $cities, true)) return $jkMap[$key];
    foreach ($cities as $c) { if (strtolower($c) === $key || stripos($c, $key) !== false) return $c; }
    return $v;
};
$routeFrom = $normCity($routeFrom, $fromCities);
$toCities = array_values(array_unique(array_filter(db()->query("SELECT DISTINCT route_to FROM trains WHERE is_active = 1 ORDER BY route_to")->fetchAll(PDO::FETCH_COLUMN))));
$routeTo = $normCity($routeTo, $toCities);
// Pilih stasiun yang paling tepat untuk nama kota: nama stasiun persis > kota persis > mengandung.
$findStationLabel = function (string $key) {
    global $KERETA_STATION_MAP;
    $key = strtolower(trim($key));
    if ($key === '') return '';
    $best = ''; $bestScore = -1;
    foreach ($KERETA_STATION_MAP as $lbl) {
        $parts = explode(' - ', $lbl, 2);
        $seg = explode(',', $parts[1] ?? '');
        $name = strtolower(trim($seg[0] ?? ''));
        $city = strtolower(trim($seg[1] ?? ''));
        $score = -1;
        if ($name === $key) $score = 3;
        elseif ($city === $key) $score = 2;
        elseif (str_contains($city, $key)) $score = 1;
        elseif (str_contains($name, $key)) $score = 0;
        if ($score > $bestScore) { $bestScore = $score; $best = $lbl; }
    }
    return $bestScore >= 0 ? $best : '';
};
$classes = db()->query("SELECT DISTINCT class FROM trains WHERE is_active = 1 AND class IS NOT NULL ORDER BY class")->fetchAll(PDO::FETCH_COLUMN);

$trains = [];
$keretaError = null;

if ($search && (!$routeFrom || !$routeTo)) {
    $keretaError = t('Stasiun asal dan tujuan wajib diisi. Pilih stasiun terlebih dahulu.');
}
if ($search && $routeFrom && $routeTo) {
    $fromCode = $KERETA_STATION_CODE_MAP[$routeFrom] ?? '';
    $toCode = $KERETA_STATION_CODE_MAP[$routeTo] ?? '';
    // Normalisasi kata kunci chip ("Jakarta Kota, Jakarta" → label stasiun penuh)
    if (!$fromCode) {
        $lbl = $findStationLabel(explode(',', $routeFrom)[0] ?? $routeFrom);
        if ($lbl) $fromCode = $KERETA_STATION_CODE_MAP[$lbl] ?? '';
    }
    if (!$toCode) {
        $lbl = $findStationLabel(explode(',', $routeTo)[0] ?? $routeTo);
        if ($lbl) $toCode = $KERETA_STATION_CODE_MAP[$lbl] ?? '';
    }

    if ($fromCode && $toCode) {
        $fromLabel = keretaStationLabel($fromCode);
        $toLabel = keretaStationLabel($toCode);
        $sess = keretaApiSession();
        $api = keretaApiSearch($sess, $fromLabel, $toLabel, $date, 1);
        if (!empty($api['schedules'])) {
            foreach ($api['schedules'] as $t) {
                $dt = $t['train_datetime'] ?? '';
                $dtParts = explode('-', $dt);
                $token = substr(md5($t['train_code'] . '|' . ($t['train_class'] ?? '') . '|' . ($t['train_subclass'] ?? '') . '|' . $dt), 0, 12);
                $_SESSION['kereta_sel'][$token] = [
                    'from' => $fromLabel,
                    'to' => $toLabel,
                    'date' => $date,
                    'code' => $t['train_code'],
                    'class' => $t['train_class'] ?? '',
                    'subclass' => $t['train_subclass'] ?? '',
                    'datetime' => $dt,
                    'name' => $t['train_name'] ?? '',
                    'fare' => $t['train_fare'] ?? '',
                    'seat' => (string)($t['train_seat'] ?? ''),
                ];
                $trains[] = [
                    'id' => 'kereta_' . md5($t['train_code'] . $dt),
                    'name' => $t['train_name'] ?? '',
                    'slug' => '',
                    'class' => $t['train_class'] ?? '',
                    'route_from' => $t['train_from'] ?? $fromLabel,
                    'route_to' => $t['train_to'] ?? $toLabel,
                    'departure_time' => trim($dtParts[0] ?? ''),
                    'arrival_time' => trim($dtParts[1] ?? ''),
                    'duration' => $t['train_duration'] ?? '',
                    'price' => (float)($t['train_fare'] ?? 0),
                    'price_currency' => 'IDR',
                    'is_kereta_api' => true,
                    'train_code' => $t['train_code'],
                    'book_token' => $token,
                    'seat' => (string)($t['train_seat'] ?? ''),
                ];
            }
        } else {
            $keretaError = isset($api['error']) ? t('Gagal memuat jadwal kereta. Coba lagi.') : t('Tidak ada jadwal kereta ditemukan untuk rute/tanggal ini.');
        }
    } else {
        $keretaError = t('Stasiun tidak ditemukan. Coba: Jakarta Kota, Bandung, Yogyakarta.');
    }
}

if (empty($trains) && !$search) {
    $sql = "SELECT * FROM trains WHERE is_active = 1";
    $params = [];
    $fbFrom = $routeFrom;
    $fbTo = $routeTo;
    if ($fbFrom && isset($fromCode) && $fromCode) { $fl = keretaStationLabel($fromCode); if ($fl) $fbFrom = preg_replace('/^\S+ - [^,]+/', '$0', $fl); $fbFrom = explode(' - ', $fl)[1] ?? $fbFrom; }
    if ($fbTo && isset($toCode) && $toCode) { $fl = keretaStationLabel($toCode); $fbTo = explode(' - ', $fl)[1] ?? $fbTo; }
    if ($fbFrom && $fbTo) {
        // Cocokkan token stasiun (mis. "Gambir, Jakarta" → Gambir) agar chip "Jakarta Kota" tetap kena
        $fromToken = trim(explode(',', explode(' - ', keretaStationLabel($fromCode ?? '') ?: $fbFrom)[1] ?? $fbFrom)[0]);
        $toToken = trim(explode(',', explode(' - ', keretaStationLabel($toCode ?? '') ?: $fbTo)[1] ?? $fbTo)[0]);
        $sql .= " AND (route_from LIKE ? OR route_from LIKE ?) AND (route_to LIKE ? OR route_to LIKE ?)";
        $params[] = "%$fromToken%";
        $params[] = "%$fbFrom%";
        $params[] = "%$toToken%";
        $params[] = "%$fbTo%";
    } elseif ($fbFrom) { $sql .= " AND route_from LIKE ?"; $params[] = "%$fbFrom%"; }
    if ($routeTo) { $sql .= " AND route_to LIKE ?"; $params[] = "%$routeTo%"; }
    if ($class) { $sql .= " AND class = ?"; $params[] = $class; }
    $sortCol = match($sort) { 'price' => 'price ASC', 'price_desc' => 'price DESC', 'name' => 'name ASC', 'duration' => 'duration ASC', default => 'price ASC' };
    $sql .= " ORDER BY $sortCol";
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $trains = $stmt->fetchAll();
}

require_once 'includes/components/breadcrumb.php';
require_once 'includes/components/hero-loader.php';
$heroSlides = getHeroSlides('train');
require_once 'includes/header-shared.php';
?>
<?php
$tsMode = 'train';
$tsAction = 'trains.php';
$tsFormId = 'trainSearchForm';
$tsAutocomplete = 'ajax/kereta-station-search.php';
$tsSearchClass = 'city-search';
$tsShowTrip = false;
$tsShowClass = true;
$tsShowMulti = false;
$tsShowCal = false;
$tsTitleB = t('Kereta');
$tsSub = t('Pesan tiket kereta — booking instan, harga terbaik.');
$tsProof = t('trains');
$tsError = empty($trains) ? $keretaError : null;
$tsChips = [
    ['l' => 'Jakarta → Bandung', 'u' => 'trains.php?from=' . urlencode('Jakarta Kota, Jakarta') . '&to=' . urlencode('Bandung, Bandung') . ''],
    ['l' => 'Jakarta → Yogyakarta', 'u' => 'trains.php?from=' . urlencode('Jakarta Kota, Jakarta') . '&to=' . urlencode('Yogyakarta, Yogyakarta') . ''],
    ['l' => 'Jakarta → Surabaya', 'u' => 'trains.php?from=' . urlencode('Jakarta Kota, Jakarta') . '&to=' . urlencode('Surabaya Gubeng, Surabaya') . ''],
];
$tsPhFrom = t('Stasiun asal');
$tsPhTo = t('Stasiun tujuan');
require __DIR__ . '/includes/homepage/transport-search.php';
?>
<?php if ($search): ?>
<section class="py-4">
    <div class="container">
        <?php renderBreadcrumb([['label' => t('Kereta'), 'url' => null]]); ?>

        <div class="row">
            <div class="col-lg-3 mb-3">
                <div class="card border-0 shadow-sm klook-filter-sidebar sticky-lg-top" style="top: 80px;">
                    <div class="card-body p-3">
                        <button class="btn btn-outline-primary btn-sm w-100 d-lg-none mb-2" type="button" data-bs-toggle="collapse" data-bs-target="#filterCollapse">
                            <i class="bi bi-funnel me-1"></i><?= t('Filter') ?>
                        </button>
                        <div class="collapse d-lg-block <?= $search ? 'show' : '' ?>" id="filterCollapse">
                            <form method="GET">
                                <?php foreach (['from'=>$routeFrom,'to'=>$routeTo,'date'=>$date,'passengers'=>($_GET['passengers'] ?? 1),'search'=>'1'] as $hk=>$hv): if ($hv !== '' && $hv !== null): ?><input type="hidden" name="<?= e($hk) ?>" value="<?= e($hv) ?>"><?php endif; endforeach; ?>
                                <h6 class="fw-semibold mb-2"><?= t('Dari') ?></h6>
                                <select name="from" class="form-select form-select-sm mb-3 auto-filter-select">
                                    <option value=""><?= t('Semua Kota') ?></option>
                                    <?php foreach ($fromCities as $c): ?>
                                        <option value="<?= e($c) ?>" <?= ($routeFrom === $c || strtok($routeFrom, ',') === strtok($c, ',') || (stripos($c, $routeFrom) !== false && $routeFrom !== '')) ? 'selected' : '' ?>><?= e($c) ?></option>
                                    <?php endforeach; ?>
                                </select>

                                <h6 class="fw-semibold mb-2"><?= t('Ke') ?></h6>
                                <select name="to" class="form-select form-select-sm mb-3 auto-filter-select">
                                    <option value=""><?= t('Semua Kota') ?></option>
                                    <?php foreach ($toCities as $c): ?>
                                        <option value="<?= e($c) ?>" <?= ($routeTo === $c || strtok($routeTo, ',') === strtok($c, ',') || (stripos($c, $routeTo) !== false && $routeTo !== '')) ? 'selected' : '' ?>><?= e($c) ?></option>
                                    <?php endforeach; ?>
                                </select>

                                <h6 class="fw-semibold mb-2"><?= t('Kelas') ?></h6>
                                <select name="class" class="form-select form-select-sm mb-3 auto-filter-select">
                                    <option value=""><?= t('Semua Kelas') ?></option>
                                    <?php foreach ($classes as $v): ?>
                                        <option value="<?= e($v) ?>" <?= $class === $v ? 'selected' : '' ?>><?= e(t($v)) ?></option>
                                    <?php endforeach; ?>
                                </select>

                                <h6 class="fw-semibold mb-2"><?= t('Urutkan') ?></h6>
                                <select name="sort" class="form-select form-select-sm auto-filter-select">
                                    <option value="price" <?= $sort === 'price' ? 'selected' : '' ?>><?= t('Harga Terendah') ?></option>
                                    <option value="price_desc" <?= $sort === 'price_desc' ? 'selected' : '' ?>><?= t('Harga Tertinggi') ?></option>
                                    <option value="name" <?= $sort === 'name' ? 'selected' : '' ?>><?= t('Nama') ?></option>
                                    <option value="duration" <?= $sort === 'duration' ? 'selected' : '' ?>><?= t('Durasi') ?></option>
                                </select>
                            </form>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-9">
                <?php if (count($trains) > 0): ?>
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <small class="text-muted"><?= count($trains) ?> <?= t('jadwal ditemukan') ?></small>
                </div>
                <?php if ($keretaError && $keretaError !== ($tsError ?? null)): ?>
                <div class="alert alert-warning py-2 small mb-3"><?= e($keretaError) ?></div>
                <?php endif; ?>
                <?php if (empty($trains)): ?><div class="alert alert-light border text-center py-4 empty-state-honest" data-testid="empty-state"><i class="bi bi-inbox fs-4 d-block mb-1"></i><?= t('Tidak ada jadwal kereta ditemukan untuk rute/tanggal ini.') ?></div><?php endif; ?>
                <div class="row g-3">
                    <?php foreach ($trains as $tr): ?>
                    <div class="col-md-6 col-lg-4">
                        <div class="card tour-card-klook border-0 shadow-sm h-100">
                            <?php if (!empty($tr['is_kereta_api'])): ?>
                            <div class="position-relative overflow-hidden rounded-top d-flex align-items-center justify-content-center bg-light" style="height: 160px;">
                                <i class="bi bi-train-front fs-1 text-primary"></i>
                                <span class="badge bg-primary position-absolute top-0 start-0 m-2 shadow-sm"><?= e(($tr['class'] ?? '') !== '' ? t($tr['class']) : t('Kelas tidak disebutkan')) ?></span>
                                <?php if (!empty($tr['seat'])): ?><span class="badge bg-success position-absolute top-0 end-0 m-2 shadow-sm"><?= t('Sisa') ?> <?= (int)$tr['seat'] ?></span><?php endif; ?>
                            </div>
                            <?php else: ?>
                            <div class="position-relative overflow-hidden rounded-top" style="height: 160px;">
                                <img src="https://images.unsplash.com/photo-1474487548417-781cb71495f3?auto=format&fit=crop&w=640&q=80" class="w-100 h-100" style="object-fit: cover;" alt="<?= e(tContent($tr, 'name')) ?>">
                                <span class="badge bg-primary position-absolute top-0 start-0 m-2 shadow-sm"><?= e(($tr['class'] ?? '') !== '' ? t($tr['class']) : t('Kelas tidak disebutkan')) ?></span>
                            </div>
                            <?php endif; ?>
                            <div class="card-body p-3 d-flex flex-column">
                                <h6 class="fw-semibold mb-1"><?= e(tContent($tr, 'name')) ?></h6>
                                <p class="small text-muted flex-grow-1 mb-2">
                                    <i class="bi bi-geo-alt me-1"></i><?= e($tr['route_from']) ?> → <?= e($tr['route_to']) ?>
                                    <br><i class="bi bi-clock me-1"></i><?= e(substr($tr['departure_time'], 0, 5)) ?> - <?= e(substr($tr['arrival_time'], 0, 5)) ?><?= (substr($tr['arrival_time'], 0, 5) < substr($tr['departure_time'], 0, 5)) ? ' <span class="badge bg-warning text-dark">+1</span>' : '' ?><?php if (!empty($tr['duration'])): ?> · <?= e(formatDuration($tr['duration'])) ?><?php endif; ?>
                                </p>
                                <div class="d-flex justify-content-between align-items-center pt-2 border-top mt-auto">
                                    <div>
                                        <span class="fw-bold text-primary"><?= formatCurrencySpan($tr['price'], $tr['price_currency'] ?? 'IDR') ?></span>
                                        <small class="d-block text-muted">/ <?= t('orang') ?></small>
                                    </div>
                                    <?php if (!empty($tr['is_kereta_api'])): ?>
                                    <a href="train-booking.php?sel=<?= e($tr['book_token']) ?>" class="btn btn-sm btn-primary rounded-pill px-3"><?= t('Pesan') ?></a>
                                    <?php else: ?>
                                    <a href="train-detail.php?slug=<?= e($tr['slug']) ?>" class="btn btn-sm btn-primary rounded-pill px-3"><?= t('Pesan') ?></a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php else: ?>
                <div class="text-center py-5">
                    <i class="bi bi-train-front fs-1 text-muted"></i>
                    <p class="mt-2 text-muted"><?= t('Tidak ada jadwal ditemukan.') ?></p>
                    <?php if ($keretaError): ?><p class="small text-muted"><?= e($keretaError) ?></p><?php endif; ?>
                    <p class="small text-muted"><?= e($routeFrom ?: '—') ?> → <?= e($routeTo ?: '—') ?> · <?= formatDate($date) ?></p>
                    <a href="trains.php" class="btn btn-primary rounded-pill px-4"><?= t('Reset Filter') ?></a>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>
<?php endif; ?>
<?php require_once 'includes/footer-shared.php'; ?>