<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../config/database.php';

$pageTitle = 'Offer Help | RescueMind';
$errors = [];
$success = '';
$helpTypes = [
    'Medical / First Aid',
    'Search and Rescue',
    'Food and Water Distribution',
    'Shelter and Logistics',
    'Transport',
    'Other',
];
$application = [
    'full_name' => '',
    'mobile_number' => '',
    'email' => '',
    'location' => '',
    'help_type' => '',
    'availability' => '',
    'description' => '',
];
$postString = static fn(string $key): string =>
    is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';

if (isset($_SESSION['volunteer_registration_success'])) {
    $success = (string) $_SESSION['volunteer_registration_success'];
    unset($_SESSION['volunteer_registration_success']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (array_keys($application) as $field) {
        $application[$field] = $postString($field);
    }

    $nameLength = function_exists('mb_strlen')
        ? mb_strlen($application['full_name'], 'UTF-8')
        : strlen($application['full_name']);
    $phoneDigits = preg_replace('/\D+/', '', $application['mobile_number']) ?? '';

    if (!verifyCsrfToken()) {
        $errors[] = 'Your session expired. Please refresh and try again.';
    }
    if ($nameLength < 2 || $nameLength > 150) {
        $errors[] = 'Enter your full name (up to 150 characters).';
    }
    if (
        strlen($application['mobile_number']) > 30
        || !preg_match('/^\+?[0-9][0-9 ()-]*$/', $application['mobile_number'])
        || strlen($phoneDigits) < 7
        || strlen($phoneDigits) > 15
    ) {
        $errors[] = 'Enter a valid mobile number with 7 to 15 digits.';
    }
    if (
        strlen($application['email']) > 190
        || ($application['email'] !== '' && !filter_var($application['email'], FILTER_VALIDATE_EMAIL))
    ) {
        $errors[] = 'Enter a valid email address, or leave it blank.';
    }
    if ($application['location'] === '' || strlen($application['location']) > 255) {
        $errors[] = 'Enter your location (up to 255 characters).';
    }
    if (!in_array($application['help_type'], $helpTypes, true)) {
        $errors[] = 'Choose the type of help you can offer.';
    }
    if ($application['availability'] === '' || strlen($application['availability']) > 255) {
        $errors[] = 'Describe when you are available (up to 255 characters).';
    }
    if ($application['description'] === '' || strlen($application['description']) > 5000) {
        $errors[] = 'Describe your experience or the help you can offer (up to 5,000 characters).';
    }

    if (!$errors) {
        try {
            $pdo = databaseConnection();
            $stmt = $pdo->prepare(
                "INSERT INTO volunteer_applications
                 (full_name, mobile_number, email, location, help_type, availability, description)
                 VALUES (:full_name, :mobile_number, :email, :location, :help_type, :availability, :description)"
            );
            $stmt->execute([
                'full_name' => $application['full_name'],
                'mobile_number' => $application['mobile_number'],
                'email' => $application['email'] === '' ? null : $application['email'],
                'location' => $application['location'],
                'help_type' => $application['help_type'],
                'availability' => $application['availability'],
                'description' => $application['description'],
            ]);
            $_SESSION['volunteer_registration_success'] =
                'Your volunteer application has been received. An administrator will review it before it can be assigned.';
            header('Location: /rescuemind/volunteers/register.php');
            exit;
        } catch (Throwable $exception) {
            error_log('Volunteer registration error: ' . $exception->getMessage());
            $errors[] = 'Your application could not be saved. Please try again later.';
        }
    }
}

require_once __DIR__ . '/../includes/header.php';
?>
<main class="container py-5">
    <div class="row justify-content-center">
        <div class="col-lg-9 col-xl-8">
            <div class="mb-4">
                <p class="section-kicker mb-1">Community response</p>
                <h1 class="h2 mb-2">Offer help as a volunteer</h1>
                <p class="text-secondary mb-0">Tell us how you can help. Applications are reviewed by an administrator before volunteers are made available to coordinators.</p>
            </div>
            <?php if ($success !== ''): ?><div class="alert alert-success" role="status"><?= esc($success) ?></div><?php endif; ?>
            <?php foreach ($errors as $error): ?><div class="alert alert-danger" role="alert"><?= esc($error) ?></div><?php endforeach; ?>

            <section class="dashboard-card">
                <form method="post" class="row g-3">
                    <?= csrfField() ?>
                    <div class="col-md-6">
                        <label class="form-label" for="volunteerName">Full name</label>
                        <input class="form-control" id="volunteerName" name="full_name" maxlength="150" autocomplete="name" value="<?= esc($application['full_name']) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="volunteerPhone">Mobile number</label>
                        <input class="form-control" id="volunteerPhone" name="mobile_number" type="tel" maxlength="30" autocomplete="tel" inputmode="tel" value="<?= esc($application['mobile_number']) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="volunteerEmail">Email <span class="text-secondary">(optional)</span></label>
                        <input class="form-control" id="volunteerEmail" name="email" type="email" maxlength="190" autocomplete="email" value="<?= esc($application['email']) ?>">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="volunteerLocation">Location</label>
                        <input class="form-control" id="volunteerLocation" name="location" maxlength="255" autocomplete="address-level2" value="<?= esc($application['location']) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="volunteerHelpType">Help type</label>
                        <select class="form-select" id="volunteerHelpType" name="help_type" required>
                            <option value="">Choose one</option>
                            <?php foreach ($helpTypes as $helpType): ?>
                                <option value="<?= esc($helpType) ?>" <?= $application['help_type'] === $helpType ? 'selected' : '' ?>><?= esc($helpType) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="volunteerAvailability">Availability</label>
                        <input class="form-control" id="volunteerAvailability" name="availability" maxlength="255" placeholder="Days, times, or immediate availability" value="<?= esc($application['availability']) ?>" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="volunteerDescription">Description</label>
                        <textarea class="form-control" id="volunteerDescription" name="description" rows="4" maxlength="5000" placeholder="Share relevant experience, skills, or equipment." required><?= esc($application['description']) ?></textarea>
                    </div>
                    <div class="col-12">
                        <button class="btn btn-success" type="submit"><i class="bi bi-heart-fill me-2"></i>Submit volunteer application</button>
                    </div>
                </form>
            </section>
        </div>
    </div>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
