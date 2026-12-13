<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
requireRole(['Admin']);

$pageTitle = 'Manage Help Facilities | RescueMind';
$errors = [];
$success = '';
$pageError = '';
$facilityTypes = [
    'Hospital',
    'Emergency shelter',
    'Food distribution centre',
    'Drinking water point',
    'Medical supply centre',
];
$facility = [
    'id' => 0,
    'name' => '',
    'facility_type' => '',
    'address' => '',
    'district' => '',
    'contact_phone' => '',
    'latitude' => '',
    'longitude' => '',
    'source_name' => '',
    'source_url' => '',
    'is_verified' => 0,
    'is_simulated' => 0,
];
$pdo = databaseConnection();

if (isset($_SESSION['admin_facilities_success'])) {
    $success = (string) $_SESSION['admin_facilities_success'];
    unset($_SESSION['admin_facilities_success']);
}

$editId = filter_var($_GET['edit'] ?? null, FILTER_VALIDATE_INT);
if ($editId) {
    try {
        $edit = $pdo->prepare('SELECT * FROM help_facilities WHERE id = :id LIMIT 1');
        $edit->execute(['id' => $editId]);
        $loadedFacility = $edit->fetch();
        if ($loadedFacility) {
            $facility = array_merge($facility, $loadedFacility);
        } else {
            $errors[] = 'That facility could not be found.';
        }
    } catch (Throwable $exception) {
        error_log('Help facility edit load error: ' . $exception->getMessage());
        $errors[] = 'Facility information could not be loaded.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $facilityId = filter_var($_POST['facility_id'] ?? 0, FILTER_VALIDATE_INT);
    $facility = [
        'id' => (int) ($facilityId ?: 0),
        'name' => is_string($_POST['name'] ?? null) ? trim($_POST['name']) : '',
        'facility_type' => is_string($_POST['facility_type'] ?? null) ? trim($_POST['facility_type']) : '',
        'address' => is_string($_POST['address'] ?? null) ? trim($_POST['address']) : '',
        'district' => is_string($_POST['district'] ?? null) ? trim($_POST['district']) : '',
        'contact_phone' => is_string($_POST['contact_phone'] ?? null) ? trim($_POST['contact_phone']) : '',
        'latitude' => is_string($_POST['latitude'] ?? null) ? trim($_POST['latitude']) : '',
        'longitude' => is_string($_POST['longitude'] ?? null) ? trim($_POST['longitude']) : '',
        'source_name' => is_string($_POST['source_name'] ?? null) ? trim($_POST['source_name']) : '',
        'source_url' => is_string($_POST['source_url'] ?? null) ? trim($_POST['source_url']) : '',
        'is_verified' => isset($_POST['is_verified']) && $_POST['is_verified'] === '1' ? 1 : 0,
        'is_simulated' => isset($_POST['is_simulated']) && $_POST['is_simulated'] === '1' ? 1 : 0,
    ];
    $phoneDigits = preg_replace('/\D+/', '', $facility['contact_phone']) ?? '';
    $hasCoordinates = $facility['latitude'] !== '' || $facility['longitude'] !== '';

    if (!verifyCsrfToken()) {
        $errors[] = 'Your session expired. Please refresh and try again.';
    }
    if ($facilityId === false || $facilityId < 0) {
        $errors[] = 'Choose a valid facility record.';
    }
    if ($facility['name'] === '' || strlen($facility['name']) > 150) {
        $errors[] = 'Enter a facility name up to 150 characters.';
    }
    if (!in_array($facility['facility_type'], $facilityTypes, true)) {
        $errors[] = 'Choose a valid facility type.';
    }
    if ($facility['address'] === '' || strlen($facility['address']) > 255) {
        $errors[] = 'Enter an address up to 255 characters.';
    }
    if ($facility['district'] === '' || strlen($facility['district']) > 100) {
        $errors[] = 'Enter a district up to 100 characters.';
    }
    if (
        strlen($facility['contact_phone']) > 30
        || ($facility['contact_phone'] !== '' && (
            !preg_match('/^\+?[0-9][0-9 ()-]*$/', $facility['contact_phone'])
            || strlen($phoneDigits) < 7
            || strlen($phoneDigits) > 15
        ))
    ) {
        $errors[] = 'Enter a valid contact number, or leave it blank.';
    }
    if ($hasCoordinates && (
        $facility['latitude'] === ''
        || $facility['longitude'] === ''
        || !is_numeric($facility['latitude'])
        || !is_numeric($facility['longitude'])
        || (float) $facility['latitude'] < -90
        || (float) $facility['latitude'] > 90
        || (float) $facility['longitude'] < -180
        || (float) $facility['longitude'] > 180
    )) {
        $errors[] = 'Enter valid latitude and longitude coordinates.';
    } elseif (!$hasCoordinates) {
        $errors[] = 'Enter the facility coordinates so it can be shown on the map.';
    }
    if (strlen($facility['source_name']) > 150 || strlen($facility['source_url']) > 500) {
        $errors[] = 'The source name or URL is too long.';
    }
    if ($facility['source_url'] !== '') {
        $sourceUrl = filter_var($facility['source_url'], FILTER_VALIDATE_URL);
        if (!$sourceUrl || !in_array(strtolower((string) parse_url($sourceUrl, PHP_URL_SCHEME)), ['http', 'https'], true)) {
            $errors[] = 'Enter a valid HTTP or HTTPS source URL.';
        }
    }
    if ($facility['is_verified'] === 1 && $facility['source_name'] === '') {
        $errors[] = 'Name the authoritative source before marking a facility verified.';
    }
    if ($facility['is_verified'] === 1 && $facility['is_simulated'] === 1) {
        $errors[] = 'A simulated facility cannot be marked verified.';
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();
            $values = [
                'name' => $facility['name'],
                'facility_type' => $facility['facility_type'],
                'address' => $facility['address'],
                'district' => $facility['district'],
                'contact_phone' => $facility['contact_phone'] === '' ? null : $facility['contact_phone'],
                'latitude' => $facility['latitude'],
                'longitude' => $facility['longitude'],
                'source_name' => $facility['source_name'] === '' ? null : $facility['source_name'],
                'source_url' => $facility['source_url'] === '' ? null : $facility['source_url'],
                'is_verified' => $facility['is_verified'],
                'is_simulated' => $facility['is_simulated'],
            ];
            if ($facility['id'] > 0) {
                $exists = $pdo->prepare('SELECT id FROM help_facilities WHERE id = :id FOR UPDATE');
                $exists->execute(['id' => $facility['id']]);
                if (!$exists->fetchColumn()) {
                    $errors[] = 'That facility no longer exists.';
                } else {
                    $values['id'] = $facility['id'];
                    $save = $pdo->prepare(
                        'UPDATE help_facilities
                         SET name = :name, facility_type = :facility_type, address = :address,
                             district = :district, contact_phone = :contact_phone,
                             latitude = :latitude, longitude = :longitude, source_name = :source_name,
                             source_url = :source_url, is_verified = :is_verified, is_simulated = :is_simulated
                         WHERE id = :id'
                    );
                    $save->execute($values);
                    $facilityId = $facility['id'];
                }
            } else {
                $save = $pdo->prepare(
                    'INSERT INTO help_facilities
                     (name, facility_type, address, district, contact_phone, latitude, longitude,
                      source_name, source_url, is_verified, is_simulated)
                     VALUES
                     (:name, :facility_type, :address, :district, :contact_phone, :latitude, :longitude,
                      :source_name, :source_url, :is_verified, :is_simulated)'
                );
                $save->execute($values);
                $facilityId = (int) $pdo->lastInsertId();
            }

            if (!$errors && tableExists('audit_logs')) {
                $audit = $pdo->prepare(
                    'INSERT INTO audit_logs (user_id, action, entity_type, entity_id, details, ip_address)
                     VALUES (:user_id, :action, :entity_type, :entity_id, :details, :ip_address)'
                );
                $audit->execute([
                    'user_id' => (int) $_SESSION['user_id'],
                    'action' => $facility['id'] > 0 ? 'admin.facility.updated' : 'admin.facility.created',
                    'entity_type' => 'help_facility',
                    'entity_id' => $facilityId,
                    'details' => json_encode([
                        'facility_type' => $facility['facility_type'],
                        'is_verified' => $facility['is_verified'],
                        'is_simulated' => $facility['is_simulated'],
                    ], JSON_THROW_ON_ERROR),
                    'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
                ]);
            }

            if ($errors) {
                $pdo->rollBack();
            } else {
                $pdo->commit();
                $_SESSION['admin_facilities_success'] = 'Help facility saved.';
                header('Location: /rescuemind/admin/facilities.php');
                exit;
            }
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Help facility save error: ' . $exception->getMessage());
            $errors[] = 'Facility details could not be saved.';
        }
    }
}

