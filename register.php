<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

if (is_logged_in()) {
    redirect_to_workspace(current_user());
}

$errors = [];
$email = '';
$phone = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Invalid security token. Please refresh and try again.';
    }

    $email           = trim((string) ($_POST['email'] ?? ''));
    $phone           = trim((string) ($_POST['phone'] ?? ''));
    $password        = (string) ($_POST['password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }
    if (!preg_match('/^[0-9+\-\s()]{7,20}$/', $phone)) {
        $errors[] = 'Please enter a valid phone number.';
    }
    if (strlen($password) < 8) {
        $errors[] = 'Password must be at least 8 characters long.';
    }
    if ($password !== $confirmPassword) {
        $errors[] = 'Passwords do not match.';
    }

    if (empty($errors)) {
        $pdo = getDB();

        // Check duplicate email
        $check = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $check->execute([$email]);

        if ($check->fetch()) {
            $errors[] = 'An account with this email already exists. Please sign in instead.';
        } else {
            $otpCode = generate_otp();
            $passwordHash = password_hash($password, PASSWORD_DEFAULT);

            try {
                $pdo->beginTransaction();

                $stmt = $pdo->prepare(
                    "INSERT INTO users (email, phone, password_hash, otp_code, otp_expires_at, is_verified)
                     VALUES (?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL 15 MINUTE), 0)"
                );
                $stmt->execute([$email, $phone, $passwordHash, $otpCode]);
                $newUserId = (int) $pdo->lastInsertId();

                // Seed 14-day trial and notification preferences
                initialize_new_user_records($pdo, $newUserId);

                $pdo->commit();

                $_SESSION['pending_verify_user_id'] = $newUserId;
                $_SESSION['phase1_test_otp'] = $otpCode;

                set_flash('info', 'Account created! Enter the test verification OTP below to continue.');
                redirect('verify-otp.php');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Registration Error: ' . $e->getMessage());
                $errors[] = 'Unable to create your account right now. Please try again.';
            }
        }
    }
}

$pageTitle = 'Sign Up — HireSwipe';
require_once __DIR__ . '/includes/header.php';
?>

<div class="hs-auth-wrapper">
    <div class="hs-card hs-auth-card">
        <div class="text-center mb-4">
            <h3 class="fw-bold mb-1">Create Your Account</h3>
            <p class="text-muted small mb-0">Start your 14-day free trial on HireSwipe</p>
        </div>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger rounded-3 small">
                <ul class="mb-0 ps-3">
                    <?php foreach ($errors as $err): ?>
                        <li><?= e($err) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="POST" action="" novalidate>
            <?= csrf_field() ?>

            <div class="mb-3">
                <label class="form-label fw-medium small">Email Address</label>
                <input type="email" name="email" class="form-control" value="<?= e($email) ?>" placeholder="you@company.com" required>
            </div>

            <div class="mb-3">
                <label class="form-label fw-medium small">Phone Number</label>
                <input type="tel" name="phone" class="form-control" value="<?= e($phone) ?>" placeholder="+91 98765 43210" required>
            </div>

            <div class="mb-3">
                <label class="form-label fw-medium small">Password</label>
                <input type="password" name="password" class="form-control" placeholder="Minimum 8 characters" minlength="8" required>
            </div>

            <div class="mb-4">
                <label class="form-label fw-medium small">Confirm Password</label>
                <input type="password" name="confirm_password" class="form-control" placeholder="Re-enter password" minlength="8" required>
            </div>

            <button type="submit" class="btn btn-hs-primary w-100 py-2">
                Create Account <i class="fa-solid fa-arrow-right ms-1"></i>
            </button>
        </form>

        <div class="text-center mt-4 pt-3 border-top">
            <p class="small text-muted mb-0">
                Already have an account? <a href="<?= BASE_URL ?>/login.php" class="fw-semibold text-decoration-none" style="color: var(--hs-navy);">Sign In</a>
            </p>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>