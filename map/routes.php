<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
requireRole(['Coordinator', 'Admin']);

$pageTitle = 'Rescue Route Intelligence | RescueMind';
$warehouses = [];
$destinations = [];
$closures = [];
$pageError = '';

try {
    $pdo = databaseConnection();
    $warehouses = $pdo->query(
        'SELECT id, name, district, latitude, longitude, is_simulated
         FROM warehouses
         WHERE latitude IS NOT NULL AND longitude IS NOT NULL
         ORDER BY name'
    )->fetchAll();
    $destinations = $pdo->query(
        "SELECT id, report_reference, disaster_type, district, municipality, exact_location,
                latitude, longitude, road_accessibility, priority_level, is_simulated
         FROM emergency_reports
         WHERE status NOT IN ('Resolved', 'Rejected')
           AND latitude IS NOT NULL AND longitude IS NOT NULL
         ORDER BY created_at DESC"
    )->fetchAll();
    $closures = $pdo->query(
        "SELECT id, report_reference, disaster_type, district, municipality, exact_location,
                latitude, longitude, road_accessibility, is_simulated
         FROM emergency_reports
         WHERE status NOT IN ('Resolved', 'Rejected')
           AND road_accessibility IN ('Blocked', 'Limited')
           AND latitude IS NOT NULL AND longitude IS NOT NULL"
    )->fetchAll();
} catch (Throwable $exception) {
    error_log('Rescue route data error: ' . $exception->getMessage());
    $pageError = 'Route data could not be loaded.';
}

require_once __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<main class="app-shell">
    <?php require __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="app-main">
        <div class="mb-4">
            <p class="section-kicker mb-1">Operations</p>
            <h1 class="h2 mb-1">Rescue Route Intelligence</h1>
            <p class="text-secondary mb-0">Compare route options between mapped warehouses and active incidents. Demo records are labeled.</p>
        </div>
        <?php if ($pageError !== ''): ?><div class="alert alert-danger"><?= esc($pageError) ?></div><?php endif; ?>

        <div class="dashboard-card mb-4">
            <form id="routeForm" class="row g-3">
                <div class="col-md-5">
                    <label class="form-label" for="routeOrigin">Starting warehouse</label>
                    <select class="form-select" id="routeOrigin" required>
                        <option value="">Choose warehouse</option>
                        <?php foreach ($warehouses as $warehouse): ?>
                            <option value="<?= (int) $warehouse['id'] ?>" data-lat="<?= esc((string) $warehouse['latitude']) ?>" data-lng="<?= esc((string) $warehouse['longitude']) ?>" data-simulated="<?= (int) $warehouse['is_simulated'] ?>"><?= (int) $warehouse['is_simulated'] === 1 ? '[DEMO] ' : '' ?><?= esc((string) $warehouse['name']) ?> — <?= esc((string) $warehouse['district']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-5">
                    <label class="form-label" for="routeDestination">Emergency destination</label>
                    <select class="form-select" id="routeDestination" required>
                        <option value="">Choose an active report</option>
                        <?php foreach ($destinations as $destination): ?>
                            <option value="<?= (int) $destination['id'] ?>" data-lat="<?= esc((string) $destination['latitude']) ?>" data-lng="<?= esc((string) $destination['longitude']) ?>" data-simulated="<?= (int) $destination['is_simulated'] ?>"><?= (int) $destination['is_simulated'] === 1 ? '[DEMO] ' : '' ?><?= esc((string) $destination['report_reference']) ?> — <?= esc((string) $destination['disaster_type']) ?>, <?= esc((string) $destination['district']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2 d-flex align-items-end">
                    <button class="btn btn-success w-100" type="submit">Find routes</button>
                </div>
            </form>
            <?php if (!$warehouses || !$destinations): ?>
                <div class="alert alert-warning mt-3 mb-0">
                    Route planning needs at least one geocoded warehouse and one active incident with coordinates.
                </div>
            <?php endif; ?>
        </div>

        <div class="dashboard-card">
            <div id="routeMap" style="height: 520px; border-radius: 12px;" aria-label="Map showing road conditions and route options"></div>
            <div id="routeResults" class="mt-3" aria-live="polite">
                <p class="text-secondary mb-0">Choose an origin and destination to compare available routes.</p>
            </div>
            <p class="small text-secondary mt-3 mb-0">Finding routes sends the selected warehouse and incident coordinates to the public OSRM routing service. Live and demo locations cannot be mixed. Alternatives are ranked to reduce proximity to reported blockages, but the service cannot guarantee they are avoided. Confirm conditions before dispatch. Map tiles are from OpenStreetMap.</p>
        </div>
    </div>
</main>
<script type="application/json" id="roadClosures"><?= json_encode($closures, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?></script>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script src="<?= $baseUrl ?>/assets/js/route-intelligence.js"></script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
