-- HireSwipe Complete Database Schema (MariaDB / MySQL 8 Compatible)
CREATE DATABASE IF NOT EXISTS `hireswipe`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `hireswipe`;

SET FOREIGN_KEY_CHECKS = 0;

-- 1. USERS (Single account supporting both Employer and Job Seeker roles)
CREATE TABLE `users` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `email` VARCHAR(191) NOT NULL UNIQUE,
    `phone` VARCHAR(30) NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `google_id` VARCHAR(191) NULL UNIQUE,
    `active_role` ENUM('employer', 'job_seeker') NULL DEFAULT NULL,
    `otp_code` VARCHAR(10) NULL DEFAULT NULL,
    `otp_expires_at` DATETIME NULL DEFAULT NULL,
    `is_verified` TINYINT(1) NOT NULL DEFAULT 0,
    `is_deleted` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_users_email` (`email`),
    INDEX `idx_users_active_role` (`active_role`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. INDUSTRIES (Reference table)
CREATE TABLE `industries` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(120) NOT NULL UNIQUE,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. EMPLOYER PROFILES
CREATE TABLE `employer_profiles` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL UNIQUE,
    `company_name` VARCHAR(150) NOT NULL,
    `location_address` VARCHAR(255) NOT NULL,
    `latitude` DECIMAL(10, 7) NOT NULL,
    `longitude` DECIMAL(10, 7) NOT NULL,
    `industry_id` INT UNSIGNED NOT NULL,
    `position` VARCHAR(120) NOT NULL,
    `employment_type` ENUM('Full Time', 'Part Time', 'Internship') NOT NULL,
    `salary_range` VARCHAR(100) NOT NULL,
    `job_details` TEXT NOT NULL,
    `company_logo` VARCHAR(255) NULL DEFAULT NULL,
    `is_completed` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_emp_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_emp_industry` FOREIGN KEY (`industry_id`) REFERENCES `industries`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. JOB SEEKER PROFILES
CREATE TABLE `job_seeker_profiles` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL UNIQUE,
    `full_name` VARCHAR(150) NOT NULL,
    `age` TINYINT UNSIGNED NOT NULL,
    `location_address` VARCHAR(255) NOT NULL,
    `latitude` DECIMAL(10, 7) NOT NULL,
    `longitude` DECIMAL(10, 7) NOT NULL,
    `nationality` VARCHAR(100) NOT NULL,
    `qualification` VARCHAR(150) NOT NULL,
    `work_experience_years` TINYINT UNSIGNED NOT NULL DEFAULT 0,
    `expected_salary` VARCHAR(100) NOT NULL,
    `employment_type` ENUM('Full Time', 'Half Time', 'Casual') NOT NULL,
    `profile_picture` VARCHAR(255) NULL DEFAULT NULL,
    `cv_path` VARCHAR(255) NULL DEFAULT NULL,
    `cv_original_name` VARCHAR(255) NULL DEFAULT NULL,
    `cv_size_bytes` INT UNSIGNED NULL DEFAULT NULL,
    `is_completed` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_js_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. JOB SEEKER PREFERRED INDUSTRIES (Many-to-Many)
CREATE TABLE `job_seeker_industries` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `job_seeker_id` INT UNSIGNED NOT NULL,
    `industry_id` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_js_industry` (`job_seeker_id`, `industry_id`),
    CONSTRAINT `fk_jsi_seeker` FOREIGN KEY (`job_seeker_id`) REFERENCES `job_seeker_profiles`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_jsi_industry` FOREIGN KEY (`industry_id`) REFERENCES `industries`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. TICKETS / CERTIFICATES (Max 5 per Job Seeker enforced in PHP)
