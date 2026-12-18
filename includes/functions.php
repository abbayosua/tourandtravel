<?php
require_once __DIR__ . '/reseller.php';

/**
 * Format angka ke Rupiah
 */

if (!function_exists('voyageProofCount')) {
    function voyageProofCount($kind) {
        try {
            if ($kind === 'hotel') return number_format((int)db()->query("SELECT COUNT(*) FROM hotels WHERE is_active=1")->fetchColumn()) . ' ' . t('hotel');
            if ($kind === 'transport') {
                // Jangan pinjam angka booking tour: hitung booking transport nyata.
                $total = 0;
                foreach (['flight_bookings', 'train_bookings', 'ferry_bookings', 'pelni_bookings', 'transfer_bookings', 'rental_bookings'] as $tb) {
                    try { $total += (int)db()->query("SELECT COUNT(*) FROM $tb WHERE status IN ('confirmed','paid','completed')")->fetchColumn(); } catch (Throwable $e) {}
                }
                return number_format($total) . ' ' . t('pelanggan');
            }
            return number_format((int)db()->query("SELECT COUNT(*) FROM tours WHERE is_active=1")->fetchColumn()) . ' ' . t('paket tour');
        } catch (Throwable $e) { return ''; }
    }
}
if (!function_exists('voyageProofLine')) {
    function voyageProofLine($kind) {
        try {
            $count = voyageProofCount($kind);
            if ($kind === 'transport') return $count; // tanpa rating pinjaman
            $avg = 0.0;
            if ($kind === 'hotel') {
                $avg = (float)(db()->query("SELECT COALESCE(AVG(rating),0) FROM reviews WHERE hotel_id IS NOT NULL AND rating>0")->fetchColumn() ?: 0);
            } else {
                $avg = (float)(db()->query("SELECT COALESCE(AVG(rating),0) FROM tours WHERE is_active=1 AND rating>0")->fetchColumn() ?: 0);
            }
            return $avg > 0 ? number_format($avg, 1) . ' • ' . $count : $count;
        } catch (Throwable $e) { return '—'; }
    }
}

if (!function_exists('promoEligibleTours')) {
function promoEligibleTours(int $limit = 6): array {
    try {
        $st = db()->prepare("SELECT DISTINCT t.* FROM tours t WHERE t.is_active=1 AND t.price>0 AND (t.category='Promo' OR t.id IN (SELECT fs.item_id FROM flash_sales fs WHERE fs.item_type='tour' AND fs.is_active=1 AND fs.starts_at<=NOW() AND fs.ends_at>NOW()) OR (t.original_price IS NOT NULL AND t.original_price > t.price)) ORDER BY t.price ASC LIMIT " . max(1, $limit));
        $st->execute();
        return $st->fetchAll();
    } catch (Throwable $e) { return []; }
}
}
if (!function_exists('getCollectionTours')) {
function getCollectionTours(array $coll, int $min = 4, int $max = 24): array {
    $tours = [];
    try {
        $st = db()->prepare("SELECT item_type, item_id FROM collection_items WHERE collection_id = ? ORDER BY sort_order ASC");
        $st->execute([(int)$coll['id']]);
        $ids = [];
        foreach ($st->fetchAll() as $it) { if ($it['item_type'] === 'tour') $ids[] = (int)$it['item_id']; }
        $ids = array_values(array_unique(array_filter($ids)));
        if ($ids) {
            $in = implode(',', array_fill(0, count($ids), '?'));
            $q = db()->prepare("SELECT * FROM tours WHERE id IN ($in) AND is_active = 1 AND price > 0");
            $q->execute($ids);
            $rows = $q->fetchAll();
            // Pertahankan sort_order koleksi, bukan urutan acak IN().
            $order = array_flip($ids);
            usort($rows, fn($a, $b) => ($order[(int)$a['id']] ?? 0) <=> ($order[(int)$b['id']] ?? 0));
            $tours = $rows;
        }
        if (count($tours) < $min) {
            $have = array_map(fn($t) => (int)$t['id'], $tours);
            $isPromo = stripos((string)($coll['slug'] ?? ''), 'promo') !== false || stripos((string)($coll['name'] ?? ''), 'promo') !== false;
            // Koleksi promo hanya dilengkapi tour yang benar-benar promo, bukan acak.
            $fill = $isPromo
                ? promoEligibleTours($max)
                : db()->query("SELECT * FROM tours WHERE is_active = 1 AND price > 0 ORDER BY best_seller DESC, rating DESC, total_reviews DESC")->fetchAll();
            foreach ($fill as $ft) {
                if (in_array((int)$ft['id'], $have, true)) continue;
                $tours[] = $ft; $have[] = (int)$ft['id'];
                if (count($tours) >= $min) break;
            }
        }
    } catch (Throwable $e) {}
    return array_slice($tours, 0, $max);
}
}
if (!function_exists('countLabel')) {
function countLabel($n, $oneId, $manyId, $oneEn, $manyEn) {
    $lang = getCurrentLang();
    if ($lang === 'en') return ((int)$n === 1 ? $oneEn : $manyEn);
    if ($lang === 'zh') return $oneId;
    return ((int)$n === 1 ? $oneId : $manyId);
}
}
function formatRupiah($angka) {
    $sep = in_array(getCurrentLang(), ['en', 'zh'], true) ? [',', '.'] : ['.', ','];
    return 'Rp ' . number_format((float)$angka, 0, $sep[1], $sep[0]);
}

/**
 * Supported currencies config
 */
function getSupportedCurrencies() {
    return [
        'IDR' => ['symbol' => 'Rp', 'name' => 'Indonesian Rupiah', 'decimals' => 0, 'position' => 'before'],
        'SGD' => ['symbol' => 'S$', 'name' => 'Singapore Dollar', 'decimals' => 2, 'position' => 'before'],
        'USD' => ['symbol' => '$', 'name' => 'US Dollar', 'decimals' => 2, 'position' => 'before'],
    ];
}

/**
 * Get currency symbol
 */
function getCurrencySymbol($code) {
    $currencies = getSupportedCurrencies();
    return $currencies[$code]['symbol'] ?? $code;
}

/**
 * Get default currency from DB settings
 */
function getDefaultCurrency() {
    try {
        $stmt = db()->prepare("SELECT setting_value FROM settings WHERE setting_key = 'default_currency'");
        $stmt->execute();
        $row = $stmt->fetch();
        $code = $row['setting_value'] ?? 'IDR';
        return in_array($code, ['IDR', 'SGD', 'USD']) ? $code : 'IDR';
    } catch (Throwable $e) { return 'IDR'; }
}

/**
 * Mata uang aktif untuk request ini (Assignment 2 B13):
 * 1) cookie `currency` manual pengguna menang;
 * 2) bahasa id → IDR; en/zh → default DB.
 * Dipakai navbar label + formatCurrencySpan agar header/filter/detail konsisten.
 */
function getActiveCurrency(): string {
    if (!empty($_COOKIE['currency']) && in_array($_COOKIE['currency'], ['IDR', 'SGD', 'USD'], true)) {
        return $_COOKIE['currency'];
    }
    if (function_exists('getCurrentLang') && getCurrentLang() === 'id') return 'IDR';
    return getDefaultCurrency();
}

/**
 * Set default currency in DB
 */
function setDefaultCurrency($code) {
    $code = in_array($code, ['IDR', 'SGD', 'USD']) ? $code : 'IDR';
    $stmt = db()->prepare("INSERT INTO settings (setting_key, setting_value) VALUES ('default_currency', ?) ON DUPLICATE KEY UPDATE setting_value = ?");
    $stmt->execute([$code, $code]);
}

/**
 * Baca satu setting dari tabel settings; kembalikan $default bila belum ada
 * atau DB error. Generic (pola getDefaultCurrency).
 */
function getSetting($key, $default = null) {
    try {
        $stmt = db()->prepare("SELECT setting_value FROM settings WHERE setting_key = ? LIMIT 1");
        $stmt->execute([$key]);
        $row = $stmt->fetch();
        if ($row === false || $row['setting_value'] === null || $row['setting_value'] === '') {
            return $default;
        }
        return $row['setting_value'];
    } catch (Throwable $e) {
        return $default;
    }
}

/**
 * Tulis (insert atau update) satu setting. Aman dipanggil berulang.
 */
function setSetting($key, $value) {
    $stmt = db()->prepare("INSERT INTO settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = ?");
    $stmt->execute([$key, $value, $value]);
}

/**
 * Rekening bank untuk pembayaran manual (diatur admin di admin/payments.php).
 * @return array<int, array{bank:string, number:string, holder:string}>
 */
function getManualBankAccounts(): array {
    $bank   = trim((string)getSetting('manual_bank_name', ''));
    $number = trim((string)getSetting('manual_bank_number', ''));
    $holder = trim((string)getSetting('manual_bank_holder', ''));
    if ($bank === '' && $number === '') return [];
    return [['bank' => $bank, 'number' => $number, 'holder' => $holder]];
}

/**
 * Catatan pembayaran manual untuk bahasa aktif (diatur admin per-bahasa).
 * Key: manual_payment_note (id) / manual_payment_note_en / manual_payment_note_zh.
 */
function getManualPaymentNote(?string $lang = null): string {
    $lang = $lang ?: getCurrentLang();
    $base = trim((string)getSetting('manual_payment_note', ''));
    if ($lang === 'id') return $base;
    $val = trim((string)getSetting('manual_payment_note_' . $lang, ''));
    return $val !== '' ? $val : $base;
}

/**
 * Fetch exchange rates from Frankfurter API (EUR base) + store in DB
 */
function fetchFrankfurterRates() {
    $url = 'https://api.frankfurter.app/latest?from=EUR&to=IDR,SGD,USD';
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_SSL_VERIFYPEER => false,
    ]);
    $json = curl_exec($ch);
    curl_close($ch);
    if (!$json) return null;

    $data = json_decode($json, true);
    if (!isset($data['rates'])) return null;

    try {
        $stmt = db()->prepare("INSERT INTO currency_rates (base_currency, rates) VALUES ('EUR', ?)");
        $stmt->execute([json_encode($data['rates'])]);
    } catch (Throwable $e) {}

    return $data['rates'];
}

