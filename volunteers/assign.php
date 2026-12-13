<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
requireRole(['Coordinator', 'Admin']);

$pageTitle = 'Assign Volunteers | RescueMind';
$errors = [];
$success = '';
$pageError = '';
$pdo = databaseConnection();
$reportTable = tableExists('emergency_reports')
    ? 'emergency_reports'
    : (tableExists('disaster_reports') ? 'disaster_reports' : '');

if (isset($_SESSION['volunteer_assignment_success'])) {
    $success = (string) $_SESSION['volunteer_assignment_success'];
    unset($_SESSION['volunteer_assignment_success']);
}

$writeAudit = static function (string $action, int $assignmentId, array $details) use ($pdo): void {
    if (!tableExists('audit_logs')) {
        return;
    }
    $audit = $pdo->prepare(
        'INSERT INTO audit_logs (user_id, action, entity_type, entity_id, details, ip_address)
         VALUES (:user_id, :action, :entity_type, :entity_id, :details, :ip_address)'
    );
    $audit->execute([
        'user_id' => (int) $_SESSION['user_id'],
        'action' => $action,
        'entity_type' => 'volunteer_assignment',
        'entity_id' => $assignmentId,
        'details' => json_encode($details, JSON_THROW_ON_ERROR),
        'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
    ]);
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
    if (!verifyCsrfToken()) {
        $errors[] = 'Your session expired. Please refresh and try again.';
    }

    if ($action === 'assign') {
        $volunteerId = filter_var($_POST['volunteer_id'] ?? null, FILTER_VALIDATE_INT);
        $reportId = filter_var($_POST['report_id'] ?? null, FILTER_VALIDATE_INT);
        if ($volunteerId === false || $volunteerId < 1 || $reportId === false || $reportId < 1) {
            $errors[] = 'Choose a valid approved volunteer and active incident.';
        }
        if ($reportTable === '') {
            $errors[] = 'No supported incident report table is available.';
        }

        if (!$errors) {
            try {
                $pdo->beginTransaction();
                $volunteerStmt = $pdo->prepare(
                    'SELECT id, status
                     FROM volunteer_applications
                     WHERE id = :id
                     FOR UPDATE'
                );
                $volunteerStmt->execute(['id' => $volunteerId]);
                $volunteer = $volunteerStmt->fetch();
                if (!$volunteer || $volunteer['status'] !== 'Approved') {
                    $errors[] = 'Only approved volunteers can be assigned.';
                }

                if ($volunteer && !$errors) {
                    $activeAssignment = $pdo->prepare(
                        "SELECT id
                         FROM volunteer_assignments
                         WHERE volunteer_id = :volunteer_id
                           AND status IN ('Assigned', 'In Progress')
                         LIMIT 1
                         FOR UPDATE"
                    );
                    $activeAssignment->execute(['volunteer_id' => $volunteerId]);
                    if ($activeAssignment->fetchColumn()) {
                        $errors[] = 'That volunteer already has an active assignment.';
                    }
                }

                if (!$errors) {
                    if ($reportTable === 'emergency_reports') {
                        $reportSql = "SELECT id, status
                                      FROM emergency_reports
                                      WHERE id = :id AND is_simulated = 0
                                      FOR UPDATE";
                    } else {
                        $reportSql = 'SELECT id, status FROM disaster_reports WHERE id = :id FOR UPDATE';
                    }
                    $reportStmt = $pdo->prepare($reportSql);
                    $reportStmt->execute(['id' => $reportId]);
                    $report = $reportStmt->fetch();
                    if (!$report || in_array($report['status'], ['Resolved', 'Rejected'], true)) {
                        $errors[] = 'Choose an existing active, live incident.';
                    } else {
                        $insert = $pdo->prepare(
                            "INSERT INTO volunteer_assignments (volunteer_id, report_id, assigned_by)
                             VALUES (:volunteer_id, :report_id, :assigned_by)"
                        );
                        $insert->execute([
                            'volunteer_id' => $volunteerId,
                            'report_id' => $reportId,
                            'assigned_by' => (int) $_SESSION['user_id'],
                        ]);
                        $assignmentId = (int) $pdo->lastInsertId();
                        $writeAudit('volunteer.assignment.created', $assignmentId, [
                            'volunteer_id' => $volunteerId,
                            'report_id' => $reportId,
                        ]);
                    }
                }

                if ($errors) {
                    $pdo->rollBack();
                } else {
                    $pdo->commit();
                    $_SESSION['volunteer_assignment_success'] = 'Approved volunteer assigned to the incident.';
                    header('Location: /rescuemind/volunteers/assign.php');
                    exit;
                }
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Volunteer assignment error: ' . $exception->getMessage());
                $errors[] = 'The volunteer could not be assigned.';
            }
        }
    } elseif ($action === 'complete' || $action === 'cancel') {
        $assignmentId = filter_var($_POST['assignment_id'] ?? null, FILTER_VALIDATE_INT);
        if ($assignmentId === false || $assignmentId < 1) {
            $errors[] = 'Choose a valid volunteer assignment.';
        }
        if (!$errors) {
            try {
                $pdo->beginTransaction();
                $assignmentStmt = $pdo->prepare(
                    'SELECT id, status FROM volunteer_assignments WHERE id = :id FOR UPDATE'
                );
                $assignmentStmt->execute(['id' => $assignmentId]);
                $assignment = $assignmentStmt->fetch();
                if (!$assignment || !in_array($assignment['status'], ['Assigned', 'In Progress'], true)) {
                    $errors[] = 'That assignment is no longer active.';
                } else {
                    $status = $action === 'complete' ? 'Completed' : 'Cancelled';
                    $update = $pdo->prepare(
                        'UPDATE volunteer_assignments SET status = :status WHERE id = :id'
                    );
                    $update->execute(['status' => $status, 'id' => $assignmentId]);
                    $writeAudit('volunteer.assignment.' . strtolower($status), (int) $assignmentId, [
                        'status' => $status,
                    ]);
                }

                if ($errors) {
                    $pdo->rollBack();
                } else {
                    $pdo->commit();
                    $_SESSION['volunteer_assignment_success'] = 'Volunteer assignment ' . strtolower($status) . '.';
                    header('Location: /rescuemind/volunteers/assign.php');
                    exit;
                }
            } catch (Throwable $exception) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Volunteer assignment update error: ' . $exception->getMessage());
                $errors[] = 'The volunteer assignment could not be updated.';
            }
        }
    } else {
        $errors[] = 'Choose a valid assignment action.';
    }
}

