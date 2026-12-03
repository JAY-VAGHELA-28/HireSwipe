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

$allowedTabs = ['invited', 'applied', 'more'];
$activeSubTab = (string) ($_GET['tab'] ?? 'invited');
if (!in_array($activeSubTab, $allowedTabs, true)) {
    $activeSubTab = 'invited';
}

// 1. INVITED JOBS
$stmtInvited = $pdo->prepare(
    "SELECT inv.id AS invitation_id, inv.status AS invitation_status, inv.created_at AS invited_at,
            j.id AS job_id, j.title, j.employment_type, j.job_type, j.workplace_type,
            j.required_experience, j.expected_salary, j.location_address, j.description, j.is_deleted,
            ep.company_name, ep.company_logo, ind.name AS industry_name,
            iv.meeting_url
     FROM invitations inv
     JOIN jobs j ON j.id = inv.job_id
     JOIN employer_profiles ep ON ep.id = inv.employer_id
     LEFT JOIN industries ind ON ind.id = ep.industry_id
     LEFT JOIN interviews iv ON iv.job_id = inv.job_id AND iv.job_seeker_id = inv.job_seeker_id AND iv.employer_id = inv.employer_id
     WHERE inv.job_seeker_id = ?
     ORDER BY FIELD(inv.status, 'pending', 'accepted', 'declined'), inv.created_at DESC"
);
$stmtInvited->execute([$seekerId]);
$invitations = $stmtInvited->fetchAll();

$pendingInviteCount = count(array_filter($invitations, fn($row) => $row['invitation_status'] === 'pending'));

// 2. APPLIED JOBS
$stmtApplied = $pdo->prepare(
    "SELECT a.id AS application_id, a.status AS app_status, a.created_at AS applied_at,
            j.id AS job_id, j.title, j.employment_type, j.workplace_type, j.expected_salary,
            j.required_experience, j.location_address, j.description, j.is_deleted,
            ep.company_name, ep.company_logo, ind.name AS industry_name,
            iv.meeting_url
     FROM applications a
     JOIN jobs j ON j.id = a.job_id
     JOIN employer_profiles ep ON ep.id = j.employer_id
     LEFT JOIN industries ind ON ind.id = ep.industry_id
     LEFT JOIN interviews iv ON iv.job_id = a.job_id AND iv.job_seeker_id = a.job_seeker_id
     WHERE a.job_seeker_id = ?
     ORDER BY a.created_at DESC"
);
$stmtApplied->execute([$seekerId]);
$appliedJobs = $stmtApplied->fetchAll();

// 3. MORE JOBS FOR YOU (Keyword search + 10 per page pagination, no duplicates with Applied/Invited/Rejected)
$searchKeyword = trim((string) ($_GET['q'] ?? ''));
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 10;
$offset = ($page - 1) * $perPage;

$whereParts = [
    'j.is_deleted = 0',
    'ep.user_id != :uid',
    'j.id NOT IN (SELECT job_id FROM applications WHERE job_seeker_id = :js_app)',
    'j.id NOT IN (SELECT job_id FROM rejected_jobs WHERE job_seeker_id = :js_rej)',
    'j.id NOT IN (SELECT job_id FROM invitations WHERE job_seeker_id = :js_inv)',
];

$params = [
    ':uid'    => $userId,
    ':js_app' => $seekerId,
    ':js_rej' => $seekerId,
    ':js_inv' => $seekerId,
];

if ($searchKeyword !== '') {
    $like = '%' . $searchKeyword . '%';
    $whereParts[] = '(j.title LIKE :q1 OR ep.company_name LIKE :q2 OR j.location_address LIKE :q3 OR j.description LIKE :q4 OR ind.name LIKE :q5)';
    $params[':q1'] = $like;
    $params[':q2'] = $like;
    $params[':q3'] = $like;
    $params[':q4'] = $like;
    $params[':q5'] = $like;
}

$whereSql = implode(' AND ', $whereParts);

