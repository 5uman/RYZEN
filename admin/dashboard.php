<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
requireRole(['Admin']);

$pageTitle = 'Admin Dashboard | RescueMind';
$counts = [
    'users' => 0,
    'reports' => 0,
    'teams' => 0,
    'inventory' => 0,
    'volunteers' => 0,
    'missing_persons' => 0,
    'facilities' => 0,
];

try {
    $pdo = databaseConnection();
    foreach ([
        'users' => 'users',
        'reports' => tableExists('emergency_reports') ? 'emergency_reports' : 'disaster_reports',
        'teams' => 'rescue_teams',
        'inventory' => tableExists('inventory') ? 'inventory' : 'resources',
    ] as $key => $table) {
        if (tableExists($table)) {
            $counts[$key] = (int) $pdo->query("SELECT COUNT(*) FROM `{$table}`")->fetchColumn();
        }
    }
    if (tableExists('volunteer_applications')) {
        $counts['volunteers'] = (int) $pdo->query(
            "SELECT COUNT(*) FROM volunteer_applications WHERE status = 'Pending'"
        )->fetchColumn();
    }
    if (tableExists('missing_person_reports')) {
        $counts['missing_persons'] = (int) $pdo->query(
            "SELECT COUNT(*) FROM missing_person_reports WHERE review_status = 'Pending'"
        )->fetchColumn();
    }
    if (tableExists('help_facilities')) {
        $counts['facilities'] = (int) $pdo->query(
            'SELECT COUNT(*) FROM help_facilities WHERE is_verified = 0 AND is_simulated = 0'
        )->fetchColumn();
    }
} catch (Throwable $exception) {
    error_log('Admin dashboard error: ' . $exception->getMessage());
    $dashboardError = 'Dashboard information could not be loaded.';
}
?>
<?php require_once __DIR__ . '/../includes/header.php'; ?>
<main class="app-shell">
    <?php require __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="app-main">
        <p class="section-kicker mb-1">Administration</p>
        <h1 class="h2 mb-4">Admin dashboard</h1>
        <?php if (!empty($dashboardError)): ?>
            <div class="alert alert-danger"><?= esc($dashboardError) ?></div>
        <?php endif; ?>
        <div class="row g-3 mb-4">
            <?php foreach ([
                ['users', 'Users', 'people', '/admin/users.php'],
                ['reports', 'Reports', 'exclamation-triangle', '/admin/reports.php'],
                ['teams', 'Rescue teams', 'shield', '/admin/teams.php'],
                ['inventory', 'Inventory records', 'box-seam', '/admin/resources.php'],
                ['volunteers', 'Pending volunteers', 'person-check', '/admin/volunteers.php'],
                ['missing_persons', 'Pending missing-person reports', 'person-exclamation', '/admin/missing-persons.php'],
                ['facilities', 'Facilities needing verification', 'hospital', '/admin/facilities.php'],
            ] as [$key, $label, $icon, $path]): ?>
                <div class="col-sm-6 col-xl-3">
                    <a class="dashboard-card d-block text-decoration-none text-reset h-100" href="<?= $baseUrl . esc($path) ?>">
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="text-secondary"><?= esc($label) ?></span>
                            <i class="bi bi-<?= esc($icon) ?> text-success"></i>
                        </div>
                        <div class="dashboard-stat"><?= (int) $counts[$key] ?></div>
                        <span class="small text-success">Manage <?= strtolower(esc($label)) ?></span>
                    </a>
                </div>
            <?php endforeach; ?>
        </div>
        <div class="dashboard-card">
            <h2 class="h5">Administration tools</h2>
            <p class="text-secondary mb-0">Manage account access, review incident reports, update rescue team availability, and maintain relief stock levels.</p>
        </div>
    </div>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
