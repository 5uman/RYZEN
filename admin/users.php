<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
requireRole(['Admin']);

$pageTitle = 'Manage Users | RescueMind';
$errors = [];
$success = '';
$pageError = '';
$search = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$pdo = databaseConnection();

if (isset($_SESSION['admin_users_success'])) {
    $success = (string) $_SESSION['admin_users_success'];
    unset($_SESSION['admin_users_success']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $targetId = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT);
    $roleId = filter_var($_POST['role_id'] ?? null, FILTER_VALIDATE_INT);
    $activeValue = $_POST['is_active'] ?? null;

    if (!verifyCsrfToken()) {
        $errors[] = 'Your session expired. Please refresh and try again.';
    } elseif (!$targetId || !$roleId || !in_array($activeValue, ['0', '1', 0, 1], true)) {
        $errors[] = 'Choose a valid user, role, and account status.';
    } else {
        try {
            $userStmt = $pdo->prepare('SELECT id, role_id, is_active FROM users WHERE id = :id LIMIT 1');
            $userStmt->execute(['id' => $targetId]);
            $target = $userStmt->fetch();
            $roleStmt = $pdo->prepare('SELECT id, name FROM roles WHERE id = :id LIMIT 1');
            $roleStmt->execute(['id' => $roleId]);
            $newRole = $roleStmt->fetch();

            if (!$target || !$newRole) {
                $errors[] = 'That user or role no longer exists.';
            } elseif (
                $targetId === (int) $_SESSION['user_id']
                && ((int) $target['role_id'] !== $roleId || (int) $target['is_active'] !== (int) $activeValue)
            ) {
                $errors[] = 'You cannot change your own role or deactivate your own account.';
            } else {
                $currentRoleStmt = $pdo->prepare('SELECT name FROM roles WHERE id = :id');
                $currentRoleStmt->execute(['id' => $target['role_id']]);
                $removingAdmin = $currentRoleStmt->fetchColumn() === 'Administrator'
                    && (int) $target['is_active'] === 1
                    && ($newRole['name'] !== 'Administrator' || (int) $activeValue !== 1);
                if ($removingAdmin) {
                    $otherAdmins = $pdo->prepare(
                        "SELECT COUNT(*) FROM users u
                         JOIN roles r ON r.id = u.role_id
                         WHERE r.name = 'Administrator' AND u.is_active = 1 AND u.id <> :id"
                    );
                    $otherAdmins->execute(['id' => $targetId]);
                    if ((int) $otherAdmins->fetchColumn() === 0) {
                        $errors[] = 'At least one active administrator must remain.';
                    }
                }

                if (!$errors) {
                    $pdo->beginTransaction();
                    $update = $pdo->prepare('UPDATE users SET role_id = :role_id, is_active = :is_active WHERE id = :id');
                    $update->execute([
                        'role_id' => $roleId,
                        'is_active' => (int) $activeValue,
                        'id' => $targetId,
                    ]);
                    if (tableExists('audit_logs')) {
                        $audit = $pdo->prepare(
                            'INSERT INTO audit_logs (user_id, action, entity_type, entity_id, details, ip_address)
                             VALUES (:user_id, :action, :entity_type, :entity_id, :details, :ip_address)'
                        );
                        $audit->execute([
                            'user_id' => (int) $_SESSION['user_id'],
                            'action' => 'admin.user.updated',
                            'entity_type' => 'user',
                            'entity_id' => $targetId,
                            'details' => json_encode([
                                'role_id' => $roleId,
                                'is_active' => (int) $activeValue,
                            ], JSON_THROW_ON_ERROR),
                            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
                        ]);
                    }
                    $pdo->commit();
                    $_SESSION['admin_users_success'] = 'User access settings saved.';
                    header('Location: /rescuemind/admin/users.php');
                    exit;
                }
            }
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Admin user update error: ' . $exception->getMessage());
            $errors[] = 'User access settings could not be saved.';
        }
    }
}

