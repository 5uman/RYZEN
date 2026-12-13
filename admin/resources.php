<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
requireRole(['Admin']);

$pageTitle = 'Manage Resources | RescueMind';
$errors = [];
$success = '';
$pageError = '';
$item = [
    'id' => 0,
    'warehouse_id' => '',
    'category_id' => '',
    'quantity' => '0.00',
    'reserved_quantity' => '0.00',
    'expiry_date' => '',
];
$pdo = databaseConnection();

if (isset($_SESSION['admin_resources_success'])) {
    $success = (string) $_SESSION['admin_resources_success'];
    unset($_SESSION['admin_resources_success']);
}

$editId = filter_var($_GET['edit'] ?? null, FILTER_VALIDATE_INT);
if ($editId) {
    try {
        $edit = $pdo->prepare('SELECT * FROM inventory WHERE id = :id LIMIT 1');
        $edit->execute(['id' => $editId]);
        $loadedItem = $edit->fetch();
        if ($loadedItem) {
            $item = array_merge($item, $loadedItem);
        } else {
            $errors[] = 'That inventory record could not be found.';
        }
    } catch (Throwable $exception) {
        error_log('Admin inventory edit load error: ' . $exception->getMessage());
        $errors[] = 'Inventory information could not be loaded.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedId = filter_var($_POST['inventory_id'] ?? 0, FILTER_VALIDATE_INT);
    $warehouseId = filter_var($_POST['warehouse_id'] ?? null, FILTER_VALIDATE_INT);
    $categoryId = filter_var($_POST['category_id'] ?? null, FILTER_VALIDATE_INT);
    $quantity = is_string($_POST['quantity'] ?? null) ? trim($_POST['quantity']) : '';
    $expiryDate = is_string($_POST['expiry_date'] ?? null) ? trim($_POST['expiry_date']) : '';
    $item = [
        'id' => (int) ($postedId ?: 0),
        'warehouse_id' => (string) ($warehouseId ?: ''),
        'category_id' => (string) ($categoryId ?: ''),
        'quantity' => $quantity,
        'reserved_quantity' => '0.00',
        'expiry_date' => $expiryDate,
    ];

    if (!verifyCsrfToken()) {
        $errors[] = 'Your session expired. Please refresh and try again.';
    }
    if ($postedId === false || $postedId < 0) {
        $errors[] = 'Choose a valid inventory record.';
    }
    if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/', $quantity)) {
        $errors[] = 'Quantity must be a non-negative number with up to two decimal places.';
    }
    if ($expiryDate !== '') {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $expiryDate);
        if (!$date || $date->format('Y-m-d') !== $expiryDate) {
            $errors[] = 'Enter a valid expiry date.';
        }
    }
    if ($postedId === 0 && (!$warehouseId || !$categoryId)) {
        $errors[] = 'Choose a warehouse and resource category.';
    }
    if ($postedId === 0 && ($warehouseId === false || $categoryId === false)) {
        $errors[] = 'Choose a valid warehouse and resource category.';
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();
            if ($postedId > 0) {
                $current = $pdo->prepare('SELECT reserved_quantity FROM inventory WHERE id = :id FOR UPDATE');
                $current->execute(['id' => $postedId]);
                $reserved = $current->fetchColumn();
                if ($reserved === false) {
                    $errors[] = 'That inventory record no longer exists.';
                } else {
                    $item['reserved_quantity'] = (string) $reserved;
                    if ((float) $quantity + 0.000001 < (float) $reserved) {
                        $errors[] = 'Quantity cannot be lower than the amount already reserved.';
                    } else {
                        $stmt = $pdo->prepare(
                            'UPDATE inventory SET quantity = :quantity, expiry_date = :expiry_date WHERE id = :id'
                        );
                        $stmt->execute([
                            'quantity' => number_format((float) $quantity, 2, '.', ''),
                            'expiry_date' => $expiryDate === '' ? null : $expiryDate,
                            'id' => $postedId,
                        ]);
                    }
                }
                $entityId = $postedId;
                $action = 'admin.inventory.updated';
            } else {
                $warehouse = $pdo->prepare('SELECT id FROM warehouses WHERE id = :id');
                $warehouse->execute(['id' => $warehouseId]);
                $category = $pdo->prepare('SELECT id FROM resource_categories WHERE id = :id');
                $category->execute(['id' => $categoryId]);
                if (!$warehouse->fetchColumn() || !$category->fetchColumn()) {
                    $errors[] = 'The selected warehouse or category no longer exists.';
                } else {
                    $stmt = $pdo->prepare(
                        'INSERT INTO inventory (warehouse_id, category_id, quantity, reserved_quantity, expiry_date)
                         VALUES (:warehouse_id, :category_id, :quantity, 0, :expiry_date)'
                    );
                    $stmt->execute([
                        'warehouse_id' => $warehouseId,
                        'category_id' => $categoryId,
                        'quantity' => number_format((float) $quantity, 2, '.', ''),
                        'expiry_date' => $expiryDate === '' ? null : $expiryDate,
                    ]);
                    $entityId = (int) $pdo->lastInsertId();
                }
                $action = 'admin.inventory.created';
            }

            if (!$errors && tableExists('audit_logs')) {
                $audit = $pdo->prepare(
                    'INSERT INTO audit_logs (user_id, action, entity_type, entity_id, details, ip_address)
                     VALUES (:user_id, :action, :entity_type, :entity_id, :details, :ip_address)'
                );
                $audit->execute([
                    'user_id' => (int) $_SESSION['user_id'],
                    'action' => $action,
                    'entity_type' => 'inventory',
                    'entity_id' => $entityId,
                    'details' => json_encode([
                        'quantity' => number_format((float) $quantity, 2, '.', ''),
                        'expiry_date' => $expiryDate === '' ? null : $expiryDate,
                    ], JSON_THROW_ON_ERROR),
                    'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
                ]);
            }
            if ($errors) {
                $pdo->rollBack();
            } else {
                $pdo->commit();
                $_SESSION['admin_resources_success'] = 'Inventory record saved.';
                header('Location: /rescuemind/admin/resources.php');
                exit;
            }
        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Admin inventory save error: ' . $exception->getMessage());
            $errors[] = $exception->getCode() === '23000'
                ? 'This warehouse already has an inventory record for that category. Edit the existing record instead.'
                : 'Inventory changes could not be saved.';
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Admin inventory save error: ' . $exception->getMessage());
            $errors[] = 'Inventory changes could not be saved.';
        }
    }
}

