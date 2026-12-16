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

                // Role-based redirect (falls back to profile/index while teammate dashboard files are empty)
                if ($user['role'] === 'student') {
                    $dashboardPath = __DIR__ . '/../student/dashboard.php';
                    $profilePath   = __DIR__ . '/../student/profile.php';

                    if (file_exists($dashboardPath) && trim((string) file_get_contents($dashboardPath)) !== '') {
                        $target = '/student/dashboard.php';
                    } elseif (file_exists($profilePath) && trim((string) file_get_contents($profilePath)) !== '') {
                        $target = '/student/profile.php';
                    } else {
                        $target = '/index.php';
                    }
                } else {
                    $managePath  = __DIR__ . '/../business/manage_projects.php';
                    $profilePath = __DIR__ . '/../business/profile.php';

                    if (file_exists($managePath) && trim((string) file_get_contents($managePath)) !== '') {
                        $target = '/business/manage_projects.php';
                    } elseif (file_exists($profilePath) && trim((string) file_get_contents($profilePath)) !== '') {
                        $target = '/business/profile.php';
                    } else {
                        $target = '/index.php';
                    }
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
                        title="Show password"
                    >
                        <svg class="icon-eye" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/>
                            <circle cx="12" cy="12" r="3"/>
                        </svg>
                        <svg class="icon-eye-off" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/>
                            <line x1="1" y1="1" x2="23" y2="23"/>
                        </svg>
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