<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/dashboard_layout.php';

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

$allowedTabs = ['people', 'jobs', 'invited', 'applied'];
$activeSubTab = (string) ($_GET['tab'] ?? 'people');
if (!in_array($activeSubTab, $allowedTabs, true)) {
    $activeSubTab = 'people';
}

// Reference data: Industries + Employer's Active Jobs (used in Invite modal & Job tab)
$industries = $pdo->query('SELECT id, name FROM industries ORDER BY name ASC')->fetchAll();

$stmtMyJobs = $pdo->prepare(
    'SELECT j.*,
            (SELECT COUNT(*) FROM applications a WHERE a.job_id = j.id) AS applicant_count,
            (SELECT COUNT(*) FROM matches m WHERE m.job_id = j.id) AS match_count
     FROM jobs j
     WHERE j.employer_id = ? AND j.is_deleted = 0
     ORDER BY j.created_at DESC'
);
$stmtMyJobs->execute([$employerId]);
$myJobs = $stmtMyJobs->fetchAll();

// Tab Counts
$stmtInvCount = $pdo->prepare('SELECT COUNT(*) FROM invitations WHERE employer_id = ?');
$stmtInvCount->execute([$employerId]);
$totalInvCount = (int) $stmtInvCount->fetchColumn();

$stmtAppCount = $pdo->prepare(
    'SELECT COUNT(*) FROM applications a JOIN jobs j ON j.id = a.job_id WHERE j.employer_id = ? AND j.is_deleted = 0'
);
$stmtAppCount->execute([$employerId]);
$totalAppCount = (int) $stmtAppCount->fetchColumn();

// ==========================================================
// TAB 1: PEOPLE (Candidate Search + Optional Filters + Pagination)
// ==========================================================
$searchName     = trim((string) ($_GET['name'] ?? ''));
$filterIndustry = filter_input(INPUT_GET, 'industry_id', FILTER_VALIDATE_INT) ?: 0;
$filterMinExp   = isset($_GET['min_exp']) && $_GET['min_exp'] !== '' ? max(0, (int) $_GET['min_exp']) : null;
$filterLocation = trim((string) ($_GET['location'] ?? ''));

$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 10;
$offset = ($page - 1) * $perPage;

$peopleWhere = ['jsp.is_completed = 1', 'jsp.user_id != :uid'];
$peopleParams = [':uid' => $userId];

if ($searchName !== '') {
    $peopleWhere[] = 'jsp.full_name LIKE :pname';
    $peopleParams[':pname'] = '%' . $searchName . '%';
}
if ($filterIndustry > 0) {
    $peopleWhere[] = 'EXISTS (SELECT 1 FROM job_seeker_industries jsi_f WHERE jsi_f.job_seeker_id = jsp.id AND jsi_f.industry_id = :ind_id)';
    $peopleParams[':ind_id'] = $filterIndustry;
}
if ($filterMinExp !== null) {
    $peopleWhere[] = 'jsp.work_experience_years >= :min_exp';
    $peopleParams[':min_exp'] = $filterMinExp;
}
if ($filterLocation !== '') {
    $peopleWhere[] = 'jsp.location_address LIKE :ploc';
    $peopleParams[':ploc'] = '%' . $filterLocation . '%';
}

$peopleWhereSql = implode(' AND ', $peopleWhere);

$stmtPeopleCount = $pdo->prepare("SELECT COUNT(*) FROM job_seeker_profiles jsp WHERE {$peopleWhereSql}");
$stmtPeopleCount->execute($peopleParams);
$totalPeople = (int) $stmtPeopleCount->fetchColumn();
$totalPeoplePages = max(1, (int) ceil($totalPeople / $perPage));
if ($page > $totalPeoplePages) {
    $page = $totalPeoplePages;
    $offset = ($page - 1) * $perPage;
}

$peopleList = [];
$ticketsBySeeker = [];
$invitedJobsBySeeker = [];

if ($activeSubTab === 'people') {
    $stmtPeople = $pdo->prepare(
        "SELECT jsp.*,
                GROUP_CONCAT(DISTINCT ind.name ORDER BY ind.name SEPARATOR ', ') AS industry_names
         FROM job_seeker_profiles jsp
         LEFT JOIN job_seeker_industries jsi ON jsi.job_seeker_id = jsp.id
         LEFT JOIN industries ind ON ind.id = jsi.industry_id
         WHERE {$peopleWhereSql}
         GROUP BY jsp.id
         ORDER BY jsp.created_at DESC
         LIMIT :limit OFFSET :offset"
    );
    foreach ($peopleParams as $k => $v) {
        $stmtPeople->bindValue($k, $v, is_int($v) ? PDO::PARAM_INT : PDO::PARAM_STR);
    }
    $stmtPeople->bindValue(':limit', $perPage, PDO::PARAM_INT);
    $stmtPeople->bindValue(':offset', $offset, PDO::PARAM_INT);
    $stmtPeople->execute();
    $peopleList = $stmtPeople->fetchAll();

    if (!empty($peopleList)) {
        $seekerIds = array_map(fn($r) => (int) $r['id'], $peopleList);
        $ph = implode(',', array_fill(0, count($seekerIds), '?'));

        $stmtT = $pdo->prepare("SELECT * FROM tickets WHERE job_seeker_id IN ({$ph}) ORDER BY id ASC");
        $stmtT->execute($seekerIds);
        foreach ($stmtT->fetchAll() as $t) {
            $ticketsBySeeker[(int) $t['job_seeker_id']][] = [
                'title' => $t['title'],
                'url'   => !empty($t['attachment_path']) ? BASE_URL . '/' . $t['attachment_path'] : null,
            ];
        }

        // Track already-invited job IDs per candidate so the Invite modal marks them clearly
        $stmtInvMap = $pdo->prepare(
            "SELECT job_seeker_id, job_id, status FROM invitations WHERE employer_id = ? AND job_seeker_id IN ({$ph})"
        );
        $stmtInvMap->execute(array_merge([$employerId], $seekerIds));
        foreach ($stmtInvMap->fetchAll() as $im) {
            $invitedJobsBySeeker[(int) $im['job_seeker_id']][(int) $im['job_id']] = $im['status'];
        }
    }
}