CREATE TABLE `tickets` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `job_seeker_id` INT UNSIGNED NOT NULL,
    `title` VARCHAR(150) NOT NULL,
    `attachment_path` VARCHAR(255) NULL DEFAULT NULL,
    `attachment_name` VARCHAR(255) NULL DEFAULT NULL,
    `attachment_size` INT UNSIGNED NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_ticket_seeker` FOREIGN KEY (`job_seeker_id`) REFERENCES `job_seeker_profiles`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. JOBS (Soft-deletable)
CREATE TABLE `jobs` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `employer_id` INT UNSIGNED NOT NULL,
    `title` VARCHAR(150) NOT NULL,
    `employment_type` VARCHAR(60) NOT NULL,
    `required_experience` VARCHAR(80) NOT NULL,
    `expected_salary` VARCHAR(100) NOT NULL,
    `location_address` VARCHAR(255) NOT NULL,
    `latitude` DECIMAL(10, 7) NOT NULL,
    `longitude` DECIMAL(10, 7) NOT NULL,
    `job_type` ENUM('Full Time', 'Part Time', 'Casual', 'Contract', 'Temporary', 'Internship', 'Volunteer', 'Other') NOT NULL DEFAULT 'Full Time',
    `workplace_type` ENUM('Remote', 'Hybrid', 'On-site') NOT NULL DEFAULT 'On-site',
    `description` TEXT NOT NULL,
    `is_deleted` TINYINT(1) NOT NULL DEFAULT 0,
    `deleted_at` DATETIME NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_jobs_employer_active` (`employer_id`, `is_deleted`),
    INDEX `idx_jobs_title` (`title`),
    CONSTRAINT `fk_jobs_employer` FOREIGN KEY (`employer_id`) REFERENCES `employer_profiles`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. REJECTED JOBS (Job Seeker left-swipes a Job)
CREATE TABLE `rejected_jobs` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `job_seeker_id` INT UNSIGNED NOT NULL,
    `job_id` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_rejected_job` (`job_seeker_id`, `job_id`),
    CONSTRAINT `fk_rj_seeker` FOREIGN KEY (`job_seeker_id`) REFERENCES `job_seeker_profiles`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_rj_job` FOREIGN KEY (`job_id`) REFERENCES `jobs`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. REJECTED CANDIDATES (Employer left-swipes a Candidate)
CREATE TABLE `rejected_candidates` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `employer_id` INT UNSIGNED NOT NULL,
    `job_seeker_id` INT UNSIGNED NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_rejected_candidate` (`employer_id`, `job_seeker_id`),
    CONSTRAINT `fk_rc_employer` FOREIGN KEY (`employer_id`) REFERENCES `employer_profiles`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_rc_seeker` FOREIGN KEY (`job_seeker_id`) REFERENCES `job_seeker_profiles`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. INTERESTS (Two-sided swipe / interest ledger)
CREATE TABLE `interests` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `job_id` INT UNSIGNED NOT NULL,
    `employer_id` INT UNSIGNED NOT NULL,
    `job_seeker_id` INT UNSIGNED NOT NULL,
    `initiated_by` ENUM('job_seeker', 'employer') NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_interest_side` (`job_id`, `job_seeker_id`, `initiated_by`),
    CONSTRAINT `fk_int_job` FOREIGN KEY (`job_id`) REFERENCES `jobs`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_int_emp` FOREIGN KEY (`employer_id`) REFERENCES `employer_profiles`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_int_js` FOREIGN KEY (`job_seeker_id`) REFERENCES `job_seeker_profiles`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. APPLICATIONS
CREATE TABLE `applications` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `job_id` INT UNSIGNED NOT NULL,
    `job_seeker_id` INT UNSIGNED NOT NULL,
    `status` ENUM('applied', 'matched', 'declined') NOT NULL DEFAULT 'applied',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_application` (`job_id`, `job_seeker_id`),
    CONSTRAINT `fk_app_job` FOREIGN KEY (`job_id`) REFERENCES `jobs`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_app_seeker` FOREIGN KEY (`job_seeker_id`) REFERENCES `job_seeker_profiles`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. INVITATIONS (Employer invites Candidate to a specific Job)
CREATE TABLE `invitations` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `employer_id` INT UNSIGNED NOT NULL,
    `job_seeker_id` INT UNSIGNED NOT NULL,
    `job_id` INT UNSIGNED NOT NULL,
    `status` ENUM('pending', 'accepted', 'declined') NOT NULL DEFAULT 'pending',
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_invitation` (`employer_id`, `job_seeker_id`, `job_id`),
    CONSTRAINT `fk_inv_emp` FOREIGN KEY (`employer_id`) REFERENCES `employer_profiles`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_inv_js` FOREIGN KEY (`job_seeker_id`) REFERENCES `job_seeker_profiles`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_inv_job` FOREIGN KEY (`job_id`) REFERENCES `jobs`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 13. MATCHES
