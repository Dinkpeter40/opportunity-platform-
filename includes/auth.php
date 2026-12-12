<?php
declare(strict_types=1);

/**
 * Authentication, Session Management, CSRF Protection, and Role Guards.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/**
 * Base URL helper matching your XAMPP htdocs folder name.
 */
define('BASE_URL', '/opportunity-platform');
/**
 * Checks whether a user is currently logged in.
 */
function is_logged_in(): bool
{
    return isset($_SESSION['user_id'], $_SESSION['role']);
}

/**
 * Returns the logged-in user's ID, or null if not logged in.
 */
function current_user_id(): ?int
{
    return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
}

/**
 * Returns the logged-in user's role ('student' or 'business'), or null.
 */
function current_user_role(): ?string
{
    return $_SESSION['role'] ?? null;
}

/**
 * Returns the logged-in user's full name.
 */
function current_user_name(): string
{
    return $_SESSION['full_name'] ?? 'Guest';
}

/**
 * Redirects unauthenticated users to the login page.
 */
function require_login(): void
{
    if (!is_logged_in()) {
        set_flash('error', 'Please log in to continue.');
        header('Location: ' . BASE_URL . '/auth/login.php');
        exit;
    }
}

/**
 * Enforces role-based access control ('student' or 'business').
 */
function require_role(string $expectedRole): void
{
    require_login();

    if (current_user_role() !== $expectedRole) {
        http_response_code(403);
        set_flash('error', 'You do not have permission to access that page.');
        $redirect = current_user_role() === 'student'
            ? '/student/dashboard.php'
            : '/business/manage_projects.php';
        header('Location: ' . BASE_URL . $redirect);
        exit;
    }
}

/**
 * CSRF Token Helpers (protects forms against Cross-Site Request Forgery)
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

function verify_csrf(): void
{
    $token = $_POST['csrf_token'] ?? '';
    if (!hash_equals(csrf_token(), (string) $token)) {
        http_response_code(403);
        exit('Invalid CSRF token. Please refresh the page and try again.');
    }
}

/**
 * Flash Message Helpers (one-time alerts shown after redirects)
 */
function set_flash(string $type, string $message): void
{
    $_SESSION['flash'] = [
        'type'    => $type,
        'message' => $message,
    ];
}

function get_flash(): ?array
{
    if (!isset($_SESSION['flash'])) {
        return null;
    }
    $flash = $_SESSION['flash'];
    unset($_SESSION['flash']);
    return $flash;
}

/**
 * Output Escaping Helper (protects against XSS attacks)
 */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}