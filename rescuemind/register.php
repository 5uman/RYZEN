<?php
$pageTitle = 'Register | RescueMind';
require_once __DIR__ . '/includes/header.php';
require_once __DIR__ . '/config/database.php';

$errors = [];
$success = '';
$fullName = '';
$email = '';
$username = '';
$phone = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullName = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $password = (string) ($_POST['password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

    if (!verifyCsrfToken()) {
        $errors[] = 'Your session expired. Please refresh and try again.';
    }
    if (strlen($fullName) < 2 || strlen($fullName) > 150) {
        $errors[] = 'Enter a valid full name.';
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
        $errors[] = 'Enter a valid email address.';
    }
    if (!preg_match('/^[A-Za-z0-9_.-]{3,100}$/', $username)) {
        $errors[] = 'Username must be 3-100 characters using letters, numbers, dots, underscores or hyphens.';
    }
    if (!preg_match('/^[0-9+\- ()]{7,30}$/', $phone) && $phone !== '') {
        $errors[] = 'Enter a valid phone number.';
    }
    if (strlen($password) < 8) {
        $errors[] = 'Password must contain at least 8 characters.';
    }
    if (!hash_equals($password, $confirmPassword)) {
        $errors[] = 'Passwords do not match.';
    }

    if (!$errors) {
        try {
            $pdo = databaseConnection();
            $columns = tableColumns('users');

            $existing = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
            $existing->execute(['email' => strtolower($email)]);
            if ($existing->fetchColumn()) {
                $errors[] = 'An account already exists with this email.';
            }

            if (isset($columns['username'])) {
                $existing = $pdo->prepare('SELECT id FROM users WHERE username = :username LIMIT 1');
                $existing->execute(['username' => $username]);
                if ($existing->fetchColumn()) {
                    $errors[] = 'This username is already in use.';
                }
            }

            if (!$errors) {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $fields = ['full_name', 'email'];
                $values = ['full_name' => $fullName, 'email' => strtolower($email)];

                if (isset($columns['username'])) {
                    $fields[] = 'username';
                    $values['username'] = $username;
                }
                if (isset($columns['phone'])) {
                    $fields[] = 'phone';
                    $values['phone'] = $phone ?: null;
                }
                if (isset($columns['password_hash'])) {
                    $fields[] = 'password_hash';
                    $values['password_hash'] = $hash;
                } else {
                    $fields[] = 'password';
                    $values['password'] = $hash;
                }
                if (isset($columns['role_id'])) {
                    $fields[] = 'role_id';
                    $values['role_id'] = ensureRole('Citizen');
                } elseif (isset($columns['role'])) {
                    $fields[] = 'role';
                    $values['role'] = 'Citizen';
                }
                if (isset($columns['is_active'])) {
                    $fields[] = 'is_active';
                    $values['is_active'] = 1;
                }

                $columnSql = implode(', ', array_map(static fn($name) => '`' . $name . '`', $fields));
                $placeholderSql = implode(', ', array_map(static fn($name) => ':' . $name, $fields));
                $stmt = $pdo->prepare("INSERT INTO users ({$columnSql}) VALUES ({$placeholderSql})");
                $stmt->execute($values);
                $success = 'Registration successful. You can now log in.';
                $fullName = $email = $username = $phone = '';
            }
        } catch (Throwable $exception) {
            error_log('Registration error: ' . $exception->getMessage());
            $errors[] = 'Registration could not be completed. Please try again.';
        }
    }
}
?>
<main class="section-space">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-7 col-lg-5">
                <div class="feature-card">
                    <p class="section-kicker">Authentication</p>
                    <h1 class="h3">Register</h1>
                    <?php if ($success): ?>
                        <div class="alert alert-success alert-status mt-3"><?= esc($success) ?></div>
                    <?php endif; ?>
                    <?php foreach ($errors as $error): ?>
                        <div class="alert alert-danger alert-status mt-2"><?= esc($error) ?></div>
                    <?php endforeach; ?>
                    <form method="post" class="mt-3" autocomplete="on">
                        <?= csrfField() ?>
                        <div class="mb-3">
                            <label class="form-label" for="fullName">Full name</label>
                            <input class="form-control" id="fullName" name="full_name" value="<?= esc($fullName) ?>" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="email">Email</label>
                            <input class="form-control" type="email" id="email" name="email" value="<?= esc($email) ?>" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="username">Username</label>
                            <input class="form-control" id="username" name="username" value="<?= esc($username) ?>" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="phone">Phone number</label>
                            <input class="form-control" id="phone" name="phone" value="<?= esc($phone) ?>">
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="password">Password</label>
                            <input class="form-control" type="password" id="password" name="password" minlength="8" required>
                        </div>
                        <div class="mb-4">
                            <label class="form-label" for="confirmPassword">Confirm password</label>
                            <input class="form-control" type="password" id="confirmPassword" name="confirm_password" minlength="8" required>
                        </div>
                        <button class="btn btn-success w-100" type="submit">Create account</button>
                    </form>
                    <p class="text-center mt-3 mb-0">Already have an account? <a href="<?= $baseUrl ?>/login.php">Login</a></p>
                </div>
            </div>
        </div>
    </div>
</main>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
