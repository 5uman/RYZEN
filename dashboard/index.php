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
$recentRequests = [];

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
if (in_array($role, ['Coordinator', 'Admin'], true)) {
    if (tableExists('emergency_reports')) {
        $recentRequests = $pdo->query(
            "SELECT r.report_reference AS tracking_id,
                    COALESCE(NULLIF(r.contact_name, ''), u.full_name, 'Unknown') AS contact_name,
                    COALESCE(NULLIF(r.contact_phone, ''), u.phone, 'Not provided') AS contact_phone,
                    r.disaster_type, r.district, r.municipality, r.status, r.affected_people,
                    COALESCE(NULLIF(r.help_needed, ''), r.description, 'Not specified') AS help_needed,
                    r.created_at
             FROM emergency_reports r
             LEFT JOIN users u ON u.id = r.submitted_by
             WHERE r.is_simulated = 0
             ORDER BY r.created_at DESC
             LIMIT 5"
        )->fetchAll();
    } elseif (tableExists('disaster_reports')) {
        $recentRequests = $pdo->query(
            "SELECT report_code AS tracking_id, contact_name, contact_phone, disaster_type,
                    location AS district, '' AS municipality, status, affected_people,
                    COALESCE(NULLIF(help_needed, ''), description, 'Not specified') AS help_needed,
                    created_at
             FROM disaster_reports
             ORDER BY created_at DESC
             LIMIT 5"
        )->fetchAll();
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

        <?php if (in_array($role, ['Coordinator', 'Admin'], true)): ?>
            <section class="dashboard-card mb-4">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                    <div>
                        <h2 class="h5 mb-1">Recent emergency requests</h2>
                        <p class="small text-secondary mb-0">Contact details and current status for incoming live requests.</p>
                    </div>
                    <a class="btn btn-sm btn-outline-success" href="<?= $baseUrl ?>/dashboard/command-center.php">Open Command Centre</a>
                </div>
                <?php if (!$recentRequests): ?>
                    <p class="text-secondary mb-0">No live requests have been submitted yet.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead><tr><th>Tracking ID</th><th>Contact</th><th>Incident</th><th>Location</th><th>Affected</th><th>Help needed</th><th>Status</th></tr></thead>
                            <tbody>
                                <?php foreach ($recentRequests as $request): ?>
                                    <tr>
                                        <td class="fw-semibold"><?= esc((string) $request['tracking_id']) ?></td>
                                        <td><?= esc((string) $request['contact_name']) ?><div class="small text-secondary"><?= esc((string) $request['contact_phone']) ?></div></td>
                                        <td><?= esc((string) $request['disaster_type']) ?></td>
                                        <td><?= esc(implode(', ', array_filter([$request['district'], $request['municipality']]))) ?></td>
                                        <td><?= number_format((int) $request['affected_people']) ?></td>
                                        <td><?= esc(function_exists('mb_substr') ? mb_substr((string) $request['help_needed'], 0, 160) : substr((string) $request['help_needed'], 0, 160)) ?></td>
                                        <td><span class="badge text-bg-secondary"><?= esc((string) $request['status']) ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        <div class="row g-4">
            <div class="col-lg-8">
                <div class="dashboard-card">
                    <h2 class="h5">Workspace</h2>
                    <?php if ($role === 'Citizen'): ?>
                        <p class="text-secondary">Request emergency help and use My Reports to follow each request by its tracking ID and status.</p>
                        <a class="btn btn-outline-success me-2" href="<?= $baseUrl ?>/reports/create.php">Request help</a>
                        <a class="btn btn-outline-secondary" href="<?= $baseUrl ?>/reports/list.php">Track my requests</a>
                    <?php elseif ($role === 'Coordinator'): ?>
                        <p class="text-secondary">Review reports, coordinate verification and assign response teams.</p>
                        <a class="btn btn-outline-success me-2" href="<?= $baseUrl ?>/reports/list.php">Review reports</a>
                        <a class="btn btn-outline-success" href="<?= $baseUrl ?>/map/routes.php">Open map</a>
                    <?php elseif ($role === 'Rescue Team'): ?>
                        <p class="text-secondary mb-0">Review assigned incidents and update response progress.</p>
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