$stmtCount = $pdo->prepare(
    "SELECT COUNT(*)
     FROM jobs j
     JOIN employer_profiles ep ON ep.id = j.employer_id
     LEFT JOIN industries ind ON ind.id = ep.industry_id
     WHERE {$whereSql}"
);
$stmtCount->execute($params);
$totalMoreJobs = (int) $stmtCount->fetchColumn();
$totalPages = max(1, (int) ceil($totalMoreJobs / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
    $offset = ($page - 1) * $perPage;
}

$stmtMore = $pdo->prepare(
    "SELECT j.*, ep.company_name, ep.company_logo, ind.name AS industry_name
     FROM jobs j
     JOIN employer_profiles ep ON ep.id = j.employer_id
     LEFT JOIN industries ind ON ind.id = ep.industry_id
     WHERE {$whereSql}
     ORDER BY j.created_at DESC
     LIMIT :limit OFFSET :offset"
);
foreach ($params as $key => $val) {
    $stmtMore->bindValue($key, $val);
}
$stmtMore->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmtMore->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmtMore->execute();
$moreJobs = $stmtMore->fetchAll();

render_dashboard_start('job_seeker', 'apply', 'Apply Hub');
?>
<style>
    .hs-tab-pills {
        display: flex;
        flex-wrap: wrap;
        gap: 0.5rem;
        background: #fff;
        padding: 0.45rem;
        border-radius: 14px;
        border: 1px solid var(--hs-border);
    }
    .hs-tab-pill {
        flex: 1 1 auto;
        text-align: center;
        padding: 0.65rem 1rem;
        border-radius: 10px;
        text-decoration: none;
        color: var(--hs-muted);
        font-weight: 600;
        font-size: 0.9rem;
        transition: all 0.2s ease;
    }
    .hs-tab-pill:hover {
        color: var(--hs-navy);
        background: #F8FAFC;
    }
    .hs-tab-pill.active {
        background: var(--hs-navy);
        color: #fff;
    }
    .hs-logo-sm {
        width: 52px;
        height: 52px;
        border-radius: 12px;
        object-fit: cover;
        border: 1px solid var(--hs-border);
        background: #F1F5F9;
        flex-shrink: 0;
    }
</style>

<div id="applyToastArea"></div>

<!-- 3-Category Navigation Tabs -->
<div class="hs-tab-pills mb-4">
    <a href="?tab=invited" class="hs-tab-pill <?= $activeSubTab === 'invited' ? 'active' : '' ?>">
        <i class="fa-solid fa-envelope-open-text me-1"></i> Invited
        <span class="badge rounded-pill ms-1 <?= $activeSubTab === 'invited' ? 'bg-warning text-dark' : 'bg-light text-dark border' ?>">
            <?= $pendingInviteCount ?>
        </span>
    </a>
    <a href="?tab=applied" class="hs-tab-pill <?= $activeSubTab === 'applied' ? 'active' : '' ?>">
        <i class="fa-solid fa-paper-plane me-1"></i> Applied
        <span class="badge rounded-pill ms-1 <?= $activeSubTab === 'applied' ? 'bg-warning text-dark' : 'bg-light text-dark border' ?>">
            <?= count($appliedJobs) ?>
        </span>
    </a>
    <a href="?tab=more" class="hs-tab-pill <?= $activeSubTab === 'more' ? 'active' : '' ?>">
        <i class="fa-solid fa-compass me-1"></i> More Jobs For You
        <span class="badge rounded-pill ms-1 <?= $activeSubTab === 'more' ? 'bg-warning text-dark' : 'bg-light text-dark border' ?>">
            <?= $totalMoreJobs ?>
        </span>
    </a>
</div>

<?php if ($activeSubTab === 'invited'): ?>
    <!-- ================= TAB 1: INVITED ================= -->
    <?php if (empty($invitations)): ?>
        <div class="hs-empty-state">
            <div class="hs-empty-icon"><i class="fa-regular fa-envelope-open"></i></div>
            <h5 class="fw-bold" style="color: var(--hs-navy);">No invitations yet</h5>
            <p class="text-muted small mb-4">When employers invite you directly to interview for an opening, it will appear right here.</p>
            <a href="?tab=more" class="btn btn-hs-primary">Browse Available Jobs</a>
        </div>
    <?php else: ?>
        <div class="row g-3">
            <?php foreach ($invitations as $inv): ?>
                <?php
                $logoUrl = !empty($inv['company_logo']) ? BASE_URL . '/' . $inv['company_logo'] : '';
                $status = $inv['invitation_status'];
                $badgeClass = match ($status) {
                    'accepted' => 'bg-success-subtle text-success',
                    'declined' => 'bg-danger-subtle text-danger',
                    default    => 'bg-warning-subtle text-warning-emphasis',
                };
                ?>
                <div class="col-lg-6 invitation-card-col" data-invitation-id="<?= (int) $inv['invitation_id'] ?>">
                    <div class="hs-card p-4 h-100 d-flex flex-column justify-content-between">
                        <div>
                            <div class="d-flex justify-content-between align-items-start gap-3 mb-3">
                                <div class="d-flex align-items-center gap-3 min-w-0">
                                    <?php if ($logoUrl): ?>
                                        <img src="<?= e($logoUrl) ?>" alt="<?= e($inv['company_name']) ?>" class="hs-logo-sm">
                                    <?php else: ?>
                                        <div class="hs-logo-sm d-flex align-items-center justify-content-center fw-bold" style="color: var(--hs-navy);">
                                            <?= e(strtoupper(substr($inv['company_name'], 0, 2))) ?>
                                        </div>
                                    <?php endif; ?>
                                    <div class="min-w-0">
                                        <h6 class="fw-bold mb-0 text-truncate" style="color: var(--hs-navy);"><?= e($inv['title']) ?></h6>
                                        <div class="small text-muted text-truncate"><?= e($inv['company_name']) ?></div>
                                    </div>
                                </div>
                                <span class="badge <?= $badgeClass ?> rounded-pill text-capitalize px-3 py-2 invitation-status-badge">
                                    <?= e($status) ?>
                                </span>
                            </div>

                            <div class="d-flex flex-wrap gap-2 mb-3">
                                <span class="hs-meta-chip"><i class="fa-solid fa-building text-primary"></i> <?= e($inv['workplace_type']) ?></span>
                                <span class="hs-meta-chip"><i class="fa-solid fa-clock text-secondary"></i> <?= e($inv['employment_type']) ?></span>
                                <span class="hs-meta-chip"><i class="fa-solid fa-money-bill-wave text-success"></i> <?= e($inv['expected_salary']) ?></span>
                            </div>

                            <p class="small text-muted mb-2">
                                <i class="fa-solid fa-location-dot text-danger me-1"></i> <?= e($inv['location_address']) ?>
                            </p>
                            <p class="small text-muted mb-3">
                                <?= e(mb_strimwidth((string) $inv['description'], 0, 140, '...')) ?>
                            </p>
                        </div>

                        <div class="pt-3 border-top d-flex flex-wrap justify-content-between align-items-center gap-2 invitation-action-bar">
                            <span class="small text-muted">
                                Invited <?= date('M j, Y', strtotime((string) $inv['invited_at'])) ?>
                            </span>

                            <?php if ($status === 'pending' && (int) $inv['is_deleted'] === 0): ?>
                                <div class="d-flex gap-2">
                                    <button type="button"
                                            class="btn btn-sm btn-outline-danger rounded-3 px-3 btn-inv-respond"
                                            data-action="decline_invitation"
                                            data-id="<?= (int) $inv['invitation_id'] ?>">
                                        <i class="fa-solid fa-xmark me-1"></i> Decline
                                    </button>
                                    <button type="button"
                                            class="btn btn-sm btn-hs-primary px-3 btn-inv-respond"
                                            data-action="accept_invitation"
                                            data-id="<?= (int) $inv['invitation_id'] ?>">
                                        <i class="fa-solid fa-check me-1"></i> Accept Invitation
                                    </button>
                                </div>
                            <?php elseif ($status === 'accepted' && !empty($inv['meeting_url'])): ?>
                                <a href="<?= e($inv['meeting_url']) ?>" target="_blank" rel="noopener" class="btn btn-sm btn-hs-navy">
                                    <i class="fa-solid fa-video me-1"></i> Join Interview
                                </a>
                            <?php elseif ((int) $inv['is_deleted'] === 1): ?>
                                <span class="badge bg-secondary-subtle text-secondary">Position Closed</span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

<?php elseif ($activeSubTab === 'applied'): ?>
    <!-- ================= TAB 2: APPLIED ================= -->
    <?php if (empty($appliedJobs)): ?>
        <div class="hs-empty-state">
            <div class="hs-empty-icon"><i class="fa-solid fa-paper-plane"></i></div>
            <h5 class="fw-bold" style="color: var(--hs-navy);">You haven't applied to any jobs yet</h5>
            <p class="text-muted small mb-4">Swipe right on the Home deck or browse open roles in More Jobs For You.</p>
            <a href="?tab=more" class="btn btn-hs-primary">Explore Open Jobs</a>
        </div>
    <?php else: ?>
        <div class="row g-3">
            <?php foreach ($appliedJobs as $app): ?>
                <?php
                $logoUrl = !empty($app['company_logo']) ? BASE_URL . '/' . $app['company_logo'] : '';
                $isMatched = ($app['app_status'] === 'matched' || !empty($app['meeting_url']));
                ?>
                <div class="col-lg-6">
                    <div class="hs-card p-4 h-100 d-flex flex-column justify-content-between">
                        <div>
                            <div class="d-flex justify-content-between align-items-start gap-3 mb-3">
                                <div class="d-flex align-items-center gap-3 min-w-0">
                                    <?php if ($logoUrl): ?>
                                        <img src="<?= e($logoUrl) ?>" alt="<?= e($app['company_name']) ?>" class="hs-logo-sm">
                                    <?php else: ?>
                                        <div class="hs-logo-sm d-flex align-items-center justify-content-center fw-bold" style="color: var(--hs-navy);">
                                            <?= e(strtoupper(substr($app['company_name'], 0, 2))) ?>
                                        </div>
                                    <?php endif; ?>
                                    <div class="min-w-0">
                                        <h6 class="fw-bold mb-0 text-truncate" style="color: var(--hs-navy);"><?= e($app['title']) ?></h6>
                                        <div class="small text-muted text-truncate"><?= e($app['company_name']) ?></div>
                                    </div>
                                </div>
                                <?php if ($isMatched): ?>
                                    <span class="badge bg-success-subtle text-success rounded-pill px-3 py-2">
                                        <i class="fa-solid fa-handshake me-1"></i> Matched
                                    </span>
                                <?php else: ?>
                                    <span class="badge bg-primary-subtle text-primary rounded-pill px-3 py-2">Applied</span>
                                <?php endif; ?>
                            </div>

                            <div class="d-flex flex-wrap gap-2 mb-3">
                                <span class="hs-meta-chip"><?= e($app['employment_type']) ?></span>
                                <span class="hs-meta-chip"><?= e($app['workplace_type']) ?></span>
                                <span class="hs-meta-chip"><?= e($app['expected_salary']) ?></span>
                            </div>

                            <div class="small text-muted">
                                <i class="fa-solid fa-location-dot text-danger me-1"></i> <?= e($app['location_address']) ?>
                            </div>
                        </div>

                        <div class="pt-3 mt-3 border-top d-flex justify-content-between align-items-center">
                            <span class="small text-muted">Applied <?= date('M j, Y', strtotime((string) $app['applied_at'])) ?></span>
                            <?php if (!empty($app['meeting_url'])): ?>
                                <a href="<?= e($app['meeting_url']) ?>" target="_blank" rel="noopener" class="btn btn-sm btn-hs-primary">
                                    <i class="fa-solid fa-video me-1"></i> Join Meeting
                                </a>
                            <?php elseif ((int) $app['is_deleted'] === 1): ?>
                                <span class="badge bg-secondary-subtle text-secondary">Closed by Employer</span>
                            <?php else: ?>
                                <span class="small text-muted"><i class="fa-regular fa-clock me-1"></i> Awaiting employer review</span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

<?php else: ?>
    <!-- ================= TAB 3: MORE JOBS FOR YOU ================= -->
    <div class="hs-card p-3 mb-4">
        <form method="GET" action="" class="row g-2 align-items-center">
            <input type="hidden" name="tab" value="more">
            <div class="col-md-9">
                <div class="input-group">
                    <span class="input-group-text bg-white border-end-0"><i class="fa-solid fa-magnifying-glass text-muted"></i></span>
                    <input type="text" name="q" class="form-control border-start-0"
                           value="<?= e($searchKeyword) ?>"
                           placeholder="Search by job title, company, industry, or location...">
                </div>
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-hs-navy w-100">Search</button>
                <?php if ($searchKeyword !== ''): ?>
                    <a href="?tab=more" class="btn btn-outline-secondary rounded-3" title="Clear Search"><i class="fa-solid fa-xmark"></i></a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <?php if (empty($moreJobs)): ?>
        <div class="hs-empty-state">
            <div class="hs-empty-icon"><i class="fa-solid fa-briefcase"></i></div>
            <h5 class="fw-bold" style="color: var(--hs-navy);">No matching jobs found</h5>
            <p class="text-muted small mb-3">
                <?= $searchKeyword !== '' ? 'Try broadening your keyword search or clearing the filter.' : 'You have already interacted with all currently available listings.' ?>
            </p>
            <?php if ($searchKeyword !== ''): ?>
                <a href="?tab=more" class="btn btn-hs-outline">Reset Search</a>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="row g-3">
            <?php foreach ($moreJobs as $job): ?>
                <?php
                $logoUrl = !empty($job['company_logo']) ? BASE_URL . '/' . $job['company_logo'] : '';
                $detailJson = json_encode([
                    'title'       => $job['title'],
                    'company'     => $job['company_name'],
                    'industry'    => $job['industry_name'] ?: 'General',
                    'type'        => $job['employment_type'] . ' • ' . $job['workplace_type'],
                    'experience'  => $job['required_experience'],
                    'salary'      => $job['expected_salary'],
                    'location'    => $job['location_address'],
                    'description' => $job['description'],
                ], JSON_HEX_APOS | JSON_HEX_QUOT);
                ?>
                <div class="col-lg-6 more-job-col" data-job-id="<?= (int) $job['id'] ?>">
                    <div class="hs-card p-4 h-100 d-flex flex-column justify-content-between">
                        <div>
                            <div class="d-flex align-items-center gap-3 mb-3">
                                <?php if ($logoUrl): ?>
                                    <img src="<?= e($logoUrl) ?>" alt="<?= e($job['company_name']) ?>" class="hs-logo-sm">
                                <?php else: ?>
                                    <div class="hs-logo-sm d-flex align-items-center justify-content-center fw-bold" style="color: var(--hs-navy);">
                                        <?= e(strtoupper(substr($job['company_name'], 0, 2))) ?>
                                    </div>
                                <?php endif; ?>
                                <div class="min-w-0">
                                    <h6 class="fw-bold mb-0 text-truncate" style="color: var(--hs-navy);"><?= e($job['title']) ?></h6>
                                    <div class="small text-muted text-truncate"><?= e($job['company_name']) ?> &bull; <?= e($job['industry_name'] ?: 'General') ?></div>
                                </div>
                            </div>

                            <div class="d-flex flex-wrap gap-2 mb-3">
                                <span class="hs-meta-chip"><?= e($job['workplace_type']) ?></span>
                                <span class="hs-meta-chip"><?= e($job['required_experience']) ?></span>
                                <span class="hs-meta-chip"><?= e($job['expected_salary']) ?></span>
                            </div>

                            <div class="small text-muted mb-2">
                                <i class="fa-solid fa-location-dot text-danger me-1"></i> <?= e($job['location_address']) ?>
                            </div>
                            <p class="small text-muted mb-0">
                                <?= e(mb_strimwidth((string) $job['description'], 0, 130, '...')) ?>
                            </p>
                        </div>

                        <div class="pt-3 mt-3 border-top d-flex justify-content-between align-items-center gap-2">
                            <button type="button" class="btn btn-sm btn-link text-decoration-none p-0 fw-semibold btn-view-job-detail"
                                    style="color: var(--hs-navy);" data-details='<?= $detailJson ?>'>
                                View Details
                            </button>
                            <button type="button" class="btn btn-sm btn-hs-primary px-3 btn-quick-apply" data-job-id="<?= (int) $job['id'] ?>">
                                <i class="fa-solid fa-paper-plane me-1"></i> Apply Now
                            </button>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- Pagination (10 records per page) -->
        <?php if ($totalPages > 1): ?>
            <nav class="mt-4 d-flex justify-content-center" aria-label="Jobs pagination">
                <ul class="pagination mb-0">
                    <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                        <a class="page-link" href="?tab=more&q=<?= urlencode($searchKeyword) ?>&page=<?= $page - 1 ?>">Previous</a>
                    </li>
                    <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                        <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                            <a class="page-link" href="?tab=more&q=<?= urlencode($searchKeyword) ?>&page=<?= $p ?>"><?= $p ?></a>
                        </li>
                    <?php endfor; ?>
                    <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">
                        <a class="page-link" href="?tab=more&q=<?= urlencode($searchKeyword) ?>&page=<?= $page + 1 ?>">Next</a>
                    </li>
                </ul>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
<?php endif; ?>

<!-- Job Details Modal -->
<div class="modal fade" id="applyJobDetailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title fw-bold mb-0" id="ajdTitle" style="color: var(--hs-navy);"></h5>
                    <div class="small text-muted" id="ajdCompany"></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="d-flex flex-wrap gap-2 mb-3" id="ajdMeta"></div>
                <p class="small text-dark mb-0" id="ajdDesc" style="white-space: pre-line;"></p>
            </div>
        </div>
    </div>
</div>

<!-- Match / Interview Ready Modal -->
<div class="modal fade" id="applyMatchModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow text-center p-4">
            <div class="hs-empty-icon mx-auto mb-3" style="background:#FFF7F2;color:var(--hs-orange);">
                <i class="fa-solid fa-video"></i>
            </div>
            <h4 class="fw-bold mb-2" style="color: var(--hs-navy);">Interview Scheduled!</h4>
            <p class="text-muted small mb-4" id="applyMatchText"></p>
            <div class="d-grid gap-2">
                <a href="#" target="_blank" rel="noopener" id="applyMatchJitsi" class="btn btn-hs-primary">
                    <i class="fa-solid fa-video me-1"></i> Join Jitsi Meeting
                </a>
                <a href="<?= BASE_URL ?>/jobseeker/interviews.php" class="btn btn-hs-outline">Go to Interviews Tab</a>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const csrfToken = '<?= e(csrf_token()) ?>';
    const endpoint = '<?= BASE_URL ?>/jobseeker/apply_action.php';
    const detailModal = new bootstrap.Modal(document.getElementById('applyJobDetailModal'));
    const matchModal = new bootstrap.Modal(document.getElementById('applyMatchModal'));

    function notify(msg, type = 'success') {
        const area = document.getElementById('applyToastArea');
        const el = document.createElement('div');
        el.className = `alert alert-${type} rounded-3 shadow-sm py-2 px-3 small mb-3`;
        el.textContent = msg;
        area.prepend(el);
        setTimeout(() => el.remove(), 3500);
    }

    function openMatchPopup(data) {
        document.getElementById('applyMatchText').textContent =
            `You are matched with ${data.partner_name} for "${data.job_title}". Both of you now share the same Jitsi Meet interview link.`;
        document.getElementById('applyMatchJitsi').href = data.meeting_url;
        matchModal.show();
    }

    // View Job Details Modal
    document.querySelectorAll('.btn-view-job-detail').forEach((btn) => {
        btn.addEventListener('click', () => {
            const d = JSON.parse(btn.dataset.details);
            document.getElementById('ajdTitle').textContent = d.title;
            document.getElementById('ajdCompany').textContent = `${d.company} • ${d.industry}`;
            document.getElementById('ajdDesc').textContent = d.description;
            document.getElementById('ajdMeta').innerHTML = `
                <span class="hs-meta-chip">${d.type}</span>
                <span class="hs-meta-chip">Exp: ${d.experience}</span>
                <span class="hs-meta-chip">${d.salary}</span>
                <span class="hs-meta-chip">${d.location}</span>
            `;
            detailModal.show();
        });
    });

    // Accept / Decline Invitation
    document.querySelectorAll('.btn-inv-respond').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const cardCol = btn.closest('.invitation-card-col');
            const buttons = cardCol.querySelectorAll('.btn-inv-respond');
            buttons.forEach((b) => (b.disabled = true));

            const body = new URLSearchParams({
                csrf_token: csrfToken,
                action: btn.dataset.action,
                invitation_id: btn.dataset.id
            });

            try {
                const res = await fetch(endpoint, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                    body: body.toString()
                });
                const data = await res.json();

                if (!res.ok || !data.success) {
                    notify(data.message || 'Unable to process invitation.', 'danger');
                    buttons.forEach((b) => (b.disabled = false));
                    return;
                }

                const badge = cardCol.querySelector('.invitation-status-badge');
                const actionBar = cardCol.querySelector('.invitation-action-bar');

                if (btn.dataset.action === 'accept_invitation') {
                    badge.className = 'badge bg-success-subtle text-success rounded-pill px-3 py-2 invitation-status-badge';
                    badge.textContent = 'Accepted';
                    actionBar.innerHTML = `<span class="small text-success fw-semibold">Accepted just now</span>
                        <a href="${data.meeting_url}" target="_blank" rel="noopener" class="btn btn-sm btn-hs-navy">
                            <i class="fa-solid fa-video me-1"></i> Join Interview
                        </a>`;
                    openMatchPopup(data);
                } else {
                    badge.className = 'badge bg-danger-subtle text-danger rounded-pill px-3 py-2 invitation-status-badge';
                    badge.textContent = 'Declined';
                    actionBar.innerHTML = `<span class="small text-muted">Declined</span>`;
                    notify(data.message, 'secondary');
                }
            } catch {
                notify('Network error. Please retry.', 'danger');
                buttons.forEach((b) => (b.disabled = false));
            }
        });
    });

    // Quick Apply in "More Jobs For You"
    document.querySelectorAll('.btn-quick-apply').forEach((btn) => {
        btn.addEventListener('click', async () => {
            btn.disabled = true;
            const origHtml = btn.innerHTML;
            btn.innerHTML = '<i class="fa-solid fa-spinner fa-spin me-1"></i> Applying...';

            const body = new URLSearchParams({
                csrf_token: csrfToken,
                action: 'apply_job',
                job_id: btn.dataset.jobId
            });

            try {
                const res = await fetch(endpoint, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                    body: body.toString()
                });
                const data = await res.json();

                if (!res.ok || !data.success) {
                    notify(data.message || 'Could not submit application.', 'danger');
                    btn.disabled = false;
                    btn.innerHTML = origHtml;
                    return;
                }

                const col = btn.closest('.more-job-col');
                col.remove();
                notify(data.message, 'success');

                if (data.matched && data.meeting_url) {
                    openMatchPopup(data);
                }
            } catch {
                notify('Network error while applying.', 'danger');
                btn.disabled = false;
                btn.innerHTML = origHtml;
            }
        });
    });
});
</script>

<?php render_dashboard_end('job_seeker', 'apply'); ?>