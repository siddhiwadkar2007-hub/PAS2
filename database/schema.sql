-- Practical Assessment & Laboratory Performance Management System
-- SQL Schema Definition

CREATE DATABASE IF NOT EXISTS `practical_assessment_db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `practical_assessment_db`;

-- Drop tables if exists in reverse dependency order
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS `audit_logs`;
DROP TABLE IF EXISTS `assessments`;
DROP TABLE IF EXISTS `attendance`;
DROP TABLE IF EXISTS `practicals`;
DROP TABLE IF EXISTS `parents`;
DROP TABLE IF EXISTS `students`;
DROP TABLE IF EXISTS `staff_profiles`;
DROP TABLE IF EXISTS `subject_faculty`;
DROP TABLE IF EXISTS `batches`;
DROP TABLE IF EXISTS `subjects`;
DROP TABLE IF EXISTS `semesters`;
DROP TABLE IF EXISTS `academic_years`;
DROP TABLE IF EXISTS `departments`;
DROP TABLE IF EXISTS `users`;
DROP TABLE IF EXISTS `roles`;
SET FOREIGN_KEY_CHECKS = 1;

-- 1. Roles
CREATE TABLE `roles` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `role_key` VARCHAR(50) NOT NULL UNIQUE,
  `role_name` VARCHAR(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO `roles` (`id`, `role_key`, `role_name`) VALUES
(1, 'admin', 'Administrator'),
(2, 'hod', 'Head of Department (HOD)'),
(3, 'gfm', 'Guardian Faculty Member (GFM)'),
(4, 'faculty', 'Faculty Member'),
(5, 'student', 'Student'),
(6, 'parent', 'Parent'),
(7, 'class_teacher', 'Class Teacher');

-- 2. Users
CREATE TABLE `users` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `username` VARCHAR(100) NOT NULL UNIQUE,
  `password` VARCHAR(255) NOT NULL,
  `email` VARCHAR(150) NOT NULL UNIQUE,
  `role_key` VARCHAR(50) NOT NULL,
  `status` ENUM('active', 'inactive') DEFAULT 'active',
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`role_key`) REFERENCES `roles`(`role_key`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 3. Departments
CREATE TABLE `departments` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `dept_code` VARCHAR(20) NOT NULL UNIQUE,
  `dept_name` VARCHAR(150) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO `departments` (`id`, `dept_code`, `dept_name`) VALUES
(1, 'ECE', 'Department of Electronics & Computer Engineering');

-- 4. Academic Years
CREATE TABLE `academic_years` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `year_code` VARCHAR(20) NOT NULL UNIQUE,
  `is_current` TINYINT(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO `academic_years` (`id`, `year_code`, `is_current`) VALUES
(1, '2025-26', 1),
(2, '2026-27', 0),
(3, '2027-28', 0),
(4, '2028-29', 0);

-- 5. Semesters
CREATE TABLE `semesters` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `sem_number` INT NOT NULL,
  `academic_year_id` INT NOT NULL,
  `sem_label` VARCHAR(50) NOT NULL,
  FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO `semesters` (`id`, `sem_number`, `academic_year_id`, `sem_label`) VALUES
(1, 1, 1, 'Semester 1'),
(2, 2, 1, 'Semester 2'),
(3, 3, 2, 'Semester 3'),
(4, 4, 2, 'Semester 4'),
(5, 5, 3, 'Semester 5'),
(6, 6, 3, 'Semester 6'),
(7, 7, 4, 'Semester 7'),
(8, 8, 4, 'Semester 8');

-- 6. Subjects
CREATE TABLE `subjects` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `subject_code` VARCHAR(20) NOT NULL UNIQUE,
  `subject_name` VARCHAR(150) NOT NULL,
  `department_id` INT NOT NULL,
  `academic_year_id` INT NOT NULL,
  `semester_id` INT NOT NULL,
  FOREIGN KEY (`department_id`) REFERENCES `departments`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`semester_id`) REFERENCES `semesters`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 7. Batches
CREATE TABLE `batches` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `batch_name` VARCHAR(50) NOT NULL,
  `division` VARCHAR(10) NOT NULL DEFAULT 'C',
  `academic_year_id` INT NOT NULL,
  `semester_id` INT NOT NULL,
  `subject_id` INT NOT NULL,
  FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`semester_id`) REFERENCES `semesters`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`subject_id`) REFERENCES `subjects`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 8. Subject Faculty Allocation
CREATE TABLE `subject_faculty` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `subject_id` INT NOT NULL,
  `batch_id` INT NOT NULL,
  `faculty_user_id` INT NOT NULL,
  FOREIGN KEY (`subject_id`) REFERENCES `subjects`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`batch_id`) REFERENCES `batches`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`faculty_user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  UNIQUE KEY `unique_subject_batch` (`subject_id`, `batch_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 9. Staff Profiles (Faculty, GFM, HOD, Admin)
CREATE TABLE `staff_profiles` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL UNIQUE,
  `emp_id` VARCHAR(50) NOT NULL UNIQUE,
  `name` VARCHAR(150) NOT NULL,
  `department_id` INT NOT NULL,
  `phone` VARCHAR(20) DEFAULT NULL,
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`department_id`) REFERENCES `departments`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 10. Students
CREATE TABLE `students` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL UNIQUE,
  `prn` VARCHAR(50) NOT NULL UNIQUE,
  `roll_no` VARCHAR(20) NOT NULL,
  `name` VARCHAR(150) NOT NULL,
  `email` VARCHAR(150) NOT NULL,
  `phone` VARCHAR(20) DEFAULT NULL,
  `year_code` VARCHAR(20) NOT NULL DEFAULT 'FY',
  `class` VARCHAR(20) NOT NULL DEFAULT 'FY',
  `division` VARCHAR(10) NOT NULL DEFAULT 'C',
  `department_id` INT NOT NULL,
  `batch_id` INT DEFAULT NULL,
  `academic_year_id` INT NOT NULL,
  `semester_id` INT NOT NULL,
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`department_id`) REFERENCES `departments`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`batch_id`) REFERENCES `batches`(`id`) ON DELETE SET NULL,
  FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`semester_id`) REFERENCES `semesters`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 11. Parents
CREATE TABLE `parents` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT NOT NULL UNIQUE,
  `student_id` INT NOT NULL,
  `name` VARCHAR(150) NOT NULL,
  `relation` VARCHAR(50) DEFAULT 'Father',
  `email` VARCHAR(150) DEFAULT NULL,
  `phone` VARCHAR(20) DEFAULT NULL,
  FOREIGN KEY (`user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 12. Practicals
CREATE TABLE `practicals` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `experiment_no` INT NOT NULL,
  `experiment_title` VARCHAR(255) NOT NULL,
  `subject_id` INT NOT NULL,
  `batch_id` INT DEFAULT NULL,
  `faculty_id` INT NOT NULL,
  `practical_date` DATE NOT NULL,
  `total_marks` INT NOT NULL DEFAULT 25,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`subject_id`) REFERENCES `subjects`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`batch_id`) REFERENCES `batches`(`id`) ON DELETE SET NULL,
  FOREIGN KEY (`faculty_id`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  UNIQUE KEY `unique_exp_subject` (`experiment_no`, `subject_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 13. Attendance
CREATE TABLE `attendance` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `practical_id` INT NOT NULL,
  `student_id` INT NOT NULL,
  `status` ENUM('Present', 'Absent') NOT NULL DEFAULT 'Present',
  `attendance_date` DATE NOT NULL,
  `marked_by` INT NOT NULL,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (`practical_id`) REFERENCES `practicals`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`marked_by`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  UNIQUE KEY `unique_attendance` (`practical_id`, `student_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 14. Assessments
CREATE TABLE `assessments` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `practical_id` INT NOT NULL,
  `student_id` INT NOT NULL,
  `regularity_marks` INT NOT NULL DEFAULT 0,
  `conduction_marks` INT NOT NULL DEFAULT 0,
  `output_marks` INT NOT NULL DEFAULT 0,
  `viva_marks` INT NOT NULL DEFAULT 0,
  `total_marks` INT NOT NULL DEFAULT 0,
  `remarks` VARCHAR(255) DEFAULT NULL,
  `assessed_by` INT NOT NULL,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (`practical_id`) REFERENCES `practicals`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`student_id`) REFERENCES `students`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`assessed_by`) REFERENCES `users`(`id`) ON DELETE CASCADE,
  UNIQUE KEY `unique_assessment` (`practical_id`, `student_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 15. Audit Logs
CREATE TABLE `audit_logs` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `user_id` INT DEFAULT NULL,
  `username` VARCHAR(100) DEFAULT NULL,
  `action` VARCHAR(100) NOT NULL,
  `description` TEXT NOT NULL,
  `ip_address` VARCHAR(50) DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 16. System Settings
CREATE TABLE IF NOT EXISTS `system_settings` (
  `setting_key` VARCHAR(100) PRIMARY KEY,
  `setting_value` TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO `system_settings` (`setting_key`, `setting_value`) VALUES ('assessment_visibility', '0');

-- 16b. Assessment Permissions
CREATE TABLE IF NOT EXISTS `assessment_permissions` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `academic_year_id` INT NOT NULL,
  `class_code` VARCHAR(20) NOT NULL,
  `semester_id` INT NOT NULL,
  `status` TINYINT(1) NOT NULL DEFAULT 1,
  `granted_by` INT DEFAULT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `unique_permission` (`academic_year_id`, `class_code`, `semester_id`),
  FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`semester_id`) REFERENCES `semesters`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 17. Syllabus
CREATE TABLE IF NOT EXISTS `syllabus` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `subject_id` INT NOT NULL,
  `class_code` VARCHAR(20) NOT NULL DEFAULT 'FY',
  `title` VARCHAR(255) NOT NULL,
  `file_path` VARCHAR(255) NOT NULL,
  `uploaded_by` INT NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (`subject_id`) REFERENCES `subjects`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`uploaded_by`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 18. Password Resets
CREATE TABLE IF NOT EXISTS `password_resets` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `email` VARCHAR(150) NOT NULL,
  `token` VARCHAR(255) NOT NULL,
  `expires_at` DATETIME NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX `idx_pw_email` (`email`),
  INDEX `idx_pw_token` (`token`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 19. GFM Allocations
CREATE TABLE IF NOT EXISTS `gfm_allocations` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `academic_year_id` INT NOT NULL,
  `class_code` VARCHAR(20) NOT NULL,
  `batch_id` INT NOT NULL,
  `faculty_user_id` INT NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY `unique_gfm_alloc` (`academic_year_id`, `class_code`, `batch_id`),
  FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`batch_id`) REFERENCES `batches`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`faculty_user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- 20. Class Teacher Allocations
CREATE TABLE IF NOT EXISTS `class_teacher_allocations` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `academic_year_id` INT NOT NULL,
  `class_code` VARCHAR(20) NOT NULL,
  `semester_id` INT NOT NULL,
  `division` VARCHAR(10) NOT NULL DEFAULT 'C',
  `faculty_user_id` INT NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (`academic_year_id`) REFERENCES `academic_years`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`semester_id`) REFERENCES `semesters`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`faculty_user_id`) REFERENCES `users`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


