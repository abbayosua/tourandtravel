<?php
require_once '../includes/config.php'; require_once '../includes/db.php'; require_once '../includes/functions.php'; require_once '../includes/auth.php';
require_once 'includes/admin-access.php'; requireAdminPage();
$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
    $name=trim($_POST['name']??''); $type=trim($_POST['car_type']??''); $city=trim($_POST['city']??'');
    $price=(float)($_POST['price']??0); $trans=$_POST['transmission']??'automatic'; $seats=(int)($_POST['seats']??5);
    if($price<=0) $error=t('Harga harus lebih dari 0');
    elseif($seats<2||$seats>20) $error=t('Kapasitas 2-20 orang');
    elseif($name&&$type&&$city&&$price>0){
        $slug=buatSlug($name.'-'.$city); $s=db()->prepare("INSERT INTO rental_cars (name,slug,car_type,city,price_per_day,transmission,passenger_capacity) VALUES (?,?,?,?,?,?,?)");
        $s->execute([$name,$slug,$type,$city,$price,$trans,$seats]);
        header('Location: rental-cars.php?msg=added');exit;
    } else $error=t('Isi semua field');
}
$pageTitle=t('Tambah Rental Mobil'); require_once 'includes/admin-header.php';
?>
<h4 class="fw-bold mb-3"><?= t('Tambah Rental Mobil') ?></h4>
<?php if($error):?><div class="alert alert-danger py-2"><?=$error?></div><?php endif;?>
<form method="POST" data-submit-once>
<div class="card border-0 shadow-sm mb-3"><div class="card-body">
<div class="row g-2"><div class="col-md-6"><label class="form-label"><?= t('Nama Mobil') ?></label><input name="name" class="form-control" value="<?=e($_POST['name'] ?? '')?>" required></div>
<div class="col-md-3"><label class="form-label"><?= t('Tipe') ?></label><input name="car_type" class="form-control" value="<?=e($_POST['car_type'] ?? '')?>" required></div>
<div class="col-md-3"><label class="form-label"><?= t('Kota') ?></label><input name="city" class="form-control" value="<?=e($_POST['city'] ?? '')?>" required></div></div>
<div class="row g-2 mt-2"><div class="col-md-4"><label class="form-label"><?= t('Harga/Hari (Rp)') ?></label><input name="price" type="number" class="form-control" value="<?=e($_POST['price'] ?? '')?>" min="1" required></div>
<div class="col-md-4"><label class="form-label"><?= t('Transmisi') ?></label><select name="transmission" class="form-select"><option value="automatic"><?= t('Automatic') ?></option><option value="manual"><?= t('Manual') ?></option></select></div>
<div class="col-md-4"><label class="form-label"><?= t('Kapasitas') ?></label><input name="seats" type="number" class="form-control" value="<?=e($_POST['seats'] ?? 5)?>" min="2" max="20"></div></div>
</div></div>
<button type="submit" class="btn btn-primary"><?= t('Simpan') ?></button>
<a href="rental-cars.php" class="btn btn-outline-secondary"><?= t('Batal') ?></a></form>
<?php require_once 'includes/admin-footer.php';?>
