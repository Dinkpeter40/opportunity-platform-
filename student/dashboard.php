<?php
declare(strict_types=1);

/**
 * Student Dashboard (student/dashboard.php)
 * Assigned to: Biruktawit (Branch: feature/biruktawit-student-flow)
 *
 * Displays all of the logged-in student's applications grouped/filterable by status,
 * shows summary stats, and lets hired students submit (or update) their deliverable URL.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';

// Only logged-in students can access this dashboard
require_role('student');

$studentId = (int) current_user_id();
$errors    = [];

/**
 * Helper: Ensures a submitted deliverable link is a valid http:// or https:// URL.
 */
function is_valid_deliverable_url(string $url): bool
{
    if (!filter_var($url, FILTER_VALIDATE_URL)) {
        return false;
    }
    $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
    return in_array($scheme, ['http', 'https'], true);
}

// 1. Handle Deliverable Submission / Update (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $action         = (string) ($_POST['action'] ?? '');
    $applicationId  = (int) ($_POST['application_id'] ?? 0);
    $deliverableUrl = trim((string) ($_POST['deliverable_url'] ?? ''));

    if ($action === 'submit_deliverable') {
        if ($applicationId <= 0) {
            $errors[] = 'Invalid application selected.';
        }

        if ($deliverableUrl === '') {
            $errors[] = 'Please enter a link to your completed deliverable (e.g., GitHub, Google Drive, or live URL).';
        } elseif (mb_strlen($deliverableUrl) > 255) {
            $errors[] = 'Deliverable URL must be 255 characters or fewer.';
        } elseif (!is_valid_deliverable_url($deliverableUrl)) {
            $errors[] = 'Please enter a valid deliverable URL starting with https:// or http://.';
        }

        if (empty($errors)) {
            try {
                // Verify ownership and current status before updating
                $checkStmt = $pdo->prepare(
                    'SELECT a.id, a.status, p.title
                     FROM applications a
                     INNER JOIN projects p ON p.id = a.project_id
                     WHERE a.id = :id AND a.student_id = :student_id
                     LIMIT 1'
                );
                $checkStmt->execute([
                    ':id'         => $applicationId,
                    ':student_id' => $studentId,
                ]);
                $targetApp = $checkStmt->fetch();

                if (!$targetApp) {
                    $errors[] = 'Application not found or you do not have permission to update it.';
                } elseif (!in_array($targetApp['status'], ['accepted', 'submitted'], true)) {
                    $errors[] = 'You can only submit a deliverable for an accepted or submitted project.';
                } else {
                    $wasAccepted = ($targetApp['status'] === 'accepted');

                    $updateStmt = $pdo->prepare(
                        'UPDATE applications
                         SET deliverable_url = :deliverable_url,
                             status = :status
                         WHERE id = :id AND student_id = :student_id'
                    );
                    $updateStmt->execute([
                        ':deliverable_url' => $deliverableUrl,
                        ':status'          => 'submitted',
                        ':id'              => $applicationId,
                        ':student_id'      => $studentId,
                    ]);

                    $msg = $wasAccepted
                        ? 'Deliverable submitted for "' . $targetApp['title'] . '"! The business can now review and rate your work.'
                        : 'Deliverable link updated for "' . $targetApp['title'] . '".';

                    set_flash('success', $msg);
                    header('Location: ' . BASE_URL . '/student/dashboard.php');
                    exit;
                }
            } catch (PDOException $e) {
                $errors[] = 'Could not save your deliverable right now. Please try again.';
            }
        }
    } elseif ($action === 'withdraw_application') {
        if ($applicationId <= 0) {
            $errors[] = 'Invalid application selected.';
        } else {
            try {
                // Only allow withdrawing the student's own pending application
                $deleteStmt = $pdo->prepare(
                    'DELETE FROM applications
                     WHERE id = :id
                       AND student_id = :student_id
                       AND status = :pending'
                );
                $deleteStmt->execute([
                    ':id'         => $applicationId,
                    ':student_id' => $studentId,
                    ':pending'    => 'pending',
                ]);

                if ($deleteStmt->rowCount() > 0) {
                    set_flash('info', 'Your pending application has been withdrawn.');
                    header('Location: ' . BASE_URL . '/student/dashboard.php');
                    exit;
                }

                $errors[] = 'Only pending applications can be withdrawn.';
            } catch (PDOException $e) {
                $errors[] = 'Could not withdraw your application right now. Please try again.';
            }
        }
    }
}

