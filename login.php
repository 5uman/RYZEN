<?php
$pageTitle = 'Login | RescueMind';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/config/database.php';

if (isLoggedIn()) {
    header('Location: /rescuemind/dashboard/index.php');
    exit;
}

$errors = [];
$identifier = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $identifier = trim($_POST['identifier'] ?? '');
    $password = (string) ($_POST['password'] ?? '');

    if (!verifyCsrfToken()) {
        $errors[] = 'Your session expired. Please refresh and try again.';
    }
    if ($identifier === '' || $password === '') {
        $errors[] = 'Enter your email or username and password.';
    }

    if (!$errors) {
        try {
            $pdo = databaseConnection();
            $columns = tableColumns('users');
            $where = isset($columns['username'])
                ? '(email = :identifier_email OR username = :identifier_username)'
                : 'email = :identifier';
            $stmt = $pdo->prepare("SELECT * FROM users WHERE {$where} LIMIT 1");
            if (isset($columns['username'])) {
                $stmt->execute([
                    'identifier_email' => $identifier,
                    'identifier_username' => $identifier,
                ]);
            } else {
                $stmt->execute(['identifier' => $identifier]);
            }
            $user = $stmt->fetch();

            $hash = '';
            if ($user) {
                $hash = (string) ($user['password_hash'] ?? $user['password'] ?? '');
            }
            if (!$user || !password_verify($password, $hash)) {
                $errors[] = 'Invalid login credentials.';
            } elseif (isset($columns['is_active']) && (int) $user['is_active'] !== 1) {
                $errors[] = 'This account is inactive.';
            } else {
                session_regenerate_id(true);
                $role = getRoleName($user);
                $_SESSION['user_id'] = (int) $user['id'];
                $_SESSION['user'] = [
                    'id' => (int) $user['id'],
                    'full_name' => (string) $user['full_name'],
                    'email' => (string) $user['email'],
                    'username' => (string) ($user['username'] ?? ''),
                    'role' => $role,
                ];
                $redirect = $_SESSION['redirect_after_login'] ?? '/rescuemind/dashboard/index.php';
                unset($_SESSION['redirect_after_login']);
                header('Location: ' . $redirect);
                exit;
            }
        } catch (Throwable $exception) {
            error_log('Login error: ' . $exception->getMessage());
            $errors[] = 'Login could not be completed. Please try again.';
        }
    }
}

require_once __DIR__ . '/includes/header.php';
?>
<main class="section-space">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-md-7 col-lg-5">
                <div class="feature-card">
                    <p class="section-kicker">Authentication</p>
                    <h1 class="h3">Login</h1>
                    <?php foreach ($errors as $error): ?>
                        <div class="alert alert-danger alert-status mt-3"><?= esc($error) ?></div>
                    <?php endforeach; ?>
                    <form method="post" class="mt-3" autocomplete="on">
                        <?= csrfField() ?>
                        <div class="mb-3">
                            <label class="form-label" for="identifier">Email or username</label>
                            <input class="form-control" id="identifier" name="identifier" value="<?= esc($identifier) ?>" required>
                        </div>
                        <div class="mb-4">
                            <label class="form-label" for="password">Password</label>
                            <input class="form-control" type="password" id="password" name="password" required>
                        </div>
                        <button class="btn btn-success w-100" type="submit">Login</button>
                    </form>
                    <p class="text-center mt-3 mb-0">Need an account? <a href="<?= $baseUrl ?>/register.php">Register</a></p>
                </div>
            </div>
        </div>
    </div>
</main>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
