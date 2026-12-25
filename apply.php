<?php
declare(strict_types=1);

/**
 * Submit Project Application (apply.php)
 * Assigned to: Yilikal (Branch: feature/yilikal-student-dashboard)
 *
 * Allows logged-in university students to inspect an open micro-project
 * and submit an application with a cover note and optional sample work URL.
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

// Only logged-in students can apply to projects
require_role('student');

$studentId = (int) current_user_id();
$projectId = (int) ($_GET['project_id'] ?? $_POST['project_id'] ?? $_GET['job_id'] ?? 0);

$project             = null;
$existingApplication = null;
$studentProfile      = null;
$errors              = [];
$coverNote           = '';
$sampleWorkUrl       = '';

/**
 * Helper: Validates that an optional URL uses http:// or https:// safely.
 */
function is_valid_http_url(string $url): bool
{
    if (!filter_var($url, FILTER_VALIDATE_URL)) {
        return false;
    }
    $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
    return in_array($scheme, ['http', 'https'], true);
}

// 1. Fetch project details and check if the student already applied
if ($projectId > 0) {
    try {
        $projectStmt = $pdo->prepare(
            'SELECT p.id, p.business_id, p.title, p.description, p.skills_required,
                    p.budget, p.deadline, p.status, p.created_at,
                    COALESCE(NULLIF(bp.company_name, \'\'), u.full_name) AS company_name,
                    bp.category, bp.location, bp.website_url
             FROM projects p
             INNER JOIN users u ON u.id = p.business_id
             LEFT JOIN business_profiles bp ON bp.user_id = p.business_id
             WHERE p.id = :project_id
             LIMIT 1'
        );
        $projectStmt->execute([':project_id' => $projectId]);
        $project = $projectStmt->fetch() ?: null;

        if ($project) {
            // Check for an existing application by this student to prevent duplicates
            $appStmt = $pdo->prepare(
                'SELECT id, cover_note, sample_work_url, status, applied_at
                 FROM applications
                 WHERE project_id = :project_id AND student_id = :student_id
                 LIMIT 1'
            );
            $appStmt->execute([
                ':project_id' => $projectId,
                ':student_id' => $studentId,
            ]);
            $existingApplication = $appStmt->fetch() ?: null;
        }

        // Load student profile snippet to remind students if their skills/bio are empty
        $profileStmt = $pdo->prepare(
            'SELECT department, academic_year, skills, portfolio_url
             FROM student_profiles
             WHERE user_id = :user_id
             LIMIT 1'
        );
        $profileStmt->execute([':user_id' => $studentId]);
        $studentProfile = $profileStmt->fetch() ?: null;
    } catch (PDOException $e) {
        $errors[] = 'Could not load project details right now. Please try again shortly.';
    }
}

// Pre-fill optional sample link with student's saved portfolio URL on initial GET
if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $studentProfile && !empty($studentProfile['portfolio_url'])) {
    $sampleWorkUrl = (string) $studentProfile['portfolio_url'];
}

// 2. Handle Application Submission (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $coverNote     = trim((string) ($_POST['cover_note'] ?? ''));
    $sampleWorkUrl = trim((string) ($_POST['sample_work_url'] ?? ''));

    if (!$project) {
        $errors[] = 'The selected project could not be found.';
    } elseif ($project['status'] !== 'open') {
        $errors[] = 'This project is no longer open for new applications.';
    } elseif ($existingApplication) {
        $errors[] = 'You have already applied to this project.';
    }

    if ($coverNote === '' || mb_strlen($coverNote) < 20) {
        $errors[] = 'Please write a cover note of at least 20 characters explaining why you are a great fit.';
    } elseif (mb_strlen($coverNote) > 3000) {
        $errors[] = 'Your cover note is too long (maximum 3,000 characters).';
    }

    if ($sampleWorkUrl !== '') {
        if (mb_strlen($sampleWorkUrl) > 255) {
            $errors[] = 'Sample work URL must be 255 characters or fewer.';
        } elseif (!is_valid_http_url($sampleWorkUrl)) {
            $errors[] = 'Please enter a valid sample work link starting with https:// or http://.';
        }
    }

    if (empty($errors)) {
        try {
            $insertStmt = $pdo->prepare(
                'INSERT INTO applications (project_id, student_id, cover_note, sample_work_url, status)
                 VALUES (:project_id, :student_id, :cover_note, :sample_work_url, :status)'
            );
            $insertStmt->execute([
                ':project_id'      => $projectId,
                ':student_id'      => $studentId,
                ':cover_note'      => $coverNote,
                ':sample_work_url' => $sampleWorkUrl !== '' ? $sampleWorkUrl : null,
                ':status'          => 'pending',
            ]);

            set_flash('success', 'Application submitted for "' . $project['title'] . '"! You can track its status below.');
            header('Location: ' . BASE_URL . '/student/dashboard.php');
            exit;
        } catch (PDOException $e) {
            // Gracefully handle unique constraint violation (SQLSTATE 23000)
            if ((string) $e->getCode() === '23000') {
                $errors[] = 'You have already submitted an application for this project.';
            } else {
                $errors[] = 'Unable to submit your application right now. Please try again.';
            }
        }
    }
}