try {
    $roles = $pdo->query('SELECT id, name FROM roles ORDER BY name')->fetchAll();
    $search = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
    $sql = 'SELECT u.id, u.full_name, u.email, u.username, u.role_id, u.is_active, u.created_at, r.name AS role_name
            FROM users u JOIN roles r ON r.id = u.role_id';
    if ($search !== '') {
        $sql .= ' WHERE u.full_name LIKE :name_search OR u.email LIKE :email_search OR u.username LIKE :username_search';
    }
    $sql .= ' ORDER BY u.created_at DESC, u.id DESC';
    $list = $pdo->prepare($sql);
    $pattern = '%' . $search . '%';
    $list->execute($search === '' ? [] : [
        'name_search' => $pattern,
        'email_search' => $pattern,
        'username_search' => $pattern,
    ]);
    $users = $list->fetchAll();
} catch (Throwable $exception) {
    error_log('Admin user list error: ' . $exception->getMessage());
    $users = [];
    $roles = [];
    $pageError = 'Users could not be loaded.';
}

require_once __DIR__ . '/../includes/header.php';
?>
<main class="app-shell">
    <?php require __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="app-main">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-4">
            <div>
                <p class="section-kicker mb-1">Administration</p>
                <h1 class="h2 mb-1">Manage users</h1>
                <p class="text-secondary mb-0">Set account roles and access status.</p>
            </div>
            <form method="get" class="d-flex gap-2" role="search">
                <input class="form-control" type="search" name="q" value="<?= esc($search) ?>" placeholder="Search users" aria-label="Search users">
                <button class="btn btn-outline-success" type="submit">Search</button>
            </form>
        </div>
        <?php if ($success !== ''): ?><div class="alert alert-success"><?= esc($success) ?></div><?php endif; ?>
        <?php foreach ($errors as $error): ?><div class="alert alert-danger"><?= esc($error) ?></div><?php endforeach; ?>
        <?php if ($pageError !== ''): ?>
            <div class="alert alert-danger"><?= esc($pageError) ?></div>
        <?php elseif (!$users): ?>
            <div class="dashboard-card"><p class="mb-0 text-secondary">No users found.</p></div>
        <?php else: ?>
            <div class="dashboard-card table-responsive">
                <table class="table align-middle mb-0">
                    <thead><tr><th>User</th><th>Email</th><th>Username</th><th>Role</th><th>Access</th><th>Save</th></tr></thead>
                    <tbody>
                        <?php foreach ($users as $user): ?>
                            <tr>
                                <td>
                                    <form method="post" id="user-form-<?= (int) $user['id'] ?>">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="user_id" value="<?= (int) $user['id'] ?>">
                                    </form>
                                    <?= esc((string) $user['full_name']) ?>
                                </td>
                                <td><?= esc((string) $user['email']) ?></td>
                                <td><?= esc((string) ($user['username'] ?? '')) ?></td>
                                <td>
                                    <label class="visually-hidden" for="role-<?= (int) $user['id'] ?>">Role for <?= esc((string) $user['full_name']) ?></label>
                                    <select class="form-select form-select-sm" id="role-<?= (int) $user['id'] ?>" name="role_id" form="user-form-<?= (int) $user['id'] ?>" required>
                                        <?php foreach ($roles as $role): ?>
                                            <option value="<?= (int) $role['id'] ?>" <?= (int) $role['id'] === (int) $user['role_id'] ? 'selected' : '' ?>><?= esc((string) $role['name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td>
                                    <label class="visually-hidden" for="active-<?= (int) $user['id'] ?>">Access for <?= esc((string) $user['full_name']) ?></label>
                                    <select class="form-select form-select-sm" id="active-<?= (int) $user['id'] ?>" name="is_active" form="user-form-<?= (int) $user['id'] ?>">
                                        <option value="1" <?= (int) $user['is_active'] === 1 ? 'selected' : '' ?>>Active</option>
                                        <option value="0" <?= (int) $user['is_active'] === 0 ? 'selected' : '' ?>>Inactive</option>
                                    </select>
                                </td>
                                <td><button class="btn btn-sm btn-success" type="submit" form="user-form-<?= (int) $user['id'] ?>">Save</button></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
