<?php
require_once 'includes/config.php';
require_once 'includes/db.php';
require_once 'includes/functions.php';
require_once 'includes/auth.php';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = db()->prepare("SELECT * FROM users WHERE email = ?");
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if ($user && password_verify($password, $user['password_hash'])) {
        loginUserById($user['id']);
        $redirect = $_GET['redirect'] ?? 'index.php';
        if (!preg_match('#^/[^/]#', $redirect) || strpos($redirect, '//') !== false) {
            $redirect = 'index.php';
        }
        header('Location: ' . $redirect);
        exit;
    } else {
        $error = t('Email atau password salah');
    }
}

$pageTitle = t('Login');
require_once 'includes/header-shared.php';
?>

<section class="py-5">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-5">
                <div class="card border-0 shadow-sm klook-auth-card">
                    <div class="card-body p-4 p-md-5">
                        <div class="text-center mb-4">
                            <div class="d-inline-flex align-items-center justify-content-center rounded-circle bg-primary bg-opacity-10 text-primary mb-3" style="width: 64px; height: 64px;"><i class="bi bi-person-circle fs-2"></i></div>
                            <h1 class="h5 fw-bold mb-1"><?= t('Masuk') ?></h1>
                            <p class="text-muted small mb-0"><?= t('Selamat datang kembali!') ?></p>
                        </div>
                        <?php if ($error): ?>
                            <div class="alert alert-danger py-2 small"><?= $error ?></div>
                        <?php endif; ?>
                        <form method="POST" data-submit-once>
                            <div class="mb-3">
                                <label class="form-label small fw-semibold"><?= t('Email') ?></label>
                                <input type="email" name="email" class="form-control" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label small fw-semibold"><?= t('Password') ?></label>
                                <div class="input-group"><input type="password" name="password" id="loginPassword" class="form-control" required><button type="button" class="btn btn-outline-secondary toggle-pw" data-target="loginPassword" aria-label="<?= t('Tampilkan') ?>"><i class="bi bi-eye"></i></button></div>
                            </div>
                            <div class="mb-2 text-end">
                                <a href="forgot-password.php" class="small text-decoration-none"><?= t('Lupa password?') ?></a>
                            </div>
                            <button type="submit" class="btn btn-primary w-100 fw-semibold py-2"><?= t('Masuk') ?></button>
                        </form>
                        <?php require_once 'includes/components/google-signin.php'; ?>
                        <p class="text-center mt-3 small">
                            <?= t('Belum punya akun?') ?> <a href="register.php" class="text-decoration-none fw-semibold"><?= t('Daftar') ?></a>
                        </p>
                    </div>
                </div>
                <p class="text-center mt-3">
                    <a href="index.php" class="text-decoration-none small"><i class="bi bi-arrow-left"></i> <?= t('Kembali') ?></a>
                </p>
            </div>
        </div>
    </div>
</section>

<?php require_once 'includes/footer-shared.php'; ?>
