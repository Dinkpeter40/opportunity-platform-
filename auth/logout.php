<?php
declare(strict_types=1);

/**
 * Logout Handler (auth/logout.php)
 * Destroys the current user session and redirects to the login page.
 */

require_once __DIR__ . '/../includes/auth.php';

// Clear session data
$_SESSION = [];

// Delete the session cookie in the browser
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(),
        '',
        time() - 42000,
        $params['path'],
        $params['domain'],
        $params['secure'],
        $params['httponly']
    );
}

session_destroy();

// Start a fresh session just to show a goodbye flash message
session_start();
set_flash('info', 'You have been logged out safely.');

header('Location: ' . BASE_URL . '/auth/login.php');
exit;