try {
    $facilities = $pdo->query(
        'SELECT * FROM help_facilities ORDER BY is_simulated, is_verified DESC, district, name'
    )->fetchAll();
} catch (Throwable $exception) {
    error_log('Help facility list error: ' . $exception->getMessage());
    $facilities = [];
    $pageError = 'Help facilities could not be loaded.';
}

require_once __DIR__ . '/../includes/header.php';
?>
<main class="app-shell">
    <?php require __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="app-main">
        <div class="mb-4">
            <p class="section-kicker mb-1">Administration</p>
            <h1 class="h2 mb-1">Manage help facilities</h1>
            <p class="text-secondary mb-0">Only records verified against a named source or clearly labeled demo locations are shown to the public.</p>
        </div>
        <?php if ($success !== ''): ?><div class="alert alert-success" role="status"><?= esc($success) ?></div><?php endif; ?>
        <?php foreach ($errors as $error): ?><div class="alert alert-danger" role="alert"><?= esc($error) ?></div><?php endforeach; ?>
        <?php if ($pageError !== ''): ?><div class="alert alert-danger"><?= esc($pageError) ?></div><?php endif; ?>

        <section class="dashboard-card mb-4">
            <h2 class="h5"><?= (int) $facility['id'] > 0 ? 'Edit facility' : 'Add facility' ?></h2>
            <form method="post" class="row g-3">
                <?= csrfField() ?>
                <input type="hidden" name="facility_id" value="<?= (int) $facility['id'] ?>">
                <div class="col-md-6">
                    <label class="form-label" for="facilityName">Facility name</label>
                    <input class="form-control" id="facilityName" name="name" maxlength="150" value="<?= esc((string) $facility['name']) ?>" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="facilityType">Facility type</label>
                    <select class="form-select" id="facilityType" name="facility_type" required>
                        <option value="">Choose a type</option>
                        <?php foreach ($facilityTypes as $type): ?>
                            <option value="<?= esc($type) ?>" <?= $facility['facility_type'] === $type ? 'selected' : '' ?>><?= esc($type) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-8">
                    <label class="form-label" for="facilityAddress">Address</label>
                    <input class="form-control" id="facilityAddress" name="address" maxlength="255" value="<?= esc((string) $facility['address']) ?>" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="facilityDistrict">District</label>
                    <input class="form-control" id="facilityDistrict" name="district" maxlength="100" value="<?= esc((string) $facility['district']) ?>" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="facilityPhone">Contact number <span class="text-secondary">(optional)</span></label>
                    <input class="form-control" id="facilityPhone" name="contact_phone" type="tel" maxlength="30" value="<?= esc((string) ($facility['contact_phone'] ?? '')) ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="facilityLatitude">Latitude</label>
                    <input class="form-control" id="facilityLatitude" name="latitude" type="number" step="any" min="-90" max="90" value="<?= esc((string) $facility['latitude']) ?>" required>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="facilityLongitude">Longitude</label>
                    <input class="form-control" id="facilityLongitude" name="longitude" type="number" step="any" min="-180" max="180" value="<?= esc((string) $facility['longitude']) ?>" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="facilitySource">Verification source name</label>
                    <input class="form-control" id="facilitySource" name="source_name" maxlength="150" value="<?= esc((string) ($facility['source_name'] ?? '')) ?>" placeholder="District health office, official directory, etc.">
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="facilitySourceUrl">Source URL <span class="text-secondary">(optional)</span></label>
                    <input class="form-control" id="facilitySourceUrl" name="source_url" type="url" maxlength="500" value="<?= esc((string) ($facility['source_url'] ?? '')) ?>">
                </div>
                <div class="col-12 d-flex flex-wrap gap-4">
                    <div class="form-check">
                        <input class="form-check-input" id="facilityVerified" name="is_verified" type="checkbox" value="1" <?= (int) $facility['is_verified'] === 1 ? 'checked' : '' ?>>
                        <label class="form-check-label" for="facilityVerified">Verified against the named source</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" id="facilitySimulated" name="is_simulated" type="checkbox" value="1" <?= (int) $facility['is_simulated'] === 1 ? 'checked' : '' ?>>
                        <label class="form-check-label" for="facilitySimulated">Simulated demo location</label>
                    </div>
                </div>
                <div class="col-12">
                    <button class="btn btn-success" type="submit">Save facility</button>
                    <?php if ((int) $facility['id'] > 0): ?><a class="btn btn-outline-secondary ms-2" href="<?= $baseUrl ?>/admin/facilities.php">Cancel edit</a><?php endif; ?>
                </div>
            </form>
        </section>

        <?php if (!$pageError && !$facilities): ?>
            <div class="dashboard-card"><p class="text-secondary mb-0">No facility records are available.</p></div>
        <?php elseif ($facilities): ?>
            <div class="dashboard-card table-responsive">
                <table class="table align-middle mb-0">
                    <thead><tr><th>Facility</th><th>Type</th><th>Location</th><th>Contact</th><th>Source</th><th>Data status</th><th></th></tr></thead>
                    <tbody>
                        <?php foreach ($facilities as $item): ?>
                            <tr>
                                <td><?= esc((string) $item['name']) ?></td>
                                <td><?= esc((string) $item['facility_type']) ?></td>
                                <td><?= esc((string) $item['address']) ?><div class="small text-secondary"><?= esc((string) $item['district']) ?> · <?= esc((string) $item['latitude']) ?>, <?= esc((string) $item['longitude']) ?></div></td>
                                <td><?= $item['contact_phone'] !== null && $item['contact_phone'] !== '' ? esc((string) $item['contact_phone']) : 'Not listed' ?></td>
                                <td><?= esc((string) ($item['source_name'] ?? 'Not recorded')) ?><?php if ($item['source_url']): ?><div><a class="small" href="<?= esc((string) $item['source_url']) ?>" target="_blank" rel="noopener noreferrer">Source</a></div><?php endif; ?></td>
                                <td>
                                    <?php if ((int) $item['is_simulated'] === 1): ?>
                                        <span class="badge text-bg-warning">Simulated</span>
                                    <?php elseif ((int) $item['is_verified'] === 1): ?>
                                        <span class="badge text-bg-success">Verified</span>
                                    <?php else: ?>
                                        <span class="badge text-bg-secondary">Pending verification</span>
                                    <?php endif; ?>
                                </td>
                                <td><a class="btn btn-sm btn-outline-success" href="<?= $baseUrl ?>/admin/facilities.php?edit=<?= (int) $item['id'] ?>">Edit</a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
