<?php
declare(strict_types=1);

/**
 * Landing Page / Entry Point
 * Displays platform overview, live database metrics, and Student/Business entry paths.
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

// Fetch live platform stats safely
$stats = [
    'open_projects' => 0,
    'students'      => 0,
    'businesses'    => 0,
    'completed'     => 0,
];

try {
    $stats['open_projects'] = (int) $pdo->query("SELECT COUNT(*) FROM projects WHERE status = 'open'")->fetchColumn();
    $stats['students']      = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'student'")->fetchColumn();
    $stats['businesses']    = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'business'")->fetchColumn();
    $stats['completed']     = (int) $pdo->query("SELECT COUNT(*) FROM portfolio_items")->fetchColumn();
} catch (PDOException $e) {
    // Keep zero defaults if tables are empty or unreachable
}

$pageTitle = 'Home';
require_once __DIR__ . '/includes/header.php';
?>

<section class="hero">
    <span class="hero-badge">Local Skills-Based Opportunity Matching</span>
    <h1>Bridge Campus Talent with <span class="text-accent">Local Small Businesses</span></h1>
    <p>
        University students gain real-world experience and verified portfolio ratings by completing
        micro-projects for local small businesses—all in one streamlined platform.
    </p>

    <div class="hero-actions">
        <?php if (!is_logged_in()): ?>
            <a href="<?= BASE_URL ?>/auth/register.php?role=student" class="btn btn-student">
                <svg class="btn-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M22 10v6M2 10l10-5 10 5-10 5z"/>
                    <path d="M6 12v5c3 3 9 3 12 0v-5"/>
                </svg>
                <span>Join as a Student</span>
            </a>
            <a href="<?= BASE_URL ?>/auth/register.php?role=business" class="btn btn-business">
                <svg class="btn-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M3 9l1-5h16l1 5"/>
                    <path d="M3 9a3 3 0 0 0 6 0 3 3 0 0 0 6 0 3 3 0 0 0 6 0"/>
                    <path d="M5 12v8h14v-8"/>
                    <path d="M9 20v-5h6v5"/>
                </svg>
                <span>Join as a Business</span>
            </a>
            <a href="<?= BASE_URL ?>/auth/login.php" class="btn btn-login">
                <svg class="btn-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/>
                    <polyline points="10 17 15 12 10 7"/>
                    <line x1="15" y1="12" x2="3" y2="12"/>
                </svg>
                <span>Log In</span>
            </a>
        <?php elseif (current_user_role() === 'student'): ?>
            <a href="<?= BASE_URL ?>/student/profile.php" class="btn btn-student">
                Go to My Student Profile
            </a>
            <a href="<?= BASE_URL ?>/browse_projects.php" class="btn btn-outline">
                Browse Open Projects
            </a>
        <?php else: ?>
            <a href="<?= BASE_URL ?>/business/profile.php" class="btn btn-business">
                Go to Business Profile
            </a>
            <a href="<?= BASE_URL ?>/business/post_project.php" class="btn btn-outline">
                Post a New Project
            </a>
        <?php endif; ?>
    </div>
</section>

<!-- Live Platform Stats -->
<section class="grid-4" style="margin-bottom: 2.25rem;" aria-label="Platform Statistics">
    <div class="stat-card">
        <div class="stat-value stat-emerald"><?= $stats['open_projects'] ?></div>
        <div class="stat-label">Open Projects</div>
    </div>
    <div class="stat-card">
        <div class="stat-value stat-crimson"><?= $stats['students'] ?></div>
        <div class="stat-label">University Students</div>
    </div>
    <div class="stat-card">
        <div class="stat-value stat-amber"><?= $stats['businesses'] ?></div>
        <div class="stat-label">Small Businesses</div>
    </div>
    <div class="stat-card">
        <div class="stat-value stat-indigo"><?= $stats['completed'] ?></div>
        <div class="stat-label">Verified Portfolio Items</div>
    </div>
</section>

<!-- Dual Workflow Overview -->
<section class="grid-2" aria-label="User Workflows">
    <article class="card role-card student-accent">
        <span class="role-pill role-pill-student">Student Opportunities</span>
        <h2>For University Students</h2>
        <p>Turn your classroom skills into paid local projects and a verified portfolio.</p>
        <ul class="checklist">
            <li>Create a skill-tagged profile with your department and year</li>
            <li>Live search &amp; filter local projects by skill, budget, and deadline</li>
            <li>Apply with a tailored cover note and sample work link</li>
            <li>Deliver work and earn 1–5 star ratings that auto-update your profile</li>
        </ul>
        <?php if (!is_logged_in()): ?>
            <a href="<?= BASE_URL ?>/auth/register.php?role=student" class="btn btn-student">
                Register as Student
            </a>
        <?php endif; ?>
    </article>

    <article class="card role-card business-accent">
        <span class="role-pill role-pill-business">Business Growth</span>
        <h2>For Small Businesses</h2>
        <p>Get affordable, reliable help from skilled local university students.</p>
        <ul class="checklist">
            <li>Set up your company profile, category, and local presence</li>
            <li>Post small projects with clear budgets, skills needed, and deadlines</li>
            <li>Review applicants, inspect student profiles, and hire with one click</li>
            <li>Approve deliverables and rate students to close projects</li>
        </ul>
        <?php if (!is_logged_in()): ?>
            <a href="<?= BASE_URL ?>/auth/register.php?role=business" class="btn btn-business">
                Register as Business
            </a>
        <?php endif; ?>
    </article>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>