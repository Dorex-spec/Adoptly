-- ========================================================
-- Adoptly Animal Shelter System - Complete Database Schema
-- Optimized for XAMPP MySQL / MariaDB (phpMyAdmin) & Localhost
-- ========================================================

-- Create and select database in XAMPP
CREATE DATABASE IF NOT EXISTS `adoptly_db` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `adoptly_db`;

-- --------------------------------------------------------
-- Table structure for table `users`
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `email` VARCHAR(150) UNIQUE NOT NULL,
    `full_name` VARCHAR(150) NOT NULL,
    `password_hash` VARCHAR(255) DEFAULT '',
    `profile_json` LONGTEXT NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Table structure for table `adoption_applications`
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `adoption_applications` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_email` VARCHAR(150) NOT NULL,
    `reference_id` VARCHAR(50) UNIQUE NOT NULL,
    `applicant_name` VARCHAR(100) NOT NULL,
    `email` VARCHAR(150) NOT NULL,
    `phone` VARCHAR(50) DEFAULT '',
    `location` VARCHAR(100) DEFAULT '',
    `pet_name` VARCHAR(100) NOT NULL,
    `pet_type` VARCHAR(50) DEFAULT 'Cat',
    `pet_breed` VARCHAR(100) DEFAULT '',
    `pet_id` VARCHAR(50) DEFAULT '',
    `pet_photo` VARCHAR(255) DEFAULT '',
    `shelter_location` VARCHAR(100) DEFAULT 'Austin Animal Center',
    `tab_category` VARCHAR(50) DEFAULT 'review_applications',
    `stage` INT DEFAULT 1,
    `status` VARCHAR(50) DEFAULT 'pending_review',
    `status_label` VARCHAR(50) DEFAULT 'Under Review',
    `reviewer` VARCHAR(100) DEFAULT 'Unassigned',
    `sla_badge` VARCHAR(50) DEFAULT 'Just Now',
    `sla_type` VARCHAR(20) DEFAULT 'normal',
    `household_info` TEXT,
    `care_experience` TEXT,
    `income_range` VARCHAR(50) DEFAULT '',
    `documents_status` VARCHAR(100) DEFAULT 'Pending Initial Review',
    `interview_slot` VARCHAR(150) DEFAULT '',
    `notes` TEXT,
    `form_data` LONGTEXT NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_user_email` (`user_email`),
    INDEX `idx_tab_category` (`tab_category`),
    INDEX `idx_stage` (`stage`),
    INDEX `idx_pet_name` (`pet_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
