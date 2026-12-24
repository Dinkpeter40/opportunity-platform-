<?php
declare(strict_types=1);

/**
 * Live Projects Filter API (api/projects.php)
 * Assigned to: Biruktawit (Branch: feature/biruktawit-browse)
 *
 * Accepts optional GET query parameters:
 *   - q           : Keyword or skill search (matches title, description, skills, company, location)
 *   - skill       : Specific skill tag filter
 *   - max_budget  : Maximum budget in ETB (numeric)
 *   - deadline    : Latest acceptable deadline (YYYY-MM-DD)
 *   - sort        : newest | deadline_asc | budget_desc | budget_asc
 *
 * Returns a JSON response containing matching 'open' projects joined with business details.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

// Only allow GET requests on this read-only endpoint
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode([
        'status'  => 'error',
        'message' => 'Method not allowed. Use GET to fetch projects.',
    ]);
    exit;
}

// 1. Read and sanitize optional GET filters
$query     = trim((string) ($_GET['q'] ?? ''));
$skill     = trim((string) ($_GET['skill'] ?? ''));
$maxBudget = trim((string) ($_GET['max_budget'] ?? ''));
$deadline  = trim((string) ($_GET['deadline'] ?? ''));
$sort      = trim((string) ($_GET['sort'] ?? 'newest'));

$userRole  = current_user_role();
$studentId = ($userRole === 'student') ? (int) current_user_id() : 0;

// 2. Build dynamic WHERE clauses safely using unique PDO named parameters
//    (PDO::ATTR_EMULATE_PREPARES is false in config/db.php, so every placeholder name must be unique.)
$conditions = ["p.status = 'open'"];
$params     = [];

if ($query !== '') {
    $likeValue              = '%' . $query . '%';
    $conditions[]           = '(p.title LIKE :q_title
                                OR p.description LIKE :q_desc
                                OR p.skills_required LIKE :q_skills
                                OR COALESCE(NULLIF(bp.company_name, \'\'), u.full_name) LIKE :q_company
                                OR COALESCE(bp.location, \'\') LIKE :q_location)';
    $params[':q_title']     = $likeValue;
    $params[':q_desc']      = $likeValue;
    $params[':q_skills']    = $likeValue;
    $params[':q_company']   = $likeValue;
    $params[':q_location']  = $likeValue;
}

if ($skill !== '') {
    $conditions[]        = 'p.skills_required LIKE :skill_filter';
    $params[':skill_filter'] = '%' . $skill . '%';
}

if ($maxBudget !== '' && is_numeric($maxBudget)) {
    $budgetLimit = (float) $maxBudget;
    if ($budgetLimit >= 0) {
        $conditions[]          = 'p.budget <= :max_budget';
        $params[':max_budget'] = $budgetLimit;
    }
}

if ($deadline !== '') {
    $parsedDeadline = DateTimeImmutable::createFromFormat('!Y-m-d', $deadline);
    if ($parsedDeadline && $parsedDeadline->format('Y-m-d') === $deadline) {
        $conditions[]        = 'p.deadline <= :deadline';
        $params[':deadline'] = $deadline;
    }
}

// Strict allow-list for ORDER BY clause
$orderByMap = [
    'newest'       => 'p.created_at DESC, p.id DESC',
    'deadline_asc' => 'p.deadline ASC, p.created_at DESC',
    'budget_desc'  => 'p.budget DESC, p.created_at DESC',
    'budget_asc'   => 'p.budget ASC, p.created_at DESC',
];
$orderBySql = $orderByMap[$sort] ?? $orderByMap['newest'];

// Include student-specific application status if a student is currently logged in
$studentJoinSql   = '';
$studentSelectSql = 'NULL AS my_application_status';
if ($studentId > 0) {
    $studentJoinSql         = 'LEFT JOIN applications my_app
                                   ON my_app.project_id = p.id
                                  AND my_app.student_id = :current_student_id';
    $studentSelectSql       = 'my_app.status AS my_application_status';
    $params[':current_student_id'] = $studentId;
}

$sql = "SELECT
            p.id,
            p.title,
            p.description,
            p.skills_required,
            p.budget,
            p.deadline,
            p.status,
            p.created_at,
            COALESCE(NULLIF(bp.company_name, ''), u.full_name) AS company_name,
            COALESCE(bp.category, '') AS business_category,
            COALESCE(bp.location, '') AS business_location,
            (SELECT COUNT(*) FROM applications a WHERE a.project_id = p.id) AS applicant_count,
            {$studentSelectSql}
        FROM projects p
        INNER JOIN users u ON u.id = p.business_id
        LEFT JOIN business_profiles bp ON bp.user_id = p.business_id
        {$studentJoinSql}
        WHERE " . implode(' AND ', $conditions) . "
        ORDER BY {$orderBySql}
        LIMIT 100";

try {
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    // Format each row into a clean, frontend-friendly structure
    $projects = [];
    foreach ($rows as $row) {
        $skillsList = array_values(array_filter(
            array_map('trim', explode(',', (string) ($row['skills_required'] ?? ''))),
            static fn(string $item): bool => $item !== ''
        ));

        $projects[] = [
            'id'                    => (int) $row['id'],
            'title'                 => (string) $row['title'],
            'description'           => (string) $row['description'],
            'skills_required'       => (string) $row['skills_required'],
            'skills'                => $skillsList,
            'budget'                => (float) $row['budget'],
            'deadline'              => (string) $row['deadline'],
            'status'                => (string) $row['status'],
            'created_at'            => (string) $row['created_at'],
            'company_name'          => (string) $row['company_name'],
            'business_category'     => (string) $row['business_category'],
            'business_location'     => (string) $row['business_location'],
            'applicant_count'       => (int) $row['applicant_count'],
            'already_applied'       => $row['my_application_status'] !== null,
            'my_application_status' => $row['my_application_status'],
        ];
    }

    echo json_encode([
        'status'    => 'ok',
        'count'     => count($projects),
        'user_role' => $userRole ?? 'guest',
        'projects'  => $projects,
    ], JSON_UNESCAPED_UNICODE);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        'status'  => 'error',
        'message' => 'Could not load projects from the database. Please try again shortly.',
    ]);
}