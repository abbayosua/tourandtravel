<?php
/**
 * AJAX city/airport search untuk origin/destination pesawat.
 * Sumber utama: NusaTrip airport/search (mengembalikan kode IATA).
 * Fallback: daftar kota bandara statis bila NusaTrip nonaktif/tak terjangkau.
 */
require_once 'includes/config.php';
require_once 'includes/db.php';
require_once 'includes/nusatrip.php';

header('Content-Type: application/json; charset=utf-8');

$q = trim($_GET['q'] ?? '');
if (strlen($q) < 1) { echo json_encode([]); exit; }

// Fallback statis + peta kode IATA → kota (dipakai juga saat API hanya
// mengembalikan kode tanpa nama kota, mis. query "CGK").
$staticCities = [
    'Jakarta (CGK)', 'Jakarta (HLP)', 'Denpasar (DPS)', 'Surabaya (SUB)',
    'Yogyakarta (YIA)', 'Yogyakarta (JOG)', 'Medan (KNO)', 'Makassar (UPG)',
    'Bandung (BDO)', 'Batam (BTH)', 'Palembang (PLM)', 'Semarang (SRG)',
    'Solo (SOC)', 'Balikpapan (BPN)', 'Pekanbaru (PKU)', 'Manado (MDC)',
    'Padang (PDG)', 'Lombok (LOP)', 'Banjarmasin (BDJ)', 'Pontianak (PNK)',
    'Jambi (DJB)', 'Bengkulu (BKS)', 'Ambon (AMQ)', 'Jayapura (DJJ)',
    'Kupang (KOE)', 'Mataram (AMI)', 'Tanjung Pinang (TNJ)', 'Tarakan (TRK)',
    'Singapore (SIN)', 'Kuala Lumpur (KUL)', 'Bangkok (BKK)',
    'Tokyo (NRT)', 'Tokyo (HND)', 'Osaka (KIX)', 'Seoul (ICN)',
    'Hong Kong (HKG)', 'Taipei (TPE)', 'Dubai (DXB)',
];
$codeCity = [];
foreach ($staticCities as $sc) {
    if (preg_match('/^(.+?) \(([A-Z]{3})\)$/', $sc, $mm)) $codeCity[$mm[2]] = $mm[1];
}

/** Format label NusaTrip (HTML) → "Kota (IATA) · Nama Bandara". */
function cityAjaxAirportLabel(array $a, array $codeCity = []): ?array {
    $code = strtoupper((string)($a['value'] ?? ''));
    if (!preg_match('/^[A-Z]{3}$/', $code)) return null; // skip _JKT (all airports) dll.
    $raw = (string)($a['label'] ?? '');
    $city = '';
    if (preg_match('/<strong>(.*?)<\/strong>/s', $raw, $m)) $city = trim(html_entity_decode(strip_tags($m[1])));
    $airport = '';
    if (preg_match('/\([A-Z]{3}\s*:\s*([^)]+)\)/s', $raw, $m)) $airport = trim($m[1]);
    if (($city === '' || strcasecmp($city, $code) === 0) && isset($codeCity[$code])) $city = $codeCity[$code];
    $airport = trim($airport);
    $cityLabel = $city !== '' ? $city : ($airport !== '' && strtoupper($airport) !== $code ? $airport : '');
    $label = $cityLabel !== '' ? $cityLabel . ' (' . $code . ')' : $code;
    if ($airport !== '' && strtoupper($airport) !== $code && strcasecmp($airport, $cityLabel) !== 0) $label .= ' · ' . $airport;
    return ['label' => $label, 'code' => $code];
}

$result = [];
if (function_exists('nusaModuleEnabled') && nusaModuleEnabled()) {
    $res = nusaAirportSearch($q);
    $rows = $res['data'] ?? null;
    if (($res['http'] ?? 0) === 200 && is_array($rows)) {
        $seen = [];
        foreach ($rows as $a) {
            if (!is_array($a)) continue;
            $item = cityAjaxAirportLabel($a, $codeCity);
            if ($item === null || isset($seen[$item['code']])) continue;
            $seen[$item['code']] = true;
            $result[] = ['label' => $item['label']];
            if (count($result) >= 8) break;
        }
    }
}

if (!$result) {
    // Fallback statis (NusaTrip nonaktif / tak terjangkau).
    $ql = strtolower($q);
    foreach ($staticCities as $city) {
        if (strpos(strtolower($city), $ql) !== false) {
            $result[] = ['label' => $city];
            if (count($result) >= 8) break;
        }
    }
}

echo json_encode($result);
