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

// Fetch active jobs excluding rejected, already applied/interested, deleted, or own-company jobs
$sql = "SELECT j.*, ep.company_name, ep.company_logo, ind.name AS industry_name
        FROM jobs j
        JOIN employer_profiles ep ON ep.id = j.employer_id
        LEFT JOIN industries ind ON ind.id = ep.industry_id
        WHERE j.is_deleted = 0
          AND ep.user_id != :uid
          AND j.id NOT IN (SELECT job_id FROM rejected_jobs WHERE job_seeker_id = :js1)
          AND j.id NOT IN (SELECT job_id FROM applications WHERE job_seeker_id = :js2)
          AND j.id NOT IN (SELECT job_id FROM interests WHERE job_seeker_id = :js3 AND initiated_by = 'job_seeker')
        ORDER BY j.created_at DESC
        LIMIT 30";

$stmtJobs = $pdo->prepare($sql);
$stmtJobs->execute([
    ':uid' => $userId,
    ':js1' => $seekerId,
    ':js2' => $seekerId,
    ':js3' => $seekerId,
]);
$jobs = $stmtJobs->fetchAll();

render_dashboard_start('job_seeker', 'home', 'Discover Jobs');
?>

<div class="hs-swipe-stage">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h5 class="fw-bold mb-0" style="color: var(--hs-navy);">Job Matches For You</h5>
            <span class="text-muted small">Drag right to apply, drag left to pass</span>
        </div>
        <span class="badge bg-white border text-dark rounded-pill px-3 py-2" id="jsDeckCounter">
            <?= count($jobs) ?> remaining
        </span>
    </div>

    <div id="hsToastArea"></div>

    <!-- Card Deck -->
    <div class="hs-card-deck <?= empty($jobs) ? 'd-none' : '' ?>" id="jobSwipeDeck">
        <?php foreach ($jobs as $job): ?>
            <?php
            $logoUrl = !empty($job['company_logo'])
                ? BASE_URL . '/' . $job['company_logo']
                : '';
            $jobPayload = json_encode([
                'title'          => $job['title'],
                'company_name'   => $job['company_name'],
                'industry'       => $job['industry_name'] ?: 'General',
                'employment_type'=> $job['employment_type'],
                'job_type'       => $job['job_type'],
                'workplace_type' => $job['workplace_type'],
                'experience'     => $job['required_experience'],
                'salary'         => $job['expected_salary'],
                'location'       => $job['location_address'],
                'description'    => $job['description'],
                'lat'            => $job['latitude'],
                'lng'            => $job['longitude'],
            ], JSON_HEX_APOS | JSON_HEX_QUOT);
            ?>
            <div class="hs-swipe-card" data-id="<?= (int) $job['id'] ?>" data-details='<?= $jobPayload ?>'>
                <div class="hs-stamp hs-stamp-accept">INTERESTED</div>
                <div class="hs-stamp hs-stamp-reject">PASS</div>

                <div>
                    <div class="d-flex align-items-center gap-3 mb-4">
                        <?php if ($logoUrl): ?>
                            <img src="<?= e($logoUrl) ?>" alt="<?= e($job['company_name']) ?>" class="hs-avatar-lg">
                        <?php else: ?>
                            <div class="hs-avatar-lg d-flex align-items-center justify-content-center fw-bold fs-4" style="color: var(--hs-navy);">
                                <?= e(strtoupper(substr($job['company_name'], 0, 2))) ?>
                            </div>
                        <?php endif; ?>
                        <div class="min-w-0">
                            <span class="badge bg-primary-subtle text-primary rounded-pill mb-1">
                                <?= e($job['workplace_type']) ?>
                            </span>
                            <h5 class="fw-bold mb-0 text-truncate" style="color: var(--hs-navy);"><?= e($job['title']) ?></h5>
                            <div class="text-muted small fw-medium text-truncate"><?= e($job['company_name']) ?></div>
                        </div>
                    </div>

                    <div class="d-flex flex-wrap gap-2 mb-4">
                        <span class="hs-meta-chip">
                            <i class="fa-solid fa-clock text-primary"></i> <?= e($job['employment_type']) ?>
                        </span>
                        <span class="hs-meta-chip">
                            <i class="fa-solid fa-briefcase text-warning"></i> <?= e($job['required_experience']) ?>
                        </span>
                        <span class="hs-meta-chip">
                            <i class="fa-solid fa-money-bill-wave text-success"></i> <?= e($job['expected_salary']) ?>
                        </span>
                    </div>

                    <div class="p-3 rounded-3 bg-light border mb-3">
                        <div class="small text-muted mb-1"><i class="fa-solid fa-location-dot text-danger me-1"></i> Location</div>
                        <div class="small fw-semibold text-dark"><?= e($job['location_address']) ?></div>
                    </div>

                    <p class="small text-muted mb-0" style="display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden;">
                        <?= e($job['description']) ?>
                    </p>
                </div>

                <div class="pt-3 border-top d-flex justify-content-between align-items-center">
                    <span class="small text-muted"><?= e($job['industry_name'] ?: 'Verified Employer') ?></span>
                    <button type="button" class="btn btn-sm btn-link text-decoration-none fw-semibold p-0 inspect-job-btn" style="color: var(--hs-orange);">
                        View Full Details <i class="fa-solid fa-arrow-up-right-from-square ms-1"></i>
                    </button>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- Action Buttons -->
    <div class="hs-swipe-controls <?= empty($jobs) ? 'd-none' : '' ?>" id="jobSwipeControls">
        <button type="button" class="hs-circle-action hs-btn-reject" id="jsRejectBtn" title="Not Interested (Left Swipe)">
            <i class="fa-solid fa-xmark"></i>
        </button>
        <button type="button" class="hs-circle-action hs-btn-info" id="jsInfoBtn" title="Job Details">
            <i class="fa-solid fa-circle-info"></i>
        </button>
        <button type="button" class="hs-circle-action hs-btn-accept" id="jsAcceptBtn" title="Interested / Apply (Right Swipe)">
            <i class="fa-solid fa-check"></i>
        </button>
    </div>

    <!-- Attractive Empty State -->
    <div class="hs-empty-state <?= empty($jobs) ? '' : 'd-none' ?>" id="jsEmptyState">
        <div class="hs-empty-icon"><i class="fa-solid fa-compass"></i></div>
        <h5 class="fw-bold" style="color: var(--hs-navy);">You're all caught up!</h5>
        <p class="text-muted small mb-4">
            There are no more new job cards right now. Check your pending invitations or browse all open jobs in the Apply tab.
        </p>
        <a href="<?= BASE_URL ?>/jobseeker/apply.php" class="btn btn-hs-primary">
            <i class="fa-solid fa-briefcase me-1"></i> Open Apply Hub
        </a>
    </div>
