<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/matching_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['success' => false, 'message' => 'Method not allowed.'], 405);
}

$user = require_role('job_seeker');

if (!verify_csrf($_POST['csrf_token'] ?? null)) {
    json_response(['success' => false, 'message' => 'Security check failed. Please refresh.'], 403);
}

$action = (string) ($_POST['action'] ?? '');
$jobId  = filter_input(INPUT_POST, 'target_id', FILTER_VALIDATE_INT);

if (!in_array($action, ['accept', 'reject'], true) || !$jobId || $jobId <= 0) {
    json_response(['success' => false, 'message' => 'Invalid swipe request.'], 400);
}

$pdo = getDB();

$stmtSeeker = $pdo->prepare('SELECT id, full_name FROM job_seeker_profiles WHERE user_id = ? AND is_completed = 1 LIMIT 1');
$stmtSeeker->execute([$user['id']]);
$seeker = $stmtSeeker->fetch();

if (!$seeker) {
    json_response(['success' => false, 'message' => 'Complete your profile first.'], 403);
}

$seekerId = (int) $seeker['id'];

// Verify job is active and not owned by the same user
$stmtJob = $pdo->prepare(
    'SELECT j.id, j.title, j.employer_id, ep.user_id AS emp_user_id, ep.company_name
     FROM jobs j
     JOIN employer_profiles ep ON ep.id = j.employer_id
     WHERE j.id = ? AND j.is_deleted = 0 AND ep.user_id != ?
     LIMIT 1'
);
$stmtJob->execute([$jobId, $user['id']]);
$job = $stmtJob->fetch();

if (!$job) {
    json_response(['success' => false, 'message' => 'This job is no longer available.'], 404);
}

$employerId = (int) $job['employer_id'];

try {
    $pdo->beginTransaction();

    if ($action === 'reject') {
        $stmtRej = $pdo->prepare('INSERT IGNORE INTO rejected_jobs (job_seeker_id, job_id) VALUES (?, ?)');
        $stmtRej->execute([$seekerId, $jobId]);
        $pdo->commit();

        json_response([
            'success' => true,
            'matched' => false,
            'message' => 'Skipped job. It will not appear again.',
        ]);
    }

    // Record Job Seeker interest + application
    $pdo->prepare(
        "INSERT IGNORE INTO interests (job_id, employer_id, job_seeker_id, initiated_by)
         VALUES (?, ?, ?, 'job_seeker')"
    )->execute([$jobId, $employerId, $seekerId]);

    $pdo->prepare(
        "INSERT IGNORE INTO applications (job_id, job_seeker_id, status)
         VALUES (?, ?, 'applied')"
    )->execute([$jobId, $seekerId]);

    // Check for mutual employer interest on this job
    $stmtMutual = $pdo->prepare(
        "SELECT id FROM interests
         WHERE job_id = ? AND employer_id = ? AND job_seeker_id = ? AND initiated_by = 'employer'
         LIMIT 1"
    );
    $stmtMutual->execute([$jobId, $employerId, $seekerId]);
    $isMutual = (bool) $stmtMutual->fetchColumn();

    $matchResult = null;
    if ($isMutual) {
        $matchResult = ensure_match_and_interview($pdo, $employerId, $seekerId, $jobId, 'mutual_interest');
    } else {
        create_notification(
            $pdo,
            (int) $job['emp_user_id'],
            'employer',
            'new_applicant',
            'New Job Applicant',
            "{$seeker['full_name']} expressed interest in {$job['title']}.",
            $jobId
        );
    }

    $pdo->commit();

    json_response([
        'success'      => true,
        'matched'      => (bool) ($matchResult && $matchResult['created']),
        'meeting_url'  => $matchResult['meeting_url'] ?? null,
        'partner_name' => $job['company_name'],
        'job_title'    => $job['title'],
        'message'      => $isMutual ? 'It\'s a match! Interview created.' : 'Interest recorded and application submitted.',
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Job Seeker Swipe Error: ' . $e->getMessage());
    json_response(['success' => false, 'message' => 'Unable to process your swipe right now.'], 500);
}