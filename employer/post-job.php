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

$allowedEmpTypes = ['Full Time', 'Part Time', 'Internship', 'Casual'];
$allowedJobTypes = ['Full Time', 'Part Time', 'Casual', 'Contract', 'Temporary', 'Internship', 'Volunteer', 'Other'];
$allowedWorkplaceTypes = ['Remote', 'Hybrid', 'On-site'];

$errors = [];
$editingJob = null;

// Handle Soft Delete
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form_action'] ?? '') === 'delete_job') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('danger', 'Invalid security token.');
        redirect('employer/post-job.php');
    }

    $deleteId = filter_input(INPUT_POST, 'job_id', FILTER_VALIDATE_INT);
    if ($deleteId && $deleteId > 0) {
        $stmtDel = $pdo->prepare(
            'UPDATE jobs SET is_deleted = 1, deleted_at = NOW() WHERE id = ? AND employer_id = ? AND is_deleted = 0'
        );
        $stmtDel->execute([$deleteId, $employerId]);

        if ($stmtDel->rowCount() > 0) {
            set_flash('success', 'Job deleted successfully. It will no longer appear to job seekers.');
        } else {
            set_flash('warning', 'Job not found or already deleted.');
        }
    }
    redirect('employer/post-job.php');
}

// Load job for editing if requested
$editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT);
if ($editId && $editId > 0) {
    $stmtEdit = $pdo->prepare('SELECT * FROM jobs WHERE id = ? AND employer_id = ? AND is_deleted = 0 LIMIT 1');
    $stmtEdit->execute([$editId, $employerId]);
    $editingJob = $stmtEdit->fetch() ?: null;
    if (!$editingJob) {
        set_flash('warning', 'Requested job could not be found.');
        redirect('employer/post-job.php');
    }
}

// Handle Create / Update Job
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form_action'] ?? '') === 'save_job') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Security token expired. Please refresh and try again.';
    }

    $jobId           = filter_input(INPUT_POST, 'job_id', FILTER_VALIDATE_INT) ?: 0;
    $title           = trim((string) ($_POST['title'] ?? ''));
    $employmentType  = trim((string) ($_POST['employment_type'] ?? ''));
    $requiredExp     = trim((string) ($_POST['required_experience'] ?? ''));
    $expectedSalary  = trim((string) ($_POST['expected_salary'] ?? ''));
    $locationAddress = trim((string) ($_POST['location_address'] ?? ''));
    $latitude        = filter_var($_POST['latitude'] ?? null, FILTER_VALIDATE_FLOAT);
    $longitude       = filter_var($_POST['longitude'] ?? null, FILTER_VALIDATE_FLOAT);
    $jobType         = trim((string) ($_POST['job_type'] ?? ''));
    $workplaceType   = trim((string) ($_POST['workplace_type'] ?? ''));
    $description     = trim((string) ($_POST['description'] ?? ''));

    if (strlen($title) < 3) {
        $errors[] = 'Please enter a valid Job Title (minimum 3 characters).';
    }
    if (!in_array($employmentType, $allowedEmpTypes, true)) {
        $errors[] = 'Please select a valid Employment Type.';
    }
    if ($requiredExp === '') {
        $errors[] = 'Please specify Required Experience.';
    }
    if ($expectedSalary === '') {
        $errors[] = 'Please provide an Expected Salary.';
    }
    if ($locationAddress === '' || $latitude === false || $longitude === false) {
        $errors[] = 'Please select the Job Location on the map.';
    }
    if (!in_array($jobType, $allowedJobTypes, true)) {
        $errors[] = 'Please choose a valid Job Type.';
    }
    if (!in_array($workplaceType, $allowedWorkplaceTypes, true)) {
        $errors[] = 'Please choose a valid Workplace Type.';
    }
    if (strlen($description) < 20) {
        $errors[] = 'Job Description must be at least 20 characters.';
    }

    if (empty($errors)) {
        if ($jobId > 0) {
            $stmtUpd = $pdo->prepare(
                'UPDATE jobs
                 SET title = ?, employment_type = ?, required_experience = ?, expected_salary = ?,
                     location_address = ?, latitude = ?, longitude = ?, job_type = ?, workplace_type = ?, description = ?
                 WHERE id = ? AND employer_id = ? AND is_deleted = 0'
            );
            $stmtUpd->execute([
                $title, $employmentType, $requiredExp, $expectedSalary,
                $locationAddress, $latitude, $longitude, $jobType, $workplaceType, $description,
                $jobId, $employerId,
            ]);
            set_flash('success', 'Job updated successfully.');
        } else {
            $stmtIns = $pdo->prepare(
                'INSERT INTO jobs
                 (employer_id, title, employment_type, required_experience, expected_salary, location_address, latitude, longitude, job_type, workplace_type, description)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmtIns->execute([
                $employerId, $title, $employmentType, $requiredExp, $expectedSalary,
                $locationAddress, $latitude, $longitude, $jobType, $workplaceType, $description,
            ]);
            set_flash('success', 'Job posted successfully! It is now live in the Job Seeker swipe deck.');
        }
        redirect('employer/post-job.php');
    }
}

