<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/incident_priority.php';
requireRole(['Citizen']);

$pageTitle = 'Report Emergency | RescueMind';
$errors = [];
$contactName = (string) ($_SESSION['user']['full_name'] ?? '');
$contactPhone = '';
$reportType = '';
$district = '';
$municipality = '';
$exactLocation = '';
$latitude = '';
$longitude = '';
$helpNeeded = '';
$description = '';
$roadAccessibility = 'Unknown';
$reportConfirmation = null;
$reportCounts = [
    'affected_people' => 0,
    'injured_people' => 0,
    'missing_people' => 0,
    'evacuation_needed' => 0,
    'food_requirements' => 0,
    'water_requirements' => 0,
    'medical_requirements' => 0,
    'shelter_requirements' => 0,
    'vulnerable_households' => 0,
];

if (isset($_SESSION['report_success'])) {
    $storedConfirmation = $_SESSION['report_success'];
    $reportConfirmation = is_array($storedConfirmation)
        ? $storedConfirmation
        : ['message' => (string) $storedConfirmation];
    unset($_SESSION['report_success']);
}

$postString = static fn(string $key): string =>
    is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $contactName = $postString('contact_name');
    $contactPhone = $postString('contact_phone');
    $reportType = $postString('disaster_type');
    $district = $postString('district');
    $municipality = $postString('municipality');
    $exactLocation = $postString('exact_location');
    $latitude = $postString('latitude');
    $longitude = $postString('longitude');
    $helpNeeded = $postString('help_needed');
    $description = $postString('description');
    $roadAccessibility = $postString('road_accessibility');
    foreach (array_keys($reportCounts) as $field) {
        $rawCount = $postString($field);
        $count = filter_var($rawCount, FILTER_VALIDATE_INT);
        if ($count === false || $count < 0 || $count > 1000000) {
            $errors[] = 'Enter whole-number emergency needs from 0 to 1,000,000.';
            break;
        }
        $reportCounts[$field] = $count;
    }

    $types = ['Flood', 'Landslide', 'Earthquake', 'Fire', 'Storm', 'Other'];
    if (!verifyCsrfToken()) {
        $errors[] = 'Your session expired. Please refresh and try again.';
    }
    $contactNameLength = function_exists('mb_strlen') ? mb_strlen($contactName, 'UTF-8') : strlen($contactName);
    if ($contactNameLength < 2 || $contactNameLength > 150) {
        $errors[] = 'Enter your full name (up to 150 characters).';
    }
    $phoneDigits = preg_replace('/\D+/', '', $contactPhone) ?? '';
    if (
        strlen($contactPhone) > 30
        || !preg_match('/^\+?[0-9][0-9 ()-]*$/', $contactPhone)
        || strlen($phoneDigits) < 7
        || strlen($phoneDigits) > 15
    ) {
        $errors[] = 'Enter a valid mobile number with 7 to 15 digits.';
    }
    if (!in_array($reportType, $types, true)) {
        $errors[] = 'Choose a valid incident type.';
    }
    if ($district === '' || strlen($district) > 100) {
        $errors[] = 'Enter a district (up to 100 characters).';
    }
    if (strlen($municipality) > 100 || strlen($exactLocation) > 150) {
        $errors[] = 'Municipality or specific location is too long.';
    }
    if ($description === '' || strlen($description) > 10000) {
        $errors[] = 'Describe the emergency in 10,000 characters or fewer.';
    }
    if ($helpNeeded === '' || strlen($helpNeeded) > 5000) {
        $errors[] = 'Tell responders what help is needed (up to 5,000 characters).';
    }
    if ($reportCounts['affected_people'] < 1) {
        $errors[] = 'Enter at least one affected person.';
    }
    if (!in_array($roadAccessibility, ['Unknown', 'Clear', 'Limited', 'Blocked'], true)) {
        $errors[] = 'Choose a valid road access condition.';
    }

    $hasCoordinates = $latitude !== '' || $longitude !== '';
    if ($hasCoordinates && (
        $latitude === ''
        || $longitude === ''
        || !is_numeric($latitude)
        || !is_numeric($longitude)
        || (float) $latitude < -90
        || (float) $latitude > 90
        || (float) $longitude < -180
        || (float) $longitude > 180
    )) {
        $errors[] = 'Enter valid latitude and longitude values, or leave both blank.';
    }

    if (!$errors) {
        try {
            $priority = calculateIncidentPriority($reportCounts + [
                'road_accessibility' => $roadAccessibility,
            ]);
            $pdo = databaseConnection();
            $trackingId = 'RM-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(8)));
            if (tableExists('disaster_reports')) {
                $table = 'disaster_reports';
                $columns = tableColumns($table);
                $location = implode(', ', array_filter(
                    [$district, $municipality, $exactLocation],
                    static fn(string $part): bool => $part !== ''
                ));
                if (strlen($location) > 255) {
                    $errors[] = 'The combined incident location is too long.';
                } else {
                    $data = [
                        'report_code' => $trackingId,
                        'user_id' => (int) $_SESSION['user_id'],
                        'contact_name' => $contactName,
                        'contact_phone' => $contactPhone,
                        'disaster_type' => $reportType,
                        'location' => $location,
                        'latitude' => $latitude === '' ? null : $latitude,
                        'longitude' => $longitude === '' ? null : $longitude,
                        'affected_people' => $reportCounts['affected_people'],
                        'help_needed' => $helpNeeded,
                        'description' => $description,
                        'severity' => $priority['level'] === 'Moderate' ? 'Medium' : $priority['level'],
                        'status' => 'Pending',
                    ];
                }
            } elseif (tableExists('emergency_reports')) {
                $table = 'emergency_reports';
                $columns = tableColumns($table);
                $data = [
                    'report_reference' => $trackingId,
                    'submitted_by' => (int) $_SESSION['user_id'],
                    'contact_name' => $contactName,
                    'contact_phone' => $contactPhone,
                    'disaster_type' => $reportType,
                    'district' => $district,
                    'municipality' => $municipality === '' ? null : $municipality,
                    'exact_location' => $exactLocation === '' ? null : $exactLocation,
                    'latitude' => $latitude === '' ? null : $latitude,
                    'longitude' => $longitude === '' ? null : $longitude,
                    ...$reportCounts,
                    'help_needed' => $helpNeeded,
                    'road_accessibility' => $roadAccessibility,
                    'priority_level' => $priority['level'],
                    'priority_score' => $priority['score'],
                    'priority_explanation' => $priority['explanation'],
                    'description' => $description,
                    'status' => 'Submitted',
                    'is_simulated' => 0,
                ];
            } else {
                throw new RuntimeException('No supported emergency reports table exists.');
            }

            if (!$errors) {
                $data = array_intersect_key($data, $columns);
                $requiredColumns = $table === 'disaster_reports'
                    ? ['report_code', 'user_id', 'contact_name', 'contact_phone', 'disaster_type', 'location', 'affected_people', 'help_needed', 'description', 'status']
                    : ['report_reference', 'submitted_by', 'contact_name', 'contact_phone', 'disaster_type', 'district', 'affected_people', 'help_needed', 'description', 'status'];
                foreach ($requiredColumns as $column) {
                    if (!array_key_exists($column, $data)) {
                        throw new RuntimeException("Required report column is missing: {$column}");
                    }
                }

                $columnSql = implode(', ', array_map(
                    static fn(string $column): string => '`' . $column . '`',
                    array_keys($data)
                ));
                $placeholderSql = implode(', ', array_map(
                    static fn(string $column): string => ':' . $column,
                    array_keys($data)
                ));
                $stmt = $pdo->prepare("INSERT INTO `{$table}` ({$columnSql}) VALUES ({$placeholderSql})");
                $stmt->execute($data);

                $referenceColumn = $table === 'disaster_reports' ? 'report_code' : 'report_reference';
                $_SESSION['report_success'] = [
                    'reference' => $data[$referenceColumn],
                    'status' => $data['status'],
                    'priority' => $priority['level'],
                    'priority_score' => $priority['score'],
                ];
                header('Location: /rescuemind/reports/create.php');
                exit;
            }
        } catch (Throwable $exception) {
            error_log('Emergency report submission error: ' . $exception->getMessage());
            $errors[] = 'Your report could not be submitted. Please try again.';
        }
    }
}