/**
 * Get cached exchange rates (refresh if older than 24h)
 */
function getExchangeRates() {
    $ttl = 1800; // 30 minutes

    try {
        $stmt = db()->prepare("SELECT rates, fetched_at FROM currency_rates WHERE base_currency = 'EUR' ORDER BY id DESC LIMIT 1");
        $stmt->execute();
        $row = $stmt->fetch();

        if ($row && (time() - strtotime($row['fetched_at'])) < $ttl) {
            return json_decode($row['rates'], true);
        }
    } catch (Throwable $e) {}

    $fresh = fetchFrankfurterRates();
    if ($fresh) return $fresh;

    if ($row) {
        return json_decode($row['rates'], true);
    }

    return null;
}

/**
 * Convert amount between currencies (EUR-based rates)
 * IDR is stored as the primary price in DB
 * Rates from Frankfurter: EUR->IDR, EUR->SGD, EUR->USD
 */
function convertCurrency($amount, $from, $to) {
    if ($from === $to) return $amount;

    $rates = getExchangeRates();
    if (!$rates) return $amount;

    $idr = $rates['IDR'] ?? 1;
    $sgd = $rates['SGD'] ?? 1;
    $usd = $rates['USD'] ?? 1;

    // Convert to EUR first
    $eurMap = ['IDR' => 1/$idr, 'SGD' => 1/$sgd, 'USD' => 1/$usd];
    $eurAmount = $amount * ($eurMap[$from] ?? 1);

    // Convert from EUR to target
    $toMap = ['IDR' => $idr, 'SGD' => $sgd, 'USD' => $usd];
    return $eurAmount * ($toMap[$to] ?? 1);
}

/**
 * Format price with currency code
 */
function formatCurrency($amount, $currency = null, $sourceCurrency = null) {
    if (!$currency) $currency = getActiveCurrency();
    if (!$sourceCurrency) $sourceCurrency = getActiveCurrency();
    $converted = convertCurrency($amount, $sourceCurrency, $currency);
    $config = getSupportedCurrencies()[$currency] ?? getSupportedCurrencies()['IDR'];

    $sep = in_array(getCurrentLang(), ['en', 'zh'], true) ? [',', '.'] : ['.', ','];
    $formatted = number_format($converted, $config['decimals'], $sep[1], $sep[0]);
    return $config['position'] === 'before'
        ? $config['symbol'] . ' ' . $formatted
        : $formatted . ' ' . $config['symbol'];
}

/**
 * Format currency with <span> tags for JS currency switcher
 * Wraps the numeric value in data attributes for client-side conversion
 * $sourceCurrency: the currency the price is stored in (default: from DB setting)
 */
function formatCurrencySpan($amount, $sourceCurrency = null, $extraClass = '') {
    if (!$sourceCurrency) $sourceCurrency = getDefaultCurrency();
    return '<span class="currency-price ' . $extraClass . '" data-price="' . htmlspecialchars($amount) . '" data-from-currency="' . htmlspecialchars($sourceCurrency) . '">' . formatCurrency($amount, getActiveCurrency(), $sourceCurrency) . '</span>';
}

/**
 * FX buffer global (persen) — bantalan margin terhadap pergerakan kurs.
 * 0 = nonaktif. Saat ini hanya berlaku untuk tour.
 */
function getFxBufferPct(): float {
    try {
        $stmt = db()->prepare("SELECT setting_value FROM settings WHERE setting_key = 'fx_buffer_pct'");
        $stmt->execute();
        $v = $stmt->fetchColumn();
        return ($v === false || $v === null || $v === '') ? 0.0 : min(50.0, max(0.0, (float)$v));
    } catch (Throwable $e) {
        return 0.0;
    }
}

/** Terapkan FX buffer ke sebuah nominal (default hanya tour). */
function applyFxBuffer(float $amount, string $itemType = 'tour'): float {
    if ($itemType !== 'tour') return $amount;
    $pct = getFxBufferPct();
    if ($pct <= 0) return $amount;
    return round($amount * (1 + $pct / 100), 2);
}

/** Kurs from->to saat ini (EUR pivot); null bila tidak tersedia. */
function getFxRate(string $from, string $to): ?float {
    if ($from === $to) return 1.0;
    if (!getExchangeRates()) return null;
    $r = convertCurrency(1.0, $from, $to);
    return ($r !== null && $r > 0) ? (float)$r : null;
}

/**
 * =====================
 * TRANSLATION FUNCTIONS
 * =====================
 */

/**
 * Get current language from session/cookie
 */
/**
 * Registry bahasa yang didukung — satu-satunya titik untuk menambah bahasa baru.
 * Untuk menambah bahasa (mis. 'ms'): tambah baris di sini, seed terjemahan di tabel
 * `translations`, dan (opsional) kolom `_{kode}` untuk konten DB. Switcher UI otomatis.
 */
function getSupportedLanguages() {
    return [
        'id' => ['label' => 'Bahasa Indonesia', 'flag' => '🇮🇩', 'locale' => 'id_ID'],
        'en' => ['label' => 'English',          'flag' => '🇬🇧', 'locale' => 'en_US'],
        'zh' => ['label' => '中文',             'flag' => '🇨🇳', 'locale' => 'zh_CN'],
    ];
}

/**
 * Kode bahasa aktif yang valid (sesuai registry); fallback 'id' bila tidak dikenal.
 */
function isValidLang($code) {
    return is_string($code) && array_key_exists($code, getSupportedLanguages());
}

function getCurrentLang() {
    if (isset($_SESSION['lang']) && isValidLang($_SESSION['lang'])) {
        return $_SESSION['lang'];
    }
    if (isset($_COOKIE['lang']) && isValidLang($_COOKIE['lang'])) {
        $_SESSION['lang'] = $_COOKIE['lang'];
        return $_COOKIE['lang'];
    }
    // Default pengunjung baru selalu ID (bukan Accept-Language browser):
    // EN hanya bila pengguna memilih sendiri (tersimpan session/cookie di atas).
    return 'id';
}

/**
 * Set current language
 */
function setLang($lang) {
    $lang = isValidLang($lang) ? $lang : 'id';
    $_SESSION['lang'] = $lang;
    setcookie('lang', $lang, time() + (86400 * 365), '/');
}

/**
 * Get translation from DB cache (with fallback to key)
 */
/**
 * Perbaiki string double-encoded (mojibake): UTF-8 yang sempat terbaca
 * Windows-1252 lalu di-re-encode jadi UTF-8. Contoh: "首页" korup jadi
 * "é¦–é¡µ". Round-trip iconv UTF-8 → CP1252 → UTF-8: hanya string korup yang
 * berubah jadi UTF-8 valid; teks normal tetap (iconv gagal atau hasil sama).
 */
function fixMojibake($s) {
    if (!is_string($s) || $s === '') return $s;
    $re = @iconv('UTF-8', 'CP1252', $s);
    if ($re !== false && $re !== $s && mb_check_encoding($re, 'UTF-8')) return $re;
    // iconv gagal karena byte invalid — coba mb, hanya terima bila hasil valid UTF-8,
    // tanpa karakter pengganti, dan mengandung CJK (pasti hasil decode mojibake Mandarin)
    if ($re === false) {
        $mb = @mb_convert_encoding($s, 'CP1252', 'UTF-8');
        if ($mb !== false && $mb !== $s && mb_check_encoding($mb, 'UTF-8')
            && !preg_match('/\x{FFFD}/u', $mb) && preg_match('/[\x{4E00}-\x{9FFF}]/u', $mb)) {
            return $mb;
        }
    }
    return $s;
}

function t($key, $fallback = null, $sourceLang = 'id') {
    static $cache = [];
    static $preloaded = [];
    $lang = getCurrentLang();
    $cacheKey = $lang . ':' . $sourceLang . ':' . $key;

    if (isset($cache[$cacheKey])) return $cache[$cacheKey];

    if ($lang === $sourceLang) {
        $cache[$cacheKey] = $fallback ?? $key;
        return $cache[$cacheKey];
    }

    if (!isset($preloaded[$lang])) {
        $preloaded[$lang] = true;
        try {
            $stmt = db()->query("SELECT `key`, value FROM translations WHERE lang = " . db()->quote($lang));
            foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                $cache[$lang . ':id:' . $row['key']] = $row['value'];
            }
        } catch (Throwable $e) {
            $preloaded[$lang] = false;
        }
    }

    if (isset($cache[$cacheKey])) {
        // self-heal: DB ter-seed lewat client latin1 → value double-encoded
        $fixed = fixMojibake($cache[$cacheKey]);
        if ($fixed !== $cache[$cacheKey]) {
            $cache[$cacheKey] = $fixed;
            try {
                db()->prepare("UPDATE translations SET value = ? WHERE `key` = ? AND lang = ?")
                    ->execute([$fixed, $key, $lang]);
            } catch (Throwable $e) {}
        }
        return $cache[$cacheKey];
    }

    try {
        $stmt = db()->prepare("SELECT value FROM translations WHERE `key` = ? AND lang = ? LIMIT 1");
        $stmt->execute([$key, $lang]);
        $row = $stmt->fetch();
        if ($row) {
            // self-heal: DB ter-seed lewat client latin1 → value double-encoded
            $fixed = fixMojibake($row['value']);
            if ($fixed !== $row['value']) {
                try {
                    db()->prepare("UPDATE translations SET value = ? WHERE `key` = ? AND lang = ?")
                        ->execute([$fixed, $key, $lang]);
                } catch (Throwable $e) {}
            }
            $cache[$cacheKey] = $fixed;
            return $cache[$cacheKey];
        }
    } catch (Throwable $e) {}

    $cache[$cacheKey] = $fallback ?? $key;
    return $cache[$cacheKey];
}

/**
 * Save translation to DB
 */
function saveTranslation($key, $lang, $value) {
    try {
        $stmt = db()->prepare("INSERT INTO translations (`key`, lang, value) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE value = ?");
        $stmt->execute([$key, $lang, $value, $value]);
    } catch (Throwable $e) {}
}

/**
 * Format tanggal Indonesia
 */
