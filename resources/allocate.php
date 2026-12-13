<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/incident_priority.php';
requireRole(['Coordinator', 'Admin']);

$pageTitle = 'Smart Resource Allocation | RescueMind';
$errors = [];
$success = '';
$pageError = '';
$pdo = databaseConnection();
$getNeedField = static function (string $categoryName): ?string {
    $name = strtolower($categoryName);
    if (str_contains($name, 'food')) {
        return 'food_requirements';
    }
    if (str_contains($name, 'water')) {
        return 'water_requirements';
    }
    if (str_contains($name, 'medical') || str_contains($name, 'first aid')) {
        return 'medical_requirements';
    }
    if (str_contains($name, 'shelter') || str_contains($name, 'blanket') || str_contains($name, 'tent')) {
        return 'shelter_requirements';
    }
    return null;
};

if (isset($_SESSION['allocation_success'])) {
    $success = (string) $_SESSION['allocation_success'];
    unset($_SESSION['allocation_success']);
}

$requestedReportId = filter_var($_POST['report_id'] ?? $_GET['report_id'] ?? null, FILTER_VALIDATE_INT);
$reportId = $requestedReportId !== false && $requestedReportId !== null ? (int) $requestedReportId : 0;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $inventoryId = filter_var($_POST['inventory_id'] ?? null, FILTER_VALIDATE_INT);
    $quantity = is_string($_POST['quantity'] ?? null) ? trim($_POST['quantity']) : '';
    if (!verifyCsrfToken()) {
        $errors[] = 'Your session expired. Please refresh and try again.';
    }
    if ($reportId < 1 || $inventoryId === false || !$inventoryId) {
        $errors[] = 'Choose a valid incident and inventory record.';
    }
    if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/', $quantity) || (float) $quantity <= 0) {
        $errors[] = 'Allocation quantity must be a positive number with up to two decimal places.';
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();
            $reportStmt = $pdo->prepare(
                "                SELECT id, status, is_simulated, priority_level, priority_score, road_accessibility,
                        food_requirements, water_requirements, medical_requirements, shelter_requirements
                 FROM emergency_reports
                 WHERE id = :id
                 FOR UPDATE"
            );
            $reportStmt->execute(['id' => $reportId]);
            $report = $reportStmt->fetch();
            $inventoryStmt = $pdo->prepare(
                'SELECT i.id, i.warehouse_id, i.category_id, i.quantity, i.reserved_quantity,
                        w.is_simulated AS warehouse_simulated,
                        c.name AS category_name
                 FROM inventory i
                 JOIN resource_categories c ON c.id = i.category_id
                 JOIN warehouses w ON w.id = i.warehouse_id
                 WHERE i.id = :id
                 FOR UPDATE'
            );
            $inventoryStmt->execute(['id' => $inventoryId]);
            $stock = $inventoryStmt->fetch();

            if (!$report) {
                $errors[] = 'That incident no longer exists.';
            } elseif (in_array($report['status'], ['Resolved', 'Rejected'], true)) {
                $errors[] = 'That incident is no longer available for allocation.';
            } elseif (!$stock) {
                $errors[] = 'That inventory record no longer exists.';
            } elseif ((int) $report['is_simulated'] !== (int) $stock['warehouse_simulated']) {
                $errors[] = 'Live incidents can only use live inventory; demo incidents can only use demo inventory.';
            }
            if ($report && $stock && !$errors) {
                $needField = $getNeedField((string) $stock['category_name']);
                if ($needField === null) {
                    $errors[] = 'This resource category is not mapped to an emergency need.';
                } else {
                    $allocationStmt = $pdo->prepare(
                        "SELECT COALESCE(SUM(quantity), 0)
                         FROM resource_allocations
                         WHERE report_id = :report_id AND category_id = :category_id
                           AND status NOT IN ('Rejected', 'Cancelled')"
                    );
                    $allocationStmt->execute([
                        'report_id' => $reportId,
                        'category_id' => $stock['category_id'],
                    ]);
                    $alreadyAllocated = (float) $allocationStmt->fetchColumn();
                    $remainingNeed = max(0, (float) $report[$needField] - $alreadyAllocated);
                    $availableStock = max(0, (float) $stock['quantity'] - (float) $stock['reserved_quantity']);
                    $requestedQuantity = (float) $quantity;

                    if ($remainingNeed <= 0) {
                        $errors[] = 'The reported need for this category is already fully allocated.';
                    } elseif ($requestedQuantity > $remainingNeed + 0.000001) {
                        $errors[] = 'Allocation cannot exceed the remaining reported need.';
                    } elseif ($requestedQuantity > $availableStock + 0.000001) {
                        $errors[] = 'Allocation cannot exceed available, unreserved stock.';
                    } else {
                        $updateStock = $pdo->prepare(
                            'UPDATE inventory
                             SET reserved_quantity = reserved_quantity + :increment
                             WHERE id = :id AND reserved_quantity + :cap <= quantity'
                        );
                        $updateStock->execute([
                            'increment' => number_format($requestedQuantity, 2, '.', ''),
                            'cap' => number_format($requestedQuantity, 2, '.', ''),
                            'id' => $stock['id'],
                        ]);
                        if ($updateStock->rowCount() !== 1) {
                            $errors[] = 'Stock changed while allocating. Refresh and try again.';
                        } else {
                            $estimate = calculateIncidentPriority($report);
                            $allocation = $pdo->prepare(
                                "INSERT INTO resource_allocations
                                 (report_id, warehouse_id, category_id, quantity, status, explanation, approved_by, approved_at)
                                 VALUES (:report_id, :warehouse_id, :category_id, :quantity, 'Approved', :explanation, :approved_by, CURRENT_TIMESTAMP)"
                            );
                            $allocation->execute([
                                'report_id' => $reportId,
                                'warehouse_id' => $stock['warehouse_id'],
                                'category_id' => $stock['category_id'],
                                'quantity' => number_format($requestedQuantity, 2, '.', ''),
                                'explanation' => json_encode([
                                    'method' => 'Need and available stock cap',
                                    'need_field' => $needField,
                                    'remaining_need' => $remainingNeed,
                                    'available_stock' => $availableStock,
                                    'priority_estimate' => $estimate['level'],
                                ], JSON_THROW_ON_ERROR),
                                'approved_by' => (int) $_SESSION['user_id'],
                            ]);
                            $allocationId = (int) $pdo->lastInsertId();
                            if (tableExists('audit_logs')) {
                                $audit = $pdo->prepare(
                                    'INSERT INTO audit_logs (user_id, action, entity_type, entity_id, details, ip_address)
                                     VALUES (:user_id, :action, :entity_type, :entity_id, :details, :ip_address)'
                                );
                                $audit->execute([
                                    'user_id' => (int) $_SESSION['user_id'],
                                    'action' => 'resource.allocation.approved',
                                    'entity_type' => 'resource_allocation',
                                    'entity_id' => $allocationId,
                                    'details' => json_encode([
                                        'report_id' => $reportId,
                                        'inventory_id' => $inventoryId,
                                        'quantity' => number_format($requestedQuantity, 2, '.', ''),
                                    ], JSON_THROW_ON_ERROR),
                                    'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
                                ]);
                            }
                        }
                    }
                }
            }

            if ($errors) {
                $pdo->rollBack();
            } else {
                $pdo->commit();
                $_SESSION['allocation_success'] = 'Resource reserved for the selected emergency.';
                header('Location: /rescuemind/resources/allocate.php?report_id=' . $reportId);
                exit;
            }
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Resource allocation error: ' . $exception->getMessage());
            $errors[] = 'Resource allocation could not be completed.';
        }
    }
}

