<?php
declare(strict_types=1);

/**
 * Student Profile Page (student/profile.php)
 * Allows University Students to create and update their skill tags, department,
 * academic year, bio, and external portfolio link.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';

// Only logged-in students can access this page
require_role('student');

$userId = current_user_id();
$errors = [];

// Academic year options
$yearOptions = [
    '1st Year',
    '2nd Year',
    '3rd Year',
    '4th Year',
    '5th Year',
    'Graduate / Masters',
];

// Handle Profile Update (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $fullName     = trim((string) ($_POST['full_name'] ?? ''));
    $department   = trim((string) ($_POST['department'] ?? ''));
    $academicYear = trim((string) ($_POST['academic_year'] ?? ''));
    $rawSkills    = trim((string) ($_POST['skills'] ?? ''));
    $bio          = trim((string) ($_POST['bio'] ?? ''));
    $portfolioUrl = trim((string) ($_POST['portfolio_url'] ?? ''));

    // Normalize comma-separated skill tags (trim spaces, drop empties, remove duplicates)
    $skillList = array_filter(
        array_map('trim', explode(',', $rawSkills)),
        static fn(string $s): bool => $s !== ''
    );
    $skillList = array_values(array_unique($skillList));
    $cleanSkills = implode(', ', $skillList);

    // Validation
    if ($fullName === '' || mb_strlen($fullName) < 2) {
        $errors[] = 'Full name must be at least 2 characters.';
    }

    if (mb_strlen($department) > 120) {
        $errors[] = 'Department name must be 120 characters or fewer.';
    }

    if ($academicYear !== '' && !in_array($academicYear, $yearOptions, true)) {
        $errors[] = 'Please select a valid academic year.';
    }

    if (mb_strlen($cleanSkills) > 500) {
        $errors[] = 'Skills list is too long (maximum 500 characters).';
    }

    if ($portfolioUrl !== '' && !filter_var($portfolioUrl, FILTER_VALIDATE_URL)) {
        $errors[] = 'Please enter a valid Portfolio / GitHub URL (including https://).';
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            // Update user's display name
            $updateUser = $pdo->prepare('UPDATE users SET full_name = :full_name WHERE id = :id');
            $updateUser->execute([
                ':full_name' => $fullName,
                ':id'        => $userId,
            ]);

            // Upsert student profile row
            $upsertProfile = $pdo->prepare(
                'INSERT INTO student_profiles (user_id, department, academic_year, skills, bio, portfolio_url)
                 VALUES (:user_id, :department, :academic_year, :skills, :bio, :portfolio_url)
                 ON DUPLICATE KEY UPDATE
                    department    = VALUES(department),
                    academic_year = VALUES(academic_year),
                    skills        = VALUES(skills),
                    bio           = VALUES(bio),
                    portfolio_url = VALUES(portfolio_url)'
            );
            $upsertProfile->execute([
                ':user_id'       => $userId,
                ':department'    => $department,
                ':academic_year' => $academicYear,
                ':skills'        => $cleanSkills,
                ':bio'           => $bio,
                ':portfolio_url' => $portfolioUrl,
            ]);

            $pdo->commit();

            // Keep session name synced with DB
            $_SESSION['full_name'] = $fullName;

            set_flash('success', 'Your student profile has been saved successfully!');
            header('Location: ' . BASE_URL . '/student/profile.php');
            exit;
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = 'Could not save profile: ' . $e->getMessage();
        }
    }
}

// Fetch current student profile data
$stmt = $pdo->prepare(
    'SELECT u.full_name, u.email,
            sp.department, sp.academic_year, sp.skills, sp.bio, sp.portfolio_url
     FROM users u
     LEFT JOIN student_profiles sp ON sp.user_id = u.id
     WHERE u.id = :id
     LIMIT 1'
);
$stmt->execute([':id' => $userId]);
$profile = $stmt->fetch() ?: [];

// Preserve submitted values if validation failed
$form = [
    'full_name'     => $_POST['full_name']     ?? ($profile['full_name'] ?? ''),
    'email'         => $profile['email']       ?? '',
    'department'    => $_POST['department']    ?? ($profile['department'] ?? ''),
    'academic_year' => $_POST['academic_year'] ?? ($profile['academic_year'] ?? ''),
    'skills'        => $_POST['skills']        ?? ($profile['skills'] ?? ''),
    'bio'           => $_POST['bio']           ?? ($profile['bio'] ?? ''),
    'portfolio_url' => $_POST['portfolio_url'] ?? ($profile['portfolio_url'] ?? ''),
];

// Parse skills into an array for badge preview
$previewSkills = array_filter(
    array_map('trim', explode(',', (string) $form['skills'])),
    static fn(string $s): bool => $s !== ''
);

// Calculate simple profile completeness percentage
$filledFields = 0;
foreach (['full_name', 'department', 'academic_year', 'skills', 'bio'] as $key) {
    if (trim((string) $form[$key]) !== '') {
        $filledFields++;
    }
}
$completeness = (int) round(($filledFields / 5) * 100);

$pageTitle = 'Student Profile';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>Student Profile</h1>
        <p class="text-muted">Keep your skills and bio updated so local businesses can confidently hire you.</p>
    </div>
    <a href="<?= BASE_URL ?>/browse_projects.php" class="btn btn-outline">Browse Open Projects</a>
</div>

<div class="profile-layout">
    <!-- Left Column: Edit Form -->
    <section class="card">
        <h2 style="margin-bottom: 1rem;">Edit Profile Details</h2>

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

            <div class="form-row-2">
                <div class="form-group">
                    <label for="full_name">Full Name</label>
                    <input
                        type="text"
                        id="full_name"
                        name="full_name"
                        class="form-control"
                        value="<?= e($form['full_name']) ?>"
                        required
                    >
                </div>

                <div class="form-group">
                    <label for="email">Account Email</label>
                    <input
                        type="email"
                        id="email"
                        class="form-control"
                        value="<?= e($form['email']) ?>"
                        disabled
                    >
                </div>
            </div>

            <div class="form-row-2">
                <div class="form-group">
                    <label for="department">Department / Major</label>
                    <input
                        type="text"
                        id="department"
                        name="department"
                        class="form-control"
                        value="<?= e($form['department']) ?>"
                        placeholder="e.g., Computer Science, Graphic Design"
                    >
                </div>

                <div class="form-group">
                    <label for="academic_year">Academic Year</label>
                    <select id="academic_year" name="academic_year" class="form-control">
                        <option value="">-- Select Year --</option>
                        <?php foreach ($yearOptions as $option): ?>
                            <option value="<?= e($option) ?>" <?= $form['academic_year'] === $option ? 'selected' : '' ?>>
                                <?= e($option) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label for="skills">Skill Tags (comma-separated)</label>
                <input
                    type="text"
                    id="skills"
                    name="skills"
                    class="form-control"
                    value="<?= e($form['skills']) ?>"
                    placeholder="e.g., HTML, CSS, PHP, Graphic Design, Video Editing"
                >
                <p class="form-hint">Separate each skill with a comma. These tags help match you with local projects.</p>
            </div>

            <div class="form-group">
                <label for="bio">Short Bio &amp; Experience</label>
                <textarea
                    id="bio"
                    name="bio"
                    rows="4"
                    class="form-control"
                    placeholder="Introduce yourself, your strengths, and the types of small projects you enjoy working on..."
                ><?= e($form['bio']) ?></textarea>
            </div>

            <div class="form-group">
                <label for="portfolio_url">External Portfolio / GitHub / Behance Link (optional)</label>
                <input
                    type="url"
                    id="portfolio_url"
                    name="portfolio_url"
                    class="form-control"
                    value="<?= e($form['portfolio_url']) ?>"
                    placeholder="https://github.com/yourusername"
                >
            </div>

            <button type="submit" class="btn btn-student">
                Save Student Profile
            </button>
        </form>
    </section>

    <!-- Right Column: Live Business-Facing Preview -->
    <aside class="card profile-preview">
        <div class="profile-completeness">
            <div class="completeness-header">
                <strong>Profile Strength</strong>
                <span><?= $completeness ?>%</span>
            </div>
            <div class="progress-track">
                <div class="progress-fill student-fill" style="width: <?= $completeness ?>%;"></div>
            </div>
        </div>

        <hr class="divider">

        <span class="nav-user-pill pill-student" style="margin-bottom: 0.75rem;">Student Preview</span>
        <h3 style="margin-bottom: 0.25rem;"><?= e($form['full_name'] ?: 'Your Name') ?></h3>
        <p class="text-muted" style="margin-bottom: 1rem;">
            <?= e($form['department'] ?: 'Department not set') ?>
            <?php if ($form['academic_year'] !== ''): ?>
                &middot; <?= e($form['academic_year']) ?>
            <?php endif; ?>
        </p>

        <div class="profile-section">
            <h4>Skills</h4>
            <?php if (!empty($previewSkills)): ?>
                <div class="skill-tags">
                    <?php foreach ($previewSkills as $skill): ?>
                        <span class="skill-tag"><?= e($skill) ?></span>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="text-muted">No skills added yet.</p>
            <?php endif; ?>
        </div>

        <div class="profile-section">
            <h4>About</h4>
            <p><?= $form['bio'] !== '' ? nl2br(e($form['bio'])) : '<span class="text-muted">Add a short bio to stand out to businesses.</span>' ?></p>
        </div>

        <?php if ($form['portfolio_url'] !== ''): ?>
            <div class="profile-section">
                <h4>External Link</h4>
                <a href="<?= e($form['portfolio_url']) ?>" target="_blank" rel="noopener noreferrer">
                    <?= e($form['portfolio_url']) ?> &nearr;
                </a>
            </div>
        <?php endif; ?>
    </aside>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>