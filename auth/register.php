<?php
declare(strict_types=1);

/**
 * Registration Page (auth/register.php)
 * Registers a new University Student or Small Business and initializes their profile row.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';

// Already logged-in users do not need to register again
if (is_logged_in()) {
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}

$errors   = [];
$fullName = '';
$email    = '';
$role     = ($_GET['role'] ?? '') === 'business' ? 'business' : 'student';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $fullName        = trim((string) ($_POST['full_name'] ?? ''));
    $email           = strtolower(trim((string) ($_POST['email'] ?? '')));
    $role            = (string) ($_POST['role'] ?? '');
    $password        = (string) ($_POST['password'] ?? '');
    $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

    // 1. Validate Inputs
    if ($fullName === '' || mb_strlen($fullName) < 2) {
        $errors[] = 'Please enter your full name (at least 2 characters).';
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Please enter a valid email address.';
    }

    if (!in_array($role, ['student', 'business'], true)) {
        $errors[] = 'Please select a valid account role (Student or Business).';
    }

    if (strlen($password) < 6) {
        $errors[] = 'Password must be at least 6 characters long.';
    }

    if ($password !== $confirmPassword) {
        $errors[] = 'Passwords do not match.';
    }

    // 2. Check for duplicate email & create account
    if (empty($errors)) {
        try {
            $checkStmt = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
            $checkStmt->execute([':email' => $email]);

            if ($checkStmt->fetch()) {
                $errors[] = 'An account with this email already exists. Please log in instead.';
            } else {
                $passwordHash = password_hash($password, PASSWORD_DEFAULT);

                // Use a transaction so both user and profile row are created together
                $pdo->beginTransaction();

                $insertUser = $pdo->prepare(
                    'INSERT INTO users (full_name, email, password_hash, role)
                     VALUES (:full_name, :email, :password_hash, :role)'
                );
                $insertUser->execute([
                    ':full_name'     => $fullName,
                    ':email'         => $email,
                    ':password_hash' => $passwordHash,
                    ':role'          => $role,
                ]);

                $newUserId = (int) $pdo->lastInsertId();

                if ($role === 'student') {
                    $insertProfile = $pdo->prepare(
                        'INSERT INTO student_profiles (user_id) VALUES (:user_id)'
                    );
                    $insertProfile->execute([':user_id' => $newUserId]);
                } else {
                    $insertProfile = $pdo->prepare(
                        'INSERT INTO business_profiles (user_id, company_name) VALUES (:user_id, :company_name)'
                    );
                    $insertProfile->execute([
                        ':user_id'      => $newUserId,
                        ':company_name' => $fullName,
                    ]);
                }

                $pdo->commit();

                set_flash('success', 'Account created successfully! Please log in with your email and password.');
                header('Location: ' . BASE_URL . '/auth/login.php');
                exit;
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            // Show exact DB error during local development for easy debugging
            $errors[] = 'Database error: ' . $e->getMessage();
        }
    }
}

$pageTitle = 'Create Account';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="auth-container">
    <div class="card">
        <div class="auth-header">
            <h1>Create Your Account</h1>
            <p>Choose your role to get started on SkillBridge Local</p>
        </div>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-error" role="alert">
                <strong>Please fix the following:</strong>
                <ul class="error-list">
                    <?php foreach ($errors as $error): ?>
                        <li><?= e($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="POST" action="" novalidate>
            <?= csrf_field() ?>

            <div class="form-group">
                <label>I am registering as a:</label>
                <div class="role-selector">
                    <div class="role-option">
                        <input
                            type="radio"
                            id="role_student"
                            name="role"
                            value="student"
                            <?= $role === 'student' ? 'checked' : '' ?>
                        >
                        <label for="role_student">
                            <strong>University Student</strong>
                            <span>Find local projects &amp; build portfolio</span>
                        </label>
                    </div>

                    <div class="role-option">
                        <input
                            type="radio"
                            id="role_business"
                            name="role"
                            value="business"
                            <?= $role === 'business' ? 'checked' : '' ?>
                        >
                        <label for="role_business">
                            <strong>Small Business</strong>
                            <span>Post projects &amp; hire local talent</span>
                        </label>
                    </div>
                </div>
            </div>

            <div class="form-group">
                <label for="full_name">Full Name (or Business Contact Name)</label>
                <input
                    type="text"
                    id="full_name"
                    name="full_name"
                    class="form-control"
                    value="<?= e($fullName) ?>"
                    placeholder="e.g., Abebe Kebede"
                    required
                >
            </div>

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
                <label for="password">Password (minimum 6 characters)</label>
                <div class="password-wrapper">
                    <input
                        type="password"
                        id="password"
                        name="password"
                        class="form-control"
                        placeholder="Create a strong password"
                        minlength="6"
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

            <div class="form-group">
                <label for="confirm_password">Confirm Password</label>
                <div class="password-wrapper">
                    <input
                        type="password"
                        id="confirm_password"
                        name="confirm_password"
                        class="form-control"
                        placeholder="Re-enter your password"
                        minlength="6"
                        required
                    >
                    <button
                        type="button"
                        class="password-toggle"
                        data-toggle-password="confirm_password"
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
                Create Account
            </button>
        </form>

        <p class="auth-footer">
            Already have an account? <a href="<?= BASE_URL ?>/auth/login.php">Log in here</a>.
        </p>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>