<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$pageTitle = 'How It Works — HireSwipe';
require_once __DIR__ . '/includes/header.php';
?>

<section class="hs-hero py-5">
    <div class="container py-3 text-center">
        <span class="hs-hero-badge"><i class="fa-solid fa-route"></i> Step-by-Step Guide</span>
        <h1 class="mb-3">How HireSwipe Works</h1>
        <p class="hs-hero-sub mx-auto mb-0" style="max-width: 650px;">
            From guided onboarding to a live Jitsi video interview in four transparent steps.
        </p>
    </div>
</section>

<section class="py-5">
    <div class="container">
        <div class="row g-4 mb-5">
            <div class="col-lg-6">
                <div class="hs-card p-4 p-lg-5 h-100">
                    <span class="hs-section-label">For Job Seekers</span>
                    <h3 class="fw-bold mt-2 mb-4" style="color: var(--hs-navy);">Land Your Next Role Faster</h3>
                    <div class="d-grid gap-4">
                        <div class="d-flex gap-3">
                            <div class="hs-step-num flex-shrink-0">1</div>
                            <div>
                                <h6 class="fw-bold mb-1">Complete the 12-Step Career Wizard</h6>
                                <p class="small text-muted mb-0">Pin your location on OpenStreetMap, add up to 5 tickets or certificates, upload a compressed photo, and attach your PDF CV.</p>
                            </div>
                        </div>
                        <div class="d-flex gap-3">
                            <div class="hs-step-num flex-shrink-0">2</div>
                            <div>
                                <h6 class="fw-bold mb-1">Swipe Through Matched Openings</h6>
                                <p class="small text-muted mb-0">Swipe right to apply instantly or swipe left to hide roles permanently. Browse and search more openings inside the Apply Hub.</p>
                            </div>
                        </div>
                        <div class="d-flex gap-3">
                            <div class="hs-step-num flex-shrink-0">3</div>
                            <div>
                                <h6 class="fw-bold mb-1">Respond to Employer Invitations</h6>
                                <p class="small text-muted mb-0">Accept direct invitations from hiring managers to automatically unlock a scheduled interview room.</p>
                            </div>
                        </div>
                        <div class="d-flex gap-3">
                            <div class="hs-step-num flex-shrink-0">4</div>
                            <div>
                                <h6 class="fw-bold mb-1">Join Your Jitsi Video Interview</h6>
                                <p class="small text-muted mb-0">Open the Interview tab and click Join Meeting—no third-party app installs or manual link sharing required.</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="hs-card p-4 p-lg-5 h-100">
                    <span class="hs-section-label">For Employers</span>
                    <h3 class="fw-bold mt-2 mb-4" style="color: var(--hs-navy);">Hire Qualified Talent Efficiently</h3>
                    <div class="d-grid gap-4">
                        <div class="d-flex gap-3">
                            <div class="hs-step-num flex-shrink-0" style="background: var(--hs-orange);">1</div>
                            <div>
                                <h6 class="fw-bold mb-1">Set Up Your Company in 8 Steps</h6>
                                <p class="small text-muted mb-0">Pin your office coordinates, upload your company logo, select your industry, and publish map-pinned job openings.</p>
                            </div>
                        </div>
                        <div class="d-flex gap-3">
                            <div class="hs-step-num flex-shrink-0" style="background: var(--hs-orange);">2</div>
                            <div>
                                <h6 class="fw-bold mb-1">Swipe &amp; Filter Verified Candidates</h6>
                                <p class="small text-muted mb-0">Review structured candidate cards, inspect certificates, download PDF CVs, and filter talent by industry, experience, and location.</p>
                            </div>
                        </div>
                        <div class="d-flex gap-3">
                            <div class="hs-step-num flex-shrink-0" style="background: var(--hs-orange);">3</div>
                            <div>
                                <h6 class="fw-bold mb-1">Send Job-Specific Invitations</h6>
                                <p class="small text-muted mb-0">Invite standout candidates directly to specific roles or express interest in incoming applicants to trigger a mutual match.</p>
                            </div>
                        </div>
                        <div class="d-flex gap-3">
                            <div class="hs-step-num flex-shrink-0" style="background: var(--hs-orange);">4</div>
                            <div>
                                <h6 class="fw-bold mb-1">Schedule &amp; Run Interviews</h6>
                                <p class="small text-muted mb-0">Set date/time notes and launch the shared Jitsi Meet room directly from your Employer Interviews dashboard.</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="text-center">
            <a href="<?= BASE_URL ?>/register.php" class="btn btn-hs-primary btn-lg px-5">
                Create Your Free Account <i class="fa-solid fa-arrow-right ms-2"></i>
            </a>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>