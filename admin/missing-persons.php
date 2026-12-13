<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
requireRole(['Admin']);

$pageTitle = 'Missing Person Reports | RescueMind';
$errors = [];
$success = '';
$pageError = '';
$pdo = databaseConnection();
$reviewStatuses = ['Pending', 'Verified', 'Rejected'];
$caseStatuses = ['Missing', 'Found', 'Closed'];

if (isset($_SESSION['missing_person_review_success'])) {
    $success = (string) $_SESSION['missing_person_review_success'];
    unset($_SESSION['missing_person_review_success']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $reportId = filter_var($_POST['report_id'] ?? null, FILTER_VALIDATE_INT);
    $reviewStatus = is_string($_POST['review_status'] ?? null) ? trim($_POST['review_status']) : '';
    $caseStatus = is_string($_POST['case_status'] ?? null) ? trim($_POST['case_status']) : '';
    $publicLocation = is_string($_POST['public_location'] ?? null) ? trim($_POST['public_location']) : '';
    $publicSummary = is_string($_POST['public_summary'] ?? null) ? trim($_POST['public_summary']) : '';

    if (!verifyCsrfToken()) {
        $errors[] = 'Your session expired. Please refresh and try again.';
    }
    if (
        $reportId === false || $reportId < 1
        || !in_array($reviewStatus, $reviewStatuses, true)
        || !in_array($caseStatus, $caseStatuses, true)
    ) {
        $errors[] = 'Choose a valid report and status.';
    }
    if (strlen($publicLocation) > 255 || strlen($publicSummary) > 1200) {
        $errors[] = 'Public location must be 255 characters or fewer and summary 1,200 characters or fewer.';
    }
    if ($reviewStatus === 'Verified' && ($publicLocation === '' || $publicSummary === '')) {
        $errors[] = 'Add a general public area and reviewed public summary before verifying and publishing a report.';
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();
            $exists = $pdo->prepare(
                'SELECT id FROM missing_person_reports WHERE id = :id FOR UPDATE'
            );
            $exists->execute(['id' => $reportId]);
            if (!$exists->fetchColumn()) {
                $errors[] = 'That missing-person report could not be found.';
            } else {
                $update = $pdo->prepare(
                    'UPDATE missing_person_reports
                     SET review_status = :review_status, case_status = :case_status,
                         public_location = :public_location, public_summary = :public_summary,
                         reviewed_by = :reviewed_by, reviewed_at = CURRENT_TIMESTAMP
                     WHERE id = :id'
                );
                $update->execute([
                    'review_status' => $reviewStatus,
                    'case_status' => $caseStatus,
                    'public_location' => $publicLocation === '' ? null : $publicLocation,
                    'public_summary' => $publicSummary === '' ? null : $publicSummary,
                    'reviewed_by' => (int) $_SESSION['user_id'],
                    'id' => $reportId,
                ]);
                if (tableExists('audit_logs')) {
                    $audit = $pdo->prepare(
                        'INSERT INTO audit_logs (user_id, action, entity_type, entity_id, details, ip_address)
                         VALUES (:user_id, :action, :entity_type, :entity_id, :details, :ip_address)'
                    );
                    $audit->execute([
                        'user_id' => (int) $_SESSION['user_id'],
                        'action' => 'admin.missing_person.reviewed',
                        'entity_type' => 'missing_person_report',
                        'entity_id' => $reportId,
                        'details' => json_encode([
                            'review_status' => $reviewStatus,
                            'case_status' => $caseStatus,
                        ], JSON_THROW_ON_ERROR),
                        'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
                    ]);
                }
            }

            if ($errors) {
                $pdo->rollBack();
            } else {
                $pdo->commit();
                $_SESSION['missing_person_review_success'] = 'Missing-person report review saved.';
                header('Location: /rescuemind/admin/missing-persons.php');
                exit;
            }
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Missing-person review error: ' . $exception->getMessage());
            $errors[] = 'The missing-person report could not be updated.';
        }
    }
}

