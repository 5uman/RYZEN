<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

$pageTitle = 'Verified Missing Person Reports | RescueMind';
$reports = [];
$pageError = '';

try {
    $reports = databaseConnection()->query(
        "SELECT id, missing_person_name, age, gender, date_last_seen,
                public_location, public_summary, case_status
         FROM missing_person_reports
         WHERE review_status = 'Verified' AND case_status IN ('Missing', 'Found')
         ORDER BY FIELD(case_status, 'Missing', 'Found'), date_last_seen DESC, id DESC"
    )->fetchAll();
} catch (Throwable $exception) {
    error_log('Public missing-person list error: ' . $exception->getMessage());
    $pageError = 'Verified missing-person reports could not be loaded.';
}

require_once __DIR__ . '/../includes/header.php';
?>
<main class="section-space">
    <div class="container">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-4">
            <div>
                <p class="section-kicker mb-1">Community alerts</p>
                <h1 class="h2 mb-2">Verified missing-person reports</h1>
                <p class="text-secondary mb-0">Only reports verified by an administrator appear here. Reporter contact details, exact locations, and full submitted descriptions remain private.</p>
            </div>
            <?php if (($_SESSION['user']['role'] ?? '') === 'Citizen'): ?>
                <a class="btn btn-success" href="<?= $baseUrl ?>/missing-persons/report.php">Report a missing person</a>
            <?php else: ?>
                <a class="btn btn-outline-success" href="<?= $baseUrl ?>/login.php">Sign in to submit a report</a>
            <?php endif; ?>
        </div>
        <?php if ($pageError !== ''): ?>
            <div class="alert alert-danger"><?= esc($pageError) ?></div>
        <?php elseif (!$reports): ?>
            <div class="dashboard-card"><p class="text-secondary mb-0">There are no verified, active missing-person alerts at this time.</p></div>
        <?php else: ?>
            <div class="row g-4">
                <?php foreach ($reports as $report): ?>
                    <?php $badge = $report['case_status'] === 'Found' ? 'success' : 'danger'; ?>
                    <div class="col-md-6 col-xl-4">
                        <article class="dashboard-card h-100">
                            <img class="img-fluid rounded mb-3 w-100" src="<?= $baseUrl ?>/missing-persons/photo.php?id=<?= (int) $report['id'] ?>" alt="Administrator-approved photograph of <?= esc((string) $report['missing_person_name']) ?>" loading="lazy">
                            <div class="d-flex justify-content-between align-items-start gap-2">
                                <h2 class="h5 mb-2"><?= esc((string) $report['missing_person_name']) ?></h2>
                                <span class="badge text-bg-<?= esc($badge) ?>"><?= esc((string) $report['case_status']) ?></span>
                            </div>
                            <p class="small text-secondary mb-2">
                                Age <?= (int) $report['age'] ?>
                                <?php if ($report['gender'] !== null && $report['gender'] !== ''): ?> · <?= esc((string) $report['gender']) ?><?php endif; ?>
                                · Last seen <?= esc((string) $report['date_last_seen']) ?>
                            </p>
                            <p class="small mb-2"><strong>Area:</strong> <?= esc((string) $report['public_location']) ?></p>
                            <p class="mb-0"><?= nl2br(esc((string) $report['public_summary'])) ?></p>
                        </article>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
