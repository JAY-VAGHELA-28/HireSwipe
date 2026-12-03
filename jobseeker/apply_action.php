<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/matching_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['success' => false, 'message' => 'Method not allowed.'], 405);
}

$user = require_role('job_seeker');

if (!verify_csrf($_POST['csrf_token'] ?? null)) {
    json_response(['success' => false, 'message' => 'Security token expired. Please refresh and try again.'], 403);
}

$action = (string) ($_POST['action'] ?? '');
$pdo = getDB();

$stmtSeeker = $pdo->prepare('SELECT id, full_name FROM job_seeker_profiles WHERE user_id = ? AND is_completed = 1 LIMIT 1');
$stmtSeeker->execute([$user['id']]);
$seeker = $stmtSeeker->fetch();

if (!$seeker) {
    json_response(['success' => false, 'message' => 'Please complete your Job Seeker profile first.'], 403);
}

$seekerId = (int) $seeker['id'];

try {
    // 1. APPLY TO A JOB FROM "MORE JOBS FOR YOU"
    if ($action === 'apply_job') {
        $jobId = filter_input(INPUT_POST, 'job_id', FILTER_VALIDATE_INT);
        if (!$jobId || $jobId <= 0) {
            json_response(['success' => false, 'message' => 'Invalid job selected.'], 400);
        }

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

        // Prevent duplicate application
        $stmtDup = $pdo->prepare('SELECT id FROM applications WHERE job_id = ? AND job_seeker_id = ? LIMIT 1');
        $stmtDup->execute([$jobId, $seekerId]);
        if ($stmtDup->fetchColumn()) {
            json_response(['success' => false, 'message' => 'You have already applied to this job.'], 409);
        }

        $pdo->beginTransaction();

        $pdo->prepare(
            "INSERT IGNORE INTO interests (job_id, employer_id, job_seeker_id, initiated_by)
             VALUES (?, ?, ?, 'job_seeker')"
        )->execute([$jobId, $employerId, $seekerId]);

        $pdo->prepare(
            "INSERT INTO applications (job_id, job_seeker_id, status)
             VALUES (?, ?, 'applied')"
        )->execute([$jobId, $seekerId]);

        // Check if employer already expressed interest or invited this candidate for this job
        $stmtMutual = $pdo->prepare(
            "SELECT 1 FROM interests
             WHERE job_id = ? AND employer_id = ? AND job_seeker_id = ? AND initiated_by = 'employer'
             UNION
             SELECT 1 FROM invitations
             WHERE job_id = ? AND employer_id = ? AND job_seeker_id = ? AND status = 'pending'
             LIMIT 1"
        );
        $stmtMutual->execute([$jobId, $employerId, $seekerId, $jobId, $employerId, $seekerId]);
        $isMutual = (bool) $stmtMutual->fetchColumn();

        $matchResult = null;
        if ($isMutual) {
            // Auto-accept any pending invitation for the same job
            $pdo->prepare(
                "UPDATE invitations SET status = 'accepted'
                 WHERE job_id = ? AND employer_id = ? AND job_seeker_id = ? AND status = 'pending'"
            )->execute([$jobId, $employerId, $seekerId]);

            $matchResult = ensure_match_and_interview($pdo, $employerId, $seekerId, $jobId, 'mutual_interest');
        } else {
            create_notification(
                $pdo,
                (int) $job['emp_user_id'],
                'employer',
                'new_applicant',
                'New Job Applicant',
                "{$seeker['full_name']} applied for {$job['title']}.",
                $jobId
            );
        }

        $pdo->commit();

        json_response([
            'success'      => true,
            'matched'      => (bool) ($matchResult && !empty($matchResult['meeting_url'])),
            'meeting_url'  => $matchResult['meeting_url'] ?? null,
            'partner_name' => $job['company_name'],
            'job_title'    => $job['title'],
            'message'      => $isMutual
                ? 'Mutual interest detected! Your interview link has been generated.'
                : 'Application submitted successfully.',
        ]);
    }

    // 2. ACCEPT OR DECLINE AN EMPLOYER INVITATION
    if (in_array($action, ['accept_invitation', 'decline_invitation'], true)) {
        $invitationId = filter_input(INPUT_POST, 'invitation_id', FILTER_VALIDATE_INT);
        if (!$invitationId || $invitationId <= 0) {
            json_response(['success' => false, 'message' => 'Invalid invitation reference.'], 400);
        }

        $stmtInv = $pdo->prepare(
            'SELECT inv.*, j.title AS job_title, j.is_deleted AS job_deleted,
                    ep.user_id AS emp_user_id, ep.company_name
             FROM invitations inv
             JOIN jobs j ON j.id = inv.job_id
             JOIN employer_profiles ep ON ep.id = inv.employer_id
             WHERE inv.id = ? AND inv.job_seeker_id = ?
             LIMIT 1'
        );
        $stmtInv->execute([$invitationId, $seekerId]);
        $inv = $stmtInv->fetch();

        if (!$inv) {
            json_response(['success' => false, 'message' => 'Invitation not found.'], 404);
        }
        if ($inv['status'] !== 'pending') {
            json_response(['success' => false, 'message' => 'This invitation has already been responded to.'], 409);
        }

        $pdo->beginTransaction();

        if ($action === 'decline_invitation') {
            $pdo->prepare("UPDATE invitations SET status = 'declined' WHERE id = ?")->execute([$invitationId]);

            create_notification(
                $pdo,
                (int) $inv['emp_user_id'],
                'employer',
                'pending_reminder',
                'Invitation Declined',
                "{$seeker['full_name']} declined your invitation for {$inv['job_title']}.",
                (int) $inv['job_id']
            );

            $pdo->commit();
            json_response([
                'success' => true,
                'matched' => false,
                'message' => 'Invitation declined.',
            ]);
        }

        // Accepting invitation -> guard against deleted job
        if ((int) $inv['job_deleted'] === 1) {
            $pdo->rollBack();
            json_response(['success' => false, 'message' => 'This job opening is no longer active.'], 410);
        }

        $employerId = (int) $inv['employer_id'];
        $jobId      = (int) $inv['job_id'];

        $pdo->prepare("UPDATE invitations SET status = 'accepted' WHERE id = ?")->execute([$invitationId]);

        $pdo->prepare(
            "INSERT IGNORE INTO interests (job_id, employer_id, job_seeker_id, initiated_by)
             VALUES (?, ?, ?, 'job_seeker')"
        )->execute([$jobId, $employerId, $seekerId]);

        $pdo->prepare(
            "INSERT INTO applications (job_id, job_seeker_id, status)
             VALUES (?, ?, 'matched')
             ON DUPLICATE KEY UPDATE status = 'matched'"
        )->execute([$jobId, $seekerId]);

        // Automatically create Match + unique Jitsi Meet Interview
        $matchResult = ensure_match_and_interview($pdo, $employerId, $seekerId, $jobId, 'invitation_accepted');

        create_notification(
            $pdo,
            (int) $inv['emp_user_id'],
            'employer',
            'interview_scheduled',
            'Invitation Accepted — Interview Ready',
            "{$seeker['full_name']} accepted your invitation for {$inv['job_title']}. Join via the Interviews tab.",
            $matchResult['match_id']
        );

        $pdo->commit();

        json_response([
            'success'      => true,
            'matched'      => true,
            'meeting_url'  => $matchResult['meeting_url'],
            'partner_name' => $inv['company_name'],
            'job_title'    => $inv['job_title'],
            'message'      => 'Invitation accepted! Your interview room has been created.',
        ]);
    }

    json_response(['success' => false, 'message' => 'Unsupported action.'], 400);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Job Seeker Apply Action Error: ' . $e->getMessage());
    json_response(['success' => false, 'message' => 'An unexpected error occurred. Please try again.'], 500);
}