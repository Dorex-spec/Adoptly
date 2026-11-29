<?php
declare(strict_types=1);
date_default_timezone_set('Asia/Manila');

/**
 * Database connection and query helper for Adoptly Adoption Management System.
 * Connects natively to local XAMPP MySQL / MariaDB (adoptly_db).
 */

function db_get_connection(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    $dbDir = __DIR__;
    $configFile = $dbDir . '/config.php';
    $custom = file_exists($configFile) ? (require $configFile) : [];
    $mysqlDb = trim((string)($custom['db_name'] ?? 'adoptly_db'));
    if (!preg_match('/^[A-Za-z0-9_]+$/', $mysqlDb)) {
        $mysqlDb = 'adoptly_db';
    }

    $candidates = [];
    if (!empty($custom['host'])) {
        $candidates[] = [
            'host' => (string)$custom['host'],
            'port' => (int)($custom['port'] ?? 3306),
            'user' => (string)($custom['user'] ?? 'root'),
            'pass' => (string)($custom['pass'] ?? ''),
        ];
    }

    foreach (['127.0.0.1', 'localhost'] as $h) {
        foreach ([3306, 3307] as $p) {
            foreach (['', 'root'] as $pw) {
                $candidates[] = [
                    'host' => $h,
                    'port' => $p,
                    'user' => 'root',
                    'pass' => $pw,
                ];
            }
        }
    }

    // Deduplicate candidate tuples
    $seen = [];
    $uniqueCandidates = [];
    foreach ($candidates as $cand) {
        $sig = $cand['host'] . ':' . $cand['port'] . ':' . $cand['user'] . ':' . $cand['pass'];
        if (!isset($seen[$sig])) {
            $seen[$sig] = true;
            $uniqueCandidates[] = $cand;
        }
    }

    $lastError = null;
    foreach ($uniqueCandidates as $cand) {
        $fp = @fsockopen($cand['host'], $cand['port'], $errno, $errstr, 0.3);
        if (!$fp) {
            continue;
        }
        fclose($fp);

        try {
            // Try direct connection to adoptly_db first (fastest path on existing XAMPP DB)
            $dbDsn = "mysql:host={$cand['host']};port={$cand['port']};dbname={$mysqlDb};charset=utf8mb4";
            try {
                $pdo = new PDO($dbDsn, $cand['user'], $cand['pass'], [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_TIMEOUT => 2,
                ]);
            } catch (Throwable $connectErr) {
                // Database may not exist yet — create it, then connect
                $serverDsn = "mysql:host={$cand['host']};port={$cand['port']};charset=utf8mb4";
                $serverPdo = new PDO($serverDsn, $cand['user'], $cand['pass'], [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_TIMEOUT => 2,
                ]);
                $serverPdo->exec("CREATE DATABASE IF NOT EXISTS `{$mysqlDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                $pdo = new PDO($dbDsn, $cand['user'], $cand['pass'], [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_TIMEOUT => 2,
                ]);
            }

            // Align MySQL session timezone with PHP Asia/Manila (UTC+8)
            try {
                $pdo->exec("SET time_zone = '+08:00'");
            } catch (Throwable $_) {}

            db_initialize_tables($pdo, 'mysql');
            return $pdo;
        } catch (Throwable $e) {
            $lastError = $e;
            $pdo = null;
        }
    }

    throw new RuntimeException(
        'Could not connect to local XAMPP MySQL (adoptly_db). Please ensure MySQL is started in XAMPP Control Panel.'
        . ($lastError ? ' Details: ' . $lastError->getMessage() : '')
    );
}

