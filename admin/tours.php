<?php
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';
require_once 'includes/admin-access.php';
requireAdminPage();

// Hapus tour — POST + CSRF + konfirmasi (bukan GET)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_tour'])) {
    if (!csrfCheck()) { http_response_code(403); exit('CSRF'); }
    $id = (int)($_POST['delete_tour'] ?? 0);
    if ($id > 0) {
        $cover = db()->prepare("SELECT cover_image FROM tours WHERE id = ?");
        $cover->execute([$id]);
        $coverFile = $cover->fetchColumn();
        $gal = db()->prepare("SELECT image_path FROM tour_images WHERE tour_id = ?");
        $gal->execute([$id]);
        $galFiles = $gal->fetchAll(PDO::FETCH_COLUMN);
        $stmt = db()->prepare("DELETE FROM tours WHERE id = ?");
        $stmt->execute([$id]);
        deleteUploadedFile($coverFile);
        foreach ($galFiles as $g) deleteUploadedFile($g);
    }
    header('Location: tours.php?msg=deleted');
    exit;
}

// Bulk set content language
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['bulk_set_lang'])) {
    $lang = isValidLang($_POST['bulk_lang'] ?? '') ? $_POST['bulk_lang'] : 'id';
    $ids = $_POST['tour_ids'] ?? [];
    if (!empty($ids)) {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = db()->prepare("UPDATE tours SET content_language = ? WHERE id IN ($placeholders)");
        $stmt->execute(array_merge([$lang], $ids));

        // Auto-translate content for each tour
        $targetLang = $lang === 'id' ? 'en' : 'id';
        foreach ($ids as $tourId) {
            $tour = db()->prepare("SELECT title, description FROM tours WHERE id = ?");
            $tour->execute([$tourId]);
            $t = $tour->fetch();
            if ($t) {
                saveTranslation($t['title'], $targetLang, $t['title']);
                if (strlen($t['description']) > 10) {
                    saveTranslation($t['description'], $targetLang, $t['description']);
                }
            }
        }
        $bulkIds = count($ids);
    } else {
        header('Location: tours.php?msg=bulk_lang_empty');
        exit;
    }
    header('Location: tours.php?msg=bulk_lang&n=' . $bulkIds . '&lang=' . urlencode($lang));
    exit;
}

$msg = '';
if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'added') $msg = t('Tour berhasil ditambahkan');
    if ($_GET['msg'] === 'updated') $msg = t('Tour berhasil diperbarui');
    if ($_GET['msg'] === 'deleted') $msg = t('Tour berhasil dihapus');
    if ($_GET['msg'] === 'bulk_lang' && isset($_GET['n'], $_GET['lang'])) $msg = sprintf(t('%d tour berhasil diatur ke bahasa %s'), (int)$_GET['n'], strtoupper((string)$_GET['lang']));
    elseif ($_GET['msg'] === 'bulk_lang_empty') $msg = t('Pilih minimal 1 tour');
}

$tours = db()->query("SELECT * FROM tours ORDER BY created_at DESC")->fetchAll();
$qTours = trim($_GET['q'] ?? '');
if ($qTours !== '') $tours = array_values(array_filter($tours, fn($x) => stripos(json_encode($x), $qTours) !== false));

$pageTitle = t('Kelola Tour');
require_once 'includes/admin-header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="fw-bold mb-0"><?= t('Kelola Tour') ?></h4>
    <a href="tour-add.php" class="btn btn-primary"><i class="bi bi-plus-lg"></i> <?= t('Tambah Tour') ?></a>
</div>
<form method="GET" class="mb-3" style="max-width:340px;"><div class="input-group input-group-sm"><input type="text" name="q" class="form-control" placeholder="<?= t('Cari judul/kategori/slug') ?>" value="<?= e($qTours ?? '') ?>" data-testid="admin-list-search"><button type="submit" class="btn btn-outline-primary"><?= t('Cari') ?></button></div></form>

<?php if ($msg): ?>
    <div class="alert alert-success alert-dismissible py-2"><?= e($msg) ?><button class="btn-close" data-bs-dismiss="alert"></button></div>
<?php endif; ?>

<!-- Bulk Set Content Language -->
<div class="card border-0 shadow-sm mb-3">
    <div class="card-body py-2">
        <form method="POST" data-submit-once class="d-flex align-items-center gap-2 flex-wrap" id="bulkLangForm">
            <input type="hidden" name="bulk_set_lang" value="1">
            <strong class="small"><?= t('Bulk Bahasa Konten:') ?></strong>
            <select name="bulk_lang" class="form-select form-select-sm" style="width: auto;">
                <?php foreach (getSupportedLanguages() as $langCode => $langMeta): ?>
                <option value="<?= e($langCode) ?>"><?= $langMeta['flag'] ?> <?= e($langMeta['label']) ?></option>
                <?php endforeach; ?>
            </select>
            <button type="submit" class="btn btn-sm btn-primary" onclick="return confirm('<?= t('Set bahasa konten untuk tour yang dipilih?') ?>')">
                <i class="bi bi-translate me-1"></i><?= t('Terapkan') ?></button>
            <span class="text-muted small" id="bulkCount"></span>
        </form>
    </div>
