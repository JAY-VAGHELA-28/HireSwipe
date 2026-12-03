<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/dashboard_layout.php';

$user = require_role('job_seeker');
$userId = (int) $user['id'];
$pdo = getDB();

$stmtSeeker = $pdo->prepare('SELECT * FROM job_seeker_profiles WHERE user_id = ? AND is_completed = 1 LIMIT 1');
$stmtSeeker->execute([$userId]);
$seeker = $stmtSeeker->fetch();

if (!$seeker) {
    redirect('jobseeker/setup.php');
}

$seekerId = (int) $seeker['id'];

$stmtIv = $pdo->prepare(
    'SELECT iv.*, m.match_source,
            j.title AS job_title, j.employment_type, j.workplace_type, j.expected_salary, j.location_address,
            ep.company_name, ep.company_logo, ind.name AS industry_name
     FROM interviews iv
     JOIN matches m ON m.id = iv.match_id
     JOIN jobs j ON j.id = iv.job_id
     JOIN employer_profiles ep ON ep.id = iv.employer_id
     LEFT JOIN industries ind ON ind.id = ep.industry_id
     WHERE iv.job_seeker_id = ?
     ORDER BY FIELD(iv.status, "scheduled", "completed", "cancelled"), iv.created_at DESC'
);
$stmtIv->execute([$seekerId]);
$interviews = $stmtIv->fetchAll();

render_dashboard_start('job_seeker', 'interviews', 'My Interviews');
?>
<style>
    .hs-iv-logo {
        width: 60px;
        height: 60px;
        border-radius: 14px;
        object-fit: cover;
        border: 1px solid var(--hs-border);
        background: #F1F5F9;
        flex-shrink: 0;
    }
</style>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h5 class="fw-bold mb-0" style="color: var(--hs-navy);">Your Interviews (<?= count($interviews) ?>)</h5>
        <p class="text-muted small mb-0">Click Join Meeting to enter your shared Jitsi Meet room with the employer.</p>
    </div>
    <a href="<?= BASE_URL ?>/jobseeker/apply.php?tab=invited" class="btn btn-sm btn-hs-outline">
        <i class="fa-solid fa-envelope-open-text me-1"></i> Check Invitations
    </a>
</div>

<?php if (empty($interviews)): ?>
    <div class="hs-empty-state">
        <div class="hs-empty-icon"><i class="fa-solid fa-video"></i></div>
        <h5 class="fw-bold" style="color: var(--hs-navy);">No interviews yet</h5>
        <p class="text-muted small mb-4 mx-auto" style="max-width: 440px;">
            Keep swiping right on roles that fit your profile or accept pending employer invitations to unlock your video interviews.
        </p>
        <div class="d-flex justify-content-center gap-2 flex-wrap">
            <a href="<?= BASE_URL ?>/jobseeker/dashboard.php" class="btn btn-hs-primary">Discover Jobs</a>
            <a href="<?= BASE_URL ?>/jobseeker/apply.php" class="btn btn-hs-outline">Open Apply Hub</a>
        </div>
    </div>
<?php else: ?>
    <div class="row g-3">
        <?php foreach ($interviews as $iv): ?>
            <?php
            $logoUrl = !empty($iv['company_logo']) ? BASE_URL . '/' . $iv['company_logo'] : '';
            $statusBadge = match ($iv['status']) {
                'completed' => 'bg-success-subtle text-success',
                'cancelled' => 'bg-danger-subtle text-danger',
                default     => 'bg-primary-subtle text-primary',
            };
            ?>
            <div class="col-lg-6">
                <div class="hs-card p-4 h-100 d-flex flex-column justify-content-between">
                    <div>
                        <div class="d-flex justify-content-between align-items-start gap-3 mb-3">
                            <div class="d-flex align-items-center gap-3 min-w-0">
                                <?php if ($logoUrl): ?>
                                    <img src="<?= e($logoUrl) ?>" alt="<?= e($iv['company_name']) ?>" class="hs-iv-logo">
                                <?php else: ?>
                                    <div class="hs-iv-logo d-flex align-items-center justify-content-center fw-bold fs-5" style="color: var(--hs-navy);">
                                        <?= e(strtoupper(substr($iv['company_name'], 0, 2))) ?>
                                    </div>
                                <?php endif; ?>
                                <div class="min-w-0">
                                    <h6 class="fw-bold mb-0 text-truncate" style="color: var(--hs-navy);"><?= e($iv['company_name']) ?></h6>
                                    <div class="small fw-semibold" style="color: var(--hs-orange);"><?= e($iv['job_title']) ?></div>
                                    <div class="small text-muted text-truncate">
                                        <?= e($iv['workplace_type']) ?> &bull; <?= e($iv['expected_salary']) ?>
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
                                    <?= !empty($iv['scheduled_at']) ? e(date('M j, Y • g:i A', strtotime((string) $iv['scheduled_at']))) : 'Ready Anytime (Shared Link)' ?>
                                </strong>
                            </div>
                            <div class="d-flex justify-content-between mb-1">
                                <span class="text-muted"><i class="fa-solid fa-handshake me-1"></i> Match Type:</span>
                                <span class="text-dark"><?= $iv['match_source'] === 'invitation_accepted' ? 'Accepted Invitation' : 'Mutual Match' ?></span>
                            </div>
                            <div class="d-flex justify-content-between">
                                <span class="text-muted"><i class="fa-solid fa-link me-1"></i> Room ID:</span>
                                <span class="text-dark font-monospace"><?= e(basename((string) $iv['meeting_url'])) ?></span>
                            </div>
                            <?php if (!empty($iv['notes'])): ?>
                                <div class="mt-2 pt-2 border-top text-muted">
                                    <strong>Employer Notes:</strong> <?= e($iv['notes']) ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="pt-3 border-top d-flex justify-content-between align-items-center gap-2">
                        <span class="small text-muted">
                            Created <?= date('M j, Y', strtotime((string) $iv['created_at'])) ?>
                        </span>
                        <?php if ($iv['status'] !== 'cancelled'): ?>
                            <a href="<?= e($iv['meeting_url']) ?>" target="_blank" rel="noopener" class="btn btn-sm btn-hs-primary px-3">
                                <i class="fa-solid fa-video me-1"></i> Join Meeting
                            </a>
                        <?php else: ?>
                            <span class="small text-danger fw-medium">Cancelled by Employer</span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php render_dashboard_end('job_seeker', 'interviews'); ?>