// ==========================================================
// TAB 3: INVITED CANDIDATES
// ==========================================================
$invStatusFilter = (string) ($_GET['status'] ?? 'all');
$invitedList = [];
if ($activeSubTab === 'invited') {
    $invSql = "SELECT inv.id AS invitation_id, inv.status, inv.created_at,
                      j.id AS job_id, j.title AS job_title,
                      jsp.id AS seeker_id, jsp.full_name, jsp.age, jsp.qualification,
                      jsp.work_experience_years, jsp.expected_salary, jsp.profile_picture, jsp.cv_path,
                      iv.meeting_url
               FROM invitations inv
               JOIN jobs j ON j.id = inv.job_id
               JOIN job_seeker_profiles jsp ON jsp.id = inv.job_seeker_id
               LEFT JOIN interviews iv ON iv.employer_id = inv.employer_id AND iv.job_seeker_id = inv.job_seeker_id AND iv.job_id = inv.job_id
               WHERE inv.employer_id = ?";
    $invParams = [$employerId];

    if (in_array($invStatusFilter, ['pending', 'accepted', 'declined'], true)) {
        $invSql .= ' AND inv.status = ?';
        $invParams[] = $invStatusFilter;
    }

    $invSql .= " ORDER BY FIELD(inv.status, 'pending', 'accepted', 'declined'), inv.created_at DESC";
    $stmtInvList = $pdo->prepare($invSql);
    $stmtInvList->execute($invParams);
    $invitedList = $stmtInvList->fetchAll();
}

// ==========================================================
// TAB 4: APPLIED CANDIDATES
// ==========================================================
$appliedList = [];
if ($activeSubTab === 'applied') {
    $stmtAppList = $pdo->prepare(
        "SELECT a.id AS application_id, a.status AS app_status, a.created_at AS applied_at,
                j.id AS job_id, j.title AS job_title,
                jsp.id AS seeker_id, jsp.full_name, jsp.age, jsp.qualification,
                jsp.work_experience_years, jsp.expected_salary, jsp.employment_type,
                jsp.location_address, jsp.nationality, jsp.profile_picture, jsp.cv_path, jsp.cv_original_name,
                m.id AS match_id, iv.meeting_url
         FROM applications a
         JOIN jobs j ON j.id = a.job_id
         JOIN job_seeker_profiles jsp ON jsp.id = a.job_seeker_id
         LEFT JOIN matches m ON m.job_id = a.job_id AND m.job_seeker_id = a.job_seeker_id AND m.employer_id = j.employer_id
         LEFT JOIN interviews iv ON iv.match_id = m.id
         WHERE j.employer_id = ? AND j.is_deleted = 0
         ORDER BY (m.id IS NULL) DESC, a.created_at DESC"
    );
    $stmtAppList->execute([$employerId]);
    $appliedList = $stmtAppList->fetchAll();
}

render_dashboard_start('employer', 'search', 'Search & Recruitment Hub');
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
    .hs-avatar-sm {
        width: 54px;
        height: 54px;
        border-radius: 50%;
        object-fit: cover;
        border: 2px solid var(--hs-border);
        background: #F1F5F9;
        flex-shrink: 0;
    }
</style>

<div id="empSearchToastArea"></div>

<!-- 4-Category Navigation Tabs -->
<div class="hs-tab-pills mb-4">
    <a href="?tab=people" class="hs-tab-pill <?= $activeSubTab === 'people' ? 'active' : '' ?>">
        <i class="fa-solid fa-users me-1"></i> People
        <span class="badge rounded-pill ms-1 <?= $activeSubTab === 'people' ? 'bg-warning text-dark' : 'bg-light text-dark border' ?>">
            <?= $totalPeople ?>
        </span>
    </a>
    <a href="?tab=jobs" class="hs-tab-pill <?= $activeSubTab === 'jobs' ? 'active' : '' ?>">
        <i class="fa-solid fa-briefcase me-1"></i> Job
        <span class="badge rounded-pill ms-1 <?= $activeSubTab === 'jobs' ? 'bg-warning text-dark' : 'bg-light text-dark border' ?>">
            <?= count($myJobs) ?>
        </span>
    </a>
    <a href="?tab=invited" class="hs-tab-pill <?= $activeSubTab === 'invited' ? 'active' : '' ?>">
        <i class="fa-solid fa-paper-plane me-1"></i> Invited
        <span class="badge rounded-pill ms-1 <?= $activeSubTab === 'invited' ? 'bg-warning text-dark' : 'bg-light text-dark border' ?>">
            <?= $totalInvCount ?>
        </span>
    </a>
    <a href="?tab=applied" class="hs-tab-pill <?= $activeSubTab === 'applied' ? 'active' : '' ?>">
        <i class="fa-solid fa-inbox me-1"></i> Applied
        <span class="badge rounded-pill ms-1 <?= $activeSubTab === 'applied' ? 'bg-warning text-dark' : 'bg-light text-dark border' ?>">
            <?= $totalAppCount ?>
        </span>
    </a>
