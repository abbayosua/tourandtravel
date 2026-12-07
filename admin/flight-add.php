<?php
require_once '../includes/config.php'; require_once '../includes/db.php'; require_once '../includes/functions.php'; require_once '../includes/auth.php';
require_once 'includes/admin-access.php'; requireAdminPage();

$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
    $airline=trim($_POST['airline']??''); $fn=trim($_POST['flight_number']??'');
    $from=trim($_POST['from_city']??''); $to=trim($_POST['to_city']??'');
    $dep=$_POST['departure_time']??''; $arr=$_POST['arrival_time']??'';
    $dur=trim($_POST['duration']??''); $price=(float)($_POST['price']??0);
    $class=$_POST['class']??'economy';
    if($airline&&$fn&&$from&&$to&&$dep&&$arr&&$dur&&$price>0){
        $stmt=db()->prepare("INSERT INTO flights (airline,flight_number,from_city,to_city,departure_time,arrival_time,duration,price,class) VALUES (?,?,?,?,?,?,?,?,?)");
        $stmt->execute([$airline,$fn,$from,$to,$dep,$arr,$dur,$price,$class]);
        header('Location: flights.php?msg=added');exit;
    } else $error=t('Semua field wajib diisi');
}
$pageTitle=t('Tambah Pesawat'); require_once 'includes/admin-header.php';
?>
<h4 class="fw-bold mb-3"><?= t('Tambah Pesawat') ?></h4>
<?php if($error):?><div class="alert alert-danger py-2"><?=$error?></div><?php endif;?>
<form method="POST" data-submit-once>
<div class="row"><div class="col-md-8">
<div class="card border-0 shadow-sm mb-3"><div class="card-body">
<div class="row g-2"><div class="col-md-6 mb-3"><label class="form-label"><?= t('Maskapai') ?></label><input name="airline" class="form-control" value="<?=e($_POST['airline'] ?? '')?>" required></div>
<div class="col-md-3 mb-3"><label class="form-label"><?= t('No. Penerbangan') ?></label><input name="flight_number" class="form-control" value="<?=e($_POST['flight_number'] ?? '')?>" required></div>
<div class="col-md-3 mb-3"><label class="form-label"><?= t('Kelas') ?></label><select name="class" class="form-select"><option value="economy"><?= t('Ekonomi') ?></option><option value="business"><?= t('Bisnis') ?></option><option value="first"><?= t('First') ?></option></select></div></div>
<div class="row g-2"><div class="col-md-4 mb-3"><label class="form-label"><?= t('Dari') ?></label><input name="from_city" class="form-control" value="<?=e($_POST['from_city'] ?? '')?>" required></div>
<div class="col-md-4 mb-3"><label class="form-label"><?= t('Ke') ?></label><input name="to_city" class="form-control" value="<?=e($_POST['to_city'] ?? '')?>" required></div>
<div class="col-md-4 mb-3"><label class="form-label"><?= t('Durasi') ?></label><input name="duration" class="form-control" value="<?=e($_POST['duration'] ?? '')?>" placeholder="2h 30m" required></div></div>
<div class="row g-2"><div class="col-md-4 mb-3"><label class="form-label"><?= t('Berangkat') ?></label><input name="departure_time" type="time" class="form-control" value="<?=e($_POST['departure_time'] ?? '')?>" required></div>
<div class="col-md-4 mb-3"><label class="form-label"><?= t('Tiba') ?></label><input name="arrival_time" type="time" class="form-control" value="<?=e($_POST['arrival_time'] ?? '')?>" required></div>
<div class="col-md-4 mb-3"><label class="form-label"><?= t('Harga (Rp)') ?></label><input name="price" type="number" class="form-control" value="<?=e($_POST['price'] ?? '')?>" required></div></div>
</div></div></div>
<div class="col-md-4"><button type="submit" class="btn btn-primary w-100"><?= t('Simpan') ?></button>
<a href="flights.php" class="btn btn-outline-secondary w-100 mt-2"><?= t('Batal') ?></a></div></div></form>
<?php require_once 'includes/admin-footer.php';?>
