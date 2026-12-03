<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

if (is_logged_in()) {
    redirect_to_workspace(current_user());
}

$errors = [];
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Invalid security token. Please refresh and try again.';
    }

    $email    = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        $errors[] = 'Please enter a valid email and password.';
    }

    if (empty($errors)) {
        $pdo = getDB();
        $stmt = $pdo->prepare(
            'SELECT id, email, password_hash, active_role, is_verified
             FROM users
             WHERE email = ? AND is_deleted = 0
             LIMIT 1'
        );
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            $errors[] = 'Invalid email or password.';
        } elseif ((int) $user['is_verified'] !== 1) {
            $_SESSION['pending_verify_user_id'] = (int) $user['id'];
            set_flash('warning', 'Please verify your OTP before signing in.');
            redirect('verify-otp.php');
        } else {
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int) $user['id'];
            set_flash('success', 'Welcome back to HireSwipe!');
            redirect_to_workspace($user);
        }
    }
}

$pageTitle = 'Sign In — HireSwipe';
require_once __DIR__ . '/includes/header.php';
?>

<div class="hs-auth-wrapper">
    <div class="hs-card hs-auth-card">
        <div class="text-center mb-4">
            <h3 class="fw-bold mb-1">Welcome Back</h3>
            <p class="text-muted small mb-0">Sign in to your HireSwipe account</p>
        </div>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger rounded-3 small"><?= e($errors[0]) ?></div>
        <?php endif; ?>

        <form method="POST" action="" novalidate>
            <?= csrf_field() ?>

            <div class="mb-3">
                <label class="form-label fw-medium small">Email Address</label>
                <input type="email" name="email" class="form-control" value="<?= e($email) ?>" placeholder="you@example.com" required>
            </div>

            <div class="mb-2">
                <div class="d-flex justify-content-between align-items-center">
                    <label class="form-label fw-medium small mb-1">Password</label>
                    <a href="<?= BASE_URL ?>/forgot-password.php" class="small text-decoration-none" style="color: var(--hs-orange);">Forgot Password?</a>
                </div>
                <input type="password" name="password" class="form-control" placeholder="Enter your password" required>
            </div>

            <button type="submit" class="btn btn-hs-primary w-100 py-2 mt-3">
                Sign In
            </button>
        </form>

        <div class="text-center my-3 text-muted small">or</div>

        <!-- Optional Google Authentication Hook -->
        <button type="button" class="btn btn-outline-secondary w-100 py-2 rounded-3 small fw-medium" onclick="alert('Configure Google OAuth Client ID in config/database.php to enable live Google Sign-In.');">
            <i class="fa-brands fa-google me-2"></i> Continue with Google (Optional)
        </button>

        <div class="text-center mt-4 pt-3 border-top">
            <p class="small text-muted mb-0">
                New to HireSwipe? <a href="<?= BASE_URL ?>/register.php" class="fw-semibold text-decoration-none" style="color: var(--hs-navy);">Create an account</a>
            </p>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>