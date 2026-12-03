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

// Active jobs owned by this employer (for matching context)
$stmtJobs = $pdo->prepare('SELECT id, title FROM jobs WHERE employer_id = ? AND is_deleted = 0 ORDER BY created_at DESC');
$stmtJobs->execute([$employerId]);
$employerJobs = $stmtJobs->fetchAll();

$selectedJobId = filter_input(INPUT_GET, 'job_id', FILTER_VALIDATE_INT);
if (!$selectedJobId && !empty($employerJobs)) {
    $selectedJobId = (int) $employerJobs[0]['id'];
}

// Fetch candidates excluding rejected candidates and already-accepted candidates for selected job
$sql = "SELECT jsp.*,
               GROUP_CONCAT(DISTINCT ind.name ORDER BY ind.name SEPARATOR ', ') AS industry_names
        FROM job_seeker_profiles jsp
        LEFT JOIN job_seeker_industries jsi ON jsi.job_seeker_id = jsp.id
        LEFT JOIN industries ind ON ind.id = jsi.industry_id
        WHERE jsp.is_completed = 1
          AND jsp.user_id != :uid
          AND jsp.id NOT IN (SELECT job_seeker_id FROM rejected_candidates WHERE employer_id = :emp1)
          AND jsp.id NOT IN (
              SELECT job_seeker_id FROM interests
              WHERE employer_id = :emp2 AND job_id = :jid AND initiated_by = 'employer'
          )
        GROUP BY jsp.id
        ORDER BY jsp.created_at DESC
        LIMIT 30";

$stmtCands = $pdo->prepare($sql);
$stmtCands->execute([
    ':uid'  => $userId,
    ':emp1' => $employerId,
    ':emp2' => $employerId,
    ':jid'  => (int) $selectedJobId,
]);
$candidates = $stmtCands->fetchAll();

// Fetch tickets/certificates for fetched candidates
$ticketsBySeeker = [];
if (!empty($candidates)) {
    $ids = array_map(fn($c) => (int) $c['id'], $candidates);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmtTkt = $pdo->prepare("SELECT * FROM tickets WHERE job_seeker_id IN ({$placeholders}) ORDER BY id ASC");
    $stmtTkt->execute($ids);
    foreach ($stmtTkt->fetchAll() as $tkt) {
        $ticketsBySeeker[(int) $tkt['job_seeker_id']][] = [
            'title' => $tkt['title'],
            'url'   => !empty($tkt['attachment_path']) ? BASE_URL . '/' . $tkt['attachment_path'] : null,
        ];
    }
}

render_dashboard_start('employer', 'home', 'Discover Candidates');
?>

