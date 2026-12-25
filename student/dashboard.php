<?php
session_start();
require_once '../db.php'; // Change to 'db.php' if db.php is inside student/

// Check if logged in as student
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    header("Location: ../login.php");
    exit();
}

$student_id = $_SESSION['user_id'];
$message = "";

// Withdraw pending application
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['withdraw_id'])) {
    $stmt = $pdo->prepare("DELETE FROM applications WHERE id = ? AND student_id = ? AND status = 'Pending'");
    if ($stmt->execute([(int)$_POST['withdraw_id'], $student_id]) && $stmt->rowCount() > 0) {
        $message = "<div class='alert alert-success'>Application withdrawn.</div>";
    }
}

// Get student profile info
$stmt = $pdo->prepare("
    SELECT u.full_name, sp.university, sp.skills, sp.cv_path 
    FROM users u 
    LEFT JOIN student_profiles sp ON u.id = sp.user_id 
    WHERE u.id = ?
");
$stmt->execute([$student_id]);
$student = $stmt->fetch();

// Get application counts
$statsStmt = $pdo->prepare("
    SELECT 
        COUNT(*) AS total,
        SUM(status = 'Shortlisted') AS shortlisted,
        SUM(status = 'Pending') AS pending
    FROM applications WHERE student_id = ?
");
$statsStmt->execute([$student_id]);
$stats = $statsStmt->fetch();

// Get student's applications
$appsStmt = $pdo->prepare("
    SELECT a.id, a.status, a.applied_at, j.title, j.job_type 
    FROM applications a
    JOIN jobs j ON a.job_id = j.id
    WHERE a.student_id = ?
    ORDER BY a.applied_at DESC
");
$appsStmt->execute([$student_id]);
$applications = $appsStmt->fetchAll();

// Get open jobs
$jobs = $pdo->query("SELECT id, title, job_type, required_skills FROM jobs WHERE status = 'open' ORDER BY created_at DESC LIMIT 4")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Student Dashboard — SkillBridge Local</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>

<header class="site-header">
    <div class="container nav-wrapper">
        <a href="dashboard.php" class="brand">
            <span class="brand-mark">SB</span>
            <span>SkillBridge Local</span>
        </a>
        <ul class="nav-links">
            <li><span class="nav-user-pill pill-student">Student</span></li>
            <li><a href="dashboard.php">Dashboard</a></li>
            <li><a href="browse_jobs.php">Browse Work</a></li>
            <li><a href="portfolio.php">Portfolio</a></li>
            <li><a href="profile.php">Profile</a></li>
            <li><a href="../logout.php" class="btn btn-outline">Log Out</a></li>
        </ul>
    </div>
</header>

<main class="main-content">
    <div class="container">
        <?= $message ?>

        <div class="page-header">
            <div>
                <h1>Welcome, <?= htmlspecialchars($student['full_name']) ?></h1>
                <p class="text-muted"><?= htmlspecialchars($student['university'] ?? 'Complete your profile to stand out') ?></p>
            </div>
            <a href="browse_jobs.php" class="btn btn-student">Find Opportunities</a>
        </div>

        <!-- 3 Simple Stat Cards -->
        <div class="grid-3" style="margin-bottom: 1.75rem;">
            <div class="stat-card">
                <div class="stat-value"><?= (int)$stats['total'] ?></div>
                <div class="stat-label">Total Applications</div>
            </div>
            <div class="stat-card">
                <div class="stat-value"><?= (int)$stats['shortlisted'] ?></div>
                <div class="stat-label">Shortlisted</div>
            </div>
            <div class="stat-card">
                <div class="stat-value"><?= (int)$stats['pending'] ?></div>
                <div class="stat-label">Pending Review</div>
            </div>
        </div>

        <div class="profile-layout">
            <!-- Left: My Applications -->
            <div class="card">
                <h2 style="margin-bottom: 1rem;">My Applications</h2>

                <?php if ($applications): ?>
                    <?php foreach ($applications as $app): ?>
                        <div style="padding: 1rem 0; border-bottom: 1px solid var(--color-border); display: flex; justify-content: space-between; align-items: center; gap: 1rem;">
                            <div>
                                <strong><?= htmlspecialchars($app['title']) ?></strong>
                                <p class="text-muted"><?= htmlspecialchars($app['job_type']) ?> &bull; Applied <?= date('M d, Y', strtotime($app['applied_at'])) ?></p>
                            </div>
                            <div style="display: flex; align-items: center; gap: 0.75rem;">
                                <span class="nav-user-pill <?= $app['status'] === 'Shortlisted' ? 'pill-student' : 'pill-business' ?>">
                                    <?= htmlspecialchars($app['status']) ?>
                                </span>
                                <?php if ($app['status'] === 'Pending'): ?>
                                    <form method="POST" onsubmit="return confirm('Withdraw this application?');">
                                        <input type="hidden" name="withdraw_id" value="<?= $app['id'] ?>">
                                        <button type="submit" class="btn btn-outline">Withdraw</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p class="text-muted">No applications yet. <a href="browse_jobs.php">Browse open work &rarr;</a></p>
                <?php endif; ?>
            </div>

            <!-- Right: Skills & Open Work -->
            <div style="display: flex; flex-direction: column; gap: 1.5rem;">
                <div class="card">
                    <h3>My Skills</h3>
                    <div class="divider"></div>
                    <?php if (!empty($student['skills'])): ?>
                        <div class="skill-tags">
                            <?php foreach (explode(',', $student['skills']) as $skill): ?>
                                <span class="skill-tag"><?= htmlspecialchars(trim($skill)) ?></span>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <p class="text-muted">No skills listed yet.</p>
                    <?php endif; ?>
                    <div style="margin-top: 1.25rem;">
                        <a href="profile.php" class="btn btn-outline btn-full">Edit Profile & CV</a>
                    </div>
                </div>

                <div class="card">
                    <h3>Latest Opportunities</h3>
                    <div class="divider"></div>
                    <?php if ($jobs): ?>
                        <?php foreach ($jobs as $job): ?>
                            <div style="margin-bottom: 1rem;">
                                <strong><?= htmlspecialchars($job['title']) ?></strong>
                                <p class="text-muted" style="margin-bottom: 0.4rem;"><?= htmlspecialchars($job['job_type']) ?></p>
                                <a href="apply.php?job_id=<?= $job['id'] ?>" class="btn btn-student">Apply Now</a>
                            </div>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <p class="text-muted">No open jobs right now.</p>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</main>

<footer class="site-footer">
    <div class="container footer-inner">
        <span>&copy; <?= date('Y') ?> SkillBridge Local</span>
        <span>Student Portal</span>
    </div>
</footer>

</body>
</html>