try {
    $reports = $pdo->query(
        "SELECT id, report_reference, disaster_type, district, status, priority_level, priority_score,
        road_accessibility, latitude, longitude, affected_people, injured_people, missing_people, evacuation_needed,
        vulnerable_households, food_requirements, water_requirements, medical_requirements, shelter_requirements,
        is_simulated
         FROM emergency_reports
         WHERE status NOT IN ('Resolved', 'Rejected')
         ORDER BY created_at DESC"
    )->fetchAll();
    $selectedReport = null;
    foreach ($reports as $candidate) {
        if ((int) $candidate['id'] === $reportId) {
            $selectedReport = $candidate;
            break;
        }
    }
    $stockRows = $pdo->query(
        'SELECT i.id, i.warehouse_id, i.category_id, i.quantity, i.reserved_quantity,
                w.name AS warehouse_name, w.district AS warehouse_district, w.latitude, w.longitude, w.is_simulated AS warehouse_simulated,
                c.name AS category_name, c.unit
         FROM inventory i
         JOIN warehouses w ON w.id = i.warehouse_id
         JOIN resource_categories c ON c.id = i.category_id
         ORDER BY c.name, w.name'
    )->fetchAll();
    $allocations = [];
    if ($selectedReport) {
        $allocationList = $pdo->prepare(
            'SELECT a.quantity, a.status, a.created_at, c.name AS category_name, c.unit,
                    w.name AS warehouse_name
             FROM resource_allocations a
             JOIN resource_categories c ON c.id = a.category_id
             JOIN warehouses w ON w.id = a.warehouse_id
             WHERE a.report_id = :report_id
             ORDER BY a.created_at DESC'
        );
        $allocationList->execute(['report_id' => $reportId]);
        $allocations = $allocationList->fetchAll();
    }
} catch (Throwable $exception) {
    error_log('Resource allocation page load error: ' . $exception->getMessage());
    $reports = [];
    $stockRows = [];
    $allocations = [];
    $selectedReport = null;
    $pageError = 'Allocation information could not be loaded.';
}

