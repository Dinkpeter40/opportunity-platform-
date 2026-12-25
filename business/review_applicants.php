<?php
declare(strict_types=1);

/**
 * Review Applicants, Hire & Rate Student (business/review_applicants.php)
 * Assigned to: Tefsa (Branch: feature/tefsa-hiring-rating)
 *
 * Allows a logged-in business owner to:
 * 1. Inspect all student applicants for one of their projects (profile, skills, cover note, sample link).
 * 2. Hire a candidate (sets chosen application -> 'accepted', declines other pending -> 'rejected',
 *    and moves project -> 'in_progress' inside a PDO transaction) or decline an individual applicant.
 * 3. Review the hired student's submitted deliverable URL and submit a 1–5 star rating + feedback,
 *    atomically completing the application/project and publishing a verified record in `portfolio_items`.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';

// Only logged-in business accounts can access this page
require_role('business');

$businessId = (int) current_user_id();
$projectId  = (int) ($_GET['project_id'] ?? $_POST['project_id'] ?? 0);
$errors     = [];
$project    = null;

// Preserve submitted rating form values if validation fails
$ratingForm = [
    'application_id' => 0,
    'rating'         => 5,
    'feedback'       => '',
];

// 1. Fetch the project and verify it belongs to the logged-in business
if ($projectId > 0) {
    try {
        $projectStmt = $pdo->prepare(
            'SELECT id, business_id, title, description, skills_required,
                    budget, deadline, status, created_at
             FROM projects
             WHERE id = :id AND business_id = :business_id
             LIMIT 1'
        );
        $projectStmt->execute([
            ':id'          => $projectId,
            ':business_id' => $businessId,
        ]);
        $project = $projectStmt->fetch() ?: null;
    } catch (PDOException $e) {
        $errors[] = 'Could not load project details right now. Please try again shortly.';
    }
}

// 2. Handle Business Actions (Hire, Reject, Complete & Rate) via POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $project !== null) {
    verify_csrf();

    $action        = (string) ($_POST['action'] ?? '');
    $applicationId = (int) ($_POST['application_id'] ?? 0);

    if ($applicationId <= 0) {
        $errors[] = 'Invalid applicant selected.';
    } elseif ($action === 'hire') {
        // Hire one pending applicant for an open project (transactional)
        if ($project['status'] !== 'open') {
            $errors[] = 'You can only hire an applicant while the project is open.';
        } else {
            try {
                $pdo->beginTransaction();

                // Confirm application belongs to this project and is still pending
                $appCheck = $pdo->prepare(
                    'SELECT a.id, a.status, u.full_name
                     FROM applications a
                     INNER JOIN users u ON u.id = a.student_id
                     WHERE a.id = :app_id AND a.project_id = :project_id
                     LIMIT 1'
                );
                $appCheck->execute([
                    ':app_id'     => $applicationId,
                    ':project_id' => $projectId,
                ]);
                $targetApp = $appCheck->fetch();

                if (!$targetApp) {
                    $pdo->rollBack();
                    $errors[] = 'Application not found for this project.';
                } elseif ($targetApp['status'] !== 'pending') {
                    $pdo->rollBack();
                    $errors[] = 'Only pending applications can be hired.';
                } else {
                    // 1) Mark selected applicant as accepted
                    $acceptStmt = $pdo->prepare(
                        'UPDATE applications
                         SET status = :accepted
                         WHERE id = :app_id AND project_id = :project_id'
                    );
                    $acceptStmt->execute([
                        ':accepted'   => 'accepted',
                        ':app_id'     => $applicationId,
                        ':project_id' => $projectId,
                    ]);

                    // 2) Decline all other pending applicants on this project
                    $rejectOthersStmt = $pdo->prepare(
                        'UPDATE applications
                         SET status = :rejected
                         WHERE project_id = :project_id
                           AND id <> :app_id
                           AND status = :pending'
                    );
                    $rejectOthersStmt->execute([
                        ':rejected'   => 'rejected',
                        ':project_id' => $projectId,
                        ':app_id'     => $applicationId,
                        ':pending'    => 'pending',
                    ]);

                    // 3) Move project status to in_progress
                    $updateProjectStmt = $pdo->prepare(
                        'UPDATE projects
                         SET status = :in_progress
                         WHERE id = :project_id AND business_id = :business_id'
                    );
                    $updateProjectStmt->execute([
                        ':in_progress' => 'in_progress',
                        ':project_id'  => $projectId,
                        ':business_id' => $businessId,
                    ]);

                    $pdo->commit();

                    set_flash(
                        'success',
                        'You hired ' . $targetApp['full_name'] . '! The project is now In Progress and other pending applications were declined.'
                    );
                    header('Location: ' . BASE_URL . '/business/review_applicants.php?project_id=' . $projectId);
                    exit;
                }
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $errors[] = 'Could not complete hiring right now. Please try again.';
            }
        }
    } elseif ($action === 'reject') {
        // Decline a single pending applicant while keeping the project open
        if ($project['status'] !== 'open') {
            $errors[] = 'You can only decline pending applicants while the project is open.';
        } else {
            try {
                $rejectStmt = $pdo->prepare(
                    'UPDATE applications
                     SET status = :rejected
                     WHERE id = :app_id
                       AND project_id = :project_id
                       AND status = :pending'
                );
                $rejectStmt->execute([
                    ':rejected'   => 'rejected',
                    ':app_id'     => $applicationId,
                    ':project_id' => $projectId,
                    ':pending'    => 'pending',
                ]);

                if ($rejectStmt->rowCount() > 0) {
                    set_flash('info', 'Applicant has been declined.');
                    header('Location: ' . BASE_URL . '/business/review_applicants.php?project_id=' . $projectId);
                    exit;
                }

                $errors[] = 'Only pending applications can be declined.';
            } catch (PDOException $e) {
                $errors[] = 'Could not update the applicant status right now. Please try again.';
            }
        }
    } elseif ($action === 'complete_and_rate') {
        // Approve submitted deliverable, complete project, and publish verified portfolio item
        $rating   = (int) ($_POST['rating'] ?? 0);
        $feedback = trim((string) ($_POST['feedback'] ?? ''));

        $ratingForm = [
            'application_id' => $applicationId,
            'rating'         => $rating,
            'feedback'       => $feedback,
        ];

        if ($project['status'] !== 'in_progress') {
            $errors[] = 'Only in-progress projects with a submitted deliverable can be completed and rated.';
        }

        if ($rating < 1 || $rating > 5) {
            $errors[] = 'Please select a star rating between 1 and 5.';
        }

        if ($feedback === '' || mb_strlen($feedback) < 10) {
            $errors[] = 'Please write constructive feedback (at least 10 characters) for the student\'s verified portfolio.';
        } elseif (mb_strlen($feedback) > 2000) {
            $errors[] = 'Feedback must be 2,000 characters or fewer.';
        }

        if (empty($errors)) {
            try {
                $pdo->beginTransaction();

                // Verify the application is submitted for this project
                $subCheck = $pdo->prepare(
                    'SELECT a.id, a.student_id, a.deliverable_url, a.status, u.full_name
                     FROM applications a
                     INNER JOIN users u ON u.id = a.student_id
                     WHERE a.id = :app_id AND a.project_id = :project_id
                     LIMIT 1'
                );
                $subCheck->execute([
                    ':app_id'     => $applicationId,
                    ':project_id' => $projectId,
                ]);
                $submittedApp = $subCheck->fetch();

                if (!$submittedApp) {
                    $pdo->rollBack();
                    $errors[] = 'Submitted application not found for this project.';
                } elseif ($submittedApp['status'] !== 'submitted') {
                    $pdo->rollBack();
                    $errors[] = 'You can only rate and complete an application after the student submits their deliverable.';
                } else {
                    // 1) Mark application as completed
                    $completeApp = $pdo->prepare(
                        'UPDATE applications
                         SET status = :completed
                         WHERE id = :app_id AND project_id = :project_id'
                    );
                    $completeApp->execute([
                        ':completed'  => 'completed',
                        ':app_id'     => $applicationId,
                        ':project_id' => $projectId,
                    ]);

                    // 2) Mark project as completed
                    $completeProject = $pdo->prepare(
                        'UPDATE projects
                         SET status = :completed
                         WHERE id = :project_id AND business_id = :business_id'
                    );
                    $completeProject->execute([
                        ':completed'   => 'completed',
                        ':project_id'  => $projectId,
                        ':business_id' => $businessId,
                    ]);

                    // 3) Insert verified record into portfolio_items
                    $insertPortfolio = $pdo->prepare(
                        'INSERT INTO portfolio_items
                            (student_id, project_id, business_id, project_title,
                             skills_used, deliverable_url, rating, feedback)
                         VALUES
                            (:student_id, :project_id, :business_id, :project_title,
                             :skills_used, :deliverable_url, :rating, :feedback)'
                    );
                    $insertPortfolio->execute([
                        ':student_id'      => (int) $submittedApp['student_id'],
                        ':project_id'      => $projectId,
                        ':business_id'     => $businessId,
                        ':project_title'   => (string) $project['title'],
                        ':skills_used'     => (string) $project['skills_required'],
                        ':deliverable_url' => $submittedApp['deliverable_url'] ?: null,
                        ':rating'          => $rating,
                        ':feedback'        => $feedback,
                    ]);

                    $pdo->commit();

                    set_flash(
                        'success',
                        'Project completed! Your ' . $rating . '-star review has been added to ' . $submittedApp['full_name'] . '\'s verified portfolio.'
                    );
                    header('Location: ' . BASE_URL . '/business/review_applicants.php?project_id=' . $projectId);
                    exit;
                }
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ((string) $e->getCode() === '23000') {
                    $errors[] = 'This project has already been rated and added to the student\'s portfolio.';
                } else {
                    $errors[] = 'Could not save your rating right now. Please try again.';
                }
            }
        }
    }
}

// 3. Fetch Applicants (with Student Profiles & Past Verified Rating Stats) and Completed Portfolio Record
$applicants        = [];
$completedPortfolio = null;

if ($project !== null) {
    try {
        $appsStmt = $pdo->prepare(
            'SELECT a.id, a.project_id, a.student_id, a.cover_note, a.sample_work_url,
                    a.deliverable_url, a.status, a.applied_at, a.updated_at,
                    u.full_name AS student_name, u.email AS student_email,
                    sp.department, sp.academic_year, sp.skills, sp.bio, sp.portfolio_url,
                    (SELECT COUNT(*) FROM portfolio_items pi WHERE pi.student_id = a.student_id) AS verified_count,
                    (SELECT ROUND(AVG(pi2.rating), 1) FROM portfolio_items pi2 WHERE pi2.student_id = a.student_id) AS avg_rating
             FROM applications a
             INNER JOIN users u ON u.id = a.student_id
             LEFT JOIN student_profiles sp ON sp.user_id = a.student_id
             WHERE a.project_id = :project_id
             ORDER BY FIELD(a.status, \'submitted\', \'accepted\', \'completed\', \'pending\', \'rejected\'),
                      a.applied_at ASC'
        );
        $appsStmt->execute([':project_id' => $projectId]);
        $applicants = $appsStmt->fetchAll();

        // If the project is completed, fetch the saved verified portfolio review
        if ($project['status'] === 'completed') {
            $piStmt = $pdo->prepare(
                'SELECT pi.id, pi.student_id, pi.deliverable_url, pi.rating, pi.feedback, pi.completed_at,
                        u.full_name AS student_name
                 FROM portfolio_items pi
                 INNER JOIN users u ON u.id = pi.student_id
                 WHERE pi.project_id = :project_id
                 LIMIT 1'
            );
            $piStmt->execute([':project_id' => $projectId]);
            $completedPortfolio = $piStmt->fetch() ?: null;
        }
    } catch (PDOException $e) {
        $errors[] = 'Unable to load applicants right now. Please refresh and try again.';
    }
}

$projectStatusLabels = [
    'open'        => 'Open',
    'in_progress' => 'In Progress',
    'completed'   => 'Completed',
    'cancelled'   => 'Cancelled',
];

$appStatusLabels = [
    'pending'   => 'Pending Review',
    'accepted'  => 'Hired — In Progress',
    'submitted' => 'Deliverable Submitted',
    'completed' => 'Completed & Rated',
    'rejected'  => 'Declined',
];

$pageTitle = $project ? 'Review Applicants: ' . $project['title'] : 'Review Applicants';
require_once __DIR__ . '/../includes/header.php';
?>

<style>
    .project-summary-card {
        margin-bottom: 1.5rem;
        border-top: 4px solid #dc563c;
    }

    .summary-top {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 1rem;
        flex-wrap: wrap;
        margin-bottom: 0.75rem;
    }

    .status-badge {
        display: inline-flex;
        align-items: center;
        padding: 0.3rem 0.8rem;
        border-radius: 999px;
        font-size: 0.8rem;
        font-weight: 700;
        white-space: nowrap;
    }

    .badge-open,
    .badge-accepted {
        background-color: #e6f7f0;
        color: #0e7d54;
    }

    .badge-in_progress,
    .badge-submitted {
        background-color: #e8eefc;
        color: #2b4c9b;
    }

    .badge-pending {
        background-color: #fef3c7;
        color: #92400e;
    }

    .badge-completed {
        background-color: #d1fae5;
        color: #065f46;
    }

    .badge-rejected,
    .badge-cancelled {
        background-color: #fbece8;
        color: #b42318;
    }

    .meta-strip {
        display: flex;
        flex-wrap: wrap;
        gap: 0.55rem 1.5rem;
        font-size: 0.92rem;
        color: var(--color-text-muted, #5c5973);
        margin-bottom: 0.85rem;
    }

    .meta-strip strong {
        color: var(--color-text, #1d1a42);
    }

    .completed-banner {
        margin-bottom: 1.5rem;
        background-color: #faf7f2;
        border: 1px solid #e5dfd5;
        border-left: 4px solid #0e7d54;
    }

    .star-display {
        color: #d97706;
        font-size: 1.15rem;
        letter-spacing: 0.08em;
    }

    .applicants-stack {
        display: flex;
        flex-direction: column;
        gap: 1.25rem;
    }

    .applicant-card {
        border-left: 4px solid #d5cab8;
    }

    .applicant-card.card-submitted {
        border-left-color: #2b4c9b;
    }

    .applicant-card.card-accepted,
    .applicant-card.card-completed {
        border-left-color: #0e7d54;
    }

    .applicant-card.card-pending {
        border-left-color: #d97706;
    }

    .applicant-card.card-rejected {
        border-left-color: #dc563c;
        opacity: 0.88;
    }

    .applicant-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 1rem;
        flex-wrap: wrap;
        margin-bottom: 0.85rem;
    }

    .student-meta-line {
        font-size: 0.9rem;
        color: var(--color-text-muted, #5c5973);
        margin: 0.2rem 0 0;
    }

    .reputation-pill {
        display: inline-flex;
        align-items: center;
        gap: 0.3rem;
        margin-top: 0.45rem;
        padding: 0.22rem 0.65rem;
        border-radius: 999px;
        background-color: #fef3c7;
        color: #92400e;
        font-size: 0.8rem;
        font-weight: 700;
    }

    .cover-note-box {
        padding: 0.9rem 1rem;
        border-radius: 10px;
        background-color: #faf7f2;
        border: 1px solid #ece6dc;
        font-size: 0.94rem;
        line-height: 1.6;
        margin: 0.85rem 0;
    }

    .links-row {
        display: flex;
        flex-wrap: wrap;
        gap: 0.75rem 1.25rem;
        font-size: 0.9rem;
        margin: 0.75rem 0;
    }

    .action-bar {
        display: flex;
        align-items: flex-start;
        gap: 0.75rem;
        flex-wrap: wrap;
        margin-top: 1rem;
        padding-top: 0.95rem;
        border-top: 1px solid var(--color-border, #ece6dc);
    }

    .hire-disclosure summary {
        list-style: none;
        cursor: pointer;
        display: inline-flex;
        align-items: center;
        padding: 0.55rem 1.05rem;
        border-radius: 8px;
        background-color: #0e7d54;
        color: #ffffff;
        font-size: 0.9rem;
        font-weight: 700;
        transition: background-color 0.15s ease;
    }

    .hire-disclosure summary::-webkit-details-marker {
        display: none;
    }

    .hire-disclosure summary:hover {
        background-color: #0b6543;
    }

    .hire-confirm-box {
        margin-top: 0.65rem;
        padding: 0.8rem 1rem;
        border-radius: 8px;
        background-color: #e6f7f0;
        border: 1px solid #bce6d5;
        font-size: 0.86rem;
        color: #065f46;
        display: flex;
        align-items: center;
        gap: 0.75rem;
        flex-wrap: wrap;
    }

    .deliverable-review-panel {
        margin-top: 1rem;
        padding: 1.15rem 1.25rem;
        border-radius: 12px;
        background-color: #f3f6fd;
        border: 1px solid #c7d6fa;
    }

    .deliverable-review-panel h3 {
        color: #1e3a8a;
        margin-bottom: 0.4rem;
        font-size: 1.05rem;
    }

    .deliverable-link-box {
        padding: 0.75rem 0.95rem;
        background-color: #ffffff;
        border: 1px solid #d4e0fa;
        border-radius: 8px;
        margin: 0.75rem 0 1.1rem;
        word-break: break-all;
    }

    .rating-picker {
        display: flex;
        flex-wrap: wrap;
        gap: 0.5rem;
        margin-top: 0.35rem;
    }

    .rating-option {
        position: relative;
    }

    .rating-option input {
        position: absolute;
        opacity: 0;
        pointer-events: none;
    }

    .rating-option label {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
        padding: 0.45rem 0.85rem;
        border-radius: 8px;
        border: 1px solid #d5cab8;
        background-color: #ffffff;
        cursor: pointer;
        font-size: 0.88rem;
        font-weight: 700;
        color: var(--color-text, #1d1a42);
        transition: all 0.15s ease;
    }

    .rating-option input:checked + label {
        background-color: #fef3c7;
        border-color: #d97706;
        color: #92400e;
    }

    .rating-option input:focus-visible + label {
        outline: 2px solid #2b4c9b;
        outline-offset: 2px;
    }

    .waiting-panel {
        margin-top: 1rem;
        padding: 0.9rem 1rem;
        border-radius: 10px;
        background-color: #e6f7f0;
        border: 1px solid #bce6d5;
        font-size: 0.9rem;
        color: #065f46;
    }

    .empty-box {
        text-align: center;
        padding: 2.75rem 1.5rem;
    }

    .empty-box p {
        max-width: 500px;
        margin: 0.5rem auto 1.25rem;
    }
</style>

<div class="page-header">
    <div>
        <h1>Review Applicants</h1>
        <p class="text-muted">Inspect student profiles, hire a candidate, and rate completed deliverables.</p>
    </div>
    <a href="<?= BASE_URL ?>/business/manage_projects.php" class="btn btn-outline">&larr; Back to My Projects</a>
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

<?php if (!$project): ?>
    <section class="card empty-box">
        <h2>Project Not Found</h2>
        <p class="text-muted">
            We couldn't find a project matching that ID under your business account. Choose one of your projects from your dashboard to review its applicants.
        </p>
        <a href="<?= BASE_URL ?>/business/manage_projects.php" class="btn btn-business">Go to Manage Projects</a>
    </section>
<?php else: ?>
    <?php
    $projectStatus = (string) $project['status'];
    $projectSkills = array_filter(
        array_map('trim', explode(',', (string) ($project['skills_required'] ?? ''))),
        static fn(string $s): bool => $s !== ''
    );
    ?>

    <!-- Project Overview Banner -->
    <section class="card project-summary-card" aria-label="Project Summary">
        <div class="summary-top">
            <div>
                <span class="role-pill role-pill-business" style="margin-bottom: 0.45rem;">Your Project</span>
                <h2 style="margin: 0;"><?= e($project['title']) ?></h2>
            </div>
            <span class="status-badge badge-<?= e($projectStatus) ?>">
                <?= e($projectStatusLabels[$projectStatus] ?? ucfirst($projectStatus)) ?>
            </span>
        </div>

        <div class="meta-strip">
            <span>Budget: <strong>ETB <?= number_format((float) $project['budget'], 2) ?></strong></span>
            <span>Deadline: <strong><?= e(date('M j, Y', strtotime((string) $project['deadline']))) ?></strong></span>
            <span>Applicants: <strong><?= count($applicants) ?></strong></span>
        </div>

        <?php if (!empty($projectSkills)): ?>
            <div class="skill-tags">
                <?php foreach ($projectSkills as $skill): ?>
                    <span class="skill-tag"><?= e($skill) ?></span>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <!-- Completed Project Verified Review Summary -->
    <?php if ($completedPortfolio): ?>
        <?php $earnedStars = max(1, min(5, (int) $completedPortfolio['rating'])); ?>
        <section class="card completed-banner" aria-label="Completed Review Summary">
            <div style="display: flex; justify-content: space-between; align-items: center; gap: 0.75rem; flex-wrap: wrap;">
                <div>
                    <h2 style="margin: 0 0 0.25rem; font-size: 1.15rem;">Project Completed &amp; Verified</h2>
                    <p class="text-muted" style="margin: 0; font-size: 0.9rem;">
                        Completed by <strong><?= e($completedPortfolio['student_name']) ?></strong> on
                        <?= e(date('M j, Y', strtotime((string) $completedPortfolio['completed_at']))) ?>
                    </p>
                </div>
                <a href="<?= BASE_URL ?>/student/portfolio.php?student_id=<?= (int) $completedPortfolio['student_id'] ?>" class="btn btn-outline btn-sm">
                    View Student's Verified Portfolio &rarr;
                </a>
            </div>

            <div style="margin-top: 0.85rem;">
                <span class="star-display" aria-label="Rated <?= $earnedStars ?> out of 5 stars">
                    <?= str_repeat('&#9733;', $earnedStars) . str_repeat('&#9734;', 5 - $earnedStars) ?>
                </span>
                <strong style="margin-left: 0.35rem;"><?= $earnedStars ?> / 5 Stars</strong>
            </div>

            <p style="margin: 0.6rem 0 0; font-style: italic;">
                &ldquo;<?= e($completedPortfolio['feedback']) ?>&rdquo;
            </p>

            <?php if (!empty($completedPortfolio['deliverable_url'])): ?>
                <p style="margin: 0.65rem 0 0; font-size: 0.9rem;">
                    <strong>Final Deliverable:</strong>
                    <a href="<?= e($completedPortfolio['deliverable_url']) ?>" target="_blank" rel="noopener noreferrer">
                        <?= e($completedPortfolio['deliverable_url']) ?> &nearr;
                    </a>
                </p>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <!-- Applicants List -->
    <?php if (empty($applicants)): ?>
        <section class="card empty-box">
            <h2>No Applicants Yet</h2>
            <p class="text-muted">
                No university students have applied to this project yet. As long as the project status is <strong>Open</strong>, it is visible to students on the Browse Projects page.
            </p>
            <a href="<?= BASE_URL ?>/browse_projects.php" class="btn btn-outline">View Public Project Board</a>
        </section>
    <?php else: ?>
        <section class="applicants-stack" aria-label="Project Applicants">
            <?php foreach ($applicants as $app): ?>
                <?php
                $appId         = (int) $app['id'];
                $studentId     = (int) $app['student_id'];
                $appStatus     = (string) $app['status'];
                $verifiedCount = (int) ($app['verified_count'] ?? 0);
                $avgRating     = $app['avg_rating'] !== null ? (float) $app['avg_rating'] : null;

                $studentSkills = array_filter(
                    array_map('trim', explode(',', (string) ($app['skills'] ?? ''))),
                    static fn(string $s): bool => $s !== ''
                );

                $selectedRating = ($ratingForm['application_id'] === $appId) ? (int) $ratingForm['rating'] : 5;
                $draftFeedback  = ($ratingForm['application_id'] === $appId) ? (string) $ratingForm['feedback'] : '';
                ?>
                <article class="card applicant-card card-<?= e($appStatus) ?>">
                    <div class="applicant-header">
                        <div>
                            <h3 style="margin: 0; font-size: 1.18rem;">
                                <?= e($app['student_name']) ?>
                            </h3>
                            <p class="student-meta-line">
                                <?= e($app['department'] ?: 'Department not listed') ?>
                                <?php if (!empty($app['academic_year'])): ?>
                                    &middot; <?= e($app['academic_year']) ?>
                                <?php endif; ?>
                                &middot; Applied <?= e(date('M j, Y', strtotime((string) $app['applied_at']))) ?>
                            </p>

                            <?php if ($verifiedCount > 0 && $avgRating !== null): ?>
                                <span class="reputation-pill">
                                    &#9733; <?= number_format($avgRating, 1) ?>/5 avg &middot; <?= $verifiedCount ?> verified <?= $verifiedCount === 1 ? 'project' : 'projects' ?>
                                </span>
                            <?php endif; ?>
                        </div>

                        <div style="display: flex; align-items: center; gap: 0.6rem; flex-wrap: wrap;">
                            <span class="status-badge badge-<?= e($appStatus) ?>">
                                <?= e($appStatusLabels[$appStatus] ?? ucfirst($appStatus)) ?>
                            </span>
                            <a href="<?= BASE_URL ?>/student/portfolio.php?student_id=<?= $studentId ?>" class="btn btn-outline btn-sm">
                                View Portfolio
                            </a>
                        </div>
                    </div>

                    <?php if (!empty($studentSkills)): ?>
                        <div class="skill-tags" style="margin-bottom: 0.75rem;">
                            <?php foreach ($studentSkills as $skill): ?>
                                <span class="skill-tag"><?= e($skill) ?></span>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($app['bio'])): ?>
                        <p class="text-muted" style="font-size: 0.9rem; margin: 0 0 0.75rem;">
                            <strong>Student Bio:</strong> <?= e($app['bio']) ?>
                        </p>
                    <?php endif; ?>

                    <div class="cover-note-box">
                        <strong>Cover Note / Pitch:</strong>
                        <p style="margin: 0.4rem 0 0;"><?= nl2br(e($app['cover_note'])) ?></p>
                    </div>

                    <div class="links-row">
                        <span><strong>Contact:</strong> <?= e($app['student_email']) ?></span>
                        <?php if (!empty($app['sample_work_url'])): ?>
                            <span>
                                <strong>Sample Work:</strong>
                                <a href="<?= e($app['sample_work_url']) ?>" target="_blank" rel="noopener noreferrer">
                                    Open Link &nearr;
                                </a>
                            </span>
                        <?php endif; ?>
                        <?php if (!empty($app['portfolio_url'])): ?>
                            <span>
                                <strong>External Profile:</strong>
                                <a href="<?= e($app['portfolio_url']) ?>" target="_blank" rel="noopener noreferrer">
                                    Visit Link &nearr;
                                </a>
                            </span>
                        <?php endif; ?>
                    </div>

                    <!-- PENDING + PROJECT OPEN: Hire or Decline Controls -->
                    <?php if ($projectStatus === 'open' && $appStatus === 'pending'): ?>
                        <div class="action-bar">
                            <details class="hire-disclosure">
                                <summary>Hire <?= e($app['student_name']) ?></summary>
                                <div class="hire-confirm-box">
                                    <span>Hiring this student sets the project to <strong>In Progress</strong> and declines other pending applicants.</span>
                                    <form method="POST" action="" style="margin: 0;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="project_id" value="<?= $projectId ?>">
                                        <input type="hidden" name="application_id" value="<?= $appId ?>">
                                        <input type="hidden" name="action" value="hire">
                                        <button type="submit" class="btn btn-student btn-sm">Confirm Hire</button>
                                    </form>
                                </div>
                            </details>

                            <form method="POST" action="" style="margin: 0;">
                                <?= csrf_field() ?>
                                <input type="hidden" name="project_id" value="<?= $projectId ?>">
                                <input type="hidden" name="application_id" value="<?= $appId ?>">
                                <input type="hidden" name="action" value="reject">
                                <button type="submit" class="btn btn-outline btn-sm">Decline</button>
                            </form>
                        </div>

                    <!-- ACCEPTED: Waiting for Student Deliverable -->
                    <?php elseif ($appStatus === 'accepted'): ?>
                        <div class="waiting-panel">
                            <strong>Hired Candidate:</strong> Waiting for <strong><?= e($app['student_name']) ?></strong> to submit their completed deliverable link from their Student Dashboard.
                        </div>

                    <!-- SUBMITTED: Inspect Deliverable + 1-5 Star Rating & Completion Form -->
                    <?php elseif ($appStatus === 'submitted' && $projectStatus === 'in_progress'): ?>
                        <div class="deliverable-review-panel">
                            <h3>Deliverable Submitted — Review &amp; Rate Student</h3>
                            <p class="text-muted" style="margin: 0; font-size: 0.9rem;">
                                Open the student's deliverable below. When you are satisfied with the work, leave a 1–5 star rating and feedback to close the project and publish a verified entry on their portfolio.
                            </p>

                            <div class="deliverable-link-box">
                                <strong>Submitted Deliverable URL:</strong><br>
                                <?php if (!empty($app['deliverable_url'])): ?>
                                    <a href="<?= e($app['deliverable_url']) ?>" target="_blank" rel="noopener noreferrer">
                                        <?= e($app['deliverable_url']) ?> &nearr;
                                    </a>
                                <?php else: ?>
                                    <span class="text-muted">No URL provided.</span>
                                <?php endif; ?>
                            </div>

                            <form method="POST" action="" novalidate>
                                <?= csrf_field() ?>
                                <input type="hidden" name="project_id" value="<?= $projectId ?>">
                                <input type="hidden" name="application_id" value="<?= $appId ?>">
                                <input type="hidden" name="action" value="complete_and_rate">

                                <div class="form-group">
                                    <label>Rate Student's Work (1–5 Stars) <span aria-hidden="true" style="color: #dc563c;">*</span></label>
                                    <div class="rating-picker" role="radiogroup" aria-label="Star rating">
                                        <?php
                                        $ratingLabels = [
                                            5 => '5 ★ Excellent',
                                            4 => '4 ★ Very Good',
                                            3 => '3 ★ Good',
                                            2 => '2 ★ Fair',
                                            1 => '1 ★ Needs Work',
                                        ];
                                        foreach ($ratingLabels as $value => $label):
                                            $radioId = 'rating_' . $appId . '_' . $value;
                                        ?>
                                            <div class="rating-option">
                                                <input
                                                    type="radio"
                                                    id="<?= e($radioId) ?>"
                                                    name="rating"
                                                    value="<?= $value ?>"
                                                    <?= $selectedRating === $value ? 'checked' : '' ?>
                                                    required
                                                >
                                                <label for="<?= e($radioId) ?>"><?= e($label) ?></label>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>

                                <div class="form-group">
                                    <label for="feedback_<?= $appId ?>">Written Feedback (Published to Verified Portfolio) <span aria-hidden="true" style="color: #dc563c;">*</span></label>
                                    <textarea
                                        id="feedback_<?= $appId ?>"
                                        name="feedback"
                                        rows="4"
                                        class="form-control"
                                        minlength="10"
                                        maxlength="2000"
                                        placeholder="Share what the student delivered well, their communication, and quality of work..."
                                        required
                                    ><?= e($draftFeedback) ?></textarea>
                                    <p class="form-hint">Minimum 10 characters. This review will appear permanently on the student's verified portfolio.</p>
                                </div>

                                <button type="submit" class="btn btn-business">
                                    Approve Deliverable &amp; Publish Rating
                                </button>
                            </form>
                        </div>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>