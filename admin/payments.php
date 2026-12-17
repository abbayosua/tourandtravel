<?php
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';
require_once 'includes/admin-access.php';
require_once '../includes/tripay.php';
requireAdminPage();

$pageTitle = t('Pembayaran');

$error = '';

// Simpan setting mode + gateway + Midtrans + Tripay
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_settings'])) {
    $mode = ($_POST['payment_mode'] ?? 'manual') === 'instant' ? 'instant' : 'manual';
    $gwPost = $_POST['payment_gateway'] ?? 'midtrans';
    $gateway = in_array($gwPost, ['tripay', 'singapay', 'xendit'], true) ? $gwPost : 'midtrans';
    setSetting('payment_mode', $mode);
    setSetting('payment_gateway', $gateway);
    $env = ($_POST['midtrans_env'] ?? 'sandbox') === 'production' ? 'production' : 'sandbox';
    setSetting('midtrans_env', $env);
    // Secret: hanya timpa bila diisi (hindari kosong tak sengaja + tak tampil plaintext di value)
    if (trim((string)($_POST['midtrans_server_key'] ?? '')) !== '') setSetting('midtrans_server_key', trim((string)$_POST['midtrans_server_key']));
    if (trim((string)($_POST['midtrans_client_key'] ?? '')) !== '') setSetting('midtrans_client_key', trim((string)$_POST['midtrans_client_key']));
    $tripayEnv = ($_POST['tripay_env'] ?? 'sandbox') === 'production' ? 'production' : 'sandbox';
    setSetting('tripay_env', $tripayEnv);
    if (trim((string)($_POST['tripay_api_key'] ?? '')) !== '') setSetting('tripay_api_key', trim((string)$_POST['tripay_api_key']));
    if (trim((string)($_POST['tripay_private_key'] ?? '')) !== '') setSetting('tripay_private_key', trim((string)$_POST['tripay_private_key']));
    setSetting('tripay_merchant_code', trim($_POST['tripay_merchant_code'] ?? ''));
    $sgEnv = ($_POST['singapay_env'] ?? 'sandbox') === 'production' ? 'production' : 'sandbox';
    setSetting('singapay_env', $sgEnv);
    if (trim((string)($_POST['singapay_client_id'] ?? '')) !== '') setSetting('singapay_client_id', trim((string)$_POST['singapay_client_id']));
    if (trim((string)($_POST['singapay_client_secret'] ?? '')) !== '') setSetting('singapay_client_secret', trim((string)$_POST['singapay_client_secret']));
    if (trim((string)($_POST['singapay_api_key'] ?? '')) !== '') setSetting('singapay_api_key', trim((string)$_POST['singapay_api_key']));
    setSetting('singapay_account_id', trim($_POST['singapay_account_id'] ?? ''));
    $xndEnv = ($_POST['xendit_env'] ?? 'sandbox') === 'production' ? 'production' : 'sandbox';
    setSetting('xendit_env', $xndEnv);
    if (trim((string)($_POST['xendit_secret_key'] ?? '')) !== '') setSetting('xendit_secret_key', trim((string)$_POST['xendit_secret_key']));
    if (trim((string)($_POST['xendit_public_key'] ?? '')) !== '') setSetting('xendit_public_key', trim((string)$_POST['xendit_public_key']));
    if (trim((string)($_POST['xendit_callback_token'] ?? '')) !== '') setSetting('xendit_callback_token', trim((string)$_POST['xendit_callback_token']));
    setSetting('payment_enabled', isset($_POST['payment_enabled']) ? '1' : '0');
    setSetting('manual_bank_name', trim($_POST['manual_bank_name'] ?? ''));
    setSetting('manual_bank_number', trim($_POST['manual_bank_number'] ?? ''));
    setSetting('manual_bank_holder', trim($_POST['manual_bank_holder'] ?? ''));
    foreach (array_keys(getSupportedLanguages()) as $noteLang) {
        $suffix = $noteLang === 'id' ? '' : '_' . $noteLang;
        setSetting('manual_payment_note' . $suffix, trim($_POST['manual_payment_note_' . $noteLang] ?? ''));
    }
    header('Location: payments.php?msg=updated');
    exit;
}

