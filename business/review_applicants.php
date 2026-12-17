
<?php

/*
|--------------------------------------------------------------------------
| SkillBridge Local - Applicant Review & Hiring
|--------------------------------------------------------------------------
*/

// 1. Database and authentication
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';

// 2. Business access only
require_role('business');

$businessId = current_user_id();

if (!$businessId) {
    http_response_code(403);
    exit('Access denied.');
}

$successMessage = '';
$errorMessage = '';

/*
|--------------------------------------------------------------------------
| 3. Handle Accept / Reject
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    verify_csrf();

    $applicationId = filter_input(
        INPUT_POST,
        'application_id',
        FILTER_VALIDATE_INT
    );

    $projectId = filter_input(
        INPUT_POST,
        'project_id',
        FILTER_VALIDATE_INT
    );

    $action = $_POST['action'] ?? '';

    if (
        !$applicationId ||
        !$projectId ||
        !in_array($action, ['accept', 'reject'], true)
    ) {
        set_flash('error', 'Invalid request.');
        header('Location: review_applicants.php');
        exit;
    }

    try {

        $pdo->beginTransaction();

        // Check application ownership and lock project/application
        $sql = "
            SELECT
                a.id,
                a.project_id,
                a.status AS application_status,
                p.status AS project_status
            FROM applications a
            INNER JOIN projects p
                ON p.id = a.project_id
            WHERE a.id = :application_id
              AND a.project_id = :project_id
              AND p.business_id = :business_id
            FOR UPDATE
        ";

        $stmt = $pdo->prepare($sql);

        $stmt->execute([
            ':application_id' => $applicationId,
            ':project_id' => $projectId,
            ':business_id' => $businessId
        ]);

        $application = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$application) {
            throw new Exception('Application not found or access denied.');
        }

        if ($application['application_status'] !== 'pending') {
            throw new Exception('This application has already been reviewed.');
        }

        if (!in_array(
            $application['project_status'],
            ['open', 'in_progress'],
            true
        )) {
            throw new Exception('This project is not accepting applications.');
        }

        // ACCEPT APPLICATION
        if ($action === 'accept') {

            $updateSql = "
                UPDATE applications
                SET status = 'accepted'
                WHERE id = :application_id
                  AND status = 'pending'
            ";

            $updateStmt = $pdo->prepare($updateSql);

            $updateStmt->execute([
                ':application_id' => $applicationId
            ]);

            if ($updateStmt->rowCount() !== 1) {
                throw new Exception('Could not accept application.');
            }

            // Multiple students can be accepted for one project
            $projectSql = "
                UPDATE projects
                SET status = 'in_progress'
                WHERE id = :project_id
                  AND business_id = :business_id
                  AND status = 'open'
            ";

            $projectStmt = $pdo->prepare($projectSql);

            $projectStmt->execute([
                ':project_id' => $projectId,
                ':business_id' => $businessId
            ]);

            $successMessage = 'Student accepted successfully!';
        }

        // REJECT APPLICATION
        if ($action === 'reject') {

            $updateSql = "
                UPDATE applications
                SET status = 'rejected'
                WHERE id = :application_id
                  AND status = 'pending'
            ";

            $updateStmt = $pdo->prepare($updateSql);

            $updateStmt->execute([
                ':application_id' => $applicationId
            ]);

            if ($updateStmt->rowCount() !== 1) {
                throw new Exception('Could not reject application.');
            }

            $successMessage = 'Student rejected successfully!';
        }

        $pdo->commit();

        set_flash('success', $successMessage);

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log($e->getMessage());

        set_flash(
            'error',
            'The action could not be completed. Please try again.'
        );
    }

    header(
        'Location: review_applicants.php?project_id=' . $projectId
    );
    exit;
}

/*
|--------------------------------------------------------------------------
| 4. Flash Messages
|--------------------------------------------------------------------------
*/

$flash = get_flash();

/*
|--------------------------------------------------------------------------
| 5. Get Business Projects
|--------------------------------------------------------------------------
*/

