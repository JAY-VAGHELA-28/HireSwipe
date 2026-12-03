<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$pdo = getDB();

// Genuine live database counts
$stats = [
    'jobs'      => (int) $pdo->query('SELECT COUNT(*) FROM jobs WHERE is_deleted = 0')->fetchColumn(),
    'employers' => (int) $pdo->query('SELECT COUNT(*) FROM employer_profiles WHERE is_completed = 1')->fetchColumn(),
    'seekers'   => (int) $pdo->query('SELECT COUNT(*) FROM job_seeker_profiles WHERE is_completed = 1')->fetchColumn(),
    'matches'   => (int) $pdo->query('SELECT COUNT(*) FROM matches')->fetchColumn(),
];

$pageTitle = 'HireSwipe — Find Your Perfect Career Match';
require_once __DIR__ . '/includes/header.php';
?>

<!-- HERO SECTION -->
<section class="hs-hero">
    <div class="container">
        <div class="row align-items-center g-5">
            <div class="col-lg-7">
                <div class="hs-hero-badge">
                    <i class="fa-solid fa-sparkles"></i>
                    <span><?= e(APP_TAGLINE) ?></span>
                </div>
                <h1 class="mb-3">Find Your Perfect Career Match.</h1>
                <p class="hs-hero-sub mb-4">
                    HireSwipe removes slow job boards and endless screening forms. Swipe through verified roles or candidates, match mutually, and jump directly into scheduled video interviews.
                </p>
                <div class="d-flex flex-wrap gap-3">
                    <a href="<?= BASE_URL ?>/register.php" class="btn btn-hs-primary btn-lg px-4">
                        Get Started Free <i class="fa-solid fa-arrow-right ms-2"></i>
                    </a>
                    <a href="<?= BASE_URL ?>/login.php" class="btn btn-outline-light btn-lg px-4 rounded-3">
                        Sign In
                    </a>
                </div>
                <p class="small text-secondary mt-3 mb-0">
                    <i class="fa-solid fa-circle-check text-success me-1"></i> 14-day free trial included &nbsp;&bull;&nbsp;
                    <i class="fa-solid fa-repeat text-warning me-1"></i> One account for Employer &amp; Job Seeker
                </p>
            </div>

            <div class="col-lg-5">
                <div class="hs-card p-4 text-dark">
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <span class="badge bg-primary-subtle text-primary fw-semibold px-3 py-2 rounded-pill">
                            <i class="fa-solid fa-fire me-1"></i> Smart Swipe Match
                        </span>
                        <span class="text-muted small">Full Time &bull; Hybrid</span>
                    </div>
                    <h5 class="fw-bold mb-1">Full Stack PHP Developer</h5>
                    <p class="text-muted small mb-3">Apex Cloud Systems &bull; Ahmedabad</p>
                    <div class="d-flex flex-wrap gap-2 mb-4">
                        <span class="badge bg-light text-dark border px-3 py-2">1-3 Yrs Exp</span>
                        <span class="badge bg-light text-dark border px-3 py-2">₹7L - ₹10L / yr</span>
                    </div>
                    <div class="d-flex justify-content-between gap-3">
                        <div class="btn btn-outline-danger w-50 rounded-3 py-2 fw-semibold pe-none">
                            <i class="fa-solid fa-xmark me-1"></i> Pass
                        </div>
                        <div class="btn btn-hs-primary w-50 rounded-3 py-2 fw-semibold pe-none">
                            <i class="fa-solid fa-check me-1"></i> Interested
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- LIVE STATISTICS SECTION -->
<section class="py-5 bg-white border-bottom">
    <div class="container">
        <div class="row text-center g-4">
            <div class="col-6 col-md-3">
                <div class="hs-stat-value"><?= $stats['jobs'] ?></div>
                <div class="text-muted small fw-medium">Active Job Listings</div>
            </div>
            <div class="col-6 col-md-3">
                <div class="hs-stat-value"><?= $stats['employers'] ?></div>
                <div class="text-muted small fw-medium">Verified Employers</div>
            </div>
            <div class="col-6 col-md-3">
                <div class="hs-stat-value"><?= $stats['seekers'] ?></div>
                <div class="text-muted small fw-medium">Active Job Seekers</div>
            </div>
            <div class="col-6 col-md-3">
                <div class="hs-stat-value"><?= $stats['matches'] ?></div>
                <div class="text-muted small fw-medium">Successful Matches</div>
            </div>
        </div>
    </div>
