<?php

declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'httponly' => true,
        'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
        'samesite' => 'Lax',
    ]);
    session_start();
}

function isLoggedIn(): bool
{
    return isset($_SESSION['user_id']);
}

function currentUser(): ?array
{
    return isLoggedIn() ? $_SESSION['user'] ?? null : null;
}

function requireLogin(): void
{
    if (!isLoggedIn()) {
        $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'] ?? '/';
        header('Location: /rescuemind/login.php');
        exit;
    }
}

function requireRole(array $roles): void
{
    requireLogin();
    $role = $_SESSION['user']['role'] ?? '';
    if (!in_array($role, $roles, true)) {
        http_response_code(403);
        die('You do not have permission to access this page.');
    }
}

function tableColumns(string $table): array
{
    $pdo = databaseConnection();
    $columns = [];
    $rows = $pdo->query("SHOW COLUMNS FROM `{$table}`")->fetchAll();
    foreach ($rows as $row) {
        $columns[strtolower((string) $row['Field'])] = $row;
    }
    return $columns;
}

function getRoleName(array $user): string
{
    if (!empty($user['role'])) {
        return (string) $user['role'];
    }

    $roleId = (int) ($user['role_id'] ?? 0);
    $pdo = databaseConnection();
    $stmt = $pdo->prepare('SELECT name FROM roles WHERE id = :id');
    $stmt->execute(['id' => $roleId]);
    $name = (string) $stmt->fetchColumn();
    $map = [
        'Administrator' => 'Admin',
        'Emergency Coordinator' => 'Coordinator',
        'Field Responder' => 'Citizen',
        'Relief Warehouse Manager' => 'Coordinator',
    ];
    return $map[$name] ?? $name;
}

function ensureRole(string $roleName): int
{
    $pdo = databaseConnection();
    $aliases = [
        'Citizen' => 'Citizen',
        'Coordinator' => 'Emergency Coordinator',
        'Rescue Team' => 'Rescue Team',
        'Admin' => 'Administrator',
    ];
    $databaseRoleName = $aliases[$roleName] ?? $roleName;
    $stmt = $pdo->prepare('SELECT id FROM roles WHERE name = :name LIMIT 1');
    $stmt->execute(['name' => $databaseRoleName]);
    $id = $stmt->fetchColumn();
    if ($id) {
        return (int) $id;
    }

    $stmt = $pdo->prepare('INSERT INTO roles (name, description) VALUES (:name, :description)');
    $stmt->execute([
        'name' => $databaseRoleName,
        'description' => "{$roleName} platform role",
    ]);
    return (int) $pdo->lastInsertId();
}

function csrfToken(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrfField(): string
{
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8') . '">';
}

function verifyCsrfToken(): bool
{
    $submitted = $_POST['csrf_token'] ?? '';
    return is_string($submitted)
        && isset($_SESSION['csrf_token'])
        && hash_equals($_SESSION['csrf_token'], $submitted);
}

function esc(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function tableExists(string $table): bool
{
    $pdo = databaseConnection();
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM information_schema.tables
         WHERE table_schema = DATABASE() AND table_name = :table'
    );
    $stmt->execute(['table' => $table]);
    return (int) $stmt->fetchColumn() > 0;
}