</div>

<!-- Job Details Modal -->
<div class="modal fade" id="jobDetailsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-bottom">
                <div>
                    <h5 class="modal-title fw-bold mb-0" id="jdTitle" style="color: var(--hs-navy);"></h5>
                    <div class="small text-muted" id="jdCompany"></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="d-flex flex-wrap gap-2 mb-3" id="jdBadges"></div>
                <h6 class="fw-bold small text-uppercase text-muted">Job Description</h6>
                <p class="small text-dark mb-4" id="jdDesc" style="white-space: pre-line;"></p>
                <div class="p-3 rounded-3 bg-light border d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <div class="small">
                        <strong><i class="fa-solid fa-location-dot text-danger me-1"></i> Location:</strong>
                        <span id="jdLocation"></span>
                    </div>
                    <a href="#" target="_blank" rel="noopener" id="jdMapLink" class="btn btn-sm btn-outline-primary rounded-3">
                        <i class="fa-solid fa-map me-1"></i> Open on Map
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Match Celebration Modal -->
<div class="modal fade" id="matchModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow text-center p-4">
            <div class="hs-empty-icon mx-auto mb-3" style="background:#FFF7F2;color:var(--hs-orange);">
                <i class="fa-solid fa-handshake"></i>
            </div>
            <h4 class="fw-bold mb-2" style="color: var(--hs-navy);">It's a Career Match!</h4>
            <p class="text-muted small mb-4" id="matchModalText"></p>
            <div class="d-grid gap-2">
                <a href="#" target="_blank" rel="noopener" id="matchJitsiLink" class="btn btn-hs-primary">
                    <i class="fa-solid fa-video me-1"></i> Join Jitsi Interview Room
                </a>
                <a href="<?= BASE_URL ?>/jobseeker/interviews.php" class="btn btn-hs-outline">View All Interviews</a>
            </div>
        </div>
    </div>
</div>

<script src="<?= BASE_URL ?>/assets/js/swipe-engine.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const detailsModal = new bootstrap.Modal(document.getElementById('jobDetailsModal'));
    const matchModal = new bootstrap.Modal(document.getElementById('matchModal'));

    function openJobDetails(card) {
        const d = JSON.parse(card.dataset.details);
        document.getElementById('jdTitle').textContent = d.title;
        document.getElementById('jdCompany').textContent = `${d.company_name} • ${d.industry}`;
        document.getElementById('jdDesc').textContent = d.description;
        document.getElementById('jdLocation').textContent = d.location;
        document.getElementById('jdMapLink').href = `https://www.openstreetmap.org/?mlat=${d.lat}&mlon=${d.lng}#map=15/${d.lat}/${d.lng}`;

        document.getElementById('jdBadges').innerHTML = `
            <span class="hs-meta-chip">${d.employment_type}</span>
            <span class="hs-meta-chip">${d.job_type}</span>
            <span class="hs-meta-chip">${d.workplace_type}</span>
            <span class="hs-meta-chip">Exp: ${d.experience}</span>
            <span class="hs-meta-chip">Salary: ${d.salary}</span>
        `;
        detailsModal.show();
    }

    document.getElementById('jobSwipeDeck').addEventListener('click', (e) => {
        const btn = e.target.closest('.inspect-job-btn');
        if (btn) {
            openJobDetails(btn.closest('.hs-swipe-card'));
        }
    });

    initHireSwipeDeck({
        deckId: 'jobSwipeDeck',
        acceptBtnId: 'jsAcceptBtn',
        rejectBtnId: 'jsRejectBtn',
        infoBtnId: 'jsInfoBtn',
        controlsId: 'jobSwipeControls',
        emptyStateId: 'jsEmptyState',
        counterBadgeId: 'jsDeckCounter',
        endpoint: '<?= BASE_URL ?>/jobseeker/swipe_action.php',
        csrfToken: '<?= e(csrf_token()) ?>',
        onInspect: openJobDetails,
        onMatch: function (data) {
            document.getElementById('matchModalText').textContent =
                `You and ${data.partner_name} both expressed interest in "${data.job_title}". Your shared Jitsi Meet interview link is ready!`;
            document.getElementById('matchJitsiLink').href = data.meeting_url;
            matchModal.show();
        }
    });
});
</script>

<?php render_dashboard_end('job_seeker', 'home'); ?>