require_once __DIR__ . '/../includes/header.php';
?>
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<main class="section-space">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-lg-8">
                <div class="feature-card">
                    <p class="section-kicker">Emergency response</p>
                    <h1 class="h2">Report an emergency</h1>
                    <p class="text-secondary">Share where the incident is and what help is needed. If someone is in immediate danger, contact local emergency services first.</p>

                    <?php if ($reportConfirmation !== null): ?>
                        <div class="alert alert-success alert-status" role="status">
                            <h2 class="h5">Emergency request submitted</h2>
                            <?php if (!empty($reportConfirmation['reference'])): ?>
                                <p class="mb-1">Tracking ID: <code class="fs-6"><?= esc((string) $reportConfirmation['reference']) ?></code></p>
                                <p class="mb-2">Status: <?= esc((string) ($reportConfirmation['status'] ?? 'Submitted')) ?> · Priority estimate: <?= esc((string) ($reportConfirmation['priority'] ?? 'Unassessed')) ?> (<?= (int) ($reportConfirmation['priority_score'] ?? 0) ?>/100)</p>
                                <a class="btn btn-sm btn-success" href="<?= $baseUrl ?>/reports/list.php">Track request status</a>
                            <?php else: ?>
                                <p class="mb-0"><?= esc((string) ($reportConfirmation['message'] ?? 'Your request was submitted.')) ?></p>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <?php foreach ($errors as $error): ?>
                        <div class="alert alert-danger alert-status"><?= esc($error) ?></div>
                    <?php endforeach; ?>

                    <form method="post" class="mt-4">
                        <?= csrfField() ?>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label" for="contactName">Full name</label>
                                <input class="form-control" id="contactName" name="contact_name" autocomplete="name" maxlength="150" value="<?= esc($contactName) ?>" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label" for="contactPhone">Mobile number</label>
                                <input class="form-control" type="tel" id="contactPhone" name="contact_phone" autocomplete="tel" inputmode="tel" maxlength="30" placeholder="+977 98XXXXXXXX" value="<?= esc($contactPhone) ?>" required>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="disasterType">Incident type</label>
                            <select class="form-select" id="disasterType" name="disaster_type" required>
                                <option value="">Select an incident type</option>
                                <?php foreach (['Flood', 'Landslide', 'Earthquake', 'Fire', 'Storm', 'Other'] as $type): ?>
                                    <option value="<?= esc($type) ?>" <?= $reportType === $type ? 'selected' : '' ?>><?= esc($type) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap mb-2">
                                <div>
                                    <label class="form-label mb-1" for="requestLocationMap">Current location</label>
                                    <div class="form-text mt-0">Tap the map to place a pin, or use your device location.</div>
                                </div>
                                <button class="btn btn-sm btn-outline-success" type="button" id="useCurrentLocation">
                                    <i class="bi bi-crosshair me-1"></i>Use my location
                                </button>
                            </div>
                            <div id="requestLocationMap" class="request-location-map" role="application" aria-label="Map for choosing the emergency location"></div>
                            <p id="locationStatus" class="form-text mt-2 mb-0" role="status">No map pin selected. You can still provide the district and a landmark.</p>
                            <input type="hidden" id="latitude" name="latitude" value="<?= esc($latitude) ?>">
                            <input type="hidden" id="longitude" name="longitude" value="<?= esc($longitude) ?>">
                        </div>
                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <label class="form-label" for="district">District</label>
                                <input class="form-control" id="district" name="district" maxlength="100" value="<?= esc($district) ?>" required>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label" for="municipality">Municipality / rural municipality</label>
                                <input class="form-control" id="municipality" name="municipality" maxlength="100" value="<?= esc($municipality) ?>">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label" for="exactLocation">Specific location</label>
                                <input class="form-control" id="exactLocation" name="exact_location" maxlength="150" value="<?= esc($exactLocation) ?>" placeholder="Ward, street, landmark">
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="affectedPeople">Number of affected people</label>
                            <input class="form-control" type="number" id="affectedPeople" name="affected_people" min="1" max="1000000" step="1" value="<?= $reportCounts['affected_people'] > 0 ? (int) $reportCounts['affected_people'] : '' ?>" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="helpNeeded">Help needed</label>
                            <textarea class="form-control" id="helpNeeded" name="help_needed" rows="3" maxlength="5000" placeholder="For example: first aid, evacuation, food, clean water" required><?= esc($helpNeeded) ?></textarea>
                        </div>
                        <details class="mb-4">
                            <summary class="fw-semibold">Additional details for responders (optional)</summary>
                            <p class="small text-secondary mt-2">These details help coordinators estimate urgency and available resources.</p>
                            <div class="mb-3">
                                <label class="form-label" for="roadAccessibility">Road access</label>
                                <select class="form-select" id="roadAccessibility" name="road_accessibility">
                                    <?php foreach (['Unknown', 'Clear', 'Limited', 'Blocked'] as $roadOption): ?>
                                        <option value="<?= esc($roadOption) ?>" <?= $roadAccessibility === $roadOption ? 'selected' : '' ?>><?= esc($roadOption) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="row">
                                <?php foreach ([
                                    'injured_people' => 'People injured',
                                    'missing_people' => 'People missing',
                                    'evacuation_needed' => 'People needing evacuation',
                                    'vulnerable_households' => 'Vulnerable households',
                                    'food_requirements' => 'Food units needed',
                                    'water_requirements' => 'Water units needed',
                                    'medical_requirements' => 'Medical units needed',
                                    'shelter_requirements' => 'Shelter units needed',
                                ] as $field => $label): ?>
                                    <div class="col-md-4 mb-3">
                                        <label class="form-label" for="<?= esc($field) ?>"><?= esc($label) ?></label>
                                        <input class="form-control" type="number" id="<?= esc($field) ?>" name="<?= esc($field) ?>" min="0" max="1000000" step="1" value="<?= (int) $reportCounts[$field] ?>">
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </details>
                        <div class="mb-4">
                            <label class="form-label" for="description">Describe what happened</label>
                            <textarea class="form-control" id="description" name="description" rows="5" maxlength="10000" required><?= esc($description) ?></textarea>
                        </div>
                        <button class="btn btn-success w-100" type="submit"><i class="bi bi-send me-2"></i>Submit emergency request</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</main>
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script src="<?= $baseUrl ?>/assets/js/emergency-request-map.js"></script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
