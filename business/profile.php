<?php
declare(strict_types=1);

/**
 * Business Profile Setup Page (business/profile.php)
 * Allows Small Businesses to manage their company name, category, location,
 * description, and website URL.
 */

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth.php';

// Only logged-in business accounts can access this page
require_role('business');

$userId = current_user_id();
$errors = [];

$categoryOptions = [
    'Retail & Local Shop',
    'Cafe & Restaurant',
    'Technology & IT Services',
    'Education & Tutoring',
    'Health & Wellness',
    'Media, Events & Marketing',
    'Agriculture & Food Supply',
    'Construction & Real Estate',
    'Other Local Business',
];

// Handle Profile Update (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();

    $contactName = trim((string) ($_POST['full_name'] ?? ''));
    $companyName = trim((string) ($_POST['company_name'] ?? ''));
    $category    = trim((string) ($_POST['category'] ?? ''));
    $location    = trim((string) ($_POST['location'] ?? ''));
    $description = trim((string) ($_POST['description'] ?? ''));
    $websiteUrl  = trim((string) ($_POST['website_url'] ?? ''));

    // Validation
    if ($contactName === '' || mb_strlen($contactName) < 2) {
        $errors[] = 'Contact person name must be at least 2 characters.';
    }

    if ($companyName === '' || mb_strlen($companyName) < 2) {
        $errors[] = 'Company / Business name is required (at least 2 characters).';
    }

    if ($category !== '' && !in_array($category, $categoryOptions, true)) {
        $errors[] = 'Please choose a valid business category.';
    }

    if (mb_strlen($location) > 160) {
        $errors[] = 'Location must be 160 characters or fewer.';
    }

    if ($websiteUrl !== '' && !filter_var($websiteUrl, FILTER_VALIDATE_URL)) {
        $errors[] = 'Please enter a valid Website / Social Media URL (including https://).';
    }

    if (empty($errors)) {
        try {
            $pdo->beginTransaction();

            // Update account contact name
            $updateUser = $pdo->prepare('UPDATE users SET full_name = :full_name WHERE id = :id');
            $updateUser->execute([
                ':full_name' => $contactName,
                ':id'        => $userId,
            ]);

            // Upsert business profile row
            $upsertProfile = $pdo->prepare(
                'INSERT INTO business_profiles (user_id, company_name, category, location, description, website_url)
                 VALUES (:user_id, :company_name, :category, :location, :description, :website_url)
                 ON DUPLICATE KEY UPDATE
                    company_name = VALUES(company_name),
                    category     = VALUES(category),
                    location     = VALUES(location),
                    description  = VALUES(description),
                    website_url  = VALUES(website_url)'
            );
            $upsertProfile->execute([
                ':user_id'      => $userId,
                ':company_name' => $companyName,
                ':category'     => $category,
                ':location'     => $location,
                ':description'  => $description,
                ':website_url'  => $websiteUrl,
            ]);

            $pdo->commit();

            $_SESSION['full_name'] = $contactName;

            set_flash('success', 'Your business profile has been updated!');
            header('Location: ' . BASE_URL . '/business/profile.php');
            exit;
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = 'Could not save business profile: ' . $e->getMessage();
        }
    }
}

// Fetch current business profile data
$stmt = $pdo->prepare(
    'SELECT u.full_name, u.email,
            bp.company_name, bp.category, bp.location, bp.description, bp.website_url
     FROM users u
     LEFT JOIN business_profiles bp ON bp.user_id = u.id
     WHERE u.id = :id
     LIMIT 1'
);
$stmt->execute([':id' => $userId]);
$profile = $stmt->fetch() ?: [];

$form = [
    'full_name'    => $_POST['full_name']    ?? ($profile['full_name'] ?? ''),
    'email'        => $profile['email']      ?? '',
    'company_name' => $_POST['company_name'] ?? ($profile['company_name'] ?? ''),
    'category'     => $_POST['category']     ?? ($profile['category'] ?? ''),
    'location'     => $_POST['location']     ?? ($profile['location'] ?? ''),
    'description'  => $_POST['description']  ?? ($profile['description'] ?? ''),
    'website_url'  => $_POST['website_url']  ?? ($profile['website_url'] ?? ''),
];

// Calculate profile completeness
$filledFields = 0;
foreach (['company_name', 'category', 'location', 'description', 'full_name'] as $key) {
    if (trim((string) $form[$key]) !== '') {
        $filledFields++;
    }
}
$completeness = (int) round(($filledFields / 5) * 100);

