<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
requireRole(['Admin']);

$pageTitle = 'Manage Teams | RescueMind';
$errors = [];
$success = '';
$pageError = '';
$team = [
    'id' => 0,
    'team_name' => '',
    'team_type' => '',
    'skills' => '',
    'vehicle_capacity' => '0',
    'availability_status' => 'Available',
    'latitude' => '',
    'longitude' => '',
];
$statuses = ['Available', 'In mission', 'Unavailable'];
$pdo = databaseConnection();

if (isset($_SESSION['admin_teams_success'])) {
    $success = (string) $_SESSION['admin_teams_success'];
    unset($_SESSION['admin_teams_success']);
}

$editId = filter_var($_GET['edit'] ?? null, FILTER_VALIDATE_INT);
if ($editId) {
    try {
        $edit = $pdo->prepare('SELECT * FROM rescue_teams WHERE id = :id LIMIT 1');
        $edit->execute(['id' => $editId]);
        $loadedTeam = $edit->fetch();
        if ($loadedTeam) {
            $team = array_merge($team, $loadedTeam);
        } else {
            $errors[] = 'That rescue team could not be found.';
        }
    } catch (Throwable $exception) {
        error_log('Admin team edit load error: ' . $exception->getMessage());
        $errors[] = 'Team information could not be loaded.';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $teamId = filter_var($_POST['team_id'] ?? 0, FILTER_VALIDATE_INT);
    $team = [
        'id' => (int) ($teamId ?: 0),
        'team_name' => is_string($_POST['team_name'] ?? null) ? trim($_POST['team_name']) : '',
        'team_type' => is_string($_POST['team_type'] ?? null) ? trim($_POST['team_type']) : '',
        'skills' => is_string($_POST['skills'] ?? null) ? trim($_POST['skills']) : '',
        'vehicle_capacity' => is_string($_POST['vehicle_capacity'] ?? null) ? trim($_POST['vehicle_capacity']) : '',
        'availability_status' => is_string($_POST['availability_status'] ?? null) ? trim($_POST['availability_status']) : '',
        'latitude' => is_string($_POST['latitude'] ?? null) ? trim($_POST['latitude']) : '',
        'longitude' => is_string($_POST['longitude'] ?? null) ? trim($_POST['longitude']) : '',
    ];
    $capacity = filter_var($team['vehicle_capacity'], FILTER_VALIDATE_INT);
    $hasCoordinates = $team['latitude'] !== '' || $team['longitude'] !== '';

    if (!verifyCsrfToken()) {
        $errors[] = 'Your session expired. Please refresh and try again.';
    }
    if ($teamId === false || $teamId < 0) {
        $errors[] = 'Choose a valid team record.';
    }
    if ($team['team_name'] === '' || strlen($team['team_name']) > 150) {
        $errors[] = 'Enter a team name up to 150 characters.';
    }
    if ($team['team_type'] === '' || strlen($team['team_type']) > 80) {
        $errors[] = 'Enter a team type up to 80 characters.';
    }
    if (strlen($team['skills']) > 255) {
        $errors[] = 'Skills must be 255 characters or fewer.';
    }
    if ($capacity === false || $capacity < 0 || $capacity > 100000) {
        $errors[] = 'Vehicle capacity must be a whole number from 0 to 100,000.';
    }
    if (!in_array($team['availability_status'], $statuses, true)) {
        $errors[] = 'Choose a valid team availability status.';
    }
    if ($hasCoordinates && (
        $team['latitude'] === ''
        || $team['longitude'] === ''
        || !is_numeric($team['latitude'])
        || !is_numeric($team['longitude'])
        || (float) $team['latitude'] < -90
        || (float) $team['latitude'] > 90
        || (float) $team['longitude'] < -180
        || (float) $team['longitude'] > 180
    )) {
        $errors[] = 'Enter valid latitude and longitude values, or leave both blank.';
    }

    if (!$errors) {
        try {
            $values = [
                'team_name' => $team['team_name'],
                'team_type' => $team['team_type'],
                'skills' => $team['skills'] === '' ? null : $team['skills'],
                'vehicle_capacity' => $capacity,
                'availability_status' => $team['availability_status'],
                'latitude' => $team['latitude'] === '' ? null : $team['latitude'],
                'longitude' => $team['longitude'] === '' ? null : $team['longitude'],
            ];
            $pdo->beginTransaction();
            if ($team['id'] > 0) {
                $values['id'] = $team['id'];
                $stmt = $pdo->prepare(
                    'UPDATE rescue_teams
                     SET team_name = :team_name, team_type = :team_type, skills = :skills,
                         vehicle_capacity = :vehicle_capacity, availability_status = :availability_status,
                         latitude = :latitude, longitude = :longitude
                     WHERE id = :id'
                );
                $stmt->execute($values);
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO rescue_teams
                     (team_name, team_type, skills, vehicle_capacity, availability_status, latitude, longitude)
                     VALUES (:team_name, :team_type, :skills, :vehicle_capacity, :availability_status, :latitude, :longitude)'
                );
                $stmt->execute($values);
                $teamId = (int) $pdo->lastInsertId();
            }
            if (tableExists('audit_logs')) {
                $audit = $pdo->prepare(
                    'INSERT INTO audit_logs (user_id, action, entity_type, entity_id, details, ip_address)
                     VALUES (:user_id, :action, :entity_type, :entity_id, :details, :ip_address)'
                );
                $audit->execute([
                    'user_id' => (int) $_SESSION['user_id'],
                    'action' => $team['id'] > 0 ? 'admin.team.updated' : 'admin.team.created',
                    'entity_type' => 'rescue_team',
                    'entity_id' => $teamId,
                    'details' => json_encode([
                        'team_name' => $team['team_name'],
                        'team_type' => $team['team_type'],
                        'availability_status' => $team['availability_status'],
                    ], JSON_THROW_ON_ERROR),
                    'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
                ]);
            }
            $pdo->commit();
            $_SESSION['admin_teams_success'] = 'Rescue team saved.';
            header('Location: /rescuemind/admin/teams.php');
            exit;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Admin team save error: ' . $exception->getMessage());
            $errors[] = 'Team details could not be saved.';
        }
    }
}