try {
    $warehouses = $pdo->query('SELECT id, name, district, is_simulated FROM warehouses ORDER BY name')->fetchAll();
    $categories = $pdo->query('SELECT id, name, unit FROM resource_categories ORDER BY name')->fetchAll();
    $inventory = $pdo->query(
        'SELECT i.id, i.warehouse_id, i.category_id, i.quantity, i.reserved_quantity, i.expiry_date, i.updated_at,
                w.name AS warehouse_name, w.district, w.is_simulated AS warehouse_simulated,
                c.name AS category_name, c.unit
         FROM inventory i
         JOIN warehouses w ON w.id = i.warehouse_id
         JOIN resource_categories c ON c.id = i.category_id
         ORDER BY w.name, c.name'
    )->fetchAll();
    if ((int) $item['id'] > 0) {
        $warehouseName = $pdo->prepare('SELECT name, district, is_simulated FROM warehouses WHERE id = :id');
        $warehouseName->execute(['id' => $item['warehouse_id']]);
        $selectedWarehouse = $warehouseName->fetch() ?: null;
        $categoryName = $pdo->prepare('SELECT name, unit FROM resource_categories WHERE id = :id');
        $categoryName->execute(['id' => $item['category_id']]);
        $selectedCategory = $categoryName->fetch() ?: null;
    } else {
        $selectedWarehouse = null;
        $selectedCategory = null;
    }
} catch (Throwable $exception) {
    error_log('Admin inventory list error: ' . $exception->getMessage());
    $warehouses = [];
    $categories = [];
    $inventory = [];
    $selectedWarehouse = null;
    $selectedCategory = null;
    $pageError = 'Resource inventory could not be loaded.';
}

