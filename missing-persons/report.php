<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/missing_person_photos.php';
requireRole(['Citizen']);

$pageTitle = 'Report a Missing Person | RescueMind';
$errors = [];
$confirmation = null;
$report = [
    'missing_person_name' => '',
    'age' => '',
    'gender' => '',
    'last_known_location' => '',
    'date_last_seen' => '',
    'physical_description' => '',
    'reporter_name' => (string) ($_SESSION['user']['full_name'] ?? ''),
    'reporter_phone' => '',
];
$genders = ['Female', 'Male', 'Non-binary', 'Other', 'Prefer not to say'];
$postString = static fn(string $key): string =>
    is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';

if (isset($_SESSION['missing_person_success'])) {
    $confirmation = $_SESSION['missing_person_success'];
    unset($_SESSION['missing_person_success']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (array_keys($report) as $field) {
        $report[$field] = $postString($field);
    }
    $age = filter_var($report['age'], FILTER_VALIDATE_INT);
    $personNameLength = function_exists('mb_strlen')
        ? mb_strlen($report['missing_person_name'], 'UTF-8')
        : strlen($report['missing_person_name']);
    $reporterNameLength = function_exists('mb_strlen')
        ? mb_strlen($report['reporter_name'], 'UTF-8')
        : strlen($report['reporter_name']);
    $phoneDigits = preg_replace('/\D+/', '', $report['reporter_phone']) ?? '';
    $parsedDate = DateTimeImmutable::createFromFormat('!Y-m-d', $report['date_last_seen']);
    $dateErrors = DateTimeImmutable::getLastErrors();
    $validDate = $parsedDate !== false
        && $parsedDate->format('Y-m-d') === $report['date_last_seen']
        && ($dateErrors === false || ($dateErrors['warning_count'] === 0 && $dateErrors['error_count'] === 0))
        && $report['date_last_seen'] <= date('Y-m-d');

    if (!verifyCsrfToken()) {
        $errors[] = 'Your session expired. Please refresh and try again.';
    }
    if ($personNameLength < 2 || $personNameLength > 150) {
        $errors[] = 'Enter the missing person’s name (up to 150 characters).';
    }
    if ($age === false || $age < 0 || $age > 130) {
        $errors[] = 'Enter an age from 0 to 130.';
    }
    if ($report['gender'] !== '' && !in_array($report['gender'], $genders, true)) {
        $errors[] = 'Choose a valid gender option or leave it blank.';
    }
    if ($report['last_known_location'] === '' || strlen($report['last_known_location']) > 500) {
        $errors[] = 'Enter the last known location (up to 500 characters).';
    }
    if (!$validDate) {
        $errors[] = 'Enter a valid date last seen that is not in the future.';
    }
    if ($report['physical_description'] === '' || strlen($report['physical_description']) > 5000) {
        $errors[] = 'Enter a physical description (up to 5,000 characters).';
    }
    if ($reporterNameLength < 2 || $reporterNameLength > 150) {
        $errors[] = 'Enter your name (up to 150 characters).';
    }
    if (
        strlen($report['reporter_phone']) > 30
        || !preg_match('/^\+?[0-9][0-9 ()-]*$/', $report['reporter_phone'])
        || strlen($phoneDigits) < 7
        || strlen($phoneDigits) > 15
    ) {
        $errors[] = 'Enter a valid reporter mobile number with 7 to 15 digits.';
    }
    if (!isset($_POST['privacy_consent']) || $_POST['privacy_consent'] !== '1') {
        $errors[] = 'Confirm you are authorized to share these details and the photograph.';
    }

    $photoFilename = null;
    if (!$errors) {
        try {
            $photoFilename = storeMissingPersonPhoto(
                is_array($_FILES['photo'] ?? null) ? $_FILES['photo'] : []
            );
        } catch (InvalidArgumentException $exception) {
            $errors[] = $exception->getMessage();
        } catch (Throwable $exception) {
            error_log('Missing-person photo storage error: ' . $exception->getMessage());
            $errors[] = 'The photograph could not be stored securely. Please try again later.';
        }
    }

    if (!$errors && $photoFilename !== null) {
        try {
            $trackingCode = 'MP-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(8)));
            $stmt = databaseConnection()->prepare(
                'INSERT INTO missing_person_reports
                 (tracking_code, reporter_user_id, missing_person_name, age, gender, photo_filename,
                  photo_mime, last_known_location, date_last_seen, physical_description, reporter_name, reporter_phone)
                 VALUES
                 (:tracking_code, :reporter_user_id, :missing_person_name, :age, :gender, :photo_filename,
                  \'image/jpeg\', :last_known_location, :date_last_seen, :physical_description, :reporter_name, :reporter_phone)'
            );
            $stmt->execute([
                'tracking_code' => $trackingCode,
                'reporter_user_id' => (int) $_SESSION['user_id'],
                'missing_person_name' => $report['missing_person_name'],
                'age' => $age,
                'gender' => $report['gender'] === '' ? null : $report['gender'],
                'photo_filename' => $photoFilename,
                'last_known_location' => $report['last_known_location'],
                'date_last_seen' => $report['date_last_seen'],
                'physical_description' => $report['physical_description'],
                'reporter_name' => $report['reporter_name'],
                'reporter_phone' => $report['reporter_phone'],
            ]);
            $_SESSION['missing_person_success'] = [
                'tracking_code' => $trackingCode,
                'message' => 'Your report is saved privately and will not be published until an administrator verifies it.',
            ];
            header('Location: /rescuemind/missing-persons/report.php');
            exit;
        } catch (Throwable $exception) {
            deleteMissingPersonPhoto($photoFilename);
            error_log('Missing-person report submission error: ' . $exception->getMessage());
            $errors[] = 'The missing-person report could not be saved. Please try again.';
        }
    }
}

require_once __DIR__ . '/../includes/header.php';
?>
<main class="section-space">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-lg-9 col-xl-8">
                <div class="mb-4">
                    <p class="section-kicker mb-1">Community safety</p>
                    <h1 class="h2 mb-2">Report a missing person</h1>
                    <p class="text-secondary mb-0">Your report and photograph are private while pending review. Reporter contact details, exact location, and full description are never shown on the public listing.</p>
                </div>
                <?php if ($confirmation !== null): ?>
                    <div class="alert alert-success" role="status">
                        <h2 class="h5">Report submitted for verification</h2>
                        <p><?= esc((string) $confirmation['message']) ?></p>
                        <p class="mb-2">Tracking ID: <code><?= esc((string) $confirmation['tracking_code']) ?></code></p>
                        <a class="btn btn-sm btn-success" href="<?= $baseUrl ?>/missing-persons/my-reports.php">Track my report</a>
                    </div>
                <?php endif; ?>
                <?php foreach ($errors as $error): ?><div class="alert alert-danger" role="alert"><?= esc($error) ?></div><?php endforeach; ?>

                <section class="dashboard-card">
                    <form method="post" enctype="multipart/form-data" class="row g-3">
                        <?= csrfField() ?>
                        <div class="col-md-8">
                            <label class="form-label" for="missingPersonName">Missing person’s name</label>
                            <input class="form-control" id="missingPersonName" name="missing_person_name" maxlength="150" value="<?= esc($report['missing_person_name']) ?>" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="missingPersonAge">Age</label>
                            <input class="form-control" id="missingPersonAge" name="age" type="number" min="0" max="130" step="1" value="<?= esc($report['age']) ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="missingPersonGender">Gender <span class="text-secondary">(optional)</span></label>
                            <select class="form-select" id="missingPersonGender" name="gender">
                                <option value="">Not specified</option>
                                <?php foreach ($genders as $gender): ?>
                                    <option value="<?= esc($gender) ?>" <?= $report['gender'] === $gender ? 'selected' : '' ?>><?= esc($gender) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="missingPersonPhoto">Recent photograph</label>
                            <input class="form-control" id="missingPersonPhoto" name="photo" type="file" accept="image/jpeg,image/png,image/webp" required>
                            <div class="form-text">JPG, PNG, or WebP; maximum 5 MB. Images are re-encoded to remove embedded metadata.</div>
                        </div>
                        <div class="col-md-8">
                            <label class="form-label" for="lastKnownLocation">Last known location</label>
                            <input class="form-control" id="lastKnownLocation" name="last_known_location" maxlength="500" value="<?= esc($report['last_known_location']) ?>" required>
                            <div class="form-text">This exact location is visible only to you and authorized administrators.</div>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="dateLastSeen">Date last seen</label>
                            <input class="form-control" id="dateLastSeen" name="date_last_seen" type="date" max="<?= esc(date('Y-m-d')) ?>" value="<?= esc($report['date_last_seen']) ?>" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="physicalDescription">Physical description</label>
                            <textarea class="form-control" id="physicalDescription" name="physical_description" rows="4" maxlength="5000" required><?= esc($report['physical_description']) ?></textarea>
                            <div class="form-text">This full description is private. An administrator may publish a separate, reviewed summary.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="reporterName">Your name</label>
                            <input class="form-control" id="reporterName" name="reporter_name" maxlength="150" autocomplete="name" value="<?= esc($report['reporter_name']) ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="reporterPhone">Your mobile number</label>
                            <input class="form-control" id="reporterPhone" name="reporter_phone" type="tel" inputmode="tel" autocomplete="tel" maxlength="30" value="<?= esc($report['reporter_phone']) ?>" required>
                        </div>
                        <div class="col-12">
                            <div class="form-check">
                                <input class="form-check-input" id="privacyConsent" name="privacy_consent" type="checkbox" value="1" required <?= isset($_POST['privacy_consent']) && $_POST['privacy_consent'] === '1' ? 'checked' : '' ?>>
                                <label class="form-check-label" for="privacyConsent">I am authorized to share these details and photograph for a missing-person report.</label>
                            </div>
                        </div>
                        <div class="col-12">
                            <button class="btn btn-success w-100" type="submit"><i class="bi bi-person-exclamation me-2"></i>Submit missing person report</button>
                        </div>
                    </form>
                </section>
            </div>
        </div>
    </div>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