$distanceToIncident = static function (array $stock) use ($selectedReport): float {
    if (
        !$selectedReport
        || $selectedReport['latitude'] === null
        || $selectedReport['longitude'] === null
        || $stock['latitude'] === null
        || $stock['longitude'] === null
    ) {
        return PHP_FLOAT_MAX;
    }

    $toRadians = M_PI / 180;
    $latitudeDelta = ((float) $stock['latitude'] - (float) $selectedReport['latitude']) * $toRadians;
    $longitudeDelta = ((float) $stock['longitude'] - (float) $selectedReport['longitude']) * $toRadians;
    $originLatitude = (float) $selectedReport['latitude'] * $toRadians;
    $destinationLatitude = (float) $stock['latitude'] * $toRadians;
    $a = sin($latitudeDelta / 2) ** 2
        + cos($originLatitude) * cos($destinationLatitude) * sin($longitudeDelta / 2) ** 2;
    return 6371000 * 2 * asin(min(1, sqrt($a)));
};
usort($stockRows, static function (array $left, array $right) use ($distanceToIncident): int {
    $categoryOrder = (int) $left['category_id'] <=> (int) $right['category_id'];
    if ($categoryOrder !== 0) {
        return $categoryOrder;
    }
    $distanceOrder = $distanceToIncident($left) <=> $distanceToIncident($right);
    if ($distanceOrder !== 0) {
        return $distanceOrder;
    }
    $leftAvailable = (float) $left['quantity'] - (float) $left['reserved_quantity'];
    $rightAvailable = (float) $right['quantity'] - (float) $right['reserved_quantity'];
    return $rightAvailable <=> $leftAvailable;
});