require_once __DIR__ . '/../includes/header.php';
?>
<main class="app-shell">
    <?php require __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="app-main">
        <div class="mb-4">
            <p class="section-kicker mb-1">Administration</p>
            <h1 class="h2 mb-1">Manage resources</h1>
            <p class="text-secondary mb-0">Manage warehouse stock. Reserved quantities are protected from being reduced below the reserved amount.</p>
        </div>
        <?php if ($success !== ''): ?><div class="alert alert-success"><?= esc($success) ?></div><?php endif; ?>
        <?php foreach ($errors as $error): ?><div class="alert alert-danger"><?= esc($error) ?></div><?php endforeach; ?>

        <div class="dashboard-card mb-4">
            <h2 class="h5"><?= (int) $item['id'] > 0 ? 'Update stock' : 'Add inventory record' ?></h2>
            <form method="post" class="row g-3">
                <?= csrfField() ?>
                <input type="hidden" name="inventory_id" value="<?= (int) $item['id'] ?>">
                <?php if ((int) $item['id'] > 0): ?>
                    <div class="col-md-6">
                        <label class="form-label">Warehouse</label>
                        <input class="form-control" value="<?= esc((string) ($selectedWarehouse['name'] ?? '')) ?><?= (int) ($selectedWarehouse['is_simulated'] ?? 0) === 1 ? ' (DEMO)' : '' ?>" disabled>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">Resource category</label>
                        <input class="form-control" value="<?= esc((string) ($selectedCategory['name'] ?? '')) ?>" disabled>
                    </div>
                    <div class="col-12 small text-secondary">Reserved: <?= esc((string) $item['reserved_quantity']) ?> <?= esc((string) ($selectedCategory['unit'] ?? '')) ?></div>
                <?php else: ?>
                    <div class="col-md-6">
                        <label class="form-label" for="warehouse">Warehouse</label>
                        <select class="form-select" id="warehouse" name="warehouse_id" required>
                            <option value="">Select a warehouse</option>
                            <?php foreach ($warehouses as $warehouse): ?>
                                <option value="<?= (int) $warehouse['id'] ?>" <?= (string) $item['warehouse_id'] === (string) $warehouse['id'] ? 'selected' : '' ?>><?= (int) $warehouse['is_simulated'] === 1 ? '[DEMO] ' : '' ?><?= esc((string) $warehouse['name']) ?> — <?= esc((string) $warehouse['district']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="category">Resource category</label>
                        <select class="form-select" id="category" name="category_id" required>
                            <option value="">Select a category</option>
                            <?php foreach ($categories as $category): ?>
                                <option value="<?= (int) $category['id'] ?>" <?= (string) $item['category_id'] === (string) $category['id'] ? 'selected' : '' ?>><?= esc((string) $category['name']) ?> (<?= esc((string) $category['unit']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endif; ?>
                <div class="col-md-6">
                    <label class="form-label" for="quantity">Quantity</label>
                    <input class="form-control" type="number" id="quantity" name="quantity" min="0" max="9999999999.99" step="0.01" value="<?= esc((string) $item['quantity']) ?>" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="expiryDate">Expiry date (optional)</label>
                    <input class="form-control" type="date" id="expiryDate" name="expiry_date" value="<?= esc((string) ($item['expiry_date'] ?? '')) ?>">
                </div>
                <div class="col-12">
                    <button class="btn btn-success" type="submit">Save inventory</button>
                    <?php if ((int) $item['id'] > 0): ?><a class="btn btn-outline-secondary ms-2" href="<?= $baseUrl ?>/admin/resources.php">Cancel edit</a><?php endif; ?>
                </div>
            </form>
        </div>

        <?php if ($pageError !== ''): ?>
            <div class="alert alert-danger"><?= esc($pageError) ?></div>
        <?php elseif (!$inventory): ?>
            <div class="dashboard-card"><p class="mb-0 text-secondary">No inventory records found.</p></div>
        <?php else: ?>
            <div class="dashboard-card table-responsive">
                <table class="table align-middle mb-0">
                    <thead><tr><th>Warehouse</th><th>District</th><th>Resource</th><th>Quantity</th><th>Reserved</th><th>Available</th><th>Expiry</th><th></th></tr></thead>
                    <tbody>
                        <?php foreach ($inventory as $record):
                            $available = (float) $record['quantity'] - (float) $record['reserved_quantity'];
                        ?>
                            <tr>
                                <td><?= esc((string) $record['warehouse_name']) ?><?php if ((int) $record['warehouse_simulated'] === 1): ?> <span class="badge text-bg-warning">Demo</span><?php endif; ?></td>
                                <td><?= esc((string) $record['district']) ?></td>
                                <td><?= esc((string) $record['category_name']) ?> <span class="text-secondary">(<?= esc((string) $record['unit']) ?>)</span></td>
                                <td><?= esc((string) $record['quantity']) ?></td>
                                <td><?= esc((string) $record['reserved_quantity']) ?></td>
                                <td><?= number_format($available, 2) ?></td>
                                <td><?= esc((string) ($record['expiry_date'] ?? '—')) ?></td>
                                <td><a class="btn btn-sm btn-outline-success" href="<?= $baseUrl ?>/admin/resources.php?edit=<?= (int) $record['id'] ?>">Edit</a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
