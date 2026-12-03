<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$user = require_auth();
$userId = (int) $user['id'];

$hasEmployer  = has_profile($userId, 'employer');
$hasJobSeeker = has_profile($userId, 'job_seeker');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('danger', 'Security check failed. Please try again.');
        redirect('select-role.php');
    }

    $chosenRole = (string) ($_POST['role'] ?? '');
    if (!in_array($chosenRole, ['employer', 'job_seeker'], true)) {
        set_flash('danger', 'Please select a valid role.');
        redirect('select-role.php');
    }

    $pdo = getDB();
    $stmt = $pdo->prepare('UPDATE users SET active_role = ? WHERE id = ?');
    $stmt->execute([$chosenRole, $userId]);

    if ($chosenRole === 'employer') {
        redirect($hasEmployer ? 'employer/dashboard.php' : 'employer/setup.php');
    }

    redirect($hasJobSeeker ? 'jobseeker/dashboard.php' : 'jobseeker/setup.php');
}

$pageTitle = 'Select Role — HireSwipe';
require_once __DIR__ . '/includes/header.php';
?>

<div class="hs-auth-wrapper">
    <div class="container" style="max-width: 820px;">
        <div class="text-center mb-5">
            <span class="hs-section-label">Choose Your Workspace</span>
            <h2 class="fw-bold mt-2 mb-2">How would you like to use HireSwipe?</h2>
            <p class="text-muted">You can create both profiles under one account and switch anytime without logging out.</p>
        </div>

        <div class="row g-4">
            <div class="col-md-6">
                <form method="POST" class="h-100">
                    <?= csrf_field() ?>
                    <input type="hidden" name="role" value="employer">
                    <button type="submit" class="hs-role-card w-100 text-start border-2">
                        <div class="d-flex justify-content-between align-items-start">
                            <div class="hs-role-icon"><i class="fa-solid fa-building-user"></i></div>
                            <?php if ($hasEmployer): ?>
                                <span class="badge bg-success-subtle text-success rounded-pill px-3 py-2">Profile Active</span>
                            <?php else: ?>
                                <span class="badge bg-light text-muted border rounded-pill px-3 py-2">Setup Required</span>
                            <?php endif; ?>
                        </div>
                        <h4 class="fw-bold text-dark mb-2">Looking for an Employee</h4>
                        <p class="text-muted small mb-4">
                            Post openings, swipe through verified candidates, download CVs, and schedule instant video interviews.
                        </p>
                        <span class="fw-semibold small" style="color: var(--hs-orange);">
                            <?= $hasEmployer ? 'Open Employer Dashboard' : 'Start Employer Setup' ?>
                            <i class="fa-solid fa-arrow-right ms-1"></i>
                        </span>
                    </button>
                </form>
            </div>

            <div class="col-md-6">
                <form method="POST" class="h-100">
                    <?= csrf_field() ?>
                    <input type="hidden" name="role" value="job_seeker">
                    <button type="submit" class="hs-role-card w-100 text-start border-2">
                        <div class="d-flex justify-content-between align-items-start">
                            <div class="hs-role-icon"><i class="fa-solid fa-user-tie"></i></div>
                            <?php if ($hasJobSeeker): ?>
                                <span class="badge bg-success-subtle text-success rounded-pill px-3 py-2">Profile Active</span>
                            <?php else: ?>
                                <span class="badge bg-light text-muted border rounded-pill px-3 py-2">Setup Required</span>
                            <?php endif; ?>
                        </div>
                        <h4 class="fw-bold text-dark mb-2">Looking for Work</h4>
                        <p class="text-muted small mb-4">
                            Upload your CV and certificates, swipe right on matching roles, accept invitations, and join interviews.
                        </p>
                        <span class="fw-semibold small" style="color: var(--hs-orange);">
                            <?= $hasJobSeeker ? 'Open Job Seeker Dashboard' : 'Start Job Seeker Setup' ?>
                            <i class="fa-solid fa-arrow-right ms-1"></i>
                        </span>
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>