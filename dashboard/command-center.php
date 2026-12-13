<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/incident_priority.php';
requireRole(['Coordinator', 'Admin']);

$pageTitle = 'Emergency Command Centre | RescueMind';
$pageError = '';
$activeReports = [];
$supplies = [];
$availableVolunteers = [];
$volunteerCount = 0;
$metrics = ['active' => 0, 'affected' => 0, 'teams' => 0, 'urgent' => 0];
$demoMetrics = ['active' => 0, 'affected' => 0, 'teams' => 0, 'urgent' => 0];

try {
    $pdo = databaseConnection();
    if (!tableExists('emergency_reports')) {
        throw new RuntimeException('The emergency reports table is unavailable.');
    }

    $activeReports = $pdo->query(
        "SELECT r.id, r.report_reference, r.disaster_type, r.district, r.municipality, r.exact_location,
                r.latitude, r.longitude, r.description, r.status, r.priority_level, r.priority_score,
                r.road_accessibility, r.affected_people, r.injured_people, r.missing_people,
                r.evacuation_needed, r.vulnerable_households, r.food_requirements, r.is_simulated,
                r.water_requirements, r.medical_requirements, r.shelter_requirements, r.created_at,
                COALESCE(NULLIF(r.contact_name, ''), u.full_name, 'Unknown') AS contact_name,
                COALESCE(NULLIF(r.contact_phone, ''), u.phone, 'Not provided') AS contact_phone,
                COALESCE(NULLIF(r.help_needed, ''), r.description, 'Not specified') AS help_needed
         FROM emergency_reports r
         LEFT JOIN users u ON u.id = r.submitted_by
         WHERE r.status NOT IN ('Resolved', 'Rejected')"
    )->fetchAll();

    foreach ($activeReports as &$report) {
        $estimate = calculateIncidentPriority($report);
        $report['estimated_score'] = $estimate['score'];
        $report['estimated_explanation'] = $estimate['explanation'];
        $report['estimated_level'] = $report['priority_level'] === 'Unassessed'
            ? $estimate['level']
            : $report['priority_level'];
        if ((int) $report['is_simulated'] === 1) {
            $demoMetrics['affected'] += (int) $report['affected_people'];
        } else {
            $metrics['affected'] += (int) $report['affected_people'];
        }
        if (in_array($report['estimated_level'], ['Critical', 'High'], true) || $report['road_accessibility'] === 'Blocked') {
            if ((int) $report['is_simulated'] === 1) {
                $demoMetrics['urgent']++;
            } else {
                $metrics['urgent']++;
            }
        }
        if ((int) $report['is_simulated'] === 1) {
            $demoMetrics['active']++;
        } else {
            $metrics['active']++;
        }
    }
    unset($report);
    usort($activeReports, static function (array $left, array $right): int {
        $leftPriority = ['Critical' => 4, 'High' => 3, 'Moderate' => 2, 'Low' => 1, 'Unassessed' => 0][$left['estimated_level']] ?? 0;
        $rightPriority = ['Critical' => 4, 'High' => 3, 'Moderate' => 2, 'Low' => 1, 'Unassessed' => 0][$right['estimated_level']] ?? 0;
        return [$rightPriority, (int) $right['estimated_score']] <=> [$leftPriority, (int) $left['estimated_score']];
    });
    $metrics['teams'] = (int) $pdo->query(
        "SELECT COUNT(*) FROM rescue_teams WHERE availability_status = 'Available' AND is_simulated = 0"
    )->fetchColumn();
    $demoMetrics['teams'] = (int) $pdo->query(
        "SELECT COUNT(*) FROM rescue_teams WHERE availability_status = 'Available' AND is_simulated = 1"
    )->fetchColumn();
    $supplies = $pdo->query(
        'SELECT c.name, c.unit, w.is_simulated, SUM(GREATEST(i.quantity - i.reserved_quantity, 0)) AS available
         FROM inventory i
         JOIN resource_categories c ON c.id = i.category_id
         JOIN warehouses w ON w.id = i.warehouse_id
         GROUP BY c.id, c.name, c.unit, w.is_simulated
         ORDER BY c.name, w.is_simulated'
    )->fetchAll();
    if (tableExists('volunteer_applications') && tableExists('volunteer_assignments')) {
        $volunteerCount = (int) $pdo->query(
            "SELECT COUNT(*)
             FROM volunteer_applications v
             WHERE v.status = 'Approved'
               AND NOT EXISTS (
                   SELECT 1 FROM volunteer_assignments a
                   WHERE a.volunteer_id = v.id AND a.status IN ('Assigned', 'In Progress')
               )"
        )->fetchColumn();
        $availableVolunteers = $pdo->query(
            "SELECT v.full_name, v.mobile_number, v.location, v.help_type, v.availability
             FROM volunteer_applications v
             WHERE v.status = 'Approved'
               AND NOT EXISTS (
                   SELECT 1 FROM volunteer_assignments a
                   WHERE a.volunteer_id = v.id AND a.status IN ('Assigned', 'In Progress')
               )
             ORDER BY v.created_at DESC, v.full_name
             LIMIT 8"
        )->fetchAll();
    }
} catch (Throwable $exception) {
    error_log('Command centre load error: ' . $exception->getMessage());
    $pageError = 'Command centre data could not be loaded.';
}

