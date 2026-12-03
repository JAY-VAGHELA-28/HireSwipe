<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/dashboard_layout.php';
require_once __DIR__ . '/../includes/upload_helper.php';
require_once __DIR__ . '/../includes/notifications_panel.php';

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
$industries = $pdo->query('SELECT id, name FROM industries ORDER BY name ASC')->fetchAll();
$allowedEmpTypes = ['Full Time', 'Half Time', 'Casual'];

$stmtCurInd = $pdo->prepare('SELECT industry_id FROM job_seeker_industries WHERE job_seeker_id = ?');
$stmtCurInd->execute([$seekerId]);
$currentIndustryIds = array_map('intval', $stmtCurInd->fetchAll(PDO::FETCH_COLUMN));

$stmtTkt = $pdo->prepare('SELECT * FROM tickets WHERE job_seeker_id = ? ORDER BY id ASC');
$stmtTkt->execute([$seekerId]);
$tickets = $stmtTkt->fetchAll();

$stmtSub = $pdo->prepare('SELECT * FROM subscriptions WHERE user_id = ? ORDER BY id DESC LIMIT 1');
$stmtSub->execute([$userId]);
$subscription = $stmtSub->fetch();

$hasEmployerProfile = has_profile($userId, 'employer');
$section = (string) ($_GET['section'] ?? 'edit');
if (!in_array($section, ['edit', 'notifications'], true)) {
    $section = 'edit';
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form_action'] ?? '') === 'update_seeker_profile') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Security token expired. Please refresh and try again.';
    }

    $fullName        = trim((string) ($_POST['full_name'] ?? ''));
    $phone           = trim((string) ($_POST['phone'] ?? ''));
    $age             = filter_var($_POST['age'] ?? null, FILTER_VALIDATE_INT);
    $nationality     = trim((string) ($_POST['nationality'] ?? ''));
    $qualification   = trim((string) ($_POST['qualification'] ?? ''));
    $workExp         = filter_var($_POST['work_experience_years'] ?? null, FILTER_VALIDATE_INT);
    $expectedSalary  = trim((string) ($_POST['expected_salary'] ?? ''));
    $employmentType  = trim((string) ($_POST['employment_type'] ?? ''));
    $locationAddress = trim((string) ($_POST['location_address'] ?? ''));
    $latitude        = filter_var($_POST['latitude'] ?? null, FILTER_VALIDATE_FLOAT);
    $longitude       = filter_var($_POST['longitude'] ?? null, FILTER_VALIDATE_FLOAT);

    $selectedIndustries = array_values(array_unique(array_map('intval', (array) ($_POST['preferred_industries'] ?? []))));
    $validIndIds = array_map(fn($r) => (int) $r['id'], $industries);
    $selectedIndustries = array_values(array_intersect($selectedIndustries, $validIndIds));

    if (strlen($fullName) < 2) $errors[] = 'Full name must be at least 2 characters.';
    if (!preg_match('/^[0-9+\-\s()]{7,20}$/', $phone)) $errors[] = 'Please enter a valid phone number.';
    if ($age === false || $age < 16 || $age > 85) $errors[] = 'Age must be between 16 and 85.';
    if ($workExp === false || $workExp < 0) $errors[] = 'Please enter valid work experience (0 or higher).';
    if ($age !== false && $workExp !== false && $workExp >= $age) $errors[] = 'Work experience must be strictly less than your age.';
    if ($nationality === '' || $qualification === '' || $expectedSalary === '') $errors[] = 'Please complete nationality, qualification, and expected salary.';
    if (!in_array($employmentType, $allowedEmpTypes, true)) $errors[] = 'Please select a valid employment type.';
    if (count($selectedIndustries) < 1) $errors[] = 'Select at least one preferred industry.';
    if ($locationAddress === '' || $latitude === false || $longitude === false) $errors[] = 'Please confirm your location on the map.';

    $picPath     = $seeker['profile_picture'];
    $cvPath      = $seeker['cv_path'];
    $cvOrigName  = $seeker['cv_original_name'];
    $cvSizeBytes = $seeker['cv_size_bytes'] !== null ? (int) $seeker['cv_size_bytes'] : null;

    $newFiles = [];

    if (empty($errors) && isset($_FILES['profile_picture']) && ($_FILES['profile_picture']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        try {
            $upPic = handle_image_upload($_FILES['profile_picture'], 'profiles', 1048576, true);
            $picPath = $upPic['path'];
            $newFiles['pic'] = $picPath;
        } catch (RuntimeException $e) {
            $errors[] = 'Profile Picture: ' . $e->getMessage();
        }
    }

    if (empty($errors) && isset($_FILES['cv_file']) && ($_FILES['cv_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        try {
            $upCv = handle_pdf_upload($_FILES['cv_file'], 'cvs', 5242880);
            $cvPath = $upCv['path'];
            $cvOrigName = $upCv['original_name'];
            $cvSizeBytes = $upCv['size'];
            $newFiles['cv'] = $cvPath;
        } catch (RuntimeException $e) {
            $errors[] = 'CV Upload: ' . $e->getMessage();
        }
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            $pdo->prepare('UPDATE users SET phone = ? WHERE id = ?')->execute([$phone, $userId]);

            $pdo->prepare(
                'UPDATE job_seeker_profiles
                 SET full_name = ?, age = ?, location_address = ?, latitude = ?, longitude = ?,
                     nationality = ?, qualification = ?, work_experience_years = ?, expected_salary = ?,
                     employment_type = ?, profile_picture = ?, cv_path = ?, cv_original_name = ?, cv_size_bytes = ?
                 WHERE id = ? AND user_id = ?'
            )->execute([
                $fullName, $age, $locationAddress, $latitude, $longitude,
                $nationality, $qualification, $workExp, $expectedSalary,
                $employmentType, $picPath, $cvPath, $cvOrigName, $cvSizeBytes,
                $seekerId, $userId,
            ]);

            $pdo->prepare('DELETE FROM job_seeker_industries WHERE job_seeker_id = ?')->execute([$seekerId]);
            $stmtIndIns = $pdo->prepare('INSERT INTO job_seeker_industries (job_seeker_id, industry_id) VALUES (?, ?)');
            foreach ($selectedIndustries as $indId) {
                $stmtIndIns->execute([$seekerId, $indId]);
            }

            $pdo->commit();

            if (isset($newFiles['pic']) && !empty($seeker['profile_picture']) && $seeker['profile_picture'] !== $picPath) {
                delete_uploaded_file($seeker['profile_picture']);
            }
            if (isset($newFiles['cv']) && !empty($seeker['cv_path']) && $seeker['cv_path'] !== $cvPath) {
                delete_uploaded_file($seeker['cv_path']);
            }

            set_flash('success', 'Your Job Seeker profile has been updated.');
            redirect('jobseeker/profile.php');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            foreach ($newFiles as $nf) delete_uploaded_file($nf);
            error_log('Job Seeker Profile Update Error: ' . $e->getMessage());
            $errors[] = 'Could not save profile changes right now.';
        }
    } else {
        foreach ($newFiles as $nf) delete_uploaded_file($nf);
    }
}