// 2. Fetch All Applications for This Student
$applications = [];
$counts = [
    'all'       => 0,
    'pending'   => 0,
    'accepted'  => 0,
    'submitted' => 0,
    'completed' => 0,
    'rejected'  => 0,
];

try {
    $stmt = $pdo->prepare(
        'SELECT a.id, a.project_id, a.cover_note, a.sample_work_url, a.deliverable_url,
                a.status, a.applied_at, a.updated_at,
                p.title AS project_title, p.budget, p.deadline, p.skills_required, p.status AS project_status,
                COALESCE(NULLIF(bp.company_name, \'\'), bu.full_name) AS company_name,
                bp.location AS business_location,
                pi.rating AS earned_rating, pi.feedback AS earned_feedback
         FROM applications a
         INNER JOIN projects p ON p.id = a.project_id
         INNER JOIN users bu ON bu.id = p.business_id
         LEFT JOIN business_profiles bp ON bp.user_id = p.business_id
         LEFT JOIN portfolio_items pi ON pi.project_id = p.id AND pi.student_id = a.student_id
         WHERE a.student_id = :student_id
         ORDER BY FIELD(a.status, \'accepted\', \'submitted\', \'pending\', \'completed\', \'rejected\'),
                  a.updated_at DESC'
    );
    $stmt->execute([':student_id' => $studentId]);
    $applications = $stmt->fetchAll();

    foreach ($applications as $app) {
        $counts['all']++;
        $st = (string) $app['status'];
        if (isset($counts[$st])) {
            $counts[$st]++;
        }
    }
} catch (PDOException $e) {
    $errors[] = 'Unable to load your applications right now. Please check your database connection.';
}

// 3. Filter Tab Selection (clean GET query parameter)
$allowedFilters = ['all', 'accepted', 'submitted', 'pending', 'completed', 'rejected'];
$activeFilter   = strtolower((string) ($_GET['status'] ?? 'all'));
if (!in_array($activeFilter, $allowedFilters, true)) {
    $activeFilter = 'all';
}

$filteredApplications = $activeFilter === 'all'
    ? $applications
    : array_values(array_filter(
        $applications,
        static fn(array $app): bool => $app['status'] === $activeFilter
    ));

// Human-friendly labels for each official application status
$statusLabels = [
    'pending'   => 'Pending Review',
    'accepted'  => 'Hired — Action Needed',
    'submitted' => 'Deliverable Submitted',
    'completed' => 'Completed & Verified',
    'rejected'  => 'Not Selected',
];

$pageTitle = 'Student Dashboard';
require_once __DIR__ . '/../includes/header.php';
?>

<style>
    .dashboard-tabs {
        display: flex;
        flex-wrap: wrap;
        gap: 0.5rem;
        margin-bottom: 1.5rem;
    }

    .tab-pill {
        display: inline-flex;
        align-items: center;
        gap: 0.45rem;
        padding: 0.5rem 0.95rem;
        border-radius: 999px;
        font-size: 0.88rem;
        font-weight: 600;
        text-decoration: none;
        background-color: #ffffff;
        color: var(--color-text, #1d1a42);
        border: 1px solid var(--color-border, #e5dfd5);
        transition: all 0.15s ease;
    }

    .tab-pill:hover {
        border-color: #0e7d54;
        color: #0e7d54;
    }

    .tab-pill.active {
        background-color: #0e7d54;
        border-color: #0e7d54;
        color: #ffffff;
    }

    .tab-count {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 1.35rem;
        height: 1.35rem;
        padding: 0 0.35rem;
        border-radius: 999px;
        font-size: 0.75rem;
        font-weight: 700;
        background-color: rgba(29, 26, 66, 0.08);
    }

    .tab-pill.active .tab-count {
        background-color: rgba(255, 255, 255, 0.24);
        color: #ffffff;
    }

    .applications-stack {
        display: flex;
        flex-direction: column;
        gap: 1.25rem;
    }

    .app-card {
        border-left: 4px solid #d5cab8;
    }

    .app-card.card-accepted {
        border-left-color: #0e7d54;
    }

    .app-card.card-submitted {
        border-left-color: #2b4c9b;
    }

    .app-card.card-pending {
        border-left-color: #d97706;
    }

    .app-card.card-completed {
        border-left-color: #0e7d54;
    }

    .app-card.card-rejected {
        border-left-color: #dc563c;
        opacity: 0.92;
    }

    .app-card-top {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 1rem;
        flex-wrap: wrap;
        margin-bottom: 0.85rem;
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

    .badge-pending {
        background-color: #fef3c7;
        color: #92400e;
    }

    .badge-accepted {
        background-color: #e6f7f0;
        color: #0e7d54;
    }

    .badge-submitted {
        background-color: #e8eefc;
        color: #2b4c9b;
    }

    .badge-completed {
        background-color: #d1fae5;
        color: #065f46;
    }

    .badge-rejected {
        background-color: #fbece8;
        color: #b42318;
    }

    .app-meta-strip {
        display: flex;
        flex-wrap: wrap;
        gap: 0.5rem 1.35rem;
        font-size: 0.9rem;
        color: var(--color-text-muted, #5c5973);
        margin-bottom: 0.9rem;
    }

    .app-meta-strip strong {
        color: var(--color-text, #1d1a42);
    }

    .deliverable-panel {
        margin-top: 1rem;
        padding: 1rem 1.15rem;
        border-radius: 10px;
        background-color: #e6f7f0;
        border: 1px solid #bce6d5;
    }

    .deliverable-panel h3 {
        font-size: 1rem;
        color: #0e7d54;
        margin-bottom: 0.35rem;
    }

    .deliverable-inline-form {
        display: flex;
        gap: 0.75rem;
        flex-wrap: wrap;
        margin-top: 0.75rem;
    }

    .deliverable-inline-form .form-control {
        flex: 1 1 280px;
        background-color: #ffffff;
    }

    .submitted-panel {
        margin-top: 1rem;
        padding: 0.95rem 1.1rem;
        border-radius: 10px;
        background-color: #f3f6fd;
        border: 1px solid #d4e0fa;
    }

    .completed-panel {
        margin-top: 1rem;
        padding: 1rem 1.15rem;
        border-radius: 10px;
        background-color: #faf7f2;
        border: 1px solid #ece6dc;
    }

    .star-rating {
        color: #d97706;
        font-size: 1.05rem;
        letter-spacing: 0.08em;
    }

    .cover-note-toggle {
        margin-top: 0.75rem;
        font-size: 0.9rem;
    }

    .cover-note-toggle summary {
        cursor: pointer;
        font-weight: 600;
        color: var(--color-text, #1d1a42);
    }

    .cover-note-body {
        margin-top: 0.55rem;
        padding: 0.75rem 0.9rem;
        border-radius: 8px;
        background-color: #faf7f2;
        border: 1px solid #ece6dc;
        line-height: 1.55;
    }

    .empty-dashboard {
        text-align: center;
        padding: 2.75rem 1.5rem;
    }

    .empty-dashboard p {
        max-width: 500px;
        margin: 0.5rem auto 1.35rem;
    }

    .withdraw-disclosure {
        margin-top: 0.65rem;
        display: inline-block;
    }

    .withdraw-disclosure summary {
        list-style: none;
        cursor: pointer;
        display: inline-block;
        padding: 0.38rem 0.8rem;
        border-radius: 8px;
        font-size: 0.84rem;
        font-weight: 600;
        color: #b42318;
        border: 1px solid #f2c7bd;
        background-color: #fff8f6;
        transition: background-color 0.15s ease;
    }

    .withdraw-disclosure summary::-webkit-details-marker {
        display: none;
    }

    .withdraw-disclosure summary:hover {
        background-color: #fbece8;
    }

    .withdraw-confirm-box {
        margin-top: 0.55rem;
        padding: 0.65rem 0.85rem;
        border-radius: 8px;
        background-color: #fbece8;
        border: 1px solid #f2c7bd;
        font-size: 0.84rem;
        color: #7a271a;
        display: flex;
        align-items: center;
        gap: 0.7rem;
        flex-wrap: wrap;
    }

    .btn-withdraw-confirm {
        background-color: #b42318;
        color: #ffffff;
        border: none;
        border-radius: 6px;
        padding: 0.35rem 0.7rem;
        font-size: 0.8rem;
        font-weight: 700;
        cursor: pointer;
    }

    .btn-withdraw-confirm:hover {
        background-color: #912018;
    }
</style>

<div class="page-header">
    <div>
        <h1>Student Dashboard</h1>
        <p class="text-muted">Track your project applications, submit deliverables when hired, and monitor completed work.</p>
    </div>
    <div style="display: flex; gap: 0.65rem; flex-wrap: wrap;">
        <a href="<?= BASE_URL ?>/browse_projects.php" class="btn btn-student">Browse Open Projects</a>
        <a href="<?= BASE_URL ?>/student/portfolio.php" class="btn btn-outline">My Portfolio</a>
    </div>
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

<!-- Summary Metrics -->
<section class="grid-4" style="margin-bottom: 1.75rem;" aria-label="Application Summary">
    <div class="stat-card">
        <div class="stat-value stat-emerald"><?= $counts['accepted'] ?></div>
        <div class="stat-label">Active (Hired)</div>
    </div>
    <div class="stat-card">
        <div class="stat-value stat-amber"><?= $counts['pending'] ?></div>
        <div class="stat-label">Pending Review</div>
    </div>
    <div class="stat-card">
        <div class="stat-value stat-indigo"><?= $counts['submitted'] ?></div>
        <div class="stat-label">Awaiting Approval</div>
    </div>
    <div class="stat-card">
        <div class="stat-value stat-crimson"><?= $counts['completed'] ?></div>
        <div class="stat-label">Completed Projects</div>
    </div>
</section>

<!-- Status Filter Tabs -->
<nav class="dashboard-tabs" aria-label="Filter Applications by Status">
    <?php
    $tabLabels = [
        'all'       => 'All Applications',
        'accepted'  => 'Hired',
        'submitted' => 'Submitted',
        'pending'   => 'Pending',
        'completed' => 'Completed',
        'rejected'  => 'Not Selected',
    ];
    foreach ($tabLabels as $key => $label):
        $isActive = ($activeFilter === $key);
        $tabUrl   = BASE_URL . '/student/dashboard.php' . ($key === 'all' ? '' : '?status=' . urlencode($key));
    ?>
        <a href="<?= e($tabUrl) ?>" class="tab-pill <?= $isActive ? 'active' : '' ?>">
            <span><?= e($label) ?></span>
            <span class="tab-count"><?= $counts[$key] ?></span>
        </a>
    <?php endforeach; ?>
</nav>

<!-- Application Cards -->
<?php if (empty($filteredApplications)): ?>
    <section class="card empty-dashboard">
        <?php if ($counts['all'] === 0): ?>
            <h2>No Applications Yet</h2>
            <p class="text-muted">
                Start exploring micro-projects posted by local small businesses to gain hands-on experience and earn verified ratings.
            </p>
            <div style="display: flex; justify-content: center; gap: 0.75rem; flex-wrap: wrap;">
                <a href="<?= BASE_URL ?>/browse_projects.php" class="btn btn-student">Browse Open Projects</a>
                <a href="<?= BASE_URL ?>/student/profile.php" class="btn btn-outline">Complete My Profile</a>
            </div>
        <?php else: ?>
            <h2>No <?= e($tabLabels[$activeFilter] ?? '') ?> Applications</h2>
            <p class="text-muted">
                You don't have any applications in this status right now.
            </p>
            <a href="<?= BASE_URL ?>/student/dashboard.php" class="btn btn-outline">View All Applications</a>
        <?php endif; ?>
    </section>
<?php else: ?>
    <section class="applications-stack" aria-label="Your Applications">
        <?php foreach ($filteredApplications as $app): ?>
            <?php
            $status     = (string) $app['status'];
            $badgeLabel = $statusLabels[$status] ?? ucfirst($status);
            $skills     = array_filter(
                array_map('trim', explode(',', (string) ($app['skills_required'] ?? ''))),
                static fn(string $s): bool => $s !== ''
            );
            $appliedDate  = date('M j, Y', strtotime((string) $app['applied_at']));
            $deadlineDate = date('M j, Y', strtotime((string) $app['deadline']));
            ?>
            <article class="card app-card card-<?= e($status) ?>">
                <div class="app-card-top">
                    <div>
                        <h2 style="margin-bottom: 0.2rem; font-size: 1.2rem;">
                            <?= e($app['project_title']) ?>
                        </h2>
                        <p class="text-muted" style="margin: 0;">
                            <strong><?= e($app['company_name']) ?></strong>
                            <?php if (!empty($app['business_location'])): ?>
                                &middot; <?= e($app['business_location']) ?>
                            <?php endif; ?>
                        </p>
                    </div>
                    <span class="status-badge badge-<?= e($status) ?>">
                        <?= e($badgeLabel) ?>
                    </span>
                </div>

                <div class="app-meta-strip">
                    <span>Budget: <strong>ETB <?= number_format((float) $app['budget'], 2) ?></strong></span>
                    <span>Deadline: <strong><?= e($deadlineDate) ?></strong></span>
                    <span>Applied: <strong><?= e($appliedDate) ?></strong></span>
                </div>

                <?php if (!empty($skills)): ?>
                    <div class="skill-tags" style="margin-bottom: 0.65rem;">
                        <?php foreach ($skills as $skill): ?>
                            <span class="skill-tag"><?= e($skill) ?></span>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <!-- ACCEPTED: Deliverable Submission Form -->
                <?php if ($status === 'accepted'): ?>
                    <div class="deliverable-panel">
                        <h3>You Were Hired! Submit Your Completed Deliverable</h3>
                        <p class="text-muted" style="margin: 0; font-size: 0.9rem;">
                            Paste the link to your finished work (GitHub repository, Google Drive folder, Figma/Canva design, or live site). Submitting notifies the business for final approval and rating.
                        </p>
                        <form method="POST" action="" class="deliverable-inline-form" novalidate>
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="submit_deliverable">
                            <input type="hidden" name="application_id" value="<?= (int) $app['id'] ?>">
                            <input
                                type="url"
                                name="deliverable_url"
                                class="form-control"
                                placeholder="https://github.com/username/project or https://drive.google.com/..."
                                maxlength="255"
                                required
                                aria-label="Deliverable URL for <?= e($app['project_title']) ?>"
                            >
                            <button type="submit" class="btn btn-student">
                                Submit Deliverable
                            </button>
                        </form>
                    </div>

                <!-- SUBMITTED: Awaiting Business Approval -->
                <?php elseif ($status === 'submitted'): ?>
                    <div class="submitted-panel">
                        <p style="margin: 0 0 0.4rem;">
                            <strong>Deliverable Sent:</strong>
                            <?php if (!empty($app['deliverable_url'])): ?>
                                <a href="<?= e($app['deliverable_url']) ?>" target="_blank" rel="noopener noreferrer">
                                    <?= e($app['deliverable_url']) ?> &nearr;
                                </a>
                            <?php endif; ?>
                        </p>
                        <p class="text-muted" style="margin: 0; font-size: 0.88rem;">
                            Waiting for <strong><?= e($app['company_name']) ?></strong> to review your work and leave a 1–5 star rating.
                        </p>

                        <details style="margin-top: 0.65rem;">
                            <summary style="cursor: pointer; font-size: 0.86rem; font-weight: 600; color: #2b4c9b;">
                                Need to update your deliverable link?
                            </summary>
                            <form method="POST" action="" class="deliverable-inline-form" novalidate>
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="submit_deliverable">
                                <input type="hidden" name="application_id" value="<?= (int) $app['id'] ?>">
                                <input
                                    type="url"
                                    name="deliverable_url"
                                    class="form-control"
                                    value="<?= e((string) ($app['deliverable_url'] ?? '')) ?>"
                                    placeholder="https://..."
                                    maxlength="255"
                                    required
                                    aria-label="Update Deliverable URL for <?= e($app['project_title']) ?>"
                                >
                                <button type="submit" class="btn btn-outline btn-sm">
                                    Update Link
                                </button>
                            </form>
                        </details>
                    </div>

                <!-- COMPLETED: Show Verified Rating & Portfolio Link -->
                <?php elseif ($status === 'completed'): ?>
                    <div class="completed-panel">
                        <div style="display: flex; justify-content: space-between; align-items: center; gap: 0.75rem; flex-wrap: wrap;">
                            <div>
                                <?php if (!empty($app['earned_rating'])): ?>
                                    <?php $stars = max(1, min(5, (int) $app['earned_rating'])); ?>
                                    <span class="star-rating" aria-label="Rated <?= $stars ?> out of 5 stars">
                                        <?= str_repeat('&#9733;', $stars) . str_repeat('&#9734;', 5 - $stars) ?>
                                    </span>
                                    <strong style="margin-left: 0.35rem;"><?= $stars ?>/5 Verified Rating</strong>
                                <?php else: ?>
                                    <strong>Project Completed</strong>
                                <?php endif; ?>
                            </div>
                            <a href="<?= BASE_URL ?>/student/portfolio.php" class="btn btn-outline btn-sm">
                                View in Portfolio
                            </a>
                        </div>

                        <?php if (!empty($app['earned_feedback'])): ?>
                            <p style="margin: 0.6rem 0 0; font-style: italic; color: var(--color-text, #1d1a42);">
                                &ldquo;<?= e($app['earned_feedback']) ?>&rdquo;
                            </p>
                        <?php endif; ?>

                        <?php if (!empty($app['deliverable_url'])): ?>
                            <p style="margin: 0.55rem 0 0; font-size: 0.88rem;">
                                <strong>Final Deliverable:</strong>
                                <a href="<?= e($app['deliverable_url']) ?>" target="_blank" rel="noopener noreferrer">
                                    <?= e($app['deliverable_url']) ?> &nearr;
                                </a>
                            </p>
                        <?php endif; ?>
                    </div>

                <!-- PENDING: Waiting for Business Decision -->
                <?php elseif ($status === 'pending'): ?>
                    <p class="text-muted" style="margin: 0.65rem 0 0; font-size: 0.9rem;">
                        Your application is waiting for <strong><?= e($app['company_name']) ?></strong> to review applicants.
                    </p>
                    <details class="withdraw-disclosure">
                        <summary>Withdraw Application</summary>
                        <div class="withdraw-confirm-box">
                            <span>Remove this pending application?</span>
                            <form method="POST" action="" style="margin: 0;">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="withdraw_application">
                                <input type="hidden" name="application_id" value="<?= (int) $app['id'] ?>">
                                <button type="submit" class="btn-withdraw-confirm">Yes, Withdraw</button>
                            </form>
                        </div>
                    </details>

                <!-- REJECTED -->
                <?php elseif ($status === 'rejected'): ?>
                    <p class="text-muted" style="margin: 0.65rem 0 0; font-size: 0.9rem;">
                        Another candidate was selected for this project.
                        <a href="<?= BASE_URL ?>/browse_projects.php">Explore more open projects &rarr;</a>
                    </p>
                <?php endif; ?>

                <!-- Collapsible Cover Note & Sample Link -->
                <details class="cover-note-toggle">
                    <summary>View your submitted application details</summary>
                    <div class="cover-note-body">
                        <p style="margin: 0;"><?= nl2br(e($app['cover_note'])) ?></p>
                        <?php if (!empty($app['sample_work_url'])): ?>
                            <p style="margin: 0.6rem 0 0;">
                                <strong>Sample Work:</strong>
                                <a href="<?= e($app['sample_work_url']) ?>" target="_blank" rel="noopener noreferrer">
                                    <?= e($app['sample_work_url']) ?> &nearr;
                                </a>
                            </p>
                        <?php endif; ?>
                    </div>
                </details>
            </article>
        <?php endforeach; ?>
    </section>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>