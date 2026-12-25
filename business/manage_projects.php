<?php
declare(strict_types=1);

/**
 * Manage Business Projects (business/manage_projects.php)
 * Assigned to: Bezawit (Branch: feature/bezawit-projects)
 *
 * Displays all micro-projects posted by the logged-in business with applicant counts,
 * status filters, deliverable alerts, quick cancel control for open projects,
 * and direct links to review applicants and rate completed work.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';

// Only logged-in business accounts can access this dashboard
require_role('business');

$businessId = (int) current_user_id();
$errors     = [];

// 1. Handle Safe Project Actions (e.g., Cancel an Open Project)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $action    = (string) ($_POST['action'] ?? '');
    $projectId = (int) ($_POST['project_id'] ?? 0);

    if ($action === 'cancel_project' && $projectId > 0) {
        try {
            $pdo->beginTransaction();

            // Verify the project belongs to this business and is currently open
            $checkStmt = $pdo->prepare(
                'SELECT id, title, status
                 FROM projects
                 WHERE id = :id AND business_id = :business_id
                 LIMIT 1'
            );
            $checkStmt->execute([
                ':id'          => $projectId,
                ':business_id' => $businessId,
            ]);
            $targetProject = $checkStmt->fetch();

            if (!$targetProject) {
                $pdo->rollBack();
                $errors[] = 'Project not found or you do not have permission to modify it.';
            } elseif ($targetProject['status'] !== 'open') {
                $pdo->rollBack();
                $errors[] = 'Only open projects can be cancelled.';
            } else {
                // Mark the project as cancelled
                $updateProject = $pdo->prepare(
                    'UPDATE projects
                     SET status = :status
                     WHERE id = :id AND business_id = :business_id'
                );
                $updateProject->execute([
                    ':status'      => 'cancelled',
                    ':id'          => $projectId,
                    ':business_id' => $businessId,
                ]);

                // Automatically mark any pending applications on this cancelled project as rejected
                $rejectPending = $pdo->prepare(
                    'UPDATE applications
                     SET status = :rejected
                     WHERE project_id = :project_id AND status = :pending'
                );
                $rejectPending->execute([
                    ':rejected'   => 'rejected',
                    ':project_id' => $projectId,
                    ':pending'    => 'pending',
                ]);

                $pdo->commit();

                set_flash('info', 'Project "' . $targetProject['title'] . '" has been cancelled.');
                header('Location: ' . BASE_URL . '/business/manage_projects.php');
                exit;
            }
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = 'Could not cancel the project right now. Please try again.';
        }
    }
}

// 2. Fetch All Projects Owned by This Business + Applicant Counts
$projects = [];
$counts   = [
    'all'         => 0,
    'open'        => 0,
    'in_progress' => 0,
    'completed'   => 0,
    'cancelled'   => 0,
];
$totalApplicants = 0;

try {
    $stmt = $pdo->prepare(
        'SELECT p.id, p.title, p.description, p.skills_required, p.budget,
                p.deadline, p.status, p.created_at, p.updated_at,
                COUNT(a.id) AS applicant_count,
                COALESCE(SUM(CASE WHEN a.status = \'pending\' THEN 1 ELSE 0 END), 0) AS pending_count,
                COALESCE(SUM(CASE WHEN a.status = \'submitted\' THEN 1 ELSE 0 END), 0) AS submitted_count,
                COALESCE(SUM(CASE WHEN a.status = \'accepted\' THEN 1 ELSE 0 END), 0) AS accepted_count
         FROM projects p
         LEFT JOIN applications a ON a.project_id = p.id
         WHERE p.business_id = :business_id
         GROUP BY p.id, p.title, p.description, p.skills_required, p.budget,
                  p.deadline, p.status, p.created_at, p.updated_at
         ORDER BY FIELD(p.status, \'in_progress\', \'open\', \'completed\', \'cancelled\'),
                  p.created_at DESC'
    );
    $stmt->execute([':business_id' => $businessId]);
    $projects = $stmt->fetchAll();

    foreach ($projects as $project) {
        $counts['all']++;
        $st = (string) $project['status'];
        if (isset($counts[$st])) {
            $counts[$st]++;
        }
        $totalApplicants += (int) $project['applicant_count'];
    }
} catch (PDOException $e) {
    $errors[] = 'Unable to load your projects right now. Please check your database connection.';
}

// 3. Status Filter Tabs
$allowedFilters = ['all', 'open', 'in_progress', 'completed', 'cancelled'];
$activeFilter   = strtolower((string) ($_GET['status'] ?? 'all'));
if (!in_array($activeFilter, $allowedFilters, true)) {
    $activeFilter = 'all';
}

$filteredProjects = $activeFilter === 'all'
    ? $projects
    : array_values(array_filter(
        $projects,
        static fn(array $project): bool => $project['status'] === $activeFilter
    ));

$statusLabels = [
    'open'        => 'Open',
    'in_progress' => 'In Progress',
    'completed'   => 'Completed',
    'cancelled'   => 'Cancelled',
];

$today = new DateTimeImmutable('today');

$pageTitle = 'Manage Projects';
require_once __DIR__ . '/../includes/header.php';
?>

<style>
    .manage-tabs {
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
        border-color: #dc563c;
        color: #dc563c;
    }

    .tab-pill.active {
        background-color: #dc563c;
        border-color: #dc563c;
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

    .projects-stack {
        display: flex;
        flex-direction: column;
        gap: 1.25rem;
    }

    .project-manage-card {
        border-left: 4px solid #d5cab8;
    }

    .project-manage-card.status-border-open {
        border-left-color: #0e7d54;
    }

    .project-manage-card.status-border-in_progress {
        border-left-color: #2b4c9b;
    }

    .project-manage-card.status-border-completed {
        border-left-color: #d97706;
    }

    .project-manage-card.status-border-cancelled {
        border-left-color: #dc563c;
        opacity: 0.88;
    }

    .project-card-header {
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

    .badge-open {
        background-color: #e6f7f0;
        color: #0e7d54;
    }

    .badge-in_progress {
        background-color: #e8eefc;
        color: #2b4c9b;
    }

    .badge-completed {
        background-color: #fef3c7;
        color: #92400e;
    }

    .badge-cancelled {
        background-color: #fbece8;
        color: #b42318;
    }

    .project-meta-strip {
        display: flex;
        flex-wrap: wrap;
        gap: 0.55rem 1.4rem;
        font-size: 0.9rem;
        color: var(--color-text-muted, #5c5973);
        margin-bottom: 0.85rem;
    }

    .project-meta-strip strong {
        color: var(--color-text, #1d1a42);
    }

    .deadline-warning {
        color: #b42318;
        font-weight: 700;
    }

    .project-snippet {
        color: var(--color-text-muted, #4e4b66);
        font-size: 0.94rem;
        line-height: 1.55;
        margin-bottom: 0.9rem;
    }

    .action-alert-bar {
        margin: 0.75rem 0 1rem;
        padding: 0.7rem 0.95rem;
        border-radius: 8px;
        font-size: 0.88rem;
        font-weight: 600;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.75rem;
        flex-wrap: wrap;
    }

    .alert-deliverable {
        background-color: #e8eefc;
        border: 1px solid #c7d6fa;
        color: #1e3a8a;
    }

    .alert-applicants {
        background-color: #e6f7f0;
        border: 1px solid #bce6d5;
        color: #0e7d54;
    }

    .project-card-footer {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 0.85rem;
        flex-wrap: wrap;
        margin-top: 1rem;
        padding-top: 0.95rem;
        border-top: 1px solid var(--color-border, #ece6dc);
    }

    .applicant-pill {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        padding: 0.35rem 0.8rem;
        border-radius: 8px;
        background-color: #faf7f2;
        border: 1px solid #ece6dc;
        font-size: 0.88rem;
        font-weight: 600;
        color: var(--color-text, #1d1a42);
    }

    .card-actions {
        display: flex;
        align-items: center;
        gap: 0.65rem;
        flex-wrap: wrap;
    }

    .cancel-disclosure {
        position: relative;
        display: inline-block;
    }

    .cancel-disclosure summary {
        list-style: none;
        cursor: pointer;
        padding: 0.5rem 0.9rem;
        border-radius: 8px;
        font-size: 0.86rem;
        font-weight: 600;
        color: #b42318;
        border: 1px solid #f2c7bd;
        background-color: #fff8f6;
        transition: background-color 0.15s ease;
    }

    .cancel-disclosure summary::-webkit-details-marker {
        display: none;
    }

    .cancel-disclosure summary:hover {
        background-color: #fbece8;
    }

    .cancel-confirm-box {
        margin-top: 0.65rem;
        padding: 0.75rem 0.9rem;
        border-radius: 8px;
        background-color: #fbece8;
        border: 1px solid #f2c7bd;
        font-size: 0.85rem;
        color: #7a271a;
        display: flex;
        align-items: center;
        gap: 0.75rem;
        flex-wrap: wrap;
    }

    .btn-danger-solid {
        background-color: #b42318;
        color: #ffffff;
        border: none;
        border-radius: 6px;
        padding: 0.4rem 0.75rem;
        font-size: 0.82rem;
        font-weight: 700;
        cursor: pointer;
    }

    .btn-danger-solid:hover {
        background-color: #912018;
    }

    .empty-projects {
        text-align: center;
        padding: 2.75rem 1.5rem;
    }

    .empty-projects p {
        max-width: 500px;
        margin: 0.5rem auto 1.35rem;
    }
</style>

<div class="page-header">
    <div>
        <h1>Manage My Projects</h1>
        <p class="text-muted">Monitor your posted opportunities, inspect incoming applicants, and approve completed work.</p>
    </div>
    <div style="display: flex; gap: 0.65rem; flex-wrap: wrap;">
        <a href="<?= BASE_URL ?>/business/post_project.php" class="btn btn-business">+ Post New Project</a>
        <a href="<?= BASE_URL ?>/business/profile.php" class="btn btn-outline">Business Profile</a>
    </div>
</div>

<?php if (!empty($errors)): ?>
    <div class="alert alert-error" role="alert">
        <strong>Please note:</strong>
        <ul class="error-list">
            <?php foreach ($errors as $error): ?>
                <li><?= e($error) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<!-- Business Summary Metrics -->
<section class="grid-4" style="margin-bottom: 1.75rem;" aria-label="Business Project Summary">
    <div class="stat-card">
        <div class="stat-value stat-emerald"><?= $counts['open'] ?></div>
        <div class="stat-label">Open Projects</div>
    </div>
    <div class="stat-card">
        <div class="stat-value stat-indigo"><?= $counts['in_progress'] ?></div>
        <div class="stat-label">In Progress</div>
    </div>
    <div class="stat-card">
        <div class="stat-value stat-crimson"><?= $totalApplicants ?></div>
        <div class="stat-label">Total Applicants</div>
    </div>
    <div class="stat-card">
        <div class="stat-value stat-amber"><?= $counts['completed'] ?></div>
        <div class="stat-label">Completed</div>
    </div>
</section>

<!-- Status Filter Tabs -->
<nav class="manage-tabs" aria-label="Filter Projects by Status">
    <?php
    $tabLabels = [
        'all'         => 'All Projects',
        'open'        => 'Open',
        'in_progress' => 'In Progress',
        'completed'   => 'Completed',
        'cancelled'   => 'Cancelled',
    ];
    foreach ($tabLabels as $key => $label):
        $isActive = ($activeFilter === $key);
        $tabUrl   = BASE_URL . '/business/manage_projects.php' . ($key === 'all' ? '' : '?status=' . urlencode($key));
    ?>
        <a href="<?= e($tabUrl) ?>" class="tab-pill <?= $isActive ? 'active' : '' ?>">
            <span><?= e($label) ?></span>
            <span class="tab-count"><?= $counts[$key] ?></span>
        </a>
    <?php endforeach; ?>
</nav>

<!-- Project Cards -->
<?php if (empty($filteredProjects)): ?>
    <section class="card empty-projects">
        <?php if ($counts['all'] === 0): ?>
            <h2>You Haven't Posted Any Projects Yet</h2>
            <p class="text-muted">
                Publish your first small project with a clear budget and deadline to start receiving applications from talented local university students.
            </p>
            <a href="<?= BASE_URL ?>/business/post_project.php" class="btn btn-business">Post Your First Project</a>
        <?php else: ?>
            <h2>No <?= e($tabLabels[$activeFilter] ?? '') ?> Projects</h2>
            <p class="text-muted">
                You don't currently have any projects with this status.
            </p>
            <a href="<?= BASE_URL ?>/business/manage_projects.php" class="btn btn-outline">View All Projects</a>
        <?php endif; ?>
    </section>
<?php else: ?>
    <section class="projects-stack" aria-label="Posted Projects">
        <?php foreach ($filteredProjects as $project): ?>
            <?php
            $status         = (string) $project['status'];
            $badgeLabel     = $statusLabels[$status] ?? ucfirst($status);
            $applicantCount = (int) $project['applicant_count'];
            $pendingCount   = (int) $project['pending_count'];
            $submittedCount = (int) $project['submitted_count'];

            $skills = array_filter(
                array_map('trim', explode(',', (string) ($project['skills_required'] ?? ''))),
                static fn(string $s): bool => $s !== ''
            );

            // Friendly description snippet
            $rawDesc = trim((string) $project['description']);
            $snippet = mb_strlen($rawDesc) > 220 ? mb_substr($rawDesc, 0, 220) . '...' : $rawDesc;

            // Deadline display & overdue check for active projects
            $deadlineFormatted = date('M j, Y', strtotime((string) $project['deadline']));
            $createdFormatted  = date('M j, Y', strtotime((string) $project['created_at']));
            $isOverdue         = false;
            try {
                $deadlineObj = new DateTimeImmutable((string) $project['deadline']);
                $isOverdue   = in_array($status, ['open', 'in_progress'], true) && $deadlineObj < $today;
            } catch (Exception $e) {
                $isOverdue = false;
            }

            // Dynamic CTA text for the Review Applicants button
            $reviewUrl = BASE_URL . '/business/review_applicants.php?project_id=' . (int) $project['id'];
            if ($submittedCount > 0 && $status === 'in_progress') {
                $reviewBtnLabel = 'Review Deliverable & Rate';
            } elseif ($status === 'completed') {
                $reviewBtnLabel = 'View Completed Summary';
            } else {
                $reviewBtnLabel = 'Review Applicants (' . $applicantCount . ')';
            }
            ?>
            <article class="card project-manage-card status-border-<?= e($status) ?>">
                <div class="project-card-header">
                    <div>
                        <h2 style="margin-bottom: 0.2rem; font-size: 1.2rem;">
                            <?= e($project['title']) ?>
                        </h2>
                        <span class="text-muted" style="font-size: 0.85rem;">
                            Posted on <?= e($createdFormatted) ?>
                        </span>
                    </div>
                    <span class="status-badge badge-<?= e($status) ?>">
                        <?= e($badgeLabel) ?>
                    </span>
                </div>

                <div class="project-meta-strip">
                    <span>Budget: <strong>ETB <?= number_format((float) $project['budget'], 2) ?></strong></span>
                    <span>
                        Deadline:
                        <strong class="<?= $isOverdue ? 'deadline-warning' : '' ?>">
                            <?= e($deadlineFormatted) ?><?= $isOverdue ? ' (Past Due)' : '' ?>
                        </strong>
                    </span>
                </div>

                <p class="project-snippet"><?= e($snippet) ?></p>

                <?php if (!empty($skills)): ?>
                    <div class="skill-tags" style="margin-bottom: 0.5rem;">
                        <?php foreach ($skills as $skill): ?>
                            <span class="skill-tag"><?= e($skill) ?></span>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <!-- Action Highlights -->
                <?php if ($submittedCount > 0 && $status === 'in_progress'): ?>
                    <div class="action-alert-bar alert-deliverable">
                        <span>A hired student has submitted their final deliverable and is waiting for your approval &amp; 1–5 star rating.</span>
                    </div>
                <?php elseif ($pendingCount > 0 && $status === 'open'): ?>
                    <div class="action-alert-bar alert-applicants">
                        <span>
                            <?= $pendingCount ?> pending <?= $pendingCount === 1 ? 'application' : 'applications' ?> ready for your review.
                        </span>
                    </div>
                <?php endif; ?>

                <div class="project-card-footer">
                    <span class="applicant-pill">
                        <?= $applicantCount ?> <?= $applicantCount === 1 ? 'Applicant' : 'Applicants' ?>
                    </span>

                    <div class="card-actions">
                        <a href="<?= e($reviewUrl) ?>" class="btn <?= ($submittedCount > 0 || $pendingCount > 0) ? 'btn-business' : 'btn-outline' ?> btn-sm">
                            <?= e($reviewBtnLabel) ?>
                        </a>

                        <?php if ($status === 'open'): ?>
                            <details class="cancel-disclosure">
                                <summary>Cancel Project</summary>
                                <div class="cancel-confirm-box">
                                    <span>Close this project to new applicants?</span>
                                    <form method="POST" action="" style="margin: 0;">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="cancel_project">
                                        <input type="hidden" name="project_id" value="<?= (int) $project['id'] ?>">
                                        <button type="submit" class="btn-danger-solid">Yes, Cancel</button>
                                    </form>
                                </div>
                            </details>
                        <?php endif; ?>
                    </div>
                </div>
            </article>
        <?php endforeach; ?>
    </section>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>