<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/incident_priority.php';
requireRole(['Citizen']);

$pageTitle = 'Report Emergency | RescueMind';
$errors = [];
$reportType = '';
$district = '';
$municipality = '';
$exactLocation = '';
$latitude = '';
$longitude = '';
$description = '';
$roadAccessibility = 'Unknown';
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
    $reportSuccess = (string) $_SESSION['report_success'];
    unset($_SESSION['report_success']);
}

$postString = static fn(string $key): string =>
    is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $reportType = $postString('disaster_type');
    $district = $postString('district');
    $municipality = $postString('municipality');
    $exactLocation = $postString('exact_location');
    $latitude = $postString('latitude');
    $longitude = $postString('longitude');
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
                        'report_code' => 'RM-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(4))),
                        'user_id' => (int) $_SESSION['user_id'],
                        'disaster_type' => $reportType,
                        'location' => $location,
                        'latitude' => $latitude === '' ? null : $latitude,
                        'longitude' => $longitude === '' ? null : $longitude,
                        'description' => $description,
                        'severity' => $priority['level'] === 'Moderate' ? 'Medium' : $priority['level'],
                    ];
                }
            } elseif (tableExists('emergency_reports')) {
                $table = 'emergency_reports';
                $columns = tableColumns($table);
                $data = [
                    'report_reference' => 'RM-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(4))),
                    'submitted_by' => (int) $_SESSION['user_id'],
                    'disaster_type' => $reportType,
                    'district' => $district,
                    'municipality' => $municipality === '' ? null : $municipality,
                    'exact_location' => $exactLocation === '' ? null : $exactLocation,
                    'latitude' => $latitude === '' ? null : $latitude,
                    'longitude' => $longitude === '' ? null : $longitude,
                    ...$reportCounts,
                    'road_accessibility' => $roadAccessibility,
                    'priority_level' => $priority['level'],
                    'priority_score' => $priority['score'],
                    'priority_explanation' => $priority['explanation'],
                    'description' => $description,
                ];
            } else {
                throw new RuntimeException('No supported emergency reports table exists.');
            }

            if (!$errors) {
                $data = array_intersect_key($data, $columns);
                $requiredColumns = $table === 'disaster_reports'
                    ? ['report_code', 'user_id', 'disaster_type', 'location', 'description']
                    : ['report_reference', 'disaster_type', 'district'];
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
                $_SESSION['report_success'] = 'Your emergency report was submitted. Reference: '
                    . $data[$referenceColumn]
                    . ' | Automated priority: ' . $priority['level'] . ' (' . $priority['score'] . '/100).';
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
<main class="section-space">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-lg-8">
                <div class="feature-card">
                    <p class="section-kicker">Emergency response</p>
                    <h1 class="h2">Report an emergency</h1>
                    <p class="text-secondary">Share where the incident is and what help is needed. If someone is in immediate danger, contact local emergency services first.</p>

                    <?php if (!empty($reportSuccess)): ?>
                        <div class="alert alert-success alert-status"><?= esc($reportSuccess) ?></div>
                    <?php endif; ?>
                    <?php foreach ($errors as $error): ?>
                        <div class="alert alert-danger alert-status"><?= esc($error) ?></div>
                    <?php endforeach; ?>

                    <form method="post" class="mt-4">
                        <?= csrfField() ?>
                        <div class="mb-3">
                            <label class="form-label" for="disasterType">Incident type</label>
                            <select class="form-select" id="disasterType" name="disaster_type" required>
                                <option value="">Select an incident type</option>
                                <?php foreach (['Flood', 'Landslide', 'Earthquake', 'Fire', 'Storm', 'Other'] as $type): ?>
                                    <option value="<?= esc($type) ?>" <?= $reportType === $type ? 'selected' : '' ?>><?= esc($type) ?></option>
                                <?php endforeach; ?>
                            </select>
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
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label" for="latitude">Latitude (optional)</label>
                                <input class="form-control" type="number" step="any" min="-90" max="90" id="latitude" name="latitude" value="<?= esc($latitude) ?>">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label" for="longitude">Longitude (optional)</label>
                                <input class="form-control" type="number" step="any" min="-180" max="180" id="longitude" name="longitude" value="<?= esc($longitude) ?>">
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="roadAccessibility">Road access</label>
                            <select class="form-select" id="roadAccessibility" name="road_accessibility">
                                <?php foreach (['Unknown', 'Clear', 'Limited', 'Blocked'] as $roadOption): ?>
                                    <option value="<?= esc($roadOption) ?>" <?= $roadAccessibility === $roadOption ? 'selected' : '' ?>><?= esc($roadOption) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text">Report blocked or limited access so responders can review routes.</div>
                        </div>
                        <h2 class="h5 mt-4">People and essential needs</h2>
                        <p class="small text-secondary">These details help calculate an initial urgency estimate. A coordinator reviews every priority.</p>
                        <div class="row">
                            <?php foreach ([
                                'affected_people' => 'People affected',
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
                        <div class="mb-4">
                            <label class="form-label" for="description">What happened and what help is needed?</label>
                            <textarea class="form-control" id="description" name="description" rows="5" maxlength="10000" required><?= esc($description) ?></textarea>
                        </div>
                        <button class="btn btn-success" type="submit"><i class="bi bi-send me-2"></i>Submit emergency report</button>
                        <a class="btn btn-outline-secondary ms-2" href="<?= $baseUrl ?>/dashboard/index.php">Cancel</a>
                    </form>
                </div>
            </div>
        </div>
    </div>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