$needByCategory = [];
$allocatedByCategory = [];
$recommendedByInventory = [];
if ($selectedReport) {
    foreach ($stockRows as $stock) {
        $field = $getNeedField((string) $stock['category_name']);
        if ($field !== null) {
            $needByCategory[(int) $stock['category_id']] = (float) $selectedReport[$field];
        }
    }
    foreach ($allocations as $allocation) {
        if (!in_array($allocation['status'], ['Rejected', 'Cancelled'], true)) {
            $categoryId = null;
            foreach ($stockRows as $stock) {
                if ($stock['category_name'] === $allocation['category_name']) {
                    $categoryId = (int) $stock['category_id'];
                    break;
                }
            }
            if ($categoryId !== null) {
                $allocatedByCategory[$categoryId] = ($allocatedByCategory[$categoryId] ?? 0) + (float) $allocation['quantity'];
            }
        }
    }
    $remainingByCategory = [];
    foreach ($needByCategory as $categoryId => $need) {
        $remainingByCategory[$categoryId] = max(0, $need - ($allocatedByCategory[$categoryId] ?? 0));
    }
    foreach ($stockRows as $stock) {
        $categoryId = (int) $stock['category_id'];
        $available = max(0, (float) $stock['quantity'] - (float) $stock['reserved_quantity']);
        $sameMode = $selectedReport
            && (int) $selectedReport['is_simulated'] === (int) $stock['warehouse_simulated'];
        $recommended = $sameMode ? min($remainingByCategory[$categoryId] ?? 0, $available) : 0;
        $recommendedByInventory[(int) $stock['id']] = $recommended;
        $remainingByCategory[$categoryId] = max(0, ($remainingByCategory[$categoryId] ?? 0) - $recommended);
    }
}

