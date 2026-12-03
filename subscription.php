<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/subscription_helper.php';
require_once __DIR__ . '/includes/dashboard_layout.php';

$user = require_auth();
$userId = (int) $user['id'];
$pdo = getDB();

$plans = [
    'monthly' => [
        'name'     => 'Monthly Plan',
        'price'    => '₹499',
        'period'   => 'per month',
        'days'     => 30,
        'badge'    => 'Flexible',
        'featured' => false,
        'features' => [
            'Unlimited Job & Candidate Swipes',
            'Direct Employer Invitations & CV Downloads',
            'Automatic Jitsi Meet Interview Links',
            'Dual-Role Account Switching Anytime',
        ],
    ],
    'quarterly' => [
        'name'     => 'Quarterly Plan',
        'price'    => '₹1,299',
        'period'   => 'per 3 months',
        'days'     => 90,
        'badge'    => 'Most Popular',
        'featured' => true,
        'features' => [
            'Everything in Monthly Plan',
            'Save 13% Compared to Monthly Billing',
            'Priority Candidate & Job Discovery',
            'Full In-App Notification Controls',
        ],
    ],
    'yearly' => [
        'name'     => 'Yearly Plan',
        'price'    => '₹4,499',
        'period'   => 'per year',
        'days'     => 365,
        'badge'    => 'Best Value',
        'featured' => false,
        'features' => [
            'Everything in Quarterly Plan',
            'Save 25% with Annual Coverage',
            'Unlimited Job Postings & Candidate Search',
            'Continuous Dual-Role Access All Year',
        ],
    ],
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('danger', 'Security token expired. Please refresh and try again.');
        redirect('subscription.php');
    }

    $chosenPlan = (string) ($_POST['plan_type'] ?? '');
    if (!isset($plans[$chosenPlan])) {
        set_flash('danger', 'Please select a valid subscription plan.');
        redirect('subscription.php');
    }

    $durationDays = (int) $plans[$chosenPlan]['days'];

    try {
        $pdo->beginTransaction();

        // Mark existing active plans as cancelled before activating new plan
        $pdo->prepare("UPDATE subscriptions SET status = 'cancelled' WHERE user_id = ? AND status = 'active'")
            ->execute([$userId]);

        $stmtIns = $pdo->prepare(
            "INSERT INTO subscriptions (user_id, plan_type, status, start_date, end_date)
             VALUES (?, ?, 'active', NOW(), DATE_ADD(NOW(), INTERVAL ? DAY))"
        );
        $stmtIns->execute([$userId, $chosenPlan, $durationDays]);

        $pdo->commit();

        set_flash('success', $plans[$chosenPlan]['name'] . ' activated successfully! Your new plan is active immediately.');
        redirect('subscription.php');
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Subscription Update Error: ' . $e->getMessage());
        set_flash('danger', 'Unable to update subscription right now. Please try again.');
        redirect('subscription.php');
    }
}

$currentSub = get_user_subscription($pdo, $userId);
$activeRole = in_array($user['active_role'], ['employer', 'job_seeker'], true) ? $user['active_role'] : 'job_seeker';

render_dashboard_start($activeRole, 'profile', 'Subscription & Plans');
?>

<!-- Current Subscription Status Card -->
<div class="hs-card p-4 mb-4">
    <div class="row align-items-center g-3">
        <div class="col-md-7">
            <div class="d-flex align-items-center gap-2 mb-2">
                <span class="badge <?= $currentSub['is_expired'] ? 'bg-danger' : 'bg-success' ?> rounded-pill px-3 py-2 text-capitalize">
                    <?= $currentSub['is_expired'] ? 'Expired' : e($currentSub['status']) ?>
                </span>
                <?php if ($currentSub['is_trial']): ?>
                    <span class="badge bg-warning text-dark rounded-pill px-3 py-2">14-Day Free Trial</span>
                <?php endif; ?>
            </div>
            <h4 class="fw-bold mb-1" style="color: var(--hs-navy);">
                Current Plan: <?= e(ucfirst($currentSub['plan_type'])) ?>
            </h4>
            <?php if ($currentSub['is_expired']): ?>
                <p class="text-danger small mb-0 fw-medium">
                    Your trial or subscription has ended. Select a plan below to restore full HireSwipe access.
                </p>
            <?php else: ?>
                <p class="text-muted small mb-0">
                    <strong><?= (int) $currentSub['days_remaining'] ?> day(s)</strong> remaining in your current billing cycle.
                </p>
            <?php endif; ?>
        </div>

        <div class="col-md-5">
            <div class="p-3 rounded-3 bg-light border small d-grid gap-1">
                <div class="d-flex justify-content-between">
                    <span class="text-muted">Start Date:</span>
                    <strong class="text-dark"><?= e(date('M j, Y', strtotime($currentSub['start_date']))) ?></strong>
                </div>
                <div class="d-flex justify-content-between">
                    <span class="text-muted">End Date:</span>
                    <strong class="text-dark"><?= e(date('M j, Y', strtotime($currentSub['end_date']))) ?></strong>
                </div>
                <div class="d-flex justify-content-between">
                    <span class="text-muted">Payment Mode:</span>
                    <span class="text-primary fw-semibold">Phase 1 Direct Activation</span>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Three Plan Cards -->
<div class="row g-4">
    <?php foreach ($plans as $key => $plan): ?>
        <?php $isCurrent = (!$currentSub['is_expired'] && $currentSub['plan_type'] === $key); ?>
        <div class="col-lg-4">
            <div class="hs-card p-4 h-100 d-flex flex-column justify-content-between <?= $plan['featured'] ? 'border-2' : '' ?>"
                 style="<?= $plan['featured'] ? 'border-color: var(--hs-orange) !important;' : '' ?>">
                <div>
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <span class="badge <?= $plan['featured'] ? 'bg-warning text-dark' : 'bg-light text-dark border' ?> rounded-pill px-3 py-2">
                            <?= e($plan['badge']) ?>
                        </span>
                        <?php if ($isCurrent): ?>
                            <span class="badge bg-success-subtle text-success rounded-pill px-3 py-2">Active</span>
                        <?php endif; ?>
                    </div>

                    <h5 class="fw-bold mb-1" style="color: var(--hs-navy);"><?= e($plan['name']) ?></h5>
                    <div class="d-flex align-items-baseline gap-1 my-3">
                        <span class="display-6 fw-bold" style="color: var(--hs-navy);"><?= e($plan['price']) ?></span>
                        <span class="text-muted small"><?= e($plan['period']) ?></span>
                    </div>

                    <ul class="list-unstyled d-grid gap-2 small mb-4">
                        <?php foreach ($plan['features'] as $feat): ?>
                            <li class="d-flex align-items-start gap-2">
                                <i class="fa-solid fa-circle-check text-success mt-1"></i>
                                <span><?= e($feat) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>

                <form method="POST" action="">
                    <?= csrf_field() ?>
                    <input type="hidden" name="plan_type" value="<?= e($key) ?>">
                    <button type="submit"
                            class="btn w-100 py-2 <?= $plan['featured'] ? 'btn-hs-primary' : 'btn-hs-navy' ?>"
                            <?= $isCurrent ? 'disabled' : '' ?>>
                        <?= $isCurrent ? 'Current Active Plan' : 'Get Started' ?>
                    </button>
                </form>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<div class="mt-4 small text-muted text-center">
    <i class="fa-solid fa-shield-halved me-1"></i>
    Phase 1 records plan activation directly in MySQL with no credit card required.
</div>

<?php render_dashboard_end($activeRole, 'profile'); ?>