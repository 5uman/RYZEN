<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
requireRole(['Admin']);

$pageTitle = 'Manage Reports | RescueMind';
$errors = [];
$success = '';
$pageError = '';
$search = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$pdo = databaseConnection();
$reportTable = tableExists('emergency_reports') ? 'emergency_reports' : 'disaster_reports';
$validStatuses = $reportTable === 'emergency_reports'
    ? ['Submitted', 'Under verification', 'Verified', 'Responding', 'Resolved', 'Rejected']
    : ['Pending', 'Verified', 'In Progress', 'Resolved', 'Rejected'];
$validPriorities = $reportTable === 'emergency_reports'
    ? ['Unassessed', 'Low', 'Moderate', 'High', 'Critical']
    : ['Unassessed', 'Low', 'Medium', 'High', 'Critical'];

if (isset($_SESSION['admin_reports_success'])) {
    $success = (string) $_SESSION['admin_reports_success'];
    unset($_SESSION['admin_reports_success']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $reportId = filter_var($_POST['report_id'] ?? null, FILTER_VALIDATE_INT);
    $status = is_string($_POST['status'] ?? null) ? trim($_POST['status']) : '';
    $priority = is_string($_POST['priority'] ?? null) ? trim($_POST['priority']) : '';
    if (!verifyCsrfToken()) {
        $errors[] = 'Your session expired. Please refresh and try again.';
    } elseif (!$reportId || !in_array($status, $validStatuses, true) || !in_array($priority, $validPriorities, true)) {
        $errors[] = 'Choose a valid report status and priority.';
    } else {
        try {
            if ($reportTable === 'emergency_reports' && tableExists('emergency_reports')) {
                $table = 'emergency_reports';
                $columns = tableColumns($table);
                $priorityColumn = isset($columns['priority_level']) ? 'priority_level' : null;
            } elseif ($reportTable === 'disaster_reports' && tableExists('disaster_reports')) {
                $table = 'disaster_reports';
                $columns = tableColumns($table);
                $priorityColumn = isset($columns['confirmed_priority'])
                    ? 'confirmed_priority'
                    : (isset($columns['severity']) ? 'severity' : null);
            } else {
                throw new RuntimeException('No supported emergency reports table exists.');
            }

            if (!isset($columns['status']) || $priorityColumn === null) {
                throw new RuntimeException('The report table is missing status or priority fields.');
            }

            $pdo->beginTransaction();
            $updates = ['`status` = :status', "`{$priorityColumn}` = :priority"];
            $values = [
                'status' => $status,
                'priority' => $priority === 'Unassessed' && $priorityColumn === 'confirmed_priority'
                    ? null
                    : $priority,
                'id' => $reportId,
            ];
            if (isset($columns['verified_at']) && $status === 'Verified') {
                $updates[] = '`verified_at` = COALESCE(`verified_at`, CURRENT_TIMESTAMP)';
            }
            $stmt = $pdo->prepare('UPDATE `' . $table . '` SET ' . implode(', ', $updates) . ' WHERE id = :id');
            $stmt->execute($values);
            if ($stmt->rowCount() === 0) {
                $exists = $pdo->prepare("SELECT id FROM `{$table}` WHERE id = :id");
                $exists->execute(['id' => $reportId]);
                if (!$exists->fetchColumn()) {
                    $errors[] = 'That report no longer exists.';
                }
            }

            if (!$errors) {
                if (tableExists('audit_logs')) {
                    $audit = $pdo->prepare(
                        'INSERT INTO audit_logs (user_id, action, entity_type, entity_id, details, ip_address)
                         VALUES (:user_id, :action, :entity_type, :entity_id, :details, :ip_address)'
                    );
                    $audit->execute([
                        'user_id' => (int) $_SESSION['user_id'],
                        'action' => 'admin.report.updated',
                        'entity_type' => 'emergency_report',
                        'entity_id' => $reportId,
                        'details' => json_encode([
                            'status' => $status,
                            'priority' => $priority,
                        ], JSON_THROW_ON_ERROR),
                        'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
                    ]);
                }
                $pdo->commit();
                $_SESSION['admin_reports_success'] = 'Report status and priority saved.';
                header('Location: /rescuemind/admin/reports.php');
                exit;
            } else {
                $pdo->rollBack();
            }
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Admin report update error: ' . $exception->getMessage());
            $errors[] = 'Report changes could not be saved.';
        }
    }
}

try {
    if ($reportTable === 'emergency_reports' && tableExists('emergency_reports')) {
        $table = 'emergency_reports';
        $columns = tableColumns($table);
        $referenceColumn = 'report_reference';
        $reporterColumn = 'submitted_by';
        $locationParts = array_values(array_filter(
            ['district', 'municipality', 'exact_location'],
            static fn(string $column): bool => isset($columns[$column])
        ));
        $locationExpression = $locationParts
            ? 'CONCAT_WS(\', \', ' . implode(', ', array_map(
                static fn(string $column): string => "NULLIF(r.`{$column}`, '')",
                $locationParts
            )) . ')'
            : "''";
        $priorityColumn = 'priority_level';
    } elseif ($reportTable === 'disaster_reports' && tableExists('disaster_reports')) {
        $table = 'disaster_reports';
        $columns = tableColumns($table);
        $referenceColumn = 'report_code';
        $reporterColumn = 'user_id';
        $locationExpression = isset($columns['location']) ? 'r.`location`' : "''";
        $priorityColumn = isset($columns['confirmed_priority'])
            ? 'confirmed_priority'
            : (isset($columns['severity']) ? 'severity' : 'NULL');
    } else {
        throw new RuntimeException('No supported emergency reports table exists.');
    }

    if (!isset($columns[$referenceColumn], $columns['disaster_type'], $columns['status'], $columns['created_at'])) {
        throw new RuntimeException('The report table is missing required display fields.');
    }
    $descriptionExpression = isset($columns['description']) ? 'r.`description`' : "''";
    $simulationExpression = isset($columns['is_simulated']) ? 'r.`is_simulated`' : '0';
    $scoreExpression = isset($columns['priority_score']) ? 'r.`priority_score`' : 'NULL';
    $priorityExplanationExpression = isset($columns['priority_explanation']) ? 'r.`priority_explanation`' : "''";
    $priorityExpression = $priorityColumn === 'NULL' || !isset($columns[$priorityColumn])
        ? "'Unassessed'"
        : "r.`{$priorityColumn}`";
    $reporterJoin = isset($columns[$reporterColumn])
        ? "LEFT JOIN users u ON u.id = r.`{$reporterColumn}`"
        : '';
    $reporterExpression = $reporterJoin !== '' ? "COALESCE(u.full_name, 'Unknown')" : "'Unknown'";
    $sql = "SELECT r.id, r.`{$referenceColumn}` AS reference, r.disaster_type, {$locationExpression} AS location,
                   {$descriptionExpression} AS description,
                   r.status, {$priorityExpression} AS priority, {$simulationExpression} AS is_simulated,
                   {$scoreExpression} AS priority_score,
                   {$priorityExplanationExpression} AS priority_explanation,
                   r.created_at, {$reporterExpression} AS reporter
            FROM `{$table}` r {$reporterJoin}";
    $values = [];
    if ($search !== '') {
        $sql .= " WHERE r.`{$referenceColumn}` LIKE :reference_search
                  OR r.disaster_type LIKE :type_search
                  OR {$locationExpression} LIKE :location_search";
        $pattern = '%' . $search . '%';
        $values = [
            'reference_search' => $pattern,
            'type_search' => $pattern,
            'location_search' => $pattern,
        ];
    }
    $sql .= ' ORDER BY r.created_at DESC, r.id DESC';
    $stmt = $pdo->prepare($sql);
    $stmt->execute($values);
    $reports = $stmt->fetchAll();
} catch (Throwable $exception) {
    error_log('Admin report list error: ' . $exception->getMessage());
    $reports = [];
    $pageError = 'Reports could not be loaded.';
}

require_once __DIR__ . '/../includes/header.php';
?>
<main class="app-shell">
    <?php require __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="app-main">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-4">
            <div>
                <p class="section-kicker mb-1">Administration</p>
                <h1 class="h2 mb-1">Manage reports</h1>
                <p class="text-secondary mb-0">Review incidents and update their response status and priority.</p>
            </div>
            <form method="get" class="d-flex gap-2" role="search">
                <input class="form-control" type="search" name="q" value="<?= esc($search) ?>" placeholder="Search reports" aria-label="Search reports">
                <button class="btn btn-outline-success" type="submit">Search</button>
            </form>
        </div>
        <?php if ($success !== ''): ?><div class="alert alert-success"><?= esc($success) ?></div><?php endif; ?>
        <?php foreach ($errors as $error): ?><div class="alert alert-danger"><?= esc($error) ?></div><?php endforeach; ?>
        <?php if ($pageError !== ''): ?>
            <div class="alert alert-danger"><?= esc($pageError) ?></div>
        <?php elseif (!$reports): ?>
            <div class="dashboard-card"><p class="mb-0 text-secondary">No reports found.</p></div>
        <?php else: ?>
            <div class="dashboard-card table-responsive">
                <table class="table align-middle mb-0">
                    <thead><tr><th>Reference</th><th>Incident</th><th>Location and details</th><th>Reported by</th><th>Status</th><th>Priority</th><th>Save</th><th>Plan</th></tr></thead>
                    <tbody>
                        <?php foreach ($reports as $report): ?>
                            <tr>
                                <td>
                                    <form method="post" id="report-form-<?= (int) $report['id'] ?>">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="report_id" value="<?= (int) $report['id'] ?>">
                                    </form>
                                    <span class="fw-semibold"><?= esc((string) $report['reference']) ?></span>
                                    <?php if ((int) $report['is_simulated'] === 1): ?><div><span class="badge text-bg-warning">Demo</span></div><?php endif; ?>
                                    <div class="small text-secondary"><?= esc((string) $report['created_at']) ?></div>
                                </td>
                                <td><?= esc((string) $report['disaster_type']) ?></td>
                                <td class="text-wrap" style="min-width: 220px; max-width: 360px;">
                                    <?= esc((string) ($report['location'] ?? '')) ?>
                                    <?php if (!empty($report['description'])): ?><div class="small text-secondary mt-1"><?= esc((string) $report['description']) ?></div><?php endif; ?>
                                </td>
                                <td><?= esc((string) $report['reporter']) ?></td>
                                <td>
                                    <label class="visually-hidden" for="status-<?= (int) $report['id'] ?>">Status for <?= esc((string) $report['reference']) ?></label>
                                    <select class="form-select form-select-sm" id="status-<?= (int) $report['id'] ?>" name="status" form="report-form-<?= (int) $report['id'] ?>">
                                        <?php foreach (in_array($report['status'], $validStatuses, true) ? $validStatuses : array_merge([$report['status']], $validStatuses) as $statusOption): ?>
                                            <option value="<?= esc($statusOption) ?>" <?= $report['status'] === $statusOption ? 'selected' : '' ?>><?= esc($statusOption) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td>
                                    <label class="visually-hidden" for="priority-<?= (int) $report['id'] ?>">Priority for <?= esc((string) $report['reference']) ?></label>
                                    <select class="form-select form-select-sm" id="priority-<?= (int) $report['id'] ?>" name="priority" form="report-form-<?= (int) $report['id'] ?>">
                                        <?php foreach (in_array($report['priority'], $validPriorities, true) ? $validPriorities : array_merge([$report['priority']], $validPriorities) as $priorityOption): ?>
                                            <option value="<?= esc($priorityOption) ?>" <?= (string) $report['priority'] === $priorityOption ? 'selected' : '' ?>><?= esc($priorityOption) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <?php if ($report['priority_score'] !== null): ?><div class="small text-secondary mt-1"><?= (int) $report['priority_score'] ?>/100 automated estimate</div><?php endif; ?>
                                    <?php if (!empty($report['priority_explanation'])): ?><div class="small text-secondary mt-1"><?= esc((string) $report['priority_explanation']) ?></div><?php endif; ?>
                                </td>
                                <td><button class="btn btn-sm btn-success" type="submit" form="report-form-<?= (int) $report['id'] ?>">Save</button></td>
                                <td><a class="btn btn-sm btn-outline-secondary" href="<?= $baseUrl ?>/ai/response-plan.php?report_id=<?= (int) $report['id'] ?>">Generate plan</a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
