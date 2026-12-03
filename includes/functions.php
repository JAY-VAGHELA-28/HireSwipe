<?php
declare(strict_types=1);

/**
 * HTML-escape output to prevent XSS.
 */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Generate or return the session CSRF token.
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Output hidden CSRF form field.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/**
 * Verify submitted CSRF token.
 */
function verify_csrf(?string $token): bool
{
    return is_string($token)
        && isset($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Set a one-time flash alert message.
 */
function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = ['type' => $type, 'message' => $message];
}

/**
 * Retrieve and clear the current flash message.
 */
function get_flash(): ?array
{
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

/**
 * Redirect cleanly using BASE_URL.
 */
function redirect(string $path): never
{
    $url = str_starts_with($path, 'http') ? $path : BASE_URL . '/' . ltrim($path, '/');
    header('Location: ' . $url);
    exit;
}

/**
 * Generate a 6-digit numeric OTP for Phase 1 test verification.
 */
function generate_otp(): string
{
    return str_pad((string) random_int(100000, 999999), 6, '0', STR_PAD_LEFT);
}

/**
 * Provision default notification preferences and 14-day free trial for a new user.
 */
function initialize_new_user_records(PDO $pdo, int $userId): void
{
    $stmtNotif = $pdo->prepare('INSERT IGNORE INTO notification_settings (user_id) VALUES (?)');
    $stmtNotif->execute([$userId]);

    $stmtSub = $pdo->prepare(
        "INSERT INTO subscriptions (user_id, plan_type, status, start_date, end_date)
         VALUES (?, 'trial', 'active', NOW(), DATE_ADD(NOW(), INTERVAL 14 DAY))"
    );
    $stmtSub->execute([$userId]);
}

/**
 * Return JSON response for AJAX endpoints.
 */
function json_response(array $data, int $statusCode = 200): never
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}