$projectsSql = "
    SELECT
        p.id,
        p.title,
        p.description,
        p.budget,
        p.deadline,
        p.status,
        COUNT(a.id) AS total_applicants
    FROM projects p
    LEFT JOIN applications a
        ON a.project_id = p.id
    WHERE p.business_id = :business_id
    GROUP BY
        p.id,
        p.title,
        p.description,
        p.budget,
        p.deadline,
        p.status,
        p.created_at
    ORDER BY p.created_at DESC
";

$projectsStmt = $pdo->prepare($projectsSql);

$projectsStmt->execute([
    ':business_id' => $businessId
]);

$projects = $projectsStmt->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| 6. Get Selected Project
|--------------------------------------------------------------------------
*/

$selectedProjectId = filter_input(
    INPUT_GET,
    'project_id',
    FILTER_VALIDATE_INT
);

$selectedProject = null;
$applicants = [];

if ($selectedProjectId) {

    // Check that this project belongs to the logged-in business
    $selectedSql = "
        SELECT *
        FROM projects
        WHERE id = :project_id
          AND business_id = :business_id
    ";

    $selectedStmt = $pdo->prepare($selectedSql);

    $selectedStmt->execute([
        ':project_id' => $selectedProjectId,
        ':business_id' => $businessId
    ]);

    $selectedProject = $selectedStmt->fetch(PDO::FETCH_ASSOC);

    if ($selectedProject) {

        // Get students who applied for this project
        $applicantsSql = "
            SELECT
                a.id AS application_id,
                a.cover_note,
                a.sample_work_url,
                a.status AS application_status,
                a.applied_at,

                u.id AS student_id,
                u.full_name,
                u.email,

                sp.department,
                sp.academic_year,
                sp.skills,
                sp.bio,
                sp.portfolio_url

            FROM applications a

            INNER JOIN users u
                ON u.id = a.student_id

            LEFT JOIN student_profiles sp
                ON sp.user_id = u.id

            WHERE a.project_id = :project_id

            ORDER BY
                CASE
                    WHEN a.status = 'pending' THEN 1
                    WHEN a.status = 'accepted' THEN 2
                    WHEN a.status = 'rejected' THEN 3
                    ELSE 4
                END,
                a.applied_at DESC
        ";

        $applicantsStmt = $pdo->prepare($applicantsSql);

        $applicantsStmt->execute([
            ':project_id' => $selectedProjectId
        ]);

        $applicants = $applicantsStmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

/*
|--------------------------------------------------------------------------
| 7. Application Status CSS Class
|--------------------------------------------------------------------------
*/

function statusClass(string $status): string
{
    $allowedStatuses = [
        'pending',
        'accepted',
        'rejected',
        'submitted',
        'completed'
    ];

    return in_array($status, $allowedStatuses, true)
        ? $status
        : 'unknown';
}

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Applicant Review | SkillBridge Local</title>

    <style>

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: Arial, sans-serif;
            background: #f4f6f9;
            color: #333;
            line-height: 1.6;
        }

        .container {
            max-width: 1150px;
            margin: 35px auto;
            padding: 20px;
        }

        .page-header {
            margin-bottom: 25px;
        }

        .page-header h1 {
            color: #1e293b;
            margin-bottom: 8px;
        }

        .page-header p {
            color: #64748b;
        }

        .message {
            padding: 14px;
            margin-bottom: 20px;
            border-radius: 7px;
        }

        .success {
            background: #dcfce7;
            color: #166534;
        }

        .error {
            background: #fee2e2;
            color: #991b1b;
        }

        .project-list {
            display: grid;
            grid-template-columns:
                repeat(auto-fit, minmax(230px, 1fr));
            gap: 18px;
            margin-bottom: 30px;
        }

        .project-card {
            background: white;
            padding: 20px;
            border-radius: 10px;
            border: 1px solid #e2e8f0;
        }

        .project-card h3 {
            margin-bottom: 10px;
            color: #1e293b;
        }

        .project-card p {
            color: #64748b;
            margin-bottom: 8px;
            font-size: 14px;
        }

        .view-btn {
            display: inline-block;
            margin-top: 12px;
            background: #2563eb;
            color: white;
            padding: 9px 15px;
            border-radius: 6px;
            text-decoration: none;
        }

        .view-btn:hover {
            background: #1d4ed8;
        }

        .section-title {
            margin: 25px 0 15px;
            color: #1e293b;
        }

        .applicant-card {
            background: white;
            padding: 22px;
            margin-bottom: 18px;
            border-radius: 10px;
            border: 1px solid #e2e8f0;
        }

        .applicant-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 15px;
        }

        .applicant-header h3 {
            color: #1e293b;
        }

        .applicant-info p {
            margin: 7px 0;
            color: #475569;
            overflow-wrap: anywhere;
        }

        .status {
            display: inline-block;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: bold;
            text-transform: capitalize;
        }

        .status.pending {
            background: #fef3c7;
            color: #92400e;
        }

        .status.accepted {
            background: #dcfce7;
            color: #166534;
        }

        .status.rejected {
            background: #fee2e2;
            color: #991b1b;
        }

        .status.submitted {
            background: #dbeafe;
            color: #1e40af;
        }

        .status.completed {
            background: #ede9fe;
            color: #5b21b6;
        }

        .actions {
            display: flex;
            gap: 10px;
            margin-top: 18px;
        }

        .btn {
            border: none;
            padding: 10px 18px;
            border-radius: 6px;
            cursor: pointer;
            color: white;
            font-weight: bold;
        }

        .accept-btn {
            background: #16a34a;
        }

        .accept-btn:hover {
            background: #15803d;
        }

        .reject-btn {
            background: #dc2626;
        }

        .reject-btn:hover {
            background: #b91c1c;
        }

        .empty {
            background: white;
            padding: 25px;
            text-align: center;
            border-radius: 10px;
            color: #64748b;
        }

        .back-link {
            display: inline-block;
            margin-bottom: 20px;
            color: #2563eb;
            text-decoration: none;
        }

        @media (max-width: 600px) {

            .container {
                padding: 12px;
            }

            .actions {
                flex-direction: column;
            }

            .btn {
                width: 100%;
            }

        }

    </style>