// Tandai expired manual (POST + CSRF; bukan GET agar tidak terpicu prefetch)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['expire'])) {
    if (!csrfCheck()) { http_response_code(403); exit('CSRF'); }
    db()->prepare("UPDATE payments SET status='expired' WHERE id=? AND status='pending'")->execute([(int)$_POST['expire']]);
    header('Location: payments.php?msg=updated');
    exit;
}

$filterStatus = $_GET['status'] ?? '';
$validStatus = ['pending', 'paid', 'failed', 'expired', 'challenge'];
$sql = "SELECT * FROM payments";
$params = [];
if (in_array($filterStatus, $validStatus, true)) {
    $sql .= " WHERE status = ?";
    $params[] = $filterStatus;
}
$sql .= " ORDER BY id DESC LIMIT 200";
$rows = db()->prepare($sql);
$rows->execute($params);
$rows = $rows->fetchAll();

$stats = db()->query("SELECT status, COUNT(*) n, COALESCE(SUM(gross_amount),0) total FROM payments GROUP BY status")->fetchAll();
$statMap = [];
foreach ($stats as $s) $statMap[$s['status']] = $s;

require_once __DIR__ . '/includes/admin-header.php';
?>

<h4 class="fw-bold mb-3"><?= t('Pembayaran') ?></h4>

<?php if (isset($_GET['msg']) && $_GET['msg'] === 'updated'): ?>
    <div class="alert alert-success py-2 small"><?= t('Berhasil diperbarui') ?></div>
<?php endif; ?>

<!-- Statistik -->
<div class="row g-2 mb-4">
    <?php
    $badgeMap = ['paid' => 'success', 'pending' => 'warning text-dark', 'failed' => 'danger', 'expired' => 'secondary', 'challenge' => 'info'];
    foreach (['paid', 'pending', 'challenge', 'failed', 'expired'] as $st):
        $n = (int)($statMap[$st]['n'] ?? 0);
        $total = (float)($statMap[$st]['total'] ?? 0);
    ?>
    <div class="col-6 col-md">
        <div class="card border-0 shadow-sm text-center py-3 h-100">
            <div><span class="badge bg-<?= $badgeMap[$st] ?>"><?= e(bookingStatusLabel($st)) ?></span></div>
            <div class="fs-4 fw-bold mt-1"><?= $n ?></div>
            <small class="text-muted"><?= formatRupiah($total) ?></small>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<!-- Settings -->
