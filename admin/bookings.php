<?php
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';
require_once 'includes/admin-access.php';
requireAdminPage();

$adminId = $_SESSION['user_id'] ?? 0;

// Fase 3: approve/reject refund (tour bookings)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['refund_action'], $_POST['id'])) {
    if (!csrfCheck()) { http_response_code(403); exit('CSRF'); }
    require_once '../includes/refund.php';
    $refundBookingId = (int)$_POST['id'];
    $approve = $_POST['refund_action'] === 'approve';
    [$rok, $rmsg] = decideRefund($refundBookingId, $approve, (int)$adminId);
    header('Location: bookings.php?type=tour&refund_msg=' . ($rok ? 'ok' : 'fail') . '&rmsg=' . urlencode($rmsg));
    exit;
}

// Update status (with table/type mapping)
// Kunci unik modal per baris. Vertikal tour memakai id polos demi kompatibilitas
// selector e2e lama; vertikal lain wajib berprefiks karena id antar tabel bisa sama.
function bookingModalKey(string $btype, int $id): string {
    return $btype === 'tour' ? (string)$id : $btype . '-' . $id;
}

$tableMap = [
    'tour' => 'bookings',
    'attraction' => 'attraction_bookings',
    'transfer' => 'transfer_bookings',
    'train' => 'train_bookings',
    'esim' => 'connectivity_bookings',
    'hotel' => 'hotel_bookings',
    'flight' => 'flight_bookings',
    'ferry' => 'ferry_bookings',
    'rental' => 'rental_bookings',
];



if ($_SERVER['REQUEST_METHOD'] === 'POST' && (isset($_POST['update_status']) || isset($_GET['update_status']))) {
    if (!csrfCheck()) { http_response_code(403); exit('CSRF'); }
    $id = (int)($_POST['update_status'] ?? $_GET['update_status']);
    $status = $_POST['status'] ?? $_GET['status'] ?? 'pending';
    $type = $_POST['type'] ?? $_GET['type'] ?? 'tour';
    $note = trim($_POST['admin_note'] ?? '');
    if (in_array($status, ['pending', 'confirmed', 'cancelled', 'paid', 'refunded']) && isset($tableMap[$type])) {
        $table = $tableMap[$type];
        $hasAdminNote = (bool)db()->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = " . db()->quote($table) . " AND COLUMN_NAME = 'admin_note'")->fetchColumn();
        $hasCogs = (bool)db()->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = " . db()->quote($table) . " AND COLUMN_NAME = 'cogs'")->fetchColumn();
        $cogs = isset($_POST['cogs']) && $_POST['cogs'] !== '' ? max(0, (float)$_POST['cogs']) : null;
        // Enum status per tabel beragam (bookings: pending/confirmed/cancelled).
        // 'paid' dipetakan ke kolom status yang sah + payment_status='paid' bila ada.
        $enumStmt = db()->prepare("SELECT COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = 'status'");
        $enumStmt->execute([$table]);
        $colType = (string)($enumStmt->fetchColumn() ?: '');
        $allowedSt = [];
        if (preg_match_all("/'([^']+)'/", $colType, $mm)) $allowedSt = $mm[1];
        $dbStatus = $status;
        $extraSets = [];
        if ($status === 'paid') {
            $dbStatus = in_array('confirmed', $allowedSt, true) ? 'confirmed' : $status;
            $hasPaySt = (bool)db()->query("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = " . db()->quote($table) . " AND COLUMN_NAME = 'payment_status'")->fetchColumn();
            if ($hasPaySt) $extraSets[] = "payment_status = 'paid'";
        } elseif ($status === 'refunded' && !in_array('refunded', $allowedSt, true)) {
            $dbStatus = in_array('cancelled', $allowedSt, true) ? 'cancelled' : $status;
        }
        if ($allowedSt && !in_array($dbStatus, $allowedSt, true)) { header('Location: bookings.php?msg=updated'); exit; }
        $status = $dbStatus;
        $sets = ["status = ?"];
        $vals = [$status];
        foreach ($extraSets as $es) $sets[] = $es;
        // Hanya sentuh catatan bila form memang mengirim field admin_note,
        // supaya catatan bisa dikosongkan dan form status/COGS tidak menghapusnya.
        if ($hasAdminNote && array_key_exists('admin_note', $_POST)) { $sets[] = "admin_note = ?"; $vals[] = $note; }
        if ($hasCogs && $cogs !== null) { $sets[] = "cogs = ?"; $vals[] = $cogs; }
        $vals[] = $id;
        db()->prepare("UPDATE `$table` SET " . implode(", ", $sets) . " WHERE id = ?")->execute($vals);

        // Loyalty + TravelPoints saat admin menandai booking sudah dibayar (idempotent)
        if (in_array($status, ['paid', 'confirmed'], true)) {
            require_once '../includes/points.php';
            awardLoyaltyOnPaid($type, $id);
        }

        // Refund reseller balance on cancellation
        if ($status === 'cancelled' && $type === 'tour') {
            $resRow = db()->prepare("SELECT user_id, total_price FROM bookings WHERE id = ? AND booking_source = 'reseller'");
            $resRow->execute([$id]);
            if ($res = $resRow->fetch()) {
                topUpReseller((int)$res['user_id'], (float)$res['total_price']);
            }
        }

        require_once '../includes/notifications.php';
        require_once '../includes/email.php';

        // Mapping kolom per vertikal
        $codeCol = $type === 'hotel' ? 'id' : ($type === 'flight' ? 'id' : 'booking_code');
        $nq = db()->prepare("SELECT * FROM `$table` WHERE id = ?");
        $nq->execute([$id]);
        $row = $nq->fetch();

        if ($row) {
            $userEmail = $row['email'] ?? null;
            $userId = isset($row['user_id']) ? (int)$row['user_id'] : 0;
            $code = $row['booking_code'] ?? ('#' . $id);
            $trackLink = $type === 'tour' ? (BASE_URL . '/track.php?code=' . $code) : BASE_URL . '/my-bookings.php';

            // Notifikasi in-app (semua vertikal yang punya user_id)
            if ($userId > 0) {
                addNotification($userId, 'status', sprintf(t('Status booking: %s'), $status), sprintf(t('Booking %s'), $code) . ($note !== '' ? ' — ' . $note : ''), $trackLink);
            }
            // Email status (semua vertikal dengan email terdaftar)
            if (!empty($userEmail)) {
                sendEmailTemplate($userEmail, 'booking-status', [
                    'booking_code' => $code,
                    'status' => $status,
                    'admin_note' => $note,
                    'track_link' => $trackLink,
                    'subject' => sprintf(t('Status Booking - %s'), $code),
                ], null);
            }

            // Push notification ke user (bahasa sesuai cookie pref user, fallback id)
            if ($userId > 0 && defined('FCM_SERVER_KEY') && FCM_SERVER_KEY !== '') {
                $pushLang = 'id';
                try {
                    $lu = db()->prepare("SELECT lang FROM fcm_tokens WHERE user_id = ? AND lang IS NOT NULL ORDER BY updated_at DESC LIMIT 1");
                    $lu->execute([$userId]);
                    $langPref = $lu->fetchColumn();
                    if (isValidLang($langPref)) $pushLang = $langPref;
                } catch (Throwable $e) {}
                $pushMsgs = [
                    'id' => ['Status Booking: ' . ucfirst($status), 'Booking ' . $code . ($status === 'confirmed' ? ' telah dikonfirmasi' : '')],
                    'en' => ['Booking Status: ' . ucfirst($status), 'Booking ' . $code . ($status === 'confirmed' ? ' has been confirmed' : '')],
                    'zh' => ['订单状态：' . ucfirst($status), '订单 ' . $code . ($status === 'confirmed' ? ' 已确认' : '')],
                ];
                $pm = $pushMsgs[$pushLang] ?? $pushMsgs['id'];
                sendPushNotification([$userId], $pm[0], $pm[1], ['type' => 'booking', 'deeplink' => '/my-bookings/' . $code]);
            }
        }

        header('Location: bookings.php?msg=updated'); exit;
    }
}

