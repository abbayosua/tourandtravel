<?php
require_once 'includes/config.php';
require_once 'includes/db.php';
require_once 'includes/functions.php';
require_once 'includes/auth.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if (!$name) $error = t('Nama harus diisi');
    elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) $error = t('Email tidak valid');
    elseif (strlen($password) < 8) $error = t('Password minimal 8 karakter');
    elseif (!preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) $error = t('Password harus memuat huruf dan angka');
    elseif (empty($_POST['agree_terms'])) $error = t('Anda harus menyetujui Syarat & Kebijakan Privasi');
    elseif ($password !== $confirm) $error = t('Konfirmasi password tidak cocok');

    if (!$error) {
        $stmt = db()->prepare("SELECT COUNT(*) FROM users WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->fetchColumn() > 0) {
            $error = t('Email sudah terdaftar');
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $role = (!empty($_POST['as_reseller'])) ? 'reseller' : 'user';
            $stmt = db()->prepare("INSERT INTO users (name, email, phone, password_hash, role) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$name, $email, $phone, $hash, $role]);
            $userId = (int)db()->lastInsertId();

            // Email welcome (tidak pernah throw)
            require_once 'includes/email.php';
            sendEmailTemplate($email, 'welcome', [
                'name' => $name,
                'subject' => sprintf(t('Selamat Datang di %s'), siteName()),
            ], null);

            // Generate referral code: REF-{user_id}-{random4}
            $referralCode = 'REF-' . $userId . '-' . strtoupper(substr(bin2hex(random_bytes(2)), 0, 4));
            $upd = db()->prepare("UPDATE users SET referral_code = ? WHERE id = ?");
            $upd->execute([$referralCode, $userId]);

            // Handle referral param (?ref=CODE) dari pendaftar
            $refCode = trim($_GET['ref'] ?? '');
            if ($refCode) {
                $refStmt = db()->prepare("SELECT id FROM users WHERE referral_code = ?");
                $refStmt->execute([$refCode]);
                $referrerId = $refStmt->fetchColumn();
                if ($referrerId && (int)$referrerId !== $userId) {
                    db()->prepare("UPDATE users SET referred_by = ? WHERE id = ?")->execute([$referrerId, $userId]);
                    $ins = db()->prepare("INSERT INTO referrals (referrer_id, referred_email, referred_user_id, status) VALUES (?, ?, ?, 'completed')");
                    $ins->execute([$referrerId, $email, $userId]);
                    // Reward referrer (bonus TravelPoints)
                    require_once 'includes/wallet.php';
                    addWalletTransaction($referrerId, 50000, 'bonus', 'Reward referral ' . $email, 'referral', (int)db()->lastInsertId());
                }
            }

            session_regenerate_id(true);
            loginUserById($userId);
            header('Location: index.php');
            exit;
        }
    }
}

$pageTitle = t('Daftar');
require_once 'includes/header-shared.php';
?>

<section class="py-5">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-5">
                <div class="card border-0 shadow-sm klook-auth-card">
                    <div class="card-body p-4 p-md-5">
                        <div class="text-center mb-4">
                            <div class="d-inline-flex align-items-center justify-content-center rounded-circle bg-primary bg-opacity-10 text-primary mb-3" style="width: 64px; height: 64px;"><i class="bi bi-person-plus fs-2"></i></div>
                            <h1 class="h5 fw-bold mb-1"><?= t('Daftar Akun Baru') ?></h1>
                            <p class="text-muted small mb-0"><?= t('Buat akun untuk mulai berpetualang') ?></p>
                        </div>
                        <?php if ($error): ?>
                            <div class="alert alert-danger py-2 small"><?= $error ?></div>
                        <?php endif; ?>
                        <form method="POST" data-submit-once>
                            <div class="mb-2">
                                <label class="form-label small fw-semibold"><?= t('Nama Lengkap') ?></label>
                                <input type="text" name="name" class="form-control" required>
                            </div>
                            <div class="mb-2">
                                <label class="form-label small fw-semibold"><?= t('Email') ?></label>
                                <input type="email" name="email" class="form-control" required>
                            </div>
                            <div class="mb-2">
                                <label class="form-label small fw-semibold"><?= t('No. Telepon') ?></label>
                                <input type="text" name="phone" class="form-control">
                            </div>
                            <div class="mb-2">
                                <label class="form-label small fw-semibold"><?= t('Password') ?></label>
                                <div class="input-group"><input type="password" name="password" id="regPassword" class="form-control" minlength="8" required aria-describedby="pwRules"><button type="button" class="btn btn-outline-secondary toggle-pw" data-target="regPassword" aria-label="<?= t('Tampilkan') ?>"><i class="bi bi-eye"></i></button></div><div class="form-text" id="pwRules"><?= t('Minimal 8 karakter, kombinasi huruf dan angka.') ?></div>
                            </div>
                            <div class="mb-3">
                                <label class="form-label small fw-semibold"><?= t('Konfirmasi Password') ?></label>
                                <div class="input-group"><input type="password" name="confirm_password" id="regConfirm" class="form-control" required><button type="button" class="btn btn-outline-secondary toggle-pw" data-target="regConfirm" aria-label="<?= t('Tampilkan') ?>"><i class="bi bi-eye"></i></button></div>
                            </div>
                            <div class="mb-3 form-check">
                                <input type="checkbox" name="as_reseller" value="1" class="form-check-input" id="asReseller">
                                <label class="form-check-label small" for="asReseller"><?= t('Daftar sebagai Reseller') ?></label>
                                <div class="form-text text-muted small"><?= t('Beli paket wisata dengan harga reseller dan kelola booking dari satu dashboard.') ?></div>
                            </div>
                            <button type="submit" class="btn btn-primary w-100 fw-semibold py-2"><?= t('Daftar') ?></button>
                        </form>
                        <?php require_once 'includes/components/google-signin.php'; ?>
                        <p class="text-center mt-3 small">
                            <?= t('Sudah punya akun?') ?> <a href="login.php" class="text-decoration-none fw-semibold"><?= t('Masuk') ?></a>
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<?php require_once 'includes/footer-shared.php'; ?>
