<?php
declare(strict_types=1);

error_reporting(E_ALL);
ini_set('display_errors', '1');
ini_set('display_startup_errors', '1');

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';

require_role('student');

$userId = current_user_id();

// Get the logged-in student's information
$userStmt = $pdo->prepare("
    SELECT full_name
    FROM users
    WHERE id = :user_id
");

$userStmt->execute(['user_id' => $userId]);
$student = $userStmt->fetch();

$studentName = $student['full_name'] ?? 'Student';

$sql = "
    SELECT
        pi.project_title,
        pi.skills_used,
        pi.deliverable_url,
        pi.rating,
        pi.feedback,
        pi.completed_at,
        b.full_name AS business_name
    FROM portfolio_items pi
    INNER JOIN users b ON b.id = pi.business_id
    WHERE pi.student_id = :student_id
    ORDER BY pi.completed_at DESC
";

$stmt = $pdo->prepare($sql);
$stmt->execute(['student_id' => $userId]);
$portfolioItems = $stmt->fetchAll();

$pageTitle = 'My Portfolio';

require_once __DIR__ . '/../includes/header.php';
?>

<section class="page-header portfolio-header">
    <h1><?= e($studentName) ?>'s Portfolio</h1>

    <p class="text-muted">
        Welcome, <?= e($studentName) ?>!
    </p>

    <p class="text-muted">
        View your completed projects, skills, ratings, and feedback.
    </p>
</section>

<?php if (empty($portfolioItems)): ?>

    <div class="card">
        <h2>No Portfolio Projects Yet</h2>
        <p>
            You haven't added any completed projects to your portfolio yet.
            Once your projects are completed, they will appear here.
        </p>
    </div>

<?php else: ?>

    <?php foreach ($portfolioItems as $item): ?>

        <div class="card">
            <h2><?= e($item['project_title']) ?></h2>

            <p>
                <strong>Business:</strong>
                <?= e($item['business_name']) ?>
            </p>

            <p>
                <strong>Skills Used:</strong>
                <?= e($item['skills_used']) ?>
            </p>

            <p>
            <strong>Rating:</strong>
<?php if ($item['rating'] !== null): ?>
    <?= (int) $item['rating'] ?>/5
    <?= str_repeat('★', (int) $item['rating']) ?>
<?php else: ?>
    Not rated yet
<?php endif; ?>
            </p>

            <p>
                <strong>Feedback:</strong>
                <?= e($item['feedback'] ?: 'No feedback available yet.') ?>
            </p>

            <p>
                <strong>Completed:</strong>
                <?= $item['completed_at']
    ? e(date('M j, Y', strtotime($item['completed_at'])))
    : 'Not available' ?>
            </p>

            <?php
            $deliverable = $item['deliverable_url'] ?? '';
            ?>

            <?php if (
                $deliverable !== '' &&
                filter_var($deliverable, FILTER_VALIDATE_URL)
            ): ?>
                <p>
                    <strong>Deliverable:</strong>
                    <a href="<?= e($deliverable) ?>"
                       target="_blank"
                       rel="noopener noreferrer">
                        View Project
                    </a>
                </p>
            <?php endif; ?>

        </div>

    <?php endforeach; ?>

<?php endif; ?>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
  