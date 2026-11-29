git add .-- ========================================================
-- Adoptly Animal Shelter System - Unified Database Schema
-- Local XAMPP MySQL / MariaDB (phpMyAdmin)
-- Matches all 12 live tables used by database/db.php
-- ========================================================

CREATE DATABASE IF NOT EXISTS `adoptly_db`
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
USE `adoptly_db`;

-- --------------------------------------------------------
-- 1. Table structure for `users`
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
-- 2. Table structure for `adoption_applications`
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
    `household_info` TEXT NULL,
    `care_experience` TEXT NULL,
    `income_range` VARCHAR(50) DEFAULT '',
    `documents_status` VARCHAR(100) DEFAULT 'Pending Initial Review',
    `interview_slot` VARCHAR(150) DEFAULT '',
    `notes` TEXT NULL,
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
-- 3. Table structure for `pet_listings`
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
    `color` VARCHAR(60) DEFAULT 'mixed',
    `size` VARCHAR(100) DEFAULT 'Medium (4 kg)',
    `good_with` TEXT NULL,
    `house_trained` VARCHAR(100) DEFAULT 'Yes (Litterbox certified)',
    `spayed` VARCHAR(100) DEFAULT 'Yes (Surgical record verified)',
    `microchipped` VARCHAR(100) DEFAULT 'Yes (RFID scan confirmed)',
    `microchip_id` VARCHAR(100) DEFAULT '#MC-985141002384192',
    `vaccinated` VARCHAR(100) DEFAULT 'Up to date (Fully Core)',
    `health_status` VARCHAR(150) DEFAULT 'Excellent - Cleared for immediate rehoming',
    `quarantine_bay` VARCHAR(100) DEFAULT '',
    `clinical_recheck` TINYINT(1) DEFAULT 0,
    `medical_certificates` LONGTEXT NULL,
    `tagline` TEXT NULL,
    `bio` TEXT NULL,
    `traits` TEXT NULL,
    `trust_badges` LONGTEXT NULL,
    `gallery_photos` LONGTEXT NULL,
    `intake_type` VARCHAR(100) DEFAULT 'Surrender / Stray Rescue',
    `medical_notes` TEXT NULL,
    `photo` VARCHAR(255) DEFAULT '',
    `status` VARCHAR(50) DEFAULT 'available',
    `finalized_at` DATETIME NULL DEFAULT NULL,
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_listing_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 4. Table structure for `meet_greet_evaluations`
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `meet_greet_evaluations` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `session_id` VARCHAR(50) UNIQUE NOT NULL,
    `adopter_name` VARCHAR(150) NOT NULL,
    `adopter_email` VARCHAR(150) DEFAULT '',
    `pet_name` VARCHAR(100) NOT NULL,
    `disposition` VARCHAR(255) DEFAULT 'Affectionate & Curious',
    `household_rating` VARCHAR(50) DEFAULT 'Excellent',
    `household_notes` TEXT NULL,
    `engagement_rating` VARCHAR(50) DEFAULT 'High Attention',
    `engagement_notes` TEXT NULL,
    `counselor_notes` TEXT NULL,
    `match_score` VARCHAR(50) DEFAULT '98% Fit',
    `pre_checks` VARCHAR(50) DEFAULT '3/3 Done',
    `decision` VARCHAR(50) DEFAULT 'pending',
    `finalized_at` DATETIME NULL DEFAULT NULL,
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_mg_session` (`session_id`),
    INDEX `idx_mg_pet` (`pet_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 5. Table structure for `staff_accounts`
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `staff_accounts` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `username` VARCHAR(100) UNIQUE NOT NULL,
    `full_name` VARCHAR(150) NOT NULL,
    `email` VARCHAR(150) UNIQUE NOT NULL,
    `phone` VARCHAR(50) DEFAULT '',
    `role_level` VARCHAR(80) DEFAULT 'Adoption Counselor',
    `shelter_hub` VARCHAR(120) DEFAULT 'Quezon City Shelter Hub',
    `status` VARCHAR(40) DEFAULT 'active',
    `password_hash` VARCHAR(255) NOT NULL DEFAULT '',
    `permissions_json` LONGTEXT NULL,
    `last_login` DATETIME NULL DEFAULT NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 6. Table structure for `staff_audit_logs`
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `staff_audit_logs` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `staff_id` INT DEFAULT 0,
    `staff_email` VARCHAR(150) DEFAULT '',
    `staff_name` VARCHAR(150) DEFAULT '',
    `action_type` VARCHAR(80) NOT NULL,
    `target_ref` VARCHAR(120) DEFAULT '',
    `summary` TEXT NOT NULL,
    `actor_name` VARCHAR(150) DEFAULT '',
    `actor_email` VARCHAR(150) DEFAULT '',
    `ip_address` VARCHAR(64) DEFAULT '',
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_staff_audit_email` (`staff_email`),
    INDEX `idx_staff_audit_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 7. Table structure for `newsletter_subscribers`
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `newsletter_subscribers` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `email` VARCHAR(150) UNIQUE NOT NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 8. Table structure for `privacy_inquiries`
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `privacy_inquiries` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(150) DEFAULT '',
    `email` VARCHAR(150) NOT NULL,
    `request_type` VARCHAR(80) DEFAULT 'General Privacy Inquiry',
    `message` TEXT NOT NULL,
    `status` VARCHAR(40) DEFAULT 'open',
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 9. Table structure for `alert_states`
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `alert_states` (
    `alert_id` VARCHAR(60) PRIMARY KEY,
    `state` VARCHAR(40) NOT NULL DEFAULT 'unread',
    `assigned_to` VARCHAR(120) DEFAULT '',
    `note` TEXT NULL,
    `snoozed_until` DATETIME NULL DEFAULT NULL,
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 10. Table structure for `password_reset_requests`
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `password_reset_requests` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `user_email` VARCHAR(150) NOT NULL,
    `user_name` VARCHAR(150) DEFAULT '',
    `reason` TEXT NULL,
    `status` VARCHAR(30) NOT NULL DEFAULT 'pending',
    `reset_code` VARCHAR(12) DEFAULT '',
    `issued_by` VARCHAR(150) DEFAULT '',
    `admin_note` TEXT NULL,
    `expires_at` DATETIME NULL DEFAULT NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX `idx_pwr_email` (`user_email`),
    INDEX `idx_pwr_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 11. Table structure for `donation_pledges`
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `donation_pledges` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `donor_name` VARCHAR(150) NOT NULL,
    `donor_email` VARCHAR(150) NOT NULL,
    `channel` VARCHAR(40) NOT NULL,
    `amount_php` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    `reference_no` VARCHAR(120) DEFAULT '',
    `message` TEXT NULL,
    `status` VARCHAR(40) DEFAULT 'recorded',
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX `idx_don_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------
-- 12. Table structure for `support_inquiries`
-- --------------------------------------------------------
CREATE TABLE IF NOT EXISTS `support_inquiries` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(150) DEFAULT '',
    `email` VARCHAR(150) NOT NULL,
    `topic` VARCHAR(100) DEFAULT 'General Adoption Question',
    `message` TEXT NOT NULL,
    `status` VARCHAR(40) DEFAULT 'open',
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