function db_initialize_tables(PDO $pdo, string $driver = 'mysql'): void
{
    static $initialized = false;
    if ($initialized) {
        return;
    }
    $initialized = true;

    // Fast check: skip heavy DDL & migrations if all 12 tables & latest columns already exist
    try {
        $existingTables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN) ?: [];
        $requiredTables = [
            'users',
            'adoption_applications',
            'pet_listings',
            'meet_greet_evaluations',
            'staff_accounts',
            'staff_audit_logs',
            'newsletter_subscribers',
            'privacy_inquiries',
            'alert_states',
            'password_reset_requests',
            'donation_pledges',
            'support_inquiries',
        ];
        $allPresent = count(array_diff($requiredTables, $existingTables)) === 0;
        if ($allPresent) {
            // Ensure alert_states.snoozed_until exists (one-time lightweight check)
            $alertCols = $pdo->query("SHOW COLUMNS FROM `alert_states`")->fetchAll(PDO::FETCH_COLUMN) ?: [];
            if (!in_array('snoozed_until', $alertCols, true)) {
                try {
                    $pdo->exec("ALTER TABLE `alert_states` ADD COLUMN `snoozed_until` DATETIME NULL DEFAULT NULL AFTER `note`");
                } catch (Throwable $_) {}
            }
            $petCols = $pdo->query("SHOW COLUMNS FROM `pet_listings`")->fetchAll(PDO::FETCH_COLUMN) ?: [];
            $petColsLower = array_flip(array_map('strtolower', $petCols));
            $petUpgradeCols = [
                'intake_type' => "ALTER TABLE `pet_listings` ADD COLUMN `intake_type` VARCHAR(100) DEFAULT 'Surrender / Stray Rescue'",
                'medical_notes' => "ALTER TABLE `pet_listings` ADD COLUMN `medical_notes` TEXT NULL",
                'color' => "ALTER TABLE `pet_listings` ADD COLUMN `color` VARCHAR(60) DEFAULT 'mixed' AFTER `coat`",
                'good_with' => "ALTER TABLE `pet_listings` ADD COLUMN `good_with` TEXT NULL AFTER `size`",
                'quarantine_bay' => "ALTER TABLE `pet_listings` ADD COLUMN `quarantine_bay` VARCHAR(100) DEFAULT '' AFTER `health_status`",
                'clinical_recheck' => "ALTER TABLE `pet_listings` ADD COLUMN `clinical_recheck` TINYINT(1) DEFAULT 0 AFTER `quarantine_bay`",
                'medical_certificates' => "ALTER TABLE `pet_listings` ADD COLUMN `medical_certificates` LONGTEXT NULL AFTER `clinical_recheck`",
            ];
            foreach ($petUpgradeCols as $colName => $alterSql) {
                if (!isset($petColsLower[$colName])) {
                    try { $pdo->exec($alterSql); } catch (Throwable $_) {}
                }
            }
            db_ensure_default_pet_listings($pdo);
            db_ensure_default_staff_accounts($pdo);
            return;
        }
    } catch (Throwable $_) {}

    // Full MySQL table bootstrap for a fresh XAMPP database
    $pdo->exec("CREATE TABLE IF NOT EXISTS `users` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `email` VARCHAR(150) UNIQUE NOT NULL,
        `full_name` VARCHAR(150) NOT NULL,
        `password_hash` VARCHAR(255) DEFAULT '',
        `profile_json` LONGTEXT NULL,
        `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

    $pdo->exec("CREATE TABLE IF NOT EXISTS `adoption_applications` (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

    $pdo->exec("CREATE TABLE IF NOT EXISTS `pet_listings` (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

    $pdo->exec("CREATE TABLE IF NOT EXISTS `meet_greet_evaluations` (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

    $pdo->exec("CREATE TABLE IF NOT EXISTS `staff_accounts` (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

    $pdo->exec("CREATE TABLE IF NOT EXISTS `newsletter_subscribers` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `email` VARCHAR(150) UNIQUE NOT NULL,
        `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

    $pdo->exec("CREATE TABLE IF NOT EXISTS `privacy_inquiries` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `name` VARCHAR(150) DEFAULT '',
        `email` VARCHAR(150) NOT NULL,
        `request_type` VARCHAR(80) DEFAULT 'General Privacy Inquiry',
        `message` TEXT NOT NULL,
        `status` VARCHAR(40) DEFAULT 'open',
        `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

    $pdo->exec("CREATE TABLE IF NOT EXISTS `alert_states` (
        `alert_id` VARCHAR(60) PRIMARY KEY,
        `state` VARCHAR(40) NOT NULL DEFAULT 'unread',
        `assigned_to` VARCHAR(120) DEFAULT '',
        `note` TEXT NULL,
        `snoozed_until` DATETIME NULL DEFAULT NULL,
        `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

    $pdo->exec("CREATE TABLE IF NOT EXISTS `staff_audit_logs` (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

    $pdo->exec("CREATE TABLE IF NOT EXISTS `password_reset_requests` (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

    $pdo->exec("CREATE TABLE IF NOT EXISTS `donation_pledges` (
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
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

    $pdo->exec("CREATE TABLE IF NOT EXISTS `support_inquiries` (
        `id` INT AUTO_INCREMENT PRIMARY KEY,
        `name` VARCHAR(150) DEFAULT '',
        `email` VARCHAR(150) NOT NULL,
        `topic` VARCHAR(100) DEFAULT 'General Adoption Question',
        `message` TEXT NOT NULL,
        `status` VARCHAR(40) DEFAULT 'open',
        `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

    // Ensure newly added pet_listings columns exist on pre-existing local XAMPP databases
    try {
        $existingCols = [];
        $colStmt = $pdo->query("SHOW COLUMNS FROM `pet_listings`");
        if ($colStmt) {
            foreach ($colStmt->fetchAll(PDO::FETCH_ASSOC) as $colRow) {
                $existingCols[strtolower((string)($colRow['Field'] ?? ''))] = true;
            }
        }
        $petColsToAdd = [
            'color' => "ALTER TABLE `pet_listings` ADD COLUMN `color` VARCHAR(60) DEFAULT 'mixed' AFTER `coat`",
            'good_with' => "ALTER TABLE `pet_listings` ADD COLUMN `good_with` TEXT NULL AFTER `size`",
            'quarantine_bay' => "ALTER TABLE `pet_listings` ADD COLUMN `quarantine_bay` VARCHAR(100) DEFAULT '' AFTER `health_status`",
            'clinical_recheck' => "ALTER TABLE `pet_listings` ADD COLUMN `clinical_recheck` TINYINT(1) DEFAULT 0 AFTER `quarantine_bay`",
            'medical_certificates' => "ALTER TABLE `pet_listings` ADD COLUMN `medical_certificates` LONGTEXT NULL AFTER `clinical_recheck`",
        ];
        foreach ($petColsToAdd as $colName => $alterSql) {
            if (!isset($existingCols[$colName])) {
                $pdo->exec($alterSql);
            }
        }
    } catch (Throwable $_) {}

    db_ensure_default_pet_listings($pdo);
    db_ensure_default_staff_accounts($pdo);
    db_migrate_legacy_ph_data($pdo);
}

/**
 * Save or update a registered user account in the SQL database.
 */
function db_save_user(string $email, string $fullName, string $password = '', ?array $profileData = null): int
{
    $pdo = db_get_connection();
    $email = strtolower(trim($email));
    $fullName = trim($fullName);

    $stmt = $pdo->prepare("SELECT id, password_hash, profile_json FROM users WHERE email = :email LIMIT 1");
    $stmt->execute([':email' => $email]);
    $existing = $stmt->fetch();

    $hash = $password !== '' ? password_hash($password, PASSWORD_DEFAULT) : '';
    $profileJson = null;
    if ($profileData !== null) {
        $existingProf = [];
        if ($existing && !empty($existing['profile_json'])) {
            $dec = json_decode((string)$existing['profile_json'], true);
            if (is_array($dec)) {
                $existingProf = $dec;
            }
        }
        $mergedProf = array_merge($existingProf, $profileData);
        $profileJson = json_encode($mergedProf);
    }

    if ($existing) {
        $fields = ["full_name = :full_name"];
        $params = [':full_name' => $fullName, ':email' => $email];

        if ($hash !== '') {
            $fields[] = "password_hash = :hash";
            $params[':hash'] = $hash;
        }
        if ($profileJson !== null) {
            $fields[] = "profile_json = :profile_json";
            $params[':profile_json'] = $profileJson;
        }

        $updateSql = "UPDATE users SET " . implode(", ", $fields) . " WHERE email = :email";
        $pdo->prepare($updateSql)->execute($params);
        return (int)$existing['id'];
    }

    $insertStmt = $pdo->prepare("INSERT INTO users (email, full_name, password_hash, profile_json) VALUES (:email, :full_name, :hash, :profile_json)");
    $insertStmt->execute([
        ':email' => $email,
        ':full_name' => $fullName,
        ':hash' => $hash,
        ':profile_json' => $profileJson ?: '',
    ]);
    return (int)$pdo->lastInsertId();
}

/**
 * Fetch user by email.
 */
function db_get_user(string $email): ?array
{
    $pdo = db_get_connection();
    $stmt = $pdo->prepare("SELECT * FROM users WHERE email = :email LIMIT 1");
    $stmt->execute([':email' => strtolower(trim($email))]);
    $u = $stmt->fetch();
    return $u ?: null;
}

/**
 * Returns stage and tab count metrics for admin badges.
 */
function db_get_stage_counts(): array
{
    $pdo = db_get_connection();
    $sql = "SELECT tab_category, COUNT(*) as cnt FROM adoption_applications GROUP BY tab_category";
    $rows = $pdo->query($sql)->fetchAll();

    $counts = [
        'review_applications' => 0,
        'verify_documents' => 0,
        'schedule_interviews' => 0,
        'record_adoptions' => 0,
        'total' => 0,
    ];

    foreach ($rows as $row) {
        $cat = (string)$row['tab_category'];
        $c = (int)$row['cnt'];
        if (isset($counts[$cat])) {
            $counts[$cat] = $c;
        }
        $counts['total'] += $c;
    }

    return $counts;
}

/**
 * Returns applicant counts for a specific pet from the live adoption_applications database.
 */
function db_get_pet_applicant_stats(string $petName): array
{
    $pdo = db_get_connection();
    $name = trim($petName);

    // 1. Applicants actively in Review Applications tab (Stage 1 intake queue)
    $stmtReview = $pdo->prepare("SELECT COUNT(*) FROM adoption_applications WHERE LOWER(TRIM(pet_name)) = LOWER(:pet) AND tab_category = 'review_applications'");
    $stmtReview->execute([':pet' => $name]);
    $reviewCount = (int)$stmtReview->fetchColumn();

    // 2. Applicants anywhere in active pipeline (Review, Document Verification, Interview)
    $stmtPipeline = $pdo->prepare("SELECT COUNT(*) FROM adoption_applications WHERE LOWER(TRIM(pet_name)) = LOWER(:pet) AND tab_category IN ('review_applications', 'verify_documents', 'schedule_interviews')");
    $stmtPipeline->execute([':pet' => $name]);
    $pipelineCount = (int)$stmtPipeline->fetchColumn();

    // 3. Total applications ever submitted for this pet
    $stmtTotal = $pdo->prepare("SELECT COUNT(*) FROM adoption_applications WHERE LOWER(TRIM(pet_name)) = LOWER(:pet)");
    $stmtTotal->execute([':pet' => $name]);
    $totalCount = (int)$stmtTotal->fetchColumn();

    // 4. Pending unread applications
    $stmtUnread = $pdo->prepare("SELECT COUNT(*) FROM adoption_applications WHERE LOWER(TRIM(pet_name)) = LOWER(:pet) AND status = 'pending_review'");
    $stmtUnread->execute([':pet' => $name]);
    $unreadCount = (int)$stmtUnread->fetchColumn();

    // 5. Verified user applicants (those with registered user_email)
    $stmtVerified = $pdo->prepare("SELECT COUNT(*) FROM adoption_applications WHERE LOWER(TRIM(pet_name)) = LOWER(:pet) AND user_email != '' AND tab_category IN ('review_applications', 'verify_documents', 'schedule_interviews')");
    $stmtVerified->execute([':pet' => $name]);
    $verifiedCount = (int)$stmtVerified->fetchColumn();

    return [
        'review_count' => $reviewCount,
        'pipeline_count' => $pipelineCount,
        'total_count' => $totalCount,
        'unread_count' => $unreadCount,
        'verified_count' => $verifiedCount,
    ];
}

/**
 * Ensure default pet dossiers are seeded in pet_listings table (especially Bella matching admin specs).
 */
function db_ensure_default_pet_listings(PDO $pdo): void
{
    try {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM pet_listings WHERE LOWER(TRIM(name)) = 'bella'");
        $stmt->execute();
        if ((int)$stmt->fetchColumn() === 0) {
            $insertSql = "INSERT INTO pet_listings (
                name, type, breed, age, age_details, gender, fee, location, coat, size,
                house_trained, spayed, microchipped, microchip_id, vaccinated, health_status,
                tagline, bio, traits, photo, status
            ) VALUES (
                :name, :type, :breed, :age, :age_details, :gender, :fee, :location, :coat, :size,
                :house_trained, :spayed, :microchipped, :microchip_id, :vaccinated, :health_status,
                :tagline, :bio, :traits, :photo, :status
            )";
            $ins = $pdo->prepare($insertSql);
            $ins->execute([
                ':name' => 'Bella',
                ':type' => 'Cat',
                ':breed' => 'Puspin (Pusang Pinoy)',
                ':age' => 'Kitten (<1 yr)',
                ':age_details' => '6 months',
                ':gender' => 'Female',
                ':fee' => '₱1,500.00',
                ':location' => 'Quezon City, Metro Manila - Central Shelter Branch',
                ':coat' => 'Short Coat',
                ':size' => 'Medium (4 kg)',
                ':house_trained' => 'Yes (Litterbox certified)',
                ':spayed' => 'Yes (Surgical record verified)',
                ':microchipped' => 'Yes (RFID scan confirmed)',
                ':microchip_id' => '#MC-985141002384192',
                ':vaccinated' => 'Up to date (Fully Core)',
                ':health_status' => 'Excellent - Cleared for immediate rehoming',
                ':tagline' => 'Friendly, curious, and always ready for a cuddle. Bella is a gentle soul searching for a sunbeam to nap in.',
                ':bio' => "Bella is a ray of sunshine in cat form. She arrived at our rescue a few months ago after her previous owner had to move abroad, and she hasn't stopped stealing hearts since. She is a true social butterfly who loves to be in the same room as her humans, supervising daily chores or snoozing quietly on a sunny rug nearby.\n\nHer morning routine consists of gentle head-butts to remind you that it's breakfast time, followed by a vigorous session with her favorite feather wand. She is surprisingly athletic for her calm demeanor and loves to climb her cat tree to survey her kingdom.\n\nWhat makes Bella truly special is her intuitive nature. She seems to know when someone is having a rough day and will quietly sit beside them, offering her comforting presence without being demanding. She is house-trained, well-behaved, and ready to find her forever lap.",
                ':traits' => 'Playful, Affectionate, Curious, Gentle, Calm, Social',
                ':photo' => 'photos/images/Cats/Puspin/Bella/091ec49b-fc17-4f62-895e-5259b873fce0.jpg',
                ':status' => 'available',
            ]);
        }
    } catch (Throwable $e) {
        // Silently continue if table is mid-migration
    }
}

/**
 * Retrieve a pet listing dossier by name from the database.
 */
function db_get_pet_listing(string $name): ?array
{
    $pdo = db_get_connection();
    $stmt = $pdo->prepare("SELECT * FROM pet_listings WHERE LOWER(TRIM(name)) = LOWER(TRIM(:name)) LIMIT 1");
    $stmt->execute([':name' => $name]);
    $res = $stmt->fetch();
    return $res ?: null;
}

/**
 * Save or update a pet listing dossier in the database.
 */
function db_save_pet_listing(array $data): bool
{
    $pdo = db_get_connection();
    $name = trim((string)($data['name'] ?? ''));
    if ($name === '') {
        return false;
    }

    $existing = null;
    $originalId = (int)($data['id'] ?? $data['pet_id'] ?? 0);
    $originalName = trim((string)($data['original_name'] ?? ''));
    if ($originalId > 0) {
        $s = $pdo->prepare("SELECT * FROM pet_listings WHERE id = :id LIMIT 1");
        $s->execute([':id' => $originalId]);
        $existing = $s->fetch() ?: null;
    }
    if (!$existing && $originalName !== '' && strcasecmp($originalName, $name) !== 0) {
        $existing = db_get_pet_listing($originalName);
    }
    if (!$existing) {
        $existing = db_get_pet_listing($name);
    }

    $normalizeGoodWith = static function ($raw): string {
        if (is_array($raw)) {
            $items = $raw;
        } else {
            $items = preg_split('/[,|]/', (string)$raw) ?: [];
        }
        $clean = [];
        foreach ($items as $it) {
            $val = strtolower(trim((string)$it));
            if ($val !== '' && !in_array($val, $clean, true)) {
                $clean[] = $val;
            }
        }
        return implode(',', $clean);
    };

    if ($existing) {
        // Avoid unique constraint collision if renaming to another pet's existing name
        $newName = $name;
        if (strcasecmp((string)$existing['name'], $name) !== 0) {
            $clash = db_get_pet_listing($name);
            if ($clash && (int)$clash['id'] !== (int)$existing['id']) {
                $newName = (string)$existing['name'];
            }
        }
        $resolvedColor = array_key_exists('color', $data) && trim((string)$data['color']) !== ''
            ? strtolower(trim((string)$data['color']))
            : (string)($existing['color'] ?? 'mixed');
        $resolvedGoodWith = array_key_exists('good_with', $data)
            ? $normalizeGoodWith($data['good_with'])
            : (array_key_exists('goodWith', $data) ? $normalizeGoodWith($data['goodWith']) : (string)($existing['good_with'] ?? ''));
        $resolvedQuarantine = array_key_exists('quarantine_bay', $data)
            ? trim((string)$data['quarantine_bay'])
            : (string)($existing['quarantine_bay'] ?? '');
        $resolvedRecheck = array_key_exists('clinical_recheck', $data)
            ? (!empty($data['clinical_recheck']) ? 1 : 0)
            : (int)($existing['clinical_recheck'] ?? 0);
        $resolvedMedCerts = array_key_exists('medical_certificates', $data)
            ? (is_array($data['medical_certificates']) ? json_encode($data['medical_certificates'], JSON_UNESCAPED_SLASHES) : (string)$data['medical_certificates'])
            : (string)($existing['medical_certificates'] ?? '[]');

        $sql = "UPDATE pet_listings SET
            name = :name,
            type = :type,
            breed = :breed,
            age = :age,
            age_details = :age_details,
            gender = :gender,
            fee = :fee,
            location = :location,
            coat = :coat,
            color = :color,
            size = :size,
            good_with = :good_with,
            house_trained = :house_trained,
            spayed = :spayed,
            microchipped = :microchipped,
            microchip_id = :microchip_id,
            vaccinated = :vaccinated,
            health_status = :health_status,
            quarantine_bay = :quarantine_bay,
            clinical_recheck = :clinical_recheck,
            medical_certificates = :medical_certificates,
            tagline = :tagline,
            bio = :bio,
            traits = :traits,
            trust_badges = :trust_badges,
            gallery_photos = :gallery_photos,
            photo = :photo,
            status = :status,
            intake_type = :intake_type,
            medical_notes = :medical_notes,
            updated_at = CURRENT_TIMESTAMP
            WHERE id = :id";

        $stmt = $pdo->prepare($sql);
        return $stmt->execute([
            ':name' => $newName,
            ':type' => $data['type'] ?? $existing['type'],
            ':breed' => $data['breed'] ?? $existing['breed'],
            ':age' => $data['age'] ?? $existing['age'],
            ':age_details' => $data['age_details'] ?? ($existing['age_details'] ?? ''),
            ':gender' => $data['gender'] ?? $existing['gender'],
            ':fee' => $data['fee'] ?? $existing['fee'],
            ':location' => $data['location'] ?? $existing['location'],
            ':coat' => $data['coat'] ?? $existing['coat'],
            ':color' => $resolvedColor,
            ':size' => $data['size'] ?? $existing['size'],
            ':good_with' => $resolvedGoodWith,
            ':house_trained' => $data['house_trained'] ?? $existing['house_trained'],
            ':spayed' => $data['spayed'] ?? $existing['spayed'],
            ':microchipped' => $data['microchipped'] ?? $existing['microchipped'],
            ':microchip_id' => $data['microchip_id'] ?? $existing['microchip_id'],
            ':vaccinated' => $data['vaccinated'] ?? $existing['vaccinated'],
            ':health_status' => $data['health_status'] ?? $existing['health_status'],
            ':quarantine_bay' => $resolvedQuarantine,
            ':clinical_recheck' => $resolvedRecheck,
            ':medical_certificates' => $resolvedMedCerts,
            ':tagline' => $data['tagline'] ?? $existing['tagline'],
            ':bio' => $data['bio'] ?? $existing['bio'],
            ':traits' => $data['traits'] ?? $existing['traits'],
            ':trust_badges' => $data['trust_badges'] ?? ($existing['trust_badges'] ?? '{"vaccinated":1,"fiv_felv":1,"verified_shelter":1}'),
            ':gallery_photos' => isset($data['gallery_photos']) ? (is_array($data['gallery_photos']) ? json_encode($data['gallery_photos']) : $data['gallery_photos']) : ($existing['gallery_photos'] ?? '[]'),
            ':photo' => $data['photo'] ?? $existing['photo'],
            ':status' => $data['status'] ?? $existing['status'],
            ':intake_type' => $data['intake_type'] ?? ($existing['intake_type'] ?? 'Surrender / Stray Rescue'),
            ':medical_notes' => $data['medical_notes'] ?? ($existing['medical_notes'] ?? ''),
            ':id' => $existing['id'],
        ]);
    }

    $insertColor = trim((string)($data['color'] ?? 'mixed')) ?: 'mixed';
    $insertGoodWith = array_key_exists('good_with', $data)
        ? $normalizeGoodWith($data['good_with'])
        : (array_key_exists('goodWith', $data) ? $normalizeGoodWith($data['goodWith']) : 'cat,dog');
    $insertMedCerts = isset($data['medical_certificates'])
        ? (is_array($data['medical_certificates']) ? json_encode($data['medical_certificates'], JSON_UNESCAPED_SLASHES) : (string)$data['medical_certificates'])
        : '[]';

    $sql = "INSERT INTO pet_listings (
        name, type, breed, age, age_details, gender, fee, location, coat, color, size, good_with,
        house_trained, spayed, microchipped, microchip_id, vaccinated, health_status,
        quarantine_bay, clinical_recheck, medical_certificates,
        tagline, bio, traits, trust_badges, gallery_photos, photo, status, intake_type, medical_notes
    ) VALUES (
        :name, :type, :breed, :age, :age_details, :gender, :fee, :location, :coat, :color, :size, :good_with,
        :house_trained, :spayed, :microchipped, :microchip_id, :vaccinated, :health_status,
        :quarantine_bay, :clinical_recheck, :medical_certificates,
        :tagline, :bio, :traits, :trust_badges, :gallery_photos, :photo, :status, :intake_type, :medical_notes
    )";

    $stmt = $pdo->prepare($sql);
    return $stmt->execute([
        ':name' => $name,
        ':type' => $data['type'] ?? 'Cat',
        ':breed' => $data['breed'] ?? 'Domestic Short Hair Mix',
        ':age' => $data['age'] ?? 'Kitten (<1 yr)',
        ':age_details' => $data['age_details'] ?? '6 months',
        ':gender' => $data['gender'] ?? 'Female',
        ':fee' => $data['fee'] ?? '₱1,500.00',
        ':location' => $data['location'] ?? 'Quezon City, Metro Manila',
        ':coat' => $data['coat'] ?? 'Short Coat',
        ':color' => strtolower($insertColor),
        ':size' => $data['size'] ?? 'Medium (4 kg)',
        ':good_with' => $insertGoodWith,
        ':house_trained' => $data['house_trained'] ?? 'Yes (Litterbox certified)',
        ':spayed' => $data['spayed'] ?? 'Yes (Surgical record verified)',
        ':microchipped' => $data['microchipped'] ?? 'Yes (RFID scan confirmed)',
        ':microchip_id' => $data['microchip_id'] ?? '#MC-985141002384192',
        ':vaccinated' => $data['vaccinated'] ?? 'Up to date (Fully Core)',
        ':health_status' => $data['health_status'] ?? 'Excellent - Cleared for immediate rehoming',
        ':quarantine_bay' => trim((string)($data['quarantine_bay'] ?? '')),
        ':clinical_recheck' => !empty($data['clinical_recheck']) ? 1 : 0,
        ':medical_certificates' => $insertMedCerts,
        ':tagline' => $data['tagline'] ?? '',
        ':bio' => $data['bio'] ?? '',
        ':traits' => $data['traits'] ?? 'Playful, Affectionate, Curious, Gentle, Calm, Social',
        ':trust_badges' => $data['trust_badges'] ?? '{"vaccinated":1,"fiv_felv":1,"verified_shelter":1}',
        ':gallery_photos' => isset($data['gallery_photos']) ? (is_array($data['gallery_photos']) ? json_encode($data['gallery_photos']) : $data['gallery_photos']) : '[]',
        ':photo' => $data['photo'] ?? '',
        ':status' => $data['status'] ?? 'available',
        ':intake_type' => $data['intake_type'] ?? 'Surrender / Stray Rescue',
        ':medical_notes' => $data['medical_notes'] ?? '',
    ]);
}

/**
 * Retrieve all pet listing dossiers from the database.
 */
function db_get_all_pet_listings(): array
{
    try {
        $pdo = db_get_connection();
        $stmt = $pdo->query("SELECT * FROM pet_listings ORDER BY id DESC");
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * Update or set a pet's listing status in pet_listings table (available, pending, adopted).
 * If the pet does not yet have a row in pet_listings, it is seeded from catalog data.
 */
function db_update_pet_status(string $petName, string $status): bool
{
    $petName = trim($petName);
    if ($petName === '') {
        return false;
    }
    $status = strtolower(trim($status));
    if (!in_array($status, ['available', 'pending', 'adopted', 'draft', 'foster', 'archived'], true)) {
        $status = 'available';
    }

    try {
        $pdo = db_get_connection();
        $existing = db_get_pet_listing($petName);
        if ($existing) {
            $stmt = $pdo->prepare("UPDATE pet_listings SET status = :status, updated_at = CURRENT_TIMESTAMP WHERE id = :id");
            return $stmt->execute([':status' => $status, ':id' => $existing['id']]);
        }

        // Pet not in DB yet; find details from $morePets or defaults
        global $morePets;
        $petInfo = null;
        if (!empty($morePets) && is_array($morePets)) {
            foreach ($morePets as $p) {
                if (strcasecmp($p['name'] ?? '', $petName) === 0) {
                    $petInfo = $p;
                    break;
                }
            }
        }

        $type = $petInfo['type'] ?? 'Dog';
        $breed = $petInfo['breed'] ?? 'Mixed Breed';
        $age = $petInfo['age'] ?? 'Adult';
        $gender = $petInfo['gender'] ?? 'Female';
        $location = $petInfo['location'] ?? 'Quezon City, Metro Manila';
        $fee = $petInfo['fee'] ?? '₱0.00';
        $photo = $petInfo['img'] ?? '';

        $insertData = [
            'name' => $petName,
            'type' => $type,
            'breed' => $breed,
            'age' => $age,
            'age_details' => '',
            'gender' => $gender,
            'fee' => $fee,
            'location' => $location,
            'coat' => 'Short Coat',
            'color' => $petInfo['color'] ?? 'mixed',
            'size' => $petInfo['size'] ?? 'Medium',
            'good_with' => $petInfo['goodWith'] ?? ['cat', 'dog'],
            'house_trained' => 'Yes',
            'spayed' => 'Yes',
            'microchipped' => 'Yes (RFID scan confirmed)',
            'microchip_id' => '#MC-' . strtoupper(substr(md5($petName), 0, 10)),
            'vaccinated' => 'Up to date (Fully Core)',
            'health_status' => 'Excellent - Cleared for immediate rehoming',
            'tagline' => $petName . ' is ready for their forever family!',
            'bio' => $petName . ' is a wonderful companion pet.',
            'traits' => 'Friendly, Playful, Affectionate',
            'trust_badges' => '{"vaccinated":1,"fiv_felv":1,"verified_shelter":1}',
            'gallery_photos' => '[]',
            'photo' => $photo,
            'status' => $status
        ];

        return db_save_pet_listing($insertData);
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * Seed default Meet & Greet evaluation rubrics for active pipeline sessions.
 */
function db_ensure_default_meet_greet_evaluations(PDO $pdo): void
{
    // Evaluations are created dynamically for verified adopter applications.
    return;
}

/**
 * Get a Meet & Greet evaluation rubric by session_id, pet_name, or adopter_name.
 */
function db_get_meet_greet_evaluation(string $idOrPet): ?array
{
    $pdo = db_get_connection();
    $stmt = $pdo->prepare("SELECT * FROM meet_greet_evaluations WHERE session_id = :id OR LOWER(pet_name) = LOWER(:pet) OR LOWER(adopter_name) = LOWER(:adopter) LIMIT 1");
    $stmt->execute([':id' => $idOrPet, ':pet' => $idOrPet, ':adopter' => $idOrPet]);
    $res = $stmt->fetch();
    return $res ?: null;
}

/**
 * Get all Meet & Greet evaluation rubrics indexed by session_id.
 */
function db_get_all_meet_greet_evaluations(): array
{
    $pdo = db_get_connection();
    $stmt = $pdo->query("SELECT * FROM meet_greet_evaluations ORDER BY id ASC");
    $rows = $stmt->fetchAll();
    $indexed = [];
    foreach ($rows as $r) {
        $indexed[$r['session_id']] = $r;
    }
    return $indexed;
}

/**
 * Save or update a Meet & Greet evaluation rubric.
 */
function db_save_meet_greet_evaluation(array $data): bool
{
    $pdo = db_get_connection();
    $sessionId = trim((string)($data['session_id'] ?? ''));
    if ($sessionId === '') {
        try {
            $sessionId = 'MG-' . strtoupper(bin2hex(random_bytes(3)));
        } catch (Throwable $_) {
            $sessionId = 'MG-' . strtoupper(substr(md5(uniqid('', true)), 0, 6));
        }
    }

    $stmtFind = $pdo->prepare("SELECT * FROM meet_greet_evaluations WHERE session_id = :sid LIMIT 1");
    $stmtFind->execute([':sid' => $sessionId]);
    $existing = $stmtFind->fetch(PDO::FETCH_ASSOC) ?: null;

    if ($existing) {
        $sql = "UPDATE meet_greet_evaluations SET
            adopter_name = :adopter_name,
            adopter_email = :adopter_email,
            pet_name = :pet_name,
            disposition = :disposition,
            household_rating = :household_rating,
            household_notes = :household_notes,
            engagement_rating = :engagement_rating,
            engagement_notes = :engagement_notes,
            counselor_notes = :counselor_notes,
            match_score = :match_score,
            pre_checks = :pre_checks,
            decision = :decision,
            updated_at = CURRENT_TIMESTAMP
            WHERE id = :id";
        $stmt = $pdo->prepare($sql);
        return $stmt->execute([
            ':id' => (int)$existing['id'],
            ':adopter_name' => $data['adopter_name'] ?? $existing['adopter_name'],
            ':adopter_email' => $data['adopter_email'] ?? $existing['adopter_email'],
            ':pet_name' => $data['pet_name'] ?? $existing['pet_name'],
            ':disposition' => $data['disposition'] ?? $existing['disposition'],
            ':household_rating' => $data['household_rating'] ?? $existing['household_rating'],
            ':household_notes' => $data['household_notes'] ?? $existing['household_notes'],
            ':engagement_rating' => $data['engagement_rating'] ?? $existing['engagement_rating'],
            ':engagement_notes' => $data['engagement_notes'] ?? $existing['engagement_notes'],
            ':counselor_notes' => $data['counselor_notes'] ?? $existing['counselor_notes'],
            ':match_score' => $data['match_score'] ?? $existing['match_score'],
            ':pre_checks' => $data['pre_checks'] ?? $existing['pre_checks'],
            ':decision' => $data['decision'] ?? $existing['decision'],
        ]);
    }

    $sql = "INSERT INTO meet_greet_evaluations (
        session_id, adopter_name, adopter_email, pet_name, disposition,
        household_rating, household_notes, engagement_rating, engagement_notes,
        counselor_notes, match_score, pre_checks, decision
    ) VALUES (
        :session_id, :adopter_name, :adopter_email, :pet_name, :disposition,
        :household_rating, :household_notes, :engagement_rating, :engagement_notes,
        :counselor_notes, :match_score, :pre_checks, :decision
    )";
    $stmt = $pdo->prepare($sql);
    return $stmt->execute([
        ':session_id' => $sessionId,
        ':adopter_name' => $data['adopter_name'] ?? 'Adopter',
        ':adopter_email' => $data['adopter_email'] ?? '',
        ':pet_name' => $data['pet_name'] ?? 'Bella',
        ':disposition' => $data['disposition'] ?? 'Affectionate & Curious',
        ':household_rating' => $data['household_rating'] ?? 'Excellent',
        ':household_notes' => $data['household_notes'] ?? '',
        ':engagement_rating' => $data['engagement_rating'] ?? 'High Attention',
        ':engagement_notes' => $data['engagement_notes'] ?? '',
        ':counselor_notes' => $data['counselor_notes'] ?? '',
        ':match_score' => $data['match_score'] ?? '98% Fit',
        ':pre_checks' => $data['pre_checks'] ?? '3/3 Done',
        ':decision' => $data['decision'] ?? 'pending',
    ]);
}

/**
 * Fetch applications filtered by tab category, search keyword, or species.
 */
function db_get_applications(?string $tabCategory = null, ?string $search = null, ?string $species = null): array
{
    $pdo = db_get_connection();
    $conditions = [];
    $params = [];

    if ($tabCategory !== null && $tabCategory !== '' && $tabCategory !== 'all') {
        $conditions[] = "a.tab_category = :tab_category";
        $params[':tab_category'] = $tabCategory;
    }

    if ($search !== null && trim($search) !== '') {
        $conditions[] = "(a.applicant_name LIKE :search OR a.pet_name LIKE :search OR a.email LIKE :search OR a.reference_id LIKE :search)";
        $params[':search'] = '%' . trim($search) . '%';
    }

    if ($species !== null && trim($species) !== '' && strtolower($species) !== 'all') {
        $spLow = strtolower(trim($species));
        if (in_array($spLow, ['small pet', 'small pets', 'small', 'other'], true)) {
            $conditions[] = "LOWER(COALESCE(a.pet_type, '')) NOT IN ('dog', 'dogs', 'canine', 'cat', 'cats', 'feline')";
        } elseif (in_array($spLow, ['dog', 'dogs', 'canine'], true)) {
            $conditions[] = "LOWER(COALESCE(a.pet_type, '')) IN ('dog', 'dogs', 'canine')";
        } elseif (in_array($spLow, ['cat', 'cats', 'feline'], true)) {
            $conditions[] = "LOWER(COALESCE(a.pet_type, '')) IN ('cat', 'cats', 'feline')";
        } else {
            $conditions[] = "LOWER(a.pet_type) = :species";
            $params[':species'] = $spLow;
        }
    }

    $whereClause = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';
    
    // Sort order: In record_adoptions and all, the newest adoption finalization is at the top/first
    if ($tabCategory === 'record_adoptions') {
        $orderClause = "ORDER BY COALESCE(a.finalized_at, a.updated_at, a.created_at) DESC, a.id DESC";
    } elseif ($tabCategory === 'all') {
        $orderClause = "ORDER BY CASE WHEN a.tab_category = 'record_adoptions' THEN 0 ELSE 1 END, COALESCE(a.finalized_at, a.updated_at, a.created_at) DESC, a.id DESC";
    } else {
        $orderClause = "ORDER BY a.id DESC";
    }

    $sql = "SELECT a.* FROM adoption_applications a {$whereClause} {$orderClause}";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    return $stmt->fetchAll();
}

/**
 * Get single application by ID or reference ID.
 */
function db_get_application(int|string $idOrRef): ?array
{
    $pdo = db_get_connection();
    if (is_numeric($idOrRef)) {
        $stmt = $pdo->prepare("SELECT * FROM adoption_applications WHERE id = :val LIMIT 1");
    } else {
        $stmt = $pdo->prepare("SELECT * FROM adoption_applications WHERE reference_id = :val LIMIT 1");
    }
    $stmt->execute([':val' => $idOrRef]);
    $app = $stmt->fetch();
    return $app ?: null;
}

/**
 * Fetch active (non-withdrawn) application for a specific user email.
 */
function db_get_user_application(string $userEmail): ?array
{
    $email = strtolower(trim($userEmail));
    if ($email === '') {
        return null;
    }
    $pdo = db_get_connection();
    $stmt = $pdo->prepare("SELECT * FROM adoption_applications WHERE (LOWER(TRIM(user_email)) = :email OR (TRIM(COALESCE(user_email, '')) = '' AND LOWER(TRIM(email)) = :email)) AND LOWER(COALESCE(status, '')) != 'withdrawn' ORDER BY id DESC LIMIT 1");
    $stmt->execute([':email' => $email]);
    $app = $stmt->fetch();
    return $app ?: null;
}

/**
 * Fetch all applications belonging to a specific user email (newest first).
 */
function db_get_user_applications(string $userEmail, bool $includeWithdrawn = false): array
{
    $email = strtolower(trim($userEmail));
    if ($email === '') {
        return [];
    }
    $pdo = db_get_connection();
    $sql = "SELECT * FROM adoption_applications WHERE (LOWER(TRIM(user_email)) = :email OR (TRIM(COALESCE(user_email, '')) = '' AND LOWER(TRIM(email)) = :email))";
    if (!$includeWithdrawn) {
        $sql .= " AND LOWER(COALESCE(status, '')) != 'withdrawn'";
    }
    $sql .= " ORDER BY id DESC";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':email' => $email]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

/**
 * Save or update an applicant's application.
 */
function db_save_or_update_application(array $data): int
{
    $pdo = db_get_connection();
    $userEmail = strtolower(trim((string)($data['user_email'] ?? ($data['email'] ?? ''))));
    try {
        $defaultRef = '#APP-' . strtoupper(bin2hex(random_bytes(4)));
    } catch (Throwable $_) {
        $defaultRef = '#APP-' . strtoupper(substr(md5($userEmail . uniqid('', true)), 0, 8));
    }
    $refId = trim((string)($data['reference_id'] ?? '')) ?: $defaultRef;

    // Check if existing application by reference_id belongs to this user
    $existing = db_get_application($refId);
    if ($existing && $userEmail !== '') {
        $existingOwner = strtolower(trim((string)($existing['user_email'] ?? ($existing['email'] ?? ''))));
        if ($existingOwner !== '' && $existingOwner !== $userEmail) {
            // Avoid reference_id collision overwriting another user's application
            $existing = null;
            $refId = $defaultRef;
        }
    }
    if (!$existing && $userEmail !== '') {
        $latestByUser = db_get_user_application($userEmail);
        $latestStatus = strtolower(trim((string)($latestByUser['status'] ?? '')));
        if ($latestByUser && !in_array($latestStatus, ['approved', 'finalized', 'adopted', 'rejected', 'withdrawn'], true)) {
            $existing = $latestByUser;
            $refId = $existing['reference_id'];
        }
    }

    $formData = $data['form_data'] ?? ($existing['form_data'] ?? null);
    if (is_array($formData)) {
        $formData = json_encode($formData);
    }

    if ($existing) {
        $finalizedAtVal = (($data['tab_category'] ?? $existing['tab_category']) === 'record_adoptions')
            ? ($data['finalized_at'] ?? $existing['finalized_at'] ?? null)
            : null;

        $sql = "UPDATE adoption_applications SET
            user_email = :user_email,
            applicant_name = :applicant_name,
            email = :email,
            phone = :phone,
            location = :location,
            pet_name = :pet_name,
            pet_type = :pet_type,
            pet_breed = :pet_breed,
            pet_photo = :pet_photo,
            shelter_location = :shelter_location,
            tab_category = :tab_category,
            stage = :stage,
            status = :status,
            status_label = :status_label,
            reviewer = :reviewer,
            household_info = :household_info,
            care_experience = :care_experience,
            income_range = :income_range,
            documents_status = :documents_status,
            interview_slot = :interview_slot,
            notes = :notes,
            form_data = :form_data,
            finalized_at = :finalized_at,
            updated_at = CURRENT_TIMESTAMP
            WHERE reference_id = :reference_id";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([
            ':reference_id' => $refId,
            ':user_email' => $userEmail ?: $existing['user_email'],
            ':applicant_name' => $data['applicant_name'] ?? $existing['applicant_name'],
            ':email' => $data['email'] ?? $existing['email'],
            ':phone' => $data['phone'] ?? $existing['phone'],
            ':location' => $data['location'] ?? $existing['location'],
            ':pet_name' => $data['pet_name'] ?? $existing['pet_name'],
            ':pet_type' => $data['pet_type'] ?? $existing['pet_type'],
            ':pet_breed' => $data['pet_breed'] ?? $existing['pet_breed'],
            ':pet_photo' => $data['pet_photo'] ?? $existing['pet_photo'],
            ':shelter_location' => $data['shelter_location'] ?? ($existing['shelter_location'] ?? 'Quezon City Shelter'),
            ':tab_category' => $data['tab_category'] ?? $existing['tab_category'],
            ':stage' => (int)($data['stage'] ?? $existing['stage']),
            ':status' => $data['status'] ?? $existing['status'],
            ':status_label' => $data['status_label'] ?? $existing['status_label'],
            ':reviewer' => $data['reviewer'] ?? $existing['reviewer'],
            ':household_info' => $data['household_info'] ?? ($existing['household_info'] ?? ''),
            ':care_experience' => $data['care_experience'] ?? ($existing['care_experience'] ?? ''),
            ':income_range' => $data['income_range'] ?? ($existing['income_range'] ?? ''),
            ':documents_status' => $data['documents_status'] ?? $existing['documents_status'],
            ':interview_slot' => $data['interview_slot'] ?? $existing['interview_slot'],
            ':notes' => $data['notes'] ?? $existing['notes'],
            ':form_data' => $formData,
            ':finalized_at' => $finalizedAtVal,
        ]);
        return (int)$existing['id'];
    }

    $sql = "INSERT INTO adoption_applications (
        user_email, reference_id, applicant_name, email, phone, location,
        pet_name, pet_type, pet_breed, pet_id, pet_photo, shelter_location,
        tab_category, stage, status, status_label, reviewer,
        sla_badge, sla_type, household_info, care_experience, income_range,
        documents_status, interview_slot, notes, form_data
    ) VALUES (
        :user_email, :reference_id, :applicant_name, :email, :phone, :location,
        :pet_name, :pet_type, :pet_breed, :pet_id, :pet_photo, :shelter_location,
        :tab_category, :stage, :status, :status_label, :reviewer,
        :sla_badge, :sla_type, :household_info, :care_experience, :income_range,
        :documents_status, :interview_slot, :notes, :form_data
    )";

    $stmt = $pdo->prepare($sql);
    $stmt->execute([
        ':user_email' => $userEmail,
        ':reference_id' => $refId,
        ':applicant_name' => $data['applicant_name'] ?? 'Applicant',
        ':email' => $data['email'] ?? $userEmail,
        ':phone' => $data['phone'] ?? '',
        ':location' => $data['location'] ?? 'Quezon City, Metro Manila',
        ':pet_name' => $data['pet_name'] ?? 'Pet',
        ':pet_type' => $data['pet_type'] ?? 'Cat',
        ':pet_breed' => $data['pet_breed'] ?? '',
        ':pet_id' => $data['pet_id'] ?? ('#' . strtoupper(substr($data['pet_type'] ?? 'PET', 0, 3)) . '-' . rand(1000, 9999)),
        ':pet_photo' => $data['pet_photo'] ?? 'photos/images/Cats/Puspin/Bella/091ec49b-fc17-4f62-895e-5259b873fce0.jpg',
        ':shelter_location' => $data['shelter_location'] ?? 'Quezon City Shelter',
        ':tab_category' => $data['tab_category'] ?? 'review_applications',
        ':stage' => (int)($data['stage'] ?? 1),
        ':status' => $data['status'] ?? 'pending_review',
        ':status_label' => $data['status_label'] ?? 'Under Review',
        ':reviewer' => $data['reviewer'] ?? 'Unassigned',
        ':sla_badge' => $data['sla_badge'] ?? 'Just Now',
        ':sla_type' => $data['sla_type'] ?? 'normal',
        ':household_info' => $data['household_info'] ?? '',
        ':care_experience' => $data['care_experience'] ?? '',
        ':income_range' => $data['income_range'] ?? '',
        ':documents_status' => $data['documents_status'] ?? 'Pending Initial Review',
        ':interview_slot' => $data['interview_slot'] ?? '',
        ':notes' => $data['notes'] ?? '',
        ':form_data' => $formData,
    ]);

    return (int)$pdo->lastInsertId();
}

/**
 * Checks whether another application for the same pet is already approved/finalized/adopted.
 */
function db_pet_has_other_approved_application(string $petName, int $excludeAppId = 0): ?array
{
    $pet = trim($petName);
    if ($pet === '') {
        return null;
    }
    $pdo = db_get_connection();
    $stmt = $pdo->prepare("SELECT * FROM adoption_applications WHERE LOWER(TRIM(pet_name)) = LOWER(:pet) AND id != :ex AND LOWER(COALESCE(status, '')) IN ('approved', 'finalized', 'adopted', 'completed') ORDER BY id DESC LIMIT 1");
    $stmt->execute([':pet' => $pet, ':ex' => $excludeAppId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

/**
 * Syncs pet_listings.status automatically based on application pipeline state.
 */
function db_sync_pet_status_for_application(string $petName, string $newAppStatus, int $currentAppId = 0): void
{
    $pet = trim($petName);
    if ($pet === '') {
        return;
    }
    $st = strtolower(trim($newAppStatus));
    try {
        if (in_array($st, ['finalized', 'adopted', 'completed'], true)) {
            db_update_pet_status($pet, 'adopted');
            return;
        }
        if (in_array($st, ['approved', 'contract_pending'], true)) {
            $listing = db_get_pet_listing($pet);
            if (!$listing || strtolower((string)($listing['status'] ?? '')) !== 'adopted') {
                db_update_pet_status($pet, 'pending');
            }
            return;
        }
        if (in_array($st, ['rejected', 'withdrawn', 'paused_account'], true)) {
            $pdo = db_get_connection();
            $chkAdopted = $pdo->prepare("SELECT COUNT(*) FROM adoption_applications WHERE LOWER(TRIM(pet_name)) = LOWER(:pet) AND id != :id AND LOWER(COALESCE(status, '')) IN ('finalized', 'adopted', 'completed')");
            $chkAdopted->execute([':pet' => $pet, ':id' => $currentAppId]);
            if ((int)$chkAdopted->fetchColumn() > 0) {
                return;
            }
            $chkPending = $pdo->prepare("SELECT COUNT(*) FROM adoption_applications WHERE LOWER(TRIM(pet_name)) = LOWER(:pet) AND id != :id AND LOWER(COALESCE(status, '')) IN ('approved', 'contract_pending')");
            $chkPending->execute([':pet' => $pet, ':id' => $currentAppId]);
            db_update_pet_status($pet, (int)$chkPending->fetchColumn() > 0 ? 'pending' : 'available');
        }
    } catch (Throwable $_) {}
}

/**
 * Auto-pauses all active (non-finalized, non-rejected, non-withdrawn) applications
 * for a suspended/banned adopter account and releases any pending pet locks.
 */
function db_pause_user_active_applications(string $email, string $reason = 'Account suspended by administrator'): int
{
    $email = strtolower(trim($email));
    if ($email === '') {
        return 0;
    }
    $pausedCount = 0;
    try {
        $pdo = db_get_connection();
        $stmt = $pdo->prepare("SELECT * FROM adoption_applications WHERE LOWER(TRIM(user_email)) = :e OR LOWER(TRIM(email)) = :e2");
        $stmt->execute([':e' => $email, ':e2' => $email]);
        $apps = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $upd = $pdo->prepare("UPDATE adoption_applications SET status = 'paused_account', status_label = 'Paused — Account Suspended', notes = :notes, form_data = :fd, updated_at = CURRENT_TIMESTAMP WHERE id = :id");

        foreach ($apps as $app) {
            $curStatus = strtolower(trim((string)($app['status'] ?? 'pending_review')));
            if (in_array($curStatus, ['finalized', 'adopted', 'completed', 'rejected', 'withdrawn', 'paused_account'], true)) {
                continue;
            }
            $fd = [];
            if (!empty($app['form_data'])) {
                $dec = json_decode((string)$app['form_data'], true);
                if (is_array($dec)) {
                    $fd = $dec;
                }
            }
            $fd['paused_prev_status'] = $curStatus ?: 'pending_review';
            $fd['paused_prev_status_label'] = trim((string)($app['status_label'] ?? 'Under Review')) ?: 'Under Review';
            $fd['paused_at'] = date('Y-m-d H:i:s');
            $fd['paused_reason'] = $reason;

            $existingNotes = trim((string)($app['notes'] ?? ''));
            $pauseLine = '[' . date('Y-m-d H:i') . ' PHT] Auto-paused: ' . $reason;
            $newNotes = $existingNotes !== '' ? ($existingNotes . "\n" . $pauseLine) : $pauseLine;

            if ($upd->execute([
                ':notes' => $newNotes,
                ':fd' => json_encode($fd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                ':id' => (int)$app['id'],
            ])) {
                $pausedCount++;
                db_sync_pet_status_for_application((string)($app['pet_name'] ?? ''), 'paused_account', (int)$app['id']);
            }
        }
    } catch (Throwable $_) {}
    return $pausedCount;
}

/**
 * Restores previously auto-paused applications when a suspended adopter is reactivated.
 */
function db_resume_user_paused_applications(string $email, string $adminName = 'Administrator'): int
{
    $email = strtolower(trim($email));
    if ($email === '') {
        return 0;
    }
    $resumedCount = 0;
    try {
        $pdo = db_get_connection();
        $stmt = $pdo->prepare("SELECT * FROM adoption_applications WHERE (LOWER(TRIM(user_email)) = :e OR LOWER(TRIM(email)) = :e2) AND LOWER(COALESCE(status, '')) = 'paused_account'");
        $stmt->execute([':e' => $email, ':e2' => $email]);
        $apps = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $upd = $pdo->prepare("UPDATE adoption_applications SET status = :st, status_label = :lbl, notes = :notes, form_data = :fd, updated_at = CURRENT_TIMESTAMP WHERE id = :id");

        foreach ($apps as $app) {
            $fd = [];
            if (!empty($app['form_data'])) {
                $dec = json_decode((string)$app['form_data'], true);
                if (is_array($dec)) {
                    $fd = $dec;
                }
            }
            $prevStatus = strtolower(trim((string)($fd['paused_prev_status'] ?? 'pending_review')));
            if ($prevStatus === '' || $prevStatus === 'paused_account') {
                $prevStatus = 'pending_review';
            }
            $prevLabel = trim((string)($fd['paused_prev_status_label'] ?? 'Under Review')) ?: 'Under Review';
            unset($fd['paused_prev_status'], $fd['paused_prev_status_label'], $fd['paused_at'], $fd['paused_reason']);
            $fd['resumed_at'] = date('Y-m-d H:i:s');

            $existingNotes = trim((string)($app['notes'] ?? ''));
            $resumeLine = '[' . date('Y-m-d H:i') . ' PHT] Resumed by ' . $adminName . ' upon account reactivation.';
            $newNotes = $existingNotes !== '' ? ($existingNotes . "\n" . $resumeLine) : $resumeLine;

            if ($upd->execute([
                ':st' => $prevStatus,
                ':lbl' => $prevLabel,
                ':notes' => $newNotes,
                ':fd' => json_encode($fd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                ':id' => (int)$app['id'],
            ])) {
                $resumedCount++;
                db_sync_pet_status_for_application((string)($app['pet_name'] ?? ''), $prevStatus, (int)$app['id']);
            }
        }
    } catch (Throwable $_) {}
    return $resumedCount;
}

/**
 * Updates application pipeline stage.
 */
function db_update_application_stage(string $referenceIdOrEmail, string $tabCategory, int $stage, string $status, string $statusLabel, ?string $finalizedAt = null, bool $force = false): bool
{
    $pdo = db_get_connection();
    $existing = db_get_application($referenceIdOrEmail) ?: db_get_user_application($referenceIdOrEmail);
    if (!$existing) {
        return false;
    }

    $existingStatus = strtolower(trim((string)($existing['status'] ?? '')));
    $targetStatus = strtolower(trim($status));

    // Prevent approving/finalizing a second concurrent applicant for the same pet
    if (in_array($targetStatus, ['approved', 'finalized', 'adopted'], true)) {
        $otherApproved = db_pet_has_other_approved_application((string)($existing['pet_name'] ?? ''), (int)$existing['id']);
        if ($otherApproved) {
            return false;
        }
    }

    if (!$force) {
        $existingTab = $existing['tab_category'] ?? '';
        $existingStage = (int)($existing['stage'] ?? 1);
        $isAlreadyFinalized = in_array($existingStatus, ['finalized', 'adopted', 'completed'], true);
        $isAlreadyInRecords = ($existingTab === 'record_adoptions')
            || ($existingStage >= 4)
            || in_array($existingStatus, ['approved', 'rejected', 'finalized', 'adopted', 'withdrawn'], true);

        if ($isAlreadyFinalized && $targetStatus === 'approved') {
            // Never downgrade a finalized adoption back to approved
            $status = $existing['status'];
            $statusLabel = $existing['status_label'] ?: 'Adopted / Finalized';
            $targetStatus = $existingStatus;
        } elseif ($isAlreadyInRecords) {
            $tabCategory = 'record_adoptions';
            $stage = max($stage, 4);

            if (in_array($targetStatus, ['pending_review', 'verify_docs', 'interview_scheduled'], true)) {
                $status = $existing['status'] ?: 'approved';
                $statusLabel = $existing['status_label'] ?: 'Adopted / Finalized';
                $targetStatus = strtolower($status);
            }

            if (!empty($existing['finalized_at']) && $finalizedAt === null) {
                $finalizedAt = $existing['finalized_at'];
            }
        }
    }

    // Only stamp finalized_at when actually finalized/adopted/rejected/withdrawn (NOT merely 'approved' awaiting pickup)
    $isTrulyFinalized = in_array($targetStatus, ['finalized', 'adopted', 'completed', 'rejected', 'withdrawn'], true);
    if ($isTrulyFinalized && empty($finalizedAt)) {
        $finalizedAt = date('Y-m-d H:i:s');
    } elseif (!$isTrulyFinalized && $targetStatus === 'approved' && $finalizedAt === null) {
        $finalizedAt = null;
    } elseif (!$isTrulyFinalized && $stage < 4) {
        $finalizedAt = null;
    }

    $sql = "UPDATE adoption_applications SET
        tab_category = :tab_category,
        stage = :stage,
        status = :status,
        status_label = :status_label,
        finalized_at = :finalized_at,
        updated_at = CURRENT_TIMESTAMP
        WHERE id = :id";
    $stmt = $pdo->prepare($sql);
    $ok = $stmt->execute([
        ':tab_category' => $tabCategory,
        ':stage' => $stage,
        ':status' => $status,
        ':status_label' => $statusLabel,
        ':finalized_at' => $finalizedAt,
        ':id' => (int)$existing['id'],
    ]);

    if ($ok) {
        db_sync_pet_status_for_application((string)($existing['pet_name'] ?? ''), $status, (int)$existing['id']);
    }
    return $ok;
}

/**
 * Save an adopter's digital signature for an application.
 */
function db_save_adopter_signature(int|string|array $appOrRef, array $sigData): bool
{
    $pdo = db_get_connection();
    $app = null;
    if (is_array($appOrRef)) {
        $app = $appOrRef;
    } elseif (is_numeric($appOrRef)) {
        $app = db_get_application((int)$appOrRef);
    } else {
        $app = db_get_application((string)$appOrRef) ?: db_get_user_application((string)$appOrRef);
    }

    if (!$app) {
        return false;
    }

    $appId = (int)$app['id'];
    $formData = [];
    if (!empty($app['form_data'])) {
        $decoded = is_array($app['form_data']) ? $app['form_data'] : json_decode((string)$app['form_data'], true);
        if (is_array($decoded)) {
            $formData = $decoded;
        }
    }

    $signerName = trim((string)($sigData['name'] ?? ($app['applicant_name'] ?? 'Adopter')));
    $sigContent = trim((string)($sigData['signature'] ?? ''));
    $sigType = trim((string)($sigData['type'] ?? 'draw'));
    $signedAt = !empty($sigData['signed_at']) ? $sigData['signed_at'] : date('Y-m-d H:i:s');
    $ip = !empty($sigData['ip']) ? $sigData['ip'] : ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
    $hash = !empty($sigData['hash']) ? $sigData['hash'] : hash('sha256', $signerName . '|' . $signedAt . '|' . ($app['reference_id'] ?? '') . '|' . substr($sigContent, 0, 100));
    $docId = !empty($sigData['doc_id']) ? $sigData['doc_id'] : ('PH-ADT-' . date('Y', strtotime($signedAt)) . '-CTR-' . rand(1000, 9999));

    $signatureRecord = [
        'signature' => $sigContent,
        'type' => $sigType,
        'name' => $signerName,
        'signed_at' => $signedAt,
        'ip' => $ip,
        'hash' => $hash,
        'contract_doc_id' => $docId,
        'status' => 'verified',
    ];

    $formData['adopter_signature'] = $signatureRecord;
    $formData['contract_signed'] = true;
    $formData['contract_signed_at'] = $signedAt;
    if (isset($formData['signoff_request']) && is_array($formData['signoff_request'])) {
        $formData['signoff_request']['active'] = false;
        $formData['signoff_request']['completed_at'] = $signedAt;
        $formData['signoff_request']['completed_method'] = $sigType;
    }

    $updatedJson = json_encode($formData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

    $stmt = $pdo->prepare("UPDATE adoption_applications SET form_data = :form_data, updated_at = CURRENT_TIMESTAMP WHERE id = :id");
    return $stmt->execute([
        ':form_data' => $updatedJson,
        ':id' => $appId,
    ]);
}

/**
 * Retrieve adopter signature details from an application.
 */
function db_get_adopter_signature(int|string|array|null $appOrRef): ?array
{
    if ($appOrRef === null) {
        return null;
    }
    $app = null;
    if (is_array($appOrRef)) {
        $app = $appOrRef;
    } elseif (is_numeric($appOrRef)) {
        $app = db_get_application((int)$appOrRef);
    } else {
        $app = db_get_application((string)$appOrRef) ?: db_get_user_application((string)$appOrRef);
    }

    if (!$app || empty($app['form_data'])) {
        return null;
    }

    $formData = is_array($app['form_data']) ? $app['form_data'] : json_decode((string)$app['form_data'], true);
    if (!is_array($formData)) {
        return null;
    }

    if (!empty($formData['adopter_signature']) && is_array($formData['adopter_signature'])) {
        return $formData['adopter_signature'];
    }

    return null;
}

/**
 * Check if the contract has been signed by the adopter.
 */
function db_is_contract_signed(int|string|array|null $appOrRef): bool
{
    $sig = db_get_adopter_signature($appOrRef);
    return !empty($sig) && !empty($sig['signature']);
}

/**
 * Read remote Tablet Sign-off popup dispatch state for an application.
 */
function db_get_signoff_request(?array $appRow): array
{
    $fd = [];
    if (is_array($appRow) && !empty($appRow['form_data'])) {
        $dec = is_array($appRow['form_data']) ? $appRow['form_data'] : json_decode((string)$appRow['form_data'], true);
        if (is_array($dec)) {
            $fd = $dec;
        }
    }
    $req = is_array($fd['signoff_request'] ?? null) ? $fd['signoff_request'] : [];
    $isSigned = db_is_contract_signed($appRow);
    $active = !$isSigned && !empty($req['active']);
    $refClean = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', (string)($appRow['reference_id'] ?? ('APP' . ($appRow['id'] ?? '0000')))), -4));
    return [
        'active' => $active,
        'token' => (string)($req['token'] ?? ''),
        'requested_at' => (string)($req['requested_at'] ?? ''),
        'requested_by' => (string)($req['requested_by'] ?? 'Shelter Administrator'),
        'contract_num' => (string)($req['contract_num'] ?? ('#AC-' . $refClean)),
        'completed_at' => (string)($req['completed_at'] ?? ''),
        'completed_method' => (string)($req['completed_method'] ?? ''),
    ];
}

/**
 * Dispatch or cancel a live Remote Tablet Sign-off popup on the adopter's dashboard.
 */
function db_set_signoff_request(int|string $appIdOrRef, bool $active, string $adminActor = ''): array
{
    $app = db_get_application($appIdOrRef);
    if (!$app) {
        return ['ok' => false, 'message' => 'Application record could not be found.'];
    }
    $curStatus = strtolower(trim((string)($app['status'] ?? '')));
    if (in_array($curStatus, ['rejected', 'withdrawn'], true)) {
        return ['ok' => false, 'message' => 'Cannot dispatch sign-off for a closed application.'];
    }
    if ($active && db_is_contract_signed($app)) {
        return ['ok' => false, 'message' => 'This contract has already been signed by the adopter.'];
    }

    $fd = [];
    if (!empty($app['form_data'])) {
        $dec = is_array($app['form_data']) ? $app['form_data'] : json_decode((string)$app['form_data'], true);
        if (is_array($dec)) {
            $fd = $dec;
        }
    }

    $actor = trim($adminActor) !== '' ? trim($adminActor) : 'Shelter Administrator';
    $now = date('Y-m-d H:i:s');
    $refClean = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', (string)($app['reference_id'] ?? ('APP' . ($app['id'] ?? '0000')))), -4));
    $contractNum = '#AC-' . $refClean;

    if ($active) {
        try {
            $token = bin2hex(random_bytes(8));
        } catch (Throwable $_) {
            $token = substr(md5($now . (string)$app['id'] . mt_rand()), 0, 16);
        }
        $fd['signoff_request'] = [
            'active' => true,
            'token' => $token,
            'requested_at' => $now,
            'requested_by' => $actor,
            'contract_num' => $contractNum,
            'completed_at' => '',
            'completed_method' => '',
        ];
    } else {
        $existingReq = is_array($fd['signoff_request'] ?? null) ? $fd['signoff_request'] : [];
        $existingReq['active'] = false;
        $existingReq['cancelled_at'] = $now;
        $existingReq['cancelled_by'] = $actor;
        $fd['signoff_request'] = $existingReq;
    }

    $pdo = db_get_connection();
    $jsonFd = json_encode($fd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $stmt = $pdo->prepare("UPDATE adoption_applications SET form_data = :fd, updated_at = CURRENT_TIMESTAMP WHERE id = :id");
    $ok = $stmt->execute([':fd' => $jsonFd, ':id' => (int)$app['id']]);
    if (!$ok) {
        return ['ok' => false, 'message' => 'Database error while updating sign-off dispatch state.'];
    }

    $app['form_data'] = $jsonFd;
    if (function_exists('db_log_staff_audit')) {
        db_log_staff_audit([
            'action_type' => $active ? 'remote_signoff_dispatched' : 'remote_signoff_cancelled',
            'target_ref' => (string)($app['reference_id'] ?? ('APP-' . $app['id'])),
            'summary' => $active
                ? ("Dispatched live Tablet Sign-off popup ({$contractNum}) to {$app['applicant_name']} for {$app['pet_name']}.")
                : ("Cancelled live Tablet Sign-off popup ({$contractNum}) for {$app['applicant_name']}."),
            'actor_name' => $actor,
        ]);
    }

    return [
        'ok' => true,
        'message' => $active
            ? "Live sign-off popup sent to {$app['applicant_name']}'s dashboard!"
            : 'Remote sign-off popup recalled.',
        'signoff_request' => db_get_signoff_request($app),
    ];
}

/**
 * Restores user session, profile, and active adoption milestone state from SQL database.
 */
/**
 * Map a 4-stage admin adoption_applications row to the 3-stage user dashboard milestone.
 *
 * Admin stage 1 (pending_review) and stage 2 (verify_docs) remain in User Stage 1 (Application Review)
 * so Virtual Meet & Greet does not unlock until Admin approves to Meet & Greet (stage 3).
 * Admin interview_scheduled maps to User Stage 2 (Meet & Greet).
 * Once Admin finishes Meet & Greet (contract_pending) or advances to approved/finalized/adopted,
 * User Stage 3 (Contract Signing & Ready for Adoption) unlocks immediately so the adopter can sign.
 */
function db_map_application_to_user_milestone(array $app): array
{
    $appStage = max(1, (int)($app['stage'] ?? 1));
    $tab = strtolower(trim((string)($app['tab_category'] ?? '')));
    $status = strtolower(trim((string)($app['status'] ?? 'pending_review')));

    if ($status === 'withdrawn') {
        return ['stage' => 0, 'decision' => 'withdrawn'];
    }
    if ($status === 'rejected') {
        return ['stage' => 3, 'decision' => 'rejected'];
    }
    if (in_array($status, ['contract_pending', 'approved', 'finalized', 'adopted', 'completed'], true)) {
        return ['stage' => 3, 'decision' => 'approved'];
    }
    if ($status === 'interview_scheduled') {
        return ['stage' => 2, 'decision' => 'pending'];
    }
    if (in_array($status, ['pending_review', 'verify_docs', 'pending'], true)) {
        return ['stage' => 1, 'decision' => 'pending'];
    }
    if ($tab === 'schedule_interviews' || $appStage >= 3) {
        return ['stage' => 2, 'decision' => 'pending'];
    }
    return ['stage' => 1, 'decision' => 'pending'];
}

function db_restore_user_session(string $email): bool
{
    $email = strtolower(trim($email));
    if ($email === '') {
        return false;
    }

    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    $user = db_get_user($email);
    if (!$user) {
        return false;
    }

    // Clear stale adopter session state before hydrating from DB
    $prevUser = strtolower(trim((string)($_SESSION['loggedInUser'] ?? '')));
    if ($prevUser !== '' && $prevUser !== $email) {
        db_clear_user_session_keys();
    } else {
        unset(
            $_SESSION['adopter_profile'],
            $_SESSION['profile_photo'],
            $_SESSION['adoption_information'],
            $_SESSION['household_information'],
            $_SESSION['adoption_documents'],
            $_SESSION['security_settings'],
            $_SESSION['favorites'],
            $_SESSION['profile_complete'],
            $_SESSION['payment_settlement']
        );
    }

    // Set user authentication state
    $_SESSION['loggedInUser'] = $user['email'];
    if (!empty($user['full_name'])) {
        $_SESSION['full_name'] = $user['full_name'];
    }

    // Restore adopter profile & sub-sections if stored in user record
    if (!empty($user['profile_json'])) {
        $savedProf = json_decode($user['profile_json'], true);
        if (is_array($savedProf)) {
            $_SESSION['adopter_profile'] = $savedProf;
            if (!empty($savedProf['photo'])) {
                $_SESSION['profile_photo'] = $savedProf['photo'];
            }
            foreach (['adoption_information', 'household_information', 'adoption_documents', 'security_settings', 'favorites'] as $sectionKey) {
                if (isset($savedProf[$sectionKey]) && is_array($savedProf[$sectionKey])) {
                    $_SESSION[$sectionKey] = $savedProf[$sectionKey];
                }
            }
            $reqProf = ['first_name', 'last_name', 'email', 'phone', 'address', 'city', 'state', 'zip'];
            $allProfSet = true;
            foreach ($reqProf as $rk) {
                if (trim((string)($savedProf[$rk] ?? '')) === '') {
                    $allProfSet = false;
                    break;
                }
            }
            $_SESSION['profile_complete'] = $allProfSet;
        }
    }
    if (!empty($user['password_hash'])) {
        $_SESSION['account_password_hash'] = $user['password_hash'];
        if (empty($_SESSION['account_password_strength'])) {
            $_SESSION['account_password_strength'] = (int)($_SESSION['security_settings']['password_strength'] ?? 80);
        }
    }

    // Restore adoption application and milestones
    $app = db_get_user_application($email);
    if ($app) {
        $_SESSION['adoption_submitted'] = true;
        $_SESSION['current_app_ref'] = $app['reference_id'];
        $_SESSION['target_pet'] = $app['pet_name'];
        $mappedMilestone = db_map_application_to_user_milestone($app);
        $_SESSION['adoption_milestone_stage'] = $mappedMilestone['stage'];
        $_SESSION['adoption_decision'] = $mappedMilestone['decision'];

        // Restore adoptly answers
        if (!isset($_SESSION['adoptly'])) {
            $_SESSION['adoptly'] = [];
        }
        $_SESSION['adoptly']['submitted'] = true;
        $_SESSION['adoptly']['page'] = 12;

        if (!empty($app['form_data'])) {
            $answers = json_decode($app['form_data'], true);
            if (is_array($answers)) {
                $_SESSION['adoptly']['answers'] = $answers;
            }
        }
        if (!isset($_SESSION['adoptly']['answers']) || !is_array($_SESSION['adoptly']['answers'])) {
            $_SESSION['adoptly']['answers'] = [];
        }
        if (empty($_SESSION['adoptly']['answers']['target_pet'])) {
            $_SESSION['adoptly']['answers']['target_pet'] = $app['pet_name'];
        }
        if (empty($_SESSION['adoptly']['answers']['full_name'])) {
            $_SESSION['adoptly']['answers']['full_name'] = $app['applicant_name'];
        }
        if (empty($_SESSION['adoptly']['answers']['email'])) {
            $_SESSION['adoptly']['answers']['email'] = $app['email'];
        }
        if (empty($_SESSION['adoptly']['answers']['phone'])) {
            $_SESSION['adoptly']['answers']['phone'] = $app['phone'];
        }
        if (empty($_SESSION['adoptly']['answers']['address'])) {
            $_SESSION['adoptly']['answers']['address'] = $app['location'];
        }

        // If adopter_profile wasn't set, build it from the application record
        if (empty($_SESSION['adopter_profile'])) {
            $nameTokens = preg_split('/\s+/', trim($app['applicant_name']), 2);
            $_SESSION['adopter_profile'] = [
                'first_name' => $nameTokens[0] ?? '',
                'last_name' => $nameTokens[1] ?? '',
                'email' => $app['email'],
                'phone' => $app['phone'],
                'address' => $app['location'],
            ];
        }
    } else {
        // Clear stale application session state if user has no active DB application
        $_SESSION['adoption_submitted'] = false;
        $_SESSION['adoption_milestone_stage'] = 0;
        $_SESSION['adoption_decision'] = 'pending';
        unset($_SESSION['current_app_ref'], $_SESSION['target_pet'], $_SESSION['selected_app_ref']);
        if (isset($_SESSION['adoptly']) && !empty($_SESSION['adoptly']['submitted'])) {
            $_SESSION['adoptly']['submitted'] = false;
            $_SESSION['adoptly']['page'] = 0;
        }
    }

    return true;
}

/**
 * Synchronizes the active session state and milestones into the database.
 */
function db_sync_current_session_to_database(): bool
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    $email = strtolower(trim((string)($_SESSION['loggedInUser'] ?? '')));
    if ($email === '') {
        return false;
    }

    $adopter = $_SESSION['adopter_profile'] ?? ($_SESSION['adopter_profile_draft'] ?? []);
    $ans = $_SESSION['adoptly']['answers'] ?? [];

    $fullName = trim((string)($_SESSION['full_name'] ?? ''));
    if ($fullName === '') {
        $fullName = trim(($adopter['first_name'] ?? '') . ' ' . ($adopter['last_name'] ?? ''));
    }
    if ($fullName === '') {
        $fullName = trim((string)($ans['full_name'] ?? ''));
    }

    // Save user profile & sub-sections state
    $mergedProfile = is_array($adopter) ? $adopter : [];
    foreach (['adoption_information', 'household_information', 'adoption_documents', 'security_settings', 'favorites'] as $sectionKey) {
        if (isset($_SESSION[$sectionKey]) && is_array($_SESSION[$sectionKey])) {
            $mergedProfile[$sectionKey] = $_SESSION[$sectionKey];
        }
    }
    if (!empty($mergedProfile)) {
        db_save_user($email, $fullName ?: $email, '', $mergedProfile);
    }

    // Save adoption application state if submitted or milestone active
    $isSubmitted = !empty($_SESSION['adoption_submitted'])
        || !empty($_SESSION['adoptly']['submitted'])
        || (!empty($_SESSION['adoptly']['page']) && (int)$_SESSION['adoptly']['page'] >= 12);

    if ($isSubmitted) {
        $userApp = db_get_user_application($email);
        $refId = $userApp['reference_id'] ?? ($_SESSION['current_app_ref'] ?? ('#APP-' . strtoupper(substr(md5($email . 'adoptly'), 0, 5))));
        $_SESSION['current_app_ref'] = $refId;

        $targetPet = trim((string)($userApp['pet_name'] ?? ($ans['target_pet'] ?? ($_SESSION['target_pet'] ?? 'Bella')))) ?: 'Bella';
        $petImg = db_resolve_pet_photo($targetPet, false);

        // Preserve admin-driven pipeline state when a DB application already exists;
        // profile updates from the adopter must never downgrade or skip admin review stages.
        if (is_array($userApp) && !empty($userApp['reference_id'])) {
            $stage = max(1, (int)($userApp['stage'] ?? 1));
            $status = trim((string)($userApp['status'] ?? 'pending_review'));
            if ($status === '') {
                $status = 'pending_review';
            }
            $tabCategory = trim((string)($userApp['tab_category'] ?? 'review_applications'));
            if ($tabCategory === '') {
                $tabCategory = 'review_applications';
            }
            $statusLabel = trim((string)($userApp['status_label'] ?? 'Under Review'));
            if ($statusLabel === '') {
                $statusLabel = 'Under Review';
            }
        } else {
            $milestoneStage = max(1, (int)($_SESSION['adoption_milestone_stage'] ?? 1));
            $decision = strtolower(trim((string)($_SESSION['adoption_decision'] ?? 'pending')));

            if ($decision === 'rejected') {
                $stage = 4;
                $status = 'rejected';
                $tabCategory = 'record_adoptions';
            } elseif ($decision === 'approved') {
                $stage = 4;
                $status = 'approved';
                $tabCategory = 'record_adoptions';
            } elseif ($milestoneStage === 2) {
                $stage = 3;
                $status = 'interview_scheduled';
                $tabCategory = 'schedule_interviews';
            } else {
                $stage = 1;
                $status = 'pending_review';
                $tabCategory = 'review_applications';
            }

            $statusLabel = match ($status) {
                'rejected' => 'Application Rejected',
                'approved', 'finalized', 'adopted' => 'Ready for Adoption',
                'interview_scheduled' => 'Interview Scheduled',
                'verify_docs' => 'Docs in Review',
                default => 'Under Review',
            };
        }

        // Deep-merge existing DB form_data so profile updates NEVER erase uploaded_files,
        // reviewed_documents, adopter_signature, payment_settlement, rejection_feedback, etc.
        $existingFormData = [];
        if (is_array($userApp) && !empty($userApp['form_data'])) {
            $decodedForm = json_decode((string)$userApp['form_data'], true);
            if (is_array($decodedForm)) {
                $existingFormData = $decodedForm;
            }
        }
        $systemKeys = [
            'uploaded_files',
            'files_summary',
            'reviewed_documents',
            'adopter_signature',
            'contract_signed',
            'contract_signed_at',
            'payment_settlement',
            'rejection_feedback',
            'doc_draft',
            'pickup_slot',
            'pickup_logistics',
            'meet_greet_slot',
            'meet_greet_rescheduled_at',
            'meet_greet_checklist',
            'clarification_requests',
            'paused_prev_status',
            'paused_prev_status_label',
            'paused_at',
            'paused_reason',
        ];
        $mergedFormData = array_merge($existingFormData, is_array($ans) ? $ans : []);
        foreach ($systemKeys as $sysKey) {
            if (array_key_exists($sysKey, $existingFormData)) {
                $mergedFormData[$sysKey] = $existingFormData[$sysKey];
            }
        }
        if (empty($mergedFormData['uploaded_files']) && !empty($_SESSION['adoptly']['uploaded_files'])) {
            $mergedFormData['uploaded_files'] = $_SESSION['adoptly']['uploaded_files'];
        }
        if (empty($mergedFormData['files_summary']) && !empty($_SESSION['adoptly']['files'])) {
            $mergedFormData['files_summary'] = $_SESSION['adoptly']['files'];
        }

        $resolvedPetType = (is_array($userApp) && trim((string)($userApp['pet_type'] ?? '')) !== '')
            ? (string)$userApp['pet_type']
            : (ucfirst(trim((string)($ans['intent'] ?? 'Cat')) ?: 'Cat'));
        $resolvedLocation = trim((string)($adopter['address'] ?? ''));
        if ($resolvedLocation === '' && is_array($userApp) && trim((string)($userApp['location'] ?? '')) !== '') {
            $resolvedLocation = (string)$userApp['location'];
        }
        if ($resolvedLocation === '') {
            $resolvedLocation = trim((string)($ans['address'] ?? 'Quezon City, Metro Manila'));
        }
        $resolvedPhone = trim((string)($adopter['phone'] ?? ''));
        if ($resolvedPhone === '' && is_array($userApp) && trim((string)($userApp['phone'] ?? '')) !== '') {
            $resolvedPhone = (string)$userApp['phone'];
        }
        if ($resolvedPhone === '') {
            $resolvedPhone = trim((string)($ans['phone'] ?? ''));
        }

        db_save_or_update_application([
            'reference_id' => $refId,
            'user_email' => $email,
            'applicant_name' => $fullName ?: ((string)($userApp['applicant_name'] ?? 'Applicant')),
            'email' => $email,
            'phone' => $resolvedPhone,
            'location' => $resolvedLocation,
            'pet_name' => $targetPet,
            'pet_type' => $resolvedPetType,
            'pet_photo' => (is_array($userApp) && !empty($userApp['pet_photo'])) ? $userApp['pet_photo'] : $petImg,
            'tab_category' => $tabCategory,
            'stage' => $stage,
            'status' => $status,
            'status_label' => $statusLabel,
            'form_data' => json_encode($mergedFormData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ]);
    }

    return true;
}

/**
 * Resolves pet name to an existing local photo in photos/images/pet/, photos/images/, or photos/BROWSE PAGE/.
 *
 * @param string|null $petName Name of the pet (e.g. Bella, Casper, Polly, Marley, Barnaby, Jasper, Mochi, etc.)
 * @param bool $isAdmin Whether this is being called from the admin/ subfolder (prepend ../)
 * @return string Relative URL path to the pet photo
 */
function db_resolve_pet_photo(?string $petName, bool $isAdmin = false, ?string $breed = null, ?string $type = null): string
{
    $prefix = $isAdmin ? '../' : '';
    $fallback = $prefix . 'photos/images/Cats/Puspin/Bella/091ec49b-fc17-4f62-895e-5259b873fce0.jpg';

    if (!$petName || trim($petName) === '') {
        return $fallback;
    }

    $clean = strtolower(trim($petName));
    static $cacheMap = [];
    if (isset($cacheMap[$clean])) {
        return $prefix . $cacheMap[$clean];
    }

    $root = dirname(__DIR__); // Root folder of repository

    // Prioritize explicitly saved listing photo in pet_listings if present on disk
    try {
        $listing = db_get_pet_listing($petName);
        if ($listing && !empty($listing['photo'])) {
            $relPhoto = ltrim(preg_replace('/^(?:\.\.\/)+/', '', str_replace('\\', '/', trim((string)$listing['photo']))), '/');
            if ($relPhoto !== '' && file_exists($root . '/' . $relPhoto)) {
                $cacheMap[$clean] = $relPhoto;
                return $prefix . $relPhoto;
            }
        }
    } catch (Throwable $e) {
        // Ignore lookup error and scan folders
    }
    static $breedPetFolders = null;
    static $petDirFiles = null;
    static $imgDirFiles = null;
    static $bpDirFiles = null;

    // 0. Search in photos/images/Cats, Dogs, Rabbits, Birds, Hamster for dedicated pet folders
    if ($breedPetFolders === null) {
        $breedPetFolders = [];
        $checkBases = [
            $root . '/photos/images/Cats',
            $root . '/photos/images/Dogs',
            $root . '/photos/images/Rabbits',
            $root . '/photos/images/Birds',
            $root . '/photos/images/Hamster'
        ];
        foreach ($checkBases as $bDir) {
            if (!is_dir($bDir)) continue;
            $subBreeds = array_diff(scandir($bDir), ['.', '..']);
            foreach ($subBreeds as $sBreed) {
                $subPath = $bDir . '/' . $sBreed;
                if (!is_dir($subPath)) continue;
                $petFolders = array_diff(scandir($subPath), ['.', '..']);
                foreach ($petFolders as $pFolder) {
                    $pPath = $subPath . '/' . $pFolder;
                    if (is_dir($pPath)) {
                        $validPhotos = [];
                        $iterator = new RecursiveIteratorIterator(
                            new RecursiveDirectoryIterator($pPath, FilesystemIterator::SKIP_DOTS)
                        );
                        foreach ($iterator as $fileInfo) {
                            if ($fileInfo->isFile()) {
                                $ext = strtolower($fileInfo->getExtension());
                                if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                                    $normRoot = str_replace('\\', '/', $root);
                                    $normFilePath = str_replace('\\', '/', $fileInfo->getPathname());
                                    $validPhotos[] = ltrim(str_replace($normRoot, '', $normFilePath), '/');
                                }
                            }
                        }
                        if (!empty($validPhotos)) {
                            sort($validPhotos);
                            $breedPetFolders[strtolower($pFolder)] = reset($validPhotos);
                        }
                    }
                }
            }
        }
    }

    // Name alias for Yenyen -> Yinyin
    if ($clean === 'yenyen' && isset($breedPetFolders['yinyin'])) {
        $cacheMap[$clean] = $breedPetFolders['yinyin'];
        return $prefix . $cacheMap[$clean];
    }
    if (isset($breedPetFolders[$clean])) {
        $cacheMap[$clean] = $breedPetFolders[$clean];
        return $prefix . $cacheMap[$clean];
    }

    // Special named aliases
    $special = [
        'barnaby' => 'photos/images/pet/browny.jpg',
    ];
    if (isset($special[$clean]) && file_exists($root . '/' . $special[$clean])) {
        $cacheMap[$clean] = $special[$clean];
        return $prefix . $special[$clean];
    }

    // 1. Search in photos/images/pet/
    if ($petDirFiles === null) {
        $petDir = $root . '/photos/images/pet';
        $petDirFiles = is_dir($petDir) ? array_diff(scandir($petDir), ['.', '..']) : [];
    }
    foreach ($petDirFiles as $f) {
        $fName = strtolower(pathinfo($f, PATHINFO_FILENAME));
        if ($fName === $clean || str_starts_with($fName, $clean . ' ') || str_starts_with($fName, $clean . '(')) {
            $cacheMap[$clean] = 'photos/images/pet/' . $f;
            return $prefix . $cacheMap[$clean];
        }
    }

    // 2. Search in photos/images/
    if ($imgDirFiles === null) {
        $imgDir = $root . '/photos/images';
        $imgDirFiles = is_dir($imgDir) ? array_diff(scandir($imgDir), ['.', '..']) : [];
    }
    foreach ($imgDirFiles as $f) {
        $fName = strtolower(pathinfo($f, PATHINFO_FILENAME));
        if ($fName === $clean || str_starts_with($fName, $clean . ' ') || str_starts_with($fName, $clean . '(')) {
            $cacheMap[$clean] = 'photos/images/' . $f;
            return $prefix . $cacheMap[$clean];
        }
    }

    // 3. Search in photos/BROWSE PAGE/
    if ($bpDirFiles === null) {
        $bpDir = $root . '/photos/BROWSE PAGE';
        $bpDirFiles = is_dir($bpDir) ? array_diff(scandir($bpDir), ['.', '..']) : [];
    }
    foreach ($bpDirFiles as $f) {
        $fName = strtolower(pathinfo($f, PATHINFO_FILENAME));
        if ($fName === $clean || str_starts_with($fName, $clean . ' ') || str_starts_with($fName, $clean . '(')) {
            $cacheMap[$clean] = 'photos/BROWSE PAGE/' . $f;
            return $prefix . $cacheMap[$clean];
        }
    }

    // 4. Loose match
    foreach ($petDirFiles as $f) {
        $fName = strtolower(pathinfo($f, PATHINFO_FILENAME));
        if (str_starts_with($fName, $clean) || str_starts_with($clean, $fName)) {
            $cacheMap[$clean] = 'photos/images/pet/' . $f;
            return $prefix . $cacheMap[$clean];
        }
    }

    $cacheMap[$clean] = 'photos/images/Cats/Puspin/Bella/091ec49b-fc17-4f62-895e-5259b873fce0.jpg';
    return $fallback;
}

/**
 * Updates a document review decision (accept/verify or reject) for an adoption application.
 * Persists the decision, timestamp, and admin username in form_data and updates documents_status.
 */
function db_update_document_review(int|string $appIdOrRef, string $docKey, string $decision, string $adminName): array
{
    $pdo = db_get_connection();
    $app = db_get_application($appIdOrRef);
    if (!$app) {
        return ['success' => false, 'error' => 'Application not found'];
    }

    $formData = [];
    if (!empty($app['form_data'])) {
        $decoded = json_decode($app['form_data'], true);
        if (is_array($decoded)) {
            $formData = $decoded;
        }
    }

    if (!isset($formData['reviewed_documents']) || !is_array($formData['reviewed_documents'])) {
        $formData['reviewed_documents'] = [];
    }

    $decisionClean = strtolower(trim($decision));
    $newStatus = ($decisionClean === 'accept' || $decisionClean === 'verified') ? 'verified' : 'rejected';
    $formData['reviewed_documents'][$docKey] = [
        'status' => $newStatus,
        'admin' => $adminName,
        'reviewed_at' => date('Y-m-d H:i:s'),
        'formatted_date' => date('M d, Y h:i A')
    ];

    // Compute overall documents summary across standard verification checklist
    $docsList = ['gov_id', 'home_proof', 'home_photos'];
    $verifiedCount = 0;
    $rejectedCount = 0;
    foreach ($docsList as $k) {
        $st = $formData['reviewed_documents'][$k]['status'] ?? '';
        if ($st === 'verified') {
            $verifiedCount++;
        } elseif ($st === 'rejected') {
            $rejectedCount++;
        }
    }

    if ($rejectedCount > 0) {
        $overallStatus = "{$rejectedCount} of 3 Docs Flagged";
    } elseif ($verifiedCount === count($docsList)) {
        $overallStatus = "3 of 3 Verified by {$adminName}";
    } elseif ($verifiedCount > 0) {
        $overallStatus = "{$verifiedCount} of 3 Verified";
    } else {
        $overallStatus = "Pending Review";
    }

    $stmt = $pdo->prepare("UPDATE adoption_applications SET form_data = :form_data, documents_status = :doc_status, updated_at = CURRENT_TIMESTAMP WHERE id = :id");
    $stmt->execute([
        ':form_data' => json_encode($formData),
        ':doc_status' => $overallStatus,
        ':id' => $app['id'],
    ]);

    // If current session belongs to this application, sync session
    if (session_status() === PHP_SESSION_ACTIVE) {
        if (!empty($_SESSION['current_app_ref']) && $_SESSION['current_app_ref'] === ($app['reference_id'] ?? '')) {
            $_SESSION['reviewed_documents'] = $formData['reviewed_documents'];
            $_SESSION['adoption_documents_status'] = $overallStatus;
        }
    }

    return [
        'success' => true,
        'doc_key' => $docKey,
        'status' => $newStatus,
        'admin' => $adminName,
        'overall_status' => $overallStatus,
        'reviewed_documents' => $formData['reviewed_documents']
    ];
}

/**
 * Returns reviewed documents map for an application.
 */
function db_get_application_reviewed_documents(int|string $appIdOrRef): array
{
    $app = db_get_application($appIdOrRef);
    if (!$app || empty($app['form_data'])) {
        return [];
    }
    $decoded = json_decode($app['form_data'], true);
    return (is_array($decoded) && isset($decoded['reviewed_documents']) && is_array($decoded['reviewed_documents']))
        ? $decoded['reviewed_documents']
        : [];
}

/**
 * Resolves real user-uploaded photos for an adoption application.
 * Returns array of photo objects: [['url' => '...', 'name' => '...', 'size' => ..., 'uploaded_at' => '...'], ...]
 * Strictly returns ONLY real user-uploaded photos (never built-in stock photos).
 */
function db_get_application_uploaded_photos(array|int|string $appOrId, string $docType = 'home_photos'): array
{
    $app = is_array($appOrId) ? $appOrId : db_get_application($appOrId);
    if (!$app) {
        return [];
    }

    $formData = [];
    if (!empty($app['form_data'])) {
        $decoded = json_decode($app['form_data'], true);
        if (is_array($decoded)) {
            $formData = $decoded;
        }
    }

    $rawPhotos = [];

    // 1. Primary source: form_data['uploaded_files'][$docType]
    if (!empty($formData['uploaded_files'][$docType])) {
        $rawPhotos = $formData['uploaded_files'][$docType];
    } elseif (!empty($formData[$docType])) {
        $rawPhotos = $formData[$docType];
    }

    // 2. Also check alternate keys (valid_id for gov_id, lease/deed/residency/income for home_proof)
    if ($docType === 'gov_id') {
        if (empty($rawPhotos) && !empty($formData['uploaded_files']['valid_id'])) {
            $rawPhotos = $formData['uploaded_files']['valid_id'];
        } elseif (empty($rawPhotos) && !empty($formData['valid_id'])) {
            $rawPhotos = $formData['valid_id'];
        }
    } elseif ($docType === 'home_proof') {
        $homeProofAltKeys = ['proof_of_residency', 'deed', 'lease', 'landlord_letter', 'residence_proof', 'home_ownership', 'income_proof'];
        foreach ($homeProofAltKeys as $altKey) {
            if (!empty($formData['uploaded_files'][$altKey])) {
                $rawPhotos = $formData['uploaded_files'][$altKey];
                break;
            }
            if (!empty($formData[$altKey])) {
                $rawPhotos = $formData[$altKey];
                break;
            }
        }
    }

    // 3. Fallback: check session or adoption-documents folder for matching applicant
    $lookupEmail = strtolower(trim((string)($app['user_email'] ?? ($app['email'] ?? ''))));
    if (empty($rawPhotos)) {
        $sessEmail = (session_status() === PHP_SESSION_ACTIVE) ? strtolower(trim((string)($_SESSION['loggedInUser'] ?? ''))) : '';
        if ($sessEmail !== '' && ($lookupEmail === '' || $sessEmail === $lookupEmail) && !empty($_SESSION['adoption_documents'])) {
            $sessDocs = $_SESSION['adoption_documents'];
            if ($docType === 'home_photos' && !empty($sessDocs['home_photos'])) {
                $rawPhotos = $sessDocs['home_photos'];
            } elseif ($docType === 'gov_id' && !empty($sessDocs['government_id'])) {
                $rawPhotos = [$sessDocs['government_id']];
            } elseif ($docType === 'home_proof' && !empty($sessDocs['home_proof'])) {
                $rawPhotos = [$sessDocs['home_proof']];
            } elseif ($docType === 'home_proof' && !empty($sessDocs['income_proof'])) {
                $rawPhotos = [$sessDocs['income_proof']];
            } elseif ($docType === 'vet_ref' && !empty($sessDocs['vet_ref'])) {
                $rawPhotos = [$sessDocs['vet_ref']];
            }
        }
    }

    // 4. Fallback: Check applicant's persisted profile_json['adoption_documents'] and user upload directory
    if (empty($rawPhotos) && $lookupEmail !== '') {
        $ownerProfile = db_get_user_profile_data($lookupEmail);
        $profDocs = $ownerProfile['adoption_documents'] ?? [];
        if (is_array($profDocs)) {
            if ($docType === 'home_photos' && !empty($profDocs['home_photos'])) {
                $rawPhotos = $profDocs['home_photos'];
            } elseif ($docType === 'gov_id' && !empty($profDocs['government_id'])) {
                $rawPhotos = [$profDocs['government_id']];
            } elseif ($docType === 'home_proof' && !empty($profDocs['home_proof'])) {
                $rawPhotos = [$profDocs['home_proof']];
            } elseif ($docType === 'home_proof' && !empty($profDocs['income_proof'])) {
                $rawPhotos = [$profDocs['income_proof']];
            } elseif ($docType === 'vet_ref' && !empty($profDocs['vet_ref'])) {
                $rawPhotos = [$profDocs['vet_ref']];
            }
        }

        if (empty($rawPhotos)) {
            $candidateHashes = [
                hash('sha256', $lookupEmail . '|adoptly_docs_v1'),
                hash('sha256', $lookupEmail),
            ];
            $docPrefixPatterns = [
                'gov_id' => '/^(gov_id|government_id|valid_id)[_-]/i',
                'home_proof' => '/^(home_proof|income_proof|proof_of_residency|residency|deed|lease|landlord|residence)[_-]/i',
                'home_photos' => '/^(home_photos|living_space|yard)[_-]/i',
                'vet_ref' => '/^(vet_ref|vet)[_-]/i',
            ];
            $prefixRegex = $docPrefixPatterns[$docType] ?? null;

            foreach ($candidateHashes as $userHash) {
                $targetFolder = dirname(__DIR__) . '/uploads/adoption-documents/' . $userHash;
                if (!is_dir($targetFolder)) {
                    continue;
                }
                $entries = @scandir($targetFolder) ?: [];
                $foundFiles = [];
                foreach ($entries as $entry) {
                    if ($entry === '.' || $entry === '..') continue;
                    $fullPath = $targetFolder . '/' . $entry;
                    if (!is_file($fullPath)) continue;
                    $extLow = strtolower(pathinfo($entry, PATHINFO_EXTENSION));
                    if (in_array($extLow, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'pdf'], true)) {
                        $foundFiles[] = $fullPath;
                    }
                }
                if ($foundFiles) {
                    usort($foundFiles, static fn($a, $b) => @filemtime($b) <=> @filemtime($a));
                    foreach ($foundFiles as $fPath) {
                        $fName = basename($fPath);
                        if ($prefixRegex !== null && !preg_match($prefixRegex, $fName)) {
                            continue;
                        }
                        $rawPhotos[] = [
                            'name' => $fName,
                            'url' => 'uploads/adoption-documents/' . $userHash . '/' . $fName,
                            'path' => 'uploads/adoption-documents/' . $userHash . '/' . $fName,
                            'size' => @filesize($fPath) ?: 0,
                            'uploaded_at' => date('Y-m-d H:i:s', @filemtime($fPath) ?: time()),
                        ];
                    }
                }
                if (!empty($rawPhotos)) {
                    break;
                }
            }
        }
    }

    // If single object, wrap into array (also supporting relative_path from php/requirements.php)
    if (is_array($rawPhotos) && (isset($rawPhotos['url']) || isset($rawPhotos['path']) || isset($rawPhotos['relative_path']))) {
        $rawPhotos = [$rawPhotos];
    } elseif (!is_array($rawPhotos) && is_string($rawPhotos) && $rawPhotos !== '') {
        $rawPhotos = [[
            'name' => basename($rawPhotos),
            'url' => $rawPhotos,
            'path' => $rawPhotos,
            'size' => 0,
            'uploaded_at' => ''
        ]];
    }

    // Normalize paths for browser usage (admin directory relative)
    $normalized = [];
    foreach ($rawPhotos as $item) {
        if (!is_array($item)) {
            if (is_string($item) && $item !== '') {
                $item = ['url' => $item, 'name' => basename($item)];
            } else {
                continue;
            }
        }
        $rawUrl = $item['url'] ?? ($item['path'] ?? ($item['relative_path'] ?? ''));
        if ($rawUrl === '') {
            continue;
        }

        $cleanUrl = ltrim(str_replace('\\', '/', $rawUrl), '/');
        $cleanRel = preg_replace('/^(?:\.\.\/)+/', '', $cleanUrl);
        $webUrl = (str_starts_with($cleanUrl, '../') || str_starts_with($cleanUrl, 'http'))
            ? $cleanUrl
            : '../' . $cleanUrl;

        $sizeBytes = (!empty($item['size']) && is_numeric($item['size'])) ? (int)$item['size'] : 0;
        if ($sizeBytes === 0 && is_file(dirname(__DIR__) . '/' . $cleanRel)) {
            $sizeBytes = (int)(@filesize(dirname(__DIR__) . '/' . $cleanRel) ?: 0);
        }
        $szText = $sizeBytes > 0 ? (round($sizeBytes / 1024, 1) . ' KB') : 'Uploaded Attachment';
        $extLower = strtolower(pathinfo($cleanRel, PATHINFO_EXTENSION));
        $mimeGuess = (string)($item['mime'] ?? match ($extLower) {
            'pdf' => 'application/pdf',
            'png' => 'image/png',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            'jpg', 'jpeg' => 'image/jpeg',
            default => '',
        });

        $normalized[] = [
            'name' => $item['name'] ?? basename($cleanUrl),
            'url' => $webUrl,
            'path' => $cleanRel,
            'mime' => $mimeGuess,
            'is_pdf' => ($extLower === 'pdf' || $mimeGuess === 'application/pdf'),
            'size' => $szText,
            'size_bytes' => $sizeBytes,
            'uploaded_at' => $item['uploaded_at'] ?? 'Uploaded with application'
        ];
    }

    return $normalized;
}

// ------------------------------------------------------------------------
// Diagnostics & Setup Dashboard (if accessed directly in browser)
// ------------------------------------------------------------------------
if (php_sapi_name() !== 'cli' && basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'db.php') {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $remoteAddr = $_SERVER['REMOTE_ADDR'] ?? '';
    $isLocal = in_array($remoteAddr, ['127.0.0.1', '::1', 'localhost'], true);
    if (!$isLocal && empty($_SESSION['admin_logged_in'])) {
        http_response_code(403);
        echo '403 Forbidden: Database diagnostics are restricted to localhost or authenticated staff.';
        exit;
    }
    $conn = db_get_connection();
    $driver = $conn->getAttribute(PDO::ATTR_DRIVER_NAME);
    $userCount = $conn->query("SELECT COUNT(*) FROM users")->fetchColumn();
    $appCount = $conn->query("SELECT COUNT(*) FROM adoption_applications")->fetchColumn();
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
      <meta charset="utf-8">
      <meta name="viewport" content="width=device-width, initial-scale=1.0">
      <title>Adoptly Database Diagnostic - XAMPP Localhost</title>
      <script src="../assets/vendor/tailwindcss.js"></script>
      <link href="../assets/vendor/fonts/fonts.css" rel="stylesheet">
    </head>
    <body class="bg-[#F8F9FA] text-[#1F1F1F] font-['Poppins',sans-serif] p-6 md:p-12">
      <div class="max-w-2xl mx-auto bg-white rounded-3xl p-8 border border-gray-200 shadow-xl">
        <div class="flex items-center gap-3 border-b border-gray-100 pb-5 mb-6">
          <div class="w-12 h-12 rounded-2xl bg-emerald-100 text-emerald-600 flex items-center justify-center text-2xl font-bold">✓</div>
          <div>
            <h1 class="text-xl font-bold text-gray-900">Database Connection Active</h1>
            <p class="text-xs text-emerald-600 font-semibold">Operational in XAMPP Localhost</p>
          </div>
        </div>

        <div class="space-y-4 text-sm">
          <div class="flex justify-between py-2 border-b border-gray-100">
            <span class="text-gray-500 font-medium">Database Driver:</span>
            <span class="font-bold text-gray-900 uppercase"><?= htmlspecialchars((string)$driver) ?> <?= $driver === 'mysql' ? '(XAMPP Localhost)' : '' ?></span>
          </div>
          <div class="flex justify-between py-2 border-b border-gray-100">
            <span class="text-gray-500 font-medium">Database Name:</span>
            <span class="font-bold text-gray-900">adoptly_db</span>
          </div>
          <div class="flex justify-between py-2 border-b border-gray-100">
            <span class="text-gray-500 font-medium">Registered User Accounts:</span>
            <span class="font-bold text-brand-coral text-base"><?= (int)$userCount ?></span>
          </div>
          <div class="flex justify-between py-2 border-b border-gray-100">
            <span class="text-gray-500 font-medium">Live Adoption Applications:</span>
            <span class="font-bold text-brand-coral text-base"><?= (int)$appCount ?></span>
          </div>
        </div>

        <div class="mt-8 pt-6 border-t border-gray-100 flex flex-wrap gap-3">
          <a href="http://localhost/phpmyadmin/index.php?route=/database/structure&db=adoptly_db" target="_blank" class="px-5 py-2.5 bg-orange-500 hover:bg-orange-600 text-white rounded-xl text-xs font-bold transition shadow-sm inline-flex items-center gap-2">
            <span>Open in phpMyAdmin</span> ↗
          </a>
          <a href="../Welcome_page.php" class="px-5 py-2.5 bg-gray-900 hover:bg-black text-white rounded-xl text-xs font-bold transition shadow-sm">
            Go to Adoptly Home
          </a>
          <a href="../admin/ADOPTION_REVIEW_V1.php" class="px-5 py-2.5 bg-[#E05A4F] hover:bg-[#c94b41] text-white rounded-xl text-xs font-bold transition shadow-sm">
            Go to Admin Review
          </a>
        </div>
      </div>
    </body>
    </html>
    <?php
    exit;
}

/**
 * Retrieve unified 4-slot gallery photos for a pet, prioritizing database customizations.
 */
function db_get_pet_gallery_photos(string $petName, ?array $dbListing = null): array
{
    $name = trim($petName);
    if ($name === '') {
        return [];
    }

    if ($dbListing === null) {
        $dbListing = db_get_pet_listing($name);
    }

    // 1. If explicit gallery_photos configured in database
    if ($dbListing && isset($dbListing['gallery_photos']) && $dbListing['gallery_photos'] !== null && $dbListing['gallery_photos'] !== '') {
        $raw = $dbListing['gallery_photos'];
        $decoded = is_array($raw) ? $raw : json_decode((string)$raw, true);
        if (is_array($decoded)) {
            $cleaned = [];
            foreach ($decoded as $item) {
                if (is_string($item) && trim($item) !== '') {
                    $cleaned[] = preg_replace('/^(?:\.\.\/)+/', '', trim($item));
                }
            }
            if (!empty($cleaned)) {
                return array_slice($cleaned, 0, 4);
            }
        }
    }

    // 2. Look for images in the pet's dedicated photo directory (case-insensitive & safe)
    $gallery = [];
    $targetFolderPetName = strcasecmp($name, 'Yenyen') === 0 ? 'Yinyin' : $name;
    $targetFolderSafe = trim(str_replace(['..', '/', '\\'], '', $targetFolderPetName));
    $rootDir = dirname(__DIR__);
    $breedBases = [
        $rootDir . '/photos/images/Cats',
        $rootDir . '/photos/images/Dogs',
        $rootDir . '/photos/images/Rabbits',
        $rootDir . '/photos/images/Birds',
        $rootDir . '/photos/images/Hamster',
    ];
    if ($targetFolderSafe !== '') {
        foreach ($breedBases as $bDir) {
            if (!is_dir($bDir)) continue;
            $subDirs = array_diff(scandir($bDir), ['.', '..']);
            foreach ($subDirs as $sDir) {
                $breedPath = $bDir . '/' . $sDir;
                if (!is_dir($breedPath)) continue;
                $petFolders = array_diff(scandir($breedPath), ['.', '..']);
                $candidateFolder = null;
                foreach ($petFolders as $pf) {
                    if (strcasecmp($pf, $targetFolderSafe) === 0 && is_dir($breedPath . '/' . $pf)) {
                        $candidateFolder = $breedPath . '/' . $pf;
                        break;
                    }
                }
                if ($candidateFolder !== null) {
                    $iterator = new RecursiveIteratorIterator(
                        new RecursiveDirectoryIterator($candidateFolder, FilesystemIterator::SKIP_DOTS)
                    );
                    $foundPhotos = [];
                    foreach ($iterator as $fileInfo) {
                        if ($fileInfo->isFile()) {
                            $ext = strtolower($fileInfo->getExtension());
                            if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                                $normRoot = str_replace('\\', '/', $rootDir);
                                $normFilePath = str_replace('\\', '/', $fileInfo->getPathname());
                                $rawRel = ltrim(str_replace($normRoot, '', $normFilePath), '/');
                                $foundPhotos[] = $rawRel;
                            }
                        }
                    }
                    sort($foundPhotos);
                    foreach ($foundPhotos as $relPhoto) {
                        if (!in_array($relPhoto, $gallery, true)) {
                            $gallery[] = $relPhoto;
                            if (count($gallery) >= 4) {
                                break 3;
                            }
                        }
                    }
                }
            }
        }
    }

    // 3. Fallback to main pet photo if no gallery folder found
    if (empty($gallery)) {
        $singlePhoto = !empty($dbListing['photo']) ? $dbListing['photo'] : db_resolve_pet_photo($name, false);
        if ($singlePhoto !== '') {
            $gallery[] = preg_replace('/^(?:\.\.\/)+/', '', $singlePhoto);
        }
    }

    return array_slice($gallery, 0, 4);
}

function db_get_adopted_pet_names(): array {
    $adopted = [];
    try {
        $pdo = db_get_connection();
        $stmt = $pdo->query("SELECT name FROM pet_listings WHERE LOWER(status) = 'adopted'");
        if ($stmt) {
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
                if (!empty($row['name'])) $adopted[] = trim($row['name']);
            }
        }
        $stmt2 = $pdo->query("SELECT DISTINCT pet_name FROM adoption_applications WHERE LOWER(COALESCE(status, '')) IN ('adopted', 'completed', 'finalized') AND LOWER(COALESCE(status_label, '')) NOT LIKE '%reject%' AND LOWER(COALESCE(status_label, '')) NOT LIKE '%withdraw%'");
        if ($stmt2) {
            while ($row = $stmt2->fetch(PDO::FETCH_ASSOC)) {
                if (!empty($row['pet_name'])) $adopted[] = trim($row['pet_name']);
            }
        }
    } catch (Throwable $e) {}
    return array_values(array_unique($adopted));
}


/**
 * Fetch all adoption applications that are NOT rejected.
 */
function db_get_non_rejected_applications(): array
{
    $pdo = db_get_connection();
    $sql = "SELECT * FROM adoption_applications
            WHERE LOWER(COALESCE(status, '')) NOT IN ('rejected', 'withdrawn') 
              AND LOWER(COALESCE(status_label, '')) NOT LIKE '%reject%'
              AND LOWER(COALESCE(status_label, '')) NOT LIKE '%withdraw%'
            ORDER BY COALESCE(finalized_at, updated_at, created_at) DESC, id DESC";
    $stmt = $pdo->query($sql);
    return $stmt ? ($stmt->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
}

/**
 * Save a user-uploaded document for a specific application & doc slot (gov_id, home_proof, home_photos, vet_ref).
 */
function db_save_application_document(int|string $appIdOrRef, string $userEmail, string $docKey, array $fileMeta): array
{
    $pdo = db_get_connection();
    $app = db_get_application($appIdOrRef);
    $cleanEmail = strtolower(trim($userEmail));
    if (!$app) {
        return ['success' => false, 'error' => 'Application not found'];
    }
    $ownerEmail = strtolower(trim((string)($app['user_email'] ?? ($app['email'] ?? ''))));
    if ($cleanEmail === '' || $ownerEmail === '' || $cleanEmail !== $ownerEmail) {
        return ['success' => false, 'error' => 'Unauthorized'];
    }
    $appStatusLow = strtolower(trim((string)($app['status'] ?? '')));
    if (in_array($appStatusLow, ['rejected', 'finalized', 'adopted', 'withdrawn'], true)) {
        return ['success' => false, 'error' => 'Cannot upload documents to a closed application'];
    }

    $formData = [];
    if (!empty($app['form_data'])) {
        $decoded = json_decode((string)$app['form_data'], true);
        if (is_array($decoded)) {
            $formData = $decoded;
        }
    }
    if (!isset($formData['uploaded_files']) || !is_array($formData['uploaded_files'])) {
        $formData['uploaded_files'] = [];
    }

    if ($docKey === 'home_photos') {
        $existingPhotos = $formData['uploaded_files']['home_photos'] ?? [];
        if (is_array($existingPhotos) && (isset($existingPhotos['url']) || isset($existingPhotos['path']))) {
            $existingPhotos = [$existingPhotos];
        } elseif (!is_array($existingPhotos)) {
            $existingPhotos = [];
        }
        $existingPhotos[] = $fileMeta;
        $formData['uploaded_files']['home_photos'] = array_values($existingPhotos);
    } else {
        $formData['uploaded_files'][$docKey] = $fileMeta;
        if ($docKey === 'gov_id') {
            $formData['uploaded_files']['valid_id'] = $fileMeta;
        }
    }

    if (!isset($formData['files_summary']) || !is_array($formData['files_summary'])) {
        $formData['files_summary'] = [];
    }
    $formData['files_summary'][$docKey] = $fileMeta['name'] ?? basename((string)($fileMeta['path'] ?? 'document'));

    if (!isset($formData['reviewed_documents']) || !is_array($formData['reviewed_documents'])) {
        $formData['reviewed_documents'] = [];
    }
    if (($formData['reviewed_documents'][$docKey]['status'] ?? '') === 'rejected') {
        $formData['reviewed_documents'][$docKey] = [
            'status' => 'pending_review',
            'admin' => '',
            'reviewed_at' => date('Y-m-d H:i:s'),
            'formatted_date' => date('M d, Y h:i A'),
        ];
    }
    unset($formData['doc_draft']);

    $submittedCount = 0;
    foreach (['gov_id', 'home_proof', 'home_photos', 'vet_ref'] as $checkKey) {
        if (!empty(db_get_application_uploaded_photos(array_merge($app, ['form_data' => json_encode($formData)]), $checkKey))) {
            $submittedCount++;
        }
    }
    $overallStatus = $submittedCount >= 4
        ? '4 of 4 Submitted (Ready for Verification)'
        : ($submittedCount . ' of 4 Submitted');

    $stmt = $pdo->prepare("UPDATE adoption_applications SET form_data = :form_data, documents_status = :doc_status, updated_at = CURRENT_TIMESTAMP WHERE id = :id");
    $stmt->execute([
        ':form_data' => json_encode($formData),
        ':doc_status' => $overallStatus,
        ':id' => (int)$app['id'],
    ]);

    $profileDocs = db_get_user_profile_data($cleanEmail ?: $ownerEmail)['adoption_documents'] ?? [];
    if (!is_array($profileDocs)) {
        $profileDocs = [];
    }
    $profileMap = [
        'gov_id' => 'government_id',
        'home_proof' => 'home_proof',
        'home_photos' => 'home_photos',
        'vet_ref' => 'vet_ref',
    ];
    $pKey = $profileMap[$docKey] ?? $docKey;
    if ($docKey === 'home_photos') {
        $cur = is_array($profileDocs['home_photos'] ?? null) ? $profileDocs['home_photos'] : [];
        $cur[] = $fileMeta;
        $profileDocs['home_photos'] = array_values($cur);
    } else {
        $profileDocs[$pKey] = $fileMeta;
        if ($docKey === 'home_proof') {
            $profileDocs['income_proof'] = $fileMeta;
        }
    }
    db_save_user_profile_section($cleanEmail ?: $ownerEmail, 'adoption_documents', $profileDocs);
    if (session_status() === PHP_SESSION_ACTIVE && strtolower(trim((string)($_SESSION['loggedInUser'] ?? ''))) === $ownerEmail) {
        $_SESSION['adoption_documents'] = $profileDocs;
        $_SESSION['adoption_documents_status'] = $overallStatus;
        if (!isset($_SESSION['adoptly']) || !is_array($_SESSION['adoptly'])) {
            $_SESSION['adoptly'] = [];
        }
        $_SESSION['adoptly']['uploaded_files'] = $formData['uploaded_files'];
    }

    return [
        'success' => true,
        'documents_status' => $overallStatus,
        'submitted_count' => $submittedCount,
        'file' => $fileMeta,
    ];
}

/**
 * Save document draft selection/note for an application.
 */
function db_save_document_draft(int|string $appIdOrRef, string $userEmail, array $draftData): bool
{
    $pdo = db_get_connection();
    $app = db_get_application($appIdOrRef);
    if (!$app) {
        return false;
    }
    $cleanEmail = strtolower(trim($userEmail));
    $ownerEmail = strtolower(trim((string)($app['user_email'] ?? ($app['email'] ?? ''))));
    if ($cleanEmail === '' || $ownerEmail === '' || $cleanEmail !== $ownerEmail) {
        return false;
    }
    $appStatusLow = strtolower(trim((string)($app['status'] ?? '')));
    if (in_array($appStatusLow, ['rejected', 'finalized', 'adopted', 'withdrawn'], true)) {
        return false;
    }

    $formData = [];
    if (!empty($app['form_data'])) {
        $decoded = json_decode((string)$app['form_data'], true);
        if (is_array($decoded)) {
            $formData = $decoded;
        }
    }
    $formData['doc_draft'] = [
        'doc_key' => (string)($draftData['doc_key'] ?? 'home_proof'),
        'classification' => (string)($draftData['classification'] ?? ''),
        'note' => (string)($draftData['note'] ?? ''),
        'saved_at' => date('Y-m-d H:i:s'),
    ];

    $stmt = $pdo->prepare("UPDATE adoption_applications SET form_data = :form_data, updated_at = CURRENT_TIMESTAMP WHERE id = :id");
    return $stmt->execute([
        ':form_data' => json_encode($formData),
        ':id' => (int)$app['id'],
    ]);
}

/**
 * Withdraw an adoption application on behalf of its owner.
 */
function db_withdraw_application(int|string $appIdOrRef, string $userEmail): bool
{
    $pdo = db_get_connection();
    $app = db_get_application($appIdOrRef);
    if (!$app) {
        return false;
    }
    $cleanEmail = strtolower(trim($userEmail));
    $ownerEmail = strtolower(trim((string)($app['user_email'] ?? ($app['email'] ?? ''))));
    if ($cleanEmail === '' || $ownerEmail === '' || $cleanEmail !== $ownerEmail) {
        return false;
    }
    $curStatus = strtolower(trim((string)($app['status'] ?? '')));
    if (in_array($curStatus, ['rejected', 'finalized', 'adopted', 'completed', 'withdrawn'], true)) {
        return false;
    }

    $stmt = $pdo->prepare("UPDATE adoption_applications SET tab_category = 'record_adoptions', stage = 4, status = 'withdrawn', status_label = 'Withdrawn by Adopter', finalized_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE id = :id");
    $ok = $stmt->execute([':id' => (int)$app['id']]);

    if ($ok) {
        db_sync_pet_status_for_application((string)($app['pet_name'] ?? ''), 'withdrawn', (int)$app['id']);
    }

    if ($ok && session_status() === PHP_SESSION_ACTIVE && strtolower(trim((string)($_SESSION['loggedInUser'] ?? ''))) === $ownerEmail) {
        $remaining = db_get_user_application($cleanEmail ?: $ownerEmail);
        if ($remaining) {
            $_SESSION['current_app_ref'] = $remaining['reference_id'];
            $_SESSION['target_pet'] = $remaining['pet_name'];
            $mapped = db_map_application_to_user_milestone($remaining);
            $_SESSION['adoption_milestone_stage'] = $mapped['stage'];
            $_SESSION['adoption_decision'] = $mapped['decision'];
        } else {
            unset($_SESSION['current_app_ref'], $_SESSION['target_pet'], $_SESSION['selected_app_ref']);
            $_SESSION['adoption_submitted'] = false;
            $_SESSION['adoption_milestone_stage'] = 0;
            $_SESSION['adoption_decision'] = 'pending';
            if (isset($_SESSION['adoptly'])) {
                $_SESSION['adoptly']['submitted'] = false;
                $_SESSION['adoptly']['page'] = 0;
            }
        }
    }

    return $ok;
}

/**
 * Find an application by applicant email/name and pet name (case-insensitive, safe for multi-app adopters).
 */
function db_find_application_by_adopter_or_pet(string $adopter, string $pet = '', ?string $email = null): ?array
{
    $pdo = db_get_connection();
    $adopter = strtolower(trim($adopter));
    $pet = strtolower(trim($pet));
    $email = strtolower(trim((string)$email));

    if ($email !== '' && $pet !== '') {
        $stmt = $pdo->prepare("SELECT * FROM adoption_applications WHERE (LOWER(TRIM(user_email)) = :em OR LOWER(TRIM(email)) = :em) AND LOWER(TRIM(pet_name)) = :pn ORDER BY id DESC LIMIT 1");
        $stmt->execute([':em' => $email, ':pn' => $pet]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) return $row;
    }

    if ($adopter !== '' && $pet !== '') {
        $stmt = $pdo->prepare("SELECT * FROM adoption_applications WHERE LOWER(TRIM(applicant_name)) = :an AND LOWER(TRIM(pet_name)) = :pn ORDER BY id DESC LIMIT 1");
        $stmt->execute([':an' => $adopter, ':pn' => $pet]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) return $row;
    }

    if ($email !== '') {
        $stmt = $pdo->prepare("SELECT * FROM adoption_applications WHERE LOWER(TRIM(user_email)) = :em OR LOWER(TRIM(email)) = :em ORDER BY id DESC LIMIT 1");
        $stmt->execute([':em' => $email]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) return $row;
    }

    if ($adopter !== '') {
        $stmt = $pdo->prepare("SELECT * FROM adoption_applications WHERE LOWER(TRIM(applicant_name)) = :an ORDER BY id DESC LIMIT 1");
        $stmt->execute([':an' => $adopter]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) return $row;
    }

    return null;
}

/**
 * Synchronizes an incompatible meet & greet session into application records as rejected.
 */
function db_sync_incompatible_meet_greet_to_records(array|string $sessionOrAdopter): bool
{
    $pdo = db_get_connection();
    $appId = is_array($sessionOrAdopter) ? (int)($sessionOrAdopter['app_id'] ?? 0) : 0;
    $adopterName = is_array($sessionOrAdopter) ? trim((string)($sessionOrAdopter['adopter_name'] ?? '')) : trim((string)$sessionOrAdopter);
    $petName = is_array($sessionOrAdopter) ? trim((string)($sessionOrAdopter['pet_name'] ?? '')) : '';
    $email = is_array($sessionOrAdopter) ? trim((string)($sessionOrAdopter['adopter_email'] ?? '')) : '';
    $phone = is_array($sessionOrAdopter) ? trim((string)($sessionOrAdopter['adopter_phone'] ?? '+63 917 555 0199')) : '+63 917 555 0199';

    if ($appId <= 0 && $adopterName === '' && $email === '') {
        return false;
    }

    $existing = ($appId > 0) ? db_get_application($appId) : null;
    if (!$existing) {
        $existing = db_find_application_by_adopter_or_pet($adopterName, $petName, $email);
    }
    $now = date('Y-m-d H:i:s');

    $verifiedStaff = null;
    $adminIdent = is_array($sessionOrAdopter)
        ? ($sessionOrAdopter['verified_admin_id'] ?? ($sessionOrAdopter['admin_id'] ?? ($sessionOrAdopter['admin_email'] ?? ($sessionOrAdopter['admin_name'] ?? ($existing['reviewer'] ?? '')))))
        : ($existing['reviewer'] ?? '');
    if (is_array($sessionOrAdopter) && $adminIdent !== '') {
        $verifiedStaff = db_get_verified_staff_by_identifier($adminIdent);
    }
    $resolvedStaff = $verifiedStaff
        ? db_resolve_verified_staff_meta((string)$verifiedStaff['email'])
        : db_resolve_verified_staff_meta(is_array($existing) ? (string)($existing['reviewer'] ?? '') : '');
    $reviewerName = $resolvedStaff['name'];
    $rejectionNote = is_array($sessionOrAdopter)
        ? trim((string)($sessionOrAdopter['rejection_note'] ?? ($sessionOrAdopter['counselor_notes'] ?? '')))
        : '';
    $rejectionPosition = is_array($sessionOrAdopter)
        ? trim((string)($sessionOrAdopter['admin_position'] ?? $resolvedStaff['position']))
        : $resolvedStaff['position'];
    $reasonCat = is_array($sessionOrAdopter)
        ? trim((string)($sessionOrAdopter['reason_category'] ?? 'Meet & Greet Evaluation'))
        : 'Meet & Greet Evaluation';
    $headline = is_array($sessionOrAdopter)
        ? trim((string)($sessionOrAdopter['headline'] ?? 'Flagged as Incompatible Match during Meet & Greet evaluation'))
        : 'Flagged as Incompatible Match during Meet & Greet evaluation';

    if ($existing) {
        if ($rejectionNote !== '') {
            $res = db_save_application_rejection((string)$existing['reference_id'], [
                'admin_identifier' => $resolvedStaff['id'] > 0 ? $resolvedStaff['id'] : $resolvedStaff['email'],
                'admin_position' => $rejectionPosition !== '' ? $rejectionPosition : $resolvedStaff['position'],
                'reason_category' => $reasonCat !== '' ? $reasonCat : 'Meet & Greet Evaluation',
                'headline' => $headline,
                'note' => $rejectionNote,
            ]);
            if (!empty($res['success'])) {
                return true;
            }
        }

        $uStmt = $pdo->prepare("UPDATE adoption_applications SET
            tab_category = 'record_adoptions',
            stage = 4,
            status = 'rejected',
            status_label = 'Application Rejected',
            reviewer = :reviewer,
            finalized_at = COALESCE(finalized_at, :now),
            updated_at = :now
            WHERE id = :id");
        $ok = $uStmt->execute([':reviewer' => $reviewerName, ':now' => $now, ':id' => $existing['id']]);
        if ($ok) {
            db_sync_pet_status_for_application((string)($existing['pet_name'] ?? $petName), 'rejected', (int)$existing['id']);
        }
        return $ok;
    } else {
        try {
            $refId = '#APP-' . strtoupper(bin2hex(random_bytes(4)));
        } catch (Throwable $_) {
            $refId = '#APP-' . strtoupper(substr(md5($adopterName . $petName . uniqid('', true)), 0, 8));
        }
        $petBreed = is_array($sessionOrAdopter) ? ($sessionOrAdopter['pet_breed'] ?? 'Companion') : 'Companion';
        $petType = is_array($sessionOrAdopter) ? ($sessionOrAdopter['pet_type'] ?? 'Pet') : 'Pet';
        $petId = is_array($sessionOrAdopter) ? ($sessionOrAdopter['pet_code'] ?? '#PET-' . rand(1000, 9999)) : '#PET-' . rand(1000, 9999);
        $photo = is_array($sessionOrAdopter) ? ($sessionOrAdopter['pet_photo'] ?? '') : '';
        $notes = $rejectionNote !== '' ? $rejectionNote : 'Incompatible Match during Meet & Greet session evaluation.';

        $iStmt = $pdo->prepare("INSERT INTO adoption_applications (
            user_email, reference_id, applicant_name, email, phone, location,
            pet_name, pet_type, pet_breed, pet_id, pet_photo, shelter_location,
            tab_category, stage, status, status_label, reviewer, sla_badge, sla_type,
            notes, finalized_at, created_at, updated_at
        ) VALUES (
            :email, :ref, :name, :email, :phone, 'Quezon City, Metro Manila',
            :pet, :pet_type, :pet_breed, :pet_id, :photo, 'Quezon City Shelter',
            'record_adoptions', 4, 'rejected', 'Application Rejected', :reviewer, 'Finalized', 'normal',
            :notes, :now, :now, :now
        )");
        $ok = $iStmt->execute([
            ':email' => $email ?: strtolower(str_replace(' ', '.', $adopterName)) . '@adoptly.ph',
            ':ref' => $refId,
            ':name' => $adopterName,
            ':phone' => $phone ?: '+63 917 555 0199',
            ':pet' => $petName ?: 'Rescue Pet',
            ':pet_type' => $petType,
            ':pet_breed' => $petBreed,
            ':pet_id' => $petId,
            ':photo' => $photo,
            ':reviewer' => $reviewerName,
            ':notes' => $notes,
            ':now' => $now,
        ]);
        if ($ok && $rejectionNote !== '') {
            db_save_application_rejection($refId, [
                'admin_identifier' => $resolvedStaff['id'] > 0 ? $resolvedStaff['id'] : $resolvedStaff['email'],
                'admin_position' => $rejectionPosition !== '' ? $rejectionPosition : $resolvedStaff['position'],
                'reason_category' => $reasonCat !== '' ? $reasonCat : 'Meet & Greet Evaluation',
                'headline' => $headline,
                'note' => $rejectionNote,
            ]);
        }
        return $ok;
    }
}

function db_is_user_verified(?string $email): bool
{
    $email = strtolower(trim((string)$email));
    if ($email === '') return false;
    try {
        $pdo = db_get_connection();
        $stmt = $pdo->prepare("SELECT id FROM users WHERE LOWER(TRIM(email)) = :em LIMIT 1");
        $stmt->execute([':em' => $email]);
        return (bool)$stmt->fetchColumn();
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * Ensures representative pipeline applications exist for verified users so operational stages
 * (Breaches, Pending holds, Covenants, and Pickups) are visible and functional across the portal.
 */
function db_ensure_verified_user_pipeline_applications(PDO $pdo): void
{
    // Disabled automatic mock seeding of #APP-1092..#APP-1095 so operational alerts reflect real DB state only.
    return;
}

/**
 * Formats seconds elapsed into concise human-readable text.
 */
function db_human_time_ago(int $seconds): string
{
    $seconds = max(0, $seconds);
    if ($seconds < 60) {
        return $seconds . 's ago';
    }
    if ($seconds < 3600) {
        return (int)floor($seconds / 60) . 'm ago';
    }
    if ($seconds < 86400) {
        return (int)floor($seconds / 3600) . 'h ago';
    }
    return (int)floor($seconds / 86400) . 'd ago';
}

/**
 * Fetches all live operational alerts from adoption_applications and persisted alert_states.
 */
function db_get_operational_alerts(): array
{
    $pdo = db_get_connection();

    $sql = "SELECT a.*, u.full_name AS verified_name, u.email AS verified_email 
            FROM adoption_applications a 
            LEFT JOIN users u ON LOWER(TRIM(a.user_email)) = LOWER(TRIM(u.email))
            WHERE LOWER(COALESCE(a.status, '')) NOT IN ('rejected', 'withdrawn')
            ORDER BY CASE 
                WHEN a.tab_category = 'review_applications' THEN 1
                WHEN a.tab_category = 'schedule_interviews' THEN 2
                WHEN a.tab_category = 'verify_documents' THEN 3
                ELSE 4
            END, a.id DESC";
    $stmt = $pdo->query($sql);
    $apps = $stmt ? $stmt->fetchAll(PDO::FETCH_ASSOC) : [];

    $alerts = [];
    $seenApps = [];
    $dbStates = db_get_alert_states();
    $readIds = $_SESSION['read_alerts'] ?? [];
    $resolvedIds = $_SESSION['resolved_alerts'] ?? [];

    foreach ($apps as $app) {
        $appId = (int)$app['id'];
        if (isset($seenApps[$appId])) {
            continue;
        }
        $seenApps[$appId] = true;

        $alertId = 'ALT-' . (1090 + $appId);
        $dbStateRow = $dbStates[$alertId] ?? null;
        $dbState = (string)($dbStateRow['state'] ?? '');
        $snoozedUntil = !empty($dbStateRow['snoozed_until']) ? strtotime((string)$dbStateRow['snoozed_until']) : false;

        // If snooze timer expired, treat alert as active unread again
        if ($dbState === 'snoozed' && $snoozedUntil !== false && $snoozedUntil <= time()) {
            $dbState = 'unread';
        }

        $isSessionResolved = isset($resolvedIds[$alertId]) || in_array($alertId, $resolvedIds, true);
        if ($dbState === 'resolved' || $isSessionResolved) {
            continue;
        }

        $petName = $app['pet_name'] ?? 'Pet';
        $applicantName = $app['verified_name'] ?: ($app['applicant_name'] ?? 'Applicant');
        $applicantEmail = $app['verified_email'] ?: ($app['email'] ?: $app['user_email']);
        $applicantPhone = $app['phone'] ?: '+63 917 555 0199';

        $createdTs = !empty($app['created_at']) ? (strtotime((string)$app['created_at']) ?: time()) : time();
        $updatedTs = !empty($app['updated_at']) ? (strtotime((string)$app['updated_at']) ?: $createdTs) : $createdTs;
        $ageSec = max(0, time() - $createdTs);
        $recentSec = max(0, time() - $updatedTs);
        $tab = $app['tab_category'] ?? '';
        $stage = (int)($app['stage'] ?? 1);
        $status = strtolower((string)($app['status'] ?? ''));
        $isFinalized = in_array($status, ['finalized', 'adopted', 'completed'], true);

        $petMeta = ($app['pet_breed'] ?: $app['pet_type']) . ' (' . ($app['pet_type'] ?: 'Pet') . ' ' . ($app['pet_id'] ?: '#P-' . $appId) . ')';
        $petBay = !empty($app['shelter_location']) && stripos($app['shelter_location'], 'Austin') === false
            ? $app['shelter_location']
            : 'Quezon City Shelter Main Bay';
        if ($petName === 'Bella') $petBay = 'Quezon City Shelter • Bay C-14';
        elseif ($petName === 'Barnaby') $petBay = 'Quezon City Shelter • Play Yard B';
        elseif ($petName === 'Marley') $petBay = 'Quezon City Shelter • Bay A-03';
        elseif ($petName === 'Luna') $petBay = 'Quezon City Shelter • Bay B-08';
        elseif ($petName === 'Polly') $petBay = 'Quezon City Shelter • Bay #2';

        $isSessionRead = isset($readIds[$alertId]) || in_array($alertId, $readIds, true);
        $isUnread = !in_array($dbState, ['read', 'snoozed', 'assigned'], true) && !$isSessionRead;
        $alertStatus = ($dbState === 'snoozed') ? 'snoozed' : ($dbState === 'assigned' ? 'assigned' : ($isUnread ? 'unread' : 'read'));
        $assignedTo = !empty($dbStateRow['assigned_to']) ? $dbStateRow['assigned_to'] : ($app['reviewer'] ?? '');
        $adopterSig = db_get_adopter_signature($app);

        if ($tab === 'review_applications' || ($stage === 1 && !$isFinalized)) {
            $isOverdue = ($ageSec > 48 * 3600) || (($app['sla_type'] ?? '') === 'breached');
            $overdueSec = max(0, $ageSec - 48 * 3600);
            $overdueFormatted = $overdueSec > 0
                ? ((int)floor($overdueSec / 3600) . 'h ' . (int)floor(($overdueSec % 3600) / 60) . 'm')
                : '0m';

            $alerts[] = [
                'id' => $alertId,
                'app_id' => $appId,
                'type' => 'sla_breach',
                'category_label' => $isOverdue ? 'Urgent SLA Breach' : 'Application Review',
                'severity' => $isOverdue ? 'critical' : 'warning',
                'time_ago' => $isOverdue ? ($overdueFormatted . ' overdue') : db_human_time_ago($ageSec),
                'pet_name' => $petName,
                'pet_meta' => $petMeta,
                'pet_bay' => $petBay,
                'applicant_name' => $applicantName,
                'applicant_email' => $applicantEmail,
                'applicant_phone' => $applicantPhone,
                'stage' => 'Application Review',
                'sla_status' => $isOverdue ? ("Breached by {$overdueFormatted} (>48h limit)") : 'In Review (<48h limit)',
                'details' => "Application dossier pending committee sign-off for {$petName}.",
                'status' => $alertStatus,
                'assigned_to' => $assignedTo,
                'primary_action' => 'Review Application Now',
                'action_link' => "ADOPTION_REVIEW_V1.php?tab=review_applications&app_id={$appId}",
            ];
        } elseif ($tab === 'verify_documents' || $stage === 2) {
            $alerts[] = [
                'id' => $alertId,
                'app_id' => $appId,
                'type' => 'doc_verification',
                'category_label' => 'Document Verification',
                'severity' => 'neutral',
                'time_ago' => db_human_time_ago($recentSec),
                'pet_name' => $petName,
                'pet_meta' => $petMeta,
                'pet_bay' => $petBay,
                'applicant_name' => $applicantName,
                'applicant_email' => $applicantEmail,
                'applicant_phone' => $applicantPhone,
                'stage' => 'Landlord & ID Verification',
                'sla_status' => 'Upload Received • Pending Inspection',
                'details' => "Government ID and home environment documents submitted by {$applicantName}. Ready for staff inspection.",
                'status' => $alertStatus,
                'assigned_to' => $assignedTo,
                'primary_action' => 'Inspect Documents',
                'action_link' => "ADOPTION_REVIEW_V1.php?tab=verify_documents&app_id={$appId}",
            ];
        } elseif ($tab === 'schedule_interviews' || $stage === 3) {
            if (!empty($adopterSig) || $status === 'approved') {
                $alerts[] = [
                    'id' => $alertId,
                    'app_id' => $appId,
                    'type' => 'pending_contract',
                    'category_label' => 'Pending Countersign',
                    'severity' => 'info',
                    'time_ago' => db_human_time_ago($recentSec),
                    'pet_name' => $petName,
                    'pet_meta' => $petMeta,
                    'pet_bay' => $petBay,
                    'applicant_name' => $applicantName,
                    'applicant_email' => $applicantEmail,
                    'applicant_phone' => $applicantPhone,
                    'stage' => 'Adoption Contract',
                    'sla_status' => 'Adopter Signed • Awaiting Shelter Rep',
                    'details' => "Master adoption agreement signed by {$applicantName}. Awaiting shelter supervisor countersignature.",
                    'status' => $alertStatus,
                    'assigned_to' => $assignedTo,
                    'primary_action' => 'Countersign Contract',
                    'action_link' => "Adoption_Contracts.php?app_id={$appId}",
                ];
            } else {
                $alerts[] = [
                    'id' => $alertId,
                    'app_id' => $appId,
                    'type' => 'meet_greet',
                    'category_label' => 'Meet & Greet Request',
                    'severity' => 'warning',
                    'time_ago' => db_human_time_ago($recentSec),
                    'pet_name' => $petName,
                    'pet_meta' => $petMeta,
                    'pet_bay' => $petBay,
                    'applicant_name' => $applicantName,
                    'applicant_email' => $applicantEmail,
                    'applicant_phone' => $applicantPhone,
                    'stage' => 'Virtual Meet & Greet',
                    'sla_status' => 'Requires Slot Lock (<6h)',
                    'details' => "Applicant {$applicantName} is ready for a Meet & Greet interview session for {$petName}.",
                    'status' => $alertStatus,
                    'assigned_to' => $assignedTo,
                    'primary_action' => 'Confirm & Open Room',
                    'action_link' => "Meet_and_Greet_V1.php?app_id={$appId}&pet=" . urlencode($petName),
                ];
            }
        } elseif ($tab === 'record_adoptions' || $stage === 4 || $isFinalized) {
            $alerts[] = [
                'id' => $alertId,
                'app_id' => $appId,
                'type' => 'ready_handover',
                'category_label' => $isFinalized ? 'Handover Finalized' : 'Ready for Handover',
                'severity' => 'success',
                'time_ago' => db_human_time_ago($recentSec),
                'pet_name' => $petName,
                'pet_meta' => $petMeta,
                'pet_bay' => $petBay,
                'applicant_name' => $applicantName,
                'applicant_email' => $applicantEmail,
                'applicant_phone' => $applicantPhone,
                'stage' => 'Facility Pickup',
                'sla_status' => $isFinalized ? 'Custody Transferred & Finalized' : 'Fee Settled & Health Cleared',
                'details' => $isFinalized
                    ? "Custody transfer confirmed for {$petName} to {$applicantName}."
                    : "Adoption fee settled via GCash/Bank Transfer reference. Ready for handover at {$petBay}.",
                'status' => $alertStatus,
                'assigned_to' => $assignedTo,
                'primary_action' => $isFinalized ? 'View Finalized Record' : 'Generate Release Pass',
                'action_link' => "READY_FOR_ADOPTION_V1.php?app_id={$appId}",
            ];
        }
    }

    // Surface pending adopter password-reset requests needing Admin 6-digit verification code
    try {
        $pwrStmt = $pdo->query("SELECT * FROM password_reset_requests WHERE status = 'pending' ORDER BY id DESC");
        $pwrRows = $pwrStmt ? $pwrStmt->fetchAll(PDO::FETCH_ASSOC) : [];
        foreach ($pwrRows as $pwr) {
            $pwrId = (int)($pwr['id'] ?? 0);
            if ($pwrId <= 0) continue;
            $alertId = 'PWR-' . $pwrId;
            $dbStateRow = $dbStates[$alertId] ?? null;
            $dbState = (string)($dbStateRow['state'] ?? '');
            $isSessionResolved = isset($resolvedIds[$alertId]) || in_array($alertId, $resolvedIds, true);
            if ($dbState === 'resolved' || $isSessionResolved) continue;

            $createdTs = !empty($pwr['created_at']) ? (strtotime((string)$pwr['created_at']) ?: time()) : time();
            $ageSec = max(0, time() - $createdTs);
            $isSessionRead = isset($readIds[$alertId]) || in_array($alertId, $readIds, true);
            $isUnread = !in_array($dbState, ['read', 'snoozed', 'assigned'], true) && !$isSessionRead;
            $alertStatus = ($dbState === 'snoozed') ? 'snoozed' : ($dbState === 'assigned' ? 'assigned' : ($isUnread ? 'unread' : 'read'));
            $uName = trim((string)($pwr['user_name'] ?? '')) ?: 'Adoptly Member';
            $uEmail = strtolower(trim((string)($pwr['user_email'] ?? '')));
            $reasonTxt = trim((string)($pwr['reason'] ?? ''));

            array_unshift($alerts, [
                'id' => $alertId,
                'app_id' => 0,
                'type' => 'doc_verification',
                'category_label' => 'Password Reset Request',
                'severity' => 'critical',
                'time_ago' => db_human_time_ago($ageSec),
                'pet_name' => 'Account Recovery',
                'pet_meta' => 'Adopter Password Reset (#' . $pwrId . ')',
                'pet_bay' => 'Quezon City HQ Security Desk',
                'applicant_name' => $uName,
                'applicant_email' => $uEmail,
                'applicant_phone' => 'Adopter Login Portal',
                'stage' => 'Admin Verification',
                'sla_status' => 'Awaiting Admin 6-Digit Reset Code',
                'details' => $uName . ' (' . $uEmail . ') requested a password reset code.' . ($reasonTxt !== '' ? ' Note: ' . $reasonTxt : ''),
                'status' => $alertStatus,
                'assigned_to' => !empty($dbStateRow['assigned_to']) ? $dbStateRow['assigned_to'] : '',
                'primary_action' => 'Verify & Issue 6-Digit Code',
                'action_link' => 'Adopters_and_User_Management_V1.php?q=' . rawurlencode($uEmail) . '#password-resets',
            ]);
        }
    } catch (Throwable $_) {}

    return $alerts;
}

/**
 * Returns counts of alerts by triage category.
 */
function db_get_operational_alert_counts(): array
{
    $alerts = db_get_operational_alerts();
    $counts = [
        'total' => count($alerts),
        'sla_breach' => 0,
        'meet_greet' => 0,
        'pending_contract' => 0,
        'ready_handover' => 0,
        'doc_verification' => 0,
    ];
    foreach ($alerts as $a) {
        $t = $a['type'] ?? '';
        if (isset($counts[$t])) {
            $counts[$t]++;
        }
    }
    return $counts;
}

/**
 * Format fee/currency value cleanly in Philippine Pesos (₱).
 */
function db_format_peso(string|int|float $amount): string
{
    if (is_string($amount)) {
        $trim = trim($amount);
        if ($trim === '' || strcasecmp($trim, 'free') === 0) {
            return '₱0.00';
        }
        $cleanNum = (float)preg_replace('/[^0-9.]/', '', $trim);
        return '₱' . number_format($cleanNum, 2);
    }
    return '₱' . number_format((float)$amount, 2);
}

/**
 * Normalize legacy US/empty locations into Philippine city/shelter locations.
 */
function db_normalize_ph_location(?string $loc): string
{
    $loc = trim((string)$loc);
    if ($loc === '') {
        return 'Quezon City, Metro Manila';
    }
    if (stripos($loc, 'Austin Animal Center') !== false) {
        return 'Quezon City Shelter';
    }
    if (preg_match('/Austin,\s*TX|Sedalia,\s*MO|Warrensburg,\s*MO|Green Ridge,\s*MO|Lee\'s Summit,\s*MO/i', $loc)) {
        return str_ireplace(
            ['Austin, TX', 'Sedalia, MO', 'Warrensburg, MO', 'Green Ridge, MO', "Lee's Summit, MO"],
            ['Quezon City, Metro Manila', 'Makati, Metro Manila', 'Taguig, Metro Manila', 'Pasig, Metro Manila', 'Cebu City, Cebu'],
            $loc
        );
    }
    return $loc;
}

/**
 * Read a user's decoded profile_json map safely.
 */
function db_get_user_profile_data(string $email): array
{
    $user = db_get_user($email);
    if (!$user || empty($user['profile_json'])) {
        return [];
    }
    $decoded = json_decode((string)$user['profile_json'], true);
    return is_array($decoded) ? $decoded : [];
}

/**
 * Persist a specific named section (e.g. adoption_information, household_information,
 * adoption_documents, security_settings, favorites) into users.profile_json without overwriting other sections.
 */
function db_save_user_profile_section(string $email, string $section, mixed $data): bool
{
    $email = strtolower(trim($email));
    if ($email === '') {
        return false;
    }
    $pdo = db_get_connection();
    $user = db_get_user($email);
    if (!$user) {
        return false;
    }
    $profile = db_get_user_profile_data($email);
    $profile[$section] = $data;
    $stmt = $pdo->prepare("UPDATE users SET profile_json = :pj WHERE email = :em");
    return $stmt->execute([':pj' => json_encode($profile), ':em' => $email]);
}

/**
 * Update a user's password hash safely in the users table.
 */
function db_update_user_password(string $email, string $newPassword): bool
{
    $email = strtolower(trim($email));
    if ($email === '' || $newPassword === '') {
        return false;
    }
    $pdo = db_get_connection();
    $hash = password_hash($newPassword, PASSWORD_DEFAULT);
    $stmt = $pdo->prepare("UPDATE users SET password_hash = :hash WHERE email = :em");
    return $stmt->execute([':hash' => $hash, ':em' => $email]);
}

/**
 * Retrieve all registered adopters with aggregated adoption application stats for Admin portal.
 */
function db_get_all_users_with_stats(): array
{
    $pdo = db_get_connection();
    $users = $pdo->query("SELECT id, email, full_name, profile_json, created_at FROM users ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $apps = $pdo->query("SELECT id, user_email, email, reference_id, applicant_name, phone, location, pet_name, status, status_label, stage, created_at FROM adoption_applications ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $appsByEmail = [];
    foreach ($apps as $a) {
        $k1 = strtolower(trim((string)($a['user_email'] ?? '')));
        $k2 = strtolower(trim((string)($a['email'] ?? '')));
        if ($k1 !== '') $appsByEmail[$k1][] = $a;
        if ($k2 !== '' && $k2 !== $k1) $appsByEmail[$k2][] = $a;
    }

    $result = [];
    foreach ($users as $u) {
        $em = strtolower(trim((string)$u['email']));
        $prof = !empty($u['profile_json']) ? json_decode((string)$u['profile_json'], true) : [];
        if (!is_array($prof)) $prof = [];
        $userApps = $appsByEmail[$em] ?? [];
        $latestApp = $userApps[0] ?? null;

        $audit = is_array($prof['admin_audit'] ?? null) ? $prof['admin_audit'] : [];
        $verStatus = strtolower(trim((string)($audit['verification_status'] ?? '')));
        $isFraud = ($verStatus === 'fraud');
        $isBanned = $isFraud || (!empty($prof['account_status']) && strtolower((string)$prof['account_status']) === 'suspended');
        $phone = trim((string)($prof['phone'] ?? ($latestApp['phone'] ?? '')));
        $address = trim((string)($prof['address'] ?? ($latestApp['location'] ?? '')));
        $docs = $prof['adoption_documents'] ?? [];
        $isIdVerified = ($verStatus === 'verified') || (!empty($docs['government_id']) && !$isFraud);

        $result[] = [
            'id' => (int)$u['id'],
            'user_code' => '#USR-' . str_pad((string)$u['id'], 4, '0', STR_PAD_LEFT),
            'full_name' => $u['full_name'] ?: ($latestApp['applicant_name'] ?? 'Adoptly Member'),
            'email' => $u['email'],
            'phone' => $phone,
            'location' => $address !== '' ? db_normalize_ph_location($address) : '',
            'created_at' => $u['created_at'],
            'app_count' => count($userApps),
            'latest_app' => $latestApp,
            'apps' => $userApps,
            'id_verified' => $isIdVerified,
            'account_status' => $isFraud ? 'Banned' : ($isBanned ? 'Suspended' : 'Active'),
        ];
    }
    return $result;
}

/**
 * Seed default Philippine staff accounts into staff_accounts when empty.
 */
function db_ensure_default_staff_accounts(PDO $pdo): void
{
    try {
        $count = (int)$pdo->query("SELECT COUNT(*) FROM staff_accounts")->fetchColumn();
        if ($count > 0) {
            return;
        }
        $defaultHash = password_hash('adoptly2026', PASSWORD_DEFAULT);
        $seeds = [
            [
                'username' => 'spmatienzo',
                'full_name' => 'Sean Matienzo',
                'email' => 'spmatienzo@adoptly.ph',
                'phone' => '+63 917 555 0101',
                'role_level' => 'Super Admin',
                'shelter_hub' => 'Quezon City Shelter Hub',
                'status' => 'active',
                'permissions' => json_encode(['all_modules' => true, 'manage_staff' => true, 'approve_contracts' => true, 'vet_clearance' => true]),
            ],
            [
                'username' => 'mreyes',
                'full_name' => 'Marco Reyes',
                'email' => 'mreyes@adoptly.ph',
                'phone' => '+63 918 555 0142',
                'role_level' => 'Adoption Coordinator',
                'shelter_hub' => 'Makati Care Hub',
                'status' => 'active',
                'permissions' => json_encode(['review_applications' => true, 'schedule_interviews' => true, 'approve_contracts' => true]),
            ],
            [
                'username' => 'dr.santos',
                'full_name' => 'Dr. Elena Santos',
                'email' => 'dr.santos@adoptly.ph',
                'phone' => '+63 919 555 0188',
                'role_level' => 'Shelter Veterinarian',
                'shelter_hub' => 'Manila Veterinary Wing',
                'status' => 'active',
                'permissions' => json_encode(['intake_health' => true, 'vet_clearance' => true]),
            ],
            [
                'username' => 'kcruz',
                'full_name' => 'Katrina Cruz',
                'email' => 'kcruz@adoptly.ph',
                'phone' => '+63 920 555 0164',
                'role_level' => 'Adoption Counselor',
                'shelter_hub' => 'BGC Intake Center',
                'status' => 'active',
                'permissions' => json_encode(['review_applications' => true, 'schedule_interviews' => true]),
            ],
        ];
        $stmt = $pdo->prepare("INSERT INTO staff_accounts (username, full_name, email, phone, role_level, shelter_hub, status, password_hash, permissions_json) VALUES (:u, :fn, :em, :ph, :rl, :hub, :st, :pw, :perm)");
        foreach ($seeds as $s) {
            $stmt->execute([
                ':u' => $s['username'],
                ':fn' => $s['full_name'],
                ':em' => $s['email'],
                ':ph' => $s['phone'],
                ':rl' => $s['role_level'],
                ':hub' => $s['shelter_hub'],
                ':st' => $s['status'],
                ':pw' => $defaultHash,
                ':perm' => $s['permissions'],
            ]);
        }
    } catch (Throwable $e) {
        // Ignore if mid-migration
    }
}

/**
 * Retrieve all staff accounts ordered by id ASC.
 */
function db_get_staff_accounts(): array
{
    $pdo = db_get_connection();
    return $pdo->query("SELECT * FROM staff_accounts ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

/**
 * Find staff account by username or email.
 */
function db_get_staff_by_identifier(string $identifier): ?array
{
    $ident = strtolower(trim($identifier));
    if ($ident === '') return null;
    $pdo = db_get_connection();
    $stmt = $pdo->prepare("SELECT * FROM staff_accounts WHERE LOWER(username) = :id OR LOWER(email) = :id LIMIT 1");
    $stmt->execute([':id' => $ident]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

/**
 * Verify staff username/email and password, updating last_login on success.
 */
function db_authenticate_staff(string $identifier, string $password): ?array
{
    $staff = db_get_staff_by_identifier($identifier);
    if (!$staff || strtolower(trim((string)($staff['status'] ?? ''))) !== 'active') {
        return null;
    }
    if (empty($staff['password_hash']) || !password_verify($password, (string)$staff['password_hash'])) {
        return null;
    }
    $pdo = db_get_connection();
    $pdo->prepare("UPDATE staff_accounts SET last_login = CURRENT_TIMESTAMP WHERE id = :id")->execute([':id' => $staff['id']]);
    if (function_exists('db_log_staff_audit')) {
        db_log_staff_audit([
            'staff_id' => (int)($staff['id'] ?? 0),
            'staff_email' => (string)($staff['email'] ?? ''),
            'staff_name' => (string)($staff['full_name'] ?? ''),
            'action_type' => 'login',
            'target_ref' => '#AUTH-LOGIN',
            'summary' => 'Authenticated admin session on Adoptly PH Console',
            'actor_name' => (string)($staff['full_name'] ?? ''),
            'actor_email' => (string)($staff['email'] ?? ''),
        ]);
    }
    return $staff;
}

/**
 * Retrieve strictly verified (active) staff/admin accounts only.
 */
function db_get_verified_staff_accounts(): array
{
    $pdo = db_get_connection();
    $rows = $pdo->query("SELECT * FROM staff_accounts WHERE LOWER(TRIM(COALESCE(status, ''))) = 'active' ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    return $rows;
}

/**
 * Look up a strictly verified (active) staff/admin by numeric ID, username, email, or full name.
 * Returns null if the account is suspended or does not exist in staff_accounts.
 */
function db_get_verified_staff_by_identifier(int|string $identifier): ?array
{
    $raw = trim((string)$identifier);
    if ($raw === '') {
        return null;
    }
    $pdo = db_get_connection();
    if (ctype_digit($raw)) {
        $stmt = $pdo->prepare("SELECT * FROM staff_accounts WHERE id = :id AND LOWER(TRIM(COALESCE(status, ''))) = 'active' LIMIT 1");
        $stmt->execute([':id' => (int)$raw]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            return $row;
        }
    }
    $identLower = strtolower($raw);
    $stmt = $pdo->prepare("SELECT * FROM staff_accounts WHERE (LOWER(TRIM(username)) = :id OR LOWER(TRIM(email)) = :id OR LOWER(TRIM(full_name)) = :id) AND LOWER(TRIM(COALESCE(status, ''))) = 'active' LIMIT 1");
    $stmt->execute([':id' => $identLower]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

/**
 * Resolve canonical metadata for a verified active administrator/staff member.
 * Unverified, suspended, or legacy placeholder names fall back strictly to a verified active account.
 */
function db_resolve_verified_staff_meta(?string $preferredIdentifier = null): array
{
    $row = ($preferredIdentifier !== null && trim($preferredIdentifier) !== '')
        ? db_get_verified_staff_by_identifier($preferredIdentifier)
        : null;

    if (!$row) {
        $verifiedList = db_get_verified_staff_accounts();
        foreach ($verifiedList as $cand) {
            $rLow = strtolower(trim((string)($cand['role_level'] ?? '')));
            if (str_contains($rLow, 'coordinator') || str_contains($rLow, 'screener') || str_contains($rLow, 'counselor')) {
                $row = $cand;
                break;
            }
        }
        if (!$row && !empty($verifiedList)) {
            $row = $verifiedList[0];
        }
    }

    if ($row) {
        $name = trim((string)($row['full_name'] ?? 'Adoptly Verified Admin'));
        $parts = preg_split('/\s+/', preg_replace('/[^A-Za-z\s]/', '', $name)) ?: ['V', 'A'];
        $initials = strtoupper(substr($parts[0] ?? 'V', 0, 1) . substr($parts[1] ?? ($parts[0] ?? 'A'), 0, 1));
        if ($initials === '') {
            $initials = 'VA';
        }
        return [
            'id' => (int)($row['id'] ?? 0),
            'username' => trim((string)($row['username'] ?? '')),
            'email' => trim((string)($row['email'] ?? '')),
            'name' => $name,
            'position' => trim((string)($row['role_level'] ?? 'Adoption Coordinator')),
            'hub' => trim((string)($row['shelter_hub'] ?? 'Quezon City Shelter Hub')),
            'initials' => $initials,
            'verified' => true,
        ];
    }

    return [
        'id' => 0,
        'username' => 'spmatienzo',
        'email' => 'spmatienzo@adoptly.ph',
        'name' => 'Sean Matienzo',
        'position' => 'Super Admin',
        'hub' => 'Quezon City Shelter Hub',
        'initials' => 'SM',
        'verified' => true,
    ];
}

/**
 * Save a personalized rejection decision and verified admin attribution on an application.
 * Rejects any attempt to attribute a note to an unverified/suspended/non-existent admin.
 */
function db_save_application_rejection(int|string $appIdentifier, array $payload): array
{
    $pdo = db_get_connection();
    $app = db_get_application((string)$appIdentifier) ?: db_get_user_application((string)$appIdentifier);
    if (!$app) {
        return ['success' => false, 'error' => 'Target application could not be found.'];
    }

    $adminLookup = $payload['admin_identifier'] ?? $payload['verified_admin_id'] ?? $payload['admin_id'] ?? $payload['admin_email'] ?? '';
    $verifiedStaff = ($adminLookup !== '' && $adminLookup !== null)
        ? db_get_verified_staff_by_identifier($adminLookup)
        : null;
    if (!$verifiedStaff) {
        return [
            'success' => false,
            'error' => 'Only verified active administrators from the staff registry can reject or sign a rejection note.',
        ];
    }

    $note = trim((string)($payload['note'] ?? ''));
    if ($note === '') {
        return [
            'success' => false,
            'error' => 'Please write a personalized note explaining the decision for this applicant.',
        ];
    }

    $verifiedName = trim((string)$verifiedStaff['full_name']);
    $verifiedPosition = trim((string)($payload['admin_position'] ?? ''));
    if ($verifiedPosition === '') {
        $verifiedPosition = trim((string)($verifiedStaff['role_level'] ?? 'Adoption Coordinator'));
    }
    $verifiedHub = trim((string)($verifiedStaff['shelter_hub'] ?? 'Quezon City Shelter Hub'));
    $reasonCategory = trim((string)($payload['reason_category'] ?? 'Pet & Household Compatibility'));
    if ($reasonCategory === '') {
        $reasonCategory = 'Pet & Household Compatibility';
    }
    $headline = trim((string)($payload['headline'] ?? ''));
    if ($headline === '') {
        $headline = 'Application reviewed by ' . $verifiedName . ' (' . $verifiedPosition . ').';
    }

    $formData = [];
    if (!empty($app['form_data'])) {
        $decoded = is_array($app['form_data']) ? $app['form_data'] : json_decode((string)$app['form_data'], true);
        if (is_array($decoded)) {
            $formData = $decoded;
        }
    }

    $feedback = [
        'reason_category' => $reasonCategory,
        'headline' => $headline,
        'note' => $note,
        'admin_id' => (int)$verifiedStaff['id'],
        'admin_username' => trim((string)($verifiedStaff['username'] ?? '')),
        'admin_email' => trim((string)($verifiedStaff['email'] ?? '')),
        'admin_name' => $verifiedName,
        'admin_position' => $verifiedPosition,
        'admin_hub' => $verifiedHub,
        'admin_verified' => true,
        'is_customized' => true,
        'updated_at' => date('M d, Y g:i A') . ' PHT',
    ];
    $formData['rejection_feedback'] = $feedback;

    $stmt = $pdo->prepare("UPDATE adoption_applications SET
        tab_category = 'record_adoptions',
        stage = 4,
        status = 'rejected',
        status_label = 'Application Rejected',
        reviewer = :reviewer,
        form_data = :form_data,
        finalized_at = COALESCE(finalized_at, CURRENT_TIMESTAMP),
        updated_at = CURRENT_TIMESTAMP
        WHERE id = :id");
    $ok = $stmt->execute([
        ':reviewer' => $verifiedName,
        ':form_data' => json_encode($formData, JSON_UNESCAPED_UNICODE),
        ':id' => (int)$app['id'],
    ]);

    return [
        'success' => $ok,
        'error' => $ok ? '' : 'Database update failed while saving rejection details.',
        'rejection_feedback' => $feedback,
    ];
}

/**
 * Retrieve normalized rejection note and verified admin author details for an application.
 * Guarantees only verified active staff accounts are ever attributed.
 */
function db_get_application_rejection_data(array $app): array
{
    $formData = [];
    if (!empty($app['form_data'])) {
        $decoded = is_array($app['form_data']) ? $app['form_data'] : json_decode((string)$app['form_data'], true);
        if (is_array($decoded)) {
            $formData = $decoded;
        }
    }

    $rawFb = is_array($formData['rejection_feedback'] ?? null) ? $formData['rejection_feedback'] : [];
    $note = trim((string)($rawFb['note'] ?? ''));

    // Strictly verify stored admin identity against active staff_accounts
    $staffRow = null;
    foreach (['admin_id', 'admin_email', 'admin_username', 'admin_name'] as $k) {
        if (!empty($rawFb[$k])) {
            $staffRow = db_get_verified_staff_by_identifier($rawFb[$k]);
            if ($staffRow) {
                break;
            }
        }
    }
    if (!$staffRow && !empty($app['reviewer'])) {
        $staffRow = db_get_verified_staff_by_identifier((string)$app['reviewer']);
    }

    if ($staffRow) {
        $adminMeta = db_resolve_verified_staff_meta((string)$staffRow['email']);
        $savedPosition = trim((string)($rawFb['admin_position'] ?? ''));
        if ($savedPosition !== '') {
            $adminMeta['position'] = $savedPosition;
        }
    } else {
        $adminMeta = db_resolve_verified_staff_meta(null);
    }

    $petName = trim((string)($app['pet_name'] ?? 'your chosen rescue')) ?: 'your chosen rescue';
    $firstName = trim(explode(' ', trim((string)($app['applicant_name'] ?? 'Applicant')))[0]) ?: 'Adopter';
    $hasCustomNote = ($note !== '');
    if (!$hasCustomNote) {
        $note = "{$firstName}, thank you for taking the time to apply for {$petName}. After careful review by our verified shelter team, we are unable to move forward with this specific match at this time. Your account remains active and verified—please feel free to review other companions suited to your home environment.";
    }

    $reasonCategory = trim((string)($rawFb['reason_category'] ?? 'Shelter Screening Review')) ?: 'Shelter Screening Review';
    $headline = trim((string)($rawFb['headline'] ?? ''));
    if ($headline === '') {
        $headline = $hasCustomNote
            ? "Application reviewed by {$adminMeta['name']} ({$adminMeta['position']})."
            : "Shelter committee screening concluded for {$petName}.";
    }

    $updatedAt = trim((string)($rawFb['updated_at'] ?? ''));
    if ($updatedAt === '' && !empty($app['finalized_at'] ?? $app['updated_at'])) {
        $ts = strtotime((string)($app['finalized_at'] ?: $app['updated_at']));
        if ($ts !== false) {
            $updatedAt = date('M d, Y g:i A', $ts) . ' PHT';
        }
    }

    return [
        'has_custom_note' => $hasCustomNote,
        'reason_category' => $reasonCategory,
        'headline' => $headline,
        'note' => $note,
        'admin_id' => $adminMeta['id'],
        'admin_email' => $adminMeta['email'],
        'admin_name' => $adminMeta['name'],
        'admin_position' => $adminMeta['position'],
        'admin_hub' => $adminMeta['hub'],
        'admin_initials' => $adminMeta['initials'],
        'admin_verified' => true,
        'updated_at' => $updatedAt !== '' ? $updatedAt : 'Updated Today (PHT)',
    ];
}

/**
 * Create or update a staff account cleanly.
 */
function db_save_staff_account(array $data): int|bool
{
    $pdo = db_get_connection();
    $staffDbId = (int)($data['staff_db_id'] ?? $data['id'] ?? 0);
    $email = strtolower(trim((string)($data['email'] ?? '')));
    $fullName = trim((string)($data['full_name'] ?? ''));
    $username = strtolower(trim((string)($data['username'] ?? '')));
    if ($username === '' && $email !== '') {
        $username = preg_replace('/[^a-z0-9._-]/', '', explode('@', $email)[0]);
    }
    if ($email === '' || $fullName === '' || $username === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return false;
    }

    $roleLevel = trim((string)($data['role_level'] ?? 'Adoption Screener'));
    $shelterHub = trim((string)($data['shelter_hub'] ?? 'Quezon City Shelter Hub'));
    $phone = trim((string)($data['phone'] ?? '+63 917 000 0000'));
    $status = trim((string)($data['status'] ?? 'active'));
    $hasPerms = array_key_exists('permissions_json', $data);
    $perms = $hasPerms ? (is_array($data['permissions_json']) ? json_encode($data['permissions_json']) : (string)$data['permissions_json']) : '{}';
    $rawPassword = (string)($data['password'] ?? '');
    $createOnly = !empty($data['create_only']);

    $existing = null;
    if ($staffDbId > 0) {
        $byIdStmt = $pdo->prepare("SELECT * FROM staff_accounts WHERE id = :id LIMIT 1");
        $byIdStmt->execute([':id' => $staffDbId]);
        $existing = $byIdStmt->fetch(PDO::FETCH_ASSOC) ?: null;
        if ($existing) {
            // Prevent updating email/username into another account's identity.
            $collisionEmail = db_get_staff_by_identifier($email);
            if ($collisionEmail && (int)$collisionEmail['id'] !== (int)$existing['id']) {
                return false;
            }
            $collisionUser = db_get_staff_by_identifier($username);
            if ($collisionUser && (int)$collisionUser['id'] !== (int)$existing['id']) {
                $username = (string)$existing['username'];
            }
        }
    }
    if (!$existing) {
        $dup = db_get_staff_by_identifier($email) ?: db_get_staff_by_identifier($username);
        if ($createOnly && $dup) {
            return false;
        }
        $existing = $dup;
    }

    if ($existing) {
        if (!$hasPerms) {
            $perms = (string)($existing['permissions_json'] ?? '{}');
        }
        if (db_is_protected_super_admin_row($existing)) {
            $status = 'active';
            if (!str_contains(strtolower($roleLevel), 'super')) {
                $roleLevel = (string)($existing['role_level'] ?? 'Super Admin');
            }
        }
        $fields = "username = :u, full_name = :fn, email = :em, phone = :ph, role_level = :rl, shelter_hub = :hub, status = :st, permissions_json = :perm, updated_at = CURRENT_TIMESTAMP";
        $params = [
            ':u' => $username,
            ':fn' => $fullName,
            ':em' => $email,
            ':ph' => $phone,
            ':rl' => $roleLevel,
            ':hub' => $shelterHub,
            ':st' => $status,
            ':perm' => $perms,
            ':id' => $existing['id'],
        ];
        if ($rawPassword !== '') {
            $fields .= ", password_hash = :pw";
            $params[':pw'] = password_hash($rawPassword, PASSWORD_DEFAULT);
        }
        $pdo->prepare("UPDATE staff_accounts SET {$fields} WHERE id = :id")->execute($params);
        return (int)$existing['id'];
    }

    $hash = password_hash($rawPassword !== '' ? $rawPassword : 'adoptly2026', PASSWORD_DEFAULT);
    $stmt = $pdo->prepare("INSERT INTO staff_accounts (username, full_name, email, phone, role_level, shelter_hub, status, password_hash, permissions_json) VALUES (:u, :fn, :em, :ph, :rl, :hub, :st, :pw, :perm)");
    $stmt->execute([
        ':u' => $username,
        ':fn' => $fullName,
        ':em' => $email,
        ':ph' => $phone,
        ':rl' => $roleLevel,
        ':hub' => $shelterHub,
        ':st' => $status,
        ':pw' => $hash,
        ':perm' => $perms,
    ]);
    return (int)$pdo->lastInsertId();
}

/**
 * Determine whether a staff_accounts record represents a protected Super Admin account.
 */
function db_is_protected_super_admin_row(array $row): bool
{
    $roleLower = strtolower(trim((string)($row['role_level'] ?? $row['role'] ?? '')));
    $userLower = strtolower(trim((string)($row['username'] ?? '')));
    $emailLower = strtolower(trim((string)($row['email'] ?? '')));
    if (str_contains($roleLower, 'super')) {
        return true;
    }
    if ($userLower === 'spmatienzo') {
        return true;
    }
    return in_array($emailLower, ['spmatienzo@adoptly.ph', 'spmatienzo0210qc@student.fatima.edu.ph'], true);
}

/**
 * Update a staff account active/suspended status (never suspends Super Admin).
 */
function db_update_staff_status(int $id, string $status): bool
{
    $pdo = db_get_connection();
    $allowed = in_array($status, ['active', 'suspended'], true) ? $status : 'active';
    if ($allowed === 'suspended' && $id > 0) {
        $chk = $pdo->prepare("SELECT id, username, email, role_level FROM staff_accounts WHERE id = :id LIMIT 1");
        $chk->execute([':id' => $id]);
        $row = $chk->fetch(PDO::FETCH_ASSOC);
        if ($row && db_is_protected_super_admin_row($row)) {
            return false;
        }
    }
    return $pdo->prepare("UPDATE staff_accounts SET status = :st, updated_at = CURRENT_TIMESTAMP WHERE id = :id")->execute([':st' => $allowed, ':id' => $id]);
}

/**
 * Delete a staff account permanently by database ID (never deletes Super Admin).
 */
function db_delete_staff_account(int $id): bool
{
    if ($id <= 0) {
        return false;
    }
    $pdo = db_get_connection();
    $chk = $pdo->prepare("SELECT id, username, email, role_level FROM staff_accounts WHERE id = :id LIMIT 1");
    $chk->execute([':id' => $id]);
    $row = $chk->fetch(PDO::FETCH_ASSOC);
    if ($row && db_is_protected_super_admin_row($row)) {
        return false;
    }
    return $pdo->prepare("DELETE FROM staff_accounts WHERE id = :id")->execute([':id' => $id]);
}

/**
 * Append a structured event to staff_audit_logs.
 */
function db_log_staff_audit(array $entry): void
{
    try {
        $pdo = db_get_connection();
        $stmt = $pdo->prepare("INSERT INTO staff_audit_logs (staff_id, staff_email, staff_name, action_type, target_ref, summary, actor_name, actor_email, ip_address) VALUES (:sid, :sem, :snm, :act, :ref, :sum, :anm, :aem, :ip)");
        $stmt->execute([
            ':sid' => (int)($entry['staff_id'] ?? 0),
            ':sem' => strtolower(trim((string)($entry['staff_email'] ?? ''))),
            ':snm' => trim((string)($entry['staff_name'] ?? '')),
            ':act' => trim((string)($entry['action_type'] ?? 'system_event')),
            ':ref' => trim((string)($entry['target_ref'] ?? '')),
            ':sum' => trim((string)($entry['summary'] ?? 'Staff action executed')),
            ':anm' => trim((string)($entry['actor_name'] ?? '')),
            ':aem' => strtolower(trim((string)($entry['actor_email'] ?? ''))),
            ':ip' => trim((string)($entry['ip_address'] ?? ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'))),
        ]);
    } catch (Throwable $e) {
        // Audit logging should never block primary shelter workflows.
    }
}

/**
 * Retrieve staff security & action audit log rows, optionally scoped to one staff member.
 *
 * @return array<int, array<string, mixed>>
 */
function db_get_staff_audit_logs(?string $staffEmail = null, ?string $staffName = null, int $limit = 30, ?string $actionType = null): array
{
    try {
        $pdo = db_get_connection();
        $clauses = [];
        $params = [];
        $emailClean = strtolower(trim((string)($staffEmail ?? '')));
        $nameClean = trim((string)($staffName ?? ''));

        if ($emailClean !== '' && $nameClean !== '') {
            $clauses[] = "(LOWER(staff_email) LIKE :em OR LOWER(actor_email) LIKE :em OR LOWER(staff_name) LIKE LOWER(:nm) OR LOWER(actor_name) LIKE LOWER(:nm))";
            $params[':em'] = '%' . $emailClean . '%';
            $params[':nm'] = '%' . $nameClean . '%';
        } elseif ($emailClean !== '') {
            $clauses[] = "(LOWER(staff_email) LIKE :em OR LOWER(actor_email) LIKE :em)";
            $params[':em'] = '%' . $emailClean . '%';
        } elseif ($nameClean !== '') {
            $clauses[] = "(LOWER(staff_name) LIKE LOWER(:nm) OR LOWER(actor_name) LIKE LOWER(:nm))";
            $params[':nm'] = '%' . $nameClean . '%';
        }

        $actionClean = trim((string)($actionType ?? ''));
        if ($actionClean !== '' && $actionClean !== 'all') {
            $clauses[] = "action_type = :act";
            $params[':act'] = $actionClean;
        }

        $where = !empty($clauses) ? ('WHERE ' . implode(' AND ', $clauses)) : '';
        $safeLimit = max(1, min(200, $limit));
        $sql = "SELECT * FROM staff_audit_logs {$where} ORDER BY id DESC LIMIT {$safeLimit}";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * Save a newsletter email subscriber idempotently.
 */
function db_save_newsletter_subscriber(string $email): bool
{
    $email = strtolower(trim($email));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return false;
    }
    $pdo = db_get_connection();
    $check = $pdo->prepare("SELECT id FROM newsletter_subscribers WHERE email = :em LIMIT 1");
    $check->execute([':em' => $email]);
    if ($check->fetchColumn()) {
        return true;
    }
    return $pdo->prepare("INSERT INTO newsletter_subscribers (email) VALUES (:em)")->execute([':em' => $email]);
}

/**
 * Store a privacy policy / DPO inquiry submitted via Privacy.html.
 */
function db_save_privacy_inquiry(array $data): int
{
    $pdo = db_get_connection();
    $reqType = trim((string)($data['request_type'] ?? ($data['subject'] ?? 'General Privacy Inquiry')));
    if ($reqType === '') {
        $reqType = 'General Privacy Inquiry';
    }
    $stmt = $pdo->prepare("INSERT INTO privacy_inquiries (name, email, request_type, message) VALUES (:n, :e, :rt, :m)");
    $stmt->execute([
        ':n' => trim((string)($data['name'] ?? '')),
        ':e' => strtolower(trim((string)($data['email'] ?? ''))),
        ':rt' => $reqType,
        ':m' => trim((string)($data['message'] ?? '')),
    ]);
    return (int)$pdo->lastInsertId();
}

/**
 * Load persisted alert triage states indexed by alert_id.
 */
function db_get_alert_states(): array
{
    try {
        $pdo = db_get_connection();
        $rows = $pdo->query("SELECT * FROM alert_states")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $map = [];
        foreach ($rows as $r) {
            $map[$r['alert_id']] = $r;
        }
        return $map;
    } catch (Throwable $e) {
        return [];
    }
}

/**
 * Persist an alert triage state (read, resolved, snoozed, or assignment) into alert_states.
 */
function db_set_alert_state(string $alertId, string $state, ?string $assignedTo = null, ?string $note = null, ?string $snoozedUntil = null): bool
{
    if (trim($alertId) === '') return false;
    $pdo = db_get_connection();
    if ($state === 'snoozed' && $snoozedUntil === null) {
        $snoozedUntil = date('Y-m-d H:i:s', time() + 4 * 3600);
    } elseif ($state !== 'snoozed') {
        $snoozedUntil = null;
    }
    $sql = "INSERT INTO alert_states (alert_id, state, assigned_to, note, snoozed_until) VALUES (:id, :st, :at, :nt, :snz)
            ON DUPLICATE KEY UPDATE state = VALUES(state), assigned_to = COALESCE(NULLIF(VALUES(assigned_to), ''), assigned_to), note = COALESCE(NULLIF(VALUES(note), ''), note), snoozed_until = VALUES(snoozed_until), updated_at = CURRENT_TIMESTAMP";
    return $pdo->prepare($sql)->execute([
        ':id' => $alertId,
        ':st' => $state,
        ':at' => (string)($assignedTo ?? ''),
        ':nt' => (string)($note ?? ''),
        ':snz' => $snoozedUntil,
    ]);
}

/**
 * One-time idempotent data migration converting legacy US addresses, shelter names,
 * and USD amounts in live DB tables into Philippine locations and Philippine Peso (₱).
 */
function db_migrate_legacy_ph_data(PDO $pdo): void
{
    try {
        // Update pet_listings legacy fees and Austin/lbs strings
        $pets = $pdo->query("SELECT id, fee, location, size FROM pet_listings")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $updPet = $pdo->prepare("UPDATE pet_listings SET fee = :fee, location = :loc, size = :sz WHERE id = :id");
        foreach ($pets as $p) {
            $origFee = trim((string)($p['fee'] ?? ''));
            $origLoc = trim((string)($p['location'] ?? ''));
            $origSize = trim((string)($p['size'] ?? ''));

            $newFee = $origFee;
            if ($origFee === '' || strpos($origFee, '$') !== false || (strpos($origFee, '₱') === false && is_numeric($origFee))) {
                if ($origFee === '$10.00') $newFee = '₱500.00';
                elseif ($origFee === '$150.00') $newFee = '₱1,500.00';
                elseif ($origFee === '$1700' || $origFee === '$1,700.00') $newFee = '₱1,700.00';
                else $newFee = db_format_peso($origFee);
            }
            $newLoc = trim($origLoc) !== '' ? db_normalize_ph_location($origLoc) : '';
            $newLoc = str_replace(' - Central Shelter Branch APR-8812', ' - Central Shelter Branch', $newLoc);
            $newSize = str_ireplace(['Medium (9 lbs)', 'Small (6-10 lbs)'], ['Medium (4 kg)', 'Small (3–5 kg)'], $origSize);
            if ($newSize === 'medium') $newSize = 'Medium';

            if ($newFee !== $origFee || $newLoc !== $origLoc || $newSize !== $origSize) {
                $updPet->execute([':fee' => $newFee, ':loc' => $newLoc, ':sz' => $newSize, ':id' => $p['id']]);
            }
        }

        // Update adoption_applications legacy shelter_location, location, income_range, phone
        $apps = $pdo->query("SELECT id, location, shelter_location, income_range, phone FROM adoption_applications")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        $updApp = $pdo->prepare("UPDATE adoption_applications SET location = :loc, shelter_location = :sh, income_range = :inc, phone = :ph WHERE id = :id");
        foreach ($apps as $a) {
            $origLoc = (string)($a['location'] ?? '');
            $origSh = (string)($a['shelter_location'] ?? '');
            $origInc = (string)($a['income_range'] ?? '');
            $origPh = (string)($a['phone'] ?? '');

            $newLoc = trim($origLoc) !== '' ? db_normalize_ph_location($origLoc) : '';
            $newSh = stripos($origSh, 'Austin') !== false ? 'Quezon City Shelter' : $origSh;
            $newInc = str_replace('$', '₱', $origInc);
            $newPh = ($origPh === '(512) 555-0199') ? '+63 917 555 0199' : $origPh;

            if ($newLoc !== $origLoc || $newSh !== $origSh || $newInc !== $origInc || $newPh !== $origPh) {
                $updApp->execute([':loc' => $newLoc, ':sh' => $newSh, ':inc' => $newInc, ':ph' => $newPh, ':id' => $a['id']]);
            }
        }
    } catch (Throwable $e) {
        // Non-fatal migration guard
    }
}

/**
 * Check whether an adopter account is currently suspended or blacklisted/fraud-flagged.
 */
function db_is_user_suspended(string $email): array
{
    $email = strtolower(trim($email));
    if ($email === '') {
        return ['blocked' => false, 'status' => 'Active', 'reason' => '', 'message' => ''];
    }

    $user = db_get_user($email);
    if (!$user) {
        return ['blocked' => false, 'status' => 'Active', 'reason' => '', 'message' => ''];
    }

    $prof = [];
    if (!empty($user['profile_json'])) {
        $dec = json_decode((string)$user['profile_json'], true);
        if (is_array($dec)) {
            $prof = $dec;
        }
    }

    $acctRaw = strtolower(trim((string)($prof['account_status'] ?? 'active')));
    $audit = isset($prof['admin_audit']) && is_array($prof['admin_audit']) ? $prof['admin_audit'] : [];
    $verStatus = strtolower(trim((string)($audit['verification_status'] ?? '')));
    $auditNotes = trim((string)($audit['audit_note'] ?? ($audit['notes'] ?? '')));

    if ($verStatus === 'fraud') {
        $msg = 'Your Adoptly account has been blacklisted by shelter administration.';
        if ($auditNotes !== '') {
            $msg .= ' Reason: ' . $auditNotes;
        } else {
            $msg .= ' Please contact shelter support if you believe this is an error.';
        }
        return [
            'blocked' => true,
            'status' => 'Banned',
            'reason' => $auditNotes,
            'message' => $msg,
        ];
    }

    if ($acctRaw === 'suspended') {
        $msg = 'Your Adoptly account is currently suspended.';
        if ($auditNotes !== '') {
            $msg .= ' Note: ' . $auditNotes;
        } else {
            $msg .= ' Please contact shelter administration for assistance.';
        }
        return [
            'blocked' => true,
            'status' => 'Suspended',
            'reason' => $auditNotes,
            'message' => $msg,
        ];
    }

    return ['blocked' => false, 'status' => 'Active', 'reason' => '', 'message' => ''];
}

/**
 * Clear public adopter session keys without disturbing unrelated admin session state.
 */
function db_clear_user_session_keys(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $keys = [
        'loggedInUser',
        'full_name',
        'adopter_profile',
        'adopter_profile_draft',
        'profile_photo',
        'adoption_information',
        'household_information',
        'adoption_documents',
        'security_settings',
        'favorites',
        'profile_complete',
        'account_password_hash',
        'account_password_strength',
        'adoption_submitted',
        'current_app_ref',
        'target_pet',
        'adoption_milestone_stage',
        'adoption_decision',
        'adoptly',
        'selected_app_ref',
        'payment_settlement',
        'dashboard_flash',
        'contract_signed_success',
        'payment_saved_success',
        'adoptly_just_submitted',
    ];
    foreach ($keys as $k) {
        unset($_SESSION[$k]);
    }
}

/**
 * If a logged-in adopter has been suspended or blacklisted by an admin, sign them out
 * immediately and redirect to the login page with the suspension notice.
 */
function db_enforce_active_user_session(string $loginUrl = 'php/log_in.php'): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    $loggedInUser = trim((string)($_SESSION['loggedInUser'] ?? ''));
    if ($loggedInUser === '') {
        return;
    }

    $susp = db_is_user_suspended($loggedInUser);
    if (!empty($susp['blocked'])) {
        db_clear_user_session_keys();
        $_SESSION['login_required_notice'] = (string)$susp['message'];
        $sep = str_contains($loginUrl, '?') ? '&' : '?';
        header('Location: ' . $loginUrl . $sep . 'msg=account_suspended');
        exit;
    }
}

/**
 * Safely delete an adopter user account and non-finalized records, blocking deletion
 * if the user has an approved/finalized adoption custody record.
 */
function db_delete_user_account(string $email): array
{
    $email = strtolower(trim($email));
    if ($email === '') {
        return ['ok' => false, 'error' => 'Invalid user email.'];
    }

    $pdo = db_get_connection();
    $user = db_get_user($email);

    $stmtApps = $pdo->prepare("SELECT id, status, stage, pet_name FROM adoption_applications WHERE LOWER(TRIM(user_email)) = :em OR (TRIM(COALESCE(user_email, '')) = '' AND LOWER(TRIM(email)) = :em)");
    $stmtApps->execute([':em' => $email]);
    $apps = $stmtApps->fetchAll(PDO::FETCH_ASSOC) ?: [];

    if (!$user && empty($apps)) {
        return ['ok' => false, 'error' => 'User account not found.'];
    }

    $appIds = [];
    foreach ($apps as $app) {
        $st = strtolower(trim((string)($app['status'] ?? '')));
        if (in_array($st, ['adopted', 'completed', 'finalized', 'approved'], true)) {
            return [
                'ok' => false,
                'error' => 'Cannot delete this user because they have a finalized or approved adoption contract. Suspend the account instead to preserve custody history.',
            ];
        }
        $appIds[] = (int)$app['id'];
    }

    $startedTx = !$pdo->inTransaction();
    if ($startedTx) {
        $pdo->beginTransaction();
    }

    try {
        $pdo->prepare("DELETE FROM meet_greet_evaluations WHERE LOWER(TRIM(adopter_email)) = :em")->execute([':em' => $email]);
        if (!empty($appIds)) {
            $placeholders = implode(',', array_fill(0, count($appIds), '?'));
            $alertIds = array_map(static fn(int $aid): string => 'ALT-' . (1090 + $aid), $appIds);
            $alertPlaceholders = implode(',', array_fill(0, count($alertIds), '?'));
            $pdo->prepare("DELETE FROM alert_states WHERE alert_id IN ({$alertPlaceholders})")->execute($alertIds);
            $pdo->prepare("DELETE FROM adoption_applications WHERE id IN ({$placeholders})")->execute($appIds);
        }

        $pdo->prepare("DELETE FROM users WHERE LOWER(TRIM(email)) = :em")->execute([':em' => $email]);

        if ($startedTx) {
            $pdo->commit();
        }
        return ['ok' => true, 'deleted_apps' => count($appIds)];
    } catch (Throwable $e) {
        if ($startedTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'error' => 'Database error while deleting user account.'];
    }
}

/**
 * Issue a persistent "Remember me on this device" cookie for an adopter and store its hash in profile_json.
 */
function db_set_remember_user_cookie(string $email, int $days = 30): bool
{
    $email = strtolower(trim($email));
    if ($email === '' || !db_get_user($email)) {
        return false;
    }
    try {
        $rawToken = bin2hex(random_bytes(32));
    } catch (Throwable $_) {
        $rawToken = hash('sha256', uniqid($email, true) . mt_rand());
    }
    $now = time();
    $expires = $now + ($days * 86400);
    $hash = hash('sha256', $rawToken);

    $profile = db_get_user_profile_data($email);
    $tokens = is_array($profile['remember_tokens'] ?? null) ? $profile['remember_tokens'] : [];
    $tokens = array_values(array_filter($tokens, static fn($t): bool => is_array($t) && (int)($t['expires'] ?? 0) > $now && !empty($t['hash'])));
    $tokens[] = [
        'hash' => $hash,
        'expires' => $expires,
        'created_at' => date('c'),
    ];
    if (count($tokens) > 5) {
        $tokens = array_slice($tokens, -5);
    }
    db_save_user_profile_section($email, 'remember_tokens', $tokens);

    if (!headers_sent()) {
        $payload = base64_encode($email . '|' . $rawToken);
        setcookie('adoptly_remember', $payload, [
            'expires' => $expires,
            'path' => '/',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        $_COOKIE['adoptly_remember'] = $payload;
    }
    return true;
}

/**
 * Revoke and clear the adopter "Remember me" cookie and stored token hash.
 */
function db_clear_remember_user_cookie(?string $email = null): void
{
    $rawCookie = (string)($_COOKIE['adoptly_remember'] ?? '');
    if ($rawCookie !== '') {
        $decoded = base64_decode($rawCookie, true);
        if (is_string($decoded) && str_contains($decoded, '|')) {
            [$cookieEmail, $rawToken] = explode('|', $decoded, 2);
            $targetEmail = strtolower(trim($email ?: $cookieEmail));
            if ($targetEmail !== '' && $rawToken !== '') {
                $targetHash = hash('sha256', $rawToken);
                $profile = db_get_user_profile_data($targetEmail);
                $tokens = is_array($profile['remember_tokens'] ?? null) ? $profile['remember_tokens'] : [];
                $filtered = array_values(array_filter($tokens, static fn($t): bool => is_array($t) && ($t['hash'] ?? '') !== $targetHash && (int)($t['expires'] ?? 0) > time()));
                db_save_user_profile_section($targetEmail, 'remember_tokens', $filtered);
            }
        }
    }
    if (!headers_sent()) {
        setcookie('adoptly_remember', '', [
            'expires' => time() - 3600,
            'path' => '/',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
    unset($_COOKIE['adoptly_remember']);
}

/**
 * Automatically restore an adopter session from a valid "Remember me" cookie.
 */
function db_try_auto_login_remembered_user(): bool
{
    if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
        session_start();
    }
    if (!empty($_SESSION['loggedInUser'])) {
        return true;
    }
    $rawCookie = (string)($_COOKIE['adoptly_remember'] ?? '');
    if ($rawCookie === '') {
        return false;
    }
    $decoded = base64_decode($rawCookie, true);
    if (!is_string($decoded) || !str_contains($decoded, '|')) {
        db_clear_remember_user_cookie();
        return false;
    }
    [$emailRaw, $rawToken] = explode('|', $decoded, 2);
    $email = strtolower(trim($emailRaw));
    if ($email === '' || $rawToken === '') {
        db_clear_remember_user_cookie();
        return false;
    }
    $user = db_get_user($email);
    if (!$user) {
        db_clear_remember_user_cookie();
        return false;
    }
    $susp = db_is_user_suspended($email);
    if (!empty($susp['blocked'])) {
        db_clear_remember_user_cookie($email);
        return false;
    }
    $profile = db_get_user_profile_data($email);
    $tokens = is_array($profile['remember_tokens'] ?? null) ? $profile['remember_tokens'] : [];
    $tokenHash = hash('sha256', $rawToken);
    $matched = false;
    $now = time();
    foreach ($tokens as $t) {
        if (is_array($t) && !empty($t['hash']) && (int)($t['expires'] ?? 0) > $now && hash_equals((string)$t['hash'], $tokenHash)) {
            $matched = true;
            break;
        }
    }
    if (!$matched) {
        db_clear_remember_user_cookie();
        return false;
    }
    return db_restore_user_session($email);
}

/**
 * Issue a persistent "Remember this device" cookie for a staff/admin account.
 */
function db_set_remember_admin_cookie(int $staffId, int $days = 14): bool
{
    if ($staffId <= 0) {
        return false;
    }
    $pdo = db_get_connection();
    $stmt = $pdo->prepare("SELECT id, permissions_json, status FROM staff_accounts WHERE id = :id LIMIT 1");
    $stmt->execute([':id' => $staffId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row || strtolower(trim((string)($row['status'] ?? ''))) !== 'active') {
        return false;
    }
    try {
        $rawToken = bin2hex(random_bytes(32));
    } catch (Throwable $_) {
        $rawToken = hash('sha256', uniqid('adm_' . $staffId, true) . mt_rand());
    }
    $now = time();
    $expires = $now + ($days * 86400);
    $perms = !empty($row['permissions_json']) ? json_decode((string)$row['permissions_json'], true) : [];
    if (!is_array($perms)) {
        $perms = [];
    }
    $tokens = is_array($perms['remember_tokens'] ?? null) ? $perms['remember_tokens'] : [];
    $tokens = array_values(array_filter($tokens, static fn($t): bool => is_array($t) && (int)($t['expires'] ?? 0) > $now && !empty($t['hash'])));
    $tokens[] = [
        'hash' => hash('sha256', $rawToken),
        'expires' => $expires,
        'created_at' => date('c'),
    ];
    if (count($tokens) > 5) {
        $tokens = array_slice($tokens, -5);
    }
    $perms['remember_tokens'] = $tokens;
    $pdo->prepare("UPDATE staff_accounts SET permissions_json = :pj, updated_at = CURRENT_TIMESTAMP WHERE id = :id")
        ->execute([':pj' => json_encode($perms), ':id' => $staffId]);

    if (!headers_sent()) {
        $payload = base64_encode($staffId . '|' . $rawToken);
        setcookie('adoptly_admin_remember', $payload, [
            'expires' => $expires,
            'path' => '/',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        $_COOKIE['adoptly_admin_remember'] = $payload;
    }
    return true;
}

/**
 * Revoke and clear the admin "Remember this device" cookie and stored token hash.
 */
function db_clear_remember_admin_cookie(?int $staffId = null): void
{
    $rawCookie = (string)($_COOKIE['adoptly_admin_remember'] ?? '');
    if ($rawCookie !== '') {
        $decoded = base64_decode($rawCookie, true);
        if (is_string($decoded) && str_contains($decoded, '|')) {
            [$cookieIdRaw, $rawToken] = explode('|', $decoded, 2);
            $targetId = $staffId ?: (int)$cookieIdRaw;
            if ($targetId > 0 && $rawToken !== '') {
                try {
                    $pdo = db_get_connection();
                    $stmt = $pdo->prepare("SELECT permissions_json FROM staff_accounts WHERE id = :id LIMIT 1");
                    $stmt->execute([':id' => $targetId]);
                    $pj = $stmt->fetchColumn();
                    $perms = $pj ? json_decode((string)$pj, true) : [];
                    if (is_array($perms) && is_array($perms['remember_tokens'] ?? null)) {
                        $targetHash = hash('sha256', $rawToken);
                        $perms['remember_tokens'] = array_values(array_filter(
                            $perms['remember_tokens'],
                            static fn($t): bool => is_array($t) && ($t['hash'] ?? '') !== $targetHash && (int)($t['expires'] ?? 0) > time()
                        ));
                        $pdo->prepare("UPDATE staff_accounts SET permissions_json = :pj WHERE id = :id")
                            ->execute([':pj' => json_encode($perms), ':id' => $targetId]);
                    }
                } catch (Throwable $_) {}
            }
        }
    }
    if (!headers_sent()) {
        setcookie('adoptly_admin_remember', '', [
            'expires' => time() - 3600,
            'path' => '/',
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
    unset($_COOKIE['adoptly_admin_remember']);
}

/**
 * Verify and return active staff row from an admin "Remember this device" cookie.
 */
function db_try_auto_login_remembered_admin(): ?array
{
    $rawCookie = (string)($_COOKIE['adoptly_admin_remember'] ?? '');
    if ($rawCookie === '') {
        return null;
    }
    $decoded = base64_decode($rawCookie, true);
    if (!is_string($decoded) || !str_contains($decoded, '|')) {
        db_clear_remember_admin_cookie();
        return null;
    }
    [$staffIdRaw, $rawToken] = explode('|', $decoded, 2);
    $staffId = (int)$staffIdRaw;
    if ($staffId <= 0 || $rawToken === '') {
        db_clear_remember_admin_cookie();
        return null;
    }
    $staff = db_get_verified_staff_by_identifier($staffId);
    if (!$staff) {
        db_clear_remember_admin_cookie();
        return null;
    }
    $perms = !empty($staff['permissions_json']) ? json_decode((string)$staff['permissions_json'], true) : [];
    $tokens = is_array($perms['remember_tokens'] ?? null) ? $perms['remember_tokens'] : [];
    $tokenHash = hash('sha256', $rawToken);
    $now = time();
    foreach ($tokens as $t) {
        if (is_array($t) && !empty($t['hash']) && (int)($t['expires'] ?? 0) > $now && hash_equals((string)$t['hash'], $tokenHash)) {
            return $staff;
        }
    }
    db_clear_remember_admin_cookie($staffId);
    return null;
}

/**
 * Read normalized 2FA settings for an adopter account.
 */
function db_get_user_2fa_settings(string $email): array
{
    $email = strtolower(trim($email));
    $defaults = [
        'enabled' => false,
        'method' => 'code',
        'enabled_at' => '',
        'backup_codes' => [],
        'remaining_codes' => 0,
    ];
    if ($email === '') {
        return $defaults;
    }
    $profile = db_get_user_profile_data($email);
    $sec = is_array($profile['security_settings'] ?? null) ? $profile['security_settings'] : [];
    $tf = is_array($sec['two_factor'] ?? null) ? $sec['two_factor'] : [];
    $codes = is_array($tf['backup_codes'] ?? null) ? $tf['backup_codes'] : [];
    $remaining = 0;
    foreach ($codes as $c) {
        if (is_array($c) && empty($c['used'])) {
            $remaining++;
        }
    }
    return [
        'enabled' => !empty($tf['enabled']),
        'method' => (string)($tf['method'] ?? 'code'),
        'enabled_at' => (string)($tf['enabled_at'] ?? ''),
        'backup_codes' => $codes,
        'remaining_codes' => $remaining,
    ];
}

/**
 * Generate 8 single-use human-readable 2FA backup codes (plain + hashed storage payload).
 */
function db_generate_2fa_backup_codes(int $count = 8): array
{
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $len = strlen($alphabet);
    $plain = [];
    $stored = [];
    for ($i = 0; $i < $count; $i++) {
        $p1 = '';
        $p2 = '';
        for ($j = 0; $j < 4; $j++) {
            $p1 .= $alphabet[random_int(0, $len - 1)];
            $p2 .= $alphabet[random_int(0, $len - 1)];
        }
        $code = 'ADPT-' . $p1 . '-' . $p2;
        $norm = strtoupper(str_replace(['-', ' '], '', $code));
        $plain[] = $code;
        $stored[] = [
            'hash' => hash('sha256', $norm),
            'hint' => 'ADPT-••••-' . $p2,
            'used' => false,
            'used_at' => '',
        ];
    }
    return ['plain' => $plain, 'stored' => $stored];
}

/**
 * Verify and consume one single-use 2FA backup code for an adopter account.
 */
function db_consume_user_2fa_backup_code(string $email, string $inputCode): bool
{
    $email = strtolower(trim($email));
    $norm = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', trim($inputCode)) ?? '');
    if ($email === '' || $norm === '') {
        return false;
    }
    $profile = db_get_user_profile_data($email);
    $sec = is_array($profile['security_settings'] ?? null) ? $profile['security_settings'] : [];
    $tf = is_array($sec['two_factor'] ?? null) ? $sec['two_factor'] : [];
    $codes = is_array($tf['backup_codes'] ?? null) ? $tf['backup_codes'] : [];
    $inputHash = hash('sha256', $norm);

    $matchedIdx = null;
    foreach ($codes as $idx => $c) {
        if (is_array($c) && empty($c['used']) && !empty($c['hash']) && hash_equals((string)$c['hash'], $inputHash)) {
            $matchedIdx = $idx;
            break;
        }
    }
    if ($matchedIdx === null) {
        return false;
    }
    $codes[$matchedIdx]['used'] = true;
    $codes[$matchedIdx]['used_at'] = date('c');
    $tf['backup_codes'] = $codes;
    $sec['two_factor'] = $tf;
    db_save_user_profile_section($email, 'security_settings', $sec);
    if (session_status() === PHP_SESSION_ACTIVE && strtolower(trim((string)($_SESSION['loggedInUser'] ?? ''))) === $email) {
        $_SESSION['security_settings'] = $sec;
    }
    return true;
}

/**
 * Create an adopter password reset request pending Admin verification & 6-digit code issuance.
 */
function db_create_password_reset_request(string $email, string $reason = ''): array
{
    $email = strtolower(trim($email));
    $reason = trim($reason);
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'message' => 'Please enter a valid registered email address.'];
    }
    $user = db_get_user($email);
    if (!$user) {
        return ['ok' => false, 'message' => 'No Adoptly adopter account was found for that email address.'];
    }
    $susp = db_is_user_suspended($email);
    if (!empty($susp['blocked'])) {
        return ['ok' => false, 'message' => 'This account is currently suspended or blacklisted. Please contact shelter administration directly.'];
    }

    $pdo = db_get_connection();
    $userName = trim((string)($user['full_name'] ?? 'Adoptly Member'));
    // Supersede older uncompleted pending requests for the same email so admin sees one clean open request
    $pdo->prepare("UPDATE password_reset_requests SET status = 'superseded', updated_at = CURRENT_TIMESTAMP WHERE LOWER(TRIM(user_email)) = :em AND status = 'pending'")
        ->execute([':em' => $email]);

    $stmt = $pdo->prepare("INSERT INTO password_reset_requests (user_email, user_name, reason, status) VALUES (:em, :nm, :rsn, 'pending')");
    $stmt->execute([
        ':em' => $email,
        ':nm' => $userName,
        ':rsn' => $reason !== '' ? $reason : 'Requested password reset from login page',
    ]);
    $reqId = (int)$pdo->lastInsertId();
    return [
        'ok' => true,
        'id' => $reqId,
        'email' => $email,
        'user_name' => $userName,
        'message' => 'Password reset request #' . $reqId . ' has been sent to the Adoptly Admin team. Once an admin verifies your account and gives you your 6-digit code, enter it below to set a new password.',
    ];
}

/**
 * Fetch adopter password reset requests (most recent first).
 */
function db_get_password_reset_requests(?string $status = null, int $limit = 50): array
{
    try {
        $pdo = db_get_connection();
        $limit = max(1, min(200, $limit));
        if ($status !== null && trim($status) !== '') {
            $stmt = $pdo->prepare("SELECT * FROM password_reset_requests WHERE status = :st ORDER BY id DESC LIMIT {$limit}");
            $stmt->execute([':st' => trim($status)]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
        }
        return $pdo->query("SELECT * FROM password_reset_requests WHERE status <> 'superseded' ORDER BY FIELD(status, 'pending', 'code_issued', 'completed', 'rejected'), id DESC LIMIT {$limit}")->fetchAll(PDO::FETCH_ASSOC) ?: [];
    } catch (Throwable $_) {
        return [];
    }
}

/**
 * Admin verifies a password reset request and generates a single-use 6-digit verification code (valid 30 minutes).
 */
function db_issue_password_reset_code(int $requestId, string $adminActor, string $adminNote = ''): array
{
    if ($requestId <= 0) {
        return ['ok' => false, 'message' => 'Invalid password reset request ID.'];
    }
    $pdo = db_get_connection();
    $stmt = $pdo->prepare("SELECT * FROM password_reset_requests WHERE id = :id LIMIT 1");
    $stmt->execute([':id' => $requestId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        return ['ok' => false, 'message' => 'Password reset request not found.'];
    }
    $code = sprintf('%06d', random_int(0, 999999));
    $expiresAt = date('Y-m-d H:i:s', time() + 30 * 60);
    $upd = $pdo->prepare("UPDATE password_reset_requests SET status = 'code_issued', reset_code = :code, issued_by = :by, admin_note = :note, expires_at = :exp, updated_at = CURRENT_TIMESTAMP WHERE id = :id");
    $upd->execute([
        ':code' => $code,
        ':by' => trim($adminActor) !== '' ? trim($adminActor) : 'Shelter Admin',
        ':note' => trim($adminNote),
        ':exp' => $expiresAt,
        ':id' => $requestId,
    ]);

    if (function_exists('db_log_staff_audit')) {
        db_log_staff_audit([
            'action_type' => 'password_reset_code_issued',
            'target_ref' => (string)$row['user_email'],
            'summary' => 'Verified password reset request #' . $requestId . ' for ' . $row['user_email'] . ' and issued 6-digit reset code (expires ' . date('g:i A', strtotime($expiresAt)) . ').',
            'actor_name' => trim($adminActor),
        ]);
    }
    if (function_exists('db_set_alert_state')) {
        db_set_alert_state('PWR-' . $requestId, 'resolved', trim($adminActor), 'Issued 6-digit reset code');
    }

    return [
        'ok' => true,
        'id' => $requestId,
        'code' => $code,
        'email' => (string)$row['user_email'],
        'user_name' => (string)$row['user_name'],
        'expires_at' => $expiresAt,
        'message' => '6-digit reset code generated for ' . $row['user_email'] . ': ' . $code . ' (valid for 30 minutes). Share this code with the adopter.',
    ];
}

/**
 * Admin declines/rejects an adopter password reset request.
 */
function db_reject_password_reset_request(int $requestId, string $adminActor, string $adminNote = ''): bool
{
    if ($requestId <= 0) return false;
    $pdo = db_get_connection();
    $stmt = $pdo->prepare("SELECT * FROM password_reset_requests WHERE id = :id LIMIT 1");
    $stmt->execute([':id' => $requestId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) return false;

    $ok = $pdo->prepare("UPDATE password_reset_requests SET status = 'rejected', reset_code = '', issued_by = :by, admin_note = :note, updated_at = CURRENT_TIMESTAMP WHERE id = :id")
        ->execute([
            ':by' => trim($adminActor) !== '' ? trim($adminActor) : 'Shelter Admin',
            ':note' => trim($adminNote),
            ':id' => $requestId,
        ]);
    if ($ok && function_exists('db_log_staff_audit')) {
        db_log_staff_audit([
            'action_type' => 'password_reset_rejected',
            'target_ref' => (string)$row['user_email'],
            'summary' => 'Declined password reset request #' . $requestId . ' for ' . $row['user_email'] . '.',
            'actor_name' => trim($adminActor),
        ]);
    }
    if ($ok && function_exists('db_set_alert_state')) {
        db_set_alert_state('PWR-' . $requestId, 'resolved', trim($adminActor), 'Declined reset request');
    }
    return $ok;
}

/**
 * Verify an admin-issued 6-digit reset code and update the adopter's MySQL password hash.
 */
function db_complete_password_reset_with_code(string $email, string $code, string $newPassword): array
{
    $email = strtolower(trim($email));
    $digits = preg_replace('/\D+/', '', trim($code)) ?? '';
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['ok' => false, 'message' => 'Please enter your registered account email address.'];
    }
    if (strlen($digits) !== 6) {
        return ['ok' => false, 'message' => 'Please enter the exact 6-digit verification code sent by Adoptly Admin.'];
    }
    if (strlen($newPassword) < 6) {
        return ['ok' => false, 'message' => 'Your new password must be at least 6 characters long.'];
    }

    $pdo = db_get_connection();
    $stmt = $pdo->prepare("SELECT * FROM password_reset_requests WHERE LOWER(TRIM(user_email)) = :em AND status = 'code_issued' ORDER BY id DESC LIMIT 1");
    $stmt->execute([':em' => $email]);
    $req = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$req) {
        return ['ok' => false, 'message' => 'No admin-approved reset code is active for that email. Please submit a reset request and wait for an admin to issue your 6-digit code.'];
    }
    if (!empty($req['expires_at']) && strtotime((string)$req['expires_at']) < time()) {
        $pdo->prepare("UPDATE password_reset_requests SET status = 'expired', updated_at = CURRENT_TIMESTAMP WHERE id = :id")->execute([':id' => (int)$req['id']]);
        return ['ok' => false, 'message' => 'That 6-digit reset code has expired. Please request a fresh code from Adoptly Admin.'];
    }
    if (!hash_equals((string)($req['reset_code'] ?? ''), $digits)) {
        return ['ok' => false, 'message' => 'The 6-digit code does not match the code issued by Adoptly Admin. Please check and try again.'];
    }

    if (!db_update_user_password($email, $newPassword)) {
        return ['ok' => false, 'message' => 'Could not update your password in the database. Please try again.'];
    }

    $pdo->prepare("UPDATE password_reset_requests SET status = 'completed', reset_code = '', updated_at = CURRENT_TIMESTAMP WHERE id = :id")
        ->execute([':id' => (int)$req['id']]);
    db_clear_remember_user_cookie($email);

    return [
        'ok' => true,
        'message' => 'Your password has been reset! You can now log in with your new password.',
    ];
}

/**
 * Save a community donation pledge / receipt record from Html/donation.html.
 */
function db_save_donation_pledge(array $data): int
{
    $pdo = db_get_connection();
    $stmt = $pdo->prepare("INSERT INTO donation_pledges (donor_name, donor_email, channel, amount_php, reference_no, message, status) VALUES (:n, :e, :ch, :amt, :ref, :msg, 'recorded')");
    $stmt->execute([
        ':n' => trim((string)($data['donor_name'] ?? 'Anonymous Supporter')),
        ':e' => strtolower(trim((string)($data['donor_email'] ?? ''))),
        ':ch' => trim((string)($data['channel'] ?? 'GCash')),
        ':amt' => round((float)($data['amount_php'] ?? 0), 2),
        ':ref' => trim((string)($data['reference_no'] ?? '')),
        ':msg' => trim((string)($data['message'] ?? '')),
    ]);
    return (int)$pdo->lastInsertId();
}

/**
 * Load recent recorded donation pledges (safe public summary without exposing private emails).
 */
function db_get_recent_donation_pledges(int $limit = 5): array
{
    try {
        $pdo = db_get_connection();
        $limit = max(1, min(20, $limit));
        $rows = $pdo->query("SELECT id, donor_name, channel, amount_php, reference_no, message, created_at FROM donation_pledges ORDER BY id DESC LIMIT {$limit}")->fetchAll(PDO::FETCH_ASSOC) ?: [];
        return array_map(static function (array $r): array {
            $id = (int)($r['id'] ?? 0);
            $ts = !empty($r['created_at']) ? strtotime((string)$r['created_at']) : time();
            return [
                'id' => $id,
                'receipt_code' => 'DON-' . date('Y', $ts ?: time()) . '-' . str_pad((string)$id, 4, '0', STR_PAD_LEFT),
                'donor_name' => (string)($r['donor_name'] ?? 'Supporter'),
                'channel' => (string)($r['channel'] ?? 'GCash'),
                'amount_php' => (float)($r['amount_php'] ?? 0),
                'amount_formatted' => '₱' . number_format((float)($r['amount_php'] ?? 0), 2),
                'message' => (string)($r['message'] ?? ''),
                'created_label' => date('M j, Y • g:i A', $ts ?: time()),
            ];
        }, $rows);
    } catch (Throwable $_) {
        return [];
    }
}

/**
 * Save a general adoption support inquiry submitted from Html/Adoption_process.html.
 */
function db_save_support_inquiry(array $data): int
{
    $pdo = db_get_connection();
    $stmt = $pdo->prepare("INSERT INTO support_inquiries (name, email, topic, message) VALUES (:n, :e, :t, :m)");
    $stmt->execute([
        ':n' => trim((string)($data['name'] ?? 'Adoptly Visitor')),
        ':e' => strtolower(trim((string)($data['email'] ?? ''))),
        ':t' => trim((string)($data['topic'] ?? 'General Adoption Question')),
        ':m' => trim((string)($data['message'] ?? '')),
    ]);
    return (int)$pdo->lastInsertId();
}

/**
 * Normalize conferencing platform key to canonical 'meet' | 'zoom' | 'viber'.
 */
function db_normalize_meeting_platform(string $raw): string
{
    $low = strtolower(trim($raw));
    if (str_contains($low, 'zoom')) {
        return 'zoom';
    }
    if (str_contains($low, 'viber') || str_contains($low, 'whatsapp') || $low === 'wa') {
        return 'viber';
    }
    return 'meet';
}

/**
 * Validate and normalize an admin-entered link/ID/number for Google Meet, Zoom, or WhatsApp/Viber.
 */
function db_normalize_meeting_link_input(string $platform, string $rawUrl, string $passcode = ''): array
{
    $plat = db_normalize_meeting_platform($platform);
    $raw = trim($rawUrl);
    $passcode = trim($passcode);

    if ($raw === '') {
        return ['ok' => true, 'clearing' => true, 'url' => '', 'viber_url' => '', 'display' => '', 'raw_input' => '', 'passcode' => ''];
    }
    if (preg_match('/^\s*(javascript|data|vbscript):/i', $raw)) {
        return ['ok' => false, 'message' => 'Unsafe link protocol rejected. Please enter a valid meeting link or phone number.'];
    }

    if ($plat === 'meet') {
        if (preg_match('/^https?:\/\//i', $raw)) {
            $url = $raw;
        } elseif (stripos($raw, 'meet.google.com/') !== false || str_contains($raw, '.')) {
            $url = 'https://' . ltrim($raw, '/');
        } else {
            $cleanCode = preg_replace('/[^A-Za-z0-9\-]/', '', $raw) ?? '';
            if (strlen($cleanCode) < 3) {
                return ['ok' => false, 'message' => 'Please enter a valid Google Meet link (e.g. https://meet.google.com/abc-defg-hij) or room code.'];
            }
            $url = 'https://meet.google.com/' . $cleanCode;
        }
        $display = preg_replace('/^https?:\/\//i', '', $url) ?? $url;
        return ['ok' => true, 'clearing' => false, 'url' => $url, 'viber_url' => '', 'display' => $display, 'raw_input' => $raw, 'passcode' => ''];
    }

    if ($plat === 'zoom') {
        if (preg_match('/^https?:\/\//i', $raw)) {
            $url = $raw;
        } elseif (stripos($raw, 'zoom.us') !== false || str_contains($raw, '.')) {
            $url = 'https://' . ltrim($raw, '/');
        } else {
            $digits = preg_replace('/\D+/', '', $raw) ?? '';
            if (strlen($digits) < 6) {
                return ['ok' => false, 'message' => 'Please enter a valid Zoom link (e.g. https://zoom.us/j/1234567890) or numeric Zoom Meeting ID.'];
            }
            $url = 'https://zoom.us/j/' . $digits . ($passcode !== '' ? ('?pwd=' . rawurlencode($passcode)) : '');
        }
        if ($passcode !== '' && !str_contains($url, 'pwd=')) {
            $url .= (str_contains($url, '?') ? '&' : '?') . 'pwd=' . rawurlencode($passcode);
        }
        $display = preg_replace('/^https?:\/\//i', '', $url) ?? $url;
        return ['ok' => true, 'clearing' => false, 'url' => $url, 'viber_url' => '', 'display' => $display, 'raw_input' => $raw, 'passcode' => $passcode];
    }

    // WhatsApp / Viber
    if (preg_match('/^viber:\/\//i', $raw)) {
        return ['ok' => true, 'clearing' => false, 'url' => $raw, 'viber_url' => $raw, 'display' => $raw, 'raw_input' => $raw, 'passcode' => ''];
    }
    if (preg_match('/^https?:\/\//i', $raw)) {
        $display = preg_replace('/^https?:\/\//i', '', $raw) ?? $raw;
        return ['ok' => true, 'clearing' => false, 'url' => $raw, 'viber_url' => $raw, 'display' => $display, 'raw_input' => $raw, 'passcode' => ''];
    }
    if (preg_match('/^(?:wa\.me|api\.whatsapp\.com|invite\.viber\.com)\//i', $raw)) {
        $url = 'https://' . ltrim($raw, '/');
        return ['ok' => true, 'clearing' => false, 'url' => $url, 'viber_url' => $url, 'display' => $raw, 'raw_input' => $raw, 'passcode' => ''];
    }
    // Treat as mobile number
    $digits = preg_replace('/\D+/', '', $raw) ?? '';
    if (strlen($digits) < 7) {
        return ['ok' => false, 'message' => 'Please enter a WhatsApp/Viber link (https://wa.me/...) or valid mobile number (e.g. +63 917 555 0199).'];
    }
    if (str_starts_with($digits, '09') && strlen($digits) === 11) {
        $digits = '63' . substr($digits, 1);
    } elseif (strlen($digits) === 10 && str_starts_with($digits, '9')) {
        $digits = '63' . $digits;
    }
    $waUrl = 'https://wa.me/' . $digits;
    $viberUrl = 'viber://chat?number=%2B' . $digits;
    return [
        'ok' => true,
        'clearing' => false,
        'url' => $waUrl,
        'viber_url' => $viberUrl,
        'display' => '+' . $digits . ' (WhatsApp / Viber)',
        'raw_input' => $raw,
        'passcode' => '',
    ];
}

/**
 * Read real admin-configured meeting links (strictly locked when empty) from an application row.
 */
function db_get_application_meeting_links(?array $appRow): array
{
    $fd = [];
    if (is_array($appRow) && !empty($appRow['form_data'])) {
        $dec = is_array($appRow['form_data']) ? $appRow['form_data'] : json_decode((string)$appRow['form_data'], true);
        if (is_array($dec)) {
            $fd = $dec;
        }
    }
    $saved = is_array($fd['meeting_links'] ?? null) ? $fd['meeting_links'] : [];

    // Adopter's preferred platform from application answers (used only as default tab selection)
    $prefRaw = (string)($fd['platform'] ?? ($fd['answers']['platform'] ?? 'meet'));
    $defaultPref = db_normalize_meeting_platform($prefRaw);

    $buildEntry = static function (string $key) use ($saved): array {
        $row = is_array($saved[$key] ?? null) ? $saved[$key] : [];
        $url = trim((string)($row['url'] ?? ''));
        $unlocked = ($url !== '');
        $display = trim((string)($row['display'] ?? ''));
        if ($display === '' && $url !== '') {
            $display = preg_replace('/^https?:\/\//i', '', $url) ?? $url;
        }
        return [
            'url' => $url,
            'viber_url' => trim((string)($row['viber_url'] ?? $url)),
            'display' => $display,
            'raw_input' => trim((string)($row['raw_input'] ?? $url)),
            'passcode' => trim((string)($row['passcode'] ?? '')),
            'unlocked' => $unlocked,
            'updated_by' => trim((string)($row['updated_by'] ?? '')),
            'updated_at' => trim((string)($row['updated_at'] ?? '')),
        ];
    };

    $meet = $buildEntry('meet');
    $zoom = $buildEntry('zoom');
    $viber = $buildEntry('viber');

    $unlockedPlatforms = [];
    if ($meet['unlocked']) $unlockedPlatforms[] = 'meet';
    if ($zoom['unlocked']) $unlockedPlatforms[] = 'zoom';
    if ($viber['unlocked']) $unlockedPlatforms[] = 'viber';

    $savedActive = isset($saved['active_platform']) ? db_normalize_meeting_platform((string)$saved['active_platform']) : '';
    if ($savedActive !== '' && in_array($savedActive, $unlockedPlatforms, true)) {
        $activePlatform = $savedActive;
    } elseif (!empty($unlockedPlatforms)) {
        $activePlatform = $unlockedPlatforms[0];
    } else {
        $activePlatform = $defaultPref;
    }

    return [
        'meet' => $meet,
        'zoom' => $zoom,
        'viber' => $viber,
        'active_platform' => $activePlatform,
        'adopter_preference' => $defaultPref,
        'any_unlocked' => !empty($unlockedPlatforms),
        'unlocked_count' => count($unlockedPlatforms),
        'unlocked_platforms' => $unlockedPlatforms,
    ];
}

/**
 * Save or clear an admin conferencing link for Google Meet, Zoom, or WhatsApp/Viber on an application.
 * Syncs immediately across Adoption Review, Admin Meet & Greet, and Adopter Dashboard_MeetAndGreet.php.
 */
function db_save_application_meeting_link(int|string $appIdOrRef, string $platform, string $rawUrl, string $adminActor = '', string $passcode = ''): array
{
    $app = db_get_application($appIdOrRef);
    if (!$app) {
        return ['ok' => false, 'message' => 'Application record could not be found in the database.'];
    }

    $plat = db_normalize_meeting_platform($platform);
    $norm = db_normalize_meeting_link_input($plat, $rawUrl, $passcode);
    if (empty($norm['ok'])) {
        return ['ok' => false, 'message' => (string)($norm['message'] ?? 'Invalid meeting link.')];
    }

    $fd = [];
    if (!empty($app['form_data'])) {
        $dec = is_array($app['form_data']) ? $app['form_data'] : json_decode((string)$app['form_data'], true);
        if (is_array($dec)) {
            $fd = $dec;
        }
    }
    if (!isset($fd['meeting_links']) || !is_array($fd['meeting_links'])) {
        $fd['meeting_links'] = [];
    }

    $actor = trim($adminActor) !== '' ? trim($adminActor) : 'Shelter Admin';
    $now = date('Y-m-d H:i:s');
    $platLabels = ['meet' => 'Google Meet', 'zoom' => 'Zoom Video', 'viber' => 'WhatsApp / Viber'];
    $platLabel = $platLabels[$plat] ?? 'Video Call';

    if (!empty($norm['clearing'])) {
        $fd['meeting_links'][$plat] = [
            'url' => '',
            'viber_url' => '',
            'display' => '',
            'raw_input' => '',
            'passcode' => '',
            'updated_by' => $actor,
            'updated_at' => $now,
        ];
        // Pick another unlocked platform if active_platform was cleared
        if (($fd['meeting_links']['active_platform'] ?? '') === $plat) {
            $fallbackPlat = '';
            foreach (['meet', 'zoom', 'viber'] as $cand) {
                if (!empty($fd['meeting_links'][$cand]['url'])) {
                    $fallbackPlat = $cand;
                    break;
                }
            }
            $fd['meeting_links']['active_platform'] = $fallbackPlat;
        }
    } else {
        $fd['meeting_links'][$plat] = [
            'url' => $norm['url'],
            'viber_url' => $norm['viber_url'],
            'display' => $norm['display'],
            'raw_input' => $norm['raw_input'],
            'passcode' => $norm['passcode'],
            'updated_by' => $actor,
            'updated_at' => $now,
        ];
        $fd['meeting_links']['active_platform'] = $plat;
    }

    $pdo = db_get_connection();
    $jsonFd = json_encode($fd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $stmt = $pdo->prepare("UPDATE adoption_applications SET form_data = :fd, updated_at = CURRENT_TIMESTAMP WHERE id = :id");
    $ok = $stmt->execute([':fd' => $jsonFd, ':id' => (int)$app['id']]);
    if (!$ok) {
        return ['ok' => false, 'message' => 'Database error while saving conferencing link.'];
    }

    $app['form_data'] = $jsonFd;
    $links = db_get_application_meeting_links($app);

    if (function_exists('db_log_staff_audit')) {
        db_log_staff_audit([
            'action_type' => !empty($norm['clearing']) ? 'meeting_link_locked' : 'meeting_link_unlocked',
            'target_ref' => (string)($app['reference_id'] ?? ('APP-' . $app['id'])),
            'summary' => !empty($norm['clearing'])
                ? ("Locked/removed {$platLabel} conferencing link for {$app['applicant_name']} ({$app['pet_name']}).")
                : ("Added and unlocked {$platLabel} link ({$norm['display']}) for {$app['applicant_name']} ({$app['pet_name']})."),
            'actor_name' => $actor,
        ]);
    }

    return [
        'ok' => true,
        'platform' => $plat,
        'unlocked' => empty($norm['clearing']),
        'message' => !empty($norm['clearing'])
            ? "{$platLabel} link removed — platform is now locked across all 3 pages."
            : "{$platLabel} link saved and unlocked across Adoption Review, Meet & Greet, and Adopter Dashboard!",
        'meeting_links' => $links,
    ];
}

/**
 * Read and normalize adoption fee payment settlement & admin verification status for an application.
 */
function db_get_payment_settlement(?array $appRow): array
{
    $fd = [];
    if (is_array($appRow) && !empty($appRow['form_data'])) {
        $dec = is_array($appRow['form_data']) ? $appRow['form_data'] : json_decode((string)$appRow['form_data'], true);
        if (is_array($dec)) {
            $fd = $dec;
        }
    }
    $pay = is_array($fd['payment_settlement'] ?? null) ? $fd['payment_settlement'] : null;
    $proofName = is_array($pay) ? trim((string)($pay['proof_name'] ?? '')) : '';
    $proofPath = is_array($pay) ? trim((string)($pay['proof_path'] ?? '')) : '';
    $refNum = is_array($pay) ? trim((string)($pay['reference_number'] ?? '')) : '';
    $submittedAt = is_array($pay) ? trim((string)($pay['submitted_at'] ?? '')) : '';

    $submitted = is_array($pay)
        && $submittedAt !== ''
        && $refNum !== ''
        && $proofName !== ''
        && $proofName !== 'gcash_payment_receipt_1500php_sample.png'
        && $proofPath !== '';

    if (!$submitted) {
        return [
            'submitted' => false,
            'verification_status' => 'none',
            'is_verified' => false,
            'is_rejected' => false,
            'is_pending' => false,
            'status' => 'Awaiting Submission',
            'channel' => '',
            'reference_number' => '',
            'amount' => '',
            'proof_name' => '',
            'proof_size' => '',
            'proof_path' => '',
            'submitted_at' => '',
            'verified_by' => '',
            'verified_at' => '',
            'admin_note' => '',
        ];
    }

    $vRaw = strtolower(trim((string)($pay['verification_status'] ?? '')));
    if ($vRaw === '') {
        $stLow = strtolower(trim((string)($pay['status'] ?? '')));
        if (str_contains($stLow, 'verified') || str_contains($stLow, 'approved')) {
            $vRaw = 'verified';
        } elseif (str_contains($stLow, 'reject') || str_contains($stLow, 're-upload') || str_contains($stLow, 'correction')) {
            $vRaw = 'rejected';
        } else {
            $vRaw = 'pending';
        }
    }
    if (!in_array($vRaw, ['pending', 'verified', 'rejected'], true)) {
        $vRaw = 'pending';
    }

    $statusText = trim((string)($pay['status'] ?? ''));
    if ($vRaw === 'verified' && $statusText === '') {
        $statusText = 'Verified & Approved';
    } elseif ($vRaw === 'rejected' && $statusText === '') {
        $statusText = 'Needs Correction — Re-upload Required';
    } elseif ($statusText === '') {
        $statusText = 'Submitted for Verification';
    }

    return [
        'submitted' => true,
        'verification_status' => $vRaw,
        'is_verified' => ($vRaw === 'verified'),
        'is_rejected' => ($vRaw === 'rejected'),
        'is_pending' => ($vRaw === 'pending'),
        'status' => $statusText,
        'channel' => trim((string)($pay['channel'] ?? 'GCash')),
        'reference_number' => $refNum,
        'amount' => trim((string)($pay['amount'] ?? '')),
        'proof_name' => $proofName,
        'proof_size' => trim((string)($pay['proof_size'] ?? 'Uploaded')),
        'proof_path' => $proofPath,
        'submitted_at' => $submittedAt,
        'verified_by' => trim((string)($pay['verified_by'] ?? '')),
        'verified_at' => trim((string)($pay['verified_at'] ?? '')),
        'admin_note' => trim((string)($pay['admin_note'] ?? '')),
    ];
}

/**
 * Admin verifies/approves or rejects an adopter's uploaded adoption fee payment proof.
 * Syncs across Ready for Adoption, Adoption Contracts, Adoption Review, and Adopter Stage 03 Dashboard.
 */
function db_review_payment_settlement(int|string $appIdOrRef, string $decision, string $adminActor = '', string $note = ''): array
{
    $app = db_get_application($appIdOrRef);
    if (!$app) {
        return ['ok' => false, 'message' => 'Application record could not be found.'];
    }

    $payInfo = db_get_payment_settlement($app);
    if (empty($payInfo['submitted'])) {
        return ['ok' => false, 'message' => 'No payment receipt has been submitted by the adopter yet.'];
    }

    $decLow = strtolower(trim($decision));
    if (!in_array($decLow, ['verify', 'approve', 'verified', 'reject', 'rejected'], true)) {
        return ['ok' => false, 'message' => 'Invalid payment verification decision.'];
    }
    $isApprove = in_array($decLow, ['verify', 'approve', 'verified'], true);

    $fd = [];
    if (!empty($app['form_data'])) {
        $dec = is_array($app['form_data']) ? $app['form_data'] : json_decode((string)$app['form_data'], true);
        if (is_array($dec)) {
            $fd = $dec;
        }
    }
    if (!isset($fd['payment_settlement']) || !is_array($fd['payment_settlement'])) {
        return ['ok' => false, 'message' => 'Payment settlement record is missing.'];
    }

    $actor = trim($adminActor) !== '' ? trim($adminActor) : 'Shelter Administrator';
    $now = date('Y-m-d H:i:s');
    $cleanNote = mb_substr(trim($note), 0, 300);

    $fd['payment_settlement']['verification_status'] = $isApprove ? 'verified' : 'rejected';
    $fd['payment_settlement']['status'] = $isApprove
        ? 'Verified & Approved'
        : 'Needs Correction — Re-upload Required';
    $fd['payment_settlement']['verified_by'] = $actor;
    $fd['payment_settlement']['verified_at'] = $now;
    $fd['payment_settlement']['admin_note'] = $cleanNote !== ''
        ? $cleanNote
        : ($isApprove
            ? 'Receipt reference confirmed by shelter finance desk. Pickup QR & Welcome Home Digital Kit unlocked.'
            : 'Receipt could not be verified. Please double-check the reference number and upload a clearer screenshot.');

    $pdo = db_get_connection();
    $jsonFd = json_encode($fd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $ok = $pdo->prepare("UPDATE adoption_applications SET form_data = :fd, updated_at = CURRENT_TIMESTAMP WHERE id = :id")
        ->execute([':fd' => $jsonFd, ':id' => (int)$app['id']]);

    if (!$ok) {
        return ['ok' => false, 'message' => 'Database error while updating payment verification status.'];
    }

    $app['form_data'] = $jsonFd;
    $updatedPayment = db_get_payment_settlement($app);

    if (function_exists('db_log_staff_audit')) {
        db_log_staff_audit([
            'action_type' => $isApprove ? 'payment_verified' : 'payment_rejected',
            'target_ref' => (string)($app['reference_id'] ?? ('APP-' . $app['id'])),
            'summary' => $isApprove
                ? ("Verified & approved adoption fee proof (Ref #{$payInfo['reference_number']}, {$payInfo['channel']}) for {$app['applicant_name']} ({$app['pet_name']}).")
                : ("Requested payment receipt re-upload (Ref #{$payInfo['reference_number']}) for {$app['applicant_name']} ({$app['pet_name']}): {$fd['payment_settlement']['admin_note']}"),
            'actor_name' => $actor,
        ]);
    }

    return [
        'ok' => true,
        'decision' => $isApprove ? 'verified' : 'rejected',
        'message' => $isApprove
            ? "Payment proof (Ref #{$payInfo['reference_number']}) verified and approved! Adopter's dashboard is now unlocked."
            : "Payment proof flagged for re-upload. Adopter has been notified to submit a corrected receipt.",
        'payment_settlement' => $updatedPayment,
    ];
}
