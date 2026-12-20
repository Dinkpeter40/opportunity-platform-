
-- SkillBridge Local
-- Sample Seed Data
-- Database: skill_matching_platform
-- Member: Adane

USE skill_matching_platform;

-- 1. INSERT TWO STUDENTS AND TWO BUSINESSES

INSERT INTO users (full_name, email, password_hash, role)
VALUES
(
    'Abebe Kebede',
    'abebe@student.com',
    '$2y$10$92IXUNpjokjOQOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi',
    'student'
),
(
    'Hana Tesfaye',
    'hana@student.com',
    '$2y$10$92IXUNpjokjOQOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi',
    'student'
),
(
    'Dawit Business',
    'dawit@business.com',
    '$2y$10$92IXUNpjokjOQOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi',
    'business'
),
(
    'Mekdes Business',
    'mekdes@business.com',
    '$2y$10$92IXUNpjokjOQOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi',
    'business'
);

-- 2. GET USER IDs

SET @student1 = (
    SELECT id FROM users WHERE email = 'abebe@student.com'
);

SET @student2 = (
    SELECT id FROM users WHERE email = 'hana@student.com'
);

SET @business1 = (
    SELECT id FROM users WHERE email = 'dawit@business.com'
);

SET @business2 = (
    SELECT id FROM users WHERE email = 'mekdes@business.com'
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
)
ON DUPLICATE KEY UPDATE
department = VALUES(department),
academic_year = VALUES(academic_year),
skills = VALUES(skills),
bio = VALUES(bio);

-- 4. INSERT BUSINESS PROFILES

INSERT INTO business_profiles
(user_id, company_name, category, location, description, website_url)
VALUES
(
    @business1,
    'Dawit Digital Solutions',
    'Information Technology',
    'Addis Ababa, Ethiopia',
    'A small company providing digital solutions and web development services.',
    ''
),
(
    @business2,
    'Mekdes Creative Studio',
    'Creative Services',
    'Hawassa, Ethiopia',
    'A creative business working on graphic design and digital marketing.',
    ''
)
ON DUPLICATE KEY UPDATE
company_name = VALUES(company_name),
category = VALUES(category),
location = VALUES(location),
description = VALUES(description);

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

-- 6. VERIFY INSERTED DATA

SELECT * FROM users;

SELECT * FROM student_profiles;

SELECT * FROM business_profiles;

SELECT id, business_id, title, budget, deadline, status
FROM projects;