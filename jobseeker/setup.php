<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/upload_helper.php';

$user = require_auth();
$userId = (int) $user['id'];
$pdo = getDB();

if ($user['active_role'] !== 'job_seeker') {
    $pdo->prepare("UPDATE users SET active_role = 'job_seeker' WHERE id = ?")->execute([$userId]);
}

// Fetch existing profile if present
$stmtProfile = $pdo->prepare('SELECT * FROM job_seeker_profiles WHERE user_id = ? LIMIT 1');
$stmtProfile->execute([$userId]);
$existing = $stmtProfile->fetch() ?: [];

$existingIndustryIds = [];
$existingTickets = [];
if (!empty($existing['id'])) {
    $stmtInd = $pdo->prepare('SELECT industry_id FROM job_seeker_industries WHERE job_seeker_id = ?');
    $stmtInd->execute([$existing['id']]);
    $existingIndustryIds = array_map('intval', $stmtInd->fetchAll(PDO::FETCH_COLUMN));

    $stmtTkt = $pdo->prepare('SELECT * FROM tickets WHERE job_seeker_id = ? ORDER BY id ASC');
    $stmtTkt->execute([$existing['id']]);
    $existingTickets = $stmtTkt->fetchAll();
}

$industries = $pdo->query('SELECT id, name FROM industries ORDER BY name ASC')->fetchAll();
$allowedEmpTypes = ['Full Time', 'Half Time', 'Casual'];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Security token expired. Please refresh and try again.';
    }

    $fullName        = trim((string) ($_POST['full_name'] ?? ''));
    $age             = filter_var($_POST['age'] ?? null, FILTER_VALIDATE_INT);
    $locationAddress = trim((string) ($_POST['location_address'] ?? ''));
    $latitude        = filter_var($_POST['latitude'] ?? null, FILTER_VALIDATE_FLOAT);
    $longitude       = filter_var($_POST['longitude'] ?? null, FILTER_VALIDATE_FLOAT);
    $nationality     = trim((string) ($_POST['nationality'] ?? ''));
    $qualification   = trim((string) ($_POST['qualification'] ?? ''));
    $workExperience  = filter_var($_POST['work_experience_years'] ?? null, FILTER_VALIDATE_INT);
    $expectedSalary  = trim((string) ($_POST['expected_salary'] ?? ''));
    $employmentType  = trim((string) ($_POST['employment_type'] ?? ''));

    // Preferred industries
    $selectedIndustries = array_values(array_unique(array_map('intval', (array) ($_POST['preferred_industries'] ?? []))));
    $validIndustryIds = array_map(fn($row) => (int) $row['id'], $industries);
    $selectedIndustries = array_values(array_intersect($selectedIndustries, $validIndustryIds));

    // Tickets / Certificates
    $rawTicketTitles = (array) ($_POST['ticket_titles'] ?? []);
    $ticketEntries = [];
    foreach ($rawTicketTitles as $idx => $titleVal) {
        $cleanTitle = trim((string) $titleVal);
        if ($cleanTitle !== '') {
            $ticketEntries[] = ['index' => $idx, 'title' => $cleanTitle];
        }
    }

    // Server-side validation across all 12 steps
    if (strlen($fullName) < 2) {
        $errors[] = 'Step 1: Please enter your full name.';
    }
    if ($age === false || $age < 16 || $age > 85) {
        $errors[] = 'Step 2: Please enter a valid age between 16 and 85.';
    }
    if ($locationAddress === '' || $latitude === false || $longitude === false) {
        $errors[] = 'Step 3: Please pin your location on the map.';
    }
    if (strlen($nationality) < 2) {
        $errors[] = 'Step 4: Please enter your nationality.';
    }
    if (strlen($qualification) < 2) {
        $errors[] = 'Step 5: Please enter your highest qualification.';
    }
    if (count($ticketEntries) < 1) {
        $errors[] = 'Step 6: At least one ticket or certificate is required.';
    } elseif (count($ticketEntries) > 5) {
        $errors[] = 'Step 6: You can add a maximum of 5 tickets or certificates.';
    }
    if ($workExperience === false || $workExperience < 0) {
        $errors[] = 'Step 7: Please enter valid work experience in years (0 or higher).';
    } elseif ($age !== false && $workExperience >= $age) {
        $errors[] = 'Step 7: Work experience must be strictly less than your age.';
    }
    if ($expectedSalary === '') {
        $errors[] = 'Step 8: Please enter your expected salary.';
    }
    if (!in_array($employmentType, $allowedEmpTypes, true)) {
        $errors[] = 'Step 9: Please select a valid employment type.';
    }
    if (count($selectedIndustries) < 1) {
        $errors[] = 'Step 10: Please select at least one preferred industry.';
    }

    // File uploads handling
    $uploadedFilesForRollback = [];
    $profilePicPath = $existing['profile_picture'] ?? null;
    $cvPath         = $existing['cv_path'] ?? null;
    $cvOrigName     = $existing['cv_original_name'] ?? null;
    $cvSizeBytes    = isset($existing['cv_size_bytes']) ? (int) $existing['cv_size_bytes'] : null;

    if (empty($errors)) {
        // Step 11: Profile Picture (JPG/PNG, max 1 MB after compression)
        $hasNewPic = isset($_FILES['profile_picture']) && ($_FILES['profile_picture']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        if (!$hasNewPic && empty($profilePicPath)) {
            $errors[] = 'Step 11: Please upload your profile picture (JPG or PNG, max 1 MB).';
        } elseif ($hasNewPic) {
            try {
                $picUpload = handle_image_upload($_FILES['profile_picture'], 'profiles', 1048576, true);
                $profilePicPath = $picUpload['path'];
                $uploadedFilesForRollback[] = $profilePicPath;
            } catch (RuntimeException $e) {
                $errors[] = 'Step 11: ' . $e->getMessage();
            }
        }

        // Step 12: CV Upload (PDF only, max 5 MB)
        $hasNewCv = isset($_FILES['cv_file']) && ($_FILES['cv_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
        if (!$hasNewCv && empty($cvPath)) {
            $errors[] = 'Step 12: Please upload your CV as a PDF document (max 5 MB).';
        } elseif ($hasNewCv) {
            try {
                $cvUpload = handle_pdf_upload($_FILES['cv_file'], 'cvs', 5242880);
                $cvPath = $cvUpload['path'];
                $cvOrigName = $cvUpload['original_name'];
                $cvSizeBytes = $cvUpload['size'];
                $uploadedFilesForRollback[] = $cvPath;
            } catch (RuntimeException $e) {
                $errors[] = 'Step 12: ' . $e->getMessage();
            }
        }

        // Step 6: Optional PDF attachments for each ticket
        $preparedTickets = [];
        if (empty($errors)) {
            foreach ($ticketEntries as $entry) {
                $idx = $entry['index'];
                $attPath = null;
                $attName = null;
                $attSize = null;

                if (
                    isset($_FILES['ticket_pdfs']['error'][$idx])
                    && $_FILES['ticket_pdfs']['error'][$idx] !== UPLOAD_ERR_NO_FILE
                ) {
                    $singleFile = [
                        'name'     => $_FILES['ticket_pdfs']['name'][$idx],
                        'type'     => $_FILES['ticket_pdfs']['type'][$idx],
                        'tmp_name' => $_FILES['ticket_pdfs']['tmp_name'][$idx],
                        'error'    => $_FILES['ticket_pdfs']['error'][$idx],
                        'size'     => $_FILES['ticket_pdfs']['size'][$idx],
                    ];
                    try {
                        $pdfResult = handle_pdf_upload($singleFile, 'certificates', 5242880);
                        $attPath = $pdfResult['path'];
                        $attName = $pdfResult['original_name'];
                        $attSize = $pdfResult['size'];
                        $uploadedFilesForRollback[] = $attPath;
                    } catch (RuntimeException $e) {
                        $errors[] = 'Step 6 (Certificate "' . $entry['title'] . '"): ' . $e->getMessage();
                        break;
                    }
                }

                $preparedTickets[] = [
                    'title' => $entry['title'],
                    'path'  => $attPath,
                    'name'  => $attName,
                    'size'  => $attSize,
                ];
            }
        }
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            $sql = "INSERT INTO job_seeker_profiles
                    (user_id, full_name, age, location_address, latitude, longitude, nationality, qualification, work_experience_years, expected_salary, employment_type, profile_picture, cv_path, cv_original_name, cv_size_bytes, is_completed)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)
                    ON DUPLICATE KEY UPDATE
                        full_name = VALUES(full_name),
                        age = VALUES(age),
                        location_address = VALUES(location_address),
                        latitude = VALUES(latitude),
                        longitude = VALUES(longitude),
                        nationality = VALUES(nationality),
                        qualification = VALUES(qualification),
                        work_experience_years = VALUES(work_experience_years),
                        expected_salary = VALUES(expected_salary),
                        employment_type = VALUES(employment_type),
                        profile_picture = VALUES(profile_picture),
                        cv_path = VALUES(cv_path),
                        cv_original_name = VALUES(cv_original_name),
                        cv_size_bytes = VALUES(cv_size_bytes),
                        is_completed = 1";

            $stmt = $pdo->prepare($sql);
            $stmt->execute([
                $userId,
                $fullName,
                $age,
                $locationAddress,
                $latitude,
                $longitude,
                $nationality,
                $qualification,
                $workExperience,
                $expectedSalary,
                $employmentType,
                $profilePicPath,
                $cvPath,
                $cvOrigName,
                $cvSizeBytes,
            ]);

            $stmtId = $pdo->prepare('SELECT id FROM job_seeker_profiles WHERE user_id = ? LIMIT 1');
            $stmtId->execute([$userId]);
            $jobSeekerId = (int) $stmtId->fetchColumn();

            // Replace preferred industries
            $pdo->prepare('DELETE FROM job_seeker_industries WHERE job_seeker_id = ?')->execute([$jobSeekerId]);
            $stmtInsInd = $pdo->prepare('INSERT INTO job_seeker_industries (job_seeker_id, industry_id) VALUES (?, ?)');
            foreach ($selectedIndustries as $indId) {
                $stmtInsInd->execute([$jobSeekerId, $indId]);
            }

            // Replace tickets / certificates
            $pdo->prepare('DELETE FROM tickets WHERE job_seeker_id = ?')->execute([$jobSeekerId]);
            $stmtInsTkt = $pdo->prepare(
                'INSERT INTO tickets (job_seeker_id, title, attachment_path, attachment_name, attachment_size)
                 VALUES (?, ?, ?, ?, ?)'
            );
            foreach ($preparedTickets as $tkt) {
                $stmtInsTkt->execute([$jobSeekerId, $tkt['title'], $tkt['path'], $tkt['name'], $tkt['size']]);
            }

            $pdo->commit();

            set_flash('success', 'Job Seeker profile completed! Start swiping through matching jobs.');
            redirect('jobseeker/dashboard.php');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            foreach ($uploadedFilesForRollback as $relPath) {
                delete_uploaded_file($relPath);
            }
            error_log('Job Seeker Setup Error: ' . $e->getMessage());
            $errors[] = 'Unable to save your profile right now. Please try again.';
        }
    } else {
        // Clean up any newly uploaded files if validation failed on a subsequent file
        foreach ($uploadedFilesForRollback as $relPath) {
            delete_uploaded_file($relPath);
        }
    }
}