try {
    $reports = $pdo->query(
        'SELECT m.*, u.full_name AS account_name
         FROM missing_person_reports m
         LEFT JOIN users u ON u.id = m.reporter_user_id
         ORDER BY FIELD(m.review_status, \'Pending\', \'Verified\', \'Rejected\'), m.created_at DESC, m.id DESC'
    )->fetchAll();
    $counts = ['Pending' => 0, 'Verified' => 0, 'Rejected' => 0];
    foreach ($pdo->query('SELECT review_status, COUNT(*) AS total FROM missing_person_reports GROUP BY review_status') as $count) {
        if (isset($counts[$count['review_status']])) {
            $counts[$count['review_status']] = (int) $count['total'];
        }
    }
} catch (Throwable $exception) {
    error_log('Missing-person admin list error: ' . $exception->getMessage());
    $reports = [];
    $counts = ['Pending' => 0, 'Verified' => 0, 'Rejected' => 0];
    $pageError = 'Missing-person reports could not be loaded.';
}

require_once __DIR__ . '/../includes/header.php';
?>
<main class="app-shell">
    <?php require __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="app-main">
        <div class="mb-4">
            <p class="section-kicker mb-1">Administration</p>
            <h1 class="h2 mb-1">Missing-person reports</h1>
            <p class="text-secondary mb-0">Review private details. A report is published only after verification and an admin-written public area and summary are saved.</p>
        </div>
        <?php if ($success !== ''): ?><div class="alert alert-success" role="status"><?= esc($success) ?></div><?php endif; ?>
        <?php foreach ($errors as $error): ?><div class="alert alert-danger" role="alert"><?= esc($error) ?></div><?php endforeach; ?>
        <?php if ($pageError !== ''): ?><div class="alert alert-danger"><?= esc($pageError) ?></div><?php endif; ?>

        <div class="row g-3 mb-4">
            <?php foreach (['Pending' => 'warning', 'Verified' => 'success', 'Rejected' => 'secondary'] as $status => $color): ?>
                <div class="col-4"><div class="dashboard-card"><p class="text-secondary mb-2"><?= esc($status) ?> review</p><div class="dashboard-stat"><?= (int) $counts[$status] ?></div></div></div>
            <?php endforeach; ?>
        </div>

        <?php if (!$pageError && !$reports): ?>
            <div class="dashboard-card"><p class="text-secondary mb-0">No missing-person reports have been submitted.</p></div>
        <?php elseif ($reports): ?>
            <div class="row g-4">
                <?php foreach ($reports as $report): ?>
                    <?php
                    $reviewBadge = ['Pending' => 'warning', 'Verified' => 'success', 'Rejected' => 'secondary'][$report['review_status']] ?? 'secondary';
                    $caseBadge = ['Missing' => 'danger', 'Found' => 'success', 'Closed' => 'secondary'][$report['case_status']] ?? 'secondary';
                    ?>
                    <div class="col-12">
                        <article class="dashboard-card">
                            <div class="row g-4">
                                <div class="col-lg-7">
                                    <div class="d-flex gap-3">
                                        <img src="<?= $baseUrl ?>/missing-persons/photo.php?id=<?= (int) $report['id'] ?>" alt="Private photograph of <?= esc((string) $report['missing_person_name']) ?>" class="rounded" style="width: 128px; height: 160px; object-fit: cover;" loading="lazy">
                                        <div>
                                            <h2 class="h5 mb-1"><?= esc((string) $report['missing_person_name']) ?> <span class="text-secondary fw-normal">(<?= (int) $report['age'] ?>)</span></h2>
                                            <p class="small text-secondary mb-2">
                                                <?= esc((string) $report['tracking_code']) ?>
                                                <?php if ($report['gender'] !== null && $report['gender'] !== ''): ?> · <?= esc((string) $report['gender']) ?><?php endif; ?>
                                            </p>
                                            <span class="badge text-bg-<?= esc($reviewBadge) ?>">Review: <?= esc((string) $report['review_status']) ?></span>
                                            <span class="badge text-bg-<?= esc($caseBadge) ?>">Case: <?= esc((string) $report['case_status']) ?></span>
                                        </div>
                                    </div>
                                    <dl class="row small mt-3 mb-0">
                                        <dt class="col-sm-4">Exact last known location</dt><dd class="col-sm-8"><?= esc((string) $report['last_known_location']) ?></dd>
                                        <dt class="col-sm-4">Date last seen</dt><dd class="col-sm-8"><?= esc((string) $report['date_last_seen']) ?></dd>
                                        <dt class="col-sm-4">Physical description</dt><dd class="col-sm-8"><?= nl2br(esc((string) $report['physical_description'])) ?></dd>
                                        <dt class="col-sm-4">Reporter</dt><dd class="col-sm-8"><?= esc((string) $report['reporter_name']) ?> · <a href="tel:<?= esc((string) $report['reporter_phone']) ?>"><?= esc((string) $report['reporter_phone']) ?></a><div class="text-secondary">Account: <?= esc((string) ($report['account_name'] ?? 'Unavailable')) ?></div></dd>
                                    </dl>
                                </div>
                                <div class="col-lg-5">
                                    <form method="post" class="row g-3">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="report_id" value="<?= (int) $report['id'] ?>">
                                        <div class="col-md-6">
                                            <label class="form-label" for="reviewStatus<?= (int) $report['id'] ?>">Verification</label>
                                            <select class="form-select" id="reviewStatus<?= (int) $report['id'] ?>" name="review_status" required>
                                                <?php foreach ($reviewStatuses as $status): ?>
                                                    <option value="<?= esc($status) ?>" <?= $report['review_status'] === $status ? 'selected' : '' ?>><?= esc($status) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label" for="caseStatus<?= (int) $report['id'] ?>">Case status</label>
                                            <select class="form-select" id="caseStatus<?= (int) $report['id'] ?>" name="case_status" required>
                                                <?php foreach ($caseStatuses as $status): ?>
                                                    <option value="<?= esc($status) ?>" <?= $report['case_status'] === $status ? 'selected' : '' ?>><?= esc($status) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label" for="publicLocation<?= (int) $report['id'] ?>">Public area (general, not exact)</label>
                                            <input class="form-control" id="publicLocation<?= (int) $report['id'] ?>" name="public_location" maxlength="255" value="<?= esc((string) ($report['public_location'] ?? '')) ?>" placeholder="District or broad area">
                                        </div>
                                        <div class="col-12">
                                            <label class="form-label" for="publicSummary<?= (int) $report['id'] ?>">Reviewed public summary</label>
                                            <textarea class="form-control" id="publicSummary<?= (int) $report['id'] ?>" name="public_summary" rows="3" maxlength="1200" placeholder="Share only details suitable for public release."><?= esc((string) ($report['public_summary'] ?? '')) ?></textarea>
                                        </div>
                                        <div class="col-12">
                                            <button class="btn btn-success" type="submit">Save review and status</button>
                                            <span class="small text-secondary ms-2">Submitted <?= esc((string) $report['created_at']) ?></span>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        </article>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