<div class="hs-swipe-stage">
    <!-- Active Hiring Role Selector -->
    <?php if (empty($employerJobs)): ?>
        <div class="alert alert-warning rounded-3 small d-flex justify-content-between align-items-center mb-3">
            <span><i class="fa-solid fa-circle-info me-1"></i> Post at least one job to express interest and match with candidates.</span>
            <a href="<?= BASE_URL ?>/employer/post-job.php" class="btn btn-sm btn-hs-primary ms-2">Post Job</a>
        </div>
    <?php else: ?>
        <div class="hs-card p-3 mb-3">
            <form method="GET" class="d-flex align-items-center gap-2">
                <label class="small fw-semibold text-muted text-nowrap mb-0">Hiring For:</label>
                <select name="job_id" id="activeHiringJobId" class="form-select form-select-sm" onchange="this.form.submit()">
                    <?php foreach ($employerJobs as $ej): ?>
                        <option value="<?= (int) $ej['id'] ?>" <?= (int) $ej['id'] === (int) $selectedJobId ? 'selected' : '' ?>>
                            <?= e($ej['title']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </form>
        </div>
    <?php endif; ?>

    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h5 class="fw-bold mb-0" style="color: var(--hs-navy);">Candidate Deck</h5>
            <span class="text-muted small">Click a card for full profile &amp; CV</span>
        </div>
        <span class="badge bg-white border text-dark rounded-pill px-3 py-2" id="empDeckCounter">
            <?= count($candidates) ?> remaining
        </span>
    </div>

    <div id="hsToastArea"></div>

    <!-- Candidate Swipe Stack -->
    <div class="hs-card-deck <?= empty($candidates) ? 'd-none' : '' ?>" id="candidateSwipeDeck">
        <?php foreach ($candidates as $cand): ?>
            <?php
            $cid = (int) $cand['id'];
            $picUrl = !empty($cand['profile_picture']) ? BASE_URL . '/' . $cand['profile_picture'] : '';
            $cvDownloadUrl = !empty($cand['cv_path']) ? BASE_URL . '/includes/download_cv.php?seeker_id=' . $cid : '';
            $candPayload = json_encode([
                'full_name'      => $cand['full_name'],
                'age'            => (int) $cand['age'],
                'nationality'    => $cand['nationality'],
                'qualification'  => $cand['qualification'],
                'experience'     => (int) $cand['work_experience_years'],
                'salary'         => $cand['expected_salary'],
                'employment_type'=> $cand['employment_type'],
                'industries'     => $cand['industry_names'] ?: 'General',
                'location'       => $cand['location_address'],
                'cv_url'         => $cvDownloadUrl,
                'cv_name'        => $cand['cv_original_name'] ?: 'Candidate_CV.pdf',
                'tickets'        => $ticketsBySeeker[$cid] ?? [],
            ], JSON_HEX_APOS | JSON_HEX_QUOT);
            ?>
            <div class="hs-swipe-card" data-id="<?= $cid ?>" data-details='<?= $candPayload ?>'>
                <div class="hs-stamp hs-stamp-accept">INTERESTED</div>
                <div class="hs-stamp hs-stamp-reject">PASS</div>

                <div>
                    <div class="d-flex align-items-center gap-3 mb-4">
                        <?php if ($picUrl): ?>
                            <img src="<?= e($picUrl) ?>" alt="<?= e($cand['full_name']) ?>" class="hs-avatar-lg hs-avatar-circle">
                        <?php else: ?>
                            <div class="hs-avatar-lg hs-avatar-circle d-flex align-items-center justify-content-center fw-bold fs-4" style="color: var(--hs-navy);">
                                <?= e(strtoupper(substr($cand['full_name'], 0, 2))) ?>
                            </div>
                        <?php endif; ?>
                        <div class="min-w-0">
                            <h5 class="fw-bold mb-0 text-truncate" style="color: var(--hs-navy);">
                                <?= e($cand['full_name']) ?>, <?= (int) $cand['age'] ?>
                            </h5>
                            <div class="text-muted small text-truncate"><?= e($cand['qualification']) ?></div>
                            <span class="badge bg-primary-subtle text-primary rounded-pill mt-1">
                                <?= e($cand['employment_type']) ?>
                            </span>
                        </div>
                    </div>

                    <div class="d-flex flex-wrap gap-2 mb-4">
                        <span class="hs-meta-chip">
                            <i class="fa-solid fa-briefcase text-warning"></i>
                            <?= (int) $cand['work_experience_years'] ?> <?= (int) $cand['work_experience_years'] === 1 ? 'Year' : 'Years' ?> Exp
                        </span>
                        <span class="hs-meta-chip">
                            <i class="fa-solid fa-money-bill-wave text-success"></i> <?= e($cand['expected_salary']) ?>
                        </span>
                    </div>

                    <div class="p-3 rounded-3 bg-light border mb-3">
                        <div class="small text-muted mb-1"><i class="fa-solid fa-layer-group text-primary me-1"></i> Preferred Industries</div>
                        <div class="small fw-semibold text-dark"><?= e($cand['industry_names'] ?: 'Open to multiple industries') ?></div>
                    </div>

                    <div class="small text-muted">
                        <i class="fa-solid fa-location-dot text-danger me-1"></i> <?= e($cand['location_address']) ?>
                    </div>
                </div>

                <div class="pt-3 border-top d-flex justify-content-between align-items-center">
                    <span class="small text-muted">
                        <i class="fa-solid fa-certificate text-warning me-1"></i>
                        <?= count($ticketsBySeeker[$cid] ?? []) ?> Certificate(s)
                    </span>
                    <button type="button" class="btn btn-sm btn-link text-decoration-none fw-semibold p-0 inspect-cand-btn" style="color: var(--hs-orange);">
                        Full Profile &amp; CV <i class="fa-solid fa-arrow-up-right-from-square ms-1"></i>
                    </button>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- Action Controls -->
    <div class="hs-swipe-controls <?= empty($candidates) ? 'd-none' : '' ?>" id="empSwipeControls">
        <button type="button" class="hs-circle-action hs-btn-reject" id="empRejectBtn" title="Not Interested (Left Swipe)">
            <i class="fa-solid fa-xmark"></i>
        </button>
        <button type="button" class="hs-circle-action hs-btn-info" id="empInfoBtn" title="View Candidate Profile & CV">
            <i class="fa-solid fa-id-card"></i>
        </button>
        <button type="button" class="hs-circle-action hs-btn-accept" id="empAcceptBtn" title="Interested (Right Swipe)">
            <i class="fa-solid fa-check"></i>
        </button>
    </div>

    <!-- Empty State -->
    <div class="hs-empty-state <?= empty($candidates) ? '' : 'd-none' ?>" id="empEmptyState">
        <div class="hs-empty-icon"><i class="fa-solid fa-users-viewfinder"></i></div>
        <h5 class="fw-bold" style="color: var(--hs-navy);">No more candidate cards</h5>
        <p class="text-muted small mb-4">
            You've reviewed every available candidate for this role. Search all talent or review incoming applicants in Search.
        </p>
        <a href="<?= BASE_URL ?>/employer/search.php" class="btn btn-hs-primary">
            <i class="fa-solid fa-magnifying-glass me-1"></i> Search Candidates
        </a>
    </div>
</div>

<!-- Full Candidate Profile & CV Modal -->
<div class="modal fade" id="candidateProfileModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-bottom">
                <div>
                    <h5 class="modal-title fw-bold mb-0" id="cpName" style="color: var(--hs-navy);"></h5>
                    <div class="small text-muted" id="cpSub"></div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3 mb-4">
                    <div class="col-sm-6">
                        <div class="p-3 bg-light rounded-3 border h-100">
                            <div class="small text-muted">Qualification</div>
                            <div class="fw-semibold small" id="cpQual"></div>
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="p-3 bg-light rounded-3 border h-100">
                            <div class="small text-muted">Experience &amp; Salary</div>
                            <div class="fw-semibold small" id="cpExpSal"></div>
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="p-3 bg-light rounded-3 border h-100">
                            <div class="small text-muted">Preferred Industries</div>
                            <div class="fw-semibold small" id="cpInd"></div>
                        </div>
                    </div>
                    <div class="col-sm-6">
                        <div class="p-3 bg-light rounded-3 border h-100">
                            <div class="small text-muted">Location &amp; Nationality</div>
                            <div class="fw-semibold small" id="cpLocNat"></div>
                        </div>
                    </div>
                </div>

                <h6 class="fw-bold small text-uppercase text-muted mb-2">Tickets &amp; Certificates</h6>
                <ul class="list-group list-group-flush border rounded-3 mb-4" id="cpTickets"></ul>

                <div class="d-flex justify-content-end">
                    <a href="#" id="cpCvDownload" class="btn btn-hs-primary d-none">
                        <i class="fa-solid fa-file-arrow-down me-1"></i> Download CV (PDF)
                    </a>
                    <span id="cpNoCv" class="text-muted small d-none">No CV uploaded by this candidate.</span>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Match Modal -->
<div class="modal fade" id="empMatchModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow text-center p-4">
            <div class="hs-empty-icon mx-auto mb-3" style="background:#FFF7F2;color:var(--hs-orange);">
                <i class="fa-solid fa-handshake"></i>
            </div>
            <h4 class="fw-bold mb-2" style="color: var(--hs-navy);">Candidate Matched!</h4>
            <p class="text-muted small mb-4" id="empMatchText"></p>
            <div class="d-grid gap-2">
                <a href="#" target="_blank" rel="noopener" id="empMatchJitsi" class="btn btn-hs-primary">
                    <i class="fa-solid fa-video me-1"></i> Open Jitsi Interview Room
                </a>
                <a href="<?= BASE_URL ?>/employer/interviews.php" class="btn btn-hs-outline">Go to Interviews</a>
            </div>
        </div>
    </div>
</div>

<script src="<?= BASE_URL ?>/assets/js/swipe-engine.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const profileModal = new bootstrap.Modal(document.getElementById('candidateProfileModal'));
    const matchModal = new bootstrap.Modal(document.getElementById('empMatchModal'));
    const jobSelect = document.getElementById('activeHiringJobId');

    function openCandidateProfile(card) {
        const d = JSON.parse(card.dataset.details);
        document.getElementById('cpName').textContent = `${d.full_name} (${d.age} yrs)`;
        document.getElementById('cpSub').textContent = d.employment_type;
        document.getElementById('cpQual').textContent = d.qualification;
        document.getElementById('cpExpSal').textContent = `${d.experience} yrs • ${d.salary}`;
        document.getElementById('cpInd').textContent = d.industries;
        document.getElementById('cpLocNat').textContent = `${d.location} • ${d.nationality}`;

        const ticketList = document.getElementById('cpTickets');
        ticketList.innerHTML = '';
        if (d.tickets.length === 0) {
            ticketList.innerHTML = '<li class="list-group-item small text-muted">No certificates listed.</li>';
        } else {
            d.tickets.forEach((t) => {
                const li = document.createElement('li');
                li.className = 'list-group-item d-flex justify-content-between align-items-center small';
                li.innerHTML = `<span><i class="fa-solid fa-certificate text-warning me-2"></i></span>`;
                li.querySelector('span').appendChild(document.createTextNode(t.title));
                if (t.url) {
                    const link = document.createElement('a');
                    link.href = t.url;
                    link.target = '_blank';
                    link.rel = 'noopener';
                    link.className = 'btn btn-sm btn-outline-secondary py-0 px-2';
                    link.innerHTML = '<i class="fa-solid fa-file-pdf text-danger me-1"></i>PDF';
                    li.appendChild(link);
                }
                ticketList.appendChild(li);
            });
        }

        const cvBtn = document.getElementById('cpCvDownload');
        const noCv = document.getElementById('cpNoCv');
        if (d.cv_url) {
            cvBtn.href = d.cv_url;
            cvBtn.classList.remove('d-none');
            noCv.classList.add('d-none');
        } else {
            cvBtn.classList.add('d-none');
            noCv.classList.remove('d-none');
        }

        profileModal.show();
    }

    document.getElementById('candidateSwipeDeck').addEventListener('click', (e) => {
        const btn = e.target.closest('.inspect-cand-btn');
        if (btn) {
            openCandidateProfile(btn.closest('.hs-swipe-card'));
        }
    });

    initHireSwipeDeck({
        deckId: 'candidateSwipeDeck',
        acceptBtnId: 'empAcceptBtn',
        rejectBtnId: 'empRejectBtn',
        infoBtnId: 'empInfoBtn',
        controlsId: 'empSwipeControls',
        emptyStateId: 'empEmptyState',
        counterBadgeId: 'empDeckCounter',
        endpoint: '<?= BASE_URL ?>/employer/swipe_action.php',
        csrfToken: '<?= e(csrf_token()) ?>',
        getExtraPayload: function () {
            if (!jobSelect || !jobSelect.value) {
                alert('Please post a job first before swiping right on a candidate.');
                return false;
            }
            return { job_id: jobSelect.value };
        },
        onInspect: openCandidateProfile,
        onMatch: function (data) {
            document.getElementById('empMatchText').textContent =
                `You and ${data.partner_name} matched for "${data.job_title}". Both dashboards now share the same Jitsi Meet link!`;
            document.getElementById('empMatchJitsi').href = data.meeting_url;
            matchModal.show();
        }
    });
});
</script>

<?php render_dashboard_end('employer', 'home'); ?>