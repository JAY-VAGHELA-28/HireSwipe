<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/dashboard_layout.php';
require_once __DIR__ . '/../includes/upload_helper.php';
require_once __DIR__ . '/../includes/notifications_panel.php';

$user = require_role('employer');
$userId = (int) $user['id'];
$pdo = getDB();

$stmtEmp = $pdo->prepare(
    'SELECT ep.*, ind.name AS industry_name
     FROM employer_profiles ep
     LEFT JOIN industries ind ON ind.id = ep.industry_id
     WHERE ep.user_id = ? AND ep.is_completed = 1
     LIMIT 1'
);
$stmtEmp->execute([$userId]);
$employer = $stmtEmp->fetch();

if (!$employer) {
    redirect('employer/setup.php');
}

$industries = $pdo->query('SELECT id, name FROM industries ORDER BY name ASC')->fetchAll();
$allowedEmpTypes = ['Full Time', 'Part Time', 'Internship'];

// Fetch active subscription status for Update Plan menu badge
$stmtSub = $pdo->prepare('SELECT * FROM subscriptions WHERE user_id = ? ORDER BY id DESC LIMIT 1');
$stmtSub->execute([$userId]);
$subscription = $stmtSub->fetch();

$hasSeekerProfile = has_profile($userId, 'job_seeker');
$section = (string) ($_GET['section'] ?? 'edit');
if (!in_array($section, ['edit', 'notifications'], true)) {
    $section = 'edit';
}

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['form_action'] ?? '') === 'update_employer_profile') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Security token expired. Please refresh and try again.';
    }

    $companyName     = trim((string) ($_POST['company_name'] ?? ''));
    $phone           = trim((string) ($_POST['phone'] ?? ''));
    $locationAddress = trim((string) ($_POST['location_address'] ?? ''));
    $latitude        = filter_var($_POST['latitude'] ?? null, FILTER_VALIDATE_FLOAT);
    $longitude       = filter_var($_POST['longitude'] ?? null, FILTER_VALIDATE_FLOAT);
    $industryId      = (int) ($_POST['industry_id'] ?? 0);
    $position        = trim((string) ($_POST['position'] ?? ''));
    $employmentType  = trim((string) ($_POST['employment_type'] ?? ''));
    $salaryRange     = trim((string) ($_POST['salary_range'] ?? ''));
    $jobDetails      = trim((string) ($_POST['job_details'] ?? ''));

    if (strlen($companyName) < 2) $errors[] = 'Company name must be at least 2 characters.';
    if (!preg_match('/^[0-9+\-\s()]{7,20}$/', $phone)) $errors[] = 'Please enter a valid phone number.';
    if ($locationAddress === '' || $latitude === false || $longitude === false) $errors[] = 'Please confirm your company location on the map.';
    if (!in_array($employmentType, $allowedEmpTypes, true)) $errors[] = 'Invalid employment type.';
    if ($position === '' || $salaryRange === '' || strlen($jobDetails) < 15) $errors[] = 'Please complete position, salary range, and company details.';

    $logoPath = $employer['company_logo'];
    $newLogoUploaded = false;

    if (empty($errors) && isset($_FILES['company_logo']) && ($_FILES['company_logo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        try {
            $uploaded = handle_image_upload($_FILES['company_logo'], 'company_logos', 2097152, true);
            $logoPath = $uploaded['path'];
            $newLogoUploaded = true;
        } catch (RuntimeException $e) {
            $errors[] = $e->getMessage();
        }
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            $pdo->prepare('UPDATE users SET phone = ? WHERE id = ?')->execute([$phone, $userId]);

            $pdo->prepare(
                'UPDATE employer_profiles
                 SET company_name = ?, location_address = ?, latitude = ?, longitude = ?,
                     industry_id = ?, position = ?, employment_type = ?, salary_range = ?,
                     job_details = ?, company_logo = ?
                 WHERE user_id = ?'
            )->execute([
                $companyName, $locationAddress, $latitude, $longitude,
                $industryId, $position, $employmentType, $salaryRange,
                $jobDetails, $logoPath, $userId,
            ]);

            $pdo->commit();

            if ($newLogoUploaded && !empty($employer['company_logo']) && $employer['company_logo'] !== $logoPath) {
                delete_uploaded_file($employer['company_logo']);
            }

            set_flash('success', 'Employer profile updated successfully.');
            redirect('employer/profile.php');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            if ($newLogoUploaded) delete_uploaded_file($logoPath);
            error_log('Employer Profile Update Error: ' . $e->getMessage());
            $errors[] = 'Unable to update profile right now.';
        }
    }
}

$logoUrl = !empty($employer['company_logo']) ? BASE_URL . '/' . $employer['company_logo'] : '';