</head>

<body>

<div class="container">

    <!-- PAGE HEADER -->

    <div class="page-header">

        <h1>Applicant Review & Hiring</h1>

        <p>
            Review student applications and select candidates
            for your projects.
        </p>

    </div>


    <!-- FLASH MESSAGE -->

    <?php if ($flash): ?>

        <div class="message <?= e($flash['type']) ?>">

            <?= e($flash['message']) ?>

        </div>

    <?php endif; ?>


    <!-- PROJECT LIST -->

    <h2 class="section-title">Your Projects</h2>

    <?php if (empty($projects)): ?>

        <div class="empty">
            You have not posted any projects yet.
        </div>

    <?php else: ?>

        <div class="project-list">

            <?php foreach ($projects as $project): ?>

                <div class="project-card">

                    <h3><?= e($project['title']) ?></h3>

                    <p>
                        Applicants:
                        <?= (int) $project['total_applicants'] ?>
                    </p>

                    <p>
                        Budget:
                        <?= e((string) $project['budget']) ?>
                    </p>

                    <p>
                        Status:
                        <?= e($project['status']) ?>
                    </p>

                    <a
                        class="view-btn"
                        href="review_applicants.php?project_id=<?= (int) $project['id'] ?>"
                    >
                        Review Applicants
                    </a>

                </div>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>


    <!-- SELECTED PROJECT -->

    <?php if ($selectedProject): ?>

        <a href="review_applicants.php" class="back-link">
            &larr; Back to Projects
        </a>

        <h2 class="section-title">
            Applicants for:
            <?= e($selectedProject['title']) ?>
        </h2>

        <p>
            Project Status:

            <span class="status <?= e(statusClass($selectedProject['status'])) ?>">
                <?= e($selectedProject['status']) ?>
            </span>
        </p>


        <!-- APPLICANTS -->

        <?php if (empty($applicants)): ?>

            <div class="empty">
                No students have applied for this project yet.
            </div>

        <?php else: ?>

            <?php foreach ($applicants as $applicant): ?>

                <div class="applicant-card">

                    <div class="applicant-header">

                        <h3>
                            <?= e($applicant['full_name']) ?>
                        </h3>

                        <span class="status <?= e(statusClass($applicant['application_status'])) ?>">
                            <?= e($applicant['application_status']) ?>
                        </span>

                    </div>


                    <!-- STUDENT INFORMATION -->

                    <div class="applicant-info">

                        <p>
                            <strong>Email:</strong>
                            <?= e($applicant['email']) ?>
                        </p>

                        <p>
                            <strong>Department:</strong>
                            <?= e($applicant['department'] ?? 'Not provided') ?>
                        </p>

                        <p>
                            <strong>Academic Year:</strong>
                            <?= e($applicant['academic_year'] ?? 'Not provided') ?>
                        </p>

                        <p>
                            <strong>Skills:</strong>
                            <?= e($applicant['skills'] ?? 'Not provided') ?>
                        </p>

                        <p>
                            <strong>About Student:</strong>
                            <?= e($applicant['bio'] ?? 'Not provided') ?>
                        </p>

                        <p>
                            <strong>Cover Note:</strong>
                            <?= nl2br(e($applicant['cover_note'] ?? 'No cover note provided')) ?>
                        </p>

                        <p>
                            <strong>Applied At:</strong>
                            <?= e($applicant['applied_at']) ?>
                        </p>


                        <?php if (!empty($applicant['sample_work_url'])): ?>

                            <p>
                                <strong>Sample Work:</strong>

                                <a
                                    href="<?= e($applicant['sample_work_url']) ?>"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                >
                                    View Sample Work
                                </a>
                            </p>

                        <?php endif; ?>


                        <?php if (!empty($applicant['portfolio_url'])): ?>

                            <p>
                                <strong>Portfolio:</strong>

                                <a
                                    href="<?= e($applicant['portfolio_url']) ?>"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                >
                                    View Portfolio
                                </a>
                            </p>

                        <?php endif; ?>

                    </div>


                    <!-- ACCEPT / REJECT -->

                    <?php if (
                        $applicant['application_status'] === 'pending'
                        && in_array(
                            $selectedProject['status'],
                            ['open', 'in_progress'],
                            true
                        )
                    ): ?>

                        <div class="actions">

                            <!-- ACCEPT -->

                            <form
                                method="POST"
                                onsubmit="return confirm('Accept this student?');"
                            >

                                <?= csrf_field() ?>

                                <input
                                    type="hidden"
                                    name="application_id"
                                    value="<?= (int) $applicant['application_id'] ?>"
                                >

                                <input
                                    type="hidden"
                                    name="project_id"
                                    value="<?= (int) $selectedProject['id'] ?>"
                                >

                                <input
                                    type="hidden"
                                    name="action"
                                    value="accept"
                                >

                                <button
                                    type="submit"
                                    class="btn accept-btn"
                                >
                                    Accept
                                </button>

                            </form>


                            <!-- REJECT -->

                            <form
                                method="POST"
                                onsubmit="return confirm('Reject this student?');"
                            >

                                <?= csrf_field() ?>

                                <input
                                    type="hidden"
                                    name="application_id"
                                    value="<?= (int) $applicant['application_id'] ?>"
                                >

                                <input
                                    type="hidden"
                                    name="project_id"
                                    value="<?= (int) $selectedProject['id'] ?>"
                                >

                                <input
                                    type="hidden"
                                    name="action"
                                    value="reject"
                                >

                                <button
                                    type="submit"
                                    class="btn reject-btn"
                                >
                                    Reject
                                </button>

                            </form>

                        </div>

                    <?php endif; ?>

                </div>

            <?php endforeach; ?>

        <?php endif; ?>


    <?php elseif ($selectedProjectId): ?>

        <div class="message error">
            Project not found or you do not have permission to view it.
        </div>

    <?php endif; ?>

</div>

</body>
</html>