</div>

<div class="card border-0 shadow-sm">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0 table-tour admin-table tour-table" style="min-width:760px;">
                <thead class="table-light">
                    <tr>
                        <th><input type="checkbox" id="checkAll" class="form-check-input"></th>
                        <th><?= t('Gambar') ?></th>
                        <th><?= t('Judul') ?></th>
                        <th><?= t('Kategori') ?></th>
                        <th><?= t('Harga') ?></th>
                        <th><?= t('Max Peserta') ?></th>
                        <th><?= t('Status') ?></th>
                        <th><?= t('Aksi') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($tours as $t): ?>
                    <tr>
                        <td><input type="checkbox" class="form-check-input tour-check" value="<?= $t['id'] ?>"></td>
                        <td>
                            <?php if ($t['cover_image']): ?>
                                <img src="<?= e(getTourImage($t, 'small')) ?>" alt="" style="width:60px;height:40px;object-fit:cover" class="rounded border" onerror="this.src='<?= getTourImageFallback($t, 'small') ?>'">
                            <?php else: ?>
                                <div class="bg-secondary rounded d-flex align-items-center justify-content-center text-white" style="width:60px;height:40px;"><i class="bi bi-image"></i></div>
                            <?php endif; ?>
                        </td>
                        <td class="col-title"><strong title="<?= e($t['title']) ?>"><?= e(mb_strimwidth($t['title'], 0, 60, '…')) ?></strong></td>
                        <td><span class="badge bg-primary"><?= e($t['category']) ?></span></td>
                        <td><?= formatRupiah($t['price']) ?></td>
                        <td><?= $t['max_participants'] ?></td>
                        <td>
                            <span class="badge bg-<?= $t['is_active'] ? 'success' : 'secondary' ?>">
                                <?= $t['is_active'] ? t('Aktif') : t('Nonaktif') ?>
                            </span>
                        </td>
                        <td class="table-action" style="position:sticky;right:0;background:#fff;white-space:nowrap;min-width:150px;">
                            <a href="../tour-detail.php?slug=<?= htmlspecialchars($t['slug']) ?>" target="_blank" class="btn btn-sm btn-info text-white" title="<?= t('Lihat') ?>"><i class="bi bi-eye"></i></a>
                            <a href="tour-edit.php?id=<?= $t['id'] ?>" class="btn btn-sm btn-warning" title="<?= t('Edit') ?>"><i class="bi bi-pencil"></i></a>
                            <form method="POST" class="d-inline" data-confirm="<?= t('Yakin ingin menghapus tour ini?') ?>" data-confirm-title="<?= t('Hapus Tour') ?>" data-testid="tour-delete-form"><input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="delete_tour" value="<?= (int)$t['id'] ?>"><button type="submit" class="btn btn-sm btn-danger" title="<?= t('Hapus') ?>" data-testid="tour-trash"><i class="bi bi-trash"></i></button></form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if (empty($tours)): ?>
                    <tr><td colspan="8" class="text-center py-4 text-muted"><?= t('Belum ada tour') ?></td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
document.getElementById('checkAll').addEventListener('change', function() {
    document.querySelectorAll('.tour-check').forEach(cb => {
        cb.checked = this.checked;
        cb.dispatchEvent(new Event('change'));
    });
});
document.querySelectorAll('.tour-check').forEach(cb => {
    cb.addEventListener('change', function() {
        const checked = document.querySelectorAll('.tour-check:checked').length;
        document.getElementById('bulkCount').textContent = checked ? checked + ' ' + <?= json_encode(t('tour dipilih')) ?> : '';
        document.querySelectorAll('.tour-check').forEach(c => {
            c.closest('tr').style.backgroundColor = c.checked ? '#e8f4fd' : '';
        });
    });
});
document.getElementById('bulkLangForm').addEventListener('submit', function(e) {
    const checked = document.querySelectorAll('.tour-check:checked');
    if (checked.length === 0) { e.preventDefault(); alert('<?= t('Pilih minimal 1 tour') ?>!'); return; }
    checked.forEach(cb => {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = 'tour_ids[]';
        input.value = cb.value;
        this.appendChild(input);
    });
});
</script>

<?php require_once 'includes/confirm-modal.php'; ?>
<?php require_once 'includes/admin-footer.php'; ?>