render_dashboard_start('employer', 'profile', 'Company Profile & Settings');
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
            <?php if ($logoUrl): ?>
                <img src="<?= e($logoUrl) ?>" alt="<?= e($employer['company_name']) ?>" class="hs-avatar-lg mx-auto mb-3">
            <?php else: ?>
                <div class="hs-avatar-lg mx-auto mb-3 d-flex align-items-center justify-content-center fw-bold fs-3" style="color: var(--hs-navy);">
                    <?= e(strtoupper(substr($employer['company_name'], 0, 2))) ?>
                </div>
            <?php endif; ?>
            <h5 class="fw-bold mb-1" style="color: var(--hs-navy);"><?= e($employer['company_name']) ?></h5>
            <div class="small text-muted mb-2"><?= e($employer['industry_name'] ?: 'Employer') ?> &bull; <?= e($employer['position']) ?></div>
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
                    <input type="hidden" name="target_role" value="job_seeker">
                    <button type="submit" class="list-group-item list-group-item-action w-100 text-start">
                        <i class="fa-solid fa-repeat fa-fw me-2" style="color: var(--hs-orange);"></i>
                        4. Switch User (<?= $hasSeekerProfile ? 'Job Seeker' : 'Create Job Seeker' ?>)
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
                <?php render_notifications_panel($pdo, $userId, 'employer'); ?>
            </div>
        <?php else: ?>
            <div class="hs-card p-4">
                <h5 class="fw-bold mb-1" style="color: var(--hs-navy);">Edit Company Profile</h5>
                <p class="text-muted small mb-4">Keep your company details and logo up to date across all job listings.</p>

                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger rounded-3 small">
                        <ul class="mb-0 ps-3">
                            <?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <form method="POST" enctype="multipart/form-data">
                    <?= csrf_field() ?>
                    <input type="hidden" name="form_action" value="update_employer_profile">

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-medium">Company Name</label>
                            <input type="text" name="company_name" class="form-control" value="<?= e($employer['company_name']) ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-medium">Account Email (Read-only)</label>
                            <input type="email" class="form-control bg-light text-muted" value="<?= e($user['email']) ?>" readonly disabled>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-medium">Phone Number</label>
                            <input type="tel" name="phone" class="form-control" value="<?= e($user['phone']) ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-medium">Industry</label>
                            <select name="industry_id" class="form-select" required>
                                <?php foreach ($industries as $ind): ?>
                                    <option value="<?= (int) $ind['id'] ?>" <?= (int) $employer['industry_id'] === (int) $ind['id'] ? 'selected' : '' ?>>
                                        <?= e($ind['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-medium">Position / Role</label>
                            <input type="text" name="position" class="form-control" value="<?= e($employer['position']) ?>" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-medium">Employment Type</label>
                            <select name="employment_type" class="form-select" required>
                                <?php foreach ($allowedEmpTypes as $et): ?>
                                    <option value="<?= e($et) ?>" <?= $employer['employment_type'] === $et ? 'selected' : '' ?>><?= e($et) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-medium">Salary Range</label>
                            <input type="text" name="salary_range" class="form-control" value="<?= e($employer['salary_range']) ?>" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-medium">Company Logo (JPG or PNG, optional replacement)</label>
                            <input type="file" name="company_logo" accept=".jpg,.jpeg,.png,image/jpeg,image/png" class="form-control">
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-medium">Company Location</label>
                            <div class="input-group mb-2">
                                <input type="text" name="location_address" id="ep_location" class="form-control" value="<?= e($employer['location_address']) ?>" required>
                                <button type="button" class="btn btn-hs-navy" id="epMapSearch"><i class="fa-solid fa-magnifying-glass"></i></button>
                                <button type="button" class="btn btn-outline-secondary" id="epMapLocate"><i class="fa-solid fa-location-crosshairs"></i></button>
                            </div>
                            <div id="epMap" class="hs-profile-map mb-1"></div>
                            <input type="hidden" name="latitude" id="ep_lat" value="<?= e((string) $employer['latitude']) ?>">
                            <input type="hidden" name="longitude" id="ep_lng" value="<?= e((string) $employer['longitude']) ?>">
                            <div class="small text-muted" id="epCoords"></div>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-medium">Company &amp; Role Details</label>
                            <textarea name="job_details" rows="4" class="form-control" required><?= e($employer['job_details']) ?></textarea>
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
        mapId: 'epMap',
        addressInputId: 'ep_location',
        latInputId: 'ep_lat',
        lngInputId: 'ep_lng',
        searchBtnId: 'epMapSearch',
        locateBtnId: 'epMapLocate',
        coordsBadgeId: 'epCoords'
    });
});
</script>
<?php endif; ?>

<script>
// Auto-switch to notifications section if user clicked the topbar Notification Bell (#notifications)
if (window.location.hash === '#notifications' && !window.location.search.includes('section=notifications')) {
    window.location.replace('?section=notifications#notifications');
}
</script>

<?php render_dashboard_end('employer', 'profile'); ?>