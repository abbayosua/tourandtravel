<?php
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';
require_once 'includes/admin-access.php';
requireAdminPage();

$id = (int)($_GET['id'] ?? 0);
$isAdd = $id === 0;
$item = ['title' => '', 'slug' => '', 'excerpt' => '', 'body' => '', 'cover_image' => '', 'category' => '', 'status' => 'draft', 'title_en' => '', 'excerpt_en' => '', 'body_en' => '', 'title_zh' => '', 'excerpt_zh' => '', 'body_zh' => ''];
if (!$isAdd) {
    $st = db()->prepare("SELECT * FROM posts WHERE id = ?");
    $st->execute([$id]);
    $item = $st->fetch();
    if (!$item) { header('Location: posts.php'); exit; }
    foreach (['title', 'excerpt', 'body'] as $__f) { if (($item[$__f] ?? '') !== '' && ($item[$__f] ?? '') === ($item[$__f . '_zh'] ?? '')) { $item[$__f] = !empty($item[$__f . '_en']) ? $item[$__f . '_en'] : ''; } }
    if (empty($item['published_at']) && !empty($item['created_at'])) { $item['published_at'] = $item['created_at']; }
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = trim($_POST['title'] ?? '');
    if (!$title) $error = t('Judul wajib diisi');
    $slug = buatSlug($title);
    $cover = $item['cover_image'];
    if (!empty($_FILES['cover']['name'])) {
        if (!is_dir(__DIR__ . '/../uploads/blog')) mkdir(__DIR__ . '/../uploads/blog', 0775, true);
        $up = uploadGambar($_FILES['cover'], __DIR__ . '/../uploads/blog');
        if ($up['success']) $cover = 'uploads/blog/' . $up['filename'];
        else $error = $up['message'];
    }
    if (!$error) {
        $fields = [trim($_POST['title_en'] ?? ''), trim($_POST['excerpt'] ?? ''), trim($_POST['body'] ?? ''), $cover ?: null, trim($_POST['category'] ?? ''), $_POST['status'] ?? 'draft',
                   trim($_POST['title_en'] ?? ''), trim($_POST['excerpt_en'] ?? ''), trim($_POST['body_en'] ?? ''),
                   trim($_POST['title_zh'] ?? ''), trim($_POST['excerpt_zh'] ?? ''), trim($_POST['body_zh'] ?? '')];
        if ($isAdd) {
            $pub = ($_POST['status'] ?? '') === 'published' ? (!empty($_POST['published_at']) ? date('Y-m-d H:i:s', strtotime(str_replace('T',' ',$_POST['published_at']))) : date('Y-m-d H:i:s')) : (!empty($_POST['published_at']) ? date('Y-m-d H:i:s', strtotime(str_replace('T',' ',$_POST['published_at']))) : null);
            db()->prepare("INSERT INTO posts (title, slug, excerpt, body, cover_image, category, status, published_at, title_en, excerpt_en, body_en, title_zh, excerpt_zh, body_zh) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)")
                ->execute([$title, $slug, $fields[1], $fields[2], $fields[3], $fields[4], $fields[5], $pub, $fields[6], $fields[7], $fields[8], $fields[9], $fields[10], $fields[11]]);
        } else {
            db()->prepare("UPDATE posts SET title=?, slug=?, excerpt=?, body=?, cover_image=?, category=?, status=?, title_en=?, excerpt_en=?, body_en=?, title_zh=?, excerpt_zh=?, body_zh=? WHERE id=?")
                ->execute([$title, $slug, $fields[1], $fields[2], $fields[3], $fields[4], $fields[5], $fields[6], $fields[7], $fields[8], $fields[9], $fields[10], $fields[11], $id]);
        }
        header('Location: posts.php?msg=updated');
        exit;
    }
}

