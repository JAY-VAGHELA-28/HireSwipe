<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$user = require_auth();
$userId = (int) $user['id'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verify_csrf($_POST['csrf_token'] ?? null)) {
    set_flash('warning', 'Invalid role switch request. Please try again.');
    redirect('select-role.php');
}

$targetRole = (string) ($_POST['target_role'] ?? '');
if (!in_array($targetRole, ['employer', 'job_seeker'], true)) {
    $targetRole = ($user['active_role'] === 'employer') ? 'job_seeker' : 'employer';
}

$pdo = getDB();
$stmt = $pdo->prepare('UPDATE users SET active_role = ? WHERE id = ?');
$stmt->execute([$targetRole, $userId]);

if ($targetRole === 'employer') {
    if (has_profile($userId, 'employer')) {
        set_flash('success', 'Switched to Employer Mode.');
        redirect('employer/dashboard.php');
    }
    set_flash('info', 'Complete your Employer profile to unlock hiring tools.');
    redirect('employer/setup.php');
}

if (has_profile($userId, 'job_seeker')) {
    set_flash('success', 'Switched to Job Seeker Mode.');
    redirect('jobseeker/dashboard.php');
}

set_flash('info', 'Complete your Job Seeker profile to start swiping jobs.');
redirect('jobseeker/setup.php');