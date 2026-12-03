<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$pdo = getDB();
$stats = [
    'employers' => (int) $pdo->query('SELECT COUNT(*) FROM employer_profiles WHERE is_completed = 1')->fetchColumn(),
    'seekers'   => (int) $pdo->query('SELECT COUNT(*) FROM job_seeker_profiles WHERE is_completed = 1')->fetchColumn(),
    'jobs'      => (int) $pdo->query('SELECT COUNT(*) FROM jobs WHERE is_deleted = 0')->fetchColumn(),
    'interviews'=> (int) $pdo->query('SELECT COUNT(*) FROM interviews')->fetchColumn(),
];

$pageTitle = 'About HireSwipe — Efficient Recruitment Processes';
require_once __DIR__ . '/includes/header.php';
?>

<section class="hs-hero py-5">
    <div class="container py-3 text-center">
        <span class="hs-hero-badge"><i class="fa-solid fa-building"></i> About HireSwipe</span>
        <h1 class="mb-3">Built for Efficient Recruitment Processes.</h1>
        <p class="hs-hero-sub mx-auto mb-0" style="max-width: 680px;">
            HireSwipe eliminates slow resume black holes and repetitive screening by pairing structured professional profiles with instant swipe-based matching and automatic video interviews.
        </p>
    </div>
</section>

<section class="py-5">
    <div class="container">
        <div class="row g-4 align-items-stretch mb-5">
            <div class="col-md-6">
                <div class="hs-card p-4 p-lg-5 h-100">
                    <span class="hs-section-label">Our Mission</span>
                    <h3 class="fw-bold mt-2 mb-3" style="color: var(--hs-navy);">Respecting Time on Both Sides of Hiring</h3>
                    <p class="text-muted mb-3">
                        Traditional job boards bury great applicants under hundreds of mismatched submissions. HireSwipe brings clarity to recruitment through structured data—verified experience, salary transparency, map-pinned locations, and downloadable PDF resumes.
                    </p>
                    <p class="text-muted mb-0">
                        Because interviews only open when interest is mutual or an invitation is accepted, every Jitsi Meet call starts with genuine alignment.
                    </p>
                </div>
            </div>
            <div class="col-md-6">
                <div class="hs-card p-4 p-lg-5 h-100">
                    <span class="hs-section-label">One Account, Two Workspaces</span>
                    <h3 class="fw-bold mt-2 mb-3" style="color: var(--hs-navy);">Seamless Dual-Role Flexibility</h3>
                    <p class="text-muted mb-3">
                        Careers evolve. A hiring manager today may explore leadership roles tomorrow. HireSwipe supports both Employer and Job Seeker profiles under one secure login—switch roles anytime in a single click without signing out.
                    </p>
                    <div class="row g-3 mt-2">
                        <div class="col-6">
                            <div class="p-3 bg-light rounded-3 border text-center">
                                <div class="fs-4 fw-bold" style="color: var(--hs-navy);"><?= $stats['jobs'] ?></div>
                                <div class="small text-muted">Active Jobs</div>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="p-3 bg-light rounded-3 border text-center">
                                <div class="fs-4 fw-bold" style="color: var(--hs-orange);"><?= $stats['interviews'] ?></div>
                                <div class="small text-muted">Interviews Created</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="hs-card p-5 text-center" style="background-color: var(--hs-navy); color: #fff;">
            <h3 class="fw-bold mb-2">Experience Smarter Hiring Today</h3>
            <p class="text-light opacity-75 mb-4">Start your 14-day free trial in under two minutes.</p>
            <a href="<?= BASE_URL ?>/register.php" class="btn btn-hs-primary px-5">Get Started Free</a>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>