$val = fn(string $key, string $default = ''): string => (string) ($_POST[$key] ?? ($existing[$key] ?? $default));
$checkedIndustries = isset($_POST['preferred_industries'])
    ? array_map('intval', (array) $_POST['preferred_industries'])
    : $existingIndustryIds;

$pageTitle = 'Job Seeker Setup Wizard — HireSwipe';
require_once __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/wizard.css">

<div class="hs-wizard-wrapper">
    <div class="hs-wizard-card">
        <div class="hs-wizard-header">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <span class="badge bg-warning text-dark fw-semibold mb-1">Job Seeker Onboarding</span>
                    <h5 class="fw-bold mb-0">Build Your Career Profile</h5>
                </div>
                <span class="small fw-semibold opacity-75" id="jsStepCounter">Step 1 of 12</span>
            </div>
            <div class="hs-progress-track">
                <div class="hs-progress-fill" id="jsProgressBar" style="width: 8.33%;"></div>
            </div>
        </div>

        <form method="POST" enctype="multipart/form-data" id="jobSeekerWizardForm" novalidate>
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

                <div id="jsErrorAlert" class="alert alert-danger rounded-3 small d-none mb-4"></div>

                <!-- STEP 1: Full Name -->
                <div class="wizard-step active" data-step="1">
                    <h4 class="hs-step-title">What is your full name?</h4>
                    <p class="hs-step-subtitle">Employers see this on your candidate card and interview invitations.</p>
                    <label class="form-label fw-medium small">Full Name</label>
                    <input type="text" name="full_name" id="full_name" class="form-control form-control-lg"
                           value="<?= e($val('full_name')) ?>" placeholder="e.g., Aarav Patel" required>
                </div>

                <!-- STEP 2: Age -->
                <div class="wizard-step" data-step="2">
                    <h4 class="hs-step-title">How old are you?</h4>
                    <p class="hs-step-subtitle">Enter your current age in years (minimum 16).</p>
                    <label class="form-label fw-medium small">Age (Years)</label>
                    <input type="number" name="age" id="age" class="form-control form-control-lg"
                           min="16" max="85" value="<?= e($val('age')) ?>" placeholder="e.g., 24" required>
                </div>

                <!-- STEP 3: Location -->
                <div class="wizard-step" data-step="3">
                    <h4 class="hs-step-title">Where are you located?</h4>
                    <p class="hs-step-subtitle">Search your city or pin your location on the map to surface nearby opportunities.</p>
                    <div class="input-group mb-2">
                        <input type="text" name="location_address" id="js_location_address" class="form-control"
                               value="<?= e($val('location_address')) ?>" placeholder="Search city or neighborhood" required>
                        <button type="button" class="btn btn-hs-navy" id="jsMapSearchBtn" title="Search location">
                            <i class="fa-solid fa-magnifying-glass"></i>
                        </button>
                        <button type="button" class="btn btn-outline-secondary" id="jsMapLocateBtn" title="Use my current location">
                            <i class="fa-solid fa-location-crosshairs"></i>
                        </button>
                    </div>
                    <div id="jsMap" class="hs-map-box mb-2"></div>
                    <input type="hidden" name="latitude" id="js_latitude" value="<?= e($val('latitude', '23.0225050')) ?>">
                    <input type="hidden" name="longitude" id="js_longitude" value="<?= e($val('longitude', '72.5713621')) ?>">
                    <div class="small text-muted d-flex align-items-center gap-2">
                        <i class="fa-solid fa-map-pin text-danger"></i>
                        <span id="jsCoordsBadge">Click on the map to pin coordinates</span>
                    </div>
                </div>

                <!-- STEP 4: Nationality -->
                <div class="wizard-step" data-step="4">
                    <h4 class="hs-step-title">What is your nationality?</h4>
                    <p class="hs-step-subtitle">Helps employers verify work eligibility requirements.</p>
                    <label class="form-label fw-medium small">Nationality</label>
                    <input type="text" name="nationality" id="nationality" class="form-control form-control-lg"
                           value="<?= e($val('nationality')) ?>" placeholder="e.g., Indian" required>
                </div>

                <!-- STEP 5: Qualification -->
                <div class="wizard-step" data-step="5">
                    <h4 class="hs-step-title">What is your highest qualification?</h4>
                    <p class="hs-step-subtitle">Include your degree, diploma, or trade qualification.</p>
                    <label class="form-label fw-medium small">Qualification</label>
                    <input type="text" name="qualification" id="qualification" class="form-control form-control-lg"
                           value="<?= e($val('qualification')) ?>" placeholder="e.g., Master of Computer Applications (MCA)" required>
                </div>

                <!-- STEP 6: Tickets / Certificates -->
                <div class="wizard-step" data-step="6">
                    <div class="d-flex justify-content-between align-items-start mb-2">
                        <div>
                            <h4 class="hs-step-title">Tickets &amp; Certificates</h4>
                            <p class="hs-step-subtitle mb-2">Add at least 1 and up to 5 licences or certificates. Optional PDF attachment per item (max 5 MB).</p>
                        </div>
                        <button type="button" class="btn btn-sm btn-hs-outline" id="addTicketBtn">
                            <i class="fa-solid fa-plus me-1"></i> Add
                        </button>
                    </div>

                    <div id="ticketsContainer" class="d-grid gap-3">
                        <?php
                        $initialTickets = !empty($existingTickets) ? $existingTickets : [['title' => '']];
                        foreach ($initialTickets as $idx => $tkt):
                        ?>
                        <div class="hs-ticket-row">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="small fw-semibold text-muted ticket-label">Certificate #<?= $idx + 1 ?></span>
                                <button type="button" class="btn btn-sm btn-link text-danger p-0 remove-ticket-btn <?= $idx === 0 ? 'd-none' : '' ?>">
                                    <i class="fa-solid fa-trash-can"></i> Remove
                                </button>
                            </div>
                            <input type="text" name="ticket_titles[]" class="form-control mb-2 ticket-title-input"
                                   value="<?= e($tkt['title'] ?? '') ?>" placeholder="e.g., AWS Cloud Practitioner / Driver Licence" required>
                            <div>
                                <label class="form-label small text-muted mb-1">Optional Certificate PDF (Max 5 MB)</label>
                                <input type="file" name="ticket_pdfs[]" accept=".pdf,application/pdf" class="form-control form-control-sm ticket-pdf-input">
                                <div class="small text-primary mt-1 ticket-pdf-meta d-none"></div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- STEP 7: Work Experience -->
                <div class="wizard-step" data-step="7">
                    <h4 class="hs-step-title">How many years of work experience do you have?</h4>
                    <p class="hs-step-subtitle">Enter 0 if you are a fresher. Work experience must be less than your age.</p>
                    <label class="form-label fw-medium small">Work Experience (Years)</label>
                    <input type="number" name="work_experience_years" id="work_experience_years" class="form-control form-control-lg"
                           min="0" max="65" value="<?= e($val('work_experience_years', '0')) ?>" required>
                </div>

                <!-- STEP 8: Expected Salary -->
                <div class="wizard-step" data-step="8">
                    <h4 class="hs-step-title">What is your expected salary?</h4>
                    <p class="hs-step-subtitle">Give employers a realistic benchmark for your skills.</p>
                    <label class="form-label fw-medium small">Expected Salary</label>
                    <input type="text" name="expected_salary" id="expected_salary" class="form-control form-control-lg"
                           value="<?= e($val('expected_salary')) ?>" placeholder="e.g., ₹7,00,000 / year" required>
                </div>

                <!-- STEP 9: Employment Type -->
                <div class="wizard-step" data-step="9">
                    <h4 class="hs-step-title">Preferred employment type</h4>
                    <p class="hs-step-subtitle">Select the work schedule that suits you best.</p>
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

                <!-- STEP 10: Preferred Industries -->
                <div class="wizard-step" data-step="10">
                    <h4 class="hs-step-title">Choose your preferred industries</h4>
                    <p class="hs-step-subtitle">Select at least one industry to personalize your swipe feed.</p>
                    <div class="row g-2">
                        <?php foreach ($industries as $ind): ?>
                            <div class="col-sm-6">
                                <label class="hs-option-tile py-2 px-3 h-100">
                                    <input type="checkbox" name="preferred_industries[]" value="<?= (int) $ind['id'] ?>"
                                           class="form-check-input mt-0 industry-checkbox"
                                           <?= in_array((int) $ind['id'], $checkedIndustries, true) ? 'checked' : '' ?>>
                                    <span class="small"><?= e($ind['name']) ?></span>
                                </label>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- STEP 11: Profile Picture -->
                <div class="wizard-step" data-step="11">
                    <h4 class="hs-step-title">Upload your profile picture</h4>
                    <p class="hs-step-subtitle">JPG or PNG format. Large photos are automatically compressed to stay under 1 MB.</p>
                    <label class="hs-dropzone d-block" for="profile_picture">
                        <input type="file" name="profile_picture" id="profile_picture" accept=".jpg,.jpeg,.png,image/jpeg,image/png" class="d-none">
                        <div id="picPreviewWrap" class="mb-3 <?= empty($existing['profile_picture']) ? 'd-none' : '' ?>">
                            <img id="picPreviewImg"
                                 src="<?= !empty($existing['profile_picture']) ? BASE_URL . '/' . e($existing['profile_picture']) : '' ?>"
                                 alt="Profile Picture Preview" class="hs-preview-img rounded-circle">
                        </div>
                        <i class="fa-solid fa-camera fs-2 mb-2" style="color: var(--hs-orange);"></i>
                        <div class="fw-semibold text-dark">Click to select profile photo</div>
                        <div class="small text-muted mt-1">JPG or PNG &bull; Max 1 MB after compression</div>
                        <div id="picFileMeta" class="mt-3 d-none">
                            <span class="hs-file-pill"><i class="fa-solid fa-circle-check text-success"></i> <span id="picFileName"></span></span>
                        </div>
                    </label>
                </div>

                <!-- STEP 12: CV Upload -->
                <div class="wizard-step" data-step="12">
                    <h4 class="hs-step-title">Upload your CV (Resume)</h4>
                    <p class="hs-step-subtitle">PDF format only, maximum file size 5 MB.</p>
                    <label class="hs-dropzone d-block" for="cv_file">
                        <input type="file" name="cv_file" id="cv_file" accept=".pdf,application/pdf" class="d-none">
                        <i class="fa-solid fa-file-pdf fs-1 mb-2 text-danger"></i>
                        <div class="fw-semibold text-dark">Click to upload your CV (PDF)</div>
                        <div class="small text-muted mt-1">Maximum size: 5 MB</div>
                        <div id="cvFileMeta" class="mt-3 <?= empty($existing['cv_original_name']) ? 'd-none' : '' ?>">
                            <span class="hs-file-pill">
                                <i class="fa-solid fa-file-pdf text-danger"></i>
                                <span id="cvFileName">
                                    <?php if (!empty($existing['cv_original_name'])): ?>
                                        <?= e($existing['cv_original_name']) ?> (<?= e(format_bytes((int) ($existing['cv_size_bytes'] ?? 0))) ?>)
                                    <?php endif; ?>
                                </span>
                            </span>
                        </div>
                    </label>
                </div>
            </div>

            <div class="hs-wizard-footer">
                <button type="button" class="btn btn-outline-secondary px-4 rounded-3 d-none" id="jsBackBtn">
                    <i class="fa-solid fa-arrow-left me-1"></i> Back
                </button>
                <div class="ms-auto d-flex gap-2">
                    <button type="button" class="btn btn-hs-navy px-4" id="jsNextBtn">
                        Next <i class="fa-solid fa-arrow-right ms-1"></i>
                    </button>
                    <button type="submit" class="btn btn-hs-primary px-4 d-none" id="jsSubmitBtn">
                        <i class="fa-solid fa-check me-1"></i> Complete Profile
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
    const totalSteps = 12;
    let currentStep = 1;
    const hasExistingPic = <?= !empty($existing['profile_picture']) ? 'true' : 'false' ?>;
    const hasExistingCv  = <?= !empty($existing['cv_path']) ? 'true' : 'false' ?>;

    const steps = document.querySelectorAll('#jobSeekerWizardForm .wizard-step');
    const counter = document.getElementById('jsStepCounter');
    const progressBar = document.getElementById('jsProgressBar');
    const backBtn = document.getElementById('jsBackBtn');
    const nextBtn = document.getElementById('jsNextBtn');
    const submitBtn = document.getElementById('jsSubmitBtn');
    const errBox = document.getElementById('jsErrorAlert');

    const mapController = initHireSwipeMap({
        mapId: 'jsMap',
        addressInputId: 'js_location_address',
        latInputId: 'js_latitude',
        lngInputId: 'js_longitude',
        searchBtnId: 'jsMapSearchBtn',
        locateBtnId: 'jsMapLocateBtn',
        coordsBadgeId: 'jsCoordsBadge'
    });

    function formatBytes(bytes) {
        if (bytes >= 1048576) return (bytes / 1048576).toFixed(2) + ' MB';
        return (bytes / 1024).toFixed(1) + ' KB';
    }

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

        if (step === 3) {
            mapController.refreshSize();
        }
    }

    function validateStep(step) {
        clearError();

        if (step === 1 && document.getElementById('full_name').value.trim().length < 2) {
            showError('Please enter your full name.');
            return false;
        }
        if (step === 2) {
            const age = parseInt(document.getElementById('age').value, 10);
            if (isNaN(age) || age < 16 || age > 85) {
                showError('Please enter a valid age between 16 and 85.');
                return false;
            }
        }
        if (step === 3) {
            const addr = document.getElementById('js_location_address').value.trim();
            const lat = document.getElementById('js_latitude').value;
            const lng = document.getElementById('js_longitude').value;
            if (!addr || !lat || !lng) {
                showError('Please select your location on the map.');
                return false;
            }
        }
        if (step === 4 && document.getElementById('nationality').value.trim().length < 2) {
            showError('Please enter your nationality.');
            return false;
        }
        if (step === 5 && document.getElementById('qualification').value.trim().length < 2) {
            showError('Please enter your qualification.');
            return false;
        }
        if (step === 6) {
            const titles = Array.from(document.querySelectorAll('.ticket-title-input'))
                .map((i) => i.value.trim())
                .filter(Boolean);
            if (titles.length < 1) {
                showError('Please add at least one ticket or certificate.');
                return false;
            }
            if (titles.length > 5) {
                showError('You can add a maximum of 5 tickets or certificates.');
                return false;
            }
        }
        if (step === 7) {
            const age = parseInt(document.getElementById('age').value, 10);
            const exp = parseInt(document.getElementById('work_experience_years').value, 10);
            if (isNaN(exp) || exp < 0) {
                showError('Please enter valid work experience (0 or higher).');
                return false;
            }
            if (!isNaN(age) && exp >= age) {
                showError('Work experience must be less than your age.');
                return false;
            }
        }
        if (step === 8 && !document.getElementById('expected_salary').value.trim()) {
            showError('Please enter your expected salary.');
            return false;
        }
        if (step === 9 && !document.querySelector('input[name="employment_type"]:checked')) {
            showError('Please select your preferred employment type.');
            return false;
        }
        if (step === 10) {
            const checkedCount = document.querySelectorAll('.industry-checkbox:checked').length;
            if (checkedCount < 1) {
                showError('Please select at least one preferred industry.');
                return false;
            }
        }
        if (step === 11) {
            const picInput = document.getElementById('profile_picture');
            if (!hasExistingPic && (!picInput.files || picInput.files.length === 0)) {
                showError('Please upload your profile picture (JPG or PNG).');
                return false;
            }
        }
        if (step === 12) {
            const cvInput = document.getElementById('cv_file');
            if (!hasExistingCv && (!cvInput.files || cvInput.files.length === 0)) {
                showError('Please upload your CV in PDF format (max 5 MB).');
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

    document.getElementById('jobSeekerWizardForm').addEventListener('submit', (e) => {
        if (!validateStep(totalSteps)) {
            e.preventDefault();
        }
    });

    // Dynamic Tickets / Certificates (Min 1, Max 5)
    const ticketsContainer = document.getElementById('ticketsContainer');
    const addTicketBtn = document.getElementById('addTicketBtn');

    function syncTicketNumbers() {
        const rows = ticketsContainer.querySelectorAll('.hs-ticket-row');
        rows.forEach((row, index) => {
            row.querySelector('.ticket-label').textContent = `Certificate #${index + 1}`;
            row.querySelector('.remove-ticket-btn').classList.toggle('d-none', rows.length === 1);
        });
        addTicketBtn.disabled = rows.length >= 5;
    }

    function bindPdfListener(input) {
        input.addEventListener('change', function () {
            const meta = this.parentElement.querySelector('.ticket-pdf-meta');
            const file = this.files[0];
            if (!file) {
                meta.classList.add('d-none');
                return;
            }
            if (file.type !== 'application/pdf' || file.size > 5 * 1024 * 1024) {
                showError('Certificate attachments must be PDF files up to 5 MB.');
                this.value = '';
                meta.classList.add('d-none');
                return;
            }
            clearError();
            meta.textContent = `Attached: ${file.name} (${formatBytes(file.size)})`;
            meta.classList.remove('d-none');
        });
    }

    document.querySelectorAll('.ticket-pdf-input').forEach(bindPdfListener);

    addTicketBtn.addEventListener('click', () => {
        if (ticketsContainer.querySelectorAll('.hs-ticket-row').length >= 5) return;

        const row = document.createElement('div');
        row.className = 'hs-ticket-row';
        row.innerHTML = `
            <div class="d-flex justify-content-between align-items-center mb-2">
                <span class="small fw-semibold text-muted ticket-label"></span>
                <button type="button" class="btn btn-sm btn-link text-danger p-0 remove-ticket-btn">
                    <i class="fa-solid fa-trash-can"></i> Remove
                </button>
            </div>
            <input type="text" name="ticket_titles[]" class="form-control mb-2 ticket-title-input"
                   placeholder="Certificate or licence name" required>
            <div>
                <label class="form-label small text-muted mb-1">Optional Certificate PDF (Max 5 MB)</label>
                <input type="file" name="ticket_pdfs[]" accept=".pdf,application/pdf" class="form-control form-control-sm ticket-pdf-input">
                <div class="small text-primary mt-1 ticket-pdf-meta d-none"></div>
            </div>
        `;
        ticketsContainer.appendChild(row);
        bindPdfListener(row.querySelector('.ticket-pdf-input'));
        syncTicketNumbers();
    });

    ticketsContainer.addEventListener('click', (e) => {
        const btn = e.target.closest('.remove-ticket-btn');
        if (btn && ticketsContainer.querySelectorAll('.hs-ticket-row').length > 1) {
            btn.closest('.hs-ticket-row').remove();
            syncTicketNumbers();
        }
    });

    // Step 11: Client-side Canvas Compression to guarantee <= 1 MB
    const picInput = document.getElementById('profile_picture');
    picInput.addEventListener('change', function () {
        const file = this.files[0];
        if (!file) return;

        if (!['image/jpeg', 'image/png'].includes(file.type)) {
            showError('Profile picture must be a JPG or PNG image.');
            this.value = '';
            return;
        }

        clearError();

        const handleReadyFile = (readyFile) => {
            document.getElementById('picFileName').textContent = `${readyFile.name} (${formatBytes(readyFile.size)})`;
            document.getElementById('picFileMeta').classList.remove('d-none');

            const reader = new FileReader();
            reader.onload = (ev) => {
                document.getElementById('picPreviewImg').src = ev.target.result;
                document.getElementById('picPreviewWrap').classList.remove('d-none');
            };
            reader.readAsDataURL(readyFile);
        };

        // If already <= 1 MB, keep original
        if (file.size <= 1048576) {
            handleReadyFile(file);
            return;
        }

        // Compress via HTML5 Canvas so even large phone photos stay under 1 MB
        const img = new Image();
        const objectUrl = URL.createObjectURL(file);
        img.onload = () => {
            URL.revokeObjectURL(objectUrl);
            const maxDim = 1000;
            let { width, height } = img;
            if (width > maxDim || height > maxDim) {
                const ratio = Math.min(maxDim / width, maxDim / height);
                width = Math.round(width * ratio);
                height = Math.round(height * ratio);
            }

            const canvas = document.createElement('canvas');
            canvas.width = width;
            canvas.height = height;
            canvas.getContext('2d').drawImage(img, 0, 0, width, height);

            canvas.toBlob((blob) => {
                if (!blob || blob.size > 1048576) {
                    showError('Could not compress image under 1 MB. Please choose a smaller photo.');
                    picInput.value = '';
                    return;
                }
                const compressedName = file.name.replace(/\.[^.]+$/, '') + '.jpg';
                const compressedFile = new File([blob], compressedName, { type: 'image/jpeg' });
                const dt = new DataTransfer();
                dt.items.add(compressedFile);
                picInput.files = dt.files;
                handleReadyFile(compressedFile);
            }, 'image/jpeg', 0.8);
        };
        img.src = objectUrl;
    });

    // Step 12: CV PDF Validation + Filename & File Size Display
    const cvInput = document.getElementById('cv_file');
    cvInput.addEventListener('change', function () {
        const file = this.files[0];
        if (!file) return;

        if (file.type !== 'application/pdf') {
            showError('CV must be uploaded in PDF format.');
            this.value = '';
            return;
        }
        if (file.size > 5 * 1024 * 1024) {
            showError('CV file exceeds the 5 MB maximum limit.');
            this.value = '';
            return;
        }

        clearError();
        document.getElementById('cvFileName').textContent = `${file.name} (${formatBytes(file.size)})`;
        document.getElementById('cvFileMeta').classList.remove('d-none');
    });

    syncTicketNumbers();
    renderStep(currentStep);
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>