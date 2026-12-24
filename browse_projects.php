<?php
declare(strict_types=1);

/**
 * Browse & Filter Open Projects (browse_projects.php)
 * Assigned to: Biruktawit (Branch: feature/biruktawit-browse)
 *
 * Public project discovery page allowing students and visitors to search and filter
 * open local micro-projects live (via assets/js/browse.js -> api/projects.php)
 * by keyword/skill, maximum budget, deadline, and sort order.
 */

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

// Pre-fill filter inputs if the user arrived via a shared URL (e.g., ?q=PHP&max_budget=5000)
$initialQ         = trim((string) ($_GET['q'] ?? ''));
$initialSkill     = trim((string) ($_GET['skill'] ?? ''));
$initialMaxBudget = trim((string) ($_GET['max_budget'] ?? ''));
$initialDeadline  = trim((string) ($_GET['deadline'] ?? ''));
$initialSort      = trim((string) ($_GET['sort'] ?? 'newest'));

$allowedSorts = ['newest', 'deadline_asc', 'budget_desc', 'budget_asc'];
if (!in_array($initialSort, $allowedSorts, true)) {
    $initialSort = 'newest';
}

// Gather popular skills from currently open projects for one-click quick filters
$popularSkills = [];
$totalOpenCount = 0;

try {
    $openRows = $pdo->query("SELECT skills_required FROM projects WHERE status = 'open'")->fetchAll();
    $totalOpenCount = count($openRows);

    $skillFrequency = [];
    $skillLabels    = [];
    foreach ($openRows as $row) {
        $parts = array_filter(
            array_map('trim', explode(',', (string) ($row['skills_required'] ?? ''))),
            static fn(string $s): bool => $s !== ''
        );
        foreach ($parts as $skill) {
            $key = mb_strtolower($skill);
            $skillFrequency[$key] = ($skillFrequency[$key] ?? 0) + 1;
            if (!isset($skillLabels[$key])) {
                $skillLabels[$key] = $skill;
            }
        }
    }

    arsort($skillFrequency);
    foreach (array_slice(array_keys($skillFrequency), 0, 8) as $key) {
        $popularSkills[] = $skillLabels[$key];
    }
} catch (PDOException $e) {
    // Keep empty defaults if the database is temporarily unavailable
}

// Fallback suggestions if no projects have been posted yet
if (empty($popularSkills)) {
    $popularSkills = ['HTML/CSS', 'PHP', 'Graphic Design', 'Canva', 'Social Media', 'Video Editing'];
}

$userRole  = current_user_role() ?? 'guest';
$pageTitle = 'Browse Projects';
require_once __DIR__ . '/includes/header.php';
?>

