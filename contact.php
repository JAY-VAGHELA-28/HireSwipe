<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth.php';

$errors = [];
$name = '';
$email = '';
$subject = '';
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Security token expired. Please refresh and submit again.';
    }

    $name    = trim((string) ($_POST['name'] ?? ''));
    $email   = trim((string) ($_POST['email'] ?? ''));
    $subject = trim((string) ($_POST['subject'] ?? ''));
    $message = trim((string) ($_POST['message'] ?? ''));

    if (strlen($name) < 2) $errors[] = 'Please enter your full name.';
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Please provide a valid email address.';
    if (strlen($subject) < 3) $errors[] = 'Please enter a message subject.';
    if (strlen($message) < 10) $errors[] = 'Please write at least 10 characters in your message.';

    if (empty($errors)) {
        try {
            $pdo = getDB();
            $pdo->exec(
                "CREATE TABLE IF NOT EXISTS `contact_messages` (
                    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    `name` VARCHAR(150) NOT NULL,
                    `email` VARCHAR(191) NOT NULL,
                    `subject` VARCHAR(191) NOT NULL,
                    `message` TEXT NOT NULL,
                    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );

            $stmt = $pdo->prepare(
                'INSERT INTO contact_messages (name, email, subject, message) VALUES (?, ?, ?, ?)'
            );
            $stmt->execute([$name, $email, $subject, $message]);

            set_flash('success', 'Thank you for contacting HireSwipe! Our team has received your inquiry.');
            redirect('contact.php');
        } catch (Throwable $e) {
            error_log('Contact Form Error: ' . $e->getMessage());
            $errors[] = 'Unable to send your message right now. Please try again later.';
        }
    }
}

$pageTitle = 'Contact Us — HireSwipe';
require_once __DIR__ . '/includes/header.php';
?>

<section class="py-5">
    <div class="container" style="max-width: 960px;">
        <div class="text-center mb-5">
            <span class="hs-section-label">Support &amp; Inquiries</span>
            <h2 class="fw-bold mt-2" style="color: var(--hs-navy);">Contact HireSwipe</h2>
            <p class="text-muted">Questions about hiring plans, employer onboarding, or technical support? Send us a message.</p>
        </div>

        <div class="row g-4">
            <div class="col-lg-5">
                <div class="hs-card p-4 h-100" style="background-color: var(--hs-navy); color: #fff;">
                    <h5 class="fw-bold mb-3">Get in Touch</h5>
                    <p class="small text-light opacity-75 mb-4">
                        Our recruitment support desk responds to employer and job seeker inquiries within one business day.
                    </p>
                    <div class="d-grid gap-3 small">
                        <div class="d-flex align-items-center gap-3">
                            <i class="fa-solid fa-envelope text-warning fa-fw fs-5"></i>
                            <span>support@hireswipe.local</span>
                        </div>
                        <div class="d-flex align-items-center gap-3">
                            <i class="fa-solid fa-location-dot text-warning fa-fw fs-5"></i>
                            <span>Ahmedabad, Gujarat, India</span>
                        </div>
                        <div class="d-flex align-items-center gap-3">
                            <i class="fa-solid fa-clock text-warning fa-fw fs-5"></i>
                            <span>Mon – Sat, 9:00 AM – 7:00 PM IST</span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-7">
                <div class="hs-card p-4">
                    <?php if (!empty($errors)): ?>
                        <div class="alert alert-danger rounded-3 small">
                            <ul class="mb-0 ps-3">
                                <?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <form method="POST" action="" novalidate>
                        <?= csrf_field() ?>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label small fw-medium">Full Name</label>
                                <input type="text" name="name" class="form-control" value="<?= e($name) ?>" placeholder="Your name" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-medium">Email Address</label>
                                <input type="email" name="email" class="form-control" value="<?= e($email) ?>" placeholder="you@example.com" required>
                            </div>
                            <div class="col-12">
                                <label class="form-label small fw-medium">Subject</label>
                                <input type="text" name="subject" class="form-control" value="<?= e($subject) ?>" placeholder="How can we help?" required>
                            </div>
                            <div class="col-12">
                                <label class="form-label small fw-medium">Message</label>
                                <textarea name="message" rows="5" class="form-control" placeholder="Share details of your question..." required><?= e($message) ?></textarea>
                            </div>
                            <div class="col-12">
                                <button type="submit" class="btn btn-hs-primary px-4">
                                    <i class="fa-solid fa-paper-plane me-1"></i> Send Message
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>