<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/missing_person_photos.php';

$reportId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if ($reportId === false || $reportId < 1) {
    http_response_code(404);
    exit;
}

try {
    $stmt = databaseConnection()->prepare(
        'SELECT reporter_user_id, review_status, case_status, photo_filename, photo_mime
         FROM missing_person_reports
         WHERE id = :id
         LIMIT 1'
    );
    $stmt->execute(['id' => $reportId]);
    $report = $stmt->fetch();
} catch (Throwable $exception) {
    error_log('Missing-person photo lookup error: ' . $exception->getMessage());
    http_response_code(404);
    exit;
}

if (!$report) {
    http_response_code(404);
    exit;
}

$role = (string) ($_SESSION['user']['role'] ?? '');
$isOwner = $role === 'Citizen' && isLoggedIn()
    && (int) $report['reporter_user_id'] === (int) $_SESSION['user_id'];
$isAdmin = $role === 'Admin' && isLoggedIn();
$isPublic = $report['review_status'] === 'Verified'
    && in_array($report['case_status'], ['Missing', 'Found'], true);
if (!$isOwner && !$isAdmin && !$isPublic) {
    http_response_code(404);
    exit;
}

$path = missingPersonPhotoPath((string) $report['photo_filename']);
if (
    $path === null
    || !is_file($path)
    || $report['photo_mime'] !== 'image/jpeg'
) {
    error_log('Missing-person photo file is unavailable for report ' . (int) $reportId);
    http_response_code(404);
    exit;
}

header('Content-Type: image/jpeg');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; sandbox");
header('Cache-Control: private, no-store, max-age=0');
header('Pragma: no-cache');
header('Content-Disposition: inline; filename="missing-person.jpg"');
readfile($path);
