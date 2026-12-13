<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
requireRole(['Citizen']);

$pageTitle = 'My Missing Person Reports | RescueMind';
$reports = [];
$pageError = '';

try {
    $stmt = databaseConnection()->prepare(
        'SELECT id, tracking_code, missing_person_name, age, gender, photo_filename,
                last_known_location, date_last_seen, physical_description,
                reporter_name, reporter_phone, review_status, case_status, created_at
         FROM missing_person_reports
         WHERE reporter_user_id = :reporter_user_id
         ORDER BY created_at DESC, id DESC'
    );
    $stmt->execute(['reporter_user_id' => (int) $_SESSION['user_id']]);
    $reports = $stmt->fetchAll();
} catch (Throwable $exception) {
    error_log('Missing-person tracking list error: ' . $exception->getMessage());
    $pageError = 'Your missing-person reports could not be loaded.';
}

require_once __DIR__ . '/../includes/header.php';
?>
<main class="app-shell">
    <?php require __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="app-main">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-4">
            <div>
                <p class="section-kicker mb-1">Private tracking</p>
                <h1 class="h2 mb-1">My missing person reports</h1>
                <p class="text-secondary mb-0">Only reports submitted from your account are shown here.</p>
            </div>
            <a class="btn btn-success" href="<?= $baseUrl ?>/missing-persons/report.php">Report a missing person</a>
        </div>
        <?php if ($pageError !== ''): ?>
            <div class="alert alert-danger"><?= esc($pageError) ?></div>
        <?php elseif (!$reports): ?>
            <div class="dashboard-card">
                <p class="text-secondary mb-0">You have not submitted any missing-person reports.</p>
            </div>
        <?php else: ?>
            <div class="row g-4">
                <?php foreach ($reports as $report): ?>
                    <?php
                    $reviewBadge = ['Pending' => 'warning', 'Verified' => 'success', 'Rejected' => 'secondary'][$report['review_status']] ?? 'secondary';
                    $caseBadge = ['Missing' => 'danger', 'Found' => 'success', 'Closed' => 'secondary'][$report['case_status']] ?? 'secondary';
                    ?>
                    <div class="col-12">
                        <article class="dashboard-card">
                            <div class="row g-3">
                                <div class="col-sm-4 col-md-3 col-lg-2">
                                    <img class="img-fluid rounded" src="<?= $baseUrl ?>/missing-persons/photo.php?id=<?= (int) $report['id'] ?>" alt="Private photograph for <?= esc((string) $report['missing_person_name']) ?>" loading="lazy">
                                </div>
                                <div class="col-sm-8 col-md-9 col-lg-10">
                                    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
                                        <div>
                                            <h2 class="h5 mb-1"><?= esc((string) $report['missing_person_name']) ?> <span class="text-secondary fw-normal">(<?= (int) $report['age'] ?>)</span></h2>
                                            <p class="small text-secondary mb-2">Tracking ID: <code><?= esc((string) $report['tracking_code']) ?></code> · Submitted <?= esc((string) $report['created_at']) ?></p>
                                        </div>
                                        <div class="d-flex gap-2">
                                            <span class="badge text-bg-<?= esc($reviewBadge) ?>">Review: <?= esc((string) $report['review_status']) ?></span>
                                            <span class="badge text-bg-<?= esc($caseBadge) ?>">Case: <?= esc((string) $report['case_status']) ?></span>
                                        </div>
                                    </div>
                                    <dl class="row mb-0 small">
                                        <?php if ($report['gender'] !== null && $report['gender'] !== ''): ?><dt class="col-sm-3">Gender</dt><dd class="col-sm-9"><?= esc((string) $report['gender']) ?></dd><?php endif; ?>
                                        <dt class="col-sm-3">Last known location</dt><dd class="col-sm-9"><?= esc((string) $report['last_known_location']) ?></dd>
                                        <dt class="col-sm-3">Date last seen</dt><dd class="col-sm-9"><?= esc((string) $report['date_last_seen']) ?></dd>
                                        <dt class="col-sm-3">Physical description</dt><dd class="col-sm-9"><?= nl2br(esc((string) $report['physical_description'])) ?></dd>
                                        <dt class="col-sm-3">Reporter contact</dt><dd class="col-sm-9"><?= esc((string) $report['reporter_name']) ?> · <?= esc((string) $report['reporter_phone']) ?></dd>
                                    </dl>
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