// Hapus booking (POST + CSRF)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_booking'])) {
    if (!csrfCheck()) { http_response_code(403); exit('CSRF'); }
    $id = (int)$_POST['delete_booking'];
    $type = $_POST['type'] ?? 'tour';
    if (isset($tableMap[$type])) {
        $table = $tableMap[$type];
        db()->prepare("DELETE FROM `$table` WHERE id = ?")->execute([$id]);
    }
    header('Location: bookings.php?msg=deleted'); exit;
}

// Kelola peserta tour (ubah nama / hapus / tambah)
require_once '../includes/participants.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['pax_update'])) {
    if (!csrfCheck()) { http_response_code(403); exit('CSRF'); }
    $bid = (int)($_POST['booking_id'] ?? 0);
    $names = is_array($_POST['pax_name'] ?? null) ? $_POST['pax_name'] : [];
    if ($bid && $names) updateParticipantNames($bid, $names);
    header('Location: bookings.php?type=tour&msg=pax_updated'); exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['pax_add'])) {
    if (!csrfCheck()) { http_response_code(403); exit('CSRF'); }
    $bid = (int)($_POST['booking_id'] ?? 0);
    $nm = trim($_POST['new_pax_name'] ?? '');
    $pf = null;
    if (isset($_FILES['new_pax_file']) && (int)($_FILES['new_pax_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        $up = uploadWebP($_FILES['new_pax_file'], dirname(__DIR__) . '/uploads/passports');
        if ($up['success']) $pf = $up['filename'];
    }
    if ($bid && $nm !== '') addParticipant($bid, $nm, $pf);
    header('Location: bookings.php?type=tour&msg=pax_updated'); exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_pax'], $_POST['booking'])) {
    if (!csrfCheck()) { http_response_code(403); exit('CSRF'); }
    deleteParticipant((int)$_POST['booking'], (int)$_POST['delete_pax']);
    header('Location: bookings.php?type=tour&msg=pax_updated'); exit;
}

$msg = '';
if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'updated') $msg = t('Status booking berhasil diperbarui');
    if ($_GET['msg'] === 'deleted') $msg = t('Booking berhasil dihapus');
    if ($_GET['msg'] === 'pax_updated') $msg = t('Data peserta berhasil diperbarui');
}

// Filter
$statusFilter = $_GET['status'] ?? '';
$typeFilter = $_GET['type'] ?? '';

$all = [];

// Tours
if (!$typeFilter || $typeFilter === 'tour') {
    $sql = "SELECT b.*, t.title as item_title, td.departure_date, 'tour' AS btype, CONCAT(b.participants, ' org') AS qty_label, b.participants AS qty_num, 'org' AS qty_unit,
            (SELECT amount FROM booking_addons ba WHERE ba.booking_type='tour' AND ba.booking_id = b.id AND ba.type='insurance') AS insurance_premi
            FROM bookings b JOIN tours t ON b.tour_id = t.id JOIN tour_dates td ON b.tour_date_id = td.id";
    $params = [];
    if ($statusFilter) { $sql .= " WHERE b.status = ?"; $params[] = $statusFilter; }
    $sql .= " ORDER BY b.created_at DESC";
    $st = db()->prepare($sql); $st->execute($params);
    foreach ($st->fetchAll() as $r) { $r['date_label'] = $r['departure_date']; $all[] = $r; }
}