$pageTitle = $isAdd ? t('Tambah Artikel') : t('Edit Artikel');
require_once __DIR__ . '/includes/admin-header.php';
?>
<h4 class="fw-bold mb-3"><?= $isAdd ? t('Tambah Artikel') : t('Edit Artikel') ?></h4>
<?php if ($error): ?><div class="alert alert-danger py-2 small"><?= e($error) ?></div><?php endif; ?>
<form method="POST" data-submit-once enctype="multipart/form-data">
    <div class="row">
        <div class="col-md-8">
            <div class="card border-0 shadow-sm mb-3"><div class="card-body p-4">
                <div class="mb-3"><label class="form-label"><?= t('Judul') ?> (ID) *</label><input name="title" class="form-control" value="<?= e($item['title']) ?>" required></div>
                <div class="mb-3"><label class="form-label"><?= t('Judul') ?> (EN)</label><input name="title_en" class="form-control" value="<?= e($item['title_en']) ?>"></div>
                <div class="mb-3"><label class="form-label"><?= t('Judul') ?> (中文)</label><input name="title_zh" class="form-control" value="<?= e($item['title_zh']) ?>"></div>
                <div class="mb-3"><label class="form-label"><?= t('Ringkasan') ?> (ID)</label><textarea name="excerpt" class="form-control" rows="2"><?= e($item['excerpt']) ?></textarea></div>
                <div class="mb-3"><label class="form-label"><?= t('Ringkasan') ?> (EN)</label><textarea name="excerpt_en" class="form-control" rows="2"><?= e($item['excerpt_en']) ?></textarea></div>
                <div class="mb-3"><label class="form-label"><?= t('Ringkasan') ?> (中文)</label><textarea name="excerpt_zh" class="form-control" rows="2"><?= e($item['excerpt_zh']) ?></textarea></div>
                <div class="mb-3"><label class="form-label"><?= t('Isi') ?> (ID)</label><textarea name="body" class="form-control" rows="8"><?= e($item['body']) ?></textarea></div>
                <div class="mb-3"><label class="form-label"><?= t('Isi') ?> (EN)</label><textarea name="body_en" class="form-control" rows="6"><?= e($item['body_en']) ?></textarea></div>
                <div class="mb-3"><label class="form-label"><?= t('Isi') ?> (中文)</label><textarea name="body_zh" class="form-control" rows="6"><?= e($item['body_zh']) ?></textarea></div>
            </div></div>
        </div>
        <div class="col-md-4">
            <div class="card border-0 shadow-sm mb-3"><div class="card-body p-4">
                <div class="mb-3"><label class="form-label"><?= t('Cover') ?></label>
                    <input type="file" id="coverFileInput" name="cover" class="form-control" <?= $isAdd ? '' : '' ?>>
                    <?php if (empty($item['cover_image'])): ?><div id="coverPlaceholder" class="mt-2 rounded border bg-light d-flex align-items-center justify-content-center text-muted" style="height:120px"><?= t('Belum ada cover') ?></div><?php endif; ?>
                    <?php if (!empty($item['cover_image'])): ?><img id="coverPreview" src="<?= e(str_starts_with((string)$item['cover_image'], 'http') ? $item['cover_image'] : '../' . ltrim((string)$item['cover_image'], '/')) ?>" class="mt-2 rounded w-100" alt="" style="max-height:200px;object-fit:cover" onerror="this.style.display='none'"><div class="form-text"><?= e((string)$item['cover_image']) ?></div><?php endif; ?>
                </div>
                <div class="mb-3"><label class="form-label"><?= t('Kategori') ?></label><input name="category" class="form-control" value="<?= e($item['category']) ?>"></div>
                <div class="mb-3"><label class="form-label"><?= t('Status') ?></label>
                    <select name="status" class="form-select">
                        <option value="draft" <?= $item['status'] === 'draft' ? 'selected' : '' ?>><?= t('Draft') ?></option>
                        <option value="published" <?= $item['status'] === 'published' ? 'selected' : '' ?>><?= t('Publish') ?></option>
                    </select>
                    <div class="mb-3"><label class="form-label small"><?= t('Tanggal Publikasi') ?></label><input type="datetime-local" name="published_at" class="form-control form-control-sm" value="<?= e($item['published_at'] ? date('Y-m-d\TH:i', strtotime($item['published_at'])) : '') ?>"></div>
                </div>
                <button type="submit" class="btn btn-primary w-100"><?= t('Simpan') ?></button>
                <a href="posts.php" class="btn btn-outline-secondary w-100 mt-2"><?= t('Batal') ?></a>
            </div></div>
        </div>
    </div>
<script>var cf=document.getElementById('coverFileInput');if(cf){cf.addEventListener('change',function(){var f=cf.files&&cf.files[0];if(!f)return;var p=document.getElementById('coverPreview');if(!p){p=document.createElement('img');p.id='coverPreview';p.className='mt-2 rounded w-100';p.style.maxHeight='200px';p.style.objectFit='cover';cf.parentNode.appendChild(p);}p.src=URL.createObjectURL(f);p.style.display='block';var ph=document.getElementById('coverPlaceholder');if(ph)ph.style.display='none';});}</script>
</form>
<?php require_once __DIR__ . '/includes/admin-footer.php'; ?>