$reports = [];
$availableVolunteers = [];
$activeAssignments = [];
try {
    if ($reportTable === 'emergency_reports') {
        $reports = $pdo->query(
            "SELECT id, report_reference AS reference, disaster_type,
                    CONCAT_WS(', ', NULLIF(district, ''), NULLIF(municipality, ''), NULLIF(exact_location, '')) AS location
             FROM emergency_reports
             WHERE is_simulated = 0 AND status NOT IN ('Resolved', 'Rejected')
             ORDER BY created_at DESC
             LIMIT 100"
        )->fetchAll();
        $assignmentSql = "
            SELECT a.id, a.status, a.assigned_at, v.full_name, v.mobile_number, v.help_type,
                   r.report_reference AS report_reference, r.disaster_type,
                   CONCAT_WS(', ', NULLIF(r.district, ''), NULLIF(r.municipality, ''), NULLIF(r.exact_location, '')) AS location
            FROM volunteer_assignments a
            JOIN volunteer_applications v ON v.id = a.volunteer_id
            JOIN emergency_reports r ON r.id = a.report_id
            WHERE a.status IN ('Assigned', 'In Progress') AND r.is_simulated = 0
            ORDER BY a.assigned_at DESC";
    } elseif ($reportTable === 'disaster_reports') {
        $reports = $pdo->query(
            "SELECT id, report_code AS reference, disaster_type, location
             FROM disaster_reports
             WHERE status NOT IN ('Resolved', 'Rejected')
             ORDER BY created_at DESC
             LIMIT 100"
        )->fetchAll();
        $assignmentSql = "
            SELECT a.id, a.status, a.assigned_at, v.full_name, v.mobile_number, v.help_type,
                   r.report_code AS report_reference, r.disaster_type, r.location
            FROM volunteer_assignments a
            JOIN volunteer_applications v ON v.id = a.volunteer_id
            JOIN disaster_reports r ON r.id = a.report_id
            WHERE a.status IN ('Assigned', 'In Progress') AND r.status NOT IN ('Resolved', 'Rejected')
            ORDER BY a.assigned_at DESC";
    } else {
        throw new RuntimeException('No supported incident report table is available.');
    }
    $availableVolunteers = $pdo->query(
        "SELECT v.id, v.full_name, v.mobile_number, v.location, v.help_type, v.availability
         FROM volunteer_applications v
         WHERE v.status = 'Approved'
           AND NOT EXISTS (
               SELECT 1 FROM volunteer_assignments a
               WHERE a.volunteer_id = v.id AND a.status IN ('Assigned', 'In Progress')
           )
         ORDER BY v.created_at, v.full_name"
    )->fetchAll();
    $activeAssignments = $pdo->query($assignmentSql)->fetchAll();
} catch (Throwable $exception) {
    error_log('Volunteer assignment page load error: ' . $exception->getMessage());
    $pageError = 'Volunteer assignments could not be loaded.';
}