try {
    $teams = $pdo->query(
        'SELECT t.*, COUNT(m.id) AS member_count
         FROM rescue_teams t
         LEFT JOIN rescue_members m ON m.team_id = t.id
         GROUP BY t.id
         ORDER BY t.team_name'
    )->fetchAll();
} catch (Throwable $exception) {
    error_log('Admin team list error: ' . $exception->getMessage());
    $teams = [];
    $pageError = 'Rescue teams could not be loaded.';
}

require_once __DIR__ . '/../includes/header.php';
?>
<main class="app-shell">
    <?php require __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="app-main">
        <div class="mb-4">
            <p class="section-kicker mb-1">Administration</p>
            <h1 class="h2 mb-1">Manage rescue teams</h1>
            <p class="text-secondary mb-0">Maintain team details and availability. Teams with mission history are kept rather than deleted.</p>
        </div>
        <?php if ($success !== ''): ?><div class="alert alert-success"><?= esc($success) ?></div><?php endif; ?>
        <?php foreach ($errors as $error): ?><div class="alert alert-danger"><?= esc($error) ?></div><?php endforeach; ?>

        <div class="dashboard-card mb-4">
            <h2 class="h5"><?= (int) $team['id'] > 0 ? 'Edit team' : 'Add rescue team' ?></h2>
            <form method="post" class="row g-3">
                <?= csrfField() ?>
                <input type="hidden" name="team_id" value="<?= (int) $team['id'] ?>">
                <div class="col-md-6">
                    <label class="form-label" for="teamName">Team name</label>
                    <input class="form-control" id="teamName" name="team_name" maxlength="150" value="<?= esc((string) $team['team_name']) ?>" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="teamType">Team type</label>
                    <input class="form-control" id="teamType" name="team_type" maxlength="80" value="<?= esc((string) $team['team_type']) ?>" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="teamSkills">Skills</label>
                    <input class="form-control" id="teamSkills" name="skills" maxlength="255" value="<?= esc((string) ($team['skills'] ?? '')) ?>" placeholder="First aid, search and rescue">
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="vehicleCapacity">Vehicle capacity</label>
                    <input class="form-control" type="number" id="vehicleCapacity" name="vehicle_capacity" min="0" max="100000" step="1" value="<?= esc((string) $team['vehicle_capacity']) ?>" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="teamStatus">Availability</label>
                    <select class="form-select" id="teamStatus" name="availability_status">
                        <?php foreach ($statuses as $status): ?>
                            <option value="<?= esc($status) ?>" <?= $team['availability_status'] === $status ? 'selected' : '' ?>><?= esc($status) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="teamLatitude">Latitude (optional)</label>
                    <input class="form-control" type="number" step="any" min="-90" max="90" id="teamLatitude" name="latitude" value="<?= esc((string) ($team['latitude'] ?? '')) ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label" for="teamLongitude">Longitude (optional)</label>
                    <input class="form-control" type="number" step="any" min="-180" max="180" id="teamLongitude" name="longitude" value="<?= esc((string) ($team['longitude'] ?? '')) ?>">
                </div>
                <div class="col-12">
                    <button class="btn btn-success" type="submit">Save team</button>
                    <?php if ((int) $team['id'] > 0): ?><a class="btn btn-outline-secondary ms-2" href="<?= $baseUrl ?>/admin/teams.php">Cancel edit</a><?php endif; ?>
                </div>
            </form>
        </div>

        <?php if ($pageError !== ''): ?>
            <div class="alert alert-danger"><?= esc($pageError) ?></div>
        <?php elseif (!$teams): ?>
            <div class="dashboard-card"><p class="mb-0 text-secondary">No rescue teams are registered.</p></div>
        <?php else: ?>
            <div class="dashboard-card table-responsive">
                <table class="table align-middle mb-0">
                    <thead><tr><th>Team</th><th>Type</th><th>Skills</th><th>Members</th><th>Capacity</th><th>Availability</th><th></th></tr></thead>
                    <tbody>
                        <?php foreach ($teams as $item): ?>
                            <tr>
                                <td><?= esc((string) $item['team_name']) ?><?php if ((int) $item['is_simulated'] === 1): ?> <span class="badge text-bg-warning">Demo</span><?php endif; ?></td>
                                <td><?= esc((string) $item['team_type']) ?></td>
                                <td><?= esc((string) ($item['skills'] ?? '')) ?></td>
                                <td><?= (int) $item['member_count'] ?></td>
                                <td><?= (int) $item['vehicle_capacity'] ?></td>
                                <td><?= esc((string) $item['availability_status']) ?></td>
                                <td><a class="btn btn-sm btn-outline-success" href="<?= $baseUrl ?>/admin/teams.php?edit=<?= (int) $item['id'] ?>">Edit</a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