<div class="card border-0 shadow-sm mb-4">
    <div class="card-body p-4">
        <h6 class="fw-semibold mb-3"><?= t('Mode Pembayaran Paket Tour') ?></h6>
        <form method="POST" data-submit-once id="paymentModeForm">
        <div class="row g-3 mb-4">
            <div class="col-md-4">
                <label class="form-label small fw-semibold"><?= t('Mode') ?></label>
                <select name="payment_mode" class="form-select" data-testid="payment-mode">
                    <option value="manual" <?= getSetting('payment_mode','manual') === 'manual' ? 'selected' : '' ?>><?= t('Manual — approve admin') ?></option>
                    <option value="instant" <?= getSetting('payment_mode') === 'instant' ? 'selected' : '' ?>><?= t('Instant — payment gateway') ?></option>
                </select>
                <small class="text-muted"><?= t('Manual: booking pending, admin konfirmasi. Instant: pelanggan bayar via gateway.') ?></small>
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold"><?= t('Gateway (mode instant)') ?></label>
                <select name="payment_gateway" class="form-select" data-testid="payment-gateway">
                    <option value="midtrans" <?= getSetting('payment_gateway','midtrans') === 'midtrans' ? 'selected' : '' ?>>Midtrans Snap</option>
                    <option value="tripay" <?= getSetting('payment_gateway') === 'tripay' ? 'selected' : '' ?>>Tripay</option>
                    <option value="singapay" <?= getSetting('payment_gateway') === 'singapay' ? 'selected' : '' ?>>Singapay (VA)</option>
                    <option value="xendit" <?= getSetting('payment_gateway') === 'xendit' ? 'selected' : '' ?>>Xendit Sandbox (VA + Kartu)</option>
                </select>
            </div>
            <div class="col-md-4 d-flex align-items-end gap-2">
                <button type="submit" name="save_settings" class="btn btn-primary btn-sm text-nowrap"><?= t('Simpan') ?></button>
                <div class="alert py-2 px-3 mb-0 small flex-fill <?= tripayInstantEnabled() ? 'alert-success' : 'alert-secondary' ?>">
                    <?= tripayInstantEnabled() ? t('Instant AKTIF via ').e(tripayGateway()) : t('Berjalan MANUAL — semua gateway nonaktif') ?>
                </div>
            </div>
        </div>
        <div class="row g-3 border-top pt-3">
            <div class="col-12">
                <h6 class="fw-semibold mb-0"><?= t('Rekening Pembayaran Manual') ?></h6>
                <small class="text-muted"><?= t('Ditampilkan ke pembeli saat pembayaran manual (transfer).') ?></small>
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold"><?= t('Nama Bank') ?></label>
                <input type="text" name="manual_bank_name" class="form-control" data-testid="manual-bank-name" value="<?= e(getSetting('manual_bank_name')) ?>" placeholder="BCA">
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold"><?= t('Nomor Rekening') ?></label>
                <input type="text" name="manual_bank_number" class="form-control" data-testid="manual-bank-number" value="<?= e(getSetting('manual_bank_number')) ?>" placeholder="1234567890">
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold"><?= t('Atas Nama') ?></label>
                <input type="text" name="manual_bank_holder" class="form-control" data-testid="manual-bank-holder" value="<?= e(getSetting('manual_bank_holder')) ?>" placeholder="PT Travel">
            </div>
            <div class="col-12">
                <label class="form-label small fw-semibold"><?= t('Catatan untuk Pembeli (opsional)') ?></label>
                <div class="row g-2">
                    <?php foreach (getSupportedLanguages() as $noteLang => $noteMeta): ?>
                    <?php $noteKey = $noteLang === 'id' ? 'manual_payment_note' : 'manual_payment_note_' . $noteLang; ?>
                    <div class="col-md-4">
                        <div class="input-group input-group-sm">
                            <span class="input-group-text"><?= e($noteMeta['flag'] . ' ' . strtoupper($noteLang)) ?></span>
                            <input type="text" name="manual_payment_note_<?= e($noteLang) ?>" class="form-control" data-testid="manual-payment-note-<?= e($noteLang) ?>" value="<?= e(getSetting($noteKey)) ?>" placeholder="<?= e(t('mis. Transfer sebelum 24 jam, lalu kirim bukti via WhatsApp.')) ?>">
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        </form>
        <h6 class="fw-semibold mb-3"><?= t('Pengaturan Midtrans') ?></h6>
        <form method="POST" data-submit-once class="row g-3">
            <div class="col-md-3">
                <label class="form-label small fw-semibold"><?= t('Environment') ?></label>
                <select name="midtrans_env" class="form-select">
                    <option value="sandbox" <?= getSetting('midtrans_env') === 'sandbox' ? 'selected' : '' ?>><?= t('Sandbox') ?></option>
                    <option value="production" <?= getSetting('midtrans_env') === 'production' ? 'selected' : '' ?>><?= t('Production') ?></option>
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold"><?= t('Server Key') ?></label>
                <input type="password" name="midtrans_server_key" class="form-control" value="" autocomplete="new-password" placeholder="<?= getSetting('midtrans_server_key') !== '' ? '•••••••• ('.t('terisi, kosongkan bila tidak diubah').')' : '' ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold"><?= t('Client Key') ?></label>
                <input type="password" name="midtrans_client_key" class="form-control" value="" autocomplete="new-password" placeholder="<?= getSetting('midtrans_client_key') !== '' ? '•••••••• ('.t('terisi, kosongkan bila tidak diubah').')' : '' ?>">
            </div>
            <div class="col-md-1 d-flex align-items-end">
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" name="payment_enabled" id="payEnabled" <?= getSetting('payment_enabled') === '1' ? 'checked' : '' ?>>
                    <label class="form-check-label small" for="payEnabled"><?= t('Aktif') ?></label>
                </div>
            </div>
            <div class="col-12">
                <h6 class="fw-semibold mb-3 mt-2"><?= t('Pengaturan Tripay') ?></h6>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold"><?= t('Environment') ?></label>
                <select name="tripay_env" class="form-select" autocomplete="off">
                    <option value="sandbox" <?= getSetting('tripay_env','sandbox') === 'sandbox' ? 'selected' : '' ?>><?= t('Sandbox') ?></option>
                    <option value="production" <?= getSetting('tripay_env') === 'production' ? 'selected' : '' ?>><?= t('Production') ?></option>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold"><?= t('API Key') ?></label>
                <input type="password" name="tripay_api_key" class="form-control" data-testid="tripay-api-key" autocomplete="new-password" value="" placeholder="<?= getSetting('tripay_api_key') !== '' ? '•••••••• ('.t('terisi, kosongkan bila tidak diubah').')' : '' ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold"><?= t('Private Key') ?></label>
                <input type="password" name="tripay_private_key" class="form-control" data-testid="tripay-private-key" autocomplete="new-password" value="" placeholder="<?= getSetting('tripay_private_key') !== '' ? '•••••••• ('.t('terisi, kosongkan bila tidak diubah').')' : '' ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold"><?= t('Merchant Code') ?></label>
                <input type="text" name="tripay_merchant_code" class="form-control" data-testid="tripay-merchant-code" value="<?= e(getSetting('tripay_merchant_code')) ?>">
            </div>
            <div class="col-12 mt-3">
                <h6 class="fw-semibold mb-3 mt-2"><?= t('Pengaturan Singapay (Virtual Account)') ?></h6>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold"><?= t('Environment') ?></label>
                <select name="singapay_env" class="form-select" autocomplete="off">
                    <option value="sandbox" <?= getSetting('singapay_env','sandbox') === 'sandbox' ? 'selected' : '' ?>><?= t('Sandbox') ?></option>
                    <option value="production" <?= getSetting('singapay_env') === 'production' ? 'selected' : '' ?>><?= t('Production') ?></option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold"><?= t('Client ID') ?></label>
                <input type="password" name="singapay_client_id" class="form-control" data-testid="singapay-client-id" autocomplete="new-password" value="" placeholder="<?= getSetting('singapay_client_id') !== '' ? '•••••••• ('.t('terisi, kosongkan bila tidak diubah').')' : '' ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold"><?= t('Client Secret') ?></label>
                <input type="password" name="singapay_client_secret" class="form-control" data-testid="singapay-client-secret" autocomplete="new-password" value="" placeholder="<?= getSetting('singapay_client_secret') !== '' ? '•••••••• ('.t('terisi, kosongkan bila tidak diubah').')' : '' ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold"><?= t('API Key') ?></label>
                <input type="password" name="singapay_api_key" class="form-control" data-testid="singapay-api-key" autocomplete="new-password" value="" placeholder="<?= getSetting('singapay_api_key') !== '' ? '•••••••• ('.t('terisi, kosongkan bila tidak diubah').')' : '' ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold"><?= t('Account ID') ?></label>
                <input type="text" name="singapay_account_id" class="form-control" data-testid="singapay-account-id" value="<?= e(getSetting('singapay_account_id')) ?>">
            </div>
            <div class="col-12 mt-3">
                <h6 class="fw-semibold mb-3 mt-2"><?= t('Pengaturan Xendit Sandbox (VA + Kartu)') ?></h6>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold"><?= t('Environment') ?></label>
                <select name="xendit_env" class="form-select" autocomplete="off">
                    <option value="sandbox" <?= getSetting('xendit_env','sandbox') === 'sandbox' ? 'selected' : '' ?>>Sandbox</option>
                    <option value="production" <?= getSetting('xendit_env') === 'production' ? 'selected' : '' ?>><?= t('Production') ?></option>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold"><?= t('Secret Key') ?></label>
                <input type="password" name="xendit_secret_key" class="form-control" data-testid="xendit-secret-key" autocomplete="new-password" value="<?= e(getSetting('xendit_secret_key')) ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold"><?= t('Public Key') ?></label>
                <input type="text" name="xendit_public_key" class="form-control" data-testid="xendit-public-key" autocomplete="off" readonly onfocus="this.removeAttribute('readonly')" value="<?= e(getSetting('xendit_public_key')) ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-semibold"><?= t('Callback Token') ?></label>
                <input type="password" name="xendit_callback_token" class="form-control" data-testid="xendit-callback-token" autocomplete="new-password" value="<?= e(getSetting('xendit_callback_token')) ?>">
            </div>
            <div class="col-12 mt-3">
                <button type="submit" name="save_settings" class="btn btn-primary"><?= t('Simpan') ?></button>
                <small class="text-muted ms-2"><?= t('Webhook Midtrans:') ?> <code><?= e(BASE_URL . '/webhook-midtrans.php') ?></code> · <?= t('Webhook Tripay:') ?> <code><?= e(BASE_URL . '/webhook-tripay.php') ?></code> · <?= t('Webhook Singapay:') ?> <code><?= e(BASE_URL . '/webhook-singapay.php') ?></code> · <?= t('Webhook Xendit Sandbox:') ?> <code><?= e(BASE_URL . '/webhook-xendit.php') ?></code></small>
            </div>
        </form>
    </div>