$picUrl = !empty($seeker['profile_picture']) ? BASE_URL . '/' . $seeker['profile_picture'] : '';

render_dashboard_start('job_seeker', 'profile', 'Profile & Settings');
?>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<style>
    .hs-settings-menu .list-group-item {
        border: none;
        border-radius: 10px !important;
        padding: 0.78rem 1rem;
        font-weight: 600;
        font-size: 0.9rem;
        color: var(--hs-text);
        margin-bottom: 0.25rem;
    }
    .hs-settings-menu .list-group-item.active {
        background-color: var(--hs-navy);
        color: #fff;
    }
    .hs-profile-map {
        height: 230px;
        border-radius: 12px;
        border: 1px solid var(--hs-border);
        z-index: 1;
    }
</style>

<div class="row g-4">
    <!-- Left Settings Menu -->
    <div class="col-lg-4">
        <div class="hs-card p-4 mb-3 text-center">
            <?php if ($picUrl): ?>
                <img src="<?= e($picUrl) ?>" alt="<?= e($seeker['full_name']) ?>" class="hs-avatar-lg hs-avatar-circle mx-auto mb-3">
            <?php else: ?>
                <div class="hs-avatar-lg hs-avatar-circle mx-auto mb-3 d-flex align-items-center justify-content-center fw-bold fs-3" style="color: var(--hs-navy);">
                    <?= e(strtoupper(substr($seeker['full_name'], 0, 2))) ?>
                </div>
            <?php endif; ?>
            <h5 class="fw-bold mb-1" style="color: var(--hs-navy);"><?= e($seeker['full_name']) ?></h5>
            <div class="small text-muted mb-2"><?= e($seeker['qualification']) ?> &bull; <?= (int) $seeker['work_experience_years'] ?> yrs exp</div>
            <span class="badge bg-primary-subtle text-primary rounded-pill px-3 py-2">
                Plan: <?= e(ucfirst((string) ($subscription['plan_type'] ?? 'trial'))) ?>
            </span>
        </div>

        <div class="hs-card p-3 hs-settings-menu">
            <div class="list-group list-group-flush">
                <a href="?section=edit" class="list-group-item list-group-item-action <?= $section === 'edit' ? 'active' : '' ?>">
                    <i class="fa-solid fa-pen-to-square fa-fw me-2"></i> 1. Edit Profile
                </a>
                <a href="?section=notifications#notifications" class="list-group-item list-group-item-action <?= $section === 'notifications' ? 'active' : '' ?>">
                    <i class="fa-regular fa-bell fa-fw me-2"></i> 2. Push Notification Settings
                </a>
                <a href="<?= BASE_URL ?>/subscription.php" class="list-group-item list-group-item-action">
                    <i class="fa-solid fa-crown fa-fw me-2 text-warning"></i> 3. Update Plan
                </a>
                <form method="POST" action="<?= BASE_URL ?>/switch-role.php" class="m-0">
                    <?= csrf_field() ?>
                    <input type="hidden" name="target_role" value="employer">
                    <button type="submit" class="list-group-item list-group-item-action w-100 text-start">
                        <i class="fa-solid fa-repeat fa-fw me-2" style="color: var(--hs-orange);"></i>
                        4. Switch User (<?= $hasEmployerProfile ? 'Employer' : 'Create Employer' ?>)
                    </button>
                </form>
                <a href="<?= BASE_URL ?>/logout.php" class="list-group-item list-group-item-action text-danger">
                    <i class="fa-solid fa-right-from-bracket fa-fw me-2"></i> 5. Sign Out
                </a>
            </div>
        </div>
    </div>

    <!-- Right Content Area -->
    <div class="col-lg-8">
        <?php if ($section === 'notifications'): ?>
            <div id="notifications">
                <?php render_notifications_panel($pdo, $userId, 'job_seeker'); ?>
            </div>
        <?php else: ?>
            <div class="hs-card p-4">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div>
                        <h5 class="fw-bold mb-0" style="color: var(--hs-navy);">Edit Job Seeker Profile</h5>
                        <p class="text-muted small mb-0">Update your details, photo, CV, and preferred industries.</p>
                    </div>
                    <a href="<?= BASE_URL ?>/jobseeker/setup.php" class="btn btn-sm btn-outline-secondary rounded-3">
                        <i class="fa-solid fa-certificate me-1"></i> Edit Tickets (<?= count($tickets) ?>)
                    </a>
                </div>

                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger rounded-3 small">
                        <ul class="mb-0 ps-3">
                            <?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form method="POST" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <input type="hidden" name="form_action" value="update_seeker_profile">

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-medium">Full Name</label>
                            <input type="text" name="full_name" class="form-control" value="<?= e($seeker['full_name']) ?>" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-medium">Age</label>
                            <input type="number" name="age" min="16" max="85" class="form-control" value="<?= (int) $seeker['age'] ?>" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-medium">Experience (Yrs)</label>
                            <input type="number" name="work_experience_years" min="0" max="65" class="form-control" value="<?= (int) $seeker['work_experience_years'] ?>" required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-medium">Phone Number</label>
                            <input type="tel" name="phone" class="form-control" value="<?= e($user['phone']) ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-medium">Nationality</label>
                            <input type="text" name="nationality" class="form-control" value="<?= e($seeker['nationality']) ?>" required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-medium">Highest Qualification</label>
                            <input type="text" name="qualification" class="form-control" value="<?= e($seeker['qualification']) ?>" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-medium">Expected Salary</label>
                            <input type="text" name="expected_salary" class="form-control" value="<?= e($seeker['expected_salary']) ?>" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-medium">Employment Type</label>
                            <select name="employment_type" class="form-select" required>
                                <?php foreach ($allowedEmpTypes as $et): ?>
                                    <option value="<?= e($et) ?>" <?= $seeker['employment_type'] === $et ? 'selected' : '' ?>><?= e($et) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label small fw-medium">Update Profile Picture (JPG/PNG, max 1 MB)</label>
                            <input type="file" name="profile_picture" accept=".jpg,.jpeg,.png,image/jpeg,image/png" class="form-control">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-medium">Update CV (PDF, max 5 MB)</label>
                            <input type="file" name="cv_file" accept=".pdf,application/pdf" class="form-control">
                            <?php if (!empty($seeker['cv_path'])): ?>
                                <div class="small mt-1 d-flex justify-content-between align-items-center">
                                    <span class="text-muted text-truncate me-2">
                                        Current: <?= e($seeker['cv_original_name'] ?: 'CV.pdf') ?>
                                        (<?= e(format_bytes((int) ($seeker['cv_size_bytes'] ?? 0))) ?>)
                                    </span>
                                    <a href="<?= BASE_URL ?>/includes/download_cv.php?seeker_id=<?= $seekerId ?>" class="fw-semibold text-decoration-none">Download</a>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="col-12">
                            <label class="form-label small fw-medium">Preferred Industries (At least 1 required)</label>
                            <div class="row g-2">
                                <?php foreach ($industries as $ind): ?>
                                    <div class="col-sm-6">
                                        <label class="d-flex align-items-center gap-2 p-2 border rounded-3 bg-light small">
                                            <input type="checkbox" name="preferred_industries[]" value="<?= (int) $ind['id'] ?>"
                                                   class="form-check-input mt-0"
                                                   <?= in_array((int) $ind['id'], $currentIndustryIds, true) ? 'checked' : '' ?>>
                                            <span><?= e($ind['name']) ?></span>
                                        </label>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <div class="col-12">
                            <label class="form-label small fw-medium">Location</label>
                            <div class="input-group mb-2">
                                <input type="text" name="location_address" id="jsp_location" class="form-control" value="<?= e($seeker['location_address']) ?>" required>
                                <button type="button" class="btn btn-hs-navy" id="jspMapSearch"><i class="fa-solid fa-magnifying-glass"></i></button>
                                <button type="button" class="btn btn-outline-secondary" id="jspMapLocate"><i class="fa-solid fa-location-crosshairs"></i></button>
                            </div>
                            <div id="jspMap" class="hs-profile-map mb-1"></div>
                            <input type="hidden" name="latitude" id="jsp_lat" value="<?= e((string) $seeker['latitude']) ?>">
                            <input type="hidden" name="longitude" id="jsp_lng" value="<?= e((string) $seeker['longitude']) ?>">
                            <div class="small text-muted" id="jspCoords"></div>
                        </div>

                        <div class="col-12 pt-2">
                            <button type="submit" class="btn btn-hs-primary px-4">
                                <i class="fa-solid fa-floppy-disk me-1"></i> Save Profile Changes
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($section === 'edit'): ?>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script src="<?= BASE_URL ?>/assets/js/map-picker.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    initHireSwipeMap({
        mapId: 'jspMap',
        addressInputId: 'jsp_location',
        latInputId: 'jsp_lat',
        lngInputId: 'jsp_lng',
        searchBtnId: 'jspMapSearch',
        locateBtnId: 'jspMapLocate',
        coordsBadgeId: 'jspCoords'
    });
});
</script>
<?php endif; ?>

<script>
if (window.location.hash === '#notifications' && !window.location.search.includes('section=notifications')) {
    window.location.replace('?section=notifications#notifications');
}
</script>

<?php render_dashboard_end('job_seeker', 'profile'); ?>