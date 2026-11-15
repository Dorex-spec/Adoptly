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
    `shelter_location` VARCHAR(100) DEFAULT 'Quezon City Shelter',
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
    `finalized_at` DATETIME NULL DEFAULT NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_user_email` (`user_email`),
    INDEX `idx_tab_category` (`tab_category`),
    INDEX `idx_stage` (`stage`),
    INDEX `idx_pet_name` (`pet_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Table structure for table `pet_listings`
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `pet_listings` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) UNIQUE NOT NULL,
    `type` VARCHAR(50) NOT NULL,
    `breed` VARCHAR(100) NOT NULL,
    `age` VARCHAR(100) NOT NULL,
    `age_details` VARCHAR(100) DEFAULT '',
    `gender` VARCHAR(50) NOT NULL,
    `fee` VARCHAR(50) DEFAULT '₱1,500.00',
    `location` VARCHAR(150) DEFAULT 'Quezon City, Metro Manila',
    `coat` VARCHAR(100) DEFAULT 'Short Coat',
    `size` VARCHAR(100) DEFAULT 'Medium (4 kg)',
    `house_trained` VARCHAR(100) DEFAULT 'Yes (Litterbox certified)',
    `spayed` VARCHAR(100) DEFAULT 'Yes (Surgical record verified)',
    `microchipped` VARCHAR(100) DEFAULT 'Yes (RFID scan confirmed)',
    `microchip_id` VARCHAR(100) DEFAULT '#MC-985141002384192',
    `vaccinated` VARCHAR(100) DEFAULT 'Up to date (Fully Core)',
    `health_status` VARCHAR(150) DEFAULT 'Excellent - Cleared for immediate rehoming',
    `tagline` TEXT,
    `bio` TEXT,
    `traits` TEXT,
    `trust_badges` LONGTEXT NULL,
    `gallery_photos` LONGTEXT NULL,
    `photo` VARCHAR(255) DEFAULT '',
    `status` VARCHAR(50) DEFAULT 'available',
    `finalized_at` DATETIME NULL DEFAULT NULL,
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_listing_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Table structure for table `meet_greet_evaluations`
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `meet_greet_evaluations` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `session_id` VARCHAR(50) UNIQUE NOT NULL,
    `adopter_name` VARCHAR(150) NOT NULL,
    `adopter_email` VARCHAR(150) DEFAULT '',
    `pet_name` VARCHAR(100) NOT NULL,
    `disposition` VARCHAR(255) DEFAULT 'Affectionate & Curious',
    `household_rating` VARCHAR(50) DEFAULT 'Excellent',
    `household_notes` TEXT,
    `engagement_rating` VARCHAR(50) DEFAULT 'High Attention',
    `engagement_notes` TEXT,
    `counselor_notes` TEXT,
    `match_score` VARCHAR(50) DEFAULT '98% Fit',
    `pre_checks` VARCHAR(50) DEFAULT '3/3 Done',
    `decision` VARCHAR(50) DEFAULT 'pending',
    `finalized_at` DATETIME NULL DEFAULT NULL,
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_mg_session` (`session_id`),
    INDEX `idx_mg_pet` (`pet_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Table structure for table `staff_accounts`
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `staff_accounts` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `staff_code` VARCHAR(32) UNIQUE NOT NULL,
    `username` VARCHAR(80) UNIQUE NOT NULL,
    `email` VARCHAR(150) UNIQUE NOT NULL,
    `full_name` VARCHAR(150) NOT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `role_title` VARCHAR(100) NOT NULL,
    `role_key` VARCHAR(50) NOT NULL,
    `department` VARCHAR(100) DEFAULT 'Shelter Operations',
    `status` VARCHAR(30) DEFAULT 'active',
    `phone` VARCHAR(50) DEFAULT '',
    `hub_location` VARCHAR(120) DEFAULT 'Quezon City Shelter Hub',
    `notes` TEXT,
    `last_active_at` DATETIME NULL DEFAULT NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Table structure for table `newsletter_subscribers`
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `newsletter_subscribers` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `email` VARCHAR(150) UNIQUE NOT NULL,
    `source` VARCHAR(80) DEFAULT 'website',
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Table structure for table `privacy_inquiries`
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `privacy_inquiries` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(150) DEFAULT '',
    `email` VARCHAR(150) NOT NULL,
    `subject` VARCHAR(150) DEFAULT 'Privacy Request',
    `message` TEXT NOT NULL,
    `status` VARCHAR(30) DEFAULT 'open',
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- Table structure for table `alert_states`
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `alert_states` (
    `alert_id` VARCHAR(64) PRIMARY KEY,
    `state` VARCHAR(30) DEFAULT 'unread',
    `assigned_to` VARCHAR(100) DEFAULT '',
    `snoozed_until` DATETIME NULL DEFAULT NULL,
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
