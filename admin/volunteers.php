<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
requireRole(['Admin']);

$pageTitle = 'Volunteer Applications | RescueMind';
$errors = [];
$success = '';
$pageError = '';
$pdo = databaseConnection();

if (isset($_SESSION['volunteer_review_success'])) {
    $success = (string) $_SESSION['volunteer_review_success'];
    unset($_SESSION['volunteer_review_success']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $applicationId = filter_var($_POST['application_id'] ?? null, FILTER_VALIDATE_INT);
    $decision = is_string($_POST['decision'] ?? null) ? $_POST['decision'] : '';
    if (!verifyCsrfToken()) {
        $errors[] = 'Your session expired. Please refresh and try again.';
    }
    if ($applicationId === false || $applicationId < 1 || !in_array($decision, ['approve', 'reject'], true)) {
        $errors[] = 'Choose a valid application and review decision.';
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();
            $applicationStmt = $pdo->prepare(
                'SELECT id, full_name, status
                 FROM volunteer_applications
                 WHERE id = :id
                 FOR UPDATE'
            );
            $applicationStmt->execute(['id' => $applicationId]);
            $application = $applicationStmt->fetch();
            if (!$application) {
                $errors[] = 'That volunteer application could not be found.';
            } elseif ($application['status'] !== 'Pending') {
                $errors[] = 'Only pending applications can be reviewed.';
            } else {
                $status = $decision === 'approve' ? 'Approved' : 'Rejected';
                $update = $pdo->prepare(
                    'UPDATE volunteer_applications
                     SET status = :status, reviewed_by = :reviewed_by, reviewed_at = CURRENT_TIMESTAMP
                     WHERE id = :id AND status = \'Pending\''
                );
                $update->execute([
                    'status' => $status,
                    'reviewed_by' => (int) $_SESSION['user_id'],
                    'id' => $applicationId,
                ]);
                if ($update->rowCount() !== 1) {
                    $errors[] = 'The application changed while it was being reviewed. Refresh and try again.';
                } elseif (tableExists('audit_logs')) {
                    $audit = $pdo->prepare(
                        'INSERT INTO audit_logs (user_id, action, entity_type, entity_id, details, ip_address)
                         VALUES (:user_id, :action, :entity_type, :entity_id, :details, :ip_address)'
                    );
                    $audit->execute([
                        'user_id' => (int) $_SESSION['user_id'],
                        'action' => 'volunteer.application.' . strtolower($status),
                        'entity_type' => 'volunteer_application',
                        'entity_id' => $applicationId,
                        'details' => json_encode(['status' => $status], JSON_THROW_ON_ERROR),
                        'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
                    ]);
                }
            }

            if ($errors) {
                $pdo->rollBack();
            } else {
                $pdo->commit();
                $_SESSION['volunteer_review_success'] = 'Volunteer application ' . strtolower($status) . '.';
                header('Location: /rescuemind/admin/volunteers.php');
                exit;
            }
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Volunteer application review error: ' . $exception->getMessage());
            $errors[] = 'The volunteer application could not be reviewed.';
        }
    }
}

try {
    $applications = $pdo->query(
        "SELECT v.*, u.full_name AS reviewer_name
         FROM volunteer_applications v
         LEFT JOIN users u ON u.id = v.reviewed_by
         ORDER BY FIELD(v.status, 'Pending', 'Approved', 'Rejected'), v.created_at DESC"
    )->fetchAll();
    $counts = ['Pending' => 0, 'Approved' => 0, 'Rejected' => 0];
    foreach ($pdo->query('SELECT status, COUNT(*) AS total FROM volunteer_applications GROUP BY status') as $count) {
        if (isset($counts[$count['status']])) {
            $counts[$count['status']] = (int) $count['total'];
        }
    }
} catch (Throwable $exception) {
    error_log('Volunteer application list error: ' . $exception->getMessage());
    $applications = [];
    $counts = ['Pending' => 0, 'Approved' => 0, 'Rejected' => 0];
    $pageError = 'Volunteer applications could not be loaded.';
}

