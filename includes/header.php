<?php
declare(strict_types=1);

/**
 * Shared Header & Navigation Bar
 * Requires includes/auth.php to be loaded before this file.
 */

$pageTitle = isset($pageTitle) ? $pageTitle . ' | SkillBridge Local' : 'SkillBridge Local — Opportunity Matching Platform';
$flash     = get_flash();
$loggedIn  = is_logged_in();
$userRole  = current_user_role();
$userName  = current_user_name();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css?v=5">
</head>
<body>
    <header class="site-header">
        <div class="container nav-wrapper">
            <a href="<?= BASE_URL ?>/index.php" class="brand">
                <span class="brand-mark">SB</span>
                <span>SkillBridge Local</span>
            </a>

            <nav aria-label="Main Navigation">
                <ul class="nav-links">
                    <?php if ($loggedIn && $userRole === 'student'): ?>
                        <li>
                            <span class="nav-user-pill pill-student">
                                Student: <?= e($userName) ?>
                            </span>
                        </li>
                        <li><a href="<?= BASE_URL ?>/browse_projects.php">Browse Projects</a></li>
                        <li><a href="<?= BASE_URL ?>/student/dashboard.php">Dashboard</a></li>
                        <li><a href="<?= BASE_URL ?>/student/portfolio.php">Portfolio</a></li>
                        <li><a href="<?= BASE_URL ?>/student/profile.php">Profile</a></li>
                        <li><a href="<?= BASE_URL ?>/auth/logout.php">Logout</a></li>

                    <?php elseif ($loggedIn && $userRole === 'business'): ?>
                        <li>
                            <span class="nav-user-pill pill-business">
                                Business: <?= e($userName) ?>
                            </span>
                        </li>
                        <li><a href="<?= BASE_URL ?>/business/manage_projects.php">Manage Projects</a></li>
                        <li><a href="<?= BASE_URL ?>/business/post_project.php">Post Project</a></li>
                        <li><a href="<?= BASE_URL ?>/business/profile.php">Business Profile</a></li>
                        <li><a href="<?= BASE_URL ?>/auth/logout.php">Logout</a></li>

                    <?php else: ?>
                        <li><a href="<?= BASE_URL ?>/browse_projects.php">Browse Projects</a></li>
                        <li><a href="<?= BASE_URL ?>/auth/login.php">Log In</a></li>
                        <li>
                            <a href="<?= BASE_URL ?>/auth/register.php" class="btn btn-primary btn-sm">
                                Get Started
                            </a>
                        </li>
                    <?php endif; ?>
                </ul>
            </nav>
        </div>
    </header>

    <main class="main-content">
        <div class="container">
            <?php if ($flash): ?>
                <div class="alert alert-<?= e($flash['type']) ?>" role="alert">
                    <?= e($flash['message']) ?>
                </div>
            <?php endif; ?>