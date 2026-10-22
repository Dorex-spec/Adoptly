<?php
declare(strict_types=1);

/**
 * Database connection and query helper for Adoptly Adoption Management System.
 * Connects natively to XAMPP MySQL / MariaDB (adoptly_db) on localhost.
 * Automatically initializes database and tables with zero dummy data.
 * Falls back seamlessly to SQLite if the MySQL service in XAMPP is stopped.
 */

function db_get_connection(): PDO
{
    static $pdo = null;
    if ($pdo !== null) {
        return $pdo;
    }

    $dbDir = __DIR__;
    if (!is_dir($dbDir)) {
        mkdir($dbDir, 0777, true);
    }

    // 1. Check for custom config file
    $configFile = $dbDir . '/config.php';
    $custom = file_exists($configFile) ? (require $configFile) : [];
    $mysqlDb = (string)($custom['db_name'] ?? (getenv('DB_NAME') ?: 'adoptly_db'));

    // 2. Candidate MySQL connection targets for XAMPP
    $candidates = [];
    if (!empty($custom['host'])) {
        $candidates[] = [
            'host' => (string)$custom['host'],
            'port' => (int)($custom['port'] ?? 3306),
            'user' => (string)($custom['user'] ?? 'root'),
            'pass' => (string)($custom['pass'] ?? ''),
        ];
    }

    // Standard XAMPP Windows MySQL profiles
    $standardHosts = ['127.0.0.1', 'localhost', '[::1]'];
    $standardPorts = [3306, 3307];
    $standardPasses = ['', 'root'];

    foreach ($standardHosts as $h) {
        foreach ($standardPorts as $p) {
            foreach ($standardPasses as $pw) {
                $candidates[] = [
                    'host' => $h,
                    'port' => $p,
                    'user' => 'root',
                    'pass' => $pw,
                ];
            }
        }
    }

    // 3. Attempt connecting to MySQL on XAMPP localhost
    foreach ($candidates as $cand) {
        try {
            // First connect without db to ensure adoptly_db exists
            $serverDsn = "mysql:host={$cand['host']};port={$cand['port']}";
            $serverPdo = new PDO($serverDsn, $cand['user'], $cand['pass'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_TIMEOUT => 2,
            ]);
            $serverPdo->exec("CREATE DATABASE IF NOT EXISTS `{$mysqlDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

            // Connect to adoptly_db
            $dbDsn = "mysql:host={$cand['host']};port={$cand['port']};dbname={$mysqlDb};charset=utf8mb4";
            $pdo = new PDO($dbDsn, $cand['user'], $cand['pass'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);

            db_initialize_tables($pdo, 'mysql');
            db_sync_sqlite_to_mysql($pdo);

            return $pdo;
        } catch (Throwable $e) {
            // Try next candidate
            continue;
        }
    }

    // 4. Fallback to SQLite if MySQL is offline
    $sqliteFile = $dbDir . '/adoptly.sqlite';
    $pdo = new PDO("sqlite:" . $sqliteFile, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    db_initialize_tables($pdo, 'sqlite');
    return $pdo;
}

function db_initialize_tables(PDO $pdo, string $driver): void
{
    if ($driver === 'mysql') {
        // Users table
        $pdo->exec("CREATE TABLE IF NOT EXISTS `users` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `email` VARCHAR(150) UNIQUE NOT NULL,
            `full_name` VARCHAR(150) NOT NULL,
            `password_hash` VARCHAR(255) DEFAULT '',
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");

        // Adoption applications table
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
            `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
            `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX `idx_user_email` (`user_email`),
            INDEX `idx_tab_category` (`tab_category`),
            INDEX `idx_stage` (`stage`),
            INDEX `idx_pet_name` (`pet_name`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;");
    } else {
        // Users table (SQLite)
        $pdo->exec("CREATE TABLE IF NOT EXISTS users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            email VARCHAR(150) UNIQUE NOT NULL,
            full_name VARCHAR(150) NOT NULL,
            password_hash VARCHAR(255) DEFAULT '',
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );");

        // Adoption applications table (SQLite)
        $pdo->exec("CREATE TABLE IF NOT EXISTS adoption_applications (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_email VARCHAR(150) NOT NULL,
            reference_id VARCHAR(50) UNIQUE NOT NULL,
            applicant_name VARCHAR(100) NOT NULL,
            email VARCHAR(150) NOT NULL,
            phone VARCHAR(50) DEFAULT '',
            location VARCHAR(100) DEFAULT '',
            pet_name VARCHAR(100) NOT NULL,
            pet_type VARCHAR(50) DEFAULT 'Cat',
            pet_breed VARCHAR(100) DEFAULT '',
            pet_id VARCHAR(50) DEFAULT '',
            pet_photo VARCHAR(255) DEFAULT '',
            shelter_location VARCHAR(100) DEFAULT 'Austin Animal Center',
            tab_category VARCHAR(50) DEFAULT 'review_applications',
            stage INT DEFAULT 1,
            status VARCHAR(50) DEFAULT 'pending_review',
            status_label VARCHAR(50) DEFAULT 'Under Review',
            reviewer VARCHAR(100) DEFAULT 'Unassigned',
            sla_badge VARCHAR(50) DEFAULT 'Just Now',
            sla_type VARCHAR(20) DEFAULT 'normal',
            household_info TEXT,
            care_experience TEXT,
            income_range VARCHAR(50) DEFAULT '',
            documents_status VARCHAR(100) DEFAULT 'Pending Initial Review',
            interview_slot VARCHAR(150) DEFAULT '',
            notes TEXT,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
        );");
    }

    // Safe column migrations for user profile & form data JSON persistence
    $alterStatements = ($driver === 'mysql') ? [
        "ALTER TABLE `users` ADD COLUMN `profile_json` LONGTEXT NULL",
        "ALTER TABLE `adoption_applications` ADD COLUMN `form_data` LONGTEXT NULL",
    ] : [
        "ALTER TABLE users ADD COLUMN profile_json TEXT",
        "ALTER TABLE adoption_applications ADD COLUMN form_data TEXT",
    ];

    foreach ($alterStatements as $sql) {
        try {
            $pdo->exec($sql);
        } catch (Throwable $e) {
            // Already migrated or existing column
        }
    }
}

/**
 * Automatically migrate any offline SQLite records into MySQL once MySQL connects.
 */
function db_sync_sqlite_to_mysql(PDO $mysqlPdo): void
{
    $sqliteFile = __DIR__ . '/adoptly.sqlite';
    if (!file_exists($sqliteFile)) {
        return;
    }

    try {
        $sqlite = new PDO("sqlite:" . $sqliteFile, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);

        // Sync users
        $users = $sqlite->query("SELECT * FROM users")->fetchAll();
        $insUser = $mysqlPdo->prepare("INSERT IGNORE INTO users (email, full_name, password_hash, created_at) VALUES (:email, :full_name, :hash, :created_at)");
        foreach ($users as $u) {
            $insUser->execute([
                ':email' => $u['email'],
                ':full_name' => $u['full_name'],
                ':hash' => $u['password_hash'] ?? '',
                ':created_at' => $u['created_at'] ?? date('Y-m-d H:i:s'),
            ]);
        }

        // Sync adoption applications
        $apps = $sqlite->query("SELECT * FROM adoption_applications")->fetchAll();
        $insApp = $mysqlPdo->prepare("INSERT IGNORE INTO adoption_applications (
            user_email, reference_id, applicant_name, email, phone, location,
            pet_name, pet_type, pet_breed, pet_id, pet_photo, shelter_location,
            tab_category, stage, status, status_label, reviewer,
            sla_badge, sla_type, household_info, care_experience, income_range,
            documents_status, interview_slot, notes, created_at
        ) VALUES (
            :user_email, :reference_id, :applicant_name, :email, :phone, :location,
            :pet_name, :pet_type, :pet_breed, :pet_id, :pet_photo, :shelter_location,
            :tab_category, :stage, :status, :status_label, :reviewer,
            :sla_badge, :sla_type, :household_info, :care_experience, :income_range,
            :documents_status, :interview_slot, :notes, :created_at
        )");
        foreach ($apps as $a) {
            $insApp->execute([
                ':user_email' => $a['user_email'],
                ':reference_id' => $a['reference_id'],
                ':applicant_name' => $a['applicant_name'],
                ':email' => $a['email'],
                ':phone' => $a['phone'] ?? '',
                ':location' => $a['location'] ?? '',
                ':pet_name' => $a['pet_name'],
                ':pet_type' => $a['pet_type'] ?? 'Cat',
                ':pet_breed' => $a['pet_breed'] ?? '',
                ':pet_id' => $a['pet_id'] ?? '',
                ':pet_photo' => $a['pet_photo'] ?? '',
                ':shelter_location' => $a['shelter_location'] ?? 'Austin Animal Center',
                ':tab_category' => $a['tab_category'] ?? 'review_applications',
                ':stage' => (int)($a['stage'] ?? 1),
                ':status' => $a['status'] ?? 'pending_review',
                ':status_label' => $a['status_label'] ?? 'Under Review',
                ':reviewer' => $a['reviewer'] ?? 'Unassigned',
                ':sla_badge' => $a['sla_badge'] ?? 'Just Now',
                ':sla_type' => $a['sla_type'] ?? 'normal',
                ':household_info' => $a['household_info'] ?? '',
                ':care_experience' => $a['care_experience'] ?? '',
                ':income_range' => $a['income_range'] ?? '',
                ':documents_status' => $a['documents_status'] ?? 'Pending Initial Review',
                ':interview_slot' => $a['interview_slot'] ?? '',
                ':notes' => $a['notes'] ?? '',
                ':created_at' => $a['created_at'] ?? date('Y-m-d H:i:s'),
            ]);
        }
    } catch (Throwable $_) {}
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
    $profileJson = $profileData !== null ? json_encode($profileData) : null;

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
 * Fetch applications filtered by tab category, search keyword, or species.
 */
function db_get_applications(?string $tabCategory = null, ?string $search = null, ?string $species = null): array
{
    $pdo = db_get_connection();
    $conditions = [];
    $params = [];

    if ($tabCategory !== null && $tabCategory !== '' && $tabCategory !== 'all') {
        $conditions[] = "tab_category = :tab_category";
        $params[':tab_category'] = $tabCategory;
    }

    if ($search !== null && trim($search) !== '') {
        $conditions[] = "(applicant_name LIKE :search OR pet_name LIKE :search OR email LIKE :search OR reference_id LIKE :search)";
        $params[':search'] = '%' . trim($search) . '%';
    }

    if ($species !== null && trim($species) !== '' && strtolower($species) !== 'all') {
        $conditions[] = "LOWER(pet_type) = :species";
        $params[':species'] = strtolower(trim($species));
    }

    $whereClause = $conditions ? 'WHERE ' . implode(' AND ', $conditions) : '';
    $sql = "SELECT * FROM adoption_applications {$whereClause} ORDER BY id DESC";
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
 * Fetch application for a specific user email.
 */
function db_get_user_application(string $userEmail): ?array
{
    $pdo = db_get_connection();
    $stmt = $pdo->prepare("SELECT * FROM adoption_applications WHERE user_email = :email OR email = :email ORDER BY id DESC LIMIT 1");
    $stmt->execute([':email' => strtolower(trim($userEmail))]);
    $app = $stmt->fetch();
    return $app ?: null;
}

/**
 * Save or update an applicant's application.
 */
function db_save_or_update_application(array $data): int
{
    $pdo = db_get_connection();
    $userEmail = strtolower(trim((string)($data['user_email'] ?? ($data['email'] ?? ''))));
    $refId = $data['reference_id'] ?? ('#APP-' . strtoupper(substr(md5($userEmail . uniqid('', true)), 0, 6)));

    // Check if existing application by reference_id or user_email
    $existing = db_get_application($refId);
    if (!$existing && $userEmail !== '') {
        $existing = db_get_user_application($userEmail);
        if ($existing) {
            $refId = $existing['reference_id'];
        }
    }

    $formData = $data['form_data'] ?? ($existing['form_data'] ?? null);
    if (is_array($formData)) {
        $formData = json_encode($formData);
    }

    if ($existing) {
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
            tab_category = :tab_category,
            stage = :stage,
            status = :status,
            status_label = :status_label,
            reviewer = :reviewer,
            documents_status = :documents_status,
            interview_slot = :interview_slot,
            notes = :notes,
            form_data = :form_data,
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
            ':tab_category' => $data['tab_category'] ?? $existing['tab_category'],
            ':stage' => (int)($data['stage'] ?? $existing['stage']),
            ':status' => $data['status'] ?? $existing['status'],
            ':status_label' => $data['status_label'] ?? $existing['status_label'],
            ':reviewer' => $data['reviewer'] ?? $existing['reviewer'],
            ':documents_status' => $data['documents_status'] ?? $existing['documents_status'],
            ':interview_slot' => $data['interview_slot'] ?? $existing['interview_slot'],
            ':notes' => $data['notes'] ?? $existing['notes'],
            ':form_data' => $formData,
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
        ':location' => $data['location'] ?? 'Austin, TX',
        ':pet_name' => $data['pet_name'] ?? 'Pet',
        ':pet_type' => $data['pet_type'] ?? 'Cat',
        ':pet_breed' => $data['pet_breed'] ?? '',
        ':pet_id' => $data['pet_id'] ?? ('#' . strtoupper(substr($data['pet_type'] ?? 'PET', 0, 3)) . '-' . rand(1000, 9999)),
        ':pet_photo' => $data['pet_photo'] ?? 'photos/BROWSE PAGE/BELLA.jpg',
        ':shelter_location' => $data['shelter_location'] ?? 'Austin Animal Center',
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
 * Updates application pipeline stage.
 */
function db_update_application_stage(string $referenceIdOrEmail, string $tabCategory, int $stage, string $status, string $statusLabel): bool
{
    $pdo = db_get_connection();
    $sql = "UPDATE adoption_applications SET
        tab_category = :tab_category,
        stage = :stage,
        status = :status,
        status_label = :status_label,
        updated_at = CURRENT_TIMESTAMP
        WHERE reference_id = :ref OR user_email = :ref OR email = :ref";
    $stmt = $pdo->prepare($sql);
    return $stmt->execute([
        ':tab_category' => $tabCategory,
        ':stage' => $stage,
        ':status' => $status,
        ':status_label' => $statusLabel,
        ':ref' => $referenceIdOrEmail,
    ]);
}

/**
 * Restores user session, profile, and active adoption milestone state from SQL database.
 */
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

    // Set user authentication state
    $_SESSION['loggedInUser'] = $user['email'];
    if (!empty($user['full_name'])) {
        $_SESSION['full_name'] = $user['full_name'];
    }

    // Restore adopter profile if stored in user record
    if (!empty($user['profile_json'])) {
        $savedProf = json_decode($user['profile_json'], true);
        if (is_array($savedProf)) {
            $_SESSION['adopter_profile'] = $savedProf;
            if (!empty($savedProf['photo'])) {
                $_SESSION['profile_photo'] = $savedProf['photo'];
            }
        }
    }

    // Restore adoption application and milestones
    $app = db_get_user_application($email);
    if ($app) {
        $_SESSION['adoption_submitted'] = true;
        $_SESSION['current_app_ref'] = $app['reference_id'];
        $_SESSION['target_pet'] = $app['pet_name'];
        $_SESSION['adoption_milestone_stage'] = max(1, (int)$app['stage']);
        $_SESSION['adoption_decision'] = ($app['status'] === 'rejected' ? 'rejected' : 'approved');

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

    // Save user profile state
    if (!empty($adopter)) {
        db_save_user($email, $fullName ?: $email, '', $adopter);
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
        $petImg = 'photos/BROWSE PAGE/' . strtoupper($targetPet) . '.jpg';
        if (!file_exists(__DIR__ . '/../' . $petImg)) {
            $petImg = 'photos/BROWSE PAGE/BELLA.jpg';
        }

        $stage = max(1, (int)($_SESSION['adoption_milestone_stage'] ?? ($userApp['stage'] ?? 1)));
        $decision = $_SESSION['adoption_decision'] ?? ($userApp['status'] ?? 'pending_review');

        $tabCategory = match ($stage) {
            1 => 'verify_documents',
            2 => 'schedule_interviews',
            default => 'record_adoptions',
        };
        $status = ($decision === 'rejected') ? 'rejected' : (($stage >= 3) ? 'approved' : (($stage === 2) ? 'interview_scheduled' : 'verify_docs'));
        $statusLabel = match ($status) {
            'rejected' => 'Application Rejected',
            'approved' => 'Adopted / Finalized',
            'interview_scheduled' => 'Interview Scheduled',
            default => 'Docs in Review',
        };

        db_save_or_update_application([
            'reference_id' => $refId,
            'user_email' => $email,
            'applicant_name' => $fullName ?: 'Applicant',
            'email' => $email,
            'phone' => trim((string)($adopter['phone'] ?? ($ans['phone'] ?? ''))),
            'location' => trim((string)($adopter['address'] ?? ($ans['address'] ?? 'Austin, TX'))),
            'pet_name' => $targetPet,
            'pet_type' => ucfirst(trim((string)($ans['intent'] ?? 'Cat')) ?: 'Cat'),
            'pet_photo' => $petImg,
            'tab_category' => $tabCategory,
            'stage' => $stage,
            'status' => $status,
            'status_label' => $statusLabel,
            'form_data' => json_encode($ans),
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
function db_resolve_pet_photo(?string $petName, bool $isAdmin = false): string
{
    $prefix = $isAdmin ? '../' : '';
    $fallback = $prefix . 'photos/BROWSE PAGE/BELLA.jpg';

    if (!$petName || trim($petName) === '') {
        return $fallback;
    }

    $clean = strtolower(trim($petName));
    $root = dirname(__DIR__); // Root folder of repository

    // 1. Search in photos/images/pet/
    $petDir = $root . '/photos/images/pet';
    if (is_dir($petDir)) {
        $files = scandir($petDir);
        foreach ($files as $f) {
            if ($f === '.' || $f === '..') continue;
            $fName = strtolower(pathinfo($f, PATHINFO_FILENAME));
            if ($fName === $clean || str_starts_with($fName, $clean . ' ') || str_starts_with($fName, $clean . '(')) {
                return $prefix . 'photos/images/pet/' . $f;
            }
        }
    }

    // 2. Search in photos/images/
    $imgDir = $root . '/photos/images';
    if (is_dir($imgDir)) {
        $files = scandir($imgDir);
        foreach ($files as $f) {
            if ($f === '.' || $f === '..') continue;
            $fName = strtolower(pathinfo($f, PATHINFO_FILENAME));
            if ($fName === $clean || str_starts_with($fName, $clean . ' ') || str_starts_with($fName, $clean . '(')) {
                return $prefix . 'photos/images/' . $f;
            }
        }
    }

    // 3. Search in photos/BROWSE PAGE/
    $bpDir = $root . '/photos/BROWSE PAGE';
    if (is_dir($bpDir)) {
        $files = scandir($bpDir);
        foreach ($files as $f) {
            if ($f === '.' || $f === '..') continue;
            $fName = strtolower(pathinfo($f, PATHINFO_FILENAME));
            if ($fName === $clean || str_starts_with($fName, $clean . ' ') || str_starts_with($fName, $clean . '(')) {
                return $prefix . 'photos/BROWSE PAGE/' . $f;
            }
        }
    }

    // 4. Special named aliases
    $special = [
        'barnaby' => 'photos/images/pet/browny.jpg',
        'mochi' => 'photos/images/pet/Bunbun.jpg',
    ];
    if (isset($special[$clean]) && file_exists($root . '/' . $special[$clean])) {
        return $prefix . $special[$clean];
    }

    // 5. Loose match
    if (is_dir($petDir)) {
        $files = scandir($petDir);
        foreach ($files as $f) {
            if ($f === '.' || $f === '..') continue;
            $fName = strtolower(pathinfo($f, PATHINFO_FILENAME));
            if (str_starts_with($fName, $clean) || str_starts_with($clean, $fName)) {
                return $prefix . 'photos/images/pet/' . $f;
            }
        }
    }

    return $fallback;
}

// ------------------------------------------------------------------------
// Diagnostics & Setup Dashboard (if accessed directly in browser)
// ------------------------------------------------------------------------
if (php_sapi_name() !== 'cli' && basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'db.php') {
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
      <script src="https://cdn.tailwindcss.com"></script>
      <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600;700&display=swap" rel="stylesheet">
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