require_once __DIR__ . '/../includes/header.php';
?>
<main class="app-shell">
    <?php require __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="app-main">
        <div class="mb-4">
            <p class="section-kicker mb-1">Administration</p>
            <h1 class="h2 mb-1">Volunteer applications</h1>
            <p class="text-secondary mb-0">Review offers of help. Only approved volunteers are shown to coordinators for assignment.</p>
        </div>
        <?php if ($success !== ''): ?><div class="alert alert-success" role="status"><?= esc($success) ?></div><?php endif; ?>
        <?php foreach ($errors as $error): ?><div class="alert alert-danger" role="alert"><?= esc($error) ?></div><?php endforeach; ?>
        <?php if ($pageError !== ''): ?><div class="alert alert-danger"><?= esc($pageError) ?></div><?php endif; ?>

        <div class="row g-3 mb-4">
            <?php foreach (['Pending' => 'warning', 'Approved' => 'success', 'Rejected' => 'secondary'] as $status => $color): ?>
                <div class="col-4"><div class="dashboard-card"><p class="text-secondary mb-2"><?= esc($status) ?></p><div class="dashboard-stat"><?= (int) $counts[$status] ?></div></div></div>
            <?php endforeach; ?>
        </div>

        <?php if (!$pageError && !$applications): ?>
            <div class="dashboard-card"><p class="text-secondary mb-0">No volunteer applications have been submitted yet.</p></div>
        <?php elseif ($applications): ?>
            <div class="dashboard-card table-responsive">
                <table class="table align-middle mb-0">
                    <thead><tr><th>Applicant</th><th>Contact</th><th>Location</th><th>Help offered</th><th>Availability and details</th><th>Status</th><th>Review</th></tr></thead>
                    <tbody>
                        <?php foreach ($applications as $item): ?>
                            <?php $badge = ['Pending' => 'warning', 'Approved' => 'success', 'Rejected' => 'secondary'][$item['status']] ?? 'secondary'; ?>
                            <tr>
                                <td><strong><?= esc((string) $item['full_name']) ?></strong><div class="small text-secondary"><?= esc((string) $item['created_at']) ?></div></td>
                                <td><a href="tel:<?= esc((string) $item['mobile_number']) ?>"><?= esc((string) $item['mobile_number']) ?></a><?php if ($item['email']): ?><div><a class="small" href="mailto:<?= esc((string) $item['email']) ?>"><?= esc((string) $item['email']) ?></a></div><?php endif; ?></td>
                                <td><?= esc((string) $item['location']) ?></td>
                                <td><?= esc((string) $item['help_type']) ?></td>
                                <td><strong><?= esc((string) $item['availability']) ?></strong><div class="small text-secondary"><?= nl2br(esc((string) $item['description'])) ?></div></td>
                                <td><span class="badge text-bg-<?= esc($badge) ?>"><?= esc((string) $item['status']) ?></span><?php if ($item['reviewer_name']): ?><div class="small text-secondary">By <?= esc((string) $item['reviewer_name']) ?></div><?php endif; ?></td>
                                <td>
                                    <?php if ($item['status'] === 'Pending'): ?>
                                        <div class="d-flex flex-wrap gap-2">
                                            <form method="post">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="application_id" value="<?= (int) $item['id'] ?>">
                                                <input type="hidden" name="decision" value="approve">
                                                <button class="btn btn-sm btn-success" type="submit">Approve</button>
                                            </form>
                                            <form method="post">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="application_id" value="<?= (int) $item['id'] ?>">
                                                <input type="hidden" name="decision" value="reject">
                                                <button class="btn btn-sm btn-outline-danger" type="submit">Reject</button>
                                            </form>
                                        </div>
                                    <?php else: ?>
                                        <span class="text-secondary">Reviewed</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
