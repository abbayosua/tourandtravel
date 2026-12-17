<?php
require_once '../includes/config.php';
require_once '../includes/db.php';
require_once '../includes/functions.php';
require_once '../includes/auth.php';
require_once 'includes/admin-access.php';
requireAdminPage();

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $city = trim($_POST['city'] ?? '');
    $stars = (int)($_POST['stars'] ?? 4);
    $price = (float)($_POST['price'] ?? 0);
    $desc = trim($_POST['description'] ?? '');
    if (!$name || !$city) $error = t('Nama & kota wajib diisi');
    $coverImage = null;
    if (!$error && isset($_FILES['cover_image']) && $_FILES['cover_image']['error'] !== UPLOAD_ERR_NO_FILE) {
        $upload = uploadGambar($_FILES['cover_image'], __DIR__ . '/../uploads');
        if ($upload['success']) $coverImage = BASE_URL . '/uploads/' . $upload['filename'];
        else $error = $upload['message'];
    }
    if (!$error) {
        $slug = buatSlug($name);
        $nameEn = trim($_POST['name_en'] ?? '');
        $descEn = trim($_POST['description_en'] ?? '');
        $nameZh = trim($_POST['name_zh'] ?? '');
        $descZh = trim($_POST['description_zh'] ?? '');
        $st = db()->prepare("INSERT INTO hotels (name, slug, city, star_rating, price_per_night, description, cover_image, name_en, description_en, name_zh, description_zh) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $st->execute([$name, $slug, $city, $stars, $price, $desc, $coverImage, $nameEn ?: null, $descEn ?: null, $nameZh ?: null, $descZh ?: null]);
        header('Location: hotels.php?msg=added'); exit;
    }
}

$pageTitle = t('Tambah Hotel');
require_once 'includes/admin-header.php';
?>
<h4 class="fw-bold mb-3"><?= t('Tambah Hotel') ?></h4>
<?php if ($error): ?><div class="alert alert-danger py-2"><?=$error?></div><?php endif; ?>
<form method="POST" data-submit-once enctype="multipart/form-data">
<div class="row">
<div class="col-md-8">
<div class="card border-0 shadow-sm mb-3"><div class="card-body">
<div class="mb-3"><label class="form-label"><?= t('Nama Hotel') ?> (ID)</label><input name="name" class="form-control" value="<?=e($_POST['name'] ?? '')?>" required></div>
<div class="mb-3"><label class="form-label"><?= t('Nama Hotel') ?> (EN)</label><input name="name_en" class="form-control" value="<?=e($_POST['name_en'] ?? '')?>" placeholder="<?= t('Kosongkan untuk memakai versi ID') ?>"></div>
<div class="mb-3"><label class="form-label"><?= t('Nama Hotel') ?> (中文)</label><input name="name_zh" class="form-control" value="<?=e($_POST['name_zh'] ?? '')?>" placeholder="<?= t('Kosongkan untuk memakai versi ID') ?>"></div>
<div class="mb-3"><label class="form-label"><?= t('Deskripsi') ?> (ID)</label><textarea name="description" class="form-control" rows="5"><?=e($_POST['description'] ?? '')?></textarea></div>
<div class="mb-3"><label class="form-label"><?= t('Deskripsi') ?> (EN)</label><textarea name="description_en" class="form-control" rows="3" placeholder="<?= t('Kosongkan untuk memakai versi ID') ?>"><?=e($_POST['description_en'] ?? '')?></textarea></div>
<div class="mb-3"><label class="form-label"><?= t('Deskripsi') ?> (中文)</label><textarea name="description_zh" class="form-control" rows="3" placeholder="<?= t('Kosongkan untuk memakai versi ID') ?>"><?=e($_POST['description_zh'] ?? '')?></textarea></div>
<div class="mb-3"><label class="form-label"><?= t('Gambar Cover') ?></label><input type="file" name="cover_image" class="form-control" accept="image/jpeg,image/png,image/webp"><div class="form-text"><?= t('JPG/PNG/WebP. Kosongkan untuk tanpa cover.') ?></div></div>
</div></div></div>
<div class="col-md-4">
<div class="card border-0 shadow-sm mb-3"><div class="card-body">
<div class="mb-3"><label class="form-label"><?= t('Kota') ?></label><input name="city" class="form-control" value="<?=e($_POST['city'] ?? '')?>" required></div>
<div class="mb-3"><label class="form-label"><?= t('Bintang') ?></label><select name="stars" class="form-select"><?php for($s=1;$s<=5;$s++):?><option value="<?=$s?>" <?=((int)($_POST['stars'] ?? 4)===$s)?'selected':''?>><?=$s?><?= t('Bintang') ?></option><?php endfor;?></select></div>
<div class="mb-3"><label class="form-label"><?= t('Harga/Malam (Rp)') ?></label><input name="price" type="number" class="form-control" value="<?=e($_POST['price'] ?? '')?>" required></div>
</div></div>
<button type="submit" class="btn btn-primary w-100"><?= t('Simpan') ?></button>
<a href="hotels.php" class="btn btn-outline-secondary w-100 mt-2"><?= t('Batal') ?></a>
</div></div></form>
<?php require_once 'includes/admin-footer.php'; ?>
