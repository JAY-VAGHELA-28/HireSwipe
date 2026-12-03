<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$step = $_SESSION['reset_email'] ?? null ? 2 : 1;
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Invalid security token.';
    } elseif (isset($_POST['request_reset'])) {
        $email = trim((string) ($_POST['email'] ?? ''));
        $pdo = getDB();
        $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ? AND is_deleted = 0 LIMIT 1');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if (!$user) {
            $errors[] = 'No account found with that email address.';
        } else {
            $otp = generate_otp();
            $upd = $pdo->prepare("UPDATE users SET otp_code = ?, otp_expires_at = DATE_ADD(NOW(), INTERVAL 15 MINUTE) WHERE id = ?");
            $upd->execute([$otp, $user['id']]);
            $_SESSION['reset_email'] = $email;
            $_SESSION['reset_test_otp'] = $otp;
            $step = 2;
        }
    } elseif (isset($_POST['confirm_reset'])) {
        $email = (string) ($_SESSION['reset_email'] ?? '');
        $otp = trim((string) ($_POST['otp_code'] ?? ''));
        $newPass = (string) ($_POST['new_password'] ?? '');
        $confirmPass = (string) ($_POST['confirm_password'] ?? '');

        if (strlen($newPass) < 8 || $newPass !== $confirmPass) {
            $errors[] = 'Passwords must match and be at least 8 characters.';
        } else {
            $pdo = getDB();
            $stmt = $pdo->prepare('SELECT id, otp_code, otp_expires_at FROM users WHERE email = ? LIMIT 1');
            $stmt->execute([$email]);
            $user = $stmt->fetch();

            if (!$user || $otp !== (string) $user['otp_code'] || strtotime((string) $user['otp_expires_at']) < time()) {
                $errors[] = 'Invalid or expired OTP code.';
            } else {
                $hash = password_hash($newPass, PASSWORD_DEFAULT);
                $upd = $pdo->prepare('UPDATE users SET password_hash = ?, otp_code = NULL, otp_expires_at = NULL WHERE id = ?');
                $upd->execute([$hash, $user['id']]);

                unset($_SESSION['reset_email'], $_SESSION['reset_test_otp']);
                set_flash('success', 'Password updated successfully. You may now sign in.');
                redirect('login.php');
            }
        }
    }
}

$pageTitle = 'Forgot Password — HireSwipe';
require_once __DIR__ . '/includes/header.php';
?>

<div class="hs-auth-wrapper">
    <div class="hs-card hs-auth-card">
        <div class="text-center mb-4">
            <h3 class="fw-bold mb-1">Reset Password</h3>
            <p class="text-muted small mb-0">Recover access to your HireSwipe account</p>
        </div>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger rounded-3 small"><?= e($errors[0]) ?></div>
        <?php endif; ?>

        <?php if ($step === 1): ?>
            <form method="POST">
                <?= csrf_field() ?>
                <div class="mb-3">
                    <label class="form-label fw-medium small">Registered Email Address</label>
                    <input type="email" name="email" class="form-control" placeholder="you@example.com" required>
                </div>
                <button type="submit" name="request_reset" value="1" class="btn btn-hs-primary w-100 py-2">
                    Send Reset OTP
                </button>
            </form>
        <?php else: ?>
            <div class="alert alert-warning rounded-3 small d-flex justify-content-between align-items-center">
                <span><strong>Phase 1 Reset OTP:</strong></span>
                <code class="fs-6 fw-bold text-dark"><?= e($_SESSION['reset_test_otp'] ?? '') ?></code>
            </div>
            <form method="POST">
                <?= csrf_field() ?>
                <div class="mb-3">
                    <label class="form-label fw-medium small">OTP Code</label>
                    <input type="text" name="otp_code" class="form-control" maxlength="6" required>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-medium small">New Password</label>
                    <input type="password" name="new_password" class="form-control" minlength="8" required>
                </div>
                <div class="mb-4">
                    <label class="form-label fw-medium small">Confirm New Password</label>
                    <input type="password" name="confirm_password" class="form-control" minlength="8" required>
                </div>
                <button type="submit" name="confirm_reset" value="1" class="btn btn-hs-primary w-100 py-2">
                    Update Password
                </button>
            </form>
        <?php endif; ?>

        <div class="text-center mt-4 pt-3 border-top">
            <a href="<?= BASE_URL ?>/login.php" class="small text-decoration-none text-muted">Back to Sign In</a>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>