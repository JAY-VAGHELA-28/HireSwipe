<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/dashboard_layout.php';
require_once __DIR__ . '/../includes/matching_helper.php';

$user = require_role('employer');
$userId = (int) $user['id'];
$pdo = getDB();

$stmtEmp = $pdo->prepare('SELECT * FROM employer_profiles WHERE user_id = ? AND is_completed = 1 LIMIT 1');
$stmtEmp->execute([$userId]);
$employer = $stmtEmp->fetch();

if (!$employer) {
    redirect('employer/setup.php');
}

$employerId = (int) $employer['id'];

// Handle optional schedule / status / notes update by Employer
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form_action'] ?? '') === 'update_interview') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('danger', 'Security check failed. Please try again.');
        redirect('employer/interviews.php');
    }

    $interviewId = filter_input(INPUT_POST, 'interview_id', FILTER_VALIDATE_INT);
    $scheduledRaw = trim((string) ($_POST['scheduled_at'] ?? ''));
    $status = (string) ($_POST['status'] ?? 'scheduled');
    $notes = trim((string) ($_POST['notes'] ?? ''));

    if (!in_array($status, ['scheduled', 'completed', 'cancelled'], true)) {
        $status = 'scheduled';
    }

    $scheduledAt = null;
    if ($scheduledRaw !== '') {
        $ts = strtotime($scheduledRaw);
        if ($ts !== false) {
            $scheduledAt = date('Y-m-d H:i:s', $ts);
        }
    }

    if ($interviewId && $interviewId > 0) {
        $stmtCheck = $pdo->prepare(
            'SELECT iv.id, j.title AS job_title, jsp.user_id AS js_user_id
             FROM interviews iv
             JOIN jobs j ON j.id = iv.job_id
             JOIN job_seeker_profiles jsp ON jsp.id = iv.job_seeker_id
             WHERE iv.id = ? AND iv.employer_id = ?
             LIMIT 1'
        );
        $stmtCheck->execute([$interviewId, $employerId]);
        $ivRow = $stmtCheck->fetch();

        if ($ivRow) {
            $stmtUpd = $pdo->prepare(
                'UPDATE interviews SET scheduled_at = ?, status = ?, notes = ? WHERE id = ? AND employer_id = ?'
            );
            $stmtUpd->execute([$scheduledAt, $status, $notes ?: null, $interviewId, $employerId]);

            $whenText = $scheduledAt ? date('M j, Y \a\t g:i A', strtotime($scheduledAt)) : 'TBD';
            create_notification(
                $pdo,
                (int) $ivRow['js_user_id'],
                'job_seeker',
                'interview_scheduled',
                'Interview Details Updated',
                "{$employer['company_name']} updated your interview for {$ivRow['job_title']} ({$whenText} • Status: {$status}).",
                $interviewId
            );

            set_flash('success', 'Interview details updated and candidate notified.');
        }
    }
    redirect('employer/interviews.php');
}

// Fetch all interviews for this employer
$stmtIv = $pdo->prepare(
    'SELECT iv.*, m.match_source,
            j.title AS job_title, j.employment_type, j.workplace_type, j.expected_salary,
            jsp.id AS seeker_id, jsp.full_name, jsp.age, jsp.qualification,
            jsp.work_experience_years, jsp.profile_picture, jsp.cv_path
     FROM interviews iv
     JOIN matches m ON m.id = iv.match_id
     JOIN jobs j ON j.id = iv.job_id
     JOIN job_seeker_profiles jsp ON jsp.id = iv.job_seeker_id
     WHERE iv.employer_id = ?
     ORDER BY FIELD(iv.status, "scheduled", "completed", "cancelled"), iv.created_at DESC'
);
$stmtIv->execute([$employerId]);
$interviews = $stmtIv->fetchAll();

render_dashboard_start('employer', 'interviews', 'Interviews');
?>
<style>
    .hs-iv-avatar {
        width: 60px;
        height: 60px;
        border-radius: 50%;
        object-fit: cover;
        border: 2px solid var(--hs-border);
        background: #F1F5F9;
        flex-shrink: 0;
    }
