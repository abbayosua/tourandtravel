<?php
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';
require_once 'includes/admin-access.php';
requireAdminPage();

$pageTitle = t('Blog');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) { if (!csrfCheck()) { http_response_code(403); exit('CSRF'); } $did=(int)$_POST['delete_id']; $cover=db()->query("SELECT cover_image FROM posts WHERE id=$did")->fetchColumn(); db()->prepare("DELETE FROM posts WHERE id = ?")->execute([$did]); deleteUploadedFile($cover); header('Location: posts.php?msg=deleted'); exit; }
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_id'])) { if (!csrfCheck()) { http_response_code(403); exit('CSRF'); } db()->prepare("UPDATE posts SET status = IF(status='published','draft','published'), published_at = IF(status='published',NULL,NOW()) WHERE id = ?")->execute([(int)$_POST['toggle_id']]); header('Location: posts.php?msg=updated'); exit; }

$rows = db()->query("SELECT * FROM posts ORDER BY id DESC")->fetchAll();
$qPosts = trim($_GET['q'] ?? '');
if ($qPosts !== '') { $posts = $rows; $rows = array_values(array_filter($rows, fn($r) => stripos(json_encode($r), $qPosts) !== false)); }
$posts = $rows;

require_once __DIR__ . '/includes/admin-header.php';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <h4 class="fw-bold mb-0"><?= t('Blog') ?></h4>
<form method="GET" class="mb-3" style="max-width:340px;"><div class="input-group input-group-sm"><input type="text" name="q" class="form-control" placeholder="<?= t('Cari') ?>" value="<?= e($qPosts ?? '') ?>" data-testid="admin-list-search"><button type="submit" class="btn btn-outline-primary"><?= t('Cari') ?></button></div></form>
    <a href="post-edit.php" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg"></i> <?= t('Tambah') ?></a>
</div>

<?php if (isset($_GET['msg'])): ?>
    <div class="alert alert-success py-2 small"><?= ($_GET['msg'] ?? '') === 'deleted' ? t('Berhasil dihapus') : t('Berhasil diperbarui') ?></div>
<?php endif; ?>

<div class="card border-0 shadow-sm">
    <div class="card-body p-0">
        <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr><th><?= t('Judul') ?></th><th><?= t('Kategori') ?></th><th><?= t('Status') ?></th><th><?= t('Tanggal') ?></th><th class="text-end"><?= t('Aksi') ?></th></tr>
            </thead>
            <tbody>
            <?php if (!count($rows)): ?>
                <tr><td colspan="5" class="text-center text-muted py-4"><?= t('Belum ada artikel.') ?></td></tr>
            <?php endif; ?>
            <?php foreach ($rows as $r): ?>
                <tr>
                    <td class="small fw-semibold"><?= e($r['title']) ?> <span class="badge bg-info-subtle text-info-emphasis ms-1"><?= e(strtoupper((string)($r['content_language'] ?? 'id'))) ?></span></td>
                    <td><span class="badge bg-light text-dark border"><?= ($r['content_language'] ?? '') === 'zh' ? e(['Tips'=>'提示','Panduan'=>'指南','Destinasi'=>'目的地'][$r['category'] ?? ''] ?? ($r['category'] ?? '-')) : e($r['category'] ?? '-') ?></span></td>
                    <td><span class="badge <?= $r['status'] === 'published' ? 'bg-success' : 'bg-secondary' ?>"><?= ($r['content_language'] ?? '') === 'zh' ? (($r['status'] === 'published') ? '已发布' : '草稿') : e(bookingStatusLabel($r['status'])) ?></span></td>
                    <td><small class="text-muted"><?php $dp = $r['published_at'] ?? $r['created_at']; echo !empty($dp) ? (($r['content_language'] ?? '') === 'zh' ? date('Y年n月j日', strtotime($dp)) : tglIndonesia($dp)) : '-'; ?></small></td>
                    <td class="text-end">
                        <a href="post-edit.php?id=<?= (int)$r['id'] ?>" class="btn btn-sm btn-outline-primary"><?= t('Edit') ?></a>
                        <form method="POST" class="d-inline"><input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="toggle_id" value="<?= $r['id'] ?>"><button type="submit" class="btn btn-sm btn-outline-secondary" title="<?= t('Toggle Draft/Publish') ?>"><?= t('Draft/Publish') ?></button></form>
                        <form method="POST" class="d-inline" data-confirm="<?= ($r['content_language'] ?? '') === 'zh' ? '确定要删除吗？' : t('Yakin ingin menghapus?') ?>" data-confirm-title="<?= ($r['content_language'] ?? '') === 'zh' ? '删除帖子' : t('Hapus Post') ?>"><input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="delete_id" value="<?= $r['id'] ?>"><button type="submit" class="btn btn-sm btn-danger"><i class="bi bi-trash"></i></button></form>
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
