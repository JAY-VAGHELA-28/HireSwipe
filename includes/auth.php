<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/functions.php';

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
    ]);
    session_start();
}

/**
 * Check whether a verified user is logged in.
 */
function is_logged_in(): bool
{
    return !empty($_SESSION['user_id']);
}

/**
 * Fetch the currently authenticated user row from MySQL.
 */
function current_user(): ?array
{
    if (!is_logged_in()) {
        return null;
    }

    static $cachedUser = null;
    if ($cachedUser !== null && (int) $cachedUser['id'] === (int) $_SESSION['user_id']) {
        return $cachedUser;
    }

    $pdo = getDB();
    $stmt = $pdo->prepare(
        'SELECT id, email, phone, active_role, is_verified, created_at
         FROM users
         WHERE id = ? AND is_deleted = 0
         LIMIT 1'
    );
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();

    if (!$user) {
        session_unset();
        session_destroy();
        return null;
    }

    $cachedUser = $user;
    return $cachedUser;
}

/**
 * Check if the user has completed a specific profile role.
 */
function has_profile(int $userId, string $role): bool
{
    $pdo = getDB();
    $table = $role === 'employer' ? 'employer_profiles' : 'job_seeker_profiles';
    $stmt = $pdo->prepare("SELECT id FROM {$table} WHERE user_id = ? AND is_completed = 1 LIMIT 1");
    $stmt->execute([$userId]);
    return (bool) $stmt->fetchColumn();
}

/**
 * Guard: Require authenticated user.
 */
function require_auth(): array
{
    $user = current_user();
    if (!$user) {
        set_flash('warning', 'Please sign in to access your account.');
        redirect('login.php');
    }
    if ((int) $user['is_verified'] !== 1) {
        $_SESSION['pending_verify_user_id'] = (int) $user['id'];
        set_flash('warning', 'Please verify your account using the OTP code first.');
        redirect('verify-otp.php');
    }
    return $user;
}

/**
 * Guard: Require a specific active role (employer or job_seeker).
 */
function require_role(string $role): array
{
    $user = require_auth();
    if ($user['active_role'] !== $role) {
        redirect('select-role.php');
    }
    return $user;
}

/**
 * Determine smart post-login destination based on active role and profile completion.
 */
function redirect_to_workspace(array $user): never
{
    $userId = (int) $user['id'];
    $role = $user['active_role'];

    if ($role === 'employer') {
        redirect(has_profile($userId, 'employer') ? 'employer/dashboard.php' : 'employer/setup.php');
    }

    if ($role === 'job_seeker') {
        redirect(has_profile($userId, 'job_seeker') ? 'jobseeker/dashboard.php' : 'jobseeker/setup.php');
    }

    redirect('select-role.php');
}