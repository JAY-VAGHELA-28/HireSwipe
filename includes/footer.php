<footer class="hs-footer mt-auto">
    <div class="container">
        <div class="row g-4 pb-4 border-bottom border-secondary border-opacity-25">
            <div class="col-lg-4">
                <div class="d-flex align-items-center gap-2 mb-3">
                    <span class="hs-brand-icon bg-white text-dark"><i class="fa-solid fa-bolt"></i></span>
                    <span class="fs-4 fw-bold text-white">Hire<span class="hs-brand-accent">Swipe</span></span>
                </div>
                <p class="small mb-2"><?= e(APP_TAGLINE) ?></p>
                <p class="small text-secondary mb-0">
                    Connecting verified employers and skilled job seekers through structured swipe-based matching and instant Jitsi interviews.
                </p>
            </div>
            <div class="col-6 col-lg-2 offset-lg-2">
                <h6 class="text-white fw-semibold mb-3">Platform</h6>
                <ul class="list-unstyled small d-grid gap-2">
                    <li><a href="<?= BASE_URL ?>/index.php#how-it-works">How It Works</a></li>
                    <li><a href="<?= BASE_URL ?>/index.php#looking-for-work">For Job Seekers</a></li>
                    <li><a href="<?= BASE_URL ?>/index.php#hiring-talent">For Employers</a></li>
                </ul>
            </div>
            <div class="col-6 col-lg-2">
                <h6 class="text-white fw-semibold mb-3">Account</h6>
                <ul class="list-unstyled small d-grid gap-2">

    <li class="nav-item"><a class="nav-link fw-medium" href="<?= BASE_URL ?>/about.php">About</a></li>
    <li class="nav-item"><a class="nav-link fw-medium" href="<?= BASE_URL ?>/how-it-works.php">How It Works</a></li>
    <li class="nav-item"><a class="nav-link fw-medium" href="<?= BASE_URL ?>/contact.php">Contact Us</a></li>

                </ul>
            </div>
            <div class="col-lg-2">
                <h6 class="text-white fw-semibold mb-3">Trial</h6>
                <p class="small mb-0">Every new account includes a 14-day full-access free trial.</p>
            </div>
        </div>
        <div class="d-flex flex-column flex-sm-row justify-content-between align-items-center pt-3 small text-secondary">
            <span>&copy; <?= date('Y') ?> HireSwipe. All rights reserved.</span>
            <span>Built with PHP 8, MySQL &amp; Bootstrap 5</span>
        </div>
    </div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>