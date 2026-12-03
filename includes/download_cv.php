<?php
declare(strict_types=1);

require_once __DIR__ . '/auth.php';

$user = require_auth();
$seekerId = filter_input(INPUT_GET, 'seeker_id', FILTER_VALIDATE_INT);

if (!$seekerId || $seekerId <= 0) {
    http_response_code(400);
    exit('Invalid candidate reference.');
}

$pdo = getDB();
$stmt = $pdo->prepare('SELECT user_id, cv_path, cv_original_name FROM job_seeker_profiles WHERE id = ? AND is_completed = 1 LIMIT 1');
$stmt->execute([$seekerId]);
$profile = $stmt->fetch();

if (!$profile || empty($profile['cv_path'])) {
    http_response_code(404);
    exit('CV document not found.');
}

// Role-based access check: must be an employer with a profile or the candidate themselves
$isOwner = ((int) $profile['user_id'] === (int) $user['id']);
$isEmployer = has_profile((int) $user['id'], 'employer');

if (!$isOwner && !$isEmployer) {
    http_response_code(403);
    exit('Access denied.');
}

$uploadsRoot = realpath(__DIR__ . '/../uploads/cvs');
$fullPath = realpath(__DIR__ . '/../' . $profile['cv_path']);

if (!$uploadsRoot || !$fullPath || !str_starts_with($fullPath, $uploadsRoot) || !is_file($fullPath)) {
    http_response_code(404);
    exit('CV file is no longer available.');
}

$downloadName = preg_replace('/[^a-zA-Z0-9._-]/', '_', (string) ($profile['cv_original_name'] ?: 'candidate_cv.pdf'));

header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $downloadName . '"');
header('Content-Length: ' . filesize($fullPath));
header('X-Content-Type-Options: nosniff');
readfile($fullPath);
exit;