$markers = [];
foreach ($activeReports as $report) {
    if ($report['latitude'] === null || $report['longitude'] === null) {
        continue;
    }
    $markers[] = [
        'lat' => (float) $report['latitude'],
        'lng' => (float) $report['longitude'],
        'reference' => (string) $report['report_reference'],
        'type' => (string) $report['disaster_type'],
        'location' => implode(', ', array_filter([
            $report['district'],
            $report['municipality'],
            $report['exact_location'],
        ])),
        'priority' => (string) $report['estimated_level'],
        'road' => (string) $report['road_accessibility'],
        'demo' => (int) $report['is_simulated'] === 1,
    ];
}
$urgentReports = array_slice($activeReports, 0, 8);

require_once __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<main class="app-shell">
    <?php require __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="app-main">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-4">
            <div>
                <p class="section-kicker mb-1">Operations</p>
                <h1 class="h2 mb-1">Emergency Command Centre</h1>
                <p class="text-secondary mb-0">Live and demo records are distinguished. Automated priority estimates require coordinator review.</p>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <a class="btn btn-outline-success" href="<?= $baseUrl ?>/help/nearby.php"><i class="bi bi-geo-alt me-2"></i>Nearby help</a>
                <a class="btn btn-outline-success" href="<?= $baseUrl ?>/map/routes.php"><i class="bi bi-signpost-split me-2"></i>Rescue routes</a>
            </div>
        </div>
        <?php if ($pageError !== ''): ?><div class="alert alert-danger"><?= esc($pageError) ?></div><?php endif; ?>

        <div class="row g-3 mb-4">
            <div class="col-6 col-xl-3"><div class="dashboard-card"><p class="text-secondary mb-2">Active live emergencies</p><div class="dashboard-stat"><?= (int) $metrics['active'] ?></div><div class="small text-warning">Demo: <?= (int) $demoMetrics['active'] ?></div></div></div>
            <div class="col-6 col-xl-3"><div class="dashboard-card"><p class="text-secondary mb-2">Live people reported affected</p><div class="dashboard-stat"><?= number_format((int) $metrics['affected']) ?></div><div class="small text-warning">Demo: <?= number_format((int) $demoMetrics['affected']) ?></div></div></div>
            <div class="col-6 col-xl-3"><div class="dashboard-card"><p class="text-secondary mb-2">Available live teams</p><div class="dashboard-stat"><?= (int) $metrics['teams'] ?></div><div class="small text-warning">Demo: <?= (int) $demoMetrics['teams'] ?></div></div></div>
            <div class="col-6 col-xl-3"><div class="dashboard-card"><p class="text-secondary mb-2">Urgent live incidents</p><div class="dashboard-stat"><?= (int) $metrics['urgent'] ?></div><div class="small text-warning">Demo: <?= (int) $demoMetrics['urgent'] ?></div></div></div>
        </div>

        <div class="row g-4 mb-4">
            <div class="col-xl-8">
                <section class="dashboard-card">
                    <h2 class="h5">Urgent locations</h2>
                    <div id="commandMap" style="height: 420px; border-radius: 12px;" aria-label="Map of active emergency locations"></div>
                    <p class="small text-secondary mt-2 mb-0">Live locations and demo locations use different marker colors. Map tiles are provided by OpenStreetMap.</p>
                </section>
            </div>
            <div class="col-xl-4">
                <section class="dashboard-card h-100">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h2 class="h5 mb-0">Available supplies</h2>
                        <a class="small" href="<?= $baseUrl ?>/resources/allocate.php">Allocate</a>
                    </div>
                    <?php if (!$supplies): ?>
                        <p class="text-secondary mb-0">No inventory data is available.</p>
                    <?php else: ?>
                        <ul class="list-group list-group-flush">
                            <?php foreach ($supplies as $supply): ?>
                                <li class="list-group-item px-0 d-flex justify-content-between gap-2">
                                    <span><?= esc((string) $supply['name']) ?><?php if ((int) $supply['is_simulated'] === 1): ?> <span class="badge text-bg-warning">Demo</span><?php endif; ?></span>
                                    <strong><?= number_format((float) $supply['available'], 2) ?> <?= esc((string) $supply['unit']) ?></strong>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </section>
            </div>
        </div>

        <section class="dashboard-card mb-4" id="approved-volunteers">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                <div>
                    <h2 class="h5 mb-1">Approved volunteers ready to help</h2>
                    <p class="small text-secondary mb-0"><?= $volunteerCount ?> approved volunteer<?= $volunteerCount === 1 ? '' : 's' ?> without an active assignment. Pending and rejected applications are not shown.</p>
                </div>
                <a class="btn btn-sm btn-outline-success" href="<?= $baseUrl ?>/volunteers/assign.php">Assign volunteer</a>
            </div>
            <?php if (!$availableVolunteers): ?>
                <p class="text-secondary mb-0">No approved, unassigned volunteers are available right now.</p>
            <?php else: ?>
                <div class="row g-3">
                    <?php foreach ($availableVolunteers as $volunteer): ?>
                        <div class="col-md-6 col-xl-3">
                            <article class="border rounded-3 p-3 h-100">
                                <h3 class="h6 mb-1"><?= esc((string) $volunteer['full_name']) ?></h3>
                                <p class="small text-success fw-semibold mb-2"><?= esc((string) $volunteer['help_type']) ?></p>
                                <p class="small mb-1"><i class="bi bi-geo-alt me-1"></i><?= esc((string) $volunteer['location']) ?></p>
                                <p class="small mb-1"><i class="bi bi-calendar-check me-1"></i><?= esc((string) $volunteer['availability']) ?></p>
                                <a class="small" href="tel:<?= esc((string) $volunteer['mobile_number']) ?>"><?= esc((string) $volunteer['mobile_number']) ?></a>
                            </article>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section class="dashboard-card">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                <div>
                    <h2 class="h5 mb-1">Priority queue</h2>
                    <p class="small text-secondary mb-0">Estimate uses injuries, affected people, vulnerability, road access, evacuation, and essential needs. Demo incidents are labeled.</p>
                </div>
                <a class="btn btn-sm btn-outline-success" href="<?= $baseUrl ?>/reports/list.php">View reports</a>
            </div>
            <?php if (!$urgentReports): ?>
                <p class="text-secondary mb-0">There are no active emergencies.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table align-middle mb-0">
                        <thead><tr><th>Tracking ID</th><th>Request details</th><th>Location</th><th>Affected</th><th>Priority estimate</th><th>Road</th><th>Actions</th></tr></thead>
                        <tbody>
                            <?php foreach ($urgentReports as $report): ?>
                                <tr>
                                    <td class="fw-semibold"><?= esc((string) $report['report_reference']) ?><?php if ((int) $report['is_simulated'] === 1): ?><div><span class="badge text-bg-warning">Demo</span></div><?php endif; ?></td>
                                    <td>
                                        <strong><?= esc((string) $report['contact_name']) ?></strong>
                                        <div class="small text-secondary"><?= esc((string) $report['contact_phone']) ?></div>
                                        <div><?= esc((string) $report['disaster_type']) ?> · <?= esc((string) $report['status']) ?></div>
                                        <div class="small text-secondary"><?= esc(function_exists('mb_substr') ? mb_substr((string) $report['help_needed'], 0, 180) : substr((string) $report['help_needed'], 0, 180)) ?></div>
                                    </td>
                                    <td><?= esc(implode(', ', array_filter([$report['district'], $report['municipality'], $report['exact_location']]))) ?></td>
                                    <td><?= number_format((int) $report['affected_people']) ?></td>
                                    <td><?= esc((string) $report['estimated_level']) ?><div class="small text-secondary"><?= (int) $report['estimated_score'] ?>/100 · <?= esc((string) $report['estimated_explanation']) ?></div></td>
                                    <td><?= esc((string) $report['road_accessibility']) ?></td>
                                    <td class="text-nowrap">
                                        <a class="btn btn-sm btn-outline-success" href="<?= $baseUrl ?>/resources/allocate.php?report_id=<?= (int) $report['id'] ?>">Allocate</a>
                                        <a class="btn btn-sm btn-outline-secondary" href="<?= $baseUrl ?>/ai/response-plan.php?report_id=<?= (int) $report['id'] ?>">Plan</a>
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
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
    (function () {
        const reports = <?= json_encode($markers, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?>;
        const map = L.map('commandMap').setView([28.2, 84.1], 7);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 19,
            attribution: '&copy; OpenStreetMap contributors'
        }).addTo(map);
        const points = [];
        reports.forEach(function (report) {
            const point = [report.lat, report.lng];
            points.push(point);
            const marker = L.circleMarker(point, {
                radius: 8,
                color: report.demo ? '#c47a00' : (report.priority === 'Critical' || report.road === 'Blocked' ? '#b42318' : '#16744b'),
                fillOpacity: 0.8
            }).addTo(map);
            const popup = document.createElement('div');
            const title = document.createElement('strong');
            title.textContent = report.reference + ' · ' + report.type;
            const location = document.createElement('div');
            location.textContent = report.location;
            const priority = document.createElement('div');
            priority.textContent = (report.demo ? 'DEMO · ' : '')
                + 'Priority: ' + report.priority + ' · Road: ' + report.road;
            popup.append(title, location, priority);
            marker.bindPopup(popup);
        });
        if (points.length) {
            map.fitBounds(points, { padding: [24, 24], maxZoom: 12 });
        }
    }());
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
