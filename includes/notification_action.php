<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['success' => false, 'message' => 'Method not allowed.'], 405);
}

$user = require_auth();
$userId = (int) $user['id'];

if (!verify_csrf($_POST['csrf_token'] ?? null)) {
    json_response(['success' => false, 'message' => 'Security token expired. Please refresh.'], 403);
}

$action = (string) ($_POST['action'] ?? '');
$pdo = getDB();

try {
    if ($action === 'mark_read') {
        $notifId = filter_input(INPUT_POST, 'notification_id', FILTER_VALIDATE_INT);
        if (!$notifId || $notifId <= 0) {
            json_response(['success' => false, 'message' => 'Invalid notification ID.'], 400);
        }

        $stmt = $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?');
        $stmt->execute([$notifId, $userId]);

        $role = (string) ($user['active_role'] ?? 'job_seeker');
        $stmtCount = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND target_role = ? AND is_read = 0');
        $stmtCount->execute([$userId, $role]);

        json_response([
            'success'      => true,
            'unread_count' => (int) $stmtCount->fetchColumn(),
        ]);
    }

    if ($action === 'mark_all_read') {
        $role = (string) ($_POST['role'] ?? $user['active_role']);
        if (!in_array($role, ['employer', 'job_seeker'], true)) {
            json_response(['success' => false, 'message' => 'Invalid role specified.'], 400);
        }

        $stmt = $pdo->prepare('UPDATE notifications SET is_read = 1 WHERE user_id = ? AND target_role = ? AND is_read = 0');
        $stmt->execute([$userId, $role]);

        json_response([
            'success'      => true,
            'unread_count' => 0,
            'message'      => 'All notifications marked as read.',
        ]);
    }

    if ($action === 'save_settings') {
        $masterEnabled      = !empty($_POST['master_enabled']) ? 1 : 0;
        $relevantJobs       = !empty($_POST['relevant_jobs']) ? 1 : 0;
        $newMatch           = !empty($_POST['new_match']) ? 1 : 0;
        $newInvitation      = !empty($_POST['new_invitation']) ? 1 : 0;
        $newApplicant       = !empty($_POST['new_applicant']) ? 1 : 0;
        $interviewScheduled = !empty($_POST['interview_scheduled']) ? 1 : 0;
        $meetingReminders   = !empty($_POST['meeting_reminders']) ? 1 : 0;
        $pendingReminders   = !empty($_POST['pending_reminders']) ? 1 : 0;

        $sql = 'INSERT INTO notification_settings
                (user_id, master_enabled, relevant_jobs, new_match, new_invitation, new_applicant, interview_scheduled, meeting_reminders, pending_reminders)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    master_enabled = VALUES(master_enabled),
                    relevant_jobs = VALUES(relevant_jobs),
                    new_match = VALUES(new_match),
                    new_invitation = VALUES(new_invitation),
                    new_applicant = VALUES(new_applicant),
                    interview_scheduled = VALUES(interview_scheduled),
                    meeting_reminders = VALUES(meeting_reminders),
                    pending_reminders = VALUES(pending_reminders)';

        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            $userId,
            $masterEnabled,
            $relevantJobs,
            $newMatch,
            $newInvitation,
            $newApplicant,
            $interviewScheduled,
            $meetingReminders,
            $pendingReminders,
        ]);

        json_response([
            'success' => true,
            'message' => 'Notification preferences saved.',
        ]);
    }

    json_response(['success' => false, 'message' => 'Unknown action.'], 400);
} catch (Throwable $e) {
    error_log('Notification Action Error: ' . $e->getMessage());
    json_response(['success' => false, 'message' => 'Could not update notifications right now.'], 500);
}