</div>
<!-- Daftar pembayaran -->
<div class="card border-0 shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center py-3">
        <h6 class="fw-bold mb-0"><?= t('Daftar Pembayaran') ?></h6>
        <div class="d-flex gap-1 flex-wrap">
            <a href="payments.php" class="btn btn-sm <?= $filterStatus === '' ? 'btn-primary' : 'btn-outline-secondary' ?>"><?= t('Semua') ?></a>
            <?php foreach ($validStatus as $vs): ?>
                <a href="payments.php?status=<?= $vs ?>" class="btn btn-sm <?= $filterStatus === $vs ? 'btn-primary' : 'btn-outline-secondary' ?>"><?= e(bookingStatusLabel($vs)) ?></a>
            <?php endforeach; ?>
        </div>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th><?= t('Order ID') ?></th>
                        <th><?= t('Tipe') ?></th>
                        <th><?= t('Jumlah') ?></th>
                        <th><?= t('Gateway') ?></th>
                        <th><?= t('Metode') ?></th>
                        <th><?= t('Status') ?></th>
                        <th><?= t('Tanggal') ?></th>
                        <th class="text-end"><?= t('Aksi') ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php if (!count($rows)): ?>
                    <tr><td colspan="8" class="text-center text-muted py-4"><?= t('Belum ada pembayaran.') ?></td></tr>
                <?php endif; ?>
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td><code class="small"><?= e($r['order_id']) ?></code></td>
                        <td><span class="badge bg-secondary"><?= e($r['booking_type']) ?> #<?= (int)$r['booking_id'] ?></span></td>
                        <td class="fw-semibold"><?= formatRupiah($r['gross_amount']) ?></td>
                        <td><span class="badge bg-info text-dark"><?= e($r['gateway'] ?? 'midtrans') ?></span></td>
                        <td><small><?= e($r['payment_type'] ?? $r['pay_code'] ?? '-') ?></small></td>
                        <td><span class="badge bg-<?= $badgeMap[$r['status']] ?? 'secondary' ?>"><?= e(bookingStatusLabel($r['status'])) ?></span></td>
                        <td><small class="text-muted"><?= formatDate($r['created_at']) ?></small></td>
                        <td class="text-end">
                            <?php if ($r['status'] === 'pending'): ?>
                                <form method="POST" class="d-inline" data-confirm="<?= t('Tandai pembayaran ini kedaluwarsa?') ?>">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                    <input type="hidden" name="expire" value="<?= (int)$r['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-secondary"><?= t('Tandai Kedaluwarsa') ?></button>
                                </form>
                            <?php else: ?>
                                -
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/confirm-modal.php'; ?>
<?php require_once __DIR__ . '/includes/admin-footer.php'; ?>
