<?php
declare(strict_types=1);
require_once __DIR__ . '/subscription_helper.php';

/**
 * Render opening layout for Employer or Job Seeker dashboards.
 *
 * @param string $role       'employer' | 'job_seeker'
 * @param string $activeTab  'home' | 'post' | 'apply' | 'interviews' | 'profile' | 'search'
 * @param string $pageTitle  Browser & topbar title
 */
function render_dashboard_start(string $role, string $activeTab, string $pageTitle): void
{
    $user = current_user();
    $pdo = getDB();

    // Real unread notification count for active role
    $stmtNotif = $pdo->prepare(
        'SELECT COUNT(*) FROM notifications WHERE user_id = ? AND target_role = ? AND is_read = 0'
    );
    $stmtNotif->execute([$user['id'], $role]);
    $unreadCount = (int) $stmtNotif->fetchColumn();

    if ($role === 'employer') {
        $navItems = [
            ['key' => 'home',       'label' => 'Home',      'icon' => 'fa-layer-group',   'url' => BASE_URL . '/employer/dashboard.php'],
            ['key' => 'post',       'label' => 'Post Job',  'icon' => 'fa-circle-plus',   'url' => BASE_URL . '/employer/post-job.php'],
            ['key' => 'interviews', 'label' => 'Interview', 'icon' => 'fa-video',         'url' => BASE_URL . '/employer/interviews.php'],
            ['key' => 'profile',    'label' => 'Profile',   'icon' => 'fa-building-user', 'url' => BASE_URL . '/employer/profile.php'],
        ];
        $searchUrl = BASE_URL . '/employer/search.php';
        $roleBadge = 'Employer Mode';
    } else {
        $navItems = [
            ['key' => 'home',       'label' => 'Home',      'icon' => 'fa-layer-group',   'url' => BASE_URL . '/jobseeker/dashboard.php'],
            ['key' => 'apply',      'label' => 'Apply',     'icon' => 'fa-briefcase',     'url' => BASE_URL . '/jobseeker/apply.php'],
            ['key' => 'interviews', 'label' => 'Interview', 'icon' => 'fa-video',         'url' => BASE_URL . '/jobseeker/interviews.php'],
            ['key' => 'profile',    'label' => 'Profile',   'icon' => 'fa-user-tie',      'url' => BASE_URL . '/jobseeker/profile.php'],
        ];
        $searchUrl = BASE_URL . '/jobseeker/apply.php?tab=more';
        $roleBadge = 'Job Seeker Mode';
    }

    $flash = get_flash();
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> — HireSwipe</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css" rel="stylesheet">
    <link href="<?= BASE_URL ?>/assets/css/style.css" rel="stylesheet">
    <link href="<?= BASE_URL ?>/assets/css/dashboard.css" rel="stylesheet">
</head>
<body>
<div class="hs-app-shell">
    <!-- Desktop Sidebar -->
    <aside class="hs-sidebar">
        <a href="<?= BASE_URL ?>/index.php" class="hs-sidebar-brand">
            <span class="hs-brand-icon bg-white text-dark"><i class="fa-solid fa-bolt"></i></span>
            <span>Hire<span class="hs-brand-accent">Swipe</span></span>
        </a>

        <div class="px-2 mb-3">
            <span class="badge bg-white bg-opacity-10 text-light fw-medium px-3 py-2 w-100 text-start">
                <i class="fa-solid fa-circle text-warning me-2" style="font-size: 0.55rem;"></i><?= e($roleBadge) ?>
            </span>
        </div>

        <nav class="d-grid gap-1">
            <?php foreach ($navItems as $item): ?>
                <a href="<?= e($item['url']) ?>" class="hs-nav-link <?= $activeTab === $item['key'] ? 'active' : '' ?>">
                    <i class="fa-solid <?= e($item['icon']) ?> fa-fw"></i>
                    <span><?= e($item['label']) ?></span>
                </a>
            <?php endforeach; ?>

            <a href="<?= e($searchUrl) ?>" class="hs-nav-link <?= $activeTab === 'search' ? 'active' : '' ?>">
                <i class="fa-solid fa-magnifying-glass fa-fw"></i>
                <span>Search</span>
            </a>
        </nav>

        <div class="mt-auto pt-3 border-top border-white border-opacity-10 d-grid gap-2">
            <a href="<?= BASE_URL ?>/select-role.php" class="hs-nav-link small">
                <i class="fa-solid fa-repeat fa-fw"></i>
                <span>Switch Role</span>
            </a>
            <a href="<?= BASE_URL ?>/logout.php" class="hs-nav-link small text-warning">
                <i class="fa-solid fa-right-from-bracket fa-fw"></i>
                <span>Sign Out</span>
            </a>
        </div>
    </aside>

    <!-- Main Area -->
    <div class="hs-main-area">
        <header class="hs-topbar">
            <div class="d-flex align-items-center gap-3">
                <a href="<?= BASE_URL ?>/index.php" class="d-lg-none hs-brand text-decoration-none fs-5">
                    <span class="hs-brand-icon" style="width:30px;height:30px;font-size:.85rem;"><i class="fa-solid fa-bolt"></i></span>
                    <span>Hire<span class="hs-brand-accent">Swipe</span></span>
                </a>
                <h5 class="fw-bold mb-0 d-none d-lg-block" style="color: var(--hs-navy);"><?= e($pageTitle) ?></h5>
            </div>

            <div class="d-flex align-items-center gap-2">
                <a href="<?= e($searchUrl) ?>" class="hs-icon-btn" title="Search">
                    <i class="fa-solid fa-magnifying-glass"></i>
                </a>
                <a href="<?= BASE_URL ?>/<?= $role === 'employer' ? 'employer' : 'jobseeker' ?>/profile.php#notifications" class="hs-icon-btn" title="Notifications">
                    <i class="fa-regular fa-bell"></i>
                    <?php if ($unreadCount > 0): ?>
                        <span class="hs-notif-dot"><?= $unreadCount > 9 ? '9+' : $unreadCount ?></span>
                    <?php endif; ?>
                </a>
                <a href="<?= BASE_URL ?>/select-role.php" class="btn btn-sm btn-hs-outline d-none d-sm-inline-flex align-items-center gap-1 py-2">
                    <i class="fa-solid fa-repeat"></i> Switch
                </a>
            </div>
        </header>

        <main class="hs-content">
            <?php if ($flash): ?>
                <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show rounded-3 shadow-sm mb-4" role="alert">
                    <?= e($flash['message']) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>
            <?php render_subscription_banner($pdo, (int) $user['id']); ?>
    <?php
}

