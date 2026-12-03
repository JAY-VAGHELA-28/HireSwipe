<?php
declare(strict_types=1);

/**
 * Fetch and evaluate the authenticated user's latest subscription.
 */
function get_user_subscription(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare(
        'SELECT * FROM subscriptions WHERE user_id = ? ORDER BY id DESC LIMIT 1'
    );
    $stmt->execute([$userId]);
    $sub = $stmt->fetch();

    // Auto-provision 14-day trial if missing
    if (!$sub) {
        $pdo->prepare(
            "INSERT INTO subscriptions (user_id, plan_type, status, start_date, end_date)
             VALUES (?, 'trial', 'active', NOW(), DATE_ADD(NOW(), INTERVAL 14 DAY))"
        )->execute([$userId]);

        $stmt->execute([$userId]);
        $sub = $stmt->fetch();
    }

    $nowTs = time();
    $endTs = strtotime((string) $sub['end_date']);
    $isExpired = ($endTs < $nowTs) || ($sub['status'] === 'expired');

    if ($isExpired && $sub['status'] === 'active') {
        $pdo->prepare("UPDATE subscriptions SET status = 'expired' WHERE id = ?")
            ->execute([$sub['id']]);
        $sub['status'] = 'expired';
    }

    $daysRemaining = $isExpired ? 0 : (int) ceil(($endTs - $nowTs) / 86400);

    return [
        'id'             => (int) $sub['id'],
        'plan_type'      => (string) $sub['plan_type'],
        'status'         => (string) $sub['status'],
        'start_date'     => (string) $sub['start_date'],
        'end_date'       => (string) $sub['end_date'],
        'is_trial'       => ($sub['plan_type'] === 'trial'),
        'is_expired'     => $isExpired,
        'days_remaining' => $daysRemaining,
    ];
}

/**
 * Render an inline dashboard banner when trial is expired or has 3 days or fewer remaining.
 */
function render_subscription_banner(PDO $pdo, int $userId): void
{
    $sub = get_user_subscription($pdo, $userId);

    if ($sub['is_expired']) {
        ?>
        <div class="alert alert-danger rounded-3 shadow-sm d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4" role="alert">
            <div class="small">
                <i class="fa-solid fa-triangle-exclamation me-2"></i>
                <strong>Your <?= e(ucfirst($sub['plan_type'])) ?> plan expired on <?= e(date('M j, Y', strtotime($sub['end_date']))) ?>.</strong>
                Choose a Monthly, Quarterly, or Yearly plan to continue uninterrupted access.
            </div>
            <a href="<?= BASE_URL ?>/subscription.php" class="btn btn-sm btn-danger rounded-3 fw-semibold">
                Upgrade Plan
            </a>
        </div>
        <?php
    } elseif ($sub['is_trial'] && $sub['days_remaining'] <= 3) {
        ?>
        <div class="alert alert-warning rounded-3 shadow-sm d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4" role="alert">
            <div class="small">
                <i class="fa-solid fa-clock me-2"></i>
                <strong>Free Trial Ending Soon:</strong> You have <?= (int) $sub['days_remaining'] ?> day(s) left before your 14-day trial expires on <?= e(date('M j, Y', strtotime($sub['end_date']))) ?>.
            </div>
            <a href="<?= BASE_URL ?>/subscription.php" class="btn btn-sm btn-hs-navy">
                View Plans
            </a>
        </div>
        <?php
    }
}