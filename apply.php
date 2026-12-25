<?php
session_start();
require_once '../db.php'; // Change to 'db.php' if db.php is inside student/

// Check if logged in as student
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'student') {
    header("Location: ../login.php");
    exit();
}

$student_id = $_SESSION['user_id'];
$job_id = isset($_GET['job_id']) ? (int)$_GET['job_id'] : 0;

// Fetch open job
$jobStmt = $pdo->prepare("SELECT * FROM jobs WHERE id = ? AND status = 'open'");
$jobStmt->execute([$job_id]);
$job = $jobStmt->fetch();

if (!$job) {
    die("Job not found or closed.");
}

// Check if already applied
$checkStmt = $pdo->prepare("SELECT id FROM applications WHERE job_id = ? AND student_id = ?");
$checkStmt->execute([$job_id, $student_id]);
$already_applied = $checkStmt->fetch();

// Fetch saved profile CV
$profileStmt = $pdo->prepare("SELECT cv_path FROM student_profiles WHERE user_id = ?");
$profileStmt->execute([$student_id]);
$default_cv = $profileStmt->fetchColumn() ?: '';

$error = "";
$success = false;

// Handle form submit
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$already_applied) {
    $cover_letter = trim($_POST['cover_letter'] ?? '');
    $cv_option = $_POST['cv_option'] ?? 'upload';
    $cv_file = '';

    if (empty($cover_letter)) {
        $error = "Please write a short cover letter.";
    } elseif ($cv_option === 'default' && !empty($default_cv)) {
        $cv_file = $default_cv;
    } elseif (isset($_FILES['resume']) && $_FILES['resume']['error'] === UPLOAD_ERR_OK) {
        $ext = strtolower(pathinfo($_FILES['resume']['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['pdf', 'doc', 'docx'])) {
            $error = "Only PDF, DOC, or DOCX files are allowed.";
        } else {
            if (!is_dir('uploads/resumes')) {
                mkdir('uploads/resumes', 0755, true);
            }
            $cv_file = 'uploads/resumes/' . $student_id . '_' . time() . '.' . $ext;
            move_uploaded_file($_FILES['resume']['tmp_name'], $cv_file);
        }
    } else {
        $error = "Please attach your CV/Resume.";
    }

    if (empty($error)) {
        $insert = $pdo->prepare("INSERT INTO applications (job_id, student_id, cover_letter, cv_file, status, applied_at) VALUES (?, ?, ?, ?, 'Pending', NOW())");
        $insert->execute([$job_id, $student_id, $cover_letter, $cv_file]);
        $success = true;
        $already_applied = true;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Apply — SkillBridge Local</title>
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
        <div class="page-header">
            <div>
                <h1>Apply for <?= htmlspecialchars($job['title']) ?></h1>
                <p class="text-muted"><?= htmlspecialchars($job['job_type']) ?></p>
            </div>
            <a href="dashboard.php" class="btn btn-outline">&larr; Back</a>
        </div>

        <div class="profile-layout">
            <!-- Left: Simple Application Form -->
            <div class="card">
                <?php if ($success): ?>
                    <div class="alert alert-success">
                        Application sent! <a href="dashboard.php"><strong>Return to Dashboard</strong></a>
                    </div>
                <?php elseif ($already_applied): ?>
                    <div class="alert alert-info">
                        You already applied for this job. <a href="dashboard.php"><strong>Check status</strong></a>
                    </div>
                <?php else: ?>
                    <?php if ($error): ?>
                        <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
                    <?php endif; ?>

                    <form method="POST" enctype="multipart/form-data">
                        <div class="form-group">
                            <label for="cover_letter">Why are you a good fit? *</label>
                            <textarea id="cover_letter" name="cover_letter" rows="5" class="form-control" placeholder="Write a short message about your skills and availability..." required></textarea>
                        </div>

                        <div class="form-group">
                            <label>Resume / CV *</label>
                            <?php if (!empty($default_cv)): ?>
                                <div class="role-selector" style="margin-bottom: 0.75rem;">
                                    <div class="role-option">
                                        <input type="radio" name="cv_option" id="cv_default" value="default" checked>
                                        <label for="cv_default">
                                            <strong>Use Profile CV</strong>
                                            <span>Saved on account</span>
                                        </label>
                                    </div>
                                    <div class="role-option">
                                        <input type="radio" name="cv_option" id="cv_upload" value="upload">
                                        <label for="cv_upload">
                                            <strong>Upload New CV</strong>
                                            <span>PDF or DOCX</span>
                                        </label>
                                    </div>
                                </div>
                            <?php else: ?>
                                <input type="hidden" name="cv_option" value="upload">
                            <?php endif; ?>
                            <input type="file" name="resume" class="form-control" accept=".pdf,.doc,.docx">
                        </div>

                        <button type="submit" class="btn btn-student btn-full">Submit Application</button>
                    </form>
                <?php endif; ?>
            </div>

            <!-- Right: Job Details -->
            <div class="card">
                <h3>Job Details</h3>
                <div class="divider"></div>
                <p><?= nl2br(htmlspecialchars($job['description'])) ?></p>

                <?php if (!empty($job['required_skills'])): ?>
                    <div class="profile-section">
                        <h4>Required Skills</h4>
                        <div class="skill-tags">
                            <?php foreach (explode(',', $job['required_skills']) as $skill): ?>
                                <span class="skill-tag"><?= htmlspecialchars(trim($skill)) ?></span>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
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
