<?php
declare(strict_types=1);

/**
 * Login Page (auth/login.php)
 * Verifies credentials via password_verify() and redirects users based on their role.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';

if (is_logged_in()) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $email    = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');

    if ($email === '' || $password === '') {
        $error = 'Please enter both your email and password.';
    } else {
        try {
            $stmt = $pdo->prepare(
                'SELECT id, full_name, email, password_hash, role
                 FROM users
                 WHERE email = :email
                 LIMIT 1'
            );
            $stmt->execute([':email' => $email]);
            $user = $stmt->fetch();

            if ($user && password_verify($password, $user['password_hash'])) {
                // Prevent session fixation attacks
                session_regenerate_id(true);

                $_SESSION['user_id']   = (int) $user['id'];
                $_SESSION['full_name'] = $user['full_name'];
                $_SESSION['email']     = $user['email'];
                $_SESSION['role']      = $user['role'];

                set_flash('success', 'Welcome back, ' . $user['full_name'] . '!');

                // Role-based redirect (falls back to index.php until dashboard/profile pages are created)
                if ($user['role'] === 'student') {
                    $target = file_exists(__DIR__ . '/../student/dashboard.php')
                        ? '/student/dashboard.php'
                        : (file_exists(__DIR__ . '/../student/profile.php') ? '/student/profile.php' : '/index.php');
                } else {
                    $target = file_exists(__DIR__ . '/../business/manage_projects.php')
                        ? '/business/manage_projects.php'
                        : (file_exists(__DIR__ . '/../business/profile.php') ? '/business/profile.php' : '/index.php');
                }

                header('Location: ' . BASE_URL . $target);
                exit;
            } else {
                $error = 'Invalid email or password. Please try again.';
            }
        } catch (PDOException $e) {
            $error = 'Unable to log in right now. Please check your database connection.';
        }
    }
}

$pageTitle = 'Log In';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="auth-container">
    <div class="card">
        <div class="auth-header">
            <h1>Welcome Back</h1>
            <p>Log in to your Student or Small Business account</p>
        </div>

        <?php if ($error !== ''): ?>
            <div class="alert alert-error" role="alert">
                <?= e($error) ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="" novalidate>
            <?= csrf_field() ?>

            <div class="form-group">
                <label for="email">Email Address</label>
                <input
                    type="email"
                    id="email"
                    name="email"
                    class="form-control"
                    value="<?= e($email) ?>"
                    placeholder="you@example.com"
                    required
                >
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <div class="password-wrapper">
                    <input
                        type="password"
                        id="password"
                        name="password"
                        class="form-control"
                        placeholder="Enter your password"
                        required
                    >
                    <button
                        type="button"
                        class="password-toggle"
                        data-toggle-password="password"
                        aria-label="Show password"
                        aria-pressed="false"
                    >
                        Show
                    </button>
                </div>
            </div>

            <button type="submit" class="btn btn-primary btn-full">
                Log In
            </button>
        </form>

        <p class="auth-footer">
            Don't have an account yet? <a href="<?= BASE_URL ?>/auth/register.php">Create one here</a>.
        </p>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>