// Fetch employer's active jobs
$stmtJobs = $pdo->prepare(
    'SELECT j.*,
            (SELECT COUNT(*) FROM applications a WHERE a.job_id = j.id) AS applicant_count
     FROM jobs j
     WHERE j.employer_id = ? AND j.is_deleted = 0
     ORDER BY j.created_at DESC'
);
$stmtJobs->execute([$employerId]);
$myJobs = $stmtJobs->fetchAll();

$val = function (string $key, string $default = '') use ($editingJob): string {
    if (isset($_POST[$key])) {
        return (string) $_POST[$key];
    }
    if ($editingJob && isset($editingJob[$key])) {
        return (string) $editingJob[$key];
    }
    return $default;
};

render_dashboard_start('employer', 'post', $editingJob ? 'Edit Job Opening' : 'Post a New Job');
?>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<style>
    .hs-post-map { height: 260px; border-radius: 12px; border: 1px solid var(--hs-border); z-index: 1; }
</style>

<div class="row g-4">
    <!-- Left Column: Job Posting Form -->
    <div class="col-xl-7">
        <div class="hs-card p-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                    <h5 class="fw-bold mb-0" style="color: var(--hs-navy);">
                        <?= $editingJob ? 'Edit Job Posting' : 'Create Job Posting' ?>
                    </h5>
                    <p class="text-muted small mb-0">Fill in role details and pin the job location on the map.</p>
                </div>
                <?php if ($editingJob): ?>
                    <a href="<?= BASE_URL ?>/employer/post-job.php" class="btn btn-sm btn-outline-secondary rounded-3">Cancel Edit</a>
                <?php endif; ?>
            </div>

            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger rounded-3 small">
                    <ul class="mb-0 ps-3">
                        <?php foreach ($errors as $err): ?>
                            <li><?= e($err) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="POST" action="" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="form_action" value="save_job">
                <input type="hidden" name="job_id" value="<?= (int) ($editingJob['id'] ?? ($_POST['job_id'] ?? 0)) ?>">

                <div class="row g-3">
                    <!-- Non-editable Company Name -->
                    <div class="col-md-6">
                        <label class="form-label fw-medium small">Company Name (Locked)</label>
                        <input type="text" class="form-control bg-light text-muted" value="<?= e($employer['company_name']) ?>" readonly disabled>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-medium small">Job Title <span class="text-danger">*</span></label>
                        <input type="text" name="title" class="form-control" value="<?= e($val('title')) ?>" placeholder="e.g., Senior PHP Developer" required>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label fw-medium small">Employment Type <span class="text-danger">*</span></label>
                        <select name="employment_type" class="form-select" required>
                            <?php foreach ($allowedEmpTypes as $et): ?>
                                <option value="<?= e($et) ?>" <?= $val('employment_type', 'Full Time') === $et ? 'selected' : '' ?>><?= e($et) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label fw-medium small">Job Type <span class="text-danger">*</span></label>
                        <select name="job_type" class="form-select" required>
                            <?php foreach ($allowedJobTypes as $jt): ?>
                                <option value="<?= e($jt) ?>" <?= $val('job_type', 'Full Time') === $jt ? 'selected' : '' ?>><?= e($jt) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label fw-medium small">Workplace Type <span class="text-danger">*</span></label>
                        <select name="workplace_type" class="form-select" required>
                            <?php foreach ($allowedWorkplaceTypes as $wt): ?>
                                <option value="<?= e($wt) ?>" <?= $val('workplace_type', 'On-site') === $wt ? 'selected' : '' ?>><?= e($wt) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-medium small">Required Experience <span class="text-danger">*</span></label>
                        <input type="text" name="required_experience" class="form-control" value="<?= e($val('required_experience')) ?>" placeholder="e.g., 2-4 Years" required>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-medium small">Expected Salary <span class="text-danger">*</span></label>
                        <input type="text" name="expected_salary" class="form-control" value="<?= e($val('expected_salary')) ?>" placeholder="e.g., ₹6,50,000 - ₹9,00,000 / yr" required>
                    </div>

                    <div class="col-12">
                        <label class="form-label fw-medium small">Job Location (Map Selection) <span class="text-danger">*</span></label>
                        <div class="input-group mb-2">
                            <input type="text" name="location_address" id="job_location_address" class="form-control"
                                   value="<?= e($val('location_address', (string) $employer['location_address'])) ?>"
                                   placeholder="Search location or click map" required>
                            <button type="button" class="btn btn-hs-navy" id="jobMapSearchBtn"><i class="fa-solid fa-magnifying-glass"></i></button>
                            <button type="button" class="btn btn-outline-secondary" id="jobMapLocateBtn"><i class="fa-solid fa-location-crosshairs"></i></button>
                        </div>
                        <div id="jobMap" class="hs-post-map mb-1"></div>
                        <input type="hidden" name="latitude" id="job_latitude" value="<?= e($val('latitude', (string) $employer['latitude'])) ?>">
                        <input type="hidden" name="longitude" id="job_longitude" value="<?= e($val('longitude', (string) $employer['longitude'])) ?>">
                        <div class="small text-muted" id="jobCoordsBadge">Pin coordinates ready</div>
                    </div>

                    <div class="col-12">
                        <label class="form-label fw-medium small">Job Description <span class="text-danger">*</span></label>
                        <textarea name="description" rows="5" class="form-control" placeholder="Outline responsibilities, required skills, and benefits..." required><?= e($val('description')) ?></textarea>
                    </div>

                    <div class="col-12 pt-2">
                        <button type="submit" class="btn btn-hs-primary px-4">
                            <i class="fa-solid <?= $editingJob ? 'fa-floppy-disk' : 'fa-paper-plane' ?> me-1"></i>
                            <?= $editingJob ? 'Save Job Changes' : 'Publish Job' ?>
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Right Column: Employer's Active Jobs -->
    <div class="col-xl-5">
        <div class="hs-card p-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="fw-bold mb-0" style="color: var(--hs-navy);">Your Active Jobs (<?= count($myJobs) ?>)</h5>
            </div>

            <?php if (empty($myJobs)): ?>
                <div class="hs-empty-state py-4">
                    <div class="hs-empty-icon"><i class="fa-solid fa-briefcase"></i></div>
                    <h6 class="fw-bold">No active jobs yet</h6>
                    <p class="text-muted small mb-0">Post your first opening using the form to start matching with candidates.</p>
                </div>
            <?php else: ?>
                <div class="d-grid gap-3">
                    <?php foreach ($myJobs as $job): ?>
                        <div class="border rounded-3 p-3 bg-white">
                            <div class="d-flex justify-content-between align-items-start gap-2">
                                <div>
                                    <h6 class="fw-bold mb-1" style="color: var(--hs-navy);"><?= e($job['title']) ?></h6>
                                    <div class="small text-muted mb-2">
                                        <?= e($job['job_type']) ?> &bull; <?= e($job['workplace_type']) ?> &bull; <?= e($job['expected_salary']) ?>
                                    </div>
                                </div>
                                <span class="badge bg-primary-subtle text-primary rounded-pill">
                                    <?= (int) $job['applicant_count'] ?> Applied
                                </span>
                            </div>
                            <div class="small text-muted mb-3">
                                <i class="fa-solid fa-location-dot text-danger me-1"></i><?= e($job['location_address']) ?>
                            </div>
                            <div class="d-flex gap-2">
                                <a href="<?= BASE_URL ?>/employer/post-job.php?edit=<?= (int) $job['id'] ?>" class="btn btn-sm btn-outline-primary rounded-3">
                                    <i class="fa-solid fa-pen me-1"></i> Edit
                                </a>
                                <button type="button"
                                        class="btn btn-sm btn-outline-danger rounded-3 delete-job-trigger"
                                        data-job-id="<?= (int) $job['id'] ?>"
                                        data-job-title="<?= e($job['title']) ?>"
                                        data-bs-toggle="modal"
                                        data-bs-target="#deleteJobModal">
                                    <i class="fa-solid fa-trash-can me-1"></i> Delete
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Soft Delete Confirmation Modal -->
<div class="modal fade" id="deleteJobModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold text-danger"><i class="fa-solid fa-triangle-exclamation me-2"></i>Delete Job Opening?</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted mb-0">
                    Are you sure you want to remove <strong id="deleteJobTitleLabel"></strong>? This job will be archived and hidden from all job seekers.
                </p>
            </div>
            <div class="modal-footer border-0">
                <button type="button" class="btn btn-outline-secondary rounded-3" data-bs-dismiss="modal">Cancel</button>
                <form method="POST" action="">
                    <?= csrf_field() ?>
                    <input type="hidden" name="form_action" value="delete_job">
                    <input type="hidden" name="job_id" id="deleteJobIdInput" value="">
                    <button type="submit" class="btn btn-danger rounded-3">Yes, Delete Job</button>
                </form>
            </div>
        </div>
    </div>
</div>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script src="<?= BASE_URL ?>/assets/js/map-picker.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    initHireSwipeMap({
        mapId: 'jobMap',
        addressInputId: 'job_location_address',
        latInputId: 'job_latitude',
        lngInputId: 'job_longitude',
        searchBtnId: 'jobMapSearchBtn',
        locateBtnId: 'jobMapLocateBtn',
        coordsBadgeId: 'jobCoordsBadge'
    });

    document.querySelectorAll('.delete-job-trigger').forEach((btn) => {
        btn.addEventListener('click', () => {
            document.getElementById('deleteJobIdInput').value = btn.dataset.jobId;
            document.getElementById('deleteJobTitleLabel').textContent = btn.dataset.jobTitle;
        });
    });
});
</script>

<?php render_dashboard_end('employer', 'post'); ?>