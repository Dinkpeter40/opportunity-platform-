-- ============================================================
-- Local Skills-Based Opportunity Matching Platform
-- Database Schema (MySQL 8 / MariaDB / XAMPP)
-- ============================================================

CREATE DATABASE IF NOT EXISTS skill_matching_platform
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE skill_matching_platform;

-- 1. USERS TABLE (Students & Businesses)
CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(120) NOT NULL,
    email VARCHAR(160) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('student', 'business') NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_users_role (role)
) ENGINE=InnoDB;

-- 2. STUDENT PROFILES TABLE
CREATE TABLE IF NOT EXISTS student_profiles (
    user_id INT UNSIGNED PRIMARY KEY,
    department VARCHAR(120) DEFAULT '',
    academic_year VARCHAR(40) DEFAULT '',
    skills VARCHAR(500) DEFAULT '',
    bio TEXT DEFAULT NULL,
    portfolio_url VARCHAR(255) DEFAULT '',
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_student_profile_user
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 3. BUSINESS PROFILES TABLE
CREATE TABLE IF NOT EXISTS business_profiles (
    user_id INT UNSIGNED PRIMARY KEY,
    company_name VARCHAR(160) NOT NULL DEFAULT '',
    category VARCHAR(100) DEFAULT '',
    location VARCHAR(160) DEFAULT '',
    description TEXT DEFAULT NULL,
    website_url VARCHAR(255) DEFAULT '',
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_business_profile_user
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 4. PROJECTS TABLE
CREATE TABLE IF NOT EXISTS projects (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    business_id INT UNSIGNED NOT NULL,
    title VARCHAR(180) NOT NULL,
    description TEXT NOT NULL,
    skills_required VARCHAR(255) NOT NULL,
    budget DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    deadline DATE NOT NULL,
    status ENUM('open', 'in_progress', 'completed', 'cancelled') NOT NULL DEFAULT 'open',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_projects_status (status),
    INDEX idx_projects_business (business_id),
    CONSTRAINT fk_projects_business
        FOREIGN KEY (business_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 5. APPLICATIONS TABLE
CREATE TABLE IF NOT EXISTS applications (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    project_id INT UNSIGNED NOT NULL,
    student_id INT UNSIGNED NOT NULL,
    cover_note TEXT NOT NULL,
    sample_work_url VARCHAR(255) DEFAULT NULL,
    deliverable_url VARCHAR(255) DEFAULT NULL,
    status ENUM('pending', 'accepted', 'rejected', 'submitted', 'completed') NOT NULL DEFAULT 'pending',
    applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_project_student (project_id, student_id),
    INDEX idx_applications_student (student_id),
    INDEX idx_applications_status (status),
    CONSTRAINT fk_applications_project
        FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
    CONSTRAINT fk_applications_student
        FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 6. PORTFOLIO ITEMS TABLE (Auto-generated upon Project Completion & Rating)
CREATE TABLE IF NOT EXISTS portfolio_items (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    student_id INT UNSIGNED NOT NULL,
    project_id INT UNSIGNED NOT NULL UNIQUE,
    business_id INT UNSIGNED NOT NULL,
    project_title VARCHAR(180) NOT NULL,
    skills_used VARCHAR(255) NOT NULL,
    deliverable_url VARCHAR(255) DEFAULT NULL,
    rating TINYINT UNSIGNED NOT NULL,
    feedback TEXT NOT NULL,
    completed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_portfolio_student (student_id),
    CONSTRAINT chk_rating_range CHECK (rating >= 1 AND rating <= 5),
    CONSTRAINT fk_portfolio_student
        FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_portfolio_project
        FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
    CONSTRAINT fk_portfolio_business
        FOREIGN KEY (business_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;