</style>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h5 class="fw-bold mb-0" style="color: var(--hs-navy);">Scheduled Interviews (<?= count($interviews) ?>)</h5>
        <p class="text-muted small mb-0">Every match or accepted invitation shares one dedicated Jitsi Meet room.</p>
    </div>
    <a href="<?= BASE_URL ?>/employer/search.php?tab=people" class="btn btn-sm btn-hs-outline">
        <i class="fa-solid fa-user-plus me-1"></i> Find More Candidates
    </a>
</div>

<?php if (empty($interviews)): ?>
    <div class="hs-empty-state">
        <div class="hs-empty-icon"><i class="fa-solid fa-video"></i></div>
        <h5 class="fw-bold" style="color: var(--hs-navy);">No interviews scheduled yet</h5>
        <p class="text-muted small mb-4 mx-auto" style="max-width: 440px;">
            Once you match with a candidate or a candidate accepts your job invitation, their interview card and shared Jitsi Meet link will appear here automatically.
        </p>
        <div class="d-flex justify-content-center gap-2 flex-wrap">
            <a href="<?= BASE_URL ?>/employer/dashboard.php" class="btn btn-hs-primary">Swipe Candidates</a>
            <a href="<?= BASE_URL ?>/employer/search.php?tab=applied" class="btn btn-hs-outline">Review Applicants</a>
        </div>
    </div>
