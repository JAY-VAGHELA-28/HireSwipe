<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/upload_helper.php';

$user = require_auth();
$userId = (int) $user['id'];
$pdo = getDB();

// Ensure active role is set to employer when entering this wizard
if ($user['active_role'] !== 'employer') {
    $pdo->prepare("UPDATE users SET active_role = 'employer' WHERE id = ?")->execute([$userId]);
}

// Fetch existing profile (if revisiting) & industries
$stmtProfile = $pdo->prepare('SELECT * FROM employer_profiles WHERE user_id = ? LIMIT 1');
$stmtProfile->execute([$userId]);
$existing = $stmtProfile->fetch() ?: [];

$industries = $pdo->query('SELECT id, name FROM industries ORDER BY name ASC')->fetchAll();
$allowedEmpTypes = ['Full Time', 'Part Time', 'Internship'];

$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Security token expired. Please refresh and submit again.';
    }

    $companyName     = trim((string) ($_POST['company_name'] ?? ''));
    $locationAddress = trim((string) ($_POST['location_address'] ?? ''));
    $latitude        = filter_var($_POST['latitude'] ?? null, FILTER_VALIDATE_FLOAT);
    $longitude       = filter_var($_POST['longitude'] ?? null, FILTER_VALIDATE_FLOAT);
    $industryId      = (int) ($_POST['industry_id'] ?? 0);
    $position        = trim((string) ($_POST['position'] ?? ''));
    $employmentType  = trim((string) ($_POST['employment_type'] ?? ''));
    $salaryRange     = trim((string) ($_POST['salary_range'] ?? ''));
    $jobDetails      = trim((string) ($_POST['job_details'] ?? ''));

    // Server-side validation across all 8 steps
    if (strlen($companyName) < 2) {
        $errors[] = 'Step 1: Please enter a valid company name.';
    }
    if ($locationAddress === '' || $latitude === false || $longitude === false) {
        $errors[] = 'Step 2: Please select your company location on the map.';
    }
    $validIndustryIds = array_map(fn($row) => (int) $row['id'], $industries);
    if (!in_array($industryId, $validIndustryIds, true)) {
        $errors[] = 'Step 3: Please choose a valid industry.';
    }
    if (strlen($position) < 2) {
        $errors[] = 'Step 4: Please specify the hiring position or role.';
    }
    if (!in_array($employmentType, $allowedEmpTypes, true)) {
        $errors[] = 'Step 5: Please select a valid employment type.';
    }
    if ($salaryRange === '') {
        $errors[] = 'Step 6: Please provide a salary range.';
    }
    if (strlen($jobDetails) < 15) {
        $errors[] = 'Step 7: Please provide job details (at least 15 characters).';
    }

    $logoPath = $existing['company_logo'] ?? null;
    $newLogoUploaded = false;

    if (empty($errors)) {
        $hasNewLogo = isset($_FILES['company_logo']) && ($_FILES['company_logo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;

        if (!$hasNewLogo && empty($logoPath)) {
            $errors[] = 'Step 8: Please upload your company logo (JPG or PNG).';
        } elseif ($hasNewLogo) {
            try {
                $uploaded = handle_image_upload($_FILES['company_logo'], 'company_logos', 2097152, true);
                $logoPath = $uploaded['path'];
                $newLogoUploaded = true;
            } catch (RuntimeException $e) {
                $errors[] = 'Step 8: ' . $e->getMessage();
            }
        }
    }

    if (empty($errors)) {
        try {
            $sql = "INSERT INTO employer_profiles
                    (user_id, company_name, location_address, latitude, longitude, industry_id, position, employment_type, salary_range, job_details, company_logo, is_completed)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)
                    ON DUPLICATE KEY UPDATE
                        company_name = VALUES(company_name),
                        location_address = VALUES(location_address),
                        latitude = VALUES(latitude),
                        longitude = VALUES(longitude),
                        industry_id = VALUES(industry_id),
                        position = VALUES(position),
                        employment_type = VALUES(employment_type),
                        salary_range = VALUES(salary_range),
                        job_details = VALUES(job_details),
                        company_logo = VALUES(company_logo),
                        is_completed = 1";

            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                $userId,
                $companyName,
                $locationAddress,
                $latitude,
                $longitude,
                $industryId,
                $position,
                $employmentType,
                $salaryRange,
                $jobDetails,
                $logoPath,
            ]);

            if ($newLogoUploaded && !empty($existing['company_logo']) && $existing['company_logo'] !== $logoPath) {
                delete_uploaded_file($existing['company_logo']);
            }

            set_flash('success', 'Employer profile completed! Welcome to your Employer Dashboard.');
            redirect('employer/dashboard.php');
        } catch (Throwable $e) {
            if ($newLogoUploaded) {
                delete_uploaded_file($logoPath);
            }
            error_log('Employer Setup Error: ' . $e->getMessage());
            $errors[] = 'Could not save your employer profile. Please try again.';
        }
    }
}