/**
 * Render closing layout and mobile bottom navigation.
 */
function render_dashboard_end(string $role, string $activeTab): void
{
    if ($role === 'employer') {
        $navItems = [
            ['key' => 'home',       'label' => 'Home',      'icon' => 'fa-layer-group',   'url' => BASE_URL . '/employer/dashboard.php'],
            ['key' => 'post',       'label' => 'Post Job',  'icon' => 'fa-circle-plus',   'url' => BASE_URL . '/employer/post-job.php'],
            ['key' => 'interviews', 'label' => 'Interview', 'icon' => 'fa-video',         'url' => BASE_URL . '/employer/interviews.php'],
            ['key' => 'profile',    'label' => 'Profile',   'icon' => 'fa-building-user', 'url' => BASE_URL . '/employer/profile.php'],
        ];
    } else {
        $navItems = [
            ['key' => 'home',       'label' => 'Home',      'icon' => 'fa-layer-group',   'url' => BASE_URL . '/jobseeker/dashboard.php'],
            ['key' => 'apply',      'label' => 'Apply',     'icon' => 'fa-briefcase',     'url' => BASE_URL . '/jobseeker/apply.php'],
            ['key' => 'interviews', 'label' => 'Interview', 'icon' => 'fa-video',         'url' => BASE_URL . '/jobseeker/interviews.php'],
            ['key' => 'profile',    'label' => 'Profile',   'icon' => 'fa-user-tie',      'url' => BASE_URL . '/jobseeker/profile.php'],
        ];
    }
    ?>
        </main>
    </div>
</div>

<!-- Mobile Bottom Navigation Bar -->
<nav class="hs-bottom-nav" aria-label="Mobile Navigation">
    <div class="hs-bottom-nav-inner">
        <?php foreach ($navItems as $item): ?>
            <a href="<?= e($item['url']) ?>" class="hs-bottom-item <?= $activeTab === $item['key'] ? 'active' : '' ?>">
                <i class="fa-solid <?= e($item['icon']) ?>"></i>
                <span><?= e($item['label']) ?></span>
            </a>
        <?php endforeach; ?>
    </div>
</nav>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
    <?php
}