<?php else: ?>
    <div class="row g-3">
        <?php foreach ($interviews as $iv): ?>
            <?php
            $picUrl = !empty($iv['profile_picture']) ? BASE_URL . '/' . $iv['profile_picture'] : '';
            $statusBadge = match ($iv['status']) {
                'completed' => 'bg-success-subtle text-success',
                'cancelled' => 'bg-danger-subtle text-danger',
                default     => 'bg-primary-subtle text-primary',
            };
            $scheduledInputVal = !empty($iv['scheduled_at']) ? date('Y-m-d\TH:i', strtotime((string) $iv['scheduled_at'])) : '';
            ?>
            <div class="col-lg-6">
                <div class="hs-card p-4 h-100 d-flex flex-column justify-content-between">
                    <div>
                        <div class="d-flex justify-content-between align-items-start gap-3 mb-3">
                            <div class="d-flex align-items-center gap-3 min-w-0">
                                <?php if ($picUrl): ?>
                                    <img src="<?= e($picUrl) ?>" alt="<?= e($iv['full_name']) ?>" class="hs-iv-avatar">
                                <?php else: ?>
                                    <div class="hs-iv-avatar d-flex align-items-center justify-content-center fw-bold fs-5" style="color: var(--hs-navy);">
                                        <?= e(strtoupper(substr($iv['full_name'], 0, 2))) ?>
                                    </div>
                                <?php endif; ?>
                                <div class="min-w-0">
                                    <h6 class="fw-bold mb-0 text-truncate" style="color: var(--hs-navy);">
                                        <?= e($iv['full_name']) ?>, <?= (int) $iv['age'] ?>
                                    </h6>
                                    <div class="small text-muted text-truncate"><?= e($iv['qualification']) ?></div>
                                    <div class="small fw-semibold mt-1" style="color: var(--hs-orange);">
                                        <i class="fa-solid fa-briefcase me-1"></i><?= e($iv['job_title']) ?>
                                    </div>
                                </div>
                            </div>
                            <span class="badge <?= $statusBadge ?> rounded-pill text-capitalize px-3 py-2">
                                <?= e($iv['status']) ?>
                            </span>
                        </div>

                        <div class="p-3 rounded-3 bg-light border small mb-3">
                            <div class="d-flex justify-content-between mb-1">
                                <span class="text-muted"><i class="fa-regular fa-calendar me-1"></i> Schedule:</span>
                                <strong class="text-dark">
                                    <?= !empty($iv['scheduled_at']) ? e(date('M j, Y • g:i A', strtotime((string) $iv['scheduled_at']))) : 'Instant / Flexible Time' ?>
                                </strong>
                            </div>
                            <div class="d-flex justify-content-between mb-1">
                                <span class="text-muted"><i class="fa-solid fa-handshake me-1"></i> Source:</span>
                                <span class="text-dark"><?= $iv['match_source'] === 'invitation_accepted' ? 'Invitation Accepted' : 'Mutual Match' ?></span>
                            </div>
                            <div class="d-flex justify-content-between">
                                <span class="text-muted"><i class="fa-solid fa-link me-1"></i> Room ID:</span>
                                <span class="text-dark font-monospace"><?= e(basename((string) $iv['meeting_url'])) ?></span>
                            </div>
                            <?php if (!empty($iv['notes'])): ?>
                                <div class="mt-2 pt-2 border-top text-muted">
                                    <strong>Notes:</strong> <?= e($iv['notes']) ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="pt-3 border-top d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div class="d-flex gap-2">
                            <?php if (!empty($iv['cv_path'])): ?>
                                <a href="<?= BASE_URL ?>/includes/download_cv.php?seeker_id=<?= (int) $iv['seeker_id'] ?>" class="btn btn-sm btn-outline-secondary rounded-3">
                                    <i class="fa-solid fa-file-arrow-down me-1"></i> CV
                                </a>
                            <?php endif; ?>
                            <button type="button"
                                    class="btn btn-sm btn-outline-primary rounded-3 btn-edit-schedule"
                                    data-id="<?= (int) $iv['id'] ?>"
                                    data-scheduled="<?= e($scheduledInputVal) ?>"
                                    data-status="<?= e($iv['status']) ?>"
                                    data-notes="<?= e((string) ($iv['notes'] ?? '')) ?>"
                                    data-bs-toggle="modal"
                                    data-bs-target="#scheduleModal">
                                <i class="fa-regular fa-clock me-1"></i> Schedule
                            </button>
                        </div>

                        <?php if ($iv['status'] !== 'cancelled'): ?>
                            <a href="<?= e($iv['meeting_url']) ?>" target="_blank" rel="noopener" class="btn btn-sm btn-hs-primary px-3">
                                <i class="fa-solid fa-video me-1"></i> Join Meeting
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<!-- Schedule / Notes Modal -->
<div class="modal fade" id="scheduleModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <form method="POST" action="">
                <?= csrf_field() ?>
                <input type="hidden" name="form_action" value="update_interview">
                <input type="hidden" name="interview_id" id="schInterviewId" value="">
                <div class="modal-header border-bottom">
                    <h5 class="modal-title fw-bold" style="color: var(--hs-navy);">Update Interview Schedule</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body d-grid gap-3">
                    <div>
                        <label class="form-label small fw-medium">Date &amp; Time</label>
                        <input type="datetime-local" name="scheduled_at" id="schDateTime" class="form-control">
                    </div>
                    <div>
                        <label class="form-label small fw-medium">Interview Status</label>
                        <select name="status" id="schStatus" class="form-select">
                            <option value="scheduled">Scheduled</option>
                            <option value="completed">Completed</option>
                            <option value="cancelled">Cancelled</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label small fw-medium">Interview Instructions / Notes (Optional)</label>
                        <textarea name="notes" id="schNotes" rows="3" class="form-control" placeholder="e.g., Please keep your portfolio ready for a 20-minute technical walkthrough."></textarea>
                    </div>
                </div>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-outline-secondary rounded-3" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-hs-primary">Save &amp; Notify Candidate</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.btn-edit-schedule').forEach((btn) => {
        btn.addEventListener('click', () => {
            document.getElementById('schInterviewId').value = btn.dataset.id;
            document.getElementById('schDateTime').value = btn.dataset.scheduled;
            document.getElementById('schStatus').value = btn.dataset.status;
            document.getElementById('schNotes').value = btn.dataset.notes;
        });
    });
});
</script>

<?php render_dashboard_end('employer', 'interviews'); ?>