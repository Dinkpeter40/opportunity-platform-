<?php
declare(strict_types=1);

/**
 * Dynamic Verified Portfolio (student/portfolio.php)
 *
 * Supports:
 * 1. Public / Business viewing of any student's verified portfolio via ?student_id={id}.
 * 2. Personal viewing when a logged-in student clicks "Portfolio" in the navigation bar.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';

// Determine which student's portfolio to display
$requestedId = isset($_GET['student_id']) ? (int) $_GET['student_id'] : 0;

if ($requestedId > 0) {
    $studentId = $requestedId;
} elseif (current_user_role() === 'student') {
    $studentId = (int) current_user_id();
} else {
    // No student_id provided and viewer is not a logged-in student
    $studentId = 0;
}

$isOwnPortfolio = (current_user_role() === 'student' && (int) current_user_id() === $studentId && $studentId > 0);

$student        = null;
$portfolioItems = [];
$totalCompleted = 0;
$averageRating  = null;
$errorMsg       = '';

if ($studentId > 0) {
    try {
        // 1. Fetch student account & profile details (must have role = 'student')
        $userStmt = $pdo->prepare(
            'SELECT u.id, u.full_name,
                    sp.department, sp.academic_year, sp.skills, sp.bio, sp.portfolio_url
             FROM users u
             LEFT JOIN student_profiles sp ON sp.user_id = u.id
             WHERE u.id = :user_id AND u.role = :role
             LIMIT 1'
        );
        $userStmt->execute([
            ':user_id' => $studentId,
            ':role'    => 'student',
        ]);
        $student = $userStmt->fetch() ?: null;

        // 2. Fetch verified portfolio items joined with business company names
        if ($student) {
            $itemsStmt = $pdo->prepare(
                'SELECT
                    pi.id,
                    pi.project_title,
                    pi.skills_used,
                    pi.deliverable_url,
                    pi.rating,
                    pi.feedback,
                    pi.completed_at,
                    COALESCE(NULLIF(bp.company_name, \'\'), b.full_name) AS business_name,
                    bp.location AS business_location
                 FROM portfolio_items pi
                 INNER JOIN users b ON b.id = pi.business_id
                 LEFT JOIN business_profiles bp ON bp.user_id = pi.business_id
                 WHERE pi.student_id = :student_id
                 ORDER BY pi.completed_at DESC, pi.id DESC'
            );
            $itemsStmt->execute([':student_id' => $studentId]);
            $portfolioItems = $itemsStmt->fetchAll();

            $totalCompleted = count($portfolioItems);
            if ($totalCompleted > 0) {
                $ratingSum = 0;
                foreach ($portfolioItems as $item) {
                    $ratingSum += (int) $item['rating'];
                }
                $averageRating = round($ratingSum / $totalCompleted, 1);
            }
        }
    } catch (PDOException $e) {
        $errorMsg = 'Unable to load portfolio details right now. Please try again shortly.';
    }
}

$studentName = $student ? (string) $student['full_name'] : 'Student';
$pageTitle   = $student ? ($isOwnPortfolio ? 'My Portfolio' : $studentName . '\'s Portfolio') : 'Student Portfolio';

require_once __DIR__ . '/../includes/header.php';
?>

<style>
    .portfolio-summary-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 1rem;
        margin-bottom: 1.5rem;
    }

    @media (max-width: 720px) {
        .portfolio-summary-grid {
            grid-template-columns: 1fr;
        }
    }

    .portfolio-profile-card {
        margin-bottom: 1.5rem;
        border-top: 4px solid #0e7d54;
    }

    .portfolio-stack {
        display: flex;
        flex-direction: column;
        gap: 1.25rem;
    }

    .portfolio-card {
        border-left: 4px solid #0e7d54;
    }

    .portfolio-card-top {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        gap: 1rem;
        flex-wrap: wrap;
        margin-bottom: 0.75rem;
    }

    .portfolio-rating-badge {
        display: inline-flex;
        align-items: center;
        gap: 0.4rem;
        padding: 0.3rem 0.75rem;
        border-radius: 999px;
        background-color: #fef3c7;
        color: #92400e;
        font-weight: 700;
        font-size: 0.88rem;
        white-space: nowrap;
    }

    .portfolio-stars {
        color: #d97706;
        letter-spacing: 0.06em;
    }

    .portfolio-feedback-box {
        margin: 0.85rem 0;
        padding: 0.9rem 1rem;
        border-radius: 10px;
        background-color: #faf7f2;
        border: 1px solid #ece6dc;
        font-style: italic;
        line-height: 1.6;
    }

    .portfolio-meta-row {
        display: flex;
        flex-wrap: wrap;
        justify-content: space-between;
        align-items: center;
        gap: 0.75rem;
        margin-top: 0.9rem;
        padding-top: 0.85rem;
        border-top: 1px solid var(--color-border, #ece6dc);
        font-size: 0.9rem;
    }

    .empty-portfolio {
        text-align: center;
        padding: 2.5rem 1.5rem;
    }

    .empty-portfolio p {
        max-width: 500px;
        margin: 0.5rem auto 1.25rem;
    }
</style>

<div class="page-header">
    <div>
        <h1><?= $student ? e($studentName) . '\'s Verified Portfolio' : 'Verified Student Portfolio' ?></h1>
        <p class="text-muted">
            <?php if ($isOwnPortfolio): ?>
                Your verified completed micro-projects, skills, and business ratings.
            <?php elseif ($student): ?>
                Verified local micro-projects completed and rated by businesses.
            <?php else: ?>
                Inspect verified project completions and ratings earned on SkillBridge Local.
            <?php endif; ?>
        </p>
    </div>
    <div style="display: flex; gap: 0.65rem; flex-wrap: wrap;">
        <?php if (current_user_role() === 'business'): ?>
            <a href="<?= BASE_URL ?>/business/manage_projects.php" class="btn btn-outline">&larr; Back to My Projects</a>
        <?php elseif (current_user_role() === 'student'): ?>
            <a href="<?= BASE_URL ?>/student/dashboard.php" class="btn btn-outline">My Dashboard</a>
            <a href="<?= BASE_URL ?>/student/profile.php" class="btn btn-student">Edit Profile</a>
        <?php else: ?>
            <a href="<?= BASE_URL ?>/browse_projects.php" class="btn btn-outline">Browse Projects</a>
        <?php endif; ?>
    </div>
</div>

<?php if ($errorMsg !== ''): ?>
    <div class="alert alert-error" role="alert">
        <?= e($errorMsg) ?>
    </div>
<?php endif; ?>

<?php if (!$student): ?>
    <section class="card empty-portfolio">
        <h2>Student Portfolio Not Found</h2>
        <p class="text-muted">
            We couldn't find a student portfolio matching that link.
        </p>
        <a href="<?= BASE_URL ?>/index.php" class="btn btn-outline">Return Home</a>
    </section>
<?php else: ?>
    <?php
    $profileSkills = array_filter(
        array_map('trim', explode(',', (string) ($student['skills'] ?? ''))),
        static fn(string $s): bool => $s !== ''
    );
    ?>

    <!-- Student Profile Header Card -->
    <section class="card portfolio-profile-card">
        <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 1rem; flex-wrap: wrap;">
            <div>
                <span class="role-pill role-pill-student" style="margin-bottom: 0.45rem;">Verified Student Profile</span>
                <h2 style="margin: 0 0 0.25rem;"><?= e($studentName) ?></h2>
                <p class="text-muted" style="margin: 0;">
                    <?= e($student['department'] ?: 'Department not listed') ?>
                    <?php if (!empty($student['academic_year'])): ?>
                        &middot; <?= e($student['academic_year']) ?>
                    <?php endif; ?>
                </p>
            </div>

            <?php if (!empty($student['portfolio_url']) && filter_var($student['portfolio_url'], FILTER_VALIDATE_URL)): ?>
                <a href="<?= e($student['portfolio_url']) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline btn-sm">
                    External Link / GitHub &nearr;
                </a>
            <?php endif; ?>
        </div>

        <?php if (!empty($student['bio'])): ?>
            <p style="margin: 0.9rem 0 0.75rem; line-height: 1.6;">
                <?= nl2br(e($student['bio'])) ?>
            </p>
        <?php endif; ?>

        <?php if (!empty($profileSkills)): ?>
            <div class="skill-tags" style="margin-top: 0.75rem;">
                <?php foreach ($profileSkills as $skill): ?>
                    <span class="skill-tag"><?= e($skill) ?></span>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <!-- Verified Stats -->
    <section class="portfolio-summary-grid" aria-label="Portfolio Statistics">
        <div class="stat-card">
            <div class="stat-value stat-emerald"><?= $totalCompleted ?></div>
            <div class="stat-label">Verified Projects</div>
        </div>
        <div class="stat-card">
            <div class="stat-value stat-amber">
                <?= $averageRating !== null ? number_format($averageRating, 1) . ' / 5' : '—' ?>
            </div>
            <div class="stat-label">Average Rating</div>
        </div>
        <div class="stat-card">
            <div class="stat-value stat-indigo"><?= count($profileSkills) ?></div>
            <div class="stat-label">Listed Skills</div>
        </div>
    </section>

    <!-- Verified Completed Projects List -->
    <?php if (empty($portfolioItems)): ?>
        <section class="card empty-portfolio">
            <h2>No Verified Projects Yet</h2>
            <p class="text-muted">
                <?php if ($isOwnPortfolio): ?>
                    You haven't completed any rated projects yet. Once a business approves your submitted deliverable and leaves a 1–5 star rating, it will appear here automatically.
                <?php else: ?>
                    <?= e($studentName) ?> hasn't completed any rated micro-projects on SkillBridge Local yet.
                <?php endif; ?>
            </p>
            <?php if ($isOwnPortfolio): ?>
                <a href="<?= BASE_URL ?>/browse_projects.php" class="btn btn-student">Browse Open Projects</a>
            <?php endif; ?>
        </section>
    <?php else: ?>
        <section class="portfolio-stack" aria-label="Completed Projects">
            <?php foreach ($portfolioItems as $item): ?>
                <?php
                $rating = max(1, min(5, (int) $item['rating']));
                $usedSkills = array_filter(
                    array_map('trim', explode(',', (string) ($item['skills_used'] ?? ''))),
                    static fn(string $s): bool => $s !== ''
                );
                $deliverable = trim((string) ($item['deliverable_url'] ?? ''));
                $hasValidDeliverable = $deliverable !== ''
                    && filter_var($deliverable, FILTER_VALIDATE_URL)
                    && in_array(strtolower((string) parse_url($deliverable, PHP_URL_SCHEME)), ['http', 'https'], true);
                ?>
                <article class="card portfolio-card">
                    <div class="portfolio-card-top">
                        <div>
                            <h2 style="margin: 0 0 0.25rem; font-size: 1.2rem;">
                                <?= e($item['project_title']) ?>
                            </h2>
                            <p class="text-muted" style="margin: 0; font-size: 0.92rem;">
                                Verified by <strong><?= e($item['business_name']) ?></strong>
                                <?php if (!empty($item['business_location'])): ?>
                                    &middot; <?= e($item['business_location']) ?>
                                <?php endif; ?>
                            </p>
                        </div>

                        <span class="portfolio-rating-badge" aria-label="Rated <?= $rating ?> out of 5 stars">
                            <span class="portfolio-stars"><?= str_repeat('&#9733;', $rating) . str_repeat('&#9734;', 5 - $rating) ?></span>
                            <span><?= $rating ?>/5</span>
                        </span>
                    </div>

                    <?php if (!empty($usedSkills)): ?>
                        <div class="skill-tags" style="margin-bottom: 0.5rem;">
                            <?php foreach ($usedSkills as $skill): ?>
                                <span class="skill-tag"><?= e($skill) ?></span>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <div class="portfolio-feedback-box">
                        &ldquo;<?= e($item['feedback'] ?: 'No written feedback provided.') ?>&rdquo;
                    </div>

                    <div class="portfolio-meta-row">
                        <span class="text-muted">
                            Completed on
                            <strong>
                                <?= !empty($item['completed_at'])
                                    ? e(date('F j, Y', strtotime((string) $item['completed_at'])))
                                    : 'N/A' ?>
                            </strong>
                        </span>

                        <?php if ($hasValidDeliverable): ?>
                            <a href="<?= e($deliverable) ?>" target="_blank" rel="noopener noreferrer" class="btn btn-outline btn-sm">
                                View Completed Deliverable &nearr;
                            </a>
                        <?php endif; ?>
                    </div>
                </article>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>
<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>