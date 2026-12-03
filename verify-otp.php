<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$pendingUserId = (int) ($_SESSION['pending_verify_user_id'] ?? 0);
if ($pendingUserId <= 0) {
    redirect('login.php');
}

$pdo = getDB();
$stmt = $pdo->prepare('SELECT id, email, otp_code, otp_expires_at, is_verified FROM users WHERE id = ? LIMIT 1');
$stmt->execute([$pendingUserId]);
$user = $stmt->fetch();

if (!$user) {
    unset($_SESSION['pending_verify_user_id']);
    redirect('register.php');
}

$errors = [];

// Resend Test OTP
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['resend_otp'])) {
    if (verify_csrf($_POST['csrf_token'] ?? null)) {
        $newOtp = generate_otp();
        $upd = $pdo->prepare("UPDATE users SET otp_code = ?, otp_expires_at = DATE_ADD(NOW(), INTERVAL 15 MINUTE) WHERE id = ?");
        $upd->execute([$newOtp, $pendingUserId]);
        $_SESSION['phase1_test_otp'] = $newOtp;
        set_flash('success', 'A new verification OTP has been generated.');
        redirect('verify-otp.php');
    }
}

// Verify OTP Submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['verify_otp'])) {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Invalid security token. Please try again.';
    } else {
        $enteredOtp = trim((string) ($_POST['otp_code'] ?? ''));

        if ($enteredOtp === '' || $enteredOtp !== (string) $user['otp_code']) {
            $errors[] = 'Incorrect OTP code. Please check and try again.';
        } elseif (strtotime((string) $user['otp_expires_at']) < time()) {
            $errors[] = 'This OTP has expired. Please request a new code.';
        } else {
            $upd = $pdo->prepare('UPDATE users SET is_verified = 1, otp_code = NULL, otp_expires_at = NULL WHERE id = ?');
            $upd->execute([$pendingUserId]);

            session_regenerate_id(true);
            $_SESSION['user_id'] = $pendingUserId;
            unset($_SESSION['pending_verify_user_id'], $_SESSION['phase1_test_otp']);

            set_flash('success', 'Verification complete! Now choose how you want to use HireSwipe.');
            redirect('select-role.php');
        }
    }
}

$testOtpDisplay = $user['otp_code'] ?? ($_SESSION['phase1_test_otp'] ?? '');
$pageTitle = 'Verify OTP — HireSwipe';
require_once __DIR__ . '/includes/header.php';
?>

<div class="hs-auth-wrapper">
    <div class="hs-card hs-auth-card">
        <div class="text-center mb-4">
            <div class="hs-role-icon mx-auto mb-3"><i class="fa-solid fa-shield-halved"></i></div>
            <h3 class="fw-bold mb-1">Verify Your Account</h3>
            <p class="text-muted small mb-0">Enter the 6-digit code sent to <strong><?= e($user['email']) ?></strong></p>
        </div>

        <!-- Phase 1 Local Testing Helper -->
        <div class="alert alert-warning rounded-3 small d-flex align-items-center justify-content-between">
            <span><i class="fa-solid fa-flask me-1"></i> <strong>Phase 1 Test OTP:</strong></span>
            <code class="fs-6 fw-bold text-dark"><?= e($testOtpDisplay) ?></code>
        </div>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger rounded-3 small"><?= e($errors[0]) ?></div>
        <?php endif; ?>

        <form method="POST" action="">
            <?= csrf_field() ?>
            <div class="mb-3">
                <label class="form-label fw-medium small">6-Digit OTP Code</label>
                <input type="text" name="otp_code" class="form-control text-center fs-5 fw-bold" maxlength="6" pattern="[0-9]{6}" placeholder="000000" required>
            </div>
            <button type="submit" name="verify_otp" value="1" class="btn btn-hs-primary w-100 py-2">
                Verify &amp; Continue
            </button>
        </form>

        <form method="POST" action="" class="text-center mt-3">
            <?= csrf_field() ?>
            <button type="submit" name="resend_otp" value="1" class="btn btn-link btn-sm text-decoration-none text-muted">
                Didn't receive a code? Generate New OTP
            </button>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>