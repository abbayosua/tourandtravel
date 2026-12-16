<?php
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';
require_once 'includes/admin-access.php';
requireAdminPage();

$pageTitle = t('Ulasan');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reply_review'])) {
    db()->prepare("UPDATE reviews SET reply_text = ?, reply_at = NOW() WHERE id = ?")->execute([trim($_POST['reply_text'] ?? ''), (int)$_POST['review_id']]);
    header('Location: reviews.php?msg=updated');
    exit;
}
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) { if (!csrfCheck()) { http_response_code(403); exit('CSRF'); } db()->prepare("DELETE FROM review_images WHERE review_id = ?")->execute([(int)$_POST['delete_id']]); db()->prepare("DELETE FROM reviews WHERE id = ?")->execute([(int)$_POST['delete_id']]); header('Location: reviews.php?msg=deleted'); exit; }

$rows = db()->query("SELECT rv.*, t.title AS tour_title, h.name AS hotel_title, u.name AS uname FROM reviews rv LEFT JOIN tours t ON rv.tour_id = t.id LEFT JOIN hotels h ON rv.hotel_id = h.id LEFT JOIN users u ON rv.user_id = u.id ORDER BY rv.id DESC LIMIT 100")->fetchAll();

// Pre-fetch sub-ratings for all displayed reviews
$subRatings = [];
if (count($rows) > 0) {
    $reviewIds = array_map(fn($r) => (int)$r['id'], $rows);
    $placeholders = implode(',', array_fill(0, count($reviewIds), '?'));
    $srStmt = db()->prepare("SELECT review_id, aspect, rating FROM review_subratings WHERE review_id IN ($placeholders)");
    $srStmt->execute($reviewIds);
    foreach ($srStmt->fetchAll() as $sr) {
        $subRatings[$sr['review_id']][$sr['aspect']] = (int)$sr['rating'];
    }
}
$aspectLabels = ['cleanliness' => t('Kebersihan'), 'location' => t('Lokasi'), 'staff' => t('Staff'), 'value' => t('Nilai'), 'facilities' => t('Fasilitas'), 'comfort' => t('Kenyamanan')];

require_once __DIR__ . '/includes/admin-header.php';
?>
<h4 class="fw-bold mb-3"><?= t('Ulasan') ?></h4>
<?php if (isset($_GET['msg'])): ?><div class="alert alert-success py-2 small"><?= t('Berhasil diperbarui') ?></div><?php endif; ?>

<div class="card border-0 shadow-sm"><div class="card-body p-0">
<?php if (!count($rows)): ?>
    <div class="text-center py-4 text-muted"><?= t('Belum ada ulasan.') ?></div>
<?php endif; ?>
<?php foreach ($rows as $r): ?>
    <div class="border-bottom p-3">
        <div class="d-flex justify-content-between">
            <div>
                <span class="fw-semibold small"><?= e($r['uname'] ?? t('Guest')) ?></span>
                <span class="text-warning small"><?= renderStars($r['rating']) ?></span>
                <small class="text-muted">· <?= e($r['tour_title'] ?? $r['hotel_title'] ?? '-') ?></small>
            </div>
            <form method="POST" class="d-inline" data-confirm="<?= t('Yakin ingin menghapus?') ?>" ?>')"><input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="delete_id" value="<?= $i['id'] ?>"><button type="submit" class="btn btn-sm btn-danger"><i class="bi bi-trash"></i></button></form>
        </div>
        <p class="small text-muted mt-2 mb-2"><?= nl2br(e($r['comment'])) ?></p>
        <?php if (!empty($subRatings[$r['id']])): ?>
        <div class="mb-2">
            <small class="fw-semibold text-muted d-block mb-1"><?= t('Rating per Aspek') ?></small>
            <div class="d-flex flex-wrap gap-3">
            <?php foreach ($subRatings[$r['id']] as $aspect => $val): ?>
                <div class="d-flex align-items-center gap-1">
                    <small class="text-muted"><?= t($aspectLabels[$aspect] ?? $aspect) ?></small>
                    <span class="text-warning small"><?= renderStars($val) ?></span>
                    <small class="text-muted">(<?= $val ?>)</small>
                </div>
            <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
        <form method="POST" data-submit-once class="d-flex gap-2">
            <input type="hidden" name="review_id" value="<?= (int)$r['id'] ?>">
            <input type="text" name="reply_text" class="form-control form-control-sm" placeholder="<?= t('Balas ulasan...') ?>" value="<?= e($r['reply_text'] ?? '') ?>">
            <button type="submit" name="reply_review" class="btn btn-sm btn-primary"><?= t('Balas') ?></button>
        </form>
    </div>
<?php endforeach; ?>
</div></div>
<?php require_once __DIR__ . '/includes/confirm-modal.php'; ?>
<?php require_once __DIR__ . '/includes/admin-footer.php'; ?>
