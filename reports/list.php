<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
requireRole(['Citizen', 'Coordinator']);

$role = (string) $_SESSION['user']['role'];
$isCitizen = $role === 'Citizen';
$pageTitle = $isCitizen ? 'My Reports | RescueMind' : 'Emergency Reports | RescueMind';
$reports = [];
$error = '';

try {
    $pdo = databaseConnection();
    if (tableExists('disaster_reports')) {
        $table = 'disaster_reports';
        $columns = tableColumns($table);
        $reporterColumn = 'user_id';
        $referenceColumn = 'report_code';
        $locationExpression = isset($columns['location'])
            ? '`location`'
            : "''";
        $priorityColumns = array_values(array_filter(
            ['confirmed_priority', 'severity'],
            static fn(string $column): bool => isset($columns[$column])
        ));
    } elseif (tableExists('emergency_reports')) {
        $table = 'emergency_reports';
        $columns = tableColumns($table);
        $reporterColumn = 'submitted_by';
        $referenceColumn = 'report_reference';
        $locationParts = array_values(array_filter(
            ['district', 'municipality', 'exact_location'],
            static fn(string $column): bool => isset($columns[$column])
        ));
        $locationExpression = $locationParts
            ? 'CONCAT_WS(\', \', ' . implode(', ', array_map(
                static fn(string $column): string => "NULLIF(`{$column}`, '')",
                $locationParts
            )) . ')'
            : "''";
        $priorityColumns = array_values(array_filter(
            ['priority_level', 'priority_score'],
            static fn(string $column): bool => isset($columns[$column])
        ));
    } else {
        throw new RuntimeException('No supported emergency reports table exists.');
    }

    foreach ([$referenceColumn, 'disaster_type', 'status', 'created_at'] as $requiredColumn) {
        if (!isset($columns[$requiredColumn])) {
            throw new RuntimeException("Required report column is missing: {$requiredColumn}");
        }
    }
    if ($isCitizen && !isset($columns[$reporterColumn])) {
        throw new RuntimeException('The report table does not identify its submitter.');
    }

    $priorityExpressions = array_map(
        static fn(string $column): string => "`{$column}`",
        $priorityColumns
    );
    $priorityExpression = count($priorityExpressions) > 1
        ? 'COALESCE(' . implode(', ', $priorityExpressions) . ')'
        : ($priorityExpressions[0] ?? 'NULL');
    $simulationExpression = isset($columns['is_simulated']) ? '`is_simulated`' : '0';
    $scoreExpression = isset($columns['priority_score']) ? '`priority_score`' : 'NULL';
    $where = $isCitizen ? "WHERE `{$reporterColumn}` = :user_id" : '';
    $sql = "SELECT `id` AS id, `{$referenceColumn}` AS reference, {$simulationExpression} AS is_simulated,
                   `disaster_type` AS disaster_type,
                   {$locationExpression} AS location,
                   `status` AS status,
                   {$priorityExpression} AS priority,
                   {$scoreExpression} AS priority_score,
                   `created_at` AS created_at
            FROM `{$table}`
            {$where}
            ORDER BY `created_at` DESC";
    $stmt = $pdo->prepare($sql);
    if ($isCitizen) {
        $stmt->execute(['user_id' => (int) $_SESSION['user_id']]);
    } else {
        $stmt->execute();
    }
    $reports = $stmt->fetchAll();
} catch (Throwable $exception) {
    error_log('Emergency report list error: ' . $exception->getMessage());
    $error = 'Reports could not be loaded. Please try again.';
}

require_once __DIR__ . '/../includes/header.php';
?>
<main class="app-shell">
    <?php require __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="app-main">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-4">
            <div>
                <p class="section-kicker mb-1"><?= $isCitizen ? 'Your submissions' : 'Response workspace' ?></p>
                <h1 class="h2 mb-1"><?= $isCitizen ? 'My reports' : 'Emergency reports' ?></h1>
                <p class="text-secondary mb-0"><?= $isCitizen ? 'Track the status of emergencies you have reported.' : 'Review submitted emergency reports.' ?></p>
            </div>
            <?php if ($isCitizen): ?>
                <a class="btn btn-success" href="<?= $baseUrl ?>/reports/create.php"><i class="bi bi-plus-circle me-2"></i>Report Emergency</a>
            <?php endif; ?>
        </div>

        <?php if ($error !== ''): ?>
            <div class="alert alert-danger"><?= esc($error) ?></div>
        <?php elseif (!$reports): ?>
            <div class="dashboard-card">
                <h2 class="h5">No reports yet</h2>
                <p class="text-secondary mb-0"><?= $isCitizen ? 'Your emergency reports will appear here after you submit one.' : 'Submitted emergency reports will appear here.' ?></p>
            </div>
        <?php else: ?>
            <div class="dashboard-card table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr>
                            <th scope="col">Tracking ID</th>
                            <th scope="col">Incident</th>
                            <th scope="col">Location</th>
                            <th scope="col">Priority</th>
                            <th scope="col">Status</th>
                            <th scope="col">Submitted</th>
                            <?php if (!$isCitizen): ?><th scope="col">Plan</th><?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($reports as $report):
                            $status = (string) $report['status'];
                            $statusClass = match ($status) {
                                'Resolved' => 'success',
                                'Rejected' => 'secondary',
                                'In Progress', 'Responding' => 'primary',
                                'Pending', 'Submitted', 'Under verification' => 'warning',
                                'Verified' => 'info',
                                default => 'secondary',
                            };
                        ?>
                            <tr>
                                <td class="fw-semibold"><?= esc((string) $report['reference']) ?><?php if ((int) $report['is_simulated'] === 1): ?><div><span class="badge text-bg-warning">Demo</span></div><?php endif; ?></td>
                                <td><?= esc((string) $report['disaster_type']) ?></td>
                                <td><?= esc((string) ($report['location'] ?? '')) ?></td>
                                <td>
                                    <?= esc((string) ($report['priority'] ?? 'Unassessed')) ?>
                                    <?php if ($report['priority_score'] !== null): ?><div class="small text-secondary"><?= (int) $report['priority_score'] ?>/100 estimate</div><?php endif; ?>
                                </td>
                                <td><span class="badge text-bg-<?= esc($statusClass) ?>"><?= esc($status) ?></span></td>
                                <td><?= esc((string) $report['created_at']) ?></td>
                                <?php if (!$isCitizen): ?>
                                    <td><a class="btn btn-sm btn-outline-success" href="<?= $baseUrl ?>/ai/response-plan.php?report_id=<?= (int) $report['id'] ?>">Generate plan</a></td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
