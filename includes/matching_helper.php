<?php
declare(strict_types=1);

/**
 * Send an in-app notification if the user's preferences allow it.
 */
function create_notification(
    PDO $pdo,
    int $userId,
    string $targetRole,
    string $type,
    string $title,
    string $message,
    ?int $relatedId = null
): void {
    $prefMap = [
        'relevant_job'        => 'relevant_jobs',
        'new_match'           => 'new_match',
        'new_invitation'      => 'new_invitation',
        'new_applicant'       => 'new_applicant',
        'interview_scheduled' => 'interview_scheduled',
        'meeting_reminder'    => 'meeting_reminders',
        'pending_reminder'    => 'pending_reminders',
    ];

    $stmtPref = $pdo->prepare('SELECT * FROM notification_settings WHERE user_id = ? LIMIT 1');
    $stmtPref->execute([$userId]);
    $prefs = $stmtPref->fetch();

    if ($prefs) {
        if ((int) $prefs['master_enabled'] !== 1) {
            return;
        }
        $col = $prefMap[$type] ?? null;
        if ($col && isset($prefs[$col]) && (int) $prefs[$col] !== 1) {
            return;
        }
    }

    $stmt = $pdo->prepare(
        'INSERT INTO notifications (user_id, target_role, type, title, message, related_id)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([$userId, $targetRole, $type, $title, $message, $relatedId]);
}

/**
 * Create a unique Match + Jitsi Meet Interview if not already present.
 * Returns ['created' => bool, 'match_id' => int, 'meeting_url' => string].
 */
function ensure_match_and_interview(
    PDO $pdo,
    int $employerId,
    int $jobSeekerId,
    int $jobId,
    string $source = 'mutual_interest'
): array {
    // Prevent duplicate match
    $stmtCheck = $pdo->prepare(
        'SELECT m.id AS match_id, i.meeting_url
         FROM matches m
         LEFT JOIN interviews i ON i.match_id = m.id
         WHERE m.employer_id = ? AND m.job_seeker_id = ? AND m.job_id = ?
         LIMIT 1'
    );
    $stmtCheck->execute([$employerId, $jobSeekerId, $jobId]);
    $existing = $stmtCheck->fetch();

    if ($existing) {
        return [
            'created'     => false,
            'match_id'    => (int) $existing['match_id'],
            'meeting_url' => (string) ($existing['meeting_url'] ?? ''),
        ];
    }

    // Create Match
    $stmtMatch = $pdo->prepare(
        'INSERT INTO matches (employer_id, job_seeker_id, job_id, match_source)
         VALUES (?, ?, ?, ?)'
    );
    $stmtMatch->execute([$employerId, $jobSeekerId, $jobId, $source]);
    $matchId = (int) $pdo->lastInsertId();

    // Automatically generate unique Jitsi Meet room URL
    $roomToken = bin2hex(random_bytes(8));
    $meetingUrl = sprintf('https://meet.jit.si/HireSwipe-%d-%d-%s', $jobId, $matchId, $roomToken);

    $stmtIv = $pdo->prepare(
        "INSERT INTO interviews (match_id, employer_id, job_seeker_id, job_id, meeting_url, status)
         VALUES (?, ?, ?, ?, ?, 'scheduled')"
    );
    $stmtIv->execute([$matchId, $employerId, $jobSeekerId, $jobId, $meetingUrl]);
    $interviewId = (int) $pdo->lastInsertId();

    // Update application status to matched if present
    $pdo->prepare("UPDATE applications SET status = 'matched' WHERE job_id = ? AND job_seeker_id = ?")
        ->execute([$jobId, $jobSeekerId]);

    // Fetch user IDs & names for notifications
    $stmtMeta = $pdo->prepare(
        'SELECT ep.user_id AS emp_user_id, ep.company_name,
                jsp.user_id AS js_user_id, jsp.full_name,
                j.title AS job_title
         FROM employer_profiles ep
         JOIN job_seeker_profiles jsp ON jsp.id = ?
         JOIN jobs j ON j.id = ?
         WHERE ep.id = ?
         LIMIT 1'
    );
    $stmtMeta->execute([$jobSeekerId, $jobId, $employerId]);
    $meta = $stmtMeta->fetch();

    if ($meta) {
        create_notification(
            $pdo,
            (int) $meta['js_user_id'],
            'job_seeker',
            'new_match',
            'It\'s a Match!',
            "You matched with {$meta['company_name']} for {$meta['job_title']}. Your Jitsi interview link is ready.",
            $interviewId
        );
        create_notification(
            $pdo,
            (int) $meta['emp_user_id'],
            'employer',
            'new_match',
            'New Candidate Match!',
            "You matched with {$meta['full_name']} for {$meta['job_title']}. An interview link has been generated.",
            $interviewId
        );
    }

    return [
        'created'     => true,
        'match_id'    => $matchId,
        'meeting_url' => $meetingUrl,
    ];
}