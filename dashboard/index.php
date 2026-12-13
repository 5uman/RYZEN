<?php
$pageTitle = 'Dashboard | RescueMind';
require_once __DIR__ . '/../includes/header.php';
require_once __DIR__ . '/../config/database.php';
requireRole(['Citizen', 'Coordinator', 'Rescue Team', 'Admin']);

$role = $_SESSION['user']['role'];
$pdo = databaseConnection();

$totalReports = 0;
$activeReports = 0;
$resolvedReports = 0;
$pendingReports = 0;
$teamCount = 0;

if (tableExists('disaster_reports')) {
    $totalReports = (int) $pdo->query('SELECT COUNT(*) FROM disaster_reports')->fetchColumn();
    $activeReports = (int) $pdo->query("SELECT COUNT(*) FROM disaster_reports WHERE status IN ('Pending','Verified','In Progress')")->fetchColumn();
    $resolvedReports = (int) $pdo->query("SELECT COUNT(*) FROM disaster_reports WHERE status = 'Resolved'")->fetchColumn();
    $pendingReports = (int) $pdo->query("SELECT COUNT(*) FROM disaster_reports WHERE status = 'Pending'")->fetchColumn();
} elseif (tableExists('emergency_reports')) {
    $totalReports = (int) $pdo->query('SELECT COUNT(*) FROM emergency_reports')->fetchColumn();
    $activeReports = (int) $pdo->query(
        "SELECT COUNT(*) FROM emergency_reports WHERE status NOT IN ('Resolved', 'Rejected')"
    )->fetchColumn();
    $resolvedReports = (int) $pdo->query(
        "SELECT COUNT(*) FROM emergency_reports WHERE status = 'Resolved'"
    )->fetchColumn();
    $pendingReports = (int) $pdo->query(
        "SELECT COUNT(*) FROM emergency_reports WHERE status IN ('Submitted', 'Under verification')"
    )->fetchColumn();
}
if (tableExists('rescue_teams')) {
    $teamColumns = tableColumns('rescue_teams');
    if (isset($teamColumns['status'])) {
        $teamCount = (int) $pdo->query("SELECT COUNT(*) FROM rescue_teams WHERE status = 'Available'")->fetchColumn();
    } elseif (isset($teamColumns['availability_status'])) {
        $teamCount = (int) $pdo->query("SELECT COUNT(*) FROM rescue_teams WHERE availability_status = 'Available'")->fetchColumn();
    } else {
        $teamCount = (int) $pdo->query('SELECT COUNT(*) FROM rescue_teams')->fetchColumn();
    }
}
?>
<main class="app-shell">
    <?php require __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="app-main">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-4">
            <div>
                <p class="section-kicker mb-1"><?= esc($role) ?> dashboard</p>
                <h1 class="h2 mb-1">Welcome, <?= esc($_SESSION['user']['full_name']) ?></h1>
                <p class="text-secondary mb-0">Your RescueMind response workspace.</p>
            </div>
            <?php if ($role === 'Citizen'): ?>
                <a class="btn btn-success" href="<?= $baseUrl ?>/reports/create.php"><i class="bi bi-plus-circle me-2"></i>Report Emergency</a>
            <?php endif; ?>
        </div>

        <div class="row g-3 mb-4">
            <div class="col-6 col-xl-3"><div class="dashboard-card"><p class="text-secondary mb-2">Total reports</p><div class="dashboard-stat"><?= $totalReports ?></div></div></div>
            <div class="col-6 col-xl-3"><div class="dashboard-card"><p class="text-secondary mb-2">Active incidents</p><div class="dashboard-stat"><?= $activeReports ?></div></div></div>
            <div class="col-6 col-xl-3"><div class="dashboard-card"><p class="text-secondary mb-2">Resolved</p><div class="dashboard-stat"><?= $resolvedReports ?></div></div></div>
            <div class="col-6 col-xl-3"><div class="dashboard-card"><p class="text-secondary mb-2">Available teams</p><div class="dashboard-stat"><?= $teamCount ?></div></div></div>
        </div>

        <div class="row g-4">
            <div class="col-lg-8">
                <div class="dashboard-card">
                    <h2 class="h5">Workspace</h2>
                    <?php if ($role === 'Citizen'): ?>
                        <p class="text-secondary">Submit a disaster report with a location, description and optional image. You will be able to follow its status here.</p>
                        <a class="btn btn-outline-success" href="<?= $baseUrl ?>/reports/create.php">Create report</a>
                    <?php elseif ($role === 'Coordinator'): ?>
                        <p class="text-secondary">Review reports, coordinate verification and assign response teams.</p>
                        <a class="btn btn-outline-success me-2" href="<?= $baseUrl ?>/reports/list.php">Review reports</a>
                        <a class="btn btn-outline-success" href="<?= $baseUrl ?>/map/index.php">Open map</a>
                    <?php elseif ($role === 'Rescue Team'): ?>
                        <p class="text-secondary">Review assigned incidents and update response progress.</p>
                        <a class="btn btn-outline-success" href="<?= $baseUrl ?>/rescue-team/assignments.php">View assignments</a>
                    <?php else: ?>
                        <p class="text-secondary">Manage users, reports, rescue teams and resources.</p>
                        <a class="btn btn-outline-success me-2" href="<?= $baseUrl ?>/admin/users.php">Manage users</a>
                        <a class="btn btn-outline-success" href="<?= $baseUrl ?>/admin/reports.php">Manage reports</a>
                    <?php endif; ?>
                </div>
            </div>
            <div class="col-lg-4">
                <div class="dashboard-card">
                    <h2 class="h5">Pending reports</h2>
                    <div class="dashboard-stat"><?= $pendingReports ?></div>
                    <p class="text-secondary mb-0">Awaiting coordinator review.</p>
                </div>
            </div>
        </div>
    </div>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
