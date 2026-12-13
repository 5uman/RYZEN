<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

$pageTitle = 'Find Nearby Help | RescueMind';
$facilities = [];
$pageError = '';
$facilityTypes = [
    'Hospital',
    'Emergency shelter',
    'Food distribution centre',
    'Drinking water point',
    'Medical supply centre',
];

try {
    $facilities = databaseConnection()->query(
        'SELECT id, name, facility_type, address, district, contact_phone,
                latitude, longitude, source_name, is_verified, is_simulated
         FROM help_facilities
         WHERE is_verified = 1 OR is_simulated = 1
         ORDER BY is_simulated, facility_type, name'
    )->fetchAll();
} catch (Throwable $exception) {
    error_log('Nearby help facilities error: ' . $exception->getMessage());
    $pageError = 'Help facility locations could not be loaded.';
}

$mapFacilities = array_map(
    static fn(array $facility): array => [
        'id' => (int) $facility['id'],
        'name' => (string) $facility['name'],
        'type' => (string) $facility['facility_type'],
        'address' => (string) $facility['address'],
        'district' => (string) $facility['district'],
        'phone' => (string) ($facility['contact_phone'] ?? ''),
        'lat' => (float) $facility['latitude'],
        'lng' => (float) $facility['longitude'],
        'source' => (string) ($facility['source_name'] ?? ''),
        'verified' => (int) $facility['is_verified'] === 1,
        'simulated' => (int) $facility['is_simulated'] === 1,
    ],
    $facilities
);
$simulatedCount = count(array_filter(
    $mapFacilities,
    static fn(array $facility): bool => $facility['simulated']
));
$verifiedCount = count(array_filter(
    $mapFacilities,
    static fn(array $facility): bool => $facility['verified'] && !$facility['simulated']
));

require_once __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<main class="section-space">
    <div class="container">
        <div class="mb-4">
            <p class="section-kicker mb-1">Community resources</p>
            <h1 class="h2 mb-2">Find nearby help</h1>
            <p class="text-secondary mb-0">Search verified facilities by district or location. Allow location access to see distances; your coordinates stay in your browser.</p>
        </div>
        <?php if ($pageError !== ''): ?>
            <div class="alert alert-danger"><?= esc($pageError) ?></div>
        <?php elseif ($simulatedCount > 0): ?>
            <div class="alert alert-warning" role="status">
                <?= $simulatedCount ?> simulated demo location<?= $simulatedCount === 1 ? '' : 's' ?> are shown for testing and are not real services. Do not travel to or call a simulated location.
                <?= $verifiedCount ?> verified real facilit<?= $verifiedCount === 1 ? 'y' : 'ies' ?> currently listed.
            </div>
        <?php elseif ($verifiedCount === 0): ?>
            <div class="alert alert-info" role="status">No verified real facilities are available yet. Administrators can add and verify facility records.</div>
        <?php endif; ?>

        <section class="dashboard-card mb-4">
            <div class="row g-3 align-items-end">
                <div class="col-md-6">
                    <label class="form-label" for="facilitySearch">Search by district or location</label>
                    <input class="form-control" id="facilitySearch" type="search" placeholder="For example: Kathmandu or Pokhara">
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="facilityTypeFilter">Facility type</label>
                    <select class="form-select" id="facilityTypeFilter">
                        <option value="">All facility types</option>
                        <?php foreach ($facilityTypes as $type): ?>
                            <option value="<?= esc($type) ?>"><?= esc($type) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <button class="btn btn-outline-success w-100" id="useMyLocation" type="button"><i class="bi bi-crosshair me-2"></i>Use my location</button>
                </div>
            </div>
            <p id="nearbyLocationStatus" class="form-text mt-3 mb-0" role="status">Location is not being accessed. Enable it to calculate distances.</p>
        </section>

        <?php if ($pageError === ''): ?>
            <div class="row g-4">
                <div class="col-xl-7">
                    <section class="dashboard-card">
                        <h2 class="h5">Facility map</h2>
                        <div id="nearbyHelpMap" class="nearby-help-map" aria-label="Map of verified and simulated help facilities"></div>
                        <p class="small text-secondary mt-2 mb-0">Verified facilities and simulated demo points have distinct markers. Map tiles are provided by OpenStreetMap.</p>
                    </section>
                </div>
                <div class="col-xl-5">
                    <section class="dashboard-card">
                        <div class="d-flex justify-content-between align-items-center gap-2 mb-3">
                            <h2 class="h5 mb-0">Facilities</h2>
                            <span id="facilityResultCount" class="small text-secondary" aria-live="polite"></span>
                        </div>
                        <div id="facilityResults" class="nearby-help-results"></div>
                    </section>
                </div>
            </div>
        <?php endif; ?>
    </div>
</main>
<?php if ($pageError === ''): ?>
    <script type="application/json" id="nearbyFacilities"><?= json_encode($mapFacilities, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) ?></script>
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
    <script src="<?= $baseUrl ?>/assets/js/nearby-help-map.js"></script>
<?php endif; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
