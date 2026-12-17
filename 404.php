<?php
http_response_code(404);
require_once 'includes/config.php';
require_once 'includes/db.php';
require_once 'includes/functions.php';
$pageTitle = t('Halaman Tidak Ditemukan');
require_once 'includes/header-shared.php';
?>
<section class="py-5"><div class="container text-center" style="max-width:560px">
  <div class="display-4 fw-bold text-primary">404</div>
  <h1 class="h4 fw-bold mt-2"><?= t('Halaman Tidak Ditemukan') ?></h1>
  <p class="text-muted"><?= t('Halaman yang Anda cari tidak ada atau sudah dipindahkan.') ?></p>
  <div class="d-flex gap-2 justify-content-center flex-wrap">
    <a href="<?= BASE_URL ?>/" class="btn btn-primary rounded-pill px-4"><?= t('Ke Beranda') ?></a>
    <a href="<?= BASE_URL ?>/tours.php" class="btn btn-outline-primary rounded-pill px-4"><?= t('Lihat Paket Tour') ?></a>
    <a href="<?= BASE_URL ?>/track.php" class="btn btn-outline-secondary rounded-pill px-4"><?= t('Lacak Booking') ?></a>
  </div>
</div></section>
<?php require_once 'includes/footer-shared.php'; ?>