</section>

<!-- DUAL ROLE VALUE PROPOSITION -->
<section class="py-5">
    <div class="container py-3">
        <div class="row g-4">
            <div class="col-md-6" id="looking-for-work">
                <div class="hs-card p-4 p-lg-5 h-100">
                    <span class="hs-section-label">Looking for Work</span>
                    <h3 class="fw-bold mt-2 mb-3">Swipe Toward Your Next Role</h3>
                    <p class="text-muted mb-4">
                        Build your verified career profile once with your CV, licences, and preferred industries. Swipe right on jobs you want and never see rejected listings again.
                    </p>
                    <ul class="list-unstyled d-grid gap-2 mb-4 small">
                        <li><i class="fa-solid fa-check text-success me-2"></i> One-tap apply and swipe discovery</li>
                        <li><i class="fa-solid fa-check text-success me-2"></i> Direct invitations from hiring managers</li>
                        <li><i class="fa-solid fa-check text-success me-2"></i> Automatic Jitsi video interview links</li>
                    </ul>
                    <a href="<?= BASE_URL ?>/register.php" class="btn btn-hs-navy">Create Job Seeker Profile</a>
                </div>
            </div>

            <div class="col-md-6" id="hiring-talent">
                <div class="hs-card p-4 p-lg-5 h-100">
                    <span class="hs-section-label">Hiring Talent</span>
                    <h3 class="fw-bold mt-2 mb-3">Hire Faster Without Clutter</h3>
                    <p class="text-muted mb-4">
                        Post map-pinned roles in minutes, swipe through pre-structured candidate cards, inspect CVs instantly, and invite top talent to specific openings.
                    </p>
                    <ul class="list-unstyled d-grid gap-2 mb-4 small">
                        <li><i class="fa-solid fa-check text-success me-2"></i> Instant CV preview and candidate filtering</li>
                        <li><i class="fa-solid fa-check text-success me-2"></i> Two-sided matching prevents wasted outreach</li>
                        <li><i class="fa-solid fa-check text-success me-2"></i> Unified dashboard for jobs, invites, and interviews</li>
                    </ul>
                    <a href="<?= BASE_URL ?>/register.php" class="btn btn-hs-primary">Start Hiring Talent</a>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- HOW IT WORKS -->
<section class="py-5 bg-white border-top border-bottom" id="how-it-works">
    <div class="container py-3">
        <div class="text-center mb-5">
            <span class="hs-section-label">Simple Process</span>
            <h2 class="fw-bold mt-2">How HireSwipe Works</h2>
        </div>
        <div class="row g-4">
            <div class="col-md-4">
                <div class="hs-card p-4 h-100">
                    <div class="hs-step-num mb-3">1</div>
                    <h5 class="fw-bold">Complete Your Guided Profile</h5>
                    <p class="text-muted small mb-0">
                        Use our step-by-step setup wizard with interactive map pinning. Switch seamlessly between Employer and Job Seeker under one account.
                    </p>
                </div>
            </div>
            <div class="col-md-4">
                <div class="hs-card p-4 h-100">
                    <div class="hs-step-num mb-3">2</div>
                    <h5 class="fw-bold">Swipe, Invite &amp; Match</h5>
                    <p class="text-muted small mb-0">
                        Express interest with a single swipe or send direct job invitations. Mutual interest creates a verified match automatically.
                    </p>
                </div>
            </div>
            <div class="col-md-4">
                <div class="hs-card p-4 h-100">
                    <div class="hs-step-num mb-3">3</div>
                    <h5 class="fw-bold">Join Your Interview</h5>
                    <p class="text-muted small mb-0">
                        Every match or accepted invitation automatically generates a shared Jitsi Meet link accessible from both dashboards.
                    </p>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- PLATFORM BENEFITS & CTA -->
<section class="py-5" id="benefits">
    <div class="container py-3">
        <div class="hs-card p-5 text-center" style="background-color: var(--hs-navy); color: #fff;">
            <h2 class="fw-bold mb-3">Ready to Upgrade Your Recruitment Workflow?</h2>
            <p class="text-light opacity-75 mx-auto mb-4" style="max-width: 600px;">
                Start your 14-day free trial today with zero payment details required.
            </p>
            <a href="<?= BASE_URL ?>/register.php" class="btn btn-hs-primary btn-lg px-5">
                Get Started Now
            </a>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>