<?php
require_once '../includes/config.php'; require_once '../includes/db.php'; require_once '../includes/functions.php'; require_once '../includes/auth.php';
require_once 'includes/admin-access.php'; requireAdminPage();
require_once '../includes/live-source.php';
$msg=''; if(isset($_GET['msg'])) $msg=match($_GET['msg']){'added'=>'OK','updated'=>'OK','deleted'=>'OK',default=>''};
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_id'])) { if (!csrfCheck()) { http_response_code(403); exit('CSRF'); } db()->prepare("DELETE FROM flights WHERE id=?")->execute([(int)$_POST['delete_id']]); header('Location: flights.php?msg=deleted'); exit; }
$items=db()->query("SELECT * FROM flights ORDER BY airline,flight_number")->fetchAll();
$q = trim($_GET['q'] ?? '');
if ($q !== '') $items = array_values(array_filter($items, fn($r) => stripos(json_encode($r), $q) !== false));
$pageTitle=t('Kelola Pesawat'); require_once 'includes/admin-header.php';
$flightLiveOn = function_exists('flightApiEnabled') ? flightApiEnabled() : true;
$flightOrder = function_exists('flightLiveOrder') ? flightLiveOrder() : [];
?>
<div class="alert <?= $flightLiveOn && $flightOrder !== ['lokal'] ? 'alert-info' : 'alert-secondary' ?> py-2 small d-flex justify-content-between align-items-center" data-testid="admin-flight-live-bar">
    <span><span class="badge <?= $flightLiveOn && $flightOrder !== ['lokal'] ? 'bg-success' : 'bg-secondary' ?> me-1">●</span><?= $flightLiveOn && $flightOrder !== ['lokal'] ? t('Live flight:') . ' <b>' . e(implode(' → ', $flightOrder)) . '</b>' : t('Live flight nonaktif — hanya jadwal lokal') ?></span>
    <a href="flight-api-settings.php" class="btn btn-sm btn-outline-primary"><?= t('Ubah') ?></a>
</div>
<div class="d-flex justify-content-between align-items-center mb-3"><h4 class="fw-bold mb-0"><?= t('Pesawat') ?></h4>
<a href="flight-add.php" class="btn btn-primary btn-sm"><i class="bi bi-plus-lg"></i> <?= t('Tambah') ?></a></div>
<form method="GET" class="mb-3" style="max-width:340px;"><div class="input-group input-group-sm"><input type="text" name="q" class="form-control" placeholder="<?= t('Cari') ?>" value="<?= e($q) ?>" data-testid="admin-list-search"><button type="submit" class="btn btn-outline-primary"><?= t('Cari') ?></button></div></form>
<?php if($msg):?><div class="alert alert-success py-2"><?=$msg?></div><?php endif;?>
<div class="card border-0 shadow-sm"><div class="card-body p-0 table-responsive">
<table class="table table-hover mb-0 admin-table"><thead class="table-light"><tr><th>#</th><th><?= t('Maskapai') ?></th><th><?= t('No.') ?></th><th><?= t('Rute') ?></th><th><?= t('Jam') ?></th><th><?= t('Harga') ?></th><th><?= t('Kelas') ?></th><th><?= t('Aksi') ?></th></tr></thead>
<tbody><?php if (empty($items)): ?><tr><td colspan="10" class="text-center text-muted py-4"><?= $q !== '' ? t('Tidak ada hasil untuk pencarian Anda.') : t('Belum ada data.') ?></td></tr><?php endif; ?><?php foreach($items as $i):?><tr>
<td><?=$i['id']?></td><td><?=e($i['airline'])?></td><td><?=e($i['flight_number'])?></td>
<td><?=e($i['from_city'] ?? '')?> → <?=e($i['to_city'] ?? '')?></td>
<td><?=date('H:i',strtotime($i['departure_time']))?>-<?=date('H:i',strtotime($i['arrival_time']))?></td>
<td><?=formatRupiah($i['price'])?></td><td><span class="badge bg-secondary"><?= e(enumLabel('flight_class', $i['class'])) ?></span></td>
<td><a href="flight-edit.php?id=<?=$i['id']?>" class="btn btn-sm btn-warning"><i class="bi bi-pencil"></i></a>
<form method="POST" class="d-inline" data-confirm="<?= t('Yakin ingin menghapus?') ?>"><input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>"><input type="hidden" name="delete_id" value="<?= $i['id'] ?>"><button type="submit" class="btn btn-sm btn-danger"><i class="bi bi-trash"></i></button></form></td>
</tr><?php endforeach;?></tbody></table></div></div>
<?php require_once 'includes/confirm-modal.php'; ?>
<?php require_once 'includes/admin-footer.php';?>
