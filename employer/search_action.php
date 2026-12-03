<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/matching_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['success' => false, 'message' => 'Method not allowed.'], 405);
}

$user = require_role('employer');

if (!verify_csrf($_POST['csrf_token'] ?? null)) {
    json_response(['success' => false, 'message' => 'Security token expired. Please refresh.'], 403);
}

$action = (string) ($_POST['action'] ?? '');
$pdo = getDB();

$stmtEmp = $pdo->prepare('SELECT id, company_name FROM employer_profiles WHERE user_id = ? AND is_completed = 1 LIMIT 1');
$stmtEmp->execute([$user['id']]);
$employer = $stmtEmp->fetch();

if (!$employer) {
    json_response(['success' => false, 'message' => 'Complete your employer profile first.'], 403);
}

$employerId = (int) $employer['id'];

try {
    // 1. INVITE CANDIDATE TO A SPECIFIC POSTED JOB
    if ($action === 'invite_candidate') {
        $seekerId = filter_input(INPUT_POST, 'job_seeker_id', FILTER_VALIDATE_INT);
        $jobId    = filter_input(INPUT_POST, 'job_id', FILTER_VALIDATE_INT);

        if (!$seekerId || !$jobId || $seekerId <= 0 || $jobId <= 0) {
            json_response(['success' => false, 'message' => 'Please choose a valid candidate and job opening.'], 400);
        }

        // Verify ownership of job
        $stmtJob = $pdo->prepare('SELECT id, title FROM jobs WHERE id = ? AND employer_id = ? AND is_deleted = 0 LIMIT 1');
        $stmtJob->execute([$jobId, $employerId]);
        $job = $stmtJob->fetch();

        if (!$job) {
            json_response(['success' => false, 'message' => 'Selected job opening is not active.'], 404);
        }

        // Verify candidate exists and is not self
        $stmtCand = $pdo->prepare('SELECT id, user_id, full_name FROM job_seeker_profiles WHERE id = ? AND is_completed = 1 AND user_id != ? LIMIT 1');
        $stmtCand->execute([$seekerId, $user['id']]);
        $cand = $stmtCand->fetch();

        if (!$cand) {
            json_response(['success' => false, 'message' => 'Candidate profile not found.'], 404);
        }

        // Prevent duplicate invitations for the same candidate and job
        $stmtDup = $pdo->prepare(
            'SELECT id, status FROM invitations WHERE employer_id = ? AND job_seeker_id = ? AND job_id = ? LIMIT 1'
        );
        $stmtDup->execute([$employerId, $seekerId, $jobId]);
        $existingInv = $stmtDup->fetch();

        if ($existingInv) {
            json_response([
                'success' => false,
                'message' => "You already invited {$cand['full_name']} to \"{$job['title']}\" (Status: {$existingInv['status']}).",
            ], 409);
        }

        $pdo->beginTransaction();

        // Record employer interest
        $pdo->prepare(
            "INSERT IGNORE INTO interests (job_id, employer_id, job_seeker_id, initiated_by)
             VALUES (?, ?, ?, 'employer')"
        )->execute([$jobId, $employerId, $seekerId]);

        // Check if candidate already applied to this job
        $stmtAlreadyApplied = $pdo->prepare('SELECT id FROM applications WHERE job_id = ? AND job_seeker_id = ? LIMIT 1');
        $stmtAlreadyApplied->execute([$jobId, $seekerId]);
        $alreadyApplied = (bool) $stmtAlreadyApplied->fetchColumn();

        if ($alreadyApplied) {
            $pdo->prepare(
                "INSERT INTO invitations (employer_id, job_seeker_id, job_id, status)
                 VALUES (?, ?, ?, 'accepted')"
            )->execute([$employerId, $seekerId, $jobId]);

            $matchResult = ensure_match_and_interview($pdo, $employerId, $seekerId, $jobId, 'mutual_interest');
            $pdo->commit();

            json_response([
                'success'      => true,
                'matched'      => true,
                'meeting_url'  => $matchResult['meeting_url'],
                'partner_name' => $cand['full_name'],
                'job_title'    => $job['title'],
                'message'      => "{$cand['full_name']} had already applied! Mutual match and Jitsi interview created.",
            ]);
        }

        // Standard pending invitation
        $pdo->prepare(
            "INSERT INTO invitations (employer_id, job_seeker_id, job_id, status)
             VALUES (?, ?, ?, 'pending')"
        )->execute([$employerId, $seekerId, $jobId]);
        $invId = (int) $pdo->lastInsertId();

        create_notification(
            $pdo,
            (int) $cand['user_id'],
            'job_seeker',
            'new_invitation',
            'New Job Invitation!',
            "{$employer['company_name']} invited you to apply for {$job['title']}.",
            $invId
        );

        $pdo->commit();

        json_response([
            'success' => true,
            'matched' => false,
            'message' => "Invitation sent to {$cand['full_name']} for \"{$job['title']}\".",
        ]);
    }

    // 2. EXPRESS INTEREST IN AN APPLICANT (APPLIED TAB -> AUTOMATIC MATCH)
    if ($action === 'express_interest') {
        $seekerId = filter_input(INPUT_POST, 'job_seeker_id', FILTER_VALIDATE_INT);
        $jobId    = filter_input(INPUT_POST, 'job_id', FILTER_VALIDATE_INT);

        if (!$seekerId || !$jobId || $seekerId <= 0 || $jobId <= 0) {
            json_response(['success' => false, 'message' => 'Invalid applicant reference.'], 400);
        }

        // Confirm job belongs to employer and candidate applied
        $stmtVerify = $pdo->prepare(
            'SELECT a.id AS app_id, j.title AS job_title, jsp.full_name
             FROM applications a
             JOIN jobs j ON j.id = a.job_id
             JOIN job_seeker_profiles jsp ON jsp.id = a.job_seeker_id
             WHERE a.job_id = ? AND a.job_seeker_id = ? AND j.employer_id = ? AND j.is_deleted = 0
             LIMIT 1'
        );
        $stmtVerify->execute([$jobId, $seekerId, $employerId]);
        $row = $stmtVerify->fetch();

        if (!$row) {
            json_response(['success' => false, 'message' => 'Application not found or job is closed.'], 404);
        }

        $pdo->beginTransaction();

        $pdo->prepare(
            "INSERT IGNORE INTO interests (job_id, employer_id, job_seeker_id, initiated_by)
             VALUES (?, ?, ?, 'employer')"
        )->execute([$jobId, $employerId, $seekerId]);

        $matchResult = ensure_match_and_interview($pdo, $employerId, $seekerId, $jobId, 'mutual_interest');

        $pdo->commit();

        json_response([
            'success'      => true,
            'matched'      => true,
            'meeting_url'  => $matchResult['meeting_url'],
            'partner_name' => $row['full_name'],
            'job_title'    => $row['job_title'],
            'message'      => "Matched with {$row['full_name']}! Jitsi interview room is ready.",
        ]);
    }

    // 3. SOFT DELETE JOB FROM SEARCH -> JOB TAB
    if ($action === 'delete_job') {
        $jobId = filter_input(INPUT_POST, 'job_id', FILTER_VALIDATE_INT);
        if (!$jobId || $jobId <= 0) {
            json_response(['success' => false, 'message' => 'Invalid job ID.'], 400);
        }

        $stmtDel = $pdo->prepare(
            'UPDATE jobs SET is_deleted = 1, deleted_at = NOW() WHERE id = ? AND employer_id = ? AND is_deleted = 0'
        );
        $stmtDel->execute([$jobId, $employerId]);

        if ($stmtDel->rowCount() === 0) {
            json_response(['success' => false, 'message' => 'Job not found or already deleted.'], 404);
        }

        json_response(['success' => true, 'message' => 'Job deleted successfully.']);
    }

    json_response(['success' => false, 'message' => 'Unknown action requested.'], 400);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Employer Search Action Error: ' . $e->getMessage());
    json_response(['success' => false, 'message' => 'Unable to process request right now.'], 500);
}     