// Attractions
if (!$typeFilter || $typeFilter === 'attraction') {
    $sql = "SELECT ab.*, a.name as item_title, 'attraction' AS btype, CONCAT(ab.quantity, ' tiket') AS qty_label, ab.quantity AS qty_num, 'tiket' AS qty_unit, ab.visit_date AS date_label
            FROM attraction_bookings ab JOIN attractions a ON ab.attraction_id = a.id";
    $params = [];
    if ($statusFilter) { $sql .= " WHERE ab.status = ?"; $params[] = $statusFilter; }
    $sql .= " ORDER BY ab.created_at DESC";
    $st = db()->prepare($sql); $st->execute($params);
    $all = array_merge($all, $st->fetchAll());
}

// Transfers
if (!$typeFilter || $typeFilter === 'transfer') {
    $sql = "SELECT tb.*, tr.name as item_title, 'transfer' AS btype, CONCAT(tb.passengers, ' pax') AS qty_label, tb.passengers AS qty_num, 'pax' AS qty_unit, tb.pickup_date AS date_label
            FROM transfer_bookings tb JOIN transfers tr ON tb.transfer_id = tr.id";
    $params = [];
    if ($statusFilter) { $sql .= " WHERE tb.status = ?"; $params[] = $statusFilter; }
    $sql .= " ORDER BY tb.created_at DESC";
    $st = db()->prepare($sql); $st->execute($params);
    $all = array_merge($all, $st->fetchAll());
}

// Trains
if (!$typeFilter || $typeFilter === 'train') {
    $sql = "SELECT tb.*, COALESCE(tr.name, tb.train_name) as item_title, 'train' AS btype, CONCAT(tb.seats, ' kursi') AS qty_label, tb.seats AS qty_num, 'kursi' AS qty_unit, tb.travel_date AS date_label
            FROM train_bookings tb LEFT JOIN trains tr ON tb.train_id = tr.id";
    $params = [];
    if ($statusFilter) { $sql .= " WHERE tb.status = ?"; $params[] = $statusFilter; }
    $sql .= " ORDER BY tb.created_at DESC";
    $st = db()->prepare($sql); $st->execute($params);
    $all = array_merge($all, $st->fetchAll());
}

// eSIM
if (!$typeFilter || $typeFilter === 'esim') {
    $sql = "SELECT cb.*, cp.name as item_title, 'esim' AS btype, CONCAT(cb.quantity, ' pcs') AS qty_label, cb.quantity AS qty_num, 'pcs' AS qty_unit
            FROM connectivity_bookings cb JOIN connectivity_products cp ON cb.product_id = cp.id";
    $params = [];
    if ($statusFilter) { $sql .= " WHERE cb.status = ?"; $params[] = $statusFilter; }
    $sql .= " ORDER BY cb.created_at DESC";
    $st = db()->prepare($sql); $st->execute($params);
    foreach ($st->fetchAll() as $r) { $r['date_label'] = null; $all[] = $r; }
}

// Hotels
if (!$typeFilter || $typeFilter === 'hotel') {
    $sql = "SELECT hb.*, h.name as item_title, hr.name as room_name, hr.bed_type, hr.max_guest, 'hotel' AS btype,
                   CONCAT(hb.rooms, ' kamar') AS qty_label, hb.rooms AS qty_num, 'kamar' AS qty_unit,
                   CONCAT(hb.checkin, ' → ', hb.checkout) AS date_label
            FROM hotel_bookings hb JOIN hotels h ON hb.hotel_id = h.id LEFT JOIN hotel_rooms hr ON hb.room_id = hr.id";
    $params = [];
    if ($statusFilter) { $sql .= " WHERE hb.status = ?"; $params[] = $statusFilter; }
    $sql .= " ORDER BY hb.created_at DESC";
    $st = db()->prepare($sql); $st->execute($params);
    $all = array_merge($all, $st->fetchAll());
}

// Flights
if (!$typeFilter || $typeFilter === 'flight') {
    try {
        $sql = "SELECT fb.*, CONCAT(f.airline, ' ', f.flight_number) as item_title, f.from_city, f.to_city,
                       'flight' AS btype, CONCAT(fb.seats, ' pax') AS qty_label, fb.seats AS qty_num, 'pax' AS qty_unit, fb.departure_date AS date_label
                FROM flight_bookings fb JOIN flight_schedules fs ON fb.schedule_id = fs.id JOIN flights f ON fs.flight_id = f.id";
        $params = [];
        if ($statusFilter) { $sql .= " WHERE fb.status = ?"; $params[] = $statusFilter; }
        $sql .= " ORDER BY fb.created_at DESC";
        $st = db()->prepare($sql); $st->execute($params);
        $all = array_merge($all, $st->fetchAll());
    } catch (Throwable $e) { /* tabel flight_bookings belum ada */ }
}

