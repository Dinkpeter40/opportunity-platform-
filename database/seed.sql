-- ============================================================
-- SkillBridge Local — Sample Seed Data
-- Database: skill_matching_platform
-- Member: Adane
--
-- Login Password for ALL seeded accounts below: password
-- Valid bcrypt hash for "password":
--   $2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi
-- ============================================================

USE skill_matching_platform;

-- 1. INSERT TWO STUDENTS, TWO BUSINESSES, AND ADANE'S ACCOUNT
-- (Using INSERT IGNORE so re-importing this file never throws duplicate email errors)

INSERT IGNORE INTO users (full_name, email, password_hash, role)
VALUES
(
    'Abebe Kebede',
    'abebe@student.com',
    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
    'student'
),
(
    'Hana Tesfaye',
    'hana@student.com',
    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
    'student'
),
(
    'Adane Dawit',
    'adanedawit08@gmail.com',
    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
    'student'
),
(
    'Dawit Business',
    'dawit@business.com',
    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
    'business'
),
(
    'Mekdes Business',
    'mekdes@business.com',
    '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
    'business'
);

-- Repair password_hash on seeded users if they were previously imported with the mistyped hash
UPDATE users
SET password_hash = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'
WHERE email IN (
    'abebe@student.com',
    'hana@student.com',
    'adanedawit08@gmail.com',
    'dawit@business.com',
    'mekdes@business.com'
);

-- 2. GET USER IDs

SET @student1 = (
    SELECT id FROM users WHERE email = 'abebe@student.com' LIMIT 1
);

SET @student2 = (
    SELECT id FROM users WHERE email = 'hana@student.com' LIMIT 1
);

SET @student3 = (
    SELECT id FROM users WHERE email = 'adanedawit08@gmail.com' LIMIT 1
);

SET @business1 = (
    SELECT id FROM users WHERE email = 'dawit@business.com' LIMIT 1
);

SET @business2 = (
    SELECT id FROM users WHERE email = 'mekdes@business.com' LIMIT 1
);

-- 3. INSERT STUDENT PROFILES

INSERT INTO student_profiles
(user_id, department, academic_year, skills, bio, portfolio_url)
VALUES
(
    @student1,
    'Software Engineering',
    '3rd Year',
    'HTML, CSS, JavaScript, PHP',
    'Interested in web development and software projects.',
    ''
),
(
    @student2,
    'Computer Science',
    '2nd Year',
    'Python, Java, Database Design',
    'Interested in programming and database development.',
    ''
),
(
    @student3,
    'Computer Science',
    '3rd Year',
    'HTML, CSS, JavaScript, PHP, MySQL',
    'Full-stack student developer focused on local business web projects.',
    ''
)
ON DUPLICATE KEY UPDATE
    department    = VALUES(department),
    academic_year = VALUES(academic_year),
    skills        = VALUES(skills),
    bio           = VALUES(bio);

-- 4. INSERT BUSINESS PROFILES

INSERT INTO business_profiles
(user_id, company_name, category, location, description, website_url)
VALUES
(
    @business1,
    'Dawit Digital Solutions',
    'Technology & IT Services',
    'Addis Ababa, Ethiopia',
    'A small company providing digital solutions and web development services.',
    ''
),
(
    @business2,
    'Mekdes Creative Studio',
    'Media, Events & Marketing',
    'Hawassa, Ethiopia',
    'A creative business working on graphic design and digital marketing.',
    ''
)
ON DUPLICATE KEY UPDATE
    company_name = VALUES(company_name),
    category     = VALUES(category),
    location     = VALUES(location),
    description  = VALUES(description);

-- 5. INSERT FOUR OPEN PROJECTS

INSERT INTO projects
(business_id, title, description, skills_required, budget, deadline, status)
SELECT
    @business1,
    'Business Website Development',
    'Develop a responsive website for a small business.',
    'HTML, CSS, JavaScript, PHP',
    5000.00,
    DATE_ADD(CURDATE(), INTERVAL 30 DAY),
    'open'
WHERE NOT EXISTS (
    SELECT 1 FROM projects
    WHERE business_id = @business1
    AND title = 'Business Website Development'
);

INSERT INTO projects
(business_id, title, description, skills_required, budget, deadline, status)
SELECT
    @business1,
    'Student Management System',
    'Build a basic student management system with database integration.',
    'PHP, MySQL, HTML, CSS',
    7000.00,
    DATE_ADD(CURDATE(), INTERVAL 45 DAY),
    'open'
WHERE NOT EXISTS (
    SELECT 1 FROM projects
    WHERE business_id = @business1
      AND title = 'Student Management System'
);

INSERT INTO projects
(business_id, title, description, skills_required, budget, deadline, status)
SELECT
    @business2,
    'Social Media Graphic Design',
    'Create promotional graphics for social media platforms.',
    'Photoshop, Canva, Graphic Design',
    3000.00,
    DATE_ADD(CURDATE(), INTERVAL 20 DAY),
    'open'
WHERE NOT EXISTS (
    SELECT 1 FROM projects
    WHERE business_id = @business2
      AND title = 'Social Media Graphic Design'
);

INSERT INTO projects
(business_id, title, description, skills_required, budget, deadline, status)
SELECT
    @business2,
    'Digital Marketing Campaign',
    'Prepare a digital marketing campaign for a local business.',
    'Digital Marketing, SEO, Social Media',
    4500.00,
    DATE_ADD(CURDATE(), INTERVAL 35 DAY),
    'open'
WHERE NOT EXISTS (
    SELECT 1 FROM projects
    WHERE business_id = @business2
      AND title = 'Digital Marketing Campaign'
);

-- 6. INSERT ADANE'S PORTFOLIO SAMPLE

SET @portfolio_student = (
    SELECT id FROM users
    WHERE email = 'adanedawit08@gmail.com'
      AND role = 'student'
    LIMIT 1
);

SET @portfolio_business = (
    SELECT id FROM users
    WHERE email = 'dawit@business.com'
      AND role = 'business'
    LIMIT 1
);

SET @portfolio_project = (
    SELECT id FROM projects
    WHERE business_id = @portfolio_business
      AND title = 'Business Website Development'
    LIMIT 1
);

INSERT INTO portfolio_items
(student_id, project_id, business_id, project_title,
 skills_used, deliverable_url, rating, feedback, completed_at)
SELECT
    @portfolio_student,
    @portfolio_project,
    @portfolio_business,
    'Business Website Development',
    'HTML, CSS, JavaScript, PHP',
    NULL,
    5,
    'Excellent work and good communication.',
    '2026-12-20 12:00:00'
WHERE @portfolio_student IS NOT NULL
  AND @portfolio_business IS NOT NULL
  AND @portfolio_project IS NOT NULL
  AND NOT EXISTS (
      SELECT 1 FROM portfolio_items
      WHERE project_id = @portfolio_project
  );

-- 7. VERIFY INSERTED DATA

SELECT id, full_name, email, role FROM users;
SELECT * FROM student_profiles;
SELECT * FROM business_profiles;
SELECT id, business_id, title, budget, deadline, status FROM projects;