require_once __DIR__ . '/../includes/header.php';
?>
<main class="app-shell">
    <?php require __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="app-main">
        <div class="mb-4">
            <p class="section-kicker mb-1">Operations</p>
            <h1 class="h2 mb-1">Smart Resource Allocation</h1>
            <p class="text-secondary mb-0">Recommendations prioritize warehouses by straight-line proximity, then cap allocations by remaining need and unreserved inventory.</p>
        </div>
        <?php if ($success !== ''): ?><div class="alert alert-success"><?= esc($success) ?></div><?php endif; ?>
        <?php foreach ($errors as $error): ?><div class="alert alert-danger"><?= esc($error) ?></div><?php endforeach; ?>
        <?php if (!empty($pageError)): ?><div class="alert alert-danger"><?= esc($pageError) ?></div><?php endif; ?>

        <div class="dashboard-card mb-4">
            <label class="form-label" for="reportSelector">Active emergency</label>
            <select class="form-select" id="reportSelector" onchange="if (this.value) window.location.href='?report_id='+encodeURIComponent(this.value)">
                <option value="">Select an incident</option>
                <?php foreach ($reports as $report): ?>
                    <option value="<?= (int) $report['id'] ?>" <?= (int) $report['id'] === $reportId ? 'selected' : '' ?>><?= (int) $report['is_simulated'] === 1 ? '[DEMO] ' : '' ?><?= esc((string) $report['report_reference']) ?> — <?= esc((string) $report['disaster_type']) ?>, <?= esc((string) $report['district']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <?php if (!$selectedReport): ?>
            <div class="dashboard-card"><p class="mb-0 text-secondary">Choose an active report to see recommended food, water, medical, and shelter allocations.</p></div>
        <?php else:
            $priority = calculateIncidentPriority($selectedReport);
        ?>
            <div class="dashboard-card mb-4">
                <h2 class="h5"><?= esc((string) $selectedReport['report_reference']) ?> — <?= esc((string) $selectedReport['disaster_type']) ?></h2>
                <p class="text-secondary mb-0"><?= (int) $selectedReport['is_simulated'] === 1 ? 'DEMO · ' : '' ?><?= esc((string) $selectedReport['district']) ?> · Estimated urgency: <?= esc($priority['level']) ?> (<?= (int) $priority['score'] ?>/100) · Road: <?= esc((string) $selectedReport['road_accessibility']) ?></p>
            </div>
            <?php if ((int) $selectedReport['is_simulated'] === 1): ?>
                <div class="alert alert-warning">Simulation only: allocations reserve demo inventory and do not dispatch real supplies.</div>
            <?php elseif (!array_filter($stockRows, static fn(array $stock): bool => (int) $stock['warehouse_simulated'] === 0)): ?>
                <div class="alert alert-warning">No live warehouse inventory is configured. Demo inventory is shown for reference but cannot be allocated to this live incident.</div>
            <?php endif; ?>

            <section class="dashboard-card mb-4">
                <h2 class="h5">Recommended stock by warehouse</h2>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead><tr><th>Resource</th><th>Warehouse</th><th>Need</th><th>Allocated</th><th>Available stock</th><th>Recommended</th><th></th></tr></thead>
                        <tbody>
                            <?php foreach ($stockRows as $stock):
                                $categoryId = (int) $stock['category_id'];
                                $needField = $getNeedField((string) $stock['category_name']);
                                if ($needField === null) {
                                    continue;
                                }
                                $need = $needByCategory[$categoryId] ?? 0;
                                $allocated = $allocatedByCategory[$categoryId] ?? 0;
                                $available = max(0, (float) $stock['quantity'] - (float) $stock['reserved_quantity']);
                                $recommended = $recommendedByInventory[(int) $stock['id']] ?? 0;
                                $remaining = max(0, $need - $allocated);
                            ?>
                                <tr>
                                    <td><?= esc((string) $stock['category_name']) ?><div class="small text-secondary"><?= esc((string) $stock['unit']) ?></div></td>
                                    <td><?= esc((string) $stock['warehouse_name']) ?><?php if ((int) $stock['warehouse_simulated'] === 1): ?> <span class="badge text-bg-warning">Demo</span><?php endif; ?><div class="small text-secondary"><?= esc((string) $stock['warehouse_district']) ?></div></td>
                                    <td><?= number_format($need, 2) ?></td>
                                    <td><?= number_format($allocated, 2) ?></td>
                                    <td><?= number_format($available, 2) ?></td>
                                    <td><?= number_format($recommended, 2) ?></td>
                                    <td>
                                        <?php if ($recommended > 0): ?>
                                            <form method="post" class="d-flex gap-2">
                                                <?= csrfField() ?>
                                                <input type="hidden" name="report_id" value="<?= (int) $reportId ?>">
                                                <input type="hidden" name="inventory_id" value="<?= (int) $stock['id'] ?>">
                                                <label class="visually-hidden" for="qty-<?= (int) $stock['id'] ?>">Allocation quantity</label>
                                                <input class="form-control form-control-sm" style="width: 110px;" type="number" id="qty-<?= (int) $stock['id'] ?>" name="quantity" min="0.01" max="<?= esc(number_format($recommended, 2, '.', '')) ?>" step="0.01" value="<?= esc(number_format($recommended, 2, '.', '')) ?>" required>
                                                <button class="btn btn-sm btn-success text-nowrap" type="submit">Reserve</button>
                                            </form>
                                        <?php elseif ($selectedReport && (int) $selectedReport['is_simulated'] !== (int) $stock['warehouse_simulated']): ?>
                                            <span class="small text-secondary">Different data mode</span>
                                        <?php else: ?>
                                            <span class="small text-secondary"><?= $remaining <= 0 ? 'Need met' : 'No available stock' ?></span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="dashboard-card">
                <h2 class="h5">Allocation history</h2>
                <?php if (!$allocations): ?>
                    <p class="text-secondary mb-0">No supplies have been allocated to this incident yet.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead><tr><th>Resource</th><th>Warehouse</th><th>Quantity</th><th>Status</th><th>Reserved on</th></tr></thead>
                            <tbody>
                                <?php foreach ($allocations as $allocation): ?>
                                    <tr>
                                        <td><?= esc((string) $allocation['category_name']) ?></td>
                                        <td><?= esc((string) $allocation['warehouse_name']) ?></td>
                                        <td><?= number_format((float) $allocation['quantity'], 2) ?> <?= esc((string) $allocation['unit']) ?></td>
                                        <td><?= esc((string) $allocation['status']) ?></td>
                                        <td><?= esc((string) $allocation['created_at']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
        <?php endif; ?>
    </div>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