// Ferries
if (!$typeFilter || $typeFilter === 'ferry') {
    try {
        $sql = "SELECT fb.*, CONCAT(fb.company, ': ', fb.route_from, ' → ', fb.route_to) as item_title,
                       'ferry' AS btype, CONCAT(fb.passengers, ' pax') AS qty_label, fb.passengers AS qty_num, 'pax' AS qty_unit, fb.departure_date AS date_label
                FROM ferry_bookings fb";
        $params = [];
        if ($statusFilter) { $sql .= " WHERE fb.status = ?"; $params[] = $statusFilter; }
        $sql .= " ORDER BY fb.created_at DESC";
        $st = db()->prepare($sql); $st->execute($params);
        $all = array_merge($all, $st->fetchAll());
    } catch (Throwable $e) { /* tabel ferry_bookings belum ada */ }
}

// Rentals
if (!$typeFilter || $typeFilter === 'rental') {
    try {
        $sql = "SELECT rb.*, rb.car_name as item_title, 'rental' AS btype, CONCAT(rb.days, ' hari') AS qty_label, rb.days AS qty_num, 'hari' AS qty_unit, rb.pickup_date AS date_label
                FROM rental_bookings rb";
        $params = [];
        if ($statusFilter) { $sql .= " WHERE rb.status = ?"; $params[] = $statusFilter; }
        $sql .= " ORDER BY rb.created_at DESC";
        $st = db()->prepare($sql); $st->execute($params);
        $all = array_merge($all, $st->fetchAll());
    } catch (Throwable $e) { /* tabel rental_bookings belum ada */ }
}

usort($all, function ($a, $b) { return strtotime($b['created_at']) - strtotime($a['created_at']); });
$q = trim($_GET['q'] ?? '');
if ($q !== '') $all = array_values(array_filter($all, fn($r) => stripos(json_encode($r), $q) !== false));
$allTotal = count($all);
$perPage = 50;
$page = max(1, (int)($_GET['page'] ?? 1));
$maxPage = max(1, (int)ceil($allTotal / $perPage));
if ($page > $maxPage) $page = $maxPage;
$paged = array_slice($all, ($page - 1) * $perPage, $perPage);
// Modal/pax map: batasi ke baris halaman ini agar query ringan
$tourBookingIds = [];
foreach ($paged as $r) { if (($r['btype'] ?? '') === 'tour') $tourBookingIds[] = (int)$r['id']; }
$participantMap = getBookingParticipantsMap($tourBookingIds);

$typeName = ['tour' => t('Tour'), 'attraction' => t('Atraksi'), 'transfer' => t('Transfer'), 'train' => t('Kereta'), 'esim' => 'eSIM', 'hotel' => t('Hotel'), 'flight' => t('Pesawat'), 'ferry' => t('Ferry'), 'rental' => t('Rental')];
$typeBadge = ['tour' => 'primary', 'attraction' => 'info', 'transfer' => 'warning text-dark', 'train' => 'success', 'esim' => 'secondary', 'hotel' => 'danger', 'flight' => 'dark', 'ferry' => 'info', 'rental' => 'warning text-dark'];

// Daftar peserta multi-peserta (tour) — dipindah ke atas (pagination)

$pageTitle = t('Kelola Booking');
if (!function_exists('bookingStatusLabel')) { function bookingStatusLabel($st) { $m = ['pending' => t('Pending'), 'confirmed' => t('Dikonfirmasi'), 'cancelled' => t('Dibatalkan'), 'paid' => t('Dibayar'), 'refunded' => t('Refund')]; return $m[$st] ?? ucfirst((string)$st); } }
require_once 'includes/admin-header.php';
?>

<style>
/* Panel status hanya tampil saat <details> terbuka; JS memindahkan panel ke body saat open. */
.status-menu:not([open]) > .status-menu-panel{display:none!important}
/* Hanya kolom AKSI yang sticky. Kolom STATUS yang ikut dipin membuat pill
   menutupi sebagian kolom Kontak/Qty saat lebar 1280-1440. */
#adminContent .admin-table th.col-status,#adminContent .admin-table td.col-status{position:static!important;right:auto!important;left:auto!important;box-shadow:none!important}
/* Kolom # muat 5 digit id dan badge status tidak boleh di-ellipsis. */
#adminContent .admin-table.booking-table th:nth-child(1){width:64px!important}
#adminContent .admin-table.booking-table th:nth-child(11),
#adminContent .admin-table.booking-table td.col-status{width:96px!important;min-width:96px!important;max-width:96px!important}
#adminContent .admin-table.booking-table td.col-status .badge{max-width:none!important;overflow:visible!important;text-overflow:clip!important}
/* Jangan mampatkan kolom di bawah 1600px: lebih baik tabel digeser daripada
   kode/rupiah/item ter-ellipsis. Aksi juga tidak sticky agar tak menutupi isi. */
