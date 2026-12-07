<?php
require_once '../includes/config.php'; require_once '../includes/db.php'; require_once '../includes/functions.php'; require_once '../includes/auth.php';
require_once 'includes/admin-access.php'; requireAdminPage();
$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
    $company=trim($_POST['company']??''); $from=trim($_POST['route_from']??''); $to=trim($_POST['route_to']??'');
    $dep=$_POST['departure_time']??''; $arr=$_POST['arrival_time']??'';
    $price=(float)($_POST['price']??0); $vessel=trim($_POST['vessel_name']??'');
    if($from===$to&&$from!=='') $error=t('Asal dan tujuan tidak boleh sama');
    elseif($company&&$from&&$to&&$dep&&$arr&&$price>0){
        $s=db()->prepare("INSERT INTO ferries (company,route_from,route_to,departure_time,arrival_time,price,vessel_name) VALUES (?,?,?,?,?,?,?)");
        $s->execute([$company,$from,$to,$dep,$arr,$price,$vessel]);
        header('Location: ferries.php?msg=added');exit;
    } else $error=t('Isi semua field');
}
$pageTitle=t('Tambah Ferry'); require_once 'includes/admin-header.php';
?>
<h4 class="fw-bold mb-3"><?= t('Tambah Ferry') ?></h4>
<?php if($error):?><div class="alert alert-danger py-2"><?=$error?></div><?php endif;?>
<form method="POST" data-submit-once>
<div class="card border-0 shadow-sm mb-3"><div class="card-body">
<div class="row g-2"><div class="col-md-4"><label class="form-label"><?= t('Perusahaan') ?></label><input name="company" class="form-control" value="<?=e($_POST['company'] ?? '')?>" required></div>
<div class="col-md-4"><label class="form-label"><?= t('Kapal') ?></label><input name="vessel_name" class="form-control" value="<?=e($_POST['vessel_name'] ?? '')?>"></div>
<div class="col-md-4"><label class="form-label"><?= t('Harga (Rp)') ?></label><input name="price" type="number" class="form-control" value="<?=e($_POST['price'] ?? '')?>" min="1" required></div></div>
<div class="row g-2 mt-2"><div class="col-md-4"><label class="form-label"><?= t('Dari') ?></label><input name="route_from" class="form-control" value="<?=e($_POST['route_from'] ?? '')?>" required></div>
<div class="col-md-4"><label class="form-label"><?= t('Ke') ?></label><input name="route_to" class="form-control" value="<?=e($_POST['route_to'] ?? '')?>" required></div></div>
<div class="row g-2 mt-2"><div class="col-md-4"><label class="form-label"><?= t('Berangkat') ?></label><input name="departure_time" type="time" class="form-control" value="<?=e($_POST['departure_time'] ?? '')?>" required></div>
<div class="col-md-4"><label class="form-label"><?= t('Tiba') ?></label><input name="arrival_time" type="time" class="form-control" value="<?=e($_POST['arrival_time'] ?? '')?>" required></div></div>
</div></div>
<button type="submit" class="btn btn-primary"><?= t('Simpan') ?></button>
<a href="ferries.php" class="btn btn-outline-secondary"><?= t('Batal') ?></a></form>
<?php require_once 'includes/admin-footer.php';?>
