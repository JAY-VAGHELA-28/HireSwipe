<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/matching_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['success' => false, 'message' => 'Method not allowed.'], 405);
}

$user = require_role('employer');

if (!verify_csrf($_POST['csrf_token'] ?? null)) {
    json_response(['success' => false, 'message' => 'Security check failed. Please refresh.'], 403);
}

$action   = (string) ($_POST['action'] ?? '');
$seekerId = filter_input(INPUT_POST, 'target_id', FILTER_VALIDATE_INT);
$jobId    = filter_input(INPUT_POST, 'job_id', FILTER_VALIDATE_INT) ?: 0;

if (!in_array($action, ['accept', 'reject'], true) || !$seekerId || $seekerId <= 0) {
    json_response(['success' => false, 'message' => 'Invalid candidate swipe request.'], 400);
}

$pdo = getDB();

$stmtEmp = $pdo->prepare('SELECT id, company_name FROM employer_profiles WHERE user_id = ? AND is_completed = 1 LIMIT 1');
$stmtEmp->execute([$user['id']]);
$employer = $stmtEmp->fetch();

if (!$employer) {
    json_response(['success' => false, 'message' => 'Complete your employer profile first.'], 403);
}

$employerId = (int) $employer['id'];

// Verify candidate exists and is not the employer's own dual-role account
$stmtCand = $pdo->prepare(
    'SELECT id, user_id, full_name FROM job_seeker_profiles WHERE id = ? AND is_completed = 1 AND user_id != ? LIMIT 1'
);
$stmtCand->execute([$seekerId, $user['id']]);
$candidate = $stmtCand->fetch();

if (!$candidate) {
    json_response(['success' => false, 'message' => 'Candidate profile not found.'], 404);
}

try {
    $pdo->beginTransaction();

    if ($action === 'reject') {
        $pdo->prepare('INSERT IGNORE INTO rejected_candidates (employer_id, job_seeker_id) VALUES (?, ?)')
            ->execute([$employerId, $seekerId]);
        $pdo->commit();

        json_response([
            'success' => true,
            'matched' => false,
            'message' => 'Candidate passed. They will not appear again.',
        ]);
    }

    // For Accept / Interested, verify the employer owns an active job
    $stmtJob = $pdo->prepare(
        'SELECT id, title FROM jobs WHERE id = ? AND employer_id = ? AND is_deleted = 0 LIMIT 1'
    );
    $stmtJob->execute([$jobId, $employerId]);
    $job = $stmtJob->fetch();

    if (!$job) {
        $pdo->rollBack();
        json_response([
            'success' => false,
            'message' => 'Please post and select an active job before expressing interest in a candidate.',
        ], 400);
    }

    // Record Employer interest
    $pdo->prepare(
        "INSERT IGNORE INTO interests (job_id, employer_id, job_seeker_id, initiated_by)
         VALUES (?, ?, ?, 'employer')"
    )->execute([$jobId, $employerId, $seekerId]);

    // Check whether the candidate already expressed interest or applied to this job
    $stmtMutual = $pdo->prepare(
        "SELECT 1 FROM interests
         WHERE job_id = ? AND job_seeker_id = ? AND initiated_by = 'job_seeker'
         UNION
         SELECT 1 FROM applications
         WHERE job_id = ? AND job_seeker_id = ?
         LIMIT 1"
    );
    $stmtMutual->execute([$jobId, $seekerId, $jobId, $seekerId]);
    $isMutual = (bool) $stmtMutual->fetchColumn();

    $matchResult = null;
    if ($isMutual) {
        $matchResult = ensure_match_and_interview($pdo, $employerId, $seekerId, $jobId, 'mutual_interest');
    } else {
        // Also create a pending invitation so the candidate sees it in their Apply -> Invited tab
        $pdo->prepare(
            "INSERT IGNORE INTO invitations (employer_id, job_seeker_id, job_id, status)
             VALUES (?, ?, ?, 'pending')"
        )->execute([$employerId, $seekerId, $jobId]);

        create_notification(
            $pdo,
            (int) $candidate['user_id'],
            'job_seeker',
            'new_invitation',
            'New Employer Interest!',
            "{$employer['company_name']} is interested in you for {$job['title']}.",
            $jobId
        );
    }

    $pdo->commit();

    json_response([
        'success'      => true,
        'matched'      => (bool) ($matchResult && $matchResult['created']),
        'meeting_url'  => $matchResult['meeting_url'] ?? null,
        'partner_name' => $candidate['full_name'],
        'job_title'    => $job['title'],
        'message'      => $isMutual
            ? 'It\'s a match! Jitsi interview link created.'
            : "Interest recorded for {$candidate['full_name']}.",
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Employer Swipe Error: ' . $e->getMessage());
    json_response(['success' => false, 'message' => 'Unable to save action right now.'], 500);
}