function tglIndonesia($date) {
    $hari = [
        'Sunday' => 'Minggu', 'Monday' => 'Senin', 'Tuesday' => 'Selasa',
        'Wednesday' => 'Rabu', 'Thursday' => 'Kamis', 'Friday' => 'Jumat',
        'Saturday' => 'Sabtu'
    ];
    $bulan = [
        1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
    ];

    $t = strtotime((string)$date);
    if ($t === false) return (string)$date;
    $namaHari = $hari[date('l', $t)];
    $tanggal = date('j', $t);
    $namaBulan = $bulan[(int)date('m', $t)];
    $tahun = date('Y', $t);

    return "$namaHari, $tanggal $namaBulan $tahun";
}

/**
 * Resolver konten DB per-bahasa: bila bahasa aktif bukan source (id) dan kolom
 * "{$field}_{lang}" ada di row serta tidak kosong, kembalikan kolom terjemahan;
 * selain itu fallback ke nilai asli. Pola tunggal untuk semua tabel konten
 * (tours, hotels, dsb) — tambah bahasa = tambah kolom {field}_{kode}.
 */
function tContent($row, $field) {
    return tContentLang($row, $field, getCurrentLang());
}

/**
 * Resolver konten DB per-bahasa dengan lang eksplisit (untuk PDF/cetak:
 * bahasa output tidak harus sama dengan bahasa sesi). Fallback ke kolom
 * asli bila kolom {field}_{lang} kosong/tidak ada.
 */
function tContentLang($row, $field, $lang) {
    if (!is_array($row) && !is_object($row)) return $row;
    if ($lang === 'id' || !isValidLang($lang)) {
        return is_array($row) ? ($row[$field] ?? '') : ($row->$field ?? '');
    }
    $key = $field . '_' . $lang;
    $translated = is_array($row) ? ($row[$key] ?? null) : ($row->$key ?? null);
    if ($translated !== null && trim((string)$translated) !== '') {
        return $translated;
    }
    return is_array($row) ? ($row[$field] ?? '') : ($row->$field ?? '');
}

function i18nLangs() {
    return array_values(array_filter(array_keys(getSupportedLanguages()), fn($l) => $l !== 'id'));
}

function i18nInputName($field, $lang) {
    return $lang === 'id' ? $field : $field . '_' . $lang;
}

function i18nPost($field) {
    $out = ['id' => trim($_POST[$field] ?? '')];
    foreach (i18nLangs() as $l) $out[$l] = trim($_POST[$field . '_' . $l] ?? '');
    return $out;
}

function i18nExistingColumns($table, $field) {
    static $cache = [];
    $key = $table . '.' . $field;
    if (!isset($cache[$key])) {
        $cache[$key] = ['base' => false, 'langs' => []];
        try {
            $cols = db()->query("SELECT COLUMN_NAME FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = " . db()->quote($table))->fetchAll(PDO::FETCH_COLUMN);
            $cache[$key]['base'] = in_array($field, $cols, true);
            foreach (i18nLangs() as $l) {
                if (in_array($field . '_' . $l, $cols, true)) $cache[$key]['langs'][] = $l;
            }
        } catch (Throwable $e) {
        }
    }
    return $cache[$key];
}

function i18nSaveRow($table, $idCol, $id, $values) {
    $sets = [];
    $params = [];
    foreach ($values as $field => $langs) {
        $ex = i18nExistingColumns($table, $field);
        if (!empty($ex['base']) && array_key_exists('id', $langs)) {
            $sets[] = "`$field` = ?";
            $params[] = $langs['id'] !== '' ? $langs['id'] : null;
        }
        foreach ($ex['langs'] as $l) {
            if (!array_key_exists($l, $langs)) continue;
            $sets[] = "`{$field}_{$l}` = ?";
            $params[] = $langs[$l] !== '' ? $langs[$l] : null;
        }
    }
    if (!$sets) return;
    $params[] = $id;
    db()->prepare("UPDATE `$table` SET " . implode(', ', $sets) . " WHERE `$idCol` = ?")->execute($params);
}

/**
 * Isi slot terjemahan yang masih kosong via Atria AI (dipakai setelah redirect
 * cepat — lihat tour-add.php/tour-edit.php mode AI AUTO). Baca ulang baris agar
 * tidak menimpa nilai yang sudah diisi (mis. hasil pratinjau). Return true bila
 * ada yang terisi. Lempar RuntimeException bila AI gagal (pemanggil log).
 */