#adminContent .admin-table.booking-table{min-width:1600px}
#adminContent .admin-table.booking-table th.col-action,
#adminContent .admin-table.booking-table td.col-action{position:static!important;right:auto!important;left:auto!important;box-shadow:none!important}
@media (max-width:767.98px){#adminContent .booking-table td.col-item{white-space:normal!important}}
</style>

<?php if (isset($_GET['refund_msg'])): ?>
    <div class="alert alert-<?= $_GET['refund_msg'] === 'ok' ? 'success' : 'danger' ?> py-2 small" data-testid="refund-admin-msg">
        <?= e($_GET['rmsg'] ?? '') ?>
    </div>
<?php endif; ?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="fw-bold mb-0"><?= t('Kelola Booking') ?></h4>
    <div class="d-flex gap-2 flex-wrap align-items-center booking-filter-bar">
        <form method="GET" class="d-flex gap-1 align-items-center flex-nowrap" style="min-width:280px">
            <?php if ($statusFilter): ?><input type="hidden" name="status" value="<?= e($statusFilter) ?>"><?php endif; ?>
            <?php if ($typeFilter): ?><input type="hidden" name="type" value="<?= e($typeFilter) ?>"><?php endif; ?>
            <input type="text" name="q" class="form-control form-control-sm" placeholder="<?= t('Cari') ?>" value="<?= e($q) ?>" data-testid="admin-list-search">
            <button type="submit" class="btn btn-sm btn-outline-primary"><?= t('Cari') ?></button>
        </form>
        <a href="bookings.php" class="btn btn-sm <?= !$statusFilter && !$typeFilter ? 'btn-primary' : 'btn-outline-primary' ?>"><?= t('Semua') ?></a>
        <?php foreach (['pending', 'confirmed', 'cancelled'] as $st): ?>
        <a href="bookings.php?status=<?= $st ?><?= $typeFilter ? "&type=$typeFilter" : '' ?>" class="btn btn-sm <?= $statusFilter === $st ? 'btn-primary' : 'btn-outline-primary' ?>"><?= e(bookingStatusLabel($st)) ?></a>
        <?php endforeach; ?>
    </div>
</div>

<!-- Tab per vertikal -->
<ul class="nav nav-pills mb-3 flex-wrap" data-testid="booking-tabs">
    <li class="nav-item"><a class="nav-link <?= !$typeFilter ? 'active' : '' ?>" href="bookings.php<?= $statusFilter ? "?status=$statusFilter" : '' ?>"><?= t('Semua Tipe') ?></a></li>
    <?php foreach ($typeName as $tk => $tn): ?>
    <li class="nav-item"><a class="nav-link <?= $typeFilter === $tk ? 'active' : '' ?>" href="bookings.php?type=<?= $tk ?><?= $statusFilter ? "&status=$statusFilter" : '' ?>" data-testid="tab-<?= $tk ?>"><?= $tn ?></a></li>
    <?php endforeach; ?>
</ul>

<?php if ($msg): ?>
    <div class="alert alert-success alert-dismissible py-2"><?= e($msg) ?><button class="btn-close" data-bs-dismiss="alert"></button></div>
<?php endif; ?>

<div class="card border-0 shadow-sm">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0 admin-table booking-table">
                <thead class="table-light">
                    <tr>
                        <th>#</th>
                        <th><?= t('Kode') ?></th>
                        <th><?= t('Nama') ?></th>
                        <th><?= t('Item') ?></th>
                        <th><?= t('Tipe') ?></th>
                        <th><?= t('Tanggal') ?></th>
                        <th><?= t('Qty') ?></th>
                        <th><?= t('Total') ?></th>
                        <th class="d-none"><?= t('COGS') ?></th>
                        <th><?= t('Kontak') ?></th>
                        <th class="col-status">Status</th>
                        <th class="col-action">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($paged as $b): ?>
                    <?php $btype = $b['btype']; $modalKey = bookingModalKey($btype, (int)$b['id']); ?>
                    <tr>
                        <td><?= $b['id'] ?></td>
                        <td><strong class="small" style="font-size: 11px;"><?= e($b['booking_code'] ?? '-') ?></strong></td>
                        <td class="col-name" title="<?= e($b['name']) ?>"><strong><?= e(mb_strimwidth($b['name'], 0, 28, '…')) ?></strong></td>
                        <td class="col-item" title="<?= e($b['item_title']) ?>"><small><?= e(mb_strimwidth($b['item_title'], 0, 42, '…')) ?></small></td>
                        <td><span class="badge bg-<?= $typeBadge[$btype] ?>"><?= $typeName[$btype] ?></span><?= !empty($b['booking_source']) && $b['booking_source'] === 'reseller' ? ' <span class="badge bg-success" title="' . t('Reseller booking') . '"><i class="bi bi-shop"></i> ' . t('Reseller') . '</span>' : '' ?></td>
                        <td class="col-date" title="<?= e((string)($b['date_label'] ?? '')) ?>"><small><?= !empty($b['date_label']) ? date('d/m/y', strtotime(explode(' → ', (string)$b['date_label'])[0])) . (str_contains((string)$b['date_label'], ' → ') ? '<br>→ ' . date('d/m/y', strtotime(explode(' → ', (string)$b['date_label'])[1])) : '') : '-' ?></small></td>
                        <td><?= e($b['qty_num'] ?? '') ?><?= isset($b['qty_num']) ? ' ' . t($b['qty_unit'] ?? '') : e($b['qty_label']) ?></td>
                        <td><?= formatRupiah($b['total_price']) ?><?= $btype === 'tour' && !empty($b['insurance_premi']) ? ' <span class="badge bg-success-subtle text-success" title="' . t('Asuransi perjalanan') . '"><i class="bi bi-shield-check"></i> +' . formatRupiah((float)$b['insurance_premi']) . '</span>' : '' ?></td>
                        <td data-testid="cogs-cell" class="d-none">
                            <small class="text-muted"><?= formatRupiah($b['cogs'] ?? 0) ?></small>
                            <form method="POST" data-submit-once action="bookings.php?update_status=<?= $b['id'] ?>&status=<?= e($b['status']) ?>&type=<?= $btype ?>"><input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="update_status" value="<?= $b['id'] ?>"><input type="hidden" name="status" value="<?= e($b['status']) ?>"><input type="hidden" name="type" value="<?= $btype ?>">
                                <input type="number" name="cogs" class="form-control form-control-sm" value="<?= e($b['cogs'] ?? 0) ?>" min="0" step="0.01" aria-label="<?= t('COGS') ?>">
                                <button type="submit" class="btn btn-sm btn-outline-secondary" title="<?= t('Simpan COGS') ?>"><i class="bi bi-check"></i></button>
                            </form>
                        </td>
                        <td class="col-contact">
                            <?php if ($btype === 'hotel'): ?>
                                <small class="d-block" data-testid="hotel-room-detail"><?= t('Kamar') ?>: <strong><?= e($b['room_name'] ?? '-') ?></strong></small>
                                <small class="d-block text-muted"><?= t('Kasur') ?>: <?= e($b['bed_type'] ?? '-') ?> · <?= (int)($b['max_guest'] ?? 0) ?> <?= t('Tamu') ?>/<?= t('Kamar') ?></small>
                            <?php elseif ($btype === 'flight'): ?>
                                <small class="d-block" data-testid="flight-offer-detail"><?= e($b['from_city'] ?? '') ?> → <?= e($b['to_city'] ?? '') ?></small>
                                <small class="d-block text-muted"><?= t('Jadwal') ?> #<?= (int)($b['schedule_id'] ?? 0) ?><?= !empty($b['offer_id']) ? ' · ' . t('Offer') . ' ' . e($b['offer_id']) : '' ?></small>
                            <?php elseif (!empty($b['passport_photo'])): ?>
                                <button type="button" class="btn btn-link p-0 text-primary small align-baseline" data-passport="../uploads/passports/<?= e($b['passport_photo']) ?>"><?= t('Foto') ?></button>
                            <?php endif; ?>
                            <a href="https://wa.me/<?= preg_replace('/[^0-9]/', '', $b['phone']) ?>" target="_blank" class="text-success small"><?= e($b['phone']) ?></a>
                            <?php if ($btype === 'tour' && !empty($participantMap[$b['id']])): ?>
                            <button type="button" class="btn btn-sm btn-outline-secondary d-block mt-1" data-bs-toggle="modal" data-bs-target="#paxModal<?= $modalKey ?>" data-testid="pax-view-<?= $modalKey ?>"><i class="bi bi-people"></i> <?= t('Peserta') ?> (<?= count($participantMap[$b['id']]) ?>)</button>
                            <?php endif; ?>
                        </td>
                        <td class="col-status">
                            <span class="badge bg-<?= in_array($b['status'], ['confirmed', 'paid'], true) ? 'success' : ($b['status'] === 'pending' ? 'warning text-dark' : ($b['status'] === 'refunded' ? 'info' : 'danger')) ?>">
                                <?= e(bookingStatusLabel($b['status'])) ?>
                            </span>
                            <?php if ($btype === 'tour' && ($b['refund_status'] ?? 'none') === 'requested'): ?>
                                <span class="badge bg-warning text-dark" data-testid="refund-requested-<?= $b['id'] ?>"><i class="bi bi-cash-coin"></i> <?= t('Refund') ?></span>
                            <?php elseif ($btype === 'tour' && ($b['refund_status'] ?? 'none') === 'approved'): ?>
                                <span class="badge bg-info"><?= t('Refund') ?> <?= formatRupiah((float)($b['refund_amount'] ?? 0)) ?></span>
                            <?php elseif ($btype === 'tour' && ($b['refund_status'] ?? 'none') === 'rejected'): ?>
                                <span class="badge bg-secondary"><?= t('Refund') ?> <?= t('ditolak') ?></span>
                            <?php endif; ?>
                            <?php if (!empty($b['admin_note'])): ?><small class="d-block text-muted" style="max-width:140px;" title="<?= e($b['admin_note']) ?>"><i class="bi bi-sticky"></i> <?= e(mb_strimwidth($b['admin_note'], 0, 24, '…')) ?></small><?php endif; ?>
                        </td>
                        <td class="table-action col-action">
                            <div class="d-flex gap-1 align-items-start flex-nowrap action-icons"><details class="status-menu position-relative d-inline-block">
                                <summary class="btn btn-sm btn-outline-secondary"><?= t('Ubah Status') ?> <i class="bi bi-caret-down-fill"></i></summary>
                                <div class="status-menu-panel dropdown-menu dropdown-menu-end show">
                                    <h6 class="dropdown-header"><?= t('Status booking') ?></h6>
                                    <div><form method="POST" data-confirm="<?= t('Ubah status booking ini? Customer akan menerima notifikasi.') ?>" data-confirm-title="<?= t('Ubah Status Booking') ?>"><input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="update_status" value="<?= $b['id'] ?>"><input type="hidden" name="status" value="pending"><input type="hidden" name="type" value="<?= $btype ?>"><button type="submit" class="dropdown-item "><?= t('Pending') ?></button></form></div><div><form method="POST" data-confirm="<?= t('Ubah status booking ini? Customer akan menerima notifikasi.') ?>" data-confirm-title="<?= t('Ubah Status Booking') ?>"><input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="update_status" value="<?= $b['id'] ?>"><input type="hidden" name="status" value="confirmed"><input type="hidden" name="type" value="<?= $btype ?>"><button type="submit" class="dropdown-item text-success"><?= t('Dikonfirmasi') ?></button></form></div><div><form method="POST" data-confirm="<?= t('Ubah status booking ini? Customer akan menerima notifikasi.') ?>" data-confirm-title="<?= t('Ubah Status Booking') ?>"><input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="update_status" value="<?= $b['id'] ?>"><input type="hidden" name="status" value="paid"><input type="hidden" name="type" value="<?= $btype ?>"><button type="submit" class="dropdown-item text-primary" data-testid="mark-paid"><?= t('Dibayar') ?></button></form></div><div><form method="POST" data-confirm="<?= t('Ubah status booking ini? Customer akan menerima notifikasi.') ?>" data-confirm-title="<?= t('Ubah Status Booking') ?>"><input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="update_status" value="<?= $b['id'] ?>"><input type="hidden" name="status" value="refunded"><input type="hidden" name="type" value="<?= $btype ?>"><button type="submit" class="dropdown-item text-warning" data-testid="mark-refund"><?= t('Dikembalikan') ?></button></form></div><div><form method="POST" data-confirm="<?= t('Ubah status booking ini? Customer akan menerima notifikasi.') ?>" data-confirm-title="<?= t('Ubah Status Booking') ?>"><input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="update_status" value="<?= $b['id'] ?>"><input type="hidden" name="status" value="cancelled"><input type="hidden" name="type" value="<?= $btype ?>"><button type="submit" class="dropdown-item text-danger"><?= t('Dibatalkan') ?></button></form></div>
                                    <?php if ($btype === 'tour' && ($b['refund_status'] ?? 'none') === 'requested'): ?>
                                    <hr class="dropdown-divider"><h6 class="dropdown-header"><?= t('Pengajuan refund') ?></h6>
                                    <div><form method="POST" data-confirm="<?= t('Setujui refund booking ini? Dana akan dikredit ke TravelPoints user.') ?>"><input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="refund_action" value="approve"><input type="hidden" name="id" value="<?= $b['id'] ?>"><button type="submit" class="dropdown-item text-success fw-bold" data-testid="refund-approve-<?= $b['id'] ?>"><?= t('Setujui Refund') ?></button></form></div>
                                    <div><form method="POST" data-confirm="<?= t('Tolak pengajuan refund ini?') ?>"><input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="refund_action" value="reject"><input type="hidden" name="id" value="<?= $b['id'] ?>"><button type="submit" class="dropdown-item text-danger" data-testid="refund-reject-<?= $b['id'] ?>"><?= t('Tolak Refund') ?></button></form></div>
                                    <?php endif; ?>
                                </div>
                            </details>
                            <button class="btn btn-sm btn-outline-secondary mt-1" data-bs-toggle="modal" data-bs-target="#noteModal<?= $modalKey ?>" title="<?= t('Catatan internal') ?>"><i class="bi bi-sticky"></i></button>
                            <form method="POST" class="d-inline" data-confirm="<?= t('Hapus booking ini?') ?>" data-confirm-title="<?= t('Hapus Booking') ?>"><input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="delete_booking" value="<?= $b['id'] ?>"><input type="hidden" name="type" value="<?= $btype ?>"><button type="submit" class="btn btn-sm btn-danger"><i class="bi bi-trash"></i></button></form></div>
                            <!-- Modal catatan internal -->
                            <div class="modal fade" id="noteModal<?= $modalKey ?>" tabindex="-1">
                              <div class="modal-dialog modal-sm">
                                <div class="modal-content">
                                  <form method="POST" data-submit-once action="bookings.php?update_status=<?= $b['id'] ?>&status=<?= e($b['status']) ?>&type=<?= $btype ?>"><input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="update_status" value="<?= $b['id'] ?>"><input type="hidden" name="status" value="<?= e($b['status']) ?>"><input type="hidden" name="type" value="<?= $btype ?>">
                                    <div class="modal-header py-2"><h6 class="modal-title"><?= t('Catatan internal') ?> — <?= e($b['name']) ?></h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                                    <div class="modal-body">
                                      <textarea name="admin_note" class="form-control form-control-sm" rows="3" placeholder="<?= t('Catatan untuk tim (tidak dikirim ke pelanggan email)') ?>"><?= e($b['admin_note'] ?? '') ?></textarea>
                                    </div>
                                    <div class="modal-footer py-1"><button type="submit" class="btn btn-sm btn-primary"><?= t('Simpan') ?></button></div>
                                  </form>
                                </div>
                              </div>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if (empty($paged)): ?>
                    <tr><td colspan="12" class="text-center py-4 text-muted"><?= $q !== '' ? t('Tidak ada hasil untuk pencarian Anda.') : t('Belum ada booking') ?></td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
            <?php if ($maxPage > 1): $qsBase = $_GET; unset($qsBase['page']); $qs = http_build_query($qsBase); $qs = $qs !== '' ? $qs . '&' : ''; ?>
            <nav class="p-2"><ul class="pagination pagination-sm mb-0 justify-content-center">
                <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>"><a class="page-link" href="?<?= $qs ?>page=<?= max(1, $page - 1) ?>">&laquo;</a></li>
                <li class="page-item disabled"><span class="page-link"><?= $page ?> / <?= $maxPage ?> · <?= number_format($allTotal) ?> <?= t('booking') ?></span></li>
                <li class="page-item <?= $page >= $maxPage ? 'disabled' : '' ?>"><a class="page-link" href="?<?= $qs ?>page=<?= min($maxPage, $page + 1) ?>">&raquo;</a></li>
            </ul></nav>
            <?php endif; ?>
        </div>
    </div>
</div>


<?php // Modal pax di luar <table> agar position:fixed bekerja benar ?>
<?php foreach ($paged as $b): $btype = $b['btype']; $modalKey = bookingModalKey($btype, (int)$b['id']); ?>
<?php if ($btype === 'tour' && !empty($participantMap[$b['id']])): ?>
                            <div class="modal fade" id="paxModal<?= $modalKey ?>" tabindex="-1">
                              <div class="modal-dialog modal-lg modal-dialog-scrollable">
                                <div class="modal-content">
                                  <div class="modal-header py-2"><h6 class="modal-title"><?= t('Data Peserta') ?> — <?= e($b['booking_code'] ?? '') ?></h6><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
                                  <form method="POST" data-submit-once>
                                    <input type="hidden" name="pax_update" value="1">
                                    <input type="hidden" name="booking_id" value="<?= (int)$b['id'] ?>">
                                    <div class="modal-body">
                                      <div class="d-flex flex-column gap-2">
                                        <?php foreach ($participantMap[$b['id']] as $pi => $p): ?>
                                        <div class="border rounded p-2">
                                          <div class="d-flex justify-content-between align-items-center mb-2">
                                            <span class="badge bg-light text-dark">#<?= $pi + 1 ?></span>
                                            <div class="d-flex gap-1 align-items-center">
                                              <?php if ($p['passport_photo']): ?><button type="button" class="btn btn-sm btn-outline-primary" data-passport="../uploads/passports/<?= e($p['passport_photo']) ?>"><?= t('Foto') ?></button><?php else: ?><span class="text-muted small"><?= t('Tanpa paspor') ?></span><?php endif; ?>
                                              <form method="POST" class="d-inline" data-confirm="<?= t('Hapus peserta ini?') ?>"><input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="delete_pax" value="<?= (int)$p['id'] ?>"><input type="hidden" name="booking" value="<?= (int)$b['id'] ?>"><button type="submit" class="btn btn-sm btn-outline-danger" data-testid="pax-del-<?= (int)$p['id'] ?>"><i class="bi bi-trash"></i></button></form>
                                            </div>
                                          </div>
                                          <input type="text" name="pax_name[<?= (int)$p['id'] ?>]" class="form-control form-control-sm" value="<?= e($p['full_name']) ?>" placeholder="<?= t('Nama lengkap sesuai paspor') ?>" data-testid="pax-name-<?= (int)$p['id'] ?>">
                                        </div>
                                        <?php endforeach; ?>
                                      </div>
                                    </div>
                                    <div class="modal-footer py-2 justify-content-end">
                                      <button type="submit" class="btn btn-primary btn-sm" data-testid="pax-save-<?= $modalKey ?>"><?= t('Simpan Nama') ?></button>
                                    </div>
                                  </form>
                                  <form method="POST" data-submit-once enctype="multipart/form-data" class="border-top p-2">
                                    <input type="hidden" name="pax_add" value="1">
                                    <input type="hidden" name="booking_id" value="<?= (int)$b['id'] ?>">
                                    <div class="d-flex gap-2 align-items-end flex-wrap">
                                      <div class="flex-grow-1">
                                        <label class="form-label small mb-1"><?= t('Tambah peserta') ?></label>
                                        <input type="text" name="new_pax_name" class="form-control form-control-sm" placeholder="<?= t('Nama lengkap sesuai paspor') ?>" data-testid="pax-new-name-<?= $modalKey ?>">
                                      </div>
                                      <div class="flex-grow-1">
                                        <input type="file" name="new_pax_file" class="form-control form-control-sm" accept="image/jpeg,image/png,image/webp">
                                      </div>
                                      <button type="submit" class="btn btn-outline-primary btn-sm" data-testid="pax-add-<?= $modalKey ?>"><i class="bi bi-plus-lg"></i></button>
                                    </div>
                                  </form>
                                </div>
                              </div>
                            </div>
<?php endif; ?>
<?php endforeach; ?>

<?php require_once __DIR__ . '/../includes/components/passport-modal.php'; ?>



<script>
document.addEventListener('click', function(e){
  var panels = document.querySelectorAll('body > .status-menu-panel');
  var sum = e.target.closest('.status-menu summary');
  if(sum){
    e.preventDefault();
    var det = sum.closest('.status-menu');
    var wasOpen = det.hasAttribute('open');
    // tutup semua: kembalikan panel ke details asalnya (disimpan di dataset)
    document.querySelectorAll('.status-menu[open]').forEach(function(d){
      var pn = d.querySelector('.status-menu-panel');
      if(pn && pn.parentElement === document.body){ d.appendChild(pn); }
      d.removeAttribute('open');
    });
    panels.forEach(function(pn){ pn.style.display='none'; });
    if(wasOpen) return;
    det.setAttribute('open','');
    var panel = document.querySelector('body > .status-menu-panel') || det.querySelector('.status-menu-panel');
    if(!panel) return;
    document.body.appendChild(panel);
    panel.style.display='block';
    var btn = sum.getBoundingClientRect();
    requestAnimationFrame(function(){
      var pw = panel.offsetWidth || 200;
      panel.style.top = Math.max(8, Math.min(window.innerHeight - panel.offsetHeight - 8, btn.bottom + 4)) + 'px';
      panel.style.left = Math.max(8, Math.min(btn.right - pw, window.innerWidth - pw - 8)) + 'px';
    });
    return;
  }
  if(!e.target.closest('.status-menu-panel')){
    document.querySelectorAll('.status-menu[open]').forEach(function(d){
      var pn = d.querySelector('.status-menu-panel');
      d.removeAttribute('open');
    });
    panels.forEach(function(pn){ pn.style.display='none'; });
  }
});
</script>

<script id="noteModalPortal">
document.addEventListener('shown.bs.modal', function(e){
  var m = e.target;
  if(m && m.id && m.id.indexOf('noteModal') === 0 && m.parentElement !== document.body){
    document.body.appendChild(m);
  }
});
</script>
<?php require_once 'includes/confirm-modal.php'; ?>
<?php require_once 'includes/admin-footer.php'; ?>