// Parse comma-separated skills for badges
$requiredSkills = [];
if ($project && !empty($project['skills_required'])) {
    $requiredSkills = array_filter(
        array_map('trim', explode(',', (string) $project['skills_required'])),
        static fn(string $skill): bool => $skill !== ''
    );
}

// Calculate friendly deadline hint
$deadlineLabel = '';
$isPastDeadline = false;
if ($project && !empty($project['deadline'])) {
    try {
        $deadlineDate = new DateTimeImmutable((string) $project['deadline']);
        $today        = new DateTimeImmutable('today');
        $diffDays     = (int) $today->diff($deadlineDate)->format('%r%a');
        $deadlineLabel = $deadlineDate->format('M j, Y');
        $isPastDeadline = $diffDays < 0;
    } catch (Exception $e) {
        $deadlineLabel = (string) $project['deadline'];
    }
}

$pageTitle = $project ? 'Apply: ' . $project['title'] : 'Apply for Project';
require_once __DIR__ . '/includes/header.php';
?>

<style>
    .apply-grid {
        display: grid;
        grid-template-columns: minmax(0, 1.35fr) minmax(290px, 0.95fr);
        gap: 1.5rem;
        align-items: start;
    }

    @media (max-width: 860px) {
        .apply-grid {
            grid-template-columns: 1fr;
        }
    }

    .project-meta-row {
        display: flex;
        flex-wrap: wrap;
        gap: 0.75rem 1.25rem;
        margin: 1rem 0 1.25rem;
        padding: 0.9rem 1rem;
        background-color: var(--color-surface-subtle, #faf7f2);
        border: 1px solid var(--color-border, #ece6dc);
        border-radius: 10px;
    }

    .meta-item {
        display: flex;
        flex-direction: column;
        gap: 0.15rem;
    }

    .meta-label {
        font-size: 0.75rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: var(--color-text-muted, #5c5973);
    }

    .meta-value {
        font-size: 0.98rem;
        font-weight: 700;
        color: var(--color-text, #1d1a42);
    }

    .meta-value.budget-highlight {
        color: #0e7d54;
    }

    .status-chip {
        display: inline-flex;
        align-items: center;
        padding: 0.25rem 0.7rem;
        border-radius: 999px;
        font-size: 0.78rem;
        font-weight: 700;
        text-transform: capitalize;
    }

    .status-open,
    .status-accepted,
    .status-completed {
        background-color: #e6f7f0;
        color: #0e7d54;
    }

    .status-pending,
    .status-in_progress,
    .status-submitted {
        background-color: #fef3c7;
        color: #92400e;
    }

    .status-rejected,
    .status-cancelled {
        background-color: #fbece8;
        color: #b42318;
    }

    .project-description-box {
        line-height: 1.65;
        color: var(--color-text, #1d1a42);
        margin-bottom: 1.25rem;
    }

    .profile-reminder {
        margin-top: 1rem;
        padding: 0.85rem 1rem;
        border-radius: 10px;
        background-color: #faf7f2;
        border: 1px dashed #d5cab8;
        font-size: 0.9rem;
    }

    .empty-state-box {
        text-align: center;
        padding: 2.5rem 1.5rem;
    }

    .empty-state-box h2 {
        margin-bottom: 0.5rem;
    }

    .empty-state-box p {
        max-width: 520px;
        margin: 0 auto 1.25rem;
    }

    .existing-note-box {
        margin-top: 0.75rem;
        padding: 0.85rem 1rem;
        background: #faf7f2;
        border-radius: 8px;
        border: 1px solid #ece6dc;
        font-size: 0.92rem;
        line-height: 1.55;
    }
</style>

<div class="page-header">
    <div>
        <h1>Apply for Project</h1>
        <p class="text-muted">Pitch your skills to the local business with a clear cover note and sample work.</p>
    </div>
    <div style="display: flex; gap: 0.65rem; flex-wrap: wrap;">
        <a href="<?= BASE_URL ?>/browse_projects.php" class="btn btn-outline">Browse Projects</a>
        <a href="<?= BASE_URL ?>/student/dashboard.php" class="btn btn-outline">My Dashboard</a>
    </div>
</div>

<?php if (!$project): ?>
    <section class="card empty-state-box">
        <h2>Project Not Found</h2>
        <p class="text-muted">
            We couldn't find an open project matching that link. Browse available local micro-projects to choose one to apply for.
        </p>
        <a href="<?= BASE_URL ?>/browse_projects.php" class="btn btn-student">Browse Open Projects</a>
    </section>
<?php else: ?>
    <div class="apply-grid">
        <!-- Left Column: Application Form or Already-Applied State -->
        <section class="card">
            <?php if ($existingApplication): ?>
                <div style="display: flex; justify-content: space-between; align-items: center; gap: 0.75rem; flex-wrap: wrap; margin-bottom: 0.75rem;">
                    <h2 style="margin: 0;">You Already Applied</h2>
                    <span class="status-chip status-<?= e($existingApplication['status']) ?>">
                        <?= e(str_replace('_', ' ', $existingApplication['status'])) ?>
                    </span>
                </div>
                <p class="text-muted">
                    You submitted an application for this project on
                    <strong><?= e(date('M j, Y', strtotime((string) $existingApplication['applied_at']))) ?></strong>.
                    Duplicate applications are not allowed.
                </p>

                <div class="existing-note-box">
                    <strong>Your Submitted Cover Note:</strong>
                    <p style="margin-top: 0.4rem;"><?= nl2br(e($existingApplication['cover_note'])) ?></p>
                    <?php if (!empty($existingApplication['sample_work_url'])): ?>
                        <p style="margin-top: 0.65rem;">
                            <strong>Sample Link:</strong>
                            <a href="<?= e($existingApplication['sample_work_url']) ?>" target="_blank" rel="noopener noreferrer">
                                <?= e($existingApplication['sample_work_url']) ?> &nearr;
                            </a>
                        </p>
                    <?php endif; ?>
                </div>

                <div style="margin-top: 1.25rem; display: flex; gap: 0.75rem; flex-wrap: wrap;">
                    <a href="<?= BASE_URL ?>/student/dashboard.php" class="btn btn-student">Go to My Dashboard</a>
                    <a href="<?= BASE_URL ?>/browse_projects.php" class="btn btn-outline">Find More Projects</a>
                </div>

            <?php elseif ($project['status'] !== 'open'): ?>
                <h2>Applications Closed</h2>
                <p class="text-muted" style="margin: 0.65rem 0 1.25rem;">
                    This project currently has status
                    <strong><?= e(str_replace('_', ' ', $project['status'])) ?></strong>
                    and is no longer accepting new student applications.
                </p>
                <a href="<?= BASE_URL ?>/browse_projects.php" class="btn btn-student">Browse Open Projects</a>

            <?php else: ?>
                <h2 style="margin-bottom: 0.35rem;">Submit Your Application</h2>
                <p class="text-muted" style="margin-bottom: 1.25rem;">
                    Applying as <strong><?= e(current_user_name()) ?></strong>. Your Student Profile details will also be visible to the business.
                </p>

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

                <?php if ($isPastDeadline): ?>
                    <div class="alert alert-info" role="status">
                        Heads up: The posted deadline (<?= e($deadlineLabel) ?>) has passed, though the business still keeps this project open.
                    </div>
                <?php endif; ?>

                <form method="POST" action="" novalidate>
                    <?= csrf_field() ?>
                    <input type="hidden" name="project_id" value="<?= (int) $project['id'] ?>">

                    <div class="form-group">
                        <label for="cover_note">Cover Note / Pitch <span aria-hidden="true" style="color: #dc563c;">*</span></label>
                        <textarea
                            id="cover_note"
                            name="cover_note"
                            rows="6"
                            class="form-control"
                            minlength="20"
                            maxlength="3000"
                            placeholder="Explain your relevant skills, how you plan to complete this micro-project before the deadline, and any similar work you've done..."
                            required
                        ><?= e($coverNote) ?></textarea>
                        <p class="form-hint">Minimum 20 characters. Be clear, polite, and specific to the project requirements.</p>
                    </div>

                    <div class="form-group">
                        <label for="sample_work_url">Sample Work / Portfolio Link (optional)</label>
                        <input
                            type="url"
                            id="sample_work_url"
                            name="sample_work_url"
                            class="form-control"
                            value="<?= e($sampleWorkUrl) ?>"
                            placeholder="https://github.com/yourname/project or https://behance.net/..."
                            maxlength="255"
                        >
                        <p class="form-hint">Share a GitHub repo, Google Drive folder, Canva/Figma link, or live website showing your previous work.</p>
                    </div>

                    <div style="display: flex; gap: 0.75rem; flex-wrap: wrap; align-items: center;">
                        <button type="submit" class="btn btn-student">
                            Submit Application
                        </button>
                        <a href="<?= BASE_URL ?>/browse_projects.php" class="btn btn-outline">Cancel</a>
                    </div>
                </form>

                <?php if (!$studentProfile || trim((string) ($studentProfile['skills'] ?? '')) === ''): ?>
                    <div class="profile-reminder">
                        <strong>Tip:</strong> Businesses review your student profile before hiring.
                        <a href="<?= BASE_URL ?>/student/profile.php">Add your skills and department</a> to strengthen your application!
                    </div>
                <?php endif; ?>
            <?php endif; ?>
        </section>

        <!-- Right Column: Project Overview Summary -->
        <aside class="card">
            <div style="display: flex; justify-content: space-between; align-items: center; gap: 0.5rem; flex-wrap: wrap; margin-bottom: 0.65rem;">
                <span class="role-pill role-pill-business" style="margin: 0;">Project Overview</span>
                <span class="status-chip status-<?= e($project['status']) ?>">
                    <?= e(str_replace('_', ' ', $project['status'])) ?>
                </span>
            </div>

            <h2 style="margin-bottom: 0.3rem;"><?= e($project['title']) ?></h2>
            <p class="text-muted">
                Posted by <strong><?= e($project['company_name']) ?></strong>
                <?php if (!empty($project['location'])): ?>
                    &middot; <?= e($project['location']) ?>
                <?php endif; ?>
            </p>

            <div class="project-meta-row">
                <div class="meta-item">
                    <span class="meta-label">Budget</span>
                    <span class="meta-value budget-highlight">ETB <?= number_format((float) $project['budget'], 2) ?></span>
                </div>
                <div class="meta-item">
                    <span class="meta-label">Deadline</span>
                    <span class="meta-value"><?= e($deadlineLabel) ?></span>
                </div>
                <?php if (!empty($project['category'])): ?>
                    <div class="meta-item">
                        <span class="meta-label">Category</span>
                        <span class="meta-value"><?= e($project['category']) ?></span>
                    </div>
                <?php endif; ?>
            </div>

            <h3 style="font-size: 0.95rem; margin-bottom: 0.45rem;">Project Description</h3>
            <div class="project-description-box">
                <?= nl2br(e($project['description'])) ?>
            </div>

            <h3 style="font-size: 0.95rem; margin-bottom: 0.5rem;">Skills Required</h3>
            <?php if (!empty($requiredSkills)): ?>
                <div class="skill-tags" style="margin-bottom: 1rem;">
                    <?php foreach ($requiredSkills as $skill): ?>
                        <span class="skill-tag"><?= e($skill) ?></span>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <p class="text-muted" style="margin-bottom: 1rem;">No specific skill tags listed.</p>
            <?php endif; ?>

            <?php if (!empty($project['website_url'])): ?>
                <hr class="divider">
                <p style="font-size: 0.9rem; margin: 0;">
                    <strong>Business Website:</strong>
                    <a href="<?= e($project['website_url']) ?>" target="_blank" rel="noopener noreferrer">
                        Visit Website &nearr;
                    </a>
                </p>
            <?php endif; ?>
        </aside>
    </div>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>