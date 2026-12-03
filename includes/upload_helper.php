<?php
declare(strict_types=1);

const UPLOAD_ROOT = __DIR__ . '/../uploads';

/**
 * Ensure destination upload directory exists.
 */
function ensure_upload_dir(string $subDir): string
{
    $path = UPLOAD_ROOT . '/' . trim($subDir, '/');
    if (!is_dir($path) && !mkdir($path, 0755, true) && !is_dir($path)) {
        throw new RuntimeException('Could not initialize upload directory.');
    }
    return $path;
}

/**
 * Format bytes into a readable string (e.g., 420 KB, 1.8 MB).
 */
function format_bytes(int $bytes): string
{
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 2) . ' MB';
    }
    if ($bytes >= 1024) {
        return number_format($bytes / 1024, 1) . ' KB';
    }
    return $bytes . ' B';
}

/**
 * Detect actual file MIME type from binary contents.
 */
function detect_mime_type(string $tmpPath): string
{
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($tmpPath);
    return is_string($mime) ? $mime : '';
}

/**
 * Upload and validate a JPG or PNG image with optional GD compression.
 * Returns ['path' => 'uploads/...', 'original_name' => '...', 'size' => int]
 */
function handle_image_upload(
    array $file,
    string $subDir,
    int $maxBytes = 1048576,
    bool $compressIfLarge = true
): array {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('Image upload failed. Please select a valid JPG or PNG file.');
    }

    $tmpPath = (string) $file['tmp_name'];
    if (!is_uploaded_file($tmpPath)) {
        throw new RuntimeException('Invalid upload source.');
    }

    $mime = detect_mime_type($tmpPath);
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
    ];

    if (!isset($allowed[$mime])) {
        throw new RuntimeException('Only JPG and PNG images are allowed.');
    }

    $ext = $allowed[$mime];
    $destDir = ensure_upload_dir($subDir);
    $safeName = bin2hex(random_bytes(16)) . '.' . $ext;
    $destPath = $destDir . '/' . $safeName;
    $rawSize = (int) $file['size'];

    // Server-side GD compression if image exceeds limit and GD is available
    if ($compressIfLarge && $rawSize > $maxBytes && extension_loaded('gd')) {
        $srcImg = ($mime === 'image/jpeg') ? @imagecreatefromjpeg($tmpPath) : @imagecreatefrompng($tmpPath);
        if ($srcImg === false) {
            throw new RuntimeException('Uploaded image appears to be corrupted.');
        }

        $origW = imagesx($srcImg);
        $origH = imagesy($srcImg);
        $maxDim = 1200;

        if ($origW > $maxDim || $origH > $maxDim) {
            $scale = min($maxDim / $origW, $maxDim / $origH);
            $newW = max(1, (int) round($origW * $scale));
            $newH = max(1, (int) round($origH * $scale));
            $resized = imagecreatetruecolor($newW, $newH);

            if ($mime === 'image/png') {
                imagealphablending($resized, false);
                imagesavealpha($resized, true);
            }

            imagecopyresampled($resized, $srcImg, 0, 0, 0, 0, $newW, $newH, $origW, $origH);
            imagedestroy($srcImg);
            $srcImg = $resized;
        }

        // Convert oversized images to optimized JPEG to reliably hit <= 1 MB
        $safeName = bin2hex(random_bytes(16)) . '.jpg';
        $destPath = $destDir . '/' . $safeName;
        $quality = 82;

        do {
            imagejpeg($srcImg, $destPath, $quality);
            clearstatcache(true, $destPath);
            $finalSize = (int) filesize($destPath);
            $quality -= 10;
        } while ($finalSize > $maxBytes && $quality >= 35);

        imagedestroy($srcImg);

        if ($finalSize > $maxBytes) {
            @unlink($destPath);
            throw new RuntimeException('Image still exceeds ' . format_bytes($maxBytes) . ' after compression.');
        }

        return [
            'path'          => 'uploads/' . trim($subDir, '/') . '/' . $safeName,
            'original_name' => basename((string) $file['name']),
            'size'          => $finalSize,
        ];
    }

    if ($rawSize > $maxBytes) {
        throw new RuntimeException('Image exceeds the maximum allowed size of ' . format_bytes($maxBytes) . '.');
    }

    if (!move_uploaded_file($tmpPath, $destPath)) {
        throw new RuntimeException('Failed to store uploaded image.');
    }

    return [
        'path'          => 'uploads/' . trim($subDir, '/') . '/' . $safeName,
        'original_name' => basename((string) $file['name']),
        'size'          => $rawSize,
    ];
}

/**
 * Upload and validate a PDF file (CV or Certificate attachment).
 * Returns ['path' => 'uploads/...', 'original_name' => '...', 'size' => int]
 */
function handle_pdf_upload(array $file, string $subDir, int $maxBytes = 5242880): array
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        throw new RuntimeException('PDF upload failed. Please try again.');
    }

    $tmpPath = (string) $file['tmp_name'];
    if (!is_uploaded_file($tmpPath)) {
        throw new RuntimeException('Invalid PDF upload source.');
    }

    $rawSize = (int) $file['size'];
    if ($rawSize <= 0 || $rawSize > $maxBytes) {
        throw new RuntimeException('PDF file must be ' . format_bytes($maxBytes) . ' or smaller.');
    }

    $mime = detect_mime_type($tmpPath);
    if ($mime !== 'application/pdf') {
        throw new RuntimeException('Invalid file type. Only PDF documents are accepted.');
    }

    // Verify PDF magic header (%PDF-)
    $handle = fopen($tmpPath, 'rb');
    $header = $handle ? fread($handle, 5) : '';
    if ($handle) {
        fclose($handle);
    }
    if ($header !== '%PDF-') {
        throw new RuntimeException('Uploaded file is not a valid PDF document.');
    }

    $destDir = ensure_upload_dir($subDir);
    $safeName = bin2hex(random_bytes(16)) . '.pdf';
    $destPath = $destDir . '/' . $safeName;

    if (!move_uploaded_file($tmpPath, $destPath)) {
        throw new RuntimeException('Failed to store PDF document.');
    }

    return [
        'path'          => 'uploads/' . trim($subDir, '/') . '/' . $safeName,
        'original_name' => basename((string) $file['name']),
        'size'          => $rawSize,
    ];
}

/**
 * Safely remove a previously stored file if replaced or rolled back.
 */
function delete_uploaded_file(?string $relativePath): void
{
    if (!$relativePath || !str_starts_with($relativePath, 'uploads/')) {
        return;
    }
    $fullPath = realpath(__DIR__ . '/../' . $relativePath);
    $uploadsRoot = realpath(UPLOAD_ROOT);
    if ($fullPath && $uploadsRoot && str_starts_with($fullPath, $uploadsRoot) && is_file($fullPath)) {
        @unlink($fullPath);
    }
}