<style>
    .browse-filter-card {
        margin-bottom: 1.5rem;
    }

    .filter-grid {
        display: grid;
        grid-template-columns: minmax(220px, 1.8fr) minmax(140px, 0.9fr) minmax(150px, 1fr) minmax(160px, 1fr);
        gap: 1rem;
        align-items: end;
    }

    @media (max-width: 960px) {
        .filter-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }

    @media (max-width: 580px) {
        .filter-grid {
            grid-template-columns: 1fr;
        }
    }

    .filter-grid .form-group {
        margin-bottom: 0;
    }

    .filter-bottom-row {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 1rem;
        flex-wrap: wrap;
        margin-top: 1.1rem;
        padding-top: 1rem;
        border-top: 1px solid var(--color-border, #ece6dc);
    }

    .quick-skills-wrap {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 0.45rem;
    }

    .quick-skills-label {
        font-size: 0.82rem;
        font-weight: 700;
        color: var(--color-text-muted, #5c5973);
        margin-right: 0.25rem;
    }

    .skill-filter-chip {
        border: 1px solid #dfd7ca;
        background-color: #faf7f2;
        color: #1d1a42;
        border-radius: 999px;
        padding: 0.3rem 0.75rem;
        font-size: 0.8rem;
        font-weight: 600;
        cursor: pointer;
        transition: all 0.15s ease;
    }

    .skill-filter-chip:hover {
        border-color: #2b4c9b;
        color: #2b4c9b;
        background-color: #eef3fc;
    }

    .skill-filter-chip.active {
        background-color: #2b4c9b;
        border-color: #2b4c9b;
        color: #ffffff;
    }

    .results-toolbar {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 0.75rem;
        flex-wrap: wrap;
        margin-bottom: 1rem;
        font-size: 0.92rem;
        color: var(--color-text-muted, #5c5973);
    }

    .results-toolbar strong {
        color: var(--color-text, #1d1a42);
    }

    .live-indicator {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        font-size: 0.82rem;
        font-weight: 600;
        color: #0e7d54;
    }

    .live-dot {
        width: 8px;
        height: 8px;
        border-radius: 50%;
        background-color: #0e7d54;
        display: inline-block;
    }

    .projects-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 1.25rem;
    }

    @media (max-width: 820px) {
        .projects-grid {
            grid-template-columns: 1fr;
        }
    }

    .project-browse-card {
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        border-top: 4px solid #2b4c9b;
        transition: transform 0.16s ease, box-shadow 0.16s ease;
    }

    .project-browse-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 12px 26px rgba(29, 26, 66, 0.08);
    }

    .project-card-top {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 0.75rem;
        margin-bottom: 0.45rem;
    }

    .project-card-title {
        font-size: 1.15rem;
        margin: 0;
        color: var(--color-text, #1d1a42);
        line-height: 1.35;
    }

    .budget-badge {
        display: inline-flex;
        align-items: center;
        padding: 0.3rem 0.75rem;
        border-radius: 999px;
        background-color: #e6f7f0;
        color: #0e7d54;
        font-size: 0.84rem;
        font-weight: 800;
        white-space: nowrap;
    }

    .company-line {
        font-size: 0.88rem;
        color: var(--color-text-muted, #5c5973);
        margin-bottom: 0.8rem;
    }

    .company-line strong {
        color: var(--color-text, #1d1a42);
    }

    .project-excerpt {
        font-size: 0.93rem;
        line-height: 1.55;
        color: var(--color-text-muted, #4e4b66);
        margin-bottom: 1rem;
    }

    .card-skill-btn {
        border: 1px solid #e5dfd5;
        background-color: #faf7f2;
        color: #1d1a42;
        border-radius: 999px;
        padding: 0.22rem 0.65rem;
        font-size: 0.78rem;
        font-weight: 600;
        cursor: pointer;
        transition: background-color 0.15s ease, border-color 0.15s ease;
    }

    .card-skill-btn:hover {
        background-color: #eef3fc;
        border-color: #2b4c9b;
        color: #2b4c9b;
    }

    .project-card-meta {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 0.65rem;
        flex-wrap: wrap;
        font-size: 0.84rem;
        color: var(--color-text-muted, #5c5973);
        margin-top: 1rem;
        padding-top: 0.85rem;
        border-top: 1px solid var(--color-border, #ece6dc);
    }

    .deadline-tag {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
        font-weight: 600;
        color: var(--color-text, #1d1a42);
    }

    .deadline-urgent {
        color: #b42318;
    }

    .deadline-soon {
        color: #92400e;
    }

    .project-card-actions {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 0.75rem;
        margin-top: 0.9rem;
    }

    .applied-pill {
        display: inline-flex;
        align-items: center;
        gap: 0.35rem;
        padding: 0.42rem 0.85rem;
        border-radius: 8px;
        background-color: #e6f7f0;
        color: #0e7d54;
        font-size: 0.84rem;
        font-weight: 700;
        text-decoration: none;
    }

    .business-note-pill {
        font-size: 0.8rem;
        font-weight: 600;
        color: var(--color-text-muted, #5c5973);
        background-color: #faf7f2;
        border: 1px solid #ece6dc;
        border-radius: 8px;
        padding: 0.35rem 0.75rem;
    }

    .browse-state-box {
        grid-column: 1 / -1;
        text-align: center;
        padding: 2.75rem 1.5rem;
    }

    .browse-state-box p {
        max-width: 480px;
        margin: 0.5rem auto 1.25rem;
    }

    .skeleton-card {
        min-height: 220px;
        background: linear-gradient(90deg, #f7f4ee 25%, #efeae0 50%, #f7f4ee 75%);
        background-size: 200% 100%;
        animation: shimmer 1.2s infinite;
        border-radius: 14px;
        border: 1px solid #ece6dc;
    }

    @keyframes shimmer {
        0% { background-position: 200% 0; }
        100% { background-position: -200% 0; }
    }
</style>

<div class="page-header">
    <div>
        <h1>Browse Open Projects</h1>
        <p class="text-muted">
            Search and filter local micro-projects in real time by skills, budget, and deadline.
        </p>
    </div>
    <div style="display: flex; gap: 0.65rem; flex-wrap: wrap;">
        <?php if ($userRole === 'business'): ?>
            <a href="<?= BASE_URL ?>/business/post_project.php" class="btn btn-business">+ Post a Project</a>
            <a href="<?= BASE_URL ?>/business/manage_projects.php" class="btn btn-outline">Manage My Projects</a>
        <?php elseif ($userRole === 'student'): ?>
            <a href="<?= BASE_URL ?>/student/dashboard.php" class="btn btn-outline">My Applications</a>
            <a href="<?= BASE_URL ?>/student/profile.php" class="btn btn-student">Update My Skills</a>
        <?php else: ?>
            <a href="<?= BASE_URL ?>/auth/register.php?role=student" class="btn btn-student">Join as Student</a>
            <a href="<?= BASE_URL ?>/auth/login.php" class="btn btn-outline">Log In</a>
        <?php endif; ?>
    </div>
</div>

<!-- Live Search & Filter Bar -->
<section class="card browse-filter-card" aria-label="Filter Open Projects">
    <form id="browse-filter-form" method="GET" action="">
        <input type="hidden" id="filter-skill" name="skill" value="<?= e($initialSkill) ?>">

        <div class="filter-grid">
            <div class="form-group">
                <label for="filter-q">Search by Skill, Title, or Business</label>
                <input
                    type="search"
                    id="filter-q"
                    name="q"
                    class="form-control"
                    value="<?= e($initialQ) ?>"
                    placeholder="e.g., PHP, Graphic Design, Coffee Shop..."
                    autocomplete="off"
                >
            </div>

            <div class="form-group">
                <label for="filter-max-budget">Max Budget (ETB)</label>
                <input
                    type="number"
                    id="filter-max-budget"
                    name="max_budget"
                    class="form-control"
                    value="<?= e($initialMaxBudget) ?>"
                    placeholder="Any budget"
                    min="0"
                    step="100"
                >
            </div>

            <div class="form-group">
                <label for="filter-deadline">Deadline On or Before</label>
                <input
                    type="date"
                    id="filter-deadline"
                    name="deadline"
                    class="form-control"
                    value="<?= e($initialDeadline) ?>"
                >
            </div>

            <div class="form-group">
                <label for="filter-sort">Sort Results</label>
                <select id="filter-sort" name="sort" class="form-control">
                    <option value="newest" <?= $initialSort === 'newest' ? 'selected' : '' ?>>Newest Posted</option>
                    <option value="deadline_asc" <?= $initialSort === 'deadline_asc' ? 'selected' : '' ?>>Soonest Deadline</option>
                    <option value="budget_desc" <?= $initialSort === 'budget_desc' ? 'selected' : '' ?>>Highest Budget</option>
                    <option value="budget_asc" <?= $initialSort === 'budget_asc' ? 'selected' : '' ?>>Lowest Budget</option>
                </select>
            </div>
        </div>

        <div class="filter-bottom-row">
            <div class="quick-skills-wrap" aria-label="Quick Skill Filters">
                <span class="quick-skills-label">Quick Skills:</span>
                <?php foreach ($popularSkills as $skillTag): ?>
                    <?php $isActiveSkill = (mb_strtolower($initialSkill) === mb_strtolower($skillTag)); ?>
                    <button
                        type="button"
                        class="skill-filter-chip <?= $isActiveSkill ? 'active' : '' ?>"
                        data-skill-chip="<?= e($skillTag) ?>"
                        aria-pressed="<?= $isActiveSkill ? 'true' : 'false' ?>"
                    >
                        <?= e($skillTag) ?>
                    </button>
                <?php endforeach; ?>
            </div>

            <button type="button" id="btn-clear-filters" class="btn btn-outline btn-sm">
                Clear Filters
            </button>
        </div>
    </form>
</section>

<!-- Live Status / Count Bar -->
<div class="results-toolbar" aria-live="polite">
    <div id="results-summary">
        Loading open projects (<?= $totalOpenCount ?> available)...
    </div>
    <span class="live-indicator">
        <span class="live-dot" aria-hidden="true"></span>
        Live Search Enabled
    </span>
</div>

<!-- Live Project Cards Container -->
<section
    id="projects-container"
    class="projects-grid"
    data-api-url="<?= e(BASE_URL . '/api/projects.php') ?>"
    data-base-url="<?= e(BASE_URL) ?>"
    data-user-role="<?= e($userRole) ?>"
    aria-label="Open Projects Results"
>
    <!-- Loading placeholders replaced automatically by assets/js/browse.js -->
    <div class="skeleton-card" aria-hidden="true"></div>
    <div class="skeleton-card" aria-hidden="true"></div>
</section>

<noscript>
    <div class="alert alert-error" style="margin-top: 1rem;">
        JavaScript is required for live project search. Please enable JavaScript in your browser to browse open projects.
    </div>
</noscript>

<script src="<?= BASE_URL ?>/assets/js/browse.js?v=2" defer></script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>