CREATE TABLE `matches` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `employer_id` INT UNSIGNED NOT NULL,
    `job_seeker_id` INT UNSIGNED NOT NULL,
    `job_id` INT UNSIGNED NOT NULL,
    `match_source` ENUM('mutual_interest', 'invitation_accepted') NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_match` (`employer_id`, `job_seeker_id`, `job_id`),
    CONSTRAINT `fk_match_emp` FOREIGN KEY (`employer_id`) REFERENCES `employer_profiles`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_match_js` FOREIGN KEY (`job_seeker_id`) REFERENCES `job_seeker_profiles`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_match_job` FOREIGN KEY (`job_id`) REFERENCES `jobs`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 14. INTERVIEWS (1-to-1 with Match, unique Jitsi Meet URL)
CREATE TABLE `interviews` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `match_id` INT UNSIGNED NOT NULL UNIQUE,
    `employer_id` INT UNSIGNED NOT NULL,
    `job_seeker_id` INT UNSIGNED NOT NULL,
    `job_id` INT UNSIGNED NOT NULL,
    `meeting_url` VARCHAR(255) NOT NULL,
    `scheduled_at` DATETIME NULL DEFAULT NULL,
    `status` ENUM('scheduled', 'completed', 'cancelled') NOT NULL DEFAULT 'scheduled',
    `notes` TEXT NULL DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_iv_match` FOREIGN KEY (`match_id`) REFERENCES `matches`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_iv_emp` FOREIGN KEY (`employer_id`) REFERENCES `employer_profiles`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_iv_js` FOREIGN KEY (`job_seeker_id`) REFERENCES `job_seeker_profiles`(`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_iv_job` FOREIGN KEY (`job_id`) REFERENCES `jobs`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 15. NOTIFICATIONS
CREATE TABLE `notifications` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `target_role` ENUM('employer', 'job_seeker') NOT NULL,
    `type` VARCHAR(60) NOT NULL,
    `title` VARCHAR(160) NOT NULL,
    `message` TEXT NOT NULL,
    `related_id` INT UNSIGNED NULL DEFAULT NULL,
    `is_read` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_notif_user_role` (`user_id`, `target_role`, `is_read`),
    CONSTRAINT `fk_notif_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 16. NOTIFICATION SETTINGS
CREATE TABLE `notification_settings` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL UNIQUE,
    `master_enabled` TINYINT(1) NOT NULL DEFAULT 1,
    `relevant_jobs` TINYINT(1) NOT NULL DEFAULT 1,
    `new_match` TINYINT(1) NOT NULL DEFAULT 1,
    `new_invitation` TINYINT(1) NOT NULL DEFAULT 1,
    `new_applicant` TINYINT(1) NOT NULL DEFAULT 1,
    `interview_scheduled` TINYINT(1) NOT NULL DEFAULT 1,
    `meeting_reminders` TINYINT(1) NOT NULL DEFAULT 1,
    `pending_reminders` TINYINT(1) NOT NULL DEFAULT 1,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_ns_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 17. SUBSCRIPTIONS (14-day Free Trial + Monthly / Quarterly / Yearly)
CREATE TABLE `subscriptions` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `plan_type` ENUM('trial', 'monthly', 'quarterly', 'yearly') NOT NULL DEFAULT 'trial',
    `status` ENUM('active', 'expired', 'cancelled') NOT NULL DEFAULT 'active',
    `start_date` DATETIME NOT NULL,
    `end_date` DATETIME NOT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_sub_user_status` (`user_id`, `status`),
    CONSTRAINT `fk_sub_user` FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

-- ==========================================================
-- SEED REFERENCE DATA: INDUSTRIES
-- ==========================================================
INSERT INTO `industries` (`name`) VALUES
('Information Technology'),
('Healthcare & Medical'),
('Construction & Engineering'),
('Hospitality & Tourism'),
('Finance & Accounting'),
('Retail & E-Commerce'),
('Logistics & Supply Chain'),
('Education & Training'),
('Marketing & Media'),
('Manufacturing & Trades');

-- ==========================================================
-- SEED SAMPLE DATA (Password for all sample accounts: password)
-- ==========================================================
INSERT INTO `users` (`email`, `phone`, `password_hash`, `active_role`, `is_verified`) VALUES
('employer@hireswipe.test', '+91 9876543210', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'employer', 1),
('seeker@hireswipe.test', '+91 9876543211', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'job_seeker', 1),
('both@hireswipe.test', '+91 9876543212', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'employer', 1);

-- Default Notification Settings for seeded users
INSERT INTO `notification_settings` (`user_id`) VALUES (1), (2), (3);

-- 14-day Free Trial for seeded users
INSERT INTO `subscriptions` (`user_id`, `plan_type`, `status`, `start_date`, `end_date`) VALUES
(1, 'trial', 'active', NOW(), DATE_ADD(NOW(), INTERVAL 14 DAY)),
(2, 'trial', 'active', NOW(), DATE_ADD(NOW(), INTERVAL 14 DAY)),
(3, 'monthly', 'active', NOW(), DATE_ADD(NOW(), INTERVAL 30 DAY));

-- Sample Employer Profile
INSERT INTO `employer_profiles`
(`user_id`, `company_name`, `location_address`, `latitude`, `longitude`, `industry_id`, `position`, `employment_type`, `salary_range`, `job_details`, `is_completed`)
VALUES
(1, 'Apex Cloud Systems', 'SG Highway, Ahmedabad, Gujarat', 23.0225050, 72.5713621, 1, 'Hiring Manager', 'Full Time', '₹8,00,000 - ₹12,00,000 / year', 'We build enterprise SaaS platforms and recruit full-stack engineers.', 1),
(3, 'Horizon BuildTech', 'Navrangpura, Ahmedabad, Gujarat', 23.0365430, 72.5611390, 3, 'Operations Director', 'Full Time', '₹6,00,000 - ₹9,00,000 / year', 'Modern civil infrastructure and smart building automation firm.', 1);

-- Sample Job Seeker Profiles
INSERT INTO `job_seeker_profiles`
(`user_id`, `full_name`, `age`, `location_address`, `latitude`, `longitude`, `nationality`, `qualification`, `work_experience_years`, `expected_salary`, `employment_type`, `is_completed`)
VALUES
(2, 'Aarav Patel', 24, 'Satellite, Ahmedabad, Gujarat', 23.0303570, 72.5178450, 'Indian', 'MCA - Computer Applications', 2, '₹7,50,000 / year', 'Full Time', 1),
(3, 'Meera Shah', 27, 'Navrangpura, Ahmedabad, Gujarat', 23.0365430, 72.5611390, 'Indian', 'B.Tech Civil Engineering', 4, '₹9,00,000 / year', 'Full Time', 1);

INSERT INTO `job_seeker_industries` (`job_seeker_id`, `industry_id`) VALUES (1, 1), (1, 6), (2, 3);
INSERT INTO `tickets` (`job_seeker_id`, `title`) VALUES (1, 'AWS Certified Cloud Practitioner'), (2, 'PMP Project Management Certificate');

-- Sample Jobs
INSERT INTO `jobs`
(`employer_id`, `title`, `employment_type`, `required_experience`, `expected_salary`, `location_address`, `latitude`, `longitude`, `job_type`, `workplace_type`, `description`)
VALUES
(1, 'Full Stack PHP & MySQL Developer', 'Full Time', '1-3 Years', '₹7,00,000 - ₹10,00,000', 'SG Highway, Ahmedabad', 23.0225050, 72.5713621, 'Full Time', 'Hybrid', 'Build scalable SaaS recruitment modules using PHP 8, PDO, MySQL, and Bootstrap 5.'),
(1, 'Frontend UI/UX Developer', 'Full Time', '1-2 Years', '₹6,00,000 - ₹8,50,000', 'Remote (India)', 23.0225050, 72.5713621, 'Full Time', 'Remote', 'Design responsive, mobile-first web interfaces with clean CSS and JavaScript.'),
(2, 'Site Project Coordinator', 'Full Time', '2-4 Years', '₹5,50,000 - ₹7,50,000', 'Navrangpura, Ahmedabad', 23.0365430, 72.5611390, 'Full Time', 'On-site', 'Coordinate site engineering schedules, safety compliance, and contractor timelines.');