</div>

<?php if ($activeSubTab === 'people'): ?>
    <!-- ================= TAB 1: PEOPLE ================= -->
    <div class="hs-card p-3 mb-4">
        <form method="GET" action="" class="row g-2 align-items-end">
            <input type="hidden" name="tab" value="people">
            <div class="col-md-3">
                <label class="form-label small fw-medium mb-1">Candidate Name</label>
                <input type="text" name="name" class="form-control form-control-sm" value="<?= e($searchName) ?>" placeholder="Search by name...">
            </div>
            <div class="col-md-3">
                <label class="form-label small fw-medium mb-1">Industry</label>
                <select name="industry_id" class="form-select form-select-sm">
                    <option value="">All Industries</option>
                    <?php foreach ($industries as $ind): ?>
                        <option value="<?= (int) $ind['id'] ?>" <?= $filterIndustry === (int) $ind['id'] ? 'selected' : '' ?>>
                            <?= e($ind['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-medium mb-1">Min Exp (Yrs)</label>
                <input type="number" name="min_exp" min="0" max="50" class="form-control form-control-sm"
                       value="<?= $filterMinExp !== null ? (int) $filterMinExp : '' ?>" placeholder="Any">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-medium mb-1">Location</label>
                <input type="text" name="location" class="form-control form-control-sm" value="<?= e($filterLocation) ?>" placeholder="City or area">
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-sm btn-hs-navy w-100 py-2">Filter</button>
                <a href="?tab=people" class="btn btn-sm btn-outline-secondary rounded-3 py-2" title="Reset Filters"><i class="fa-solid fa-rotate-left"></i></a>
            </div>
        </form>
    </div>

    <?php if (empty($peopleList)): ?>
        <div class="hs-empty-state">
            <div class="hs-empty-icon"><i class="fa-solid fa-users-slash"></i></div>
            <h5 class="fw-bold" style="color: var(--hs-navy);">No candidates match your filters</h5>
            <p class="text-muted small mb-3">Try clearing one or more filters to view all active job seekers.</p>
            <a href="?tab=people" class="btn btn-hs-outline">Show All Candidates</a>
        </div>
    <?php else: ?>
        <div class="row g-3">
            <?php foreach ($peopleList as $cand): ?>
                <?php
                $cid = (int) $cand['id'];
                $picUrl = !empty($cand['profile_picture']) ? BASE_URL . '/' . $cand['profile_picture'] : '';
                $cvUrl = !empty($cand['cv_path']) ? BASE_URL . '/includes/download_cv.php?seeker_id=' . $cid : '';
                $candDetail = json_encode([
                    'full_name'       => $cand['full_name'],
                    'age'             => (int) $cand['age'],
                    'qualification'   => $cand['qualification'],
                    'experience'      => (int) $cand['work_experience_years'],
                    'salary'          => $cand['expected_salary'],
                    'employment_type' => $cand['employment_type'],
                    'industries'      => $cand['industry_names'] ?: 'General',
                    'location'        => $cand['location_address'],
                    'nationality'     => $cand['nationality'],
                    'cv_url'          => $cvUrl,
                    'tickets'         => $ticketsBySeeker[$cid] ?? [],
                ], JSON_HEX_APOS | JSON_HEX_QUOT);
                $invitedMapJson = json_encode($invitedJobsBySeeker[$cid] ?? new stdClass());
                ?>
                <div class="col-lg-6">
                    <div class="hs-card p-4 h-100 d-flex flex-column justify-content-between">
                        <div>
                            <div class="d-flex justify-content-between align-items-start gap-3 mb-3">
                                <div class="d-flex align-items-center gap-3 min-w-0">
                                    <?php if ($picUrl): ?>
                                        <img src="<?= e($picUrl) ?>" alt="<?= e($cand['full_name']) ?>" class="hs-avatar-sm">
                                    <?php else: ?>
                                        <div class="hs-avatar-sm d-flex align-items-center justify-content-center fw-bold" style="color: var(--hs-navy);">
                                            <?= e(strtoupper(substr($cand['full_name'], 0, 2))) ?>
                                        </div>
                                    <?php endif; ?>
                                    <div class="min-w-0">
                                        <h6 class="fw-bold mb-0 text-truncate" style="color: var(--hs-navy);">
                                            <?= e($cand['full_name']) ?>, <?= (int) $cand['age'] ?>
                                        </h6>
                                        <div class="small text-muted text-truncate"><?= e($cand['qualification']) ?></div>
                                    </div>
                                </div>
                                <span class="badge bg-primary-subtle text-primary rounded-pill"><?= e($cand['employment_type']) ?></span>
                            </div>

                            <div class="d-flex flex-wrap gap-2 mb-3">
                                <span class="hs-meta-chip"><i class="fa-solid fa-briefcase text-warning"></i> <?= (int) $cand['work_experience_years'] ?> yrs exp</span>
                                <span class="hs-meta-chip"><i class="fa-solid fa-money-bill-wave text-success"></i> <?= e($cand['expected_salary']) ?></span>
                            </div>

                            <div class="small text-muted mb-1">
                                <i class="fa-solid fa-layer-group text-primary me-1"></i> <?= e($cand['industry_names'] ?: 'Multiple Industries') ?>
                            </div>
                            <div class="small text-muted">
                                <i class="fa-solid fa-location-dot text-danger me-1"></i> <?= e($cand['location_address']) ?>
                            </div>
                        </div>

                        <div class="pt-3 mt-3 border-top d-flex justify-content-between align-items-center gap-2">
                            <button type="button" class="btn btn-sm btn-link text-decoration-none p-0 fw-semibold btn-view-cand"
                                    style="color: var(--hs-navy);" data-details='<?= $candDetail ?>'>
                                <i class="fa-solid fa-id-card me-1"></i> Profile &amp; CV
                            </button>
                            <button type="button"
                                    class="btn btn-sm btn-hs-primary px-3 btn-open-invite"
                                    data-seeker-id="<?= $cid ?>"
                                    data-seeker-name="<?= e($cand['full_name']) ?>"
                                    data-invited-map='<?= e($invitedMapJson) ?>'>
                                <i class="fa-solid fa-paper-plane me-1"></i> Invite
                            </button>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- Pagination -->
        <?php if ($totalPeoplePages > 1): ?>
            <?php
            $qsBase = http_build_query([
                'tab'         => 'people',
                'name'        => $searchName,
                'industry_id' => $filterIndustry ?: '',
                'min_exp'     => $filterMinExp ?? '',
                'location'    => $filterLocation,
            ]);
            ?>
            <nav class="mt-4 d-flex justify-content-center" aria-label="Candidates pagination">
                <ul class="pagination mb-0">
                    <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">
                        <a class="page-link" href="?<?= $qsBase ?>&page=<?= $page - 1 ?>">Previous</a>
                    </li>
                    <?php for ($p = 1; $p <= $totalPeoplePages; $p++): ?>
                        <li class="page-item <?= $p === $page ? 'active' : '' ?>">
                            <a class="page-link" href="?<?= $qsBase ?>&page=<?= $p ?>"><?= $p ?></a>
                        </li>
                    <?php endfor; ?>
                    <li class="page-item <?= $page >= $totalPeoplePages ? 'disabled' : '' ?>">
                        <a class="page-link" href="?<?= $qsBase ?>&page=<?= $page + 1 ?>">Next</a>
                    </li>
                </ul>
            </nav>
        <?php endif; ?>
    <?php endif; ?>

<?php elseif ($activeSubTab === 'jobs'): ?>
    <!-- ================= TAB 2: EMPLOYER'S POSTED JOBS ================= -->
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h6 class="fw-bold mb-0" style="color: var(--hs-navy);">Manage Posted Jobs</h6>
        <a href="<?= BASE_URL ?>/employer/post-job.php" class="btn btn-sm btn-hs-primary">
            <i class="fa-solid fa-plus me-1"></i> Post New Job
        </a>
    </div>

    <?php if (empty($myJobs)): ?>
        <div class="hs-empty-state">
            <div class="hs-empty-icon"><i class="fa-solid fa-briefcase"></i></div>
            <h5 class="fw-bold" style="color: var(--hs-navy);">No active job postings</h5>
            <p class="text-muted small mb-4">Create your first job opening so you can invite candidates and receive applications.</p>
            <a href="<?= BASE_URL ?>/employer/post-job.php" class="btn btn-hs-primary">Post a Job</a>
        </div>
    <?php else: ?>
        <div class="row g-3">
            <?php foreach ($myJobs as $job): ?>
                <div class="col-lg-6 emp-job-col" data-job-id="<?= (int) $job['id'] ?>">
                    <div class="hs-card p-4 h-100 d-flex flex-column justify-content-between">
                        <div>
                            <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                <h6 class="fw-bold mb-0" style="color: var(--hs-navy);"><?= e($job['title']) ?></h6>
                                <span class="badge bg-primary-subtle text-primary rounded-pill">
                                    <?= (int) $job['applicant_count'] ?> Applied
                                </span>
                            </div>
                            <div class="d-flex flex-wrap gap-2 mb-3">
                                <span class="hs-meta-chip"><?= e($job['job_type']) ?></span>
                                <span class="hs-meta-chip"><?= e($job['workplace_type']) ?></span>
                                <span class="hs-meta-chip"><?= e($job['expected_salary']) ?></span>
                            </div>
                            <div class="small text-muted mb-2">
                                <i class="fa-solid fa-location-dot text-danger me-1"></i> <?= e($job['location_address']) ?>
                            </div>
                            <p class="small text-muted mb-0">
                                <?= e(mb_strimwidth((string) $job['description'], 0, 120, '...')) ?>
                            </p>
                        </div>

                        <div class="pt-3 mt-3 border-top d-flex justify-content-between align-items-center">
                            <span class="small text-muted"><?= (int) $job['match_count'] ?> Match(es)</span>
                            <div class="d-flex gap-2">
                                <a href="<?= BASE_URL ?>/employer/post-job.php?edit=<?= (int) $job['id'] ?>" class="btn btn-sm btn-outline-primary rounded-3">
                                    <i class="fa-solid fa-pen me-1"></i> Edit
                                </a>
                                <button type="button"
                                        class="btn btn-sm btn-outline-danger rounded-3 btn-confirm-del-job"
                                        data-job-id="<?= (int) $job['id'] ?>"
                                        data-job-title="<?= e($job['title']) ?>">
                                    <i class="fa-solid fa-trash-can me-1"></i> Delete
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

<?php elseif ($activeSubTab === 'invited'): ?>
    <!-- ================= TAB 3: INVITED CANDIDATES ================= -->
    <div class="d-flex flex-wrap gap-2 mb-3">
        <?php foreach (['all' => 'All', 'pending' => 'Pending', 'accepted' => 'Accepted', 'declined' => 'Declined'] as $key => $label): ?>
            <a href="?tab=invited&status=<?= $key ?>"
               class="btn btn-sm rounded-pill <?= $invStatusFilter === $key ? 'btn-hs-navy' : 'btn-outline-secondary' ?>">
                <?= $label ?>
            </a>
        <?php endforeach; ?>
    </div>

    <?php if (empty($invitedList)): ?>
        <div class="hs-empty-state">
            <div class="hs-empty-icon"><i class="fa-solid fa-paper-plane"></i></div>
            <h5 class="fw-bold" style="color: var(--hs-navy);">No invitations in this view</h5>
            <p class="text-muted small mb-4">Use the People tab to search talent and invite candidates directly to your posted jobs.</p>
            <a href="?tab=people" class="btn btn-hs-primary">Find Candidates</a>
        </div>
    <?php else: ?>
        <div class="row g-3">
            <?php foreach ($invitedList as $row): ?>
                <?php
                $picUrl = !empty($row['profile_picture']) ? BASE_URL . '/' . $row['profile_picture'] : '';
                $badgeClass = match ($row['status']) {
                    'accepted' => 'bg-success-subtle text-success',
                    'declined' => 'bg-danger-subtle text-danger',
                    default    => 'bg-warning-subtle text-warning-emphasis',
                };
                ?>
                <div class="col-lg-6">
                    <div class="hs-card p-4 h-100 d-flex flex-column justify-content-between">
                        <div>
                            <div class="d-flex justify-content-between align-items-start gap-3 mb-3">
                                <div class="d-flex align-items-center gap-3 min-w-0">
                                    <?php if ($picUrl): ?>
                                        <img src="<?= e($picUrl) ?>" alt="<?= e($row['full_name']) ?>" class="hs-avatar-sm">
                                    <?php else: ?>
                                        <div class="hs-avatar-sm d-flex align-items-center justify-content-center fw-bold" style="color: var(--hs-navy);">
                                            <?= e(strtoupper(substr($row['full_name'], 0, 2))) ?>
                                        </div>
                                    <?php endif; ?>
                                    <div class="min-w-0">
                                        <h6 class="fw-bold mb-0 text-truncate" style="color: var(--hs-navy);">
                                            <?= e($row['full_name']) ?>, <?= (int) $row['age'] ?>
                                        </h6>
                                        <div class="small text-muted text-truncate"><?= e($row['qualification']) ?></div>
                                    </div>
                                </div>
                                <span class="badge <?= $badgeClass ?> rounded-pill text-capitalize px-3 py-2">
                                    <?= e($row['status']) ?>
                                </span>
                            </div>

                            <div class="p-3 rounded-3 bg-light border small mb-2">
                                <span class="text-muted">Invited for:</span>
                                <strong class="text-dark ms-1"><?= e($row['job_title']) ?></strong>
                            </div>
                            <div class="small text-muted">
                                <?= (int) $row['work_experience_years'] ?> yrs experience &bull; Expected: <?= e($row['expected_salary']) ?>
                            </div>
                        </div>

                        <div class="pt-3 mt-3 border-top d-flex justify-content-between align-items-center">
                            <span class="small text-muted">Sent <?= date('M j, Y', strtotime((string) $row['created_at'])) ?></span>
                            <div class="d-flex gap-2">
                                <?php if (!empty($row['cv_path'])): ?>
                                    <a href="<?= BASE_URL ?>/includes/download_cv.php?seeker_id=<?= (int) $row['seeker_id'] ?>" class="btn btn-sm btn-outline-secondary rounded-3">
                                        <i class="fa-solid fa-file-arrow-down me-1"></i> CV
                                    </a>
                                <?php endif; ?>
                                <?php if ($row['status'] === 'accepted' && !empty($row['meeting_url'])): ?>
                                    <a href="<?= e($row['meeting_url']) ?>" target="_blank" rel="noopener" class="btn btn-sm btn-hs-primary">
                                        <i class="fa-solid fa-video me-1"></i> Join Meeting
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

<?php else: ?>
    <!-- ================= TAB 4: APPLIED CANDIDATES ================= -->
    <?php if (empty($appliedList)): ?>
        <div class="hs-empty-state">
            <div class="hs-empty-icon"><i class="fa-solid fa-inbox"></i></div>
            <h5 class="fw-bold" style="color: var(--hs-navy);">No applicants yet</h5>
            <p class="text-muted small mb-4">When job seekers swipe right or apply to your posted jobs, they will appear here for review.</p>
            <a href="?tab=people" class="btn btn-hs-primary">Invite Candidates Proactively</a>
        </div>
    <?php else: ?>
        <div class="row g-3">
            <?php foreach ($appliedList as $app): ?>
                <?php
                $picUrl = !empty($app['profile_picture']) ? BASE_URL . '/' . $app['profile_picture'] : '';
                $isMatched = !empty($app['match_id']);
                ?>
                <div class="col-lg-6 applicant-card-col">
                    <div class="hs-card p-4 h-100 d-flex flex-column justify-content-between">
                        <div>
                            <div class="d-flex justify-content-between align-items-start gap-3 mb-3">
                                <div class="d-flex align-items-center gap-3 min-w-0">
                                    <?php if ($picUrl): ?>
                                        <img src="<?= e($picUrl) ?>" alt="<?= e($app['full_name']) ?>" class="hs-avatar-sm">
                                    <?php else: ?>
                                        <div class="hs-avatar-sm d-flex align-items-center justify-content-center fw-bold" style="color: var(--hs-navy);">
                                            <?= e(strtoupper(substr($app['full_name'], 0, 2))) ?>
                                        </div>
                                    <?php endif; ?>
                                    <div class="min-w-0">
                                        <h6 class="fw-bold mb-0 text-truncate" style="color: var(--hs-navy);">
                                            <?= e($app['full_name']) ?>, <?= (int) $app['age'] ?>
                                        </h6>
                                        <div class="small text-muted text-truncate"><?= e($app['qualification']) ?></div>
                                    </div>
                                </div>
                                <span class="badge rounded-pill px-3 py-2 applicant-status-badge <?= $isMatched ? 'bg-success-subtle text-success' : 'bg-primary-subtle text-primary' ?>">
                                    <?= $isMatched ? 'Matched' : 'New Applicant' ?>
                                </span>
                            </div>

                            <div class="p-3 rounded-3 bg-light border small mb-2">
                                <span class="text-muted">Applied for:</span>
                                <strong class="text-dark ms-1"><?= e($app['job_title']) ?></strong>
                            </div>
                            <div class="small text-muted">
                                <?= (int) $app['work_experience_years'] ?> yrs exp &bull; <?= e($app['employment_type']) ?> &bull; <?= e($app['expected_salary']) ?>
                            </div>
                        </div>

                        <div class="pt-3 mt-3 border-top d-flex flex-wrap justify-content-between align-items-center gap-2 applicant-action-bar">
                            <div class="d-flex gap-2">
                                <?php if (!empty($app['cv_path'])): ?>
                                    <a href="<?= BASE_URL ?>/includes/download_cv.php?seeker_id=<?= (int) $app['seeker_id'] ?>" class="btn btn-sm btn-outline-secondary rounded-3">
                                        <i class="fa-solid fa-file-arrow-down me-1"></i> Download CV
                                    </a>
                                <?php endif; ?>
                            </div>

                            <?php if ($isMatched && !empty($app['meeting_url'])): ?>
                                <a href="<?= e($app['meeting_url']) ?>" target="_blank" rel="noopener" class="btn btn-sm btn-hs-navy">
                                    <i class="fa-solid fa-video me-1"></i> Join Interview
                                </a>
                            <?php else: ?>
                                <button type="button"
                                        class="btn btn-sm btn-hs-primary px-3 btn-express-interest"
                                        data-seeker-id="<?= (int) $app['seeker_id'] ?>"
                                        data-job-id="<?= (int) $app['job_id'] ?>">
                                    <i class="fa-solid fa-heart me-1"></i> Express Interest &amp; Match
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
<?php endif; ?>

<!-- Invite Candidate Modal (Select One of Employer's Posted Jobs) -->
<div class="modal fade" id="inviteCandidateModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-bottom">
                <h5 class="modal-title fw-bold" style="color: var(--hs-navy);">
                    Invite <span id="inviteCandNameLabel"></span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <?php if (empty($myJobs)): ?>
                    <div class="alert alert-warning small mb-0">
                        You need at least one active posted job before sending invitations.
                        <a href="<?= BASE_URL ?>/employer/post-job.php" class="fw-semibold">Post a Job now</a>.
                    </div>
                <?php else: ?>
                    <input type="hidden" id="inviteSeekerIdInput" value="">
                    <label class="form-label small fw-medium">Select one of your active jobs:</label>
                    <select id="inviteJobSelect" class="form-select mb-2">
                        <?php foreach ($myJobs as $mj): ?>
                            <option value="<?= (int) $mj['id'] ?>"><?= e($mj['title']) ?> (<?= e($mj['workplace_type']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                    <div id="inviteAlreadyNote" class="small text-danger d-none mt-1"></div>
                <?php endif; ?>
            </div>
            <?php if (!empty($myJobs)): ?>
                <div class="modal-footer border-0">
                    <button type="button" class="btn btn-outline-secondary rounded-3" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-hs-primary" id="confirmInviteBtn">
                        <i class="fa-solid fa-paper-plane me-1"></i> Send Invitation
                    </button>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Candidate Profile & CV Modal -->
<div class="modal fade" id="searchCandModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-bottom">
                <div>
                    <h5 class="modal-title fw-bold mb-0" id="scName" style="color: var(--hs-navy);"></h5>
                    <div class="small text-muted" id="scQual"></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3 mb-3">
                    <div class="col-sm-6"><div class="p-3 bg-light rounded-3 border small"><strong>Experience &amp; Salary:</strong><div id="scExpSal"></div></div></div>
                    <div class="col-sm-6"><div class="p-3 bg-light rounded-3 border small"><strong>Industries:</strong><div id="scInd"></div></div></div>
                    <div class="col-sm-12"><div class="p-3 bg-light rounded-3 border small"><strong>Location &amp; Nationality:</strong><div id="scLocNat"></div></div></div>
                </div>
                <h6 class="fw-bold small text-uppercase text-muted mb-2">Certificates</h6>
                <ul class="list-group list-group-flush border rounded-3 mb-3" id="scTickets"></ul>
                <div class="text-end">
                    <a href="#" id="scCvLink" class="btn btn-hs-primary d-none"><i class="fa-solid fa-file-arrow-down me-1"></i> Download CV (PDF)</a>
                    <span id="scNoCv" class="small text-muted d-none">No CV uploaded.</span>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Soft Delete Job Confirmation Modal -->
<div class="modal fade" id="searchDelJobModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold text-danger">Delete Posted Job?</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted mb-0">Are you sure you want to delete <strong id="sdjTitle"></strong>? Job seekers will no longer see it.</p>
                <input type="hidden" id="sdjJobId" value="">
            </div>
            <div class="modal-footer border-0">
                <button type="button" class="btn btn-outline-secondary rounded-3" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger rounded-3" id="confirmDelJobBtn">Yes, Delete Job</button>
            </div>
        </div>
    </div>
</div>

<!-- Match Modal -->
<div class="modal fade" id="searchMatchModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow text-center p-4">
            <div class="hs-empty-icon mx-auto mb-3" style="background:#FFF7F2;color:var(--hs-orange);">
                <i class="fa-solid fa-handshake"></i>
            </div>
            <h4 class="fw-bold mb-2" style="color: var(--hs-navy);">Candidate Matched!</h4>
            <p class="text-muted small mb-4" id="smMatchText"></p>
            <div class="d-grid gap-2">
                <a href="#" target="_blank" rel="noopener" id="smJitsiLink" class="btn btn-hs-primary">
                    <i class="fa-solid fa-video me-1"></i> Join Jitsi Interview Room
                </a>
                <a href="<?= BASE_URL ?>/employer/interviews.php" class="btn btn-hs-outline">View All Interviews</a>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const csrfToken = '<?= e(csrf_token()) ?>';
    const endpoint = '<?= BASE_URL ?>/employer/search_action.php';

    const inviteModal = new bootstrap.Modal(document.getElementById('inviteCandidateModal'));
    const candModal = new bootstrap.Modal(document.getElementById('searchCandModal'));
    const delModal = new bootstrap.Modal(document.getElementById('searchDelJobModal'));
    const matchModal = new bootstrap.Modal(document.getElementById('searchMatchModal'));

    let activeInvitedMap = {};
    let activeInviteBtn = null;

    function notify(msg, type = 'success') {
        const area = document.getElementById('empSearchToastArea');
        const el = document.createElement('div');
        el.className = `alert alert-${type} rounded-3 shadow-sm py-2 px-3 small mb-3`;
        el.textContent = msg;
        area.prepend(el);
        setTimeout(() => el.remove(), 3800);
    }

    function openMatch(data) {
        document.getElementById('smMatchText').textContent =
            `You and ${data.partner_name} matched for "${data.job_title}". Both dashboards now share the same Jitsi Meet link.`;
        document.getElementById('smJitsiLink').href = data.meeting_url;
        matchModal.show();
    }

    // Inspect Candidate Profile & CV
    document.querySelectorAll('.btn-view-cand').forEach((btn) => {
        btn.addEventListener('click', () => {
            const d = JSON.parse(btn.dataset.details);
            document.getElementById('scName').textContent = `${d.full_name} (${d.age} yrs)`;
            document.getElementById('scQual').textContent = `${d.qualification} • ${d.employment_type}`;
            document.getElementById('scExpSal').textContent = `${d.experience} years • ${d.salary}`;
            document.getElementById('scInd').textContent = d.industries;
            document.getElementById('scLocNat').textContent = `${d.location} • ${d.nationality}`;

            const list = document.getElementById('scTickets');
            list.innerHTML = '';
            if (!d.tickets || d.tickets.length === 0) {
                list.innerHTML = '<li class="list-group-item small text-muted">No certificates listed.</li>';
            } else {
                d.tickets.forEach((t) => {
                    const li = document.createElement('li');
                    li.className = 'list-group-item d-flex justify-content-between align-items-center small';
                    li.textContent = t.title;
                    if (t.url) {
                        const a = document.createElement('a');
                        a.href = t.url;
                        a.target = '_blank';
                        a.rel = 'noopener';
                        a.className = 'btn btn-sm btn-outline-secondary py-0 px-2';
                        a.textContent = 'PDF';
                        li.appendChild(a);
                    }
                    list.appendChild(li);
                });
            }

            const cvLink = document.getElementById('scCvLink');
            const noCv = document.getElementById('scNoCv');
            if (d.cv_url) {
                cvLink.href = d.cv_url;
                cvLink.classList.remove('d-none');
                noCv.classList.add('d-none');
            } else {
                cvLink.classList.add('d-none');
                noCv.classList.remove('d-none');
            }
            candModal.show();
        });
    });

    // Open Invite Modal
    const jobSelect = document.getElementById('inviteJobSelect');
    const alreadyNote = document.getElementById('inviteAlreadyNote');
    const confirmInviteBtn = document.getElementById('confirmInviteBtn');

    function syncDuplicateInviteWarning() {
        if (!jobSelect || !alreadyNote || !confirmInviteBtn) return;
        const status = activeInvitedMap[jobSelect.value];
        if (status) {
            alreadyNote.textContent = `Already invited for this job (Status: ${status}). Choose a different opening.`;
            alreadyNote.classList.remove('d-none');
            confirmInviteBtn.disabled = true;
        } else {
            alreadyNote.classList.add('d-none');
            confirmInviteBtn.disabled = false;
        }
    }

    if (jobSelect) {
        jobSelect.addEventListener('change', syncDuplicateInviteWarning);
    }

    document.querySelectorAll('.btn-open-invite').forEach((btn) => {
        btn.addEventListener('click', () => {
            activeInviteBtn = btn;
            document.getElementById('inviteCandNameLabel').textContent = btn.dataset.seekerName;
            const idInput = document.getElementById('inviteSeekerIdInput');
            if (idInput) idInput.value = btn.dataset.seekerId;
            try {
                activeInvitedMap = JSON.parse(btn.dataset.invitedMap || '{}');
            } catch {
                activeInvitedMap = {};
            }
            syncDuplicateInviteWarning();
            inviteModal.show();
        });
    });

    if (confirmInviteBtn) {
        confirmInviteBtn.addEventListener('click', async () => {
            const seekerId = document.getElementById('inviteSeekerIdInput').value;
            const jobId = jobSelect.value;
            confirmInviteBtn.disabled = true;

            const body = new URLSearchParams({
                csrf_token: csrfToken,
                action: 'invite_candidate',
                job_seeker_id: seekerId,
                job_id: jobId
            });

            try {
                const res = await fetch(endpoint, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                    body: body.toString()
                });
                const data = await res.json();

                if (!res.ok || !data.success) {
                    notify(data.message || 'Could not send invitation.', 'danger');
                    confirmInviteBtn.disabled = false;
                    return;
                }

                // Update local map to block duplicate re-submission immediately
                activeInvitedMap[jobId] = data.matched ? 'accepted' : 'pending';
                if (activeInviteBtn) {
                    activeInviteBtn.dataset.invitedMap = JSON.stringify(activeInvitedMap);
                }

                inviteModal.hide();
                notify(data.message, 'success');
                if (data.matched && data.meeting_url) {
                    openMatch(data);
                }
            } catch {
                notify('Network error while sending invitation.', 'danger');
            } finally {
                confirmInviteBtn.disabled = false;
            }
        });
    }

    // Express Interest on Applied Tab -> Match + Jitsi
    document.querySelectorAll('.btn-express-interest').forEach((btn) => {
        btn.addEventListener('click', async () => {
            btn.disabled = true;
            const col = btn.closest('.applicant-card-col');

            const body = new URLSearchParams({
                csrf_token: csrfToken,
                action: 'express_interest',
                job_seeker_id: btn.dataset.seekerId,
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
                    notify(data.message || 'Unable to record interest.', 'danger');
                    btn.disabled = false;
                    return;
                }

                const badge = col.querySelector('.applicant-status-badge');
                badge.className = 'badge rounded-pill px-3 py-2 applicant-status-badge bg-success-subtle text-success';
                badge.textContent = 'Matched';

                btn.outerHTML = `<a href="${data.meeting_url}" target="_blank" rel="noopener" class="btn btn-sm btn-hs-navy">
                    <i class="fa-solid fa-video me-1"></i> Join Interview
                </a>`;

                openMatch(data);
            } catch {
                notify('Network error. Please try again.', 'danger');
                btn.disabled = false;
            }
        });
    });

    // Soft Delete Job from Search -> Job Tab
    document.querySelectorAll('.btn-confirm-del-job').forEach((btn) => {
        btn.addEventListener('click', () => {
            document.getElementById('sdjJobId').value = btn.dataset.jobId;
            document.getElementById('sdjTitle').textContent = btn.dataset.jobTitle;
            delModal.show();
        });
    });

    const confirmDelBtn = document.getElementById('confirmDelJobBtn');
    if (confirmDelBtn) {
        confirmDelBtn.addEventListener('click', async () => {
            const jobId = document.getElementById('sdjJobId').value;
            confirmDelBtn.disabled = true;

            const body = new URLSearchParams({
                csrf_token: csrfToken,
                action: 'delete_job',
                job_id: jobId
            });

            try {
                const res = await fetch(endpoint, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                    body: body.toString()
                });
                const data = await res.json();

                if (!res.ok || !data.success) {
                    notify(data.message || 'Failed to delete job.', 'danger');
                } else {
                    const col = document.querySelector(`.emp-job-col[data-job-id="${jobId}"]`);
                    if (col) col.remove();
                    delModal.hide();
                    notify(data.message, 'success');
                }
            } catch {
                notify('Network error while deleting job.', 'danger');
            } finally {
                confirmDelBtn.disabled = false;
            }
        });
    }
});
</script>

<?php render_dashboard_end('employer', 'search'); ?>