$val = fn(string $key, string $default = ''): string => (string) ($_POST[$key] ?? ($existing[$key] ?? $default));

$pageTitle = 'Employer Setup Wizard — HireSwipe';
require_once __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/wizard.css">

<div class="hs-wizard-wrapper">
    <div class="hs-wizard-card">
        <div class="hs-wizard-header">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <span class="badge bg-warning text-dark fw-semibold mb-1">Employer Onboarding</span>
                    <h5 class="fw-bold mb-0">Set Up Your Company Profile</h5>
                </div>
                <span class="small fw-semibold opacity-75" id="empStepCounter">Step 1 of 8</span>
            </div>
            <div class="hs-progress-track">
                <div class="hs-progress-fill" id="empProgressBar" style="width: 12.5%;"></div>
            </div>
        </div>

        <form method="POST" enctype="multipart/form-data" id="employerWizardForm" novalidate>
            <?= csrf_field() ?>

            <div class="hs-wizard-body">
                <?php if (!empty($errors)): ?>
                    <div class="alert alert-danger rounded-3 small mb-4">
                        <ul class="mb-0 ps-3">
                            <?php foreach ($errors as $err): ?>
                                <li><?= e($err) ?></li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>

                <div id="clientErrorAlert" class="alert alert-danger rounded-3 small d-none mb-4"></div>

                <!-- STEP 1: Company Name -->
                <div class="wizard-step active" data-step="1">
                    <h4 class="hs-step-title">What is your company name?</h4>
                    <p class="hs-step-subtitle">This appears on your job cards and cannot be altered inside individual job postings.</p>
                    <label class="form-label fw-medium small">Company Name</label>
                    <input type="text" name="company_name" id="company_name" class="form-control form-control-lg"
                           value="<?= e($val('company_name')) ?>" placeholder="e.g., Apex Cloud Systems Pvt. Ltd." required>
                </div>

                <!-- STEP 2: Company Location -->
                <div class="wizard-step" data-step="2">
                    <h4 class="hs-step-title">Where is your company located?</h4>
                    <p class="hs-step-subtitle">Search your address or click/drag the pin on the map to record exact coordinates.</p>

                    <div class="input-group mb-2">
                        <input type="text" name="location_address" id="emp_location_address" class="form-control"
                               value="<?= e($val('location_address')) ?>" placeholder="Search city, area, or office address" required>
                        <button type="button" class="btn btn-hs-navy" id="empMapSearchBtn" title="Search location">
                            <i class="fa-solid fa-magnifying-glass"></i>
                        </button>
                        <button type="button" class="btn btn-outline-secondary" id="empMapLocateBtn" title="Use my current location">
                            <i class="fa-solid fa-location-crosshairs"></i>
                        </button>
                    </div>

                    <div id="empMap" class="hs-map-box mb-2"></div>
                    <input type="hidden" name="latitude" id="emp_latitude" value="<?= e($val('latitude', '23.0225050')) ?>">
                    <input type="hidden" name="longitude" id="emp_longitude" value="<?= e($val('longitude', '72.5713621')) ?>">
                    <div class="small text-muted d-flex align-items-center gap-2">
                        <i class="fa-solid fa-map-pin text-danger"></i>
                        <span id="empCoordsBadge">Click on the map to pin coordinates</span>
                    </div>
                </div>

                <!-- STEP 3: Industry -->
                <div class="wizard-step" data-step="3">
                    <h4 class="hs-step-title">Which industry do you operate in?</h4>
                    <p class="hs-step-subtitle">Helps match your openings with job seekers targeting your sector.</p>
                    <label class="form-label fw-medium small">Primary Industry</label>
                    <select name="industry_id" id="industry_id" class="form-select form-select-lg" required>
                        <option value="">-- Select Industry --</option>
                        <?php foreach ($industries as $ind): ?>
                            <option value="<?= (int) $ind['id'] ?>" <?= ((int) $val('industry_id') === (int) $ind['id']) ? 'selected' : '' ?>>
                                <?= e($ind['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- STEP 4: Position -->
                <div class="wizard-step" data-step="4">
                    <h4 class="hs-step-title">What position are you hiring for (or your role)?</h4>
                    <p class="hs-step-subtitle">Example: Senior PHP Developer, Operations Manager, or Talent Acquisition Lead.</p>
                    <label class="form-label fw-medium small">Position Title</label>
                    <input type="text" name="position" id="position" class="form-control form-control-lg"
                           value="<?= e($val('position')) ?>" placeholder="e.g., Full Stack Developer" required>
                </div>

                <!-- STEP 5: Employment Type -->
                <div class="wizard-step" data-step="5">
                    <h4 class="hs-step-title">Select primary employment type</h4>
                    <p class="hs-step-subtitle">Choose how your company primarily hires talent.</p>
                    <div class="d-grid gap-3">
                        <?php foreach ($allowedEmpTypes as $type): ?>
                            <label class="hs-option-tile">
                                <input type="radio" name="employment_type" value="<?= e($type) ?>" class="form-check-input mt-0"
                                       <?= ($val('employment_type') === $type) ? 'checked' : '' ?> required>
                                <span><?= e($type) ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- STEP 6: Salary -->
                <div class="wizard-step" data-step="6">
                    <h4 class="hs-step-title">What is the typical salary range?</h4>
                    <p class="hs-step-subtitle">Transparent compensation improves swipe-right engagement from qualified candidates.</p>
                    <label class="form-label fw-medium small">Salary Range</label>
                    <input type="text" name="salary_range" id="salary_range" class="form-control form-control-lg"
                           value="<?= e($val('salary_range')) ?>" placeholder="e.g., ₹6,00,000 - ₹9,00,000 / year" required>
                </div>

                <!-- STEP 7: Job Details -->
                <div class="wizard-step" data-step="7">
                    <h4 class="hs-step-title">Share company &amp; role details</h4>
                    <p class="hs-step-subtitle">Briefly describe your team culture, core responsibilities, and what you look for in candidates.</p>
                    <label class="form-label fw-medium small">Job / Company Details</label>
                    <textarea name="job_details" id="job_details" rows="5" class="form-control"
                              placeholder="Describe your company mission, workplace expectations, and primary roles..." required><?= e($val('job_details')) ?></textarea>
                </div>

                <!-- STEP 8: Company Logo -->
                <div class="wizard-step" data-step="8">
                    <h4 class="hs-step-title">Upload your company logo</h4>
                    <p class="hs-step-subtitle">JPG or PNG format (recommended square logo, max 2 MB).</p>

                    <label class="hs-dropzone d-block" for="company_logo">
                        <input type="file" name="company_logo" id="company_logo" accept=".jpg,.jpeg,.png,image/jpeg,image/png" class="d-none">
                        <div id="logoPreviewWrap" class="mb-3 <?= empty($existing['company_logo']) ? 'd-none' : '' ?>">
                            <img id="logoPreviewImg"
                                 src="<?= !empty($existing['company_logo']) ? BASE_URL . '/' . e($existing['company_logo']) : '' ?>"
                                 alt="Company Logo Preview" class="hs-preview-img">
                        </div>
                        <i class="fa-solid fa-cloud-arrow-up fs-2 mb-2" style="color: var(--hs-orange);"></i>
                        <div class="fw-semibold text-dark">Click to choose company logo</div>
                        <div class="small text-muted mt-1">Accepted: JPG, PNG</div>
                        <div id="logoFileMeta" class="mt-3 d-none">
                            <span class="hs-file-pill"><i class="fa-solid fa-image"></i> <span id="logoFileName"></span></span>
                        </div>
                    </label>
                </div>
            </div>

            <div class="hs-wizard-footer">
                <button type="button" class="btn btn-outline-secondary px-4 rounded-3 d-none" id="empBackBtn">
                    <i class="fa-solid fa-arrow-left me-1"></i> Back
                </button>
                <div class="ms-auto d-flex gap-2">
                    <button type="button" class="btn btn-hs-navy px-4" id="empNextBtn">
                        Next <i class="fa-solid fa-arrow-right ms-1"></i>
                    </button>
                    <button type="submit" class="btn btn-hs-primary px-4 d-none" id="empSubmitBtn">
                        <i class="fa-solid fa-check me-1"></i> Complete Setup
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script src="<?= BASE_URL ?>/assets/js/map-picker.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const totalSteps = 8;
    let currentStep = 1;
    const hasExistingLogo = <?= !empty($existing['company_logo']) ? 'true' : 'false' ?>;

    const steps = document.querySelectorAll('#employerWizardForm .wizard-step');
    const counter = document.getElementById('empStepCounter');
    const progressBar = document.getElementById('empProgressBar');
    const backBtn = document.getElementById('empBackBtn');
    const nextBtn = document.getElementById('empNextBtn');
    const submitBtn = document.getElementById('empSubmitBtn');
    const errBox = document.getElementById('clientErrorAlert');

    const mapController = initHireSwipeMap({
        mapId: 'empMap',
        addressInputId: 'emp_location_address',
        latInputId: 'emp_latitude',
        lngInputId: 'emp_longitude',
        searchBtnId: 'empMapSearchBtn',
        locateBtnId: 'empMapLocateBtn',
        coordsBadgeId: 'empCoordsBadge'
    });

    function showError(msg) {
        errBox.textContent = msg;
        errBox.classList.remove('d-none');
    }

    function clearError() {
        errBox.classList.add('d-none');
        errBox.textContent = '';
    }

    function renderStep(step) {
        clearError();
        steps.forEach((el) => el.classList.toggle('active', parseInt(el.dataset.step, 10) === step));
        counter.textContent = `Step ${step} of ${totalSteps}`;
        progressBar.style.width = `${(step / totalSteps) * 100}%`;

        backBtn.classList.toggle('d-none', step === 1);
        nextBtn.classList.toggle('d-none', step === totalSteps);
        submitBtn.classList.toggle('d-none', step !== totalSteps);

        if (step === 2) {
            mapController.refreshSize();
        }
    }

    function validateStep(step) {
        clearError();
        if (step === 1 && document.getElementById('company_name').value.trim().length < 2) {
            showError('Please enter your company name (at least 2 characters).');
            return false;
        }
        if (step === 2) {
            const addr = document.getElementById('emp_location_address').value.trim();
            const lat = document.getElementById('emp_latitude').value;
            const lng = document.getElementById('emp_longitude').value;
            if (!addr || !lat || !lng) {
                showError('Please enter your company address and confirm the map pin.');
                return false;
            }
        }
        if (step === 3 && !document.getElementById('industry_id').value) {
            showError('Please select your industry.');
            return false;
        }
        if (step === 4 && document.getElementById('position').value.trim().length < 2) {
            showError('Please enter the hiring position or your title.');
            return false;
        }
        if (step === 5 && !document.querySelector('input[name="employment_type"]:checked')) {
            showError('Please select an employment type.');
            return false;
        }
        if (step === 6 && !document.getElementById('salary_range').value.trim()) {
            showError('Please specify a salary range.');
            return false;
        }
        if (step === 7 && document.getElementById('job_details').value.trim().length < 15) {
            showError('Please write at least 15 characters describing the role or company.');
            return false;
        }
        if (step === 8) {
            const fileInput = document.getElementById('company_logo');
            if (!hasExistingLogo && (!fileInput.files || fileInput.files.length === 0)) {
                showError('Please upload your company logo (JPG or PNG).');
                return false;
            }
        }
        return true;
    }

    nextBtn.addEventListener('click', () => {
        if (validateStep(currentStep) && currentStep < totalSteps) {
            currentStep++;
            renderStep(currentStep);
        }
    });

    backBtn.addEventListener('click', () => {
        if (currentStep > 1) {
            currentStep--;
            renderStep(currentStep);
        }
    });

    document.getElementById('employerWizardForm').addEventListener('submit', (e) => {
        if (!validateStep(totalSteps)) {
            e.preventDefault();
        }
    });

    // Logo preview + file metadata
    const logoInput = document.getElementById('company_logo');
    logoInput.addEventListener('change', function () {
        const file = this.files[0];
        if (!file) return;

        if (!['image/jpeg', 'image/png'].includes(file.type)) {
            showError('Only JPG and PNG images are allowed for the company logo.');
            this.value = '';
            return;
        }

        clearError();
        const sizeKB = (file.size / 1024).toFixed(1);
        document.getElementById('logoFileName').textContent = `${file.name} (${sizeKB} KB)`;
        document.getElementById('logoFileMeta').classList.remove('d-none');

        const reader = new FileReader();
        reader.onload = (ev) => {
            document.getElementById('logoPreviewImg').src = ev.target.result;
            document.getElementById('logoPreviewWrap').classList.remove('d-none');
        };
        reader.readAsDataURL(file);
    });

    renderStep(currentStep);
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>