$pageTitle = 'Business Profile';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="page-header">
    <div>
        <h1>Business Profile</h1>
        <p class="text-muted">Tell university students about your company, location, and what you do.</p>
    </div>
    <a href="<?= BASE_URL ?>/business/post_project.php" class="btn btn-business">Post a Project</a>
</div>

<div class="profile-layout">
    <!-- Left Column: Edit Form -->
    <section class="card">
        <h2 style="margin-bottom: 1rem;">Company Information</h2>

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

            <div class="form-row-2">
                <div class="form-group">
                    <label for="company_name">Company / Business Name</label>
                    <input
                        type="text"
                        id="company_name"
                        name="company_name"
                        class="form-control"
                        value="<?= e($form['company_name']) ?>"
                        placeholder="e.g., Sunrise Coffee Roasters"
                        required
                    >
                </div>

                <div class="form-group">
                    <label for="category">Business Category</label>
                    <select id="category" name="category" class="form-control">
                        <option value="">-- Select Category --</option>
                        <?php foreach ($categoryOptions as $option): ?>
                            <option value="<?= e($option) ?>" <?= $form['category'] === $option ? 'selected' : '' ?>>
                                <?= e($option) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-row-2">
                <div class="form-group">
                    <label for="full_name">Primary Contact Name</label>
                    <input
                        type="text"
                        id="full_name"
                        name="full_name"
                        class="form-control"
                        value="<?= e($form['full_name']) ?>"
                        required
                    >
                </div>

                <div class="form-group">
                    <label for="email">Business Email</label>
                    <input
                        type="email"
                        id="email"
                        class="form-control"
                        value="<?= e($form['email']) ?>"
                        disabled
                    >
                </div>
            </div>

            <div class="form-row-2">
                <div class="form-group">
                    <label for="location">Location / City</label>
                    <input
                        type="text"
                        id="location"
                        name="location"
                        class="form-control"
                        value="<?= e($form['location']) ?>"
                        placeholder="e.g., Hosaina, Central Ethiopia"
                    >
                </div>

                <div class="form-group">
                    <label for="website_url">Website or Social Page (optional)</label>
                    <input
                        type="url"
                        id="website_url"
                        name="website_url"
                        class="form-control"
                        value="<?= e($form['website_url']) ?>"
                        placeholder="https://yourbusiness.com"
                    >
                </div>
            </div>

            <div class="form-group">
                <label for="description">About Your Business</label>
                <textarea
                    id="description"
                    name="description"
                    rows="4"
                    class="form-control"
                    placeholder="Briefly describe your products, services, and the kinds of student talent you are looking to collaborate with..."
                ><?= e($form['description']) ?></textarea>
            </div>

            <button type="submit" class="btn btn-business">
                Save Business Profile
            </button>
        </form>
    </section>

    <!-- Right Column: Student-Facing Business Preview -->
    <aside class="card profile-preview">
        <div class="profile-completeness">
            <div class="completeness-header">
                <strong>Profile Strength</strong>
                <span><?= $completeness ?>%</span>
            </div>
            <div class="progress-track">
                <div class="progress-fill business-fill" style="width: <?= $completeness ?>%;"></div>
            </div>
        </div>

        <hr class="divider">

        <span class="nav-user-pill pill-business" style="margin-bottom: 0.75rem;">Business Preview</span>
        <h3 style="margin-bottom: 0.25rem;"><?= e($form['company_name'] ?: 'Your Company Name') ?></h3>
        <p class="text-muted" style="margin-bottom: 1rem;">
            <?= e($form['category'] ?: 'Category not set') ?>
            <?php if ($form['location'] !== ''): ?>
                &middot; <?= e($form['location']) ?>
            <?php endif; ?>
        </p>

        <div class="profile-section">
            <h4>Contact Person</h4>
            <p><?= e($form['full_name']) ?></p>
        </div>

        <div class="profile-section">
            <h4>About the Business</h4>
            <p><?= $form['description'] !== '' ? nl2br(e($form['description'])) : '<span class="text-muted">Add a short business overview so students trust your project listings.</span>' ?></p>
        </div>

        <?php if ($form['website_url'] !== ''): ?>
            <div class="profile-section">
                <h4>Website</h4>
                <a href="<?= e($form['website_url']) ?>" target="_blank" rel="noopener noreferrer">
                    <?= e($form['website_url']) ?> &nearr;
                </a>
            </div>
        <?php endif; ?>
    </aside>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>