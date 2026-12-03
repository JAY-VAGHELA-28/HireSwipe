<?php
declare(strict_types=1);
$pageTitle = $pageTitle ?? APP_NAME . ' - ' . APP_TAGLINE;
$currentUser = current_user();
$flash = get_flash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <link href="<?= BASE_URL ?>/assets/css/style.css" rel="stylesheet">
</head>
<body>

<nav class="navbar navbar-expand-lg hs-navbar sticky-top">
    <div class="container">
        <a class="navbar-brand hs-brand" href="<?= BASE_URL ?>/index.php">
            <span class="hs-brand-icon"><i class="fa-solid fa-bolt"></i></span>
            <span>Hire<span class="hs-brand-accent">Swipe</span></span>
        </a>

        <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#publicNav">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="publicNav">
           <ul class="navbar-nav mx-auto mb-2 mb-lg-0 gap-lg-2">
    <li class="nav-item"><a class="nav-link fw-medium" href="<?= BASE_URL ?>/about.php">About</a></li>
    <li class="nav-item"><a class="nav-link fw-medium" href="<?= BASE_URL ?>/how-it-works.php">How It Works</a></li>
    <li class="nav-item"><a class="nav-link fw-medium" href="<?= BASE_URL ?>/contact.php">Contact Us</a></li>
</ul>

            <div class="d-flex align-items-center gap-2">
                <?php if ($currentUser): ?>
                    <a href="<?= BASE_URL ?>/select-role.php" class="btn btn-hs-outline btn-sm px-3 py-2">
                        <i class="fa-solid fa-repeat me-1"></i> Workspace
                    </a>
                    <a href="<?= BASE_URL ?>/logout.php" class="btn btn-hs-primary btn-sm px-3 py-2">Sign Out</a>
                <?php else: ?>
                    <a href="<?= BASE_URL ?>/login.php" class="btn btn-hs-outline btn-sm px-3 py-2">Sign In</a>
                    <a href="<?= BASE_URL ?>/register.php" class="btn btn-hs-primary btn-sm px-3 py-2">Get Started</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</nav>

<?php if ($flash): ?>
<div class="container mt-3">
    <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show rounded-3 shadow-sm mb-0" role="alert">
        <?= e($flash['message']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
</div>
<?php endif; ?>