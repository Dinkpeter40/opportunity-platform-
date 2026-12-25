<?php
declare(strict_types=1);

/**
 * Post a Small Project (business/post_project.php)
 * Assigned to: Bezawit (Branch: feature/bezawit-projects)
 *
 * Allows logged-in small businesses to publish a new micro-project with a title,
 * description, comma-separated required skills, budget (ETB), and target deadline.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';

// Only logged-in business accounts can post projects
require_role('business');

$businessId = (int) current_user_id();
$errors     = [];
$todayStr   = (new DateTimeImmutable('today'))->format('Y-m-d');

// Default form values (re-populated if validation fails)
$form = [
    'title'           => '',
    'description'     => '',
    'skills_required' => '',
    'budget'          => '',
    'deadline'        => '',
];

// Fetch business profile summary to show helpful preview/completeness reminder
$businessProfile = null;
try {
    $profileStmt = $pdo->prepare(
        'SELECT company_name, category, location
         FROM business_profiles
         WHERE user_id = :user_id
         LIMIT 1'
    );
    $profileStmt->execute([':user_id' => $businessId]);
    $businessProfile = $profileStmt->fetch() ?: null;
} catch (PDOException $e) {
    // Non-blocking: allow posting even if profile preview query fails
}

// Handle Project Submission (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $form['title']           = trim((string) ($_POST['title'] ?? ''));
    $form['description']     = trim((string) ($_POST['description'] ?? ''));
    $rawSkills               = trim((string) ($_POST['skills_required'] ?? ''));
    $form['budget']          = trim((string) ($_POST['budget'] ?? ''));
    $form['deadline']        = trim((string) ($_POST['deadline'] ?? ''));

    // Normalize comma-separated skill tags (trim spaces, drop empties, deduplicate)
    $skillParts = array_filter(
        array_map('trim', explode(',', $rawSkills)),
        static fn(string $skill): bool => $skill !== ''
    );
    $uniqueSkills = [];
    $seenLower    = [];
    foreach ($skillParts as $skill) {
        $lower = mb_strtolower($skill);
        if (!isset($seenLower[$lower])) {
            $seenLower[$lower] = true;
            $uniqueSkills[]    = $skill;
        }
    }
    $cleanSkills             = implode(', ', $uniqueSkills);
    $form['skills_required'] = $cleanSkills;

    // 1. Validate Title
    if ($form['title'] === '' || mb_strlen($form['title']) < 5) {
        $errors[] = 'Project title must be at least 5 characters long.';
    } elseif (mb_strlen($form['title']) > 180) {
        $errors[] = 'Project title must be 180 characters or fewer.';
    }

    // 2. Validate Description
    if ($form['description'] === '' || mb_strlen($form['description']) < 20) {
        $errors[] = 'Please provide a clear project description (at least 20 characters).';
    } elseif (mb_strlen($form['description']) > 5000) {
        $errors[] = 'Project description is too long (maximum 5,000 characters).';
    }

    // 3. Validate Required Skills
    if ($cleanSkills === '') {
        $errors[] = 'Please enter at least one required skill (e.g., Graphic Design, PHP, Video Editing).';
    } elseif (mb_strlen($cleanSkills) > 255) {
        $errors[] = 'Required skills list must be 255 characters or fewer.';
    }

    // 4. Validate Budget
    $budgetValue = null;
    if ($form['budget'] === '' || !is_numeric($form['budget'])) {
        $errors[] = 'Please enter a valid numeric budget amount.';
    } else {
        $budgetFloat = (float) $form['budget'];
        if ($budgetFloat <= 0) {
            $errors[] = 'Project budget must be greater than 0.';
        } elseif ($budgetFloat > 99999999.99) {
            $errors[] = 'Project budget exceeds the maximum allowed amount.';
        } else {
            $budgetValue = number_format($budgetFloat, 2, '.', '');
        }
    }

    // 5. Validate Deadline (must be valid YYYY-MM-DD and today or in the future)
    if ($form['deadline'] === '') {
        $errors[] = 'Please select a project deadline.';
    } else {
        $deadlineDate = DateTimeImmutable::createFromFormat('!Y-m-d', $form['deadline']);
        $todayDate    = new DateTimeImmutable('today');

        if (!$deadlineDate || $deadlineDate->format('Y-m-d') !== $form['deadline']) {
            $errors[] = 'Please choose a valid deadline date (YYYY-MM-DD).';
        } elseif ($deadlineDate < $todayDate) {
            $errors[] = 'The deadline cannot be in the past. Please choose today or a future date.';
        }
    }

    // 6. Save New Project to Database
    if (empty($errors)) {
        try {
            $insertStmt = $pdo->prepare(
                'INSERT INTO projects (business_id, title, description, skills_required, budget, deadline, status)
                 VALUES (:business_id, :title, :description, :skills_required, :budget, :deadline, :status)'
            );
            $insertStmt->execute([
                ':business_id'     => $businessId,
                ':title'           => $form['title'],
                ':description'     => $form['description'],
                ':skills_required' => $cleanSkills,
                ':budget'          => $budgetValue,
                ':deadline'        => $form['deadline'],
                ':status'          => 'open',
            ]);

            set_flash('success', 'Project "' . $form['title'] . '" has been published! Students can now discover and apply to it.');
            header('Location: ' . BASE_URL . '/business/manage_projects.php');
            exit;
        } catch (PDOException $e) {
            $errors[] = 'Unable to publish your project right now. Please check your database connection and try again.';
        }
    }
}

$companyDisplay = ($businessProfile && trim((string) ($businessProfile['company_name'] ?? '')) !== '')
    ? (string) $businessProfile['company_name']
    : current_user_name();

$isProfileIncomplete = !$businessProfile
    || trim((string) ($businessProfile['company_name'] ?? '')) === ''
    || trim((string) ($businessProfile['location'] ?? '')) === '';

$pageTitle = 'Post Project';
require_once __DIR__ . '/../includes/header.php';
?>

<style>
    .post-project-grid {
        display: grid;
        grid-template-columns: minmax(0, 1.45fr) minmax(270px, 0.85fr);
        gap: 1.5rem;
        align-items: start;
    }

    @media (max-width: 860px) {
        .post-project-grid {
            grid-template-columns: 1fr;
        }
    }

    .tips-list {
        margin: 0.75rem 0 0;
        padding-left: 1.15rem;
        display: flex;
        flex-direction: column;
        gap: 0.65rem;
        font-size: 0.92rem;
        color: var(--color-text-muted, #4e4b66);
        line-height: 1.5;
    }

    .tips-list strong {
        color: var(--color-text, #1d1a42);
    }

    .posting-as-box {
        padding: 0.9rem 1rem;
        border-radius: 10px;
        background-color: var(--color-surface-subtle, #faf7f2);
        border: 1px solid var(--color-border, #ece6dc);
        margin-bottom: 1.15rem;
    }

    .posting-as-label {
        font-size: 0.75rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: var(--color-text-muted, #5c5973);
        display: block;
        margin-bottom: 0.2rem;
    }

    .profile-nudge {
        margin-top: 1.15rem;
        padding: 0.85rem 1rem;
        border-radius: 10px;
        background-color: #fbece8;
        border: 1px solid #f2c7bd;
        font-size: 0.88rem;
        color: #7a271a;
    }

    .skill-suggestions {
        display: flex;
        flex-wrap: wrap;
        gap: 0.4rem;
        margin-top: 0.5rem;
    }

    .skill-chip-btn {
        border: 1px solid #e2dacd;
        background-color: #faf7f2;
        color: #1d1a42;
        border-radius: 999px;
        padding: 0.25rem 0.65rem;
        font-size: 0.8rem;
        font-weight: 600;
        cursor: pointer;
        transition: background-color 0.15s ease, border-color 0.15s ease;
    }

    .skill-chip-btn:hover {
        background-color: #fbece8;
        border-color: #dc563c;
        color: #b42318;
    }

    .required-mark {
        color: #dc563c;
    }
</style>

<div class="page-header">
    <div>
        <h1>Post a New Project</h1>
        <p class="text-muted">Share a short, well-scoped micro-project to attract skilled local university students.</p>
    </div>
    <a href="<?= BASE_URL ?>/business/manage_projects.php" class="btn btn-outline">Manage My Projects</a>
</div>

<div class="post-project-grid">
    <!-- Left Column: Project Creation Form -->
    <section class="card">
        <h2 style="margin-bottom: 0.35rem;">Project Details</h2>
        <p class="text-muted" style="margin-bottom: 1.25rem;">
            Once published, your project status is set to <strong>Open</strong> and appears immediately on the Browse Projects page.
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

        <form method="POST" action="" novalidate>
            <?= csrf_field() ?>

            <div class="form-group">
                <label for="title">Project Title <span class="required-mark" aria-hidden="true">*</span></label>
                <input
                    type="text"
                    id="title"
                    name="title"
                    class="form-control"
                    value="<?= e($form['title']) ?>"
                    placeholder="e.g., Redesign Our Coffee Shop Menu & Promo Flyer"
                    minlength="5"
                    maxlength="180"
                    required
                >
            </div>

            <div class="form-group">
                <label for="description">Project Description &amp; Deliverables <span class="required-mark" aria-hidden="true">*</span></label>
                <textarea
                    id="description"
                    name="description"
                    rows="6"
                    class="form-control"
                    minlength="20"
                    maxlength="5000"
                    placeholder="Describe the goal of the project, what final files or links the student should deliver, and any important brand or technical requirements..."
                    required
                ><?= e($form['description']) ?></textarea>
                <p class="form-hint">Clear deliverables help students submit stronger, more relevant applications.</p>
            </div>

            <div class="form-group">
                <label for="skills_required">Required Skills (comma-separated) <span class="required-mark" aria-hidden="true">*</span></label>
                <input
                    type="text"
                    id="skills_required"
                    name="skills_required"
                    class="form-control"
                    value="<?= e($form['skills_required']) ?>"
                    placeholder="e.g., Graphic Design, Canva, Photoshop"
                    maxlength="255"
                    required
                >
                <p class="form-hint">Separate skills with commas, or click a quick tag below to add it:</p>
                <div class="skill-suggestions" aria-label="Quick skill tag suggestions">
                    <?php
                    $suggestedSkills = ['HTML/CSS', 'PHP', 'JavaScript', 'Graphic Design', 'Canva', 'Social Media', 'Video Editing', 'Copywriting', 'Data Entry', 'Excel'];
                    foreach ($suggestedSkills as $tag):
                    ?>
                        <button type="button" class="skill-chip-btn" data-add-skill="<?= e($tag) ?>">+ <?= e($tag) ?></button>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="form-row-2">
                <div class="form-group">
                    <label for="budget">Fixed Budget (ETB) <span class="required-mark" aria-hidden="true">*</span></label>
                    <input
                        type="number"
                        id="budget"
                        name="budget"
                        class="form-control"
                        value="<?= e($form['budget']) ?>"
                        placeholder="e.g., 2500"
                        min="1"
                        max="99999999.99"
                        step="0.01"
                        required
                    >
                    <p class="form-hint">Enter the total payment amount in ETB for completing this project.</p>
                </div>

                <div class="form-group">
                    <label for="deadline">Target Deadline <span class="required-mark" aria-hidden="true">*</span></label>
                    <input
                        type="date"
                        id="deadline"
                        name="deadline"
                        class="form-control"
                        value="<?= e($form['deadline']) ?>"
                        min="<?= e($todayStr) ?>"
                        required
                    >
                    <p class="form-hint">Must be today or a future date.</p>
                </div>
            </div>

            <div style="display: flex; gap: 0.75rem; flex-wrap: wrap; align-items: center; margin-top: 0.5rem;">
                <button type="submit" class="btn btn-business">
                    Publish Project
                </button>
                <a href="<?= BASE_URL ?>/business/manage_projects.php" class="btn btn-outline">Cancel</a>
            </div>
        </form>
    </section>

    <!-- Right Column: Business Context & Posting Tips -->
    <aside class="card">
        <span class="role-pill role-pill-business" style="margin-bottom: 0.75rem;">Posting Summary</span>

        <div class="posting-as-box">
            <span class="posting-as-label">Posting As</span>
            <strong><?= e($companyDisplay) ?></strong>
            <?php if ($businessProfile && (!empty($businessProfile['category']) || !empty($businessProfile['location']))): ?>
                <p class="text-muted" style="margin: 0.25rem 0 0; font-size: 0.88rem;">
                    <?= e((string) ($businessProfile['category'] ?: 'Local Business')) ?>
                    <?php if (!empty($businessProfile['location'])): ?>
                        &middot; <?= e($businessProfile['location']) ?>
                    <?php endif; ?>
                </p>
            <?php endif; ?>
        </div>

        <h3 style="font-size: 1rem; margin-bottom: 0.25rem;">Tips for Great Student Applications</h3>
        <ul class="tips-list">
            <li><strong>Keep the scope small:</strong> Micro-projects that take 2–14 days get the fastest responses from university students.</li>
            <li><strong>List specific deliverables:</strong> Mention exact outputs (e.g., <em>"3 Instagram posts in PNG + Canva link"</em> or <em>"1 responsive landing page"</em>).</li>
            <li><strong>Use clear skill tags:</strong> Students filter projects by skill tags on the Browse Projects page.</li>
            <li><strong>Set a fair budget:</strong> Transparent budgets help students decide quickly before applying.</li>
        </ul>

        <?php if ($isProfileIncomplete): ?>
            <div class="profile-nudge">
                <strong>Complete Your Business Profile:</strong> Adding your company name and city builds trust with students.
                <a href="<?= BASE_URL ?>/business/profile.php" style="color: #7a271a; font-weight: 700;">Update Business Profile &rarr;</a>
            </div>
        <?php endif; ?>
    </aside>
</div>

<script>
    // Convenience helper: clicking a quick skill tag appends it cleanly to the skills input
    document.addEventListener('click', function (event) {
        const btn = event.target.closest('[data-add-skill]');
        if (!btn) {
            return;
        }
        const input = document.getElementById('skills_required');
        if (!input) {
            return;
        }

        const skillToAdd = btn.getAttribute('data-add-skill') || '';
        const existing = input.value
            .split(',')
            .map(function (item) { return item.trim(); })
            .filter(function (item) { return item !== ''; });

        const alreadyPresent = existing.some(function (item) {
            return item.toLowerCase() === skillToAdd.toLowerCase();
        });

        if (!alreadyPresent) {
            existing.push(skillToAdd);
            input.value = existing.join(', ');
        }
        input.focus();
    });
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>