require_once __DIR__ . '/../includes/header.php';
?>
<main class="app-shell">
    <?php require __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="app-main">
        <div class="mb-4">
            <p class="section-kicker mb-1">Operations</p>
            <h1 class="h2 mb-1">Volunteer assignments</h1>
            <p class="text-secondary mb-0">Only administrator-approved volunteers without an active assignment can be assigned to live incidents.</p>
        </div>
        <?php if ($success !== ''): ?><div class="alert alert-success" role="status"><?= esc($success) ?></div><?php endif; ?>
        <?php foreach ($errors as $error): ?><div class="alert alert-danger" role="alert"><?= esc($error) ?></div><?php endforeach; ?>
        <?php if ($pageError !== ''): ?><div class="alert alert-danger"><?= esc($pageError) ?></div><?php endif; ?>

        <section class="dashboard-card mb-4">
            <h2 class="h5">Assign an approved volunteer</h2>
            <?php if (!$availableVolunteers || !$reports): ?>
                <p class="text-secondary mb-0"><?= !$availableVolunteers ? 'There are no approved, unassigned volunteers.' : 'There are no active live incidents to assign volunteers to.' ?></p>
            <?php else: ?>
                <form method="post" class="row g-3 align-items-end">
                    <?= csrfField() ?>
                    <input type="hidden" name="action" value="assign">
                    <div class="col-md-5">
                        <label class="form-label" for="volunteerId">Approved volunteer</label>
                        <select class="form-select" id="volunteerId" name="volunteer_id" required>
                            <option value="">Choose a volunteer</option>
                            <?php foreach ($availableVolunteers as $volunteer): ?>
                                <option value="<?= (int) $volunteer['id'] ?>"><?= esc((string) $volunteer['full_name'] . ' — ' . $volunteer['help_type'] . ' (' . $volunteer['location'] . ')') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label" for="reportId">Active incident</label>
                        <select class="form-select" id="reportId" name="report_id" required>
                            <option value="">Choose an incident</option>
                            <?php foreach ($reports as $report): ?>
                                <option value="<?= (int) $report['id'] ?>"><?= esc((string) $report['reference'] . ' — ' . $report['disaster_type'] . ' (' . $report['location'] . ')') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2"><button class="btn btn-success w-100" type="submit">Assign</button></div>
                </form>
            <?php endif; ?>
        </section>

        <section class="dashboard-card">
            <h2 class="h5">Active volunteer assignments</h2>
            <?php if (!$activeAssignments): ?>
                <p class="text-secondary mb-0">There are no active volunteer assignments.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead><tr><th>Volunteer</th><th>Contact</th><th>Incident</th><th>Help type</th><th>Assigned</th><th>Actions</th></tr></thead>
                        <tbody>
                            <?php foreach ($activeAssignments as $assignment): ?>
                                <tr>
                                    <td><?= esc((string) $assignment['full_name']) ?><div class="small text-secondary"><?= esc((string) $assignment['status']) ?></div></td>
                                    <td><a href="tel:<?= esc((string) $assignment['mobile_number']) ?>"><?= esc((string) $assignment['mobile_number']) ?></a></td>
                                    <td><?= esc((string) $assignment['report_reference']) ?><div class="small text-secondary"><?= esc((string) $assignment['disaster_type'] . ' — ' . $assignment['location']) ?></div></td>
                                    <td><?= esc((string) $assignment['help_type']) ?></td>
                                    <td><?= esc((string) $assignment['assigned_at']) ?></td>
                                    <td>
                                        <div class="d-flex flex-wrap gap-2">
                                            <form method="post">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="assignment_id" value="<?= (int) $assignment['id'] ?>">
                                                <input type="hidden" name="action" value="complete">
                                                <button class="btn btn-sm btn-success" type="submit">Complete</button>
                                            </form>
                                            <form method="post">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="assignment_id" value="<?= (int) $assignment['id'] ?>">
                                                <input type="hidden" name="action" value="cancel">
                                                <button class="btn btn-sm btn-outline-secondary" type="submit">Release</button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </div>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