function i18nFillEmptyTranslated(string $table, string $idCol, int $id, array $needAi, string $src): bool {
    $targets = array_values(array_filter(['id', 'en', 'zh'], fn($l) => $l !== $src));
    if (!$needAi || !$targets) return false;
    require_once __DIR__ . '/atria.php';
    $tr = atriaTranslateTour($needAi, $src, $targets);
    $stmt = db()->prepare("SELECT * FROM `$table` WHERE `$idCol` = ? LIMIT 1");
    $stmt->execute([$id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) return false;
    $fill = [];
    foreach ($needAi as $f => $_) {
        foreach ($targets as $tl) {
            $col = $tl === 'id' ? $f : $f . '_' . $tl;
            if (trim((string)($row[$col] ?? '')) === '' && !empty($tr[$tl][$f])) {
                $fill[$f][$tl] = $tr[$tl][$f];
            }
        }
    }
    if (!$fill) return false;
    i18nSaveRow($table, $idCol, $id, $fill);
    return true;
}

/**
 * Redirect lalu lanjutkan kerja berat (translate AI) setelah respons terkirim.
 * Mencegah proxy timeout saat AI lambat. Bila fastcgi tidak tersedia,
 * callback dijalankan sinkron (perilaku lama).
 */
function redirectThenBackground(string $url, callable $job): void {
    if (function_exists('fastcgi_finish_request')) {
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
        ignore_user_abort(true);
        header('Location: ' . $url);
        header('Content-Length: 0');
        header('Connection: close');
        fastcgi_finish_request();
        try {
            $job();
        } catch (Throwable $e) {
            error_log('background job: ' . $e->getMessage());
        }
        exit;
    }
    $job();
    header('Location: ' . $url);
    exit;
}

function i18nInputs($label, $field, $row, $type = 'text', $rows = 3) {
    $langs = ['id' => 'ID'];
    foreach (i18nLangs() as $l) $langs[$l] = strtoupper($l);
    $out = '';
    foreach ($langs as $l => $tag) {
        $name = i18nInputName($field, $l);
        $val = $l === 'id' ? ($row[$field] ?? '') : ($row[$field . '_' . $l] ?? '');
        $ph = $l === 'id' ? '' : ' placeholder="' . e(t('Kosongkan untuk memakai versi ID')) . '"';
        $flabel = $label . ' (' . $tag . ')';
        if ($type === 'textarea') {
            $out .= '<div class="mb-3"><label class="form-label fw-semibold">' . $flabel . '</label><textarea name="' . e($name) . '" class="form-control" rows="' . (int)$rows . '"' . $ph . '>' . e($val) . '</textarea></div>';
        } else {
            $out .= '<div class="mb-3"><label class="form-label fw-semibold">' . $flabel . '</label><input type="text" name="' . e($name) . '" class="form-control" value="' . e($val) . '"' . $ph . '></div>';
        }
    }
    return $out;
}

/**
 * Key string yang dipakai di assets/js (diakses via I18N.t). Terjemahan diambil
 * dari tabel translations dengan key yang sama. Saat JS baru butuh string,
 * tambahkan key di sini.
 */
function getJsI18nKeys() {
    return [
        'Berhasil! Cek email Anda.',
        'Gagal. Coba lagi.',
        'Gagal',
        'Terjadi kesalahan. Coba lagi.',
        'Terjadi kesalahan. Coba lagi nanti.',
        'malam',
        'kamar',
        'Masukkan kode promo',
        'Kode promo tidak valid',
        'Diskon:',
        'Kategori',
        'Mulai dari',
        'Memproses...',
        'Mencari...',
        'Tidak ada hasil ditemukan',
        'Gagal memuat hasil. Coba lagi.',
        'Memeriksa kode promo...',
        'Login Google gagal',
        'Ditambahkan ke wishlist',
        'Dihapus dari wishlist',
        'Gagal menyimpan wishlist. Coba lagi.',
        'Klik Login untuk menambahkan wishlist',
    ];
}

function getJsI18nStrings() {
    $out = [];
    foreach (getJsI18nKeys() as $k) {
        $out[$k] = t($k);
    }
    return $out;
}

/**
 * Blok <script> window.I18N + assets/js/i18n.js. Harus dicetak sebelum
 * klook.js/script.js agar I18N.t tersedia saat script lain berjalan.
 */
function i18nJs() {
    $lang = getCurrentLang();
    $langs = getSupportedLanguages();
    $locale = str_replace('_', '-', $langs[$lang]['locale'] ?? 'id-ID');
    $payload = json_encode([
        'lang' => $lang,
        'locale' => $locale,
        'strings' => getJsI18nStrings(),
    ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
    return '<script>window.I18N = ' . $payload . ';</script>' . "\n"
        . '<script defer src="' . BASE_URL . '/assets/js/i18n.js?v=' . filemtime(__DIR__ . '/../assets/js/i18n.js') . '"></script>';
}

/**
 * Tanggal locale-aware: nama hari/bulan mengikuti bahasa aktif (getSupportedLanguages).
 * Output format sama dengan tglIndonesia(): "Senin, 5 Januari 2026" / "Monday, 5 January 2026".
 */
function formatDate($date) {
    $t = strtotime($date);
    if ($t === false) return '';
    $lang = getCurrentLang();
    if ($lang === 'id') {
        return tglIndonesia($date);
    }
    if ($lang === 'zh') {
        $daysZh = ['Sunday' => '星期日', 'Monday' => '星期一', 'Tuesday' => '星期二', 'Wednesday' => '星期三', 'Thursday' => '星期四', 'Friday' => '星期五', 'Saturday' => '星期六'];
        $dayZh = $daysZh[date('l', $t)] ?? date('l', $t);
        return $dayZh . ' ' . date('Y', $t) . '年' . (int)date('n', $t) . '月' . date('j', $t) . '日';
    }
    return date('l', $t) . ', ' . date('j', $t) . ' ' . date('F', $t) . ' ' . date('Y', $t);
}

/**
 * Angka locale-aware: pemisah ribuan/desimal mengikuti bahasa aktif
 * (id: 1.000,5 — en: 1,000.5).
 */
function formatNumber($n) {
    $sep = in_array(getCurrentLang(), ['en', 'zh'], true) ? [',', '.'] : ['.', ','];
    return number_format((float)$n, 0, $sep[1], $sep[0]);
}

/**
 * Durasi locale-aware: sumber "7j 30m" (jam/menit) dari data/API penyedia.
 * id: "7j 30m" — en: "7h 30m" — zh: "7小时30分". Format lain dikembalikan apa adanya.
 */
function formatDuration($duration) {
    $duration = trim((string)$duration);
    if ($duration === '') return '';
    if (!preg_match('/^(\d+)\s*j\s*(\d+)\s*m$/i', $duration, $m)) return $duration;
    $h = (int)$m[1];
    $min = (int)$m[2];
    switch (getCurrentLang()) {
        case 'en':
            return trim(($h ? $h . 'h' : '') . ($min ? ' ' . $min . 'm' : ''));
        case 'zh':
            return ($h ? $h . '小时' : '') . ($min ? $min . '分' : '');
        default:
            return $h . 'j ' . $min . 'm';
    }
}

/**
 * Buat slug dari string
 */
function buatSlug($string) {
    $string = strtolower($string);
    $string = preg_replace('/[^a-z0-9-]/', '-', $string);
    $string = preg_replace('/-+/', '-', $string);
    return trim($string, '-');
}

/**
 * Pesan error upload yang jelas dari kode error PHP ($_FILES['x']['error']).
 * $maxLabel: label ukuran maksimum (mis. '5MB') untuk pesan terlalu besar.
 */
function uploadErrorMessage(int $err, string $maxLabel = '2MB'): string {
    switch ($err) {
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            return t('Ukuran file terlalu besar') . ' (maks ' . $maxLabel . ')';
        case UPLOAD_ERR_PARTIAL:
            return t('Upload file tidak selesai. Coba lagi.');
        case UPLOAD_ERR_NO_FILE:
            return t('Tidak ada file yang diunggah');
        case UPLOAD_ERR_NO_TMP_DIR:
        case UPLOAD_ERR_CANT_WRITE:
        case UPLOAD_ERR_EXTENSION:
            return t('Gagal menyimpan file');
        default:
            return t('Gagal upload');
    }
}

/**
 * Upload gambar
 */
function uploadGambar($file, $targetDir) {
    // Ekstensi ditentukan dari MIME hasil deteksi isi file, bukan nama/kiriman
    // browser, supaya file .php berkedok gambar tidak bisa dieksekusi.
    $allowedTypes = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $maxSize = 2 * 1024 * 1024; // 2MB

    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['success' => false, 'message' => uploadErrorMessage((int)$file['error'], '2MB')];
    }

    $mime = '';
    if (class_exists('finfo')) {
        $mime = (string)(new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    }
    if ($mime === '' && function_exists('getimagesize')) {
        $info = @getimagesize($file['tmp_name']);
        $mime = (string)($info['mime'] ?? '');
    }
    if (!isset($allowedTypes[$mime])) {
        return ['success' => false, 'message' => t('Tipe file harus JPG/PNG/WebP')];
    }

    if ($file['size'] > $maxSize) {
        return ['success' => false, 'message' => t('Ukuran file maksimal 2MB')];
    }

    $filename = uniqid() . '.' . $allowedTypes[$mime];
    $destPath = $targetDir . '/' . $filename;

    if (!is_dir($targetDir)) {
        mkdir($targetDir, 0755, true);
    }

    if (move_uploaded_file($file['tmp_name'], $destPath)) {
        return ['success' => true, 'filename' => $filename];
    }

    return ['success' => false, 'message' => t('Gagal menyimpan file')];
}

/**
 * Hapus file upload lokal dengan aman (hanya di dalam folder uploads/).
 * Menerima nama file polos, path relatif "uploads/...", atau URL BASE_URL/uploads/...
 * URL eksternal (mis. Unsplash) tidak pernah dihapus.
 */
function deleteUploadedFile(?string $path): bool {
    $path = trim((string)$path);
    if ($path === '') return false;
    if (preg_match('#^https?://#i', $path)) {
        $base = rtrim(BASE_URL, '/') . '/uploads/';
        if (strpos($path, $base) !== 0) return false;
        $file = substr($path, strlen($base));
    } elseif (str_starts_with($path, 'uploads/')) {
        $file = substr($path, strlen('uploads/'));
    } else {
        $file = $path;
    }
    $file = str_replace(['..', '\\', "\0"], '', $file);
    $full = __DIR__ . '/../uploads/' . ltrim($file, '/');
    return is_file($full) ? @unlink($full) : false;
}

/**
 * Escape HTML
 */
function e($string) {
    if ($string === null) return '';
    return htmlspecialchars($string, ENT_QUOTES, 'UTF-8');
}

/**
 * Nama brand dinamis — bisa diubah dari Admin Panel (Brand & Logo).
 * Fallback ke konstanta SITE_NAME bila setting kosong / DB error.
 */
function siteName(): string {
    if (function_exists('getSetting')) {
        $name = trim((string)getSetting('site_name', ''));
        if ($name !== '') return mb_substr($name, 0, 60);
    }
    return defined('SITE_NAME') ? SITE_NAME : 'TourAndTravel';
}

/** Path relatif logo custom (uploads/brand/...) atau '' bila belum dipasang. */
function siteLogoPath(): string {
    if (!function_exists('getSetting')) return '';
    $p = trim((string)getSetting('site_logo', ''));
    if ($p === '' || str_contains($p, '..')) return '';
    return ltrim($p, '/');
}

/** URL penuh logo custom atau '' bila belum dipasang. */
function siteLogoUrl(): string {
    $p = siteLogoPath();
    if ($p === '') return '';
    if (preg_match('#^https?://#i', $p)) return $p;
    return (defined('BASE_URL') ? BASE_URL : '') . '/' . $p;
}

/** Path relatif favicon custom (uploads/brand/...) atau '' bila belum dipasang. */
function siteFaviconPath(): string {
    if (!function_exists('getSetting')) return '';
    $p = trim((string)getSetting('site_favicon', ''));
    if ($p === '' || str_contains($p, '..')) return '';
    return ltrim($p, '/');
}

/** URL penuh favicon custom atau '' bila belum dipasang. */
function siteFaviconUrl(): string {
    $p = siteFaviconPath();
    if ($p === '') return '';
    if (preg_match('#^https?://#i', $p)) return $p;
    return (defined('BASE_URL') ? BASE_URL : '') . '/' . $p;
}

/** URL penuh OG image custom atau '' bila belum dipasang. */
function siteOgImageUrl(): string {
    if (!function_exists('getSetting')) return '';
    $p = trim((string)getSetting('site_og_image', ''));
    if ($p === '' || str_contains($p, '..')) return '';
    $p = ltrim($p, '/');
    if (preg_match('#^https?://#i', $p)) return $p;
    return (defined('BASE_URL') ? BASE_URL : '') . '/' . $p;
}

/** Warna tema brand (default Bootstrap blue), validasi hex. */
function siteThemeColor(): string {
    $c = trim((string)getSetting('theme_color', '#0d6efd'));
    return preg_match('/^#[0-9a-fA-F]{6}$/', $c) ? $c : '#0d6efd';
}

/** Ganti varian brand statis dalam teks (termasuk hasil t()) dengan nama custom. */
function brandText(string $s): string {
    $b = siteName();
    if ($b === 'TourAndTravel') return $s;
    $s = str_replace('TOURANDTRAVEL', mb_strtoupper($b), $s);
    return str_replace(['TourAndTravel', 'Tourandtravel'], $b, $s);
}

/** Kontak footer dinamis — diatur dari Admin (Brand & Logo). Fallback = nilai lama. */
function siteContact(string $key): string {
    $defaults = [
        'address' => 'Taman Mediterania Blok JJ3 no 19, Batam, Kepulauan Riau, Indonesia',
        'phone' => '08117774884',
        'wa' => '08117774884',
        'email' => 'hello@tourandtravel.web.id',
        'hours_weekday' => 'Senin - Sabtu: 08:00 - 20:00',
        'hours_sunday' => 'Minggu: 09:00 - 15:00',
    ];
    if (!array_key_exists($key, $defaults)) return '';
    if (!function_exists('getSetting')) return $defaults[$key];
    $v = trim((string)getSetting('contact_' . $key, ''));
    return $v !== '' ? mb_substr($v, 0, 160) : $defaults[$key];
}

/** Label status booking/inventaris sesuai bahasa aktif (fallback ucfirst). */
function bookingStatusLabel($st): string {
    $m = ['pending' => t('Menunggu'), 'confirmed' => t('Dikonfirmasi'), 'cancelled' => t('Dibatalkan'), 'paid' => t('Dibayar'), 'refunded' => t('Refund'), 'approved' => t('Disetujui'), 'rejected' => t('Ditolak')];
    return $m[$st] ?? ucfirst((string)$st);
}

/** Label enum umum (kelas, transmisi, tipe) sesuai bahasa aktif. */
function enumLabel(string $group, $val): string {
    $v = strtolower((string)$val);
    $map = [
        'flight_class' => ['economy' => t('Ekonomi'), 'business' => t('Bisnis')],
        'transmission' => ['manual' => t('Manual'), 'matic' => t('Matic'), 'automatic' => t('Otomatis')],
        'item_type' => ['tour' => t('Tour'), 'hotel' => t('Hotel'), 'flight' => t('Pesawat'), 'transfer' => t('Transfer'), 'train' => t('Kereta'), 'esim' => 'eSIM', 'attraction' => t('Atraksi'), 'ferry' => t('Ferry'), 'rental' => t('Rental')],
        'bed' => ['single' => t('Single'), 'double' => t('Double'), 'twin' => t('Twin'), 'queen' => t('Queen'), 'king' => t('King')],
    ];
    return $map[$group][$v] ?? ucfirst((string)$val);
}

/**
 * Ambil data tours aktif dengan filter lanjutan + sort + pagination
 */
function getTours($category = null, $search = null, $priceRange = null, $duration = null, $rating = null, $sort = null, $page = 1, $perPage = 12, $minPrice = null, $maxPrice = null, $departure = null, $promoOnly = false) {
    // Join flash sale aktif untuk sort berdasarkan harga efektif.
    // Subquery memilih SATU flash sale per tour agar baris tidak duplikat
    // (sebelumnya join langsung bisa menggandakan tour bila promo >1).
    $fsJoin = " LEFT JOIN flash_sales fs ON fs.id = (SELECT fs1.id FROM flash_sales fs1 WHERE fs1.item_type = 'tour' AND fs1.item_id = tours.id AND fs1.is_active = 1 AND fs1.starts_at <= NOW() AND fs1.ends_at > NOW() AND (fs1.stock_limit IS NULL OR fs1.sold_count < fs1.stock_limit) ORDER BY fs1.discount_percent DESC, fs1.id ASC LIMIT 1)";
    $sql = "SELECT tours.* FROM tours" . $fsJoin . " WHERE tours.is_active = 1";
    $countSql = "SELECT COUNT(*) FROM tours WHERE is_active = 1";
    $params = [];
    $countParams = [];

    if ($promoOnly) {
        $promoSql = " AND (tours.category = 'Promo' OR (tours.original_price IS NOT NULL AND tours.original_price > tours.price) OR tours.id IN (SELECT fs2.item_id FROM flash_sales fs2 WHERE fs2.item_type='tour' AND fs2.is_active=1 AND fs2.starts_at<=NOW() AND fs2.ends_at>NOW()))";
        $sql .= $promoSql; $countSql .= $promoSql;
    }
    if ($category) {
        $sql .= " AND (category = ? OR title LIKE ? OR location_city = ?)";
        $countSql .= " AND (category = ? OR title LIKE ? OR location_city = ?)";
        $params[] = $category; $params[] = "%$category%"; $params[] = $category;
        $countParams[] = $category; $countParams[] = "%$category%"; $countParams[] = $category;
    }

    if ($search) {
        $sql .= " AND (title LIKE ? OR description LIKE ?)";
        $countSql .= " AND (title LIKE ? OR description LIKE ?)";
        $params[] = "%$search%";
        $params[] = "%$search%";
        $countParams[] = "%$search%";
        $countParams[] = "%$search%";
    }

    if ($priceRange) {
        // Kolom price disimpan dalam mata uang per-baris (price_currency: IDR/SGD/USD),
        // jadi threshold harus dibandingkan dalam currency masing-masing baris.
        $rangeSql = match($priceRange) {
            '1' => " AND ((price_currency = 'IDR' AND price < 5000000) OR (price_currency = 'SGD' AND price < 244) OR (price_currency = 'USD' AND price < 182) OR (price_currency IS NULL OR price_currency = ''))",
            '2' => " AND (((price_currency = 'IDR' AND price BETWEEN 5000000 AND 10000000) OR (price_currency = 'SGD' AND price BETWEEN 244 AND 488) OR (price_currency = 'USD' AND price BETWEEN 182 AND 365)))",
            '3' => " AND (((price_currency = 'IDR' AND price BETWEEN 10000000 AND 20000000) OR (price_currency = 'SGD' AND price BETWEEN 488 AND 976) OR (price_currency = 'USD' AND price BETWEEN 365 AND 730)))",
            '4' => " AND ((price_currency = 'IDR' AND price > 20000000) OR (price_currency = 'SGD' AND price > 976) OR (price_currency = 'USD' AND price > 730))",
            default => ''
        };
        $sql .= $rangeSql;
        $countSql .= $rangeSql;
    }

    if ($duration !== null && $duration !== '') {
        $durWhere = match((string)$duration) {
            '0' => "(COALESCE(NULLIF(duration_days,0), (SELECT COUNT(*) FROM itineraries it WHERE it.tour_id = tours.id)) BETWEEN 1 AND 2)",
            '1' => "(COALESCE(NULLIF(duration_days,0), (SELECT COUNT(*) FROM itineraries it WHERE it.tour_id = tours.id)) BETWEEN 3 AND 5)",
            '2' => "(COALESCE(NULLIF(duration_days,0), (SELECT COUNT(*) FROM itineraries it WHERE it.tour_id = tours.id)) BETWEEN 6 AND 8)",
            '3' => "(COALESCE(NULLIF(duration_days,0), (SELECT COUNT(*) FROM itineraries it WHERE it.tour_id = tours.id)) >= 9)",
            default => '1=1'
        };
        $sql .= " AND " . $durWhere;
        $countSql .= " AND " . $durWhere;
    }

    if ($rating) {
        $sql .= " AND rating >= ?";
        $countSql .= " AND rating >= ?";
        $params[] = (float)$rating;
        $countParams[] = (float)$rating;
    }

    // Slider rentang harga (IDR, dikonversi ke currency tersimpan)
    if ($minPrice !== null || $maxPrice !== null) {
        $rates = getExchangeRates();
        $conv = fn($idr) => $rates ? round($idr / ($rates['IDR'] ?? 20566) * ($rates['SGD'] ?? 1.48), 2) : $idr;
        if ($minPrice !== null && $minPrice !== '') {
            $sql .= " AND price >= " . $conv((float)$minPrice);
            $countSql .= " AND price >= " . $conv((float)$minPrice);
        }
        if ($maxPrice !== null && $maxPrice !== '') {
            $sql .= " AND price <= " . $conv((float)$maxPrice);
            $countSql .= " AND price <= " . $conv((float)$maxPrice);
        }
    }

    // Waktu keberangkatan (dari tour_dates)
    if ($departure === 'today') {
        $sql .= " AND id IN (SELECT tour_id FROM tour_dates td2 WHERE departure_date = CURDATE() AND td2.available_slots > (SELECT COALESCE(SUM(b2.participants),0) FROM bookings b2 WHERE b2.tour_date_id = td2.id AND b2.status IN ('pending','confirmed') AND b2.created_at >= NOW() - INTERVAL 24 HOUR))";
        $countSql .= " AND id IN (SELECT tour_id FROM tour_dates td2 WHERE departure_date = CURDATE() AND td2.available_slots > (SELECT COALESCE(SUM(b2.participants),0) FROM bookings b2 WHERE b2.tour_date_id = td2.id AND b2.status IN ('pending','confirmed') AND b2.created_at >= NOW() - INTERVAL 24 HOUR))";
    } elseif ($departure === 'tomorrow') {
        $sql .= " AND id IN (SELECT tour_id FROM tour_dates td2 WHERE departure_date = CURDATE() + INTERVAL 1 DAY AND td2.available_slots > (SELECT COALESCE(SUM(b2.participants),0) FROM bookings b2 WHERE b2.tour_date_id = td2.id AND b2.status IN ('pending','confirmed') AND b2.created_at >= NOW() - INTERVAL 24 HOUR))";
        $countSql .= " AND id IN (SELECT tour_id FROM tour_dates td2 WHERE departure_date = CURDATE() + INTERVAL 1 DAY AND td2.available_slots > (SELECT COALESCE(SUM(b2.participants),0) FROM bookings b2 WHERE b2.tour_date_id = td2.id AND b2.status IN ('pending','confirmed') AND b2.created_at >= NOW() - INTERVAL 24 HOUR))";
    } elseif ($departure === 'week') {
        $sql .= " AND id IN (SELECT tour_id FROM tour_dates td2 WHERE departure_date BETWEEN CURDATE() AND CURDATE() + INTERVAL 7 DAY AND td2.available_slots > (SELECT COALESCE(SUM(b2.participants),0) FROM bookings b2 WHERE b2.tour_date_id = td2.id AND b2.status IN ('pending','confirmed') AND b2.created_at >= NOW() - INTERVAL 24 HOUR))";
        $countSql .= " AND id IN (SELECT tour_id FROM tour_dates td2 WHERE departure_date BETWEEN CURDATE() AND CURDATE() + INTERVAL 7 DAY AND td2.available_slots > (SELECT COALESCE(SUM(b2.participants),0) FROM bookings b2 WHERE b2.tour_date_id = td2.id AND b2.status IN ('pending','confirmed') AND b2.created_at >= NOW() - INTERVAL 24 HOUR))";
    } elseif ($departure === 'month') {
        $sql .= " AND id IN (SELECT tour_id FROM tour_dates td2 WHERE departure_date BETWEEN CURDATE() AND CURDATE() + INTERVAL 30 DAY AND td2.available_slots > (SELECT COALESCE(SUM(b2.participants),0) FROM bookings b2 WHERE b2.tour_date_id = td2.id AND b2.status IN ('pending','confirmed') AND b2.created_at >= NOW() - INTERVAL 24 HOUR))";
        $countSql .= " AND id IN (SELECT tour_id FROM tour_dates td2 WHERE departure_date BETWEEN CURDATE() AND CURDATE() + INTERVAL 30 DAY AND td2.available_slots > (SELECT COALESCE(SUM(b2.participants),0) FROM bookings b2 WHERE b2.tour_date_id = td2.id AND b2.status IN ('pending','confirmed') AND b2.created_at >= NOW() - INTERVAL 24 HOUR))";
    } elseif ($departure) {
        $dept = date('Y-m-d', strtotime((string)$departure));
        if ($dept && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$departure)) {
            $sql .= " AND id IN (SELECT tour_id FROM tour_dates td2 WHERE departure_date = ? AND td2.available_slots > (SELECT COALESCE(SUM(b2.participants),0) FROM bookings b2 WHERE b2.tour_date_id = td2.id AND b2.status IN ('pending','confirmed') AND b2.created_at >= NOW() - INTERVAL 24 HOUR))";
            $countSql .= " AND id IN (SELECT tour_id FROM tour_dates td2 WHERE departure_date = ? AND td2.available_slots > (SELECT COALESCE(SUM(b2.participants),0) FROM bookings b2 WHERE b2.tour_date_id = td2.id AND b2.status IN ('pending','confirmed') AND b2.created_at >= NOW() - INTERVAL 24 HOUR))";
            $params[] = $dept;
            $countParams[] = $dept;
        }
    }

    // Sort — gunakan harga efektif dalam IDR ternormalisasi (urutan = harga tampil user)
    $effPriceIdr = "CASE tours.price_currency WHEN 'SGD' THEN (CASE WHEN fs.id IS NOT NULL THEN tours.price * (100 - fs.discount_percent) / 100 ELSE tours.price END) * 12300 WHEN 'USD' THEN (CASE WHEN fs.id IS NOT NULL THEN tours.price * (100 - fs.discount_percent) / 100 ELSE tours.price END) * 16500 ELSE (CASE WHEN fs.id IS NOT NULL THEN tours.price * (100 - fs.discount_percent) / 100 ELSE tours.price END) END";
    $effPrice = $effPriceIdr;
    $sql .= match($sort) {
        'termurah' => " ORDER BY $effPrice ASC, tours.id ASC",
        'termahal' => " ORDER BY $effPrice DESC, tours.id ASC",
        'rating' => " ORDER BY rating DESC, total_reviews DESC, tours.id ASC",
        'popular' => " ORDER BY total_reviews DESC, rating DESC, tours.id ASC",
        default => " ORDER BY tours.created_at DESC, tours.id DESC"
    };

    // Hitung total dulu (untuk clamp pagination)
    $countStmt = db()->prepare($countSql);
    $countStmt->execute($countParams);
    $total = $countStmt->fetchColumn();

    // Pagination: clamp page ke [1, lastPage]
    $lastPage = max(1, (int)ceil($total / $perPage));
    $page = max(1, min((int)$page, $lastPage));
    $offset = ($page - 1) * $perPage;
    $sql .= " LIMIT $perPage OFFSET $offset";

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $tours = $stmt->fetchAll();

    return ['tours' => $tours, 'total' => $total, 'page' => $page, 'perPage' => $perPage, 'lastPage' => $lastPage];
}

/**
 * Cek user login
 */
function isLoggedIn() {
    return isset($_SESSION['user_id']);
}

function getUser() {
    if (!isLoggedIn()) return null;
    $stmt = db()->prepare("SELECT id, name, email, phone, role, reseller_balance, referral_code FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    return $stmt->fetch();
}

/** Ambil role user ('user', 'reseller', 'admin'). */
function getUserRole(int $userId): string {
    $stmt = db()->prepare("SELECT role FROM users WHERE id = ?");
    $stmt->execute([$userId]);
    return $stmt->fetchColumn() ?? 'user';
}

/**
 * Wishlist
 */
/**
 * Harga per tanggal dari price_calendar (fallback harga dasar produk).
 * Return null jika produk tidak ditemukan.
 */
function getPriceForDate($itemType, $itemId, $date, $defaultPrice = null) {
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$date)) {
        return $defaultPrice;
    }
    $stmt = db()->prepare("SELECT price FROM price_calendar WHERE item_type = ? AND item_id = ? AND date = ?");
    $stmt->execute([$itemType, $itemId, $date]);
    $cal = $stmt->fetchColumn();
    if ($cal !== false && $cal !== null) return (float)$cal;

    if ($defaultPrice !== null) return (float)$defaultPrice;

    $tableMap = ['tour' => 'tours', 'hotel' => 'hotels'];
    $colMap = ['tour' => 'price', 'hotel' => 'price_per_night'];
    if (!isset($tableMap[$itemType])) return null;
    $stmt = db()->prepare("SELECT {$colMap[$itemType]} FROM {$tableMap[$itemType]} WHERE id = ?");
    $stmt->execute([$itemId]);
    $base = $stmt->fetchColumn();
    return $base === false ? null : (float)$base;
}

function isWishlisted($userId, $tourId) {
    return isWishlistedItem($userId, 'tour', $tourId);
}

/**
 * Wishlist polimorfik (tour|hotel|attraction|esim).
 * Fungsi tour lama tetap bekerja sebagai wrapper item_type='tour'.
 */
function isWishlistedItem($userId, string $itemType, int $itemId): bool {
    $stmt = db()->prepare("SELECT COUNT(*) FROM wishlists WHERE user_id = ? AND item_type = ? AND item_id = ?");
    $stmt->execute([$userId, $itemType, $itemId]);
    return (int)$stmt->fetchColumn() > 0;
}

function toggleWishlistItem($userId, string $itemType, int $itemId): string {
    if (isWishlistedItem($userId, $itemType, $itemId)) {
        $stmt = db()->prepare("DELETE FROM wishlists WHERE user_id = ? AND item_type = ? AND item_id = ?");
        $stmt->execute([$userId, $itemType, $itemId]);
        return 'removed';
    }
    $stmt = db()->prepare("INSERT IGNORE INTO wishlists (user_id, item_type, item_id, tour_id) VALUES (?, ?, ?, ?)");
    $stmt->execute([$userId, $itemType, $itemId, $itemType === 'tour' ? $itemId : 0]);
    return 'added';
}

function getUserWishlists($userId) {
    $stmt = db()->prepare("SELECT t.* FROM wishlists w JOIN tours t ON w.tour_id = t.id WHERE w.user_id = ? AND w.item_type = 'tour' AND t.is_active = 1 ORDER BY w.created_at DESC");
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

function getUserWishlistItems($userId): array {
    $out = ['tour' => [], 'hotel' => [], 'attraction' => [], 'esim' => []];
    $stmt = db()->prepare("SELECT item_type, item_id FROM wishlists WHERE user_id = ? ORDER BY created_at DESC");
    $stmt->execute([$userId]);
    foreach ($stmt->fetchAll() as $r) {
        $t = $r['item_type'];
        if (isset($out[$t])) $out[$t][] = (int)$r['item_id'];
    }
    return $out;
}

function getWishlistIds($userId) {
    $stmt = db()->prepare("SELECT item_id FROM wishlists WHERE user_id = ? AND item_type = 'tour'");
    $stmt->execute([$userId]);
    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}

/**
 * Ambil detail tour by slug
 */
function getTourBySlug($slug) {
    $stmt = db()->prepare("SELECT * FROM tours WHERE slug = ? AND is_active = 1");
    $stmt->execute([$slug]);
    return $stmt->fetch();
}

/**
 * Ambil detail tour by id
 */
function getTourById($id) {
    $stmt = db()->prepare("SELECT * FROM tours WHERE id = ?");
    $stmt->execute([$id]);
    return $stmt->fetch();
}

/**
 * Ambil tanggal keberangkatan tour
 */
function getTourDates($tourId) {
    $stmt = db()->prepare("SELECT * FROM tour_dates WHERE tour_id = ? AND is_active = 1 AND departure_date >= CURDATE() ORDER BY departure_date ASC");
    $stmt->execute([$tourId]);
    return $stmt->fetchAll();
}

/**
 * Ambil itinerary tour
 */
function getItineraries($tourId) {
    $stmt = db()->prepare("SELECT * FROM itineraries WHERE tour_id = ? ORDER BY day_number ASC");
    $stmt->execute([$tourId]);
    return $stmt->fetchAll();
}

/**
 * Ambil semua kategori
 */
function getCategories() {
    $stmt = db()->query("SELECT DISTINCT category FROM tours WHERE is_active = 1 ORDER BY category ASC");
    return $stmt->fetchAll(PDO::FETCH_COLUMN);
}

/**
 * Ambil URL gambar tour, prioritas: upload > wiki > loremflickr > picsum
 */
function getTourImage($tour, $size = 'medium') {
    // 1. Uploaded image
    if (!empty($tour['cover_image']) && is_file(__DIR__ . '/../uploads/' . $tour['cover_image'])) {
        return BASE_URL . '/uploads/' . $tour['cover_image'];
    }
    // Galeri asli (tour_images) lebih relevan daripada pool generik — pakai foto pertama galeri bila ada.
    try {
        $gal = getTourImages((int)($tour['id'] ?? 0));
        if (!empty($gal)) {
            $gp = (string)($gal[0]['image_path'] ?? '');
            if (preg_match('#^https?://#i', $gp)) return $gp;
            if ($gp !== '' && is_file(__DIR__ . '/../uploads/' . ltrim($gp, '/'))) return BASE_URL . '/uploads/' . ltrim($gp, '/');
        }
    } catch (Throwable $e) {}

    // 2. Wikimedia Commons (via DB — path relatif: wiki/hash.webp)
    if (!empty($tour['wiki_image'])) {
        return BASE_URL . '/uploads/' . $tour['wiki_image'];
    }

    $dimensions = [
        'small'  => '320/240',
        'medium' => '640/480',
        'large'  => '1200/800',
    ];
    $dim = $dimensions[$size] ?? '640/480';

    // 3. Foto nyata deterministik (Unsplash terverifikasi 200) — loremflickr flaky/blank.
    return getTourImageFallback($tour, $size);
}

/**
 * Ambil URL fallback gambar (picsum) jika loremflickr gagal load
 */
function getTourImageFallback($tour, $size = 'medium') {
    // Fallback foto nyata (bukan placeholder teks): kota dari getDestinasiImage bila judul memuat kota,
    // selain itu pool Unsplash terverifikasi bergilir deterministik per tour.
    $title = (string)($tour['title'] ?? '');
    foreach (['Beijing','Shanghai','Chengdu',"Xi'an",'Zhangjiajie','Chongqing','Yunnan','Tokyo','Bali'] as $city) {
        if (stripos($title, $city) !== false) return getDestinasiImage($city);
    }
    $pool = [
        'https://images.unsplash.com/photo-1537953773345-d172ccf13cf1?auto=format&fit=crop&w=800&q=80',
        'https://images.unsplash.com/photo-1525625293386-3f8f99389edd?auto=format&fit=crop&w=800&q=80',
        'https://images.unsplash.com/photo-1449824913935-59a10b8d2000?auto=format&fit=crop&w=800&q=80',
        'https://images.unsplash.com/photo-1477959858617-67f85cf4f1df?auto=format&fit=crop&w=800&q=80',
    ];
    $idx = abs(crc32((string)($tour['id'] ?? $title))) % count($pool);
    return $pool[$idx];
}


/**
 * Ambil gambar destinasi kota dari cache Wikimedia
 */
function getDestinasiImage($city) {
    $cacheFile = __DIR__ . '/../cache/wiki-cities.json';
    if (file_exists($cacheFile)) {
        $cache = json_decode(file_get_contents($cacheFile), true) ?: [];
        if (isset($cache[$city]) && $cache[$city] && str_starts_with((string)$cache[$city], 'http')) {
            return (string)$cache[$city];
        }
    }
    // Foto kota nyata per destinasi (Unsplash terverifikasi 200), unik untuk kota dikenal.
    $known = [
        'Bali' => 'https://images.unsplash.com/photo-1537953773345-d172ccf13cf1?auto=format&fit=crop&w=800&q=80',
        'Jakarta' => 'https://images.unsplash.com/photo-1449824913935-59a10b8d2000?auto=format&fit=crop&w=800&q=80',
        'Bandung' => 'https://images.unsplash.com/photo-1525625293386-3f8f99389edd?auto=format&fit=crop&w=800&q=80',
        'Surabaya' => 'https://images.unsplash.com/photo-1477959858617-67f85cf4f1df?auto=format&fit=crop&w=800&q=80',
        'Yogyakarta' => 'https://images.unsplash.com/photo-1596402184320-417e7178b2cd?auto=format&fit=crop&w=800&q=80',
        'Batam' => 'https://images.unsplash.com/photo-1571003123894-1f0594d2b5d9?auto=format&fit=crop&w=800&q=80',
        'Beijing' => 'https://images.unsplash.com/photo-1542314831-068cd1dbfeeb?auto=format&fit=crop&w=800&q=80',
        'Shanghai' => 'https://images.unsplash.com/photo-1571896349842-33c89424de2d?auto=format&fit=crop&w=800&q=80',
        'Chengdu' => 'https://images.unsplash.com/photo-1520250497591-112f2f40a3f4?auto=format&fit=crop&w=800&q=80',
        'Chongqing' => 'https://images.unsplash.com/photo-1551882547-ff40c63fe5fa?auto=format&fit=crop&w=800&q=80',
        'Harbin' => 'https://images.unsplash.com/photo-1445019980597-93fa8acb246c?auto=format&fit=crop&w=800&q=80',
        'Zhangjiajie' => 'https://images.unsplash.com/photo-1590490360182-c33d57733427?auto=format&fit=crop&w=800&q=80',
        'Guilin' => 'https://images.unsplash.com/photo-1584132967334-10e028bd69f7?auto=format&fit=crop&w=800&q=80',
        'Hangzhou' => 'https://images.unsplash.com/photo-1568084680786-a84f91d1153c?auto=format&fit=crop&w=800&q=80',
        "Xi'an" => 'https://images.unsplash.com/photo-1611892440504-42a792e24d32?auto=format&fit=crop&w=800&q=80',
        'China' => 'https://images.unsplash.com/photo-1595576508898-0ad5c879a061?auto=format&fit=crop&w=800&q=80',
        'Yunnan' => 'https://images.unsplash.com/photo-1512343879784-a960bf40e7f2?auto=format&fit=crop&w=800&q=80',
        'Tokyo' => 'https://images.unsplash.com/photo-1566073771259-6a8506099945?auto=format&fit=crop&w=800&q=80',
    ];
    if (isset($known[$city])) return $known[$city];
    $pool = array_values($known);
    // Fallback deterministik DAN unik per request (hindari gambar sama antar destinasi).
    if (!isset($GLOBALS['__destImgUsed'])) $GLOBALS['__destImgUsed'] = [];
    $idx = abs(crc32((string)$city)) % count($pool);
    for ($i = 0; $i < count($pool); $i++) {
        $u = $pool[($idx + $i) % count($pool)];
        if (!in_array($u, $GLOBALS['__destImgUsed'], true)) { $GLOBALS['__destImgUsed'][] = $u; return $u; }
    }
    return $pool[$idx];
}


/**
 * Validasi kode promo terhadap subtotal. Return ['code','discount'] atau null.
 * Sumber kebenaran tunggal untuk apply-promo-ajax.php dan handler booking.
 */
function validatePromoCode(string $code, float $subtotal): ?array {
    $code = strtoupper(trim($code));
    if ($code === '' || $subtotal <= 0) return null;
    $stmt = db()->prepare("SELECT * FROM promo_codes WHERE code = ? AND is_active = 1 LIMIT 1");
    $stmt->execute([$code]);
    $promo = $stmt->fetch();
    if (!$promo) return null;
    $today = date('Y-m-d');
    if ($today < $promo['valid_from'] || $today > $promo['valid_until']) return null;
    if ($promo['usage_limit'] !== null && $promo['used_count'] >= $promo['usage_limit']) return null;
    if ($promo['min_purchase'] !== null && $subtotal < $promo['min_purchase']) return null;
    if ($promo['discount_type'] === 'percentage') {
        $discount = $subtotal * ((float)$promo['discount_value'] / 100);
        if ($promo['max_discount'] !== null && $discount > (float)$promo['max_discount']) {
            $discount = (float)$promo['max_discount'];
        }
    } else {
        $discount = (float)$promo['discount_value'];
    }
    $discount = min($discount, $subtotal);
    return ['code' => $code, 'discount' => round($discount, 2), 'max_discount' => $promo['max_discount'] !== null ? (float)$promo['max_discount'] : null, 'min_purchase' => $promo['min_purchase'] !== null ? (float)$promo['min_purchase'] : null];
}

/** CSRF token per session (untuk form publik). */
function csrfToken(): string {
    if (session_status() === PHP_SESSION_NONE) session_start();
    if (empty($_SESSION['csrf_token'])) $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf_token'];
}

/** Validasi CSRF token dari POST. */
function csrfCheck(): bool {
    if (session_status() === PHP_SESSION_NONE) session_start();
    $sent = (string)($_POST['csrf_token'] ?? '');
    $known = (string)($_SESSION['csrf_token'] ?? '');
    return $sent !== '' && $known !== '' && hash_equals($known, $sent);
}

/**
 * Hitung sisa slot.
 * Booking pending hanya dihitung 24 jam (setelah itu dianggap abandoned).
 */
function getSisaSlot($tourDateId) {
    $stmt = db()->prepare("
        SELECT td.available_slots - COALESCE(SUM(b.participants), 0) as sisa
        FROM tour_dates td
        LEFT JOIN bookings b ON b.tour_date_id = td.id AND b.status IN ('pending', 'confirmed')
            AND b.created_at >= NOW() - INTERVAL 24 HOUR
        WHERE td.id = ?
        GROUP BY td.id
    ");
    $stmt->execute([$tourDateId]);
    $row = $stmt->fetch();
    return $row ? (int)$row['sisa'] : 0;
}

/**
 * Render bintang rating HTML
 */
function renderStars($rating) {
    $full = floor($rating);
    $half = ($rating - $full) >= 0.5;
    $html = '<span class="text-warning small">';
    for ($i = 0; $i < 5; $i++) {
        if ($i < $full) {
            $html .= '<i class="bi bi-star-fill"></i>';
        } elseif ($i == $full && $half) {
            $html .= '<i class="bi bi-star-half"></i>';
        } else {
            $html .= '<i class="bi bi-star"></i>';
        }
    }
    $html .= '</span>';
    return $html;
}

/**
 * Hitung diskon persen
 */
function getDiskonPersen($tour) {
    if (!empty($tour['original_price']) && $tour['original_price'] > $tour['price']) {
        return round((($tour['original_price'] - $tour['price']) / $tour['original_price']) * 100);
    }
    return 0;
}

/**
 * Ekstrak kata kunci untuk galeri dari judul tour
 */
/**
 * Galeri tour: simpan di tabel tour_images
 */
function getTourImages($tourId) {
    try {
        $stmt = db()->prepare("SELECT * FROM tour_images WHERE tour_id = ? ORDER BY sort_order ASC, id ASC");
        $stmt->execute([$tourId]);
        return $stmt->fetchAll();
    } catch (Throwable $e) { return []; }
}

function getTourGalleryUrls($tour) {
    $imgs = getTourImages($tour['id'] ?? 0);
    if (!empty($imgs)) {
        $urls = [];
        foreach ($imgs as $r) {
            $p = (string)($r['image_path'] ?? '');
            if (preg_match('#^https?://#i', $p)) { $urls[] = $p; continue; }
            if ($p !== '' && is_file(__DIR__ . '/../uploads/' . ltrim($p, '/'))) $urls[] = BASE_URL . '/uploads/' . ltrim($p, '/');
        }
        if ($urls) return $urls;
    }
    $kws = getGalleryKeywords($tour);
    $urls = [];
    foreach (array_slice($kws, 0, 6) as $kw) {
        $urls[] = "https://loremflickr.com/800/600/" . urlencode(strtolower($kw)) . "?lock=" . crc32($kw);
    }
    return $urls;
}
function getGalleryKeywords($tour) {
    $base = $tour['title'];
    $base = preg_replace('/\d+[dD]\d+[nN]?/i', '', $base);
    $base = str_ireplace(['Tour', 'Package', 'Paket', 'Travel', '–', '-'], ' ', $base);
    $base = trim(preg_replace('/\s+/', ' ', $base));

    $keywords = [$base];

    // Tambah variasi kata kunci
    $words = array_filter(explode(' ', $base));
    if (count($words) >= 2) {
        $keywords[] = $words[0] . ' landmark';
        $keywords[] = $words[0] . ' culture';
        if (isset($words[1])) {
            $keywords[] = $words[0] . ' ' . $words[1] . ' view';
        }
    }

    return array_unique($keywords);
}

/**
 * Fasilitas default untuk tour
 */
function getTourFacilities() {
    return [
        ['icon' => 'bi-building', 'label' => t('Hotel Bintang 4')],
        ['icon' => 'bi-bus-front', 'label' => t('Transport AC')],
        ['icon' => 'bi-cup-hot', 'label' => t('Makan Sesuai Itinerary')],
        ['icon' => 'bi-person-badge', 'label' => t('Tour Guide Profesional')],
        ['icon' => 'bi-shield-check', 'label' => t('Asuransi Perjalanan')],
        ['icon' => 'bi-camera', 'label' => t('Dokumentasi')],
    ];
}

/**
 * Ambil tour berdasarkan keyword (destinasi kota)
 */
function getToursByCity($keyword) {
    $stmt = db()->prepare("SELECT * FROM tours WHERE is_active = 1 AND (title LIKE ? OR description LIKE ?) ORDER BY price ASC");
    $like = "%$keyword%";
    $stmt->execute([$like, $like]);
    return $stmt->fetchAll();
}

/**
 * Data destinasi kota terstruktur per kategori
 */
function getCityDestinations() {
    return [
        'China' => [
            ['city' => 'Beijing', 'img' => 'beijing'],
            ['city' => 'Shanghai', 'img' => 'shanghai'],
            ['city' => 'Zhangjiajie', 'img' => 'zhangjiajie'],
            ['city' => 'Chengdu', 'img' => 'chengdu'],
            ['city' => 'Chongqing', 'img' => 'chongqing'],
            ['city' => 'Guizhou', 'img' => 'guizhou'],
            ['city' => 'Yunnan', 'img' => 'yunnan'],
            ['city' => 'Xinjiang', 'img' => 'xinjiang'],
        ],
        'Jepang' => [
            ['city' => 'Tokyo', 'img' => 'tokyo'],
            ['city' => 'Osaka', 'img' => 'osaka'],
            ['city' => 'Kyoto', 'img' => 'kyoto'],
        ],
        'Korea Selatan' => [
            ['city' => 'Seoul', 'img' => 'seoul'],
            ['city' => 'Busan', 'img' => 'busan'],
        ],
        'Vietnam' => [
            ['city' => 'Hanoi', 'img' => 'hanoi'],
            ['city' => 'Da Lat', 'img' => 'dalat'],
            ['city' => 'Sapa', 'img' => 'sapa'],
            ['city' => 'Halong', 'img' => 'halong-bay'],
        ],
    ];
}

/**
 * Hitung jumlah tour di suatu kota
 */
function countToursByCategoryOrTitle($city) {
    try {
        $st = db()->prepare("SELECT COUNT(*) FROM tours WHERE is_active=1 AND category = ?");
        $st->execute([$city]);
        $n = (int)$st->fetchColumn();
        if ($n > 0) return $n;
        $st2 = db()->prepare("SELECT COUNT(*) FROM tours WHERE is_active=1 AND (title LIKE ? OR location_city = ?)");
        $st2->execute(["%$city%", $city]);
        return (int)$st2->fetchColumn();
    } catch (Throwable $e) { return countToursByCity($city); }
}
function countToursByCity($city) {
    $stmt = db()->prepare("SELECT COUNT(*) FROM tours WHERE is_active = 1 AND title LIKE ?");
    $stmt->execute(["%$city%"]);
    return $stmt->fetchColumn();
}

/**
 * Ambil reviews untuk suatu tour
 */
function getTourReviews($tourId) {
    $stmt = db()->prepare("
        SELECT r.*, u.name as user_name
        FROM reviews r
        JOIN users u ON r.user_id = u.id
        WHERE r.tour_id = ? AND r.lang = ?
        ORDER BY r.created_at DESC
    ");
    $stmt->execute([$tourId, getCurrentLang()]);
    return $stmt->fetchAll();
}

function canReview($userId, $tourId) {
    $stmt = db()->prepare("SELECT COUNT(*) FROM bookings WHERE user_id = ? AND tour_id = ? AND status = 'confirmed'");
    $stmt->execute([$userId, $tourId]);
    if ($stmt->fetchColumn() == 0) return false;
    $stmt = db()->prepare("SELECT COUNT(*) FROM reviews WHERE user_id = ? AND tour_id = ?");
    $stmt->execute([$userId, $tourId]);
    return $stmt->fetchColumn() == 0;
}

function getRealRating($tourId) {
    $stmt = db()->prepare("SELECT COALESCE(ROUND(AVG(rating), 1), 0) FROM reviews WHERE tour_id = ?");
    $stmt->execute([$tourId]);
    return (float)$stmt->fetchColumn();
}

function getReviewCount($tourId) {
    $stmt = db()->prepare("SELECT COUNT(*) FROM reviews WHERE tour_id = ?");
    $stmt->execute([$tourId]);
    return (int)$stmt->fetchColumn();
}

/**
 * Generate kode booking unik (contoh: TAT-7A2B1)
 */
function generateBookingCode() {
    $chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
    $code = 'TAT-';
    for ($i = 0; $i < 5; $i++) {
        $code .= $chars[random_int(0, strlen($chars) - 1)];
    }
    // Cek unique
    $stmt = db()->prepare("SELECT COUNT(*) FROM bookings WHERE booking_code = ?");
    $stmt->execute([$code]);
    if ($stmt->fetchColumn() > 0) {
        return generateBookingCode(); // recursive
    }
    return $code;
}

/**
 * Upload & kompres ke WebP untuk dokumen
 */
function uploadWebP($file, $targetDir, $quality = 70) {
    $allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];
    $maxSize = 5 * 1024 * 1024; // 5MB
    $err = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err !== UPLOAD_ERR_OK) return ['success' => false, 'message' => uploadErrorMessage($err, '5MB')];
    if (($file['size'] ?? 0) > $maxSize) return ['success' => false, 'message' => t('Ukuran file terlalu besar') . ' (maks 5MB)'];
    $type = (string)($file['type'] ?? '');
    if (!in_array($type, $allowedTypes, true) && is_uploaded_file($file['tmp_name'] ?? '')) {
        $fi = @finfo_open(FILEINFO_MIME_TYPE);
        if ($fi) {
            $detected = @finfo_file($fi, $file['tmp_name']);
            @finfo_close($fi);
            if (is_string($detected) && $detected !== '') $type = $detected;
        }
    }
    if (!in_array($type, $allowedTypes, true)) return ['success' => false, 'message' => t('Tipe file harus JPG/PNG/WebP')];

    if (!is_dir($targetDir)) mkdir($targetDir, 0755, true);

    $gd = match ($type) {
        'image/jpeg' => @imagecreatefromjpeg($file['tmp_name']),
        'image/png' => @imagecreatefrompng($file['tmp_name']),
        'image/webp' => @imagecreatefromwebp($file['tmp_name']),
        default => null,
    };
    if (!$gd) return ['success' => false, 'message' => t('File rusak')];
    
    // Resize max 1200px
    $w = imagesx($gd); $h = imagesy($gd);
    if ($w > 1200) { $r = 1200/$w; $nw=1200; $nh=(int)($h*$r);
        $rz = imagecreatetruecolor($nw,$nh);
        imagecopyresampled($rz, $gd, 0,0,0,0, $nw,$nh, $w,$h);
        imagedestroy($gd); $gd = $rz;
    }
    
    $filename = uniqid() . '.webp';
    $dest = $targetDir . '/' . $filename;
    imagewebp($gd, $dest, $quality);
    imagedestroy($gd);
    
    return ['success' => true, 'filename' => $filename, 'size' => filesize($dest)];
}

/* ---------- A/B testing ringan (FOLLOW-20260909-104850) ---------- */

/** Varian untuk user/session ini. Deterministik per session, persist di session. */
function abVariant(string $testName): string {
    if (session_status() === PHP_SESSION_NONE) session_start();
    if (isset($_SESSION['ab_variants'][$testName])) return $_SESSION['ab_variants'][$testName];

    $stmt = db()->prepare("SELECT is_active FROM ab_tests WHERE test_name = ?");
    $stmt->execute([$testName]);
    $row = $stmt->fetch();
    if (!$row || !(int)$row['is_active']) return '';

    $stmt = db()->prepare("SELECT variant FROM ab_variants WHERE test_name = ? ORDER BY variant ASC");
    $stmt->execute([$testName]);
    $variants = $stmt->fetchAll(PDO::FETCH_COLUMN);
    if (count($variants) < 2) return '';

    $sid = session_id() ?: bin2hex(random_bytes(8));
    $hash = crc32($testName . '|' . $sid);
    $variant = $variants[$hash % count($variants)];

    $_SESSION['ab_variants'][$testName] = $variant;
    abTrack($testName, $variant);
    return $variant;
}

/** Catat impression (sekali per test/session via unique key). */
function abTrack(string $testName, string $variant): void {
    try {
        $stmt = db()->prepare("INSERT IGNORE INTO ab_impressions (test_name, variant, user_id, session_id) VALUES (?, ?, ?, ?)");
        $stmt->execute([$testName, $variant, $_SESSION['user_id'] ?? null, session_id() ?: bin2hex(random_bytes(8))]);
    } catch (Throwable $e) {
    }
}

/** Tandai konversi untuk test/session ini. */
function abConvert(string $testName): void {
    try {
        $sid = session_id() ?: '';
        if ($sid === '') return;
        db()->prepare("UPDATE ab_impressions SET converted = 1 WHERE test_name = ? AND session_id = ?")->execute([$testName, $sid]);
    } catch (Throwable $e) {
    }
}

/** Ringkasan hasil per test: impressions + konversi per varian. */
function abResults(string $testName): array {
    $stmt = db()->prepare("SELECT variant, COUNT(*) AS impressions, SUM(converted) AS conversions FROM ab_impressions WHERE test_name = ? GROUP BY variant ORDER BY variant");
    $stmt->execute([$testName]);
    return $stmt->fetchAll();
}

/* ---------- Corporate rates (FOLLOW-20260909-104850) ---------- */

/** Diskon corporate user (0 jika bukan anggota / nonaktif). */
function getCorporateDiscount(int $userId): float {
    if ($userId <= 0) return 0.0;
    $stmt = db()->prepare("SELECT cc.discount_percent FROM users u JOIN corporate_companies cc ON cc.id = u.corporate_company_id WHERE u.id = ? AND cc.is_active = 1");
    $stmt->execute([$userId]);
    $pct = $stmt->fetchColumn();
    return $pct !== false ? min(100.0, max(0.0, (float)$pct)) : 0.0;
}

/** Harga final setelah corporate discount. */
function applyCorporateDiscount(int $userId, float $price): float {
    $pct = getCorporateDiscount($userId);
    return $pct > 0 ? round($price * (100 - $pct) / 100, 2) : $price;
}

require_once __DIR__ . '/fcm-push.php';
?>
