<?php 
header('Content-Type: text/html; charset=UTF-8'); 
require_once __DIR__ . '/admin_helpers.php';
admin_require_login();
admin_require_permission(['gov_id_audit', 'pipeline_approval'], 'Adopters & User Management');

// Canonical adopter role normalizer (maps legacy strings cleanly)
$normalizeAdopterRole = static function (string $raw): string {
    $r = trim($raw);
    return match (strtolower($r)) {
        'new adopter', 'adopter - first time', 'adopter - first' => 'Adopter - First Time',
        'experienced adopter', 'adopter - experienced', 'adopter - exp' => 'Adopter - Experienced',
        'volunteer / foster', 'volunteer', 'foster' => 'Volunteer / Foster',
        'home inspector' => 'Home Inspector',
        'shelter partner admin', 'shelter admin' => 'Shelter Partner Admin',
        default => $r,
    };
};

// Helper to resolve uploaded government ID path & display name across storage shapes
$extractGovIdInfo = static function (array $docs): array {
    $govDoc = is_array($docs['government_id'] ?? null) ? $docs['government_id'] : null;
    if (!$govDoc && is_array($docs['gov_id'] ?? null)) {
        $govDoc = $docs['gov_id'];
    }
    if (!$govDoc) {
        return ['doc' => null, 'raw_path' => '', 'web_path' => '', 'name' => ''];
    }
    $rawPath = trim((string)($govDoc['relative_path'] ?? $govDoc['path'] ?? $govDoc['url'] ?? ''));
    $webPath = '';
    if ($rawPath !== '') {
        if (str_starts_with($rawPath, 'http://') || str_starts_with($rawPath, 'https://') || str_starts_with($rawPath, '../')) {
            $webPath = $rawPath;
        } else {
            $webPath = '../' . ltrim(str_replace('\\', '/', $rawPath), '/');
        }
    }
    $name = trim((string)($govDoc['name'] ?? $govDoc['original_name'] ?? ''));
    return ['doc' => $govDoc, 'raw_path' => $rawPath, 'web_path' => $webPath, 'name' => $name];
};

// Helper to enrich db_get_all_users_with_stats() rows with full profile_json inspection fields
$buildUserDirectory = static function () use ($normalizeAdopterRole, $extractGovIdInfo): array {
    $rawUsers = function_exists('db_get_all_users_with_stats') ? db_get_all_users_with_stats() : [];
    $enriched = [];
    foreach ($rawUsers as $u) {
        $email = (string)($u['email'] ?? '');
        $prof = function_exists('db_get_user_profile_data') ? db_get_user_profile_data($email) : [];
        $audit = is_array($prof['admin_audit'] ?? null) ? $prof['admin_audit'] : [];
        $household = is_array($prof['household_information'] ?? null) ? $prof['household_information'] : [];
        $adoptInfo = is_array($prof['adoption_information'] ?? null) ? $prof['adoption_information'] : [];
        $docs = is_array($prof['adoption_documents'] ?? null) ? $prof['adoption_documents'] : [];
        $latestApp = is_array($u['latest_app'] ?? null) ? $u['latest_app'] : null;

        // Assigned Role (canonicalized)
        $assignedRole = $normalizeAdopterRole((string)($audit['assigned_role'] ?? ''));
        if ($assignedRole === '') {
            $expLevel = strtolower((string)($adoptInfo['experience_level'] ?? ''));
            $assignedRole = ($expLevel === 'experienced' || count($u['apps'] ?? []) > 1)
                ? 'Adopter - Experienced'
                : 'Adopter - First Time';
        }
        $roleShort = str_replace(
            ['Adopter - Experienced', 'Adopter - First Time', 'Shelter Partner Admin', 'Volunteer / Foster'],
            ['Adopter - Exp', 'Adopter - First', 'Shelter Admin', 'Volunteer'],
            $assignedRole
        );

        // Verification Status
        $govInfo = $extractGovIdInfo($docs);
        $hasGovId = ($govInfo['raw_path'] !== '');
        $verification = strtolower(trim((string)($audit['verification_status'] ?? '')));
        if ($verification === '') {
            if ($hasGovId) {
                $verification = 'verified';
            } elseif (!empty($u['app_count']) || !empty($household) || !empty($adoptInfo)) {
                $verification = 'pending';
            } else {
                $verification = 'unverified';
            }
        }

        // Housing Summary
        $ownership = trim((string)($household['residence_ownership'] ?? ''));
        $resType = trim((string)($household['residence_type'] ?? ''));
        $agreement = trim((string)($household['household_agreement'] ?? ''));
        $features = is_array($household['property_features'] ?? null) ? $household['property_features'] : [];

        if ($ownership !== '') {
            $housingPrimary = str_contains(strtolower($ownership), 'own') ? 'Owns Home' : 'Renting';
            if ($resType === 'Condominium / Townhouse' && $housingPrimary === 'Owns Home') {
                $housingPrimary = 'Owns Condo';
            } elseif ($resType === 'Apartment / Studio Unit' && $housingPrimary !== 'Owns Home') {
                $housingPrimary = 'Apartment';
            }
            $housingSub = !empty($features) ? ucwords(str_replace('_', ' ', (string)$features[0])) : ($agreement !== '' ? $agreement : $ownership);
        } else {
            $housingPrimary = 'Not Specified';
            $housingSub = 'Awaiting Household Form';
        }

        // Account & Risk State
        $acctRaw = strtolower((string)($prof['account_status'] ?? 'active'));
        if ($acctRaw === 'suspended' || $verification === 'fraud') {
            $accountStatus = ($verification === 'fraud') ? 'Banned' : 'Suspended';
            $riskLevel = 'blacklisted';
        } elseif ($verification === 'resubmit') {
            $accountStatus = 'Active';
            $riskLevel = 'audit';
        } elseif ($verification === 'pending') {
            $accountStatus = 'Pending';
            $riskLevel = (string)($audit['risk_level'] ?? 'clear');
        } else {
            $accountStatus = 'Active';
            $riskLevel = (string)($audit['risk_level'] ?? 'clear');
        }

        // Address normalization for PH
        $streetParts = array_filter([
            trim((string)($prof['address'] ?? '')),
            trim((string)($prof['city'] ?? '')),
            trim((string)($prof['state'] ?? '')),
            trim((string)($prof['zip'] ?? '')),
        ], static fn($p) => $p !== '');
        $rawAddress = !empty($streetParts) ? implode(', ', $streetParts) : (string)($u['location'] ?? 'Quezon City, Metro Manila');
        $phAddress = function_exists('db_normalize_ph_location') ? db_normalize_ph_location($rawAddress) : $rawAddress;

        $cityName = trim((string)($prof['city'] ?? ''));
        $hubLabel = $cityName !== '' ? (db_normalize_ph_location($cityName) . ' Hub') : 'Quezon City Regional Hub';

        $fullName = trim((string)($u['full_name'] ?? 'Adoptly Member'));
        $parts = preg_split('/\s+/', $fullName) ?: ['A'];
        $initials = strtoupper(substr($parts[0], 0, 1) . (isset($parts[1]) ? substr($parts[1], 0, 1) : substr($parts[0], 1, 1)));

        $enriched[] = array_merge($u, [
            'initials' => $initials !== '' ? $initials : 'AD',
            'full_address' => $phAddress,
            'hub_label' => $hubLabel,
            'role' => $assignedRole,
            'role_short' => $roleShort,
            'verification' => $verification,
            'housing_primary' => $housingPrimary,
            'housing_sub' => $housingSub,
            'risk' => $riskLevel,
            'account_status' => $accountStatus,
            'raw_account_status' => $acctRaw,
            'has_gov_id' => $hasGovId,
            'gov_id_info' => $govInfo,
            'profile' => $prof,
            'household' => $household,
            'adopt_info' => $adoptInfo,
            'docs' => $docs,
            'audit' => $audit,
        ]);
    }
    return $enriched;
};

// Handle POST Actions (Register, Edit, Password Reset, Batch/Bulk Actions, Audit, Reactivate, Suspend, Delete)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim((string)($_POST['action'] ?? ''));
    $adminName = function_exists('get_current_admin_name') ? get_current_admin_name() : 'Admin Staff';
    $nowPht = date('Y-m-d H:i') . ' PHT';

    $buildKeepQs = static function (array $extra = []): array {
        $qs = [];
        foreach (['q', 'role', 'verification', 'housing', 'page'] as $keep) {
            if (!empty($_POST['keep_' . $keep])) {
                $qs[$keep] = (string)$_POST['keep_' . $keep];
            }
        }
        return array_merge($qs, $extra);
    };

    if ($action === 'issue_reset_code' && function_exists('db_issue_password_reset_code')) {
        $reqId = (int)($_POST['reset_request_id'] ?? 0);
        $adminNote = trim((string)($_POST['admin_note'] ?? 'Verified identity by Adoptly Admin'));
        $issued = db_issue_password_reset_code($reqId, $adminName, $adminNote);
        if (!empty($issued['ok'])) {
            $_SESSION['last_issued_reset_code'] = [
                'id' => $reqId,
                'email' => (string)($issued['email'] ?? ''),
                'user_name' => (string)($issued['user_name'] ?? ''),
                'code' => (string)($issued['code'] ?? ''),
                'expires_at' => (string)($issued['expires_at'] ?? ''),
            ];
            $qs = $buildKeepQs(['notice' => 'reset_code_issued']);
            header('Location: Adopters_and_User_Management_V1.php?' . http_build_query($qs) . '#password-resets');
            exit;
        }
        $qs = $buildKeepQs(['error' => 'reset_code_failed']);
        header('Location: Adopters_and_User_Management_V1.php?' . http_build_query($qs) . '#password-resets');
        exit;
    }

    if ($action === 'reject_reset_request' && function_exists('db_reject_password_reset_request')) {
        $reqId = (int)($_POST['reset_request_id'] ?? 0);
        $adminNote = trim((string)($_POST['admin_note'] ?? 'Declined after admin review'));
        db_reject_password_reset_request($reqId, $adminName, $adminNote);
        $qs = $buildKeepQs(['notice' => 'reset_rejected']);
        header('Location: Adopters_and_User_Management_V1.php?' . http_build_query($qs) . '#password-resets');
        exit;
    }

    if ($action === 'batch_verify' && function_exists('db_save_user_profile_section')) {
        $allForBatch = $buildUserDirectory();
        $verifiedBatchCount = 0;
        foreach ($allForBatch as $bu) {
            // ONLY verify active (non-suspended, non-banned) users who are 'pending' AND have an uploaded government_id
            $isSuspendedOrBanned = (($bu['raw_account_status'] ?? 'active') === 'suspended')
                || in_array($bu['account_status'] ?? '', ['Suspended', 'Banned'], true);
            if ($bu['verification'] === 'pending' && !empty($bu['has_gov_id']) && !$isSuspendedOrBanned) {
                $audit = $bu['audit'];
                $audit['verification_status'] = 'verified';
                $audit['risk_level'] = 'clear';
                if (empty($audit['audit_note'])) {
                    $audit['audit_note'] = 'Cleared via batch PhilSys/government ID verification.';
                }
                $audit['updated_by'] = $adminName;
                $audit['updated_at'] = $nowPht;
                db_save_user_profile_section($bu['email'], 'admin_audit', $audit);
                $verifiedBatchCount++;
            }
        }
        $qs = $buildKeepQs(['notice' => 'batch_done', 'count' => $verifiedBatchCount]);
        header('Location: Adopters_and_User_Management_V1.php?' . http_build_query($qs));
        exit;
    }

    if ($action === 'bulk_action' && function_exists('db_save_user_profile_section')) {
        $bulkOp = trim((string)($_POST['bulk_op'] ?? ''));
        $rawEmails = isset($_POST['selected_emails']) && is_array($_POST['selected_emails']) ? $_POST['selected_emails'] : [];
        $uniqueEmails = [];
        foreach ($rawEmails as $rawEm) {
            $em = strtolower(trim((string)$rawEm));
            if ($em !== '' && !in_array($em, $uniqueEmails, true)) {
                $uniqueEmails[] = $em;
            }
        }

        if (empty($uniqueEmails) || !in_array($bulkOp, ['verify', 'suspend', 'reactivate'], true)) {
            $qs = $buildKeepQs(['error' => 'bulk_empty']);
            header('Location: Adopters_and_User_Management_V1.php?' . http_build_query($qs));
            exit;
        }

        $processedCount = 0;
        $bulkPausedApps = 0;
        $bulkResumedApps = 0;
        foreach ($uniqueEmails as $em) {
            if (!db_get_user($em)) {
                continue;
            }
            $prof = db_get_user_profile_data($em);
            $audit = is_array($prof['admin_audit'] ?? null) ? $prof['admin_audit'] : [];
            if ($bulkOp === 'verify') {
                $audit['verification_status'] = 'verified';
                $audit['risk_level'] = 'clear';
                if (empty($audit['audit_note'])) {
                    $audit['audit_note'] = 'ID verified via bulk admin action.';
                }
                db_save_user_profile_section($em, 'account_status', 'active');
                if (function_exists('db_resume_user_paused_applications')) {
                    $bulkResumedApps += db_resume_user_paused_applications($em, $adminName);
                }
            } elseif ($bulkOp === 'suspend') {
                $audit['risk_level'] = 'blacklisted';
                if (empty($audit['audit_note'])) {
                    $audit['audit_note'] = 'Account suspended via bulk admin action.';
                }
                db_save_user_profile_section($em, 'account_status', 'suspended');
                if (function_exists('db_pause_user_active_applications')) {
                    $bulkPausedApps += db_pause_user_active_applications($em, 'Account suspended via bulk admin action by ' . $adminName);
                }
            } elseif ($bulkOp === 'reactivate') {
                if (($audit['verification_status'] ?? '') === 'fraud') {
                    $audit['verification_status'] = 'pending';
                }
                $audit['risk_level'] = 'clear';
                $audit['audit_note'] = 'Account reactivated via bulk admin action (' . $nowPht . ').';
                db_save_user_profile_section($em, 'account_status', 'active');
                if (function_exists('db_resume_user_paused_applications')) {
                    $bulkResumedApps += db_resume_user_paused_applications($em, $adminName);
                }
            }
            $audit['updated_by'] = $adminName;
            $audit['updated_at'] = $nowPht;
            db_save_user_profile_section($em, 'admin_audit', $audit);
            $processedCount++;
        }

        $qs = $buildKeepQs(['notice' => 'bulk_done', 'op' => $bulkOp, 'count' => $processedCount, 'paused' => $bulkPausedApps, 'resumed' => $bulkResumedApps]);
        header('Location: Adopters_and_User_Management_V1.php?' . http_build_query($qs));
        exit;
    }

    if ($action === 'register_user' && function_exists('db_save_user')) {
        $regName = trim((string)($_POST['full_name'] ?? ''));
        $regEmail = strtolower(trim((string)($_POST['email'] ?? '')));
        $regPass = (string)($_POST['password'] ?? '');
        $regPassConfirm = (string)($_POST['confirm_password'] ?? '');
        $regPhone = trim((string)($_POST['phone'] ?? ''));
        $regAddress = trim((string)($_POST['address'] ?? ''));
        $regCity = trim((string)($_POST['city'] ?? ''));
        $regState = trim((string)($_POST['state'] ?? ''));
        $regZip = trim((string)($_POST['zip'] ?? ''));
        $regRole = $normalizeAdopterRole((string)($_POST['assigned_role'] ?? 'Adopter - First Time'));
        if ($regRole === '') {
            $regRole = 'Adopter - First Time';
        }
        $regVerif = trim((string)($_POST['initial_verification'] ?? 'pending'));
        $regStatus = trim((string)($_POST['initial_status'] ?? 'active'));

        if ($regName === '' || !filter_var($regEmail, FILTER_VALIDATE_EMAIL)) {
            $qs = $buildKeepQs(['error' => 'reg_invalid']);
            header('Location: Adopters_and_User_Management_V1.php?' . http_build_query($qs));
            exit;
        }
        if (strlen($regPass) < 6) {
            $qs = $buildKeepQs(['error' => 'reg_password_short']);
            header('Location: Adopters_and_User_Management_V1.php?' . http_build_query($qs));
            exit;
        }
        if ($regPass !== $regPassConfirm) {
            $qs = $buildKeepQs(['error' => 'reg_password_mismatch']);
            header('Location: Adopters_and_User_Management_V1.php?' . http_build_query($qs));
            exit;
        }
        if (db_get_user($regEmail)) {
            $qs = $buildKeepQs(['error' => 'reg_email_exists', 'email' => $regEmail]);
            header('Location: Adopters_and_User_Management_V1.php?' . http_build_query($qs));
            exit;
        }

        $nameParts = preg_split('/\s+/', $regName, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $firstName = count($nameParts) > 1 ? implode(' ', array_slice($nameParts, 0, -1)) : ($nameParts[0] ?? $regName);
        $lastName = count($nameParts) > 1 ? end($nameParts) : '';
        $locationStr = trim($regCity . ($regState !== '' ? ($regCity !== '' ? ', ' : '') . $regState : ''));
        $safeVerif = in_array($regVerif, ['verified', 'pending'], true) ? $regVerif : 'pending';
        $safeStatus = in_array($regStatus, ['active', 'suspended'], true) ? $regStatus : 'active';

        db_save_user($regEmail, $regName, $regPass, [
            'first_name' => $firstName,
            'last_name' => $lastName,
            'email' => $regEmail,
            'phone' => $regPhone,
            'address' => $regAddress,
            'city' => $regCity,
            'state' => $regState,
            'zip' => $regZip,
            'location' => $locationStr !== '' ? $locationStr : 'Metro Manila',
            'account_status' => $safeStatus,
            'admin_audit' => [
                'verification_status' => $safeVerif,
                'assigned_role' => $regRole,
                'risk_level' => ($safeStatus === 'suspended') ? 'blacklisted' : 'clear',
                'audit_note' => trim((string)($_POST['audit_note'] ?? '')) ?: 'Account registered by administrator (' . $nowPht . ').',
                'updated_by' => $adminName,
                'updated_at' => $nowPht,
            ],
        ]);

        $qs = $buildKeepQs(['email' => $regEmail, 'notice' => 'registered']);
        header('Location: Adopters_and_User_Management_V1.php?' . http_build_query($qs) . '#inspector-panel');
        exit;
    }

    $targetEmail = strtolower(trim((string)($_POST['target_email'] ?? '')));
    if ($targetEmail !== '' && function_exists('db_save_user_profile_section')) {
        if ($action === 'delete_user' && function_exists('db_delete_user_account')) {
            $delResult = db_delete_user_account($targetEmail);
            if (!empty($delResult['ok'])) {
                $qs = $buildKeepQs(['notice' => 'deleted']);
                header('Location: Adopters_and_User_Management_V1.php?' . http_build_query($qs));
                exit;
            }
            $qs = $buildKeepQs([
                'email' => $targetEmail,
                'error' => 'delete_blocked',
                'error_detail' => (string)($delResult['error'] ?? 'Could not delete user account.'),
            ]);
            header('Location: Adopters_and_User_Management_V1.php?' . http_build_query($qs) . '#inspector-panel');
            exit;
        }

        $prof = db_get_user_profile_data($targetEmail);
        $audit = is_array($prof['admin_audit'] ?? null) ? $prof['admin_audit'] : [];
        $notice = 'updated';
        $pausedAppsCount = 0;
        $resumedAppsCount = 0;

        if ($action === 'quick_verify') {
            $audit['verification_status'] = 'verified';
            $audit['risk_level'] = 'clear';
            $audit['updated_by'] = $adminName;
            $audit['updated_at'] = $nowPht;
            db_save_user_profile_section($targetEmail, 'admin_audit', $audit);
            db_save_user_profile_section($targetEmail, 'account_status', 'active');
            if (function_exists('db_resume_user_paused_applications')) {
                $resumedAppsCount = db_resume_user_paused_applications($targetEmail, $adminName);
            }
            $notice = 'verified';
        } elseif ($action === 'quick_flag' || $action === 'flag_account') {
            $audit['verification_status'] = 'fraud';
            $audit['risk_level'] = 'blacklisted';
            $auditNote = trim((string)($_POST['audit_note'] ?? ''));
            if ($auditNote !== '') {
                $audit['audit_note'] = $auditNote;
            } elseif (empty($audit['audit_note'])) {
                $audit['audit_note'] = 'Account flagged and blacklisted by administrator.';
            }
            $audit['updated_by'] = $adminName;
            $audit['updated_at'] = $nowPht;
            db_save_user_profile_section($targetEmail, 'admin_audit', $audit);
            db_save_user_profile_section($targetEmail, 'account_status', 'suspended');
            if (function_exists('db_pause_user_active_applications')) {
                $pausedAppsCount = db_pause_user_active_applications($targetEmail, 'Account flagged/blacklisted by ' . $adminName);
            }
            $notice = 'flagged';
        } elseif ($action === 'reactivate_account') {
            if (($audit['verification_status'] ?? '') === 'fraud') {
                $audit['verification_status'] = 'pending';
            }
            $audit['risk_level'] = 'clear';
            $auditNote = trim((string)($_POST['audit_note'] ?? ''));
            $audit['audit_note'] = $auditNote !== '' ? $auditNote : ('Account reactivated by ' . $adminName . ' (' . $nowPht . ').');
            $audit['updated_by'] = $adminName;
            $audit['updated_at'] = $nowPht;
            db_save_user_profile_section($targetEmail, 'admin_audit', $audit);
            db_save_user_profile_section($targetEmail, 'account_status', 'active');
            if (function_exists('db_resume_user_paused_applications')) {
                $resumedAppsCount = db_resume_user_paused_applications($targetEmail, $adminName);
            }
            $notice = 'reactivated';
        } elseif ($action === 'suspend_account') {
            $audit['risk_level'] = 'blacklisted';
            $auditNote = trim((string)($_POST['audit_note'] ?? ''));
            if ($auditNote !== '') {
                $audit['audit_note'] = $auditNote;
            } elseif (empty($audit['audit_note'])) {
                $audit['audit_note'] = 'Account suspended by ' . $adminName . ' (' . $nowPht . ').';
            }
            $audit['updated_by'] = $adminName;
            $audit['updated_at'] = $nowPht;
            db_save_user_profile_section($targetEmail, 'admin_audit', $audit);
            db_save_user_profile_section($targetEmail, 'account_status', 'suspended');
            if (function_exists('db_pause_user_active_applications')) {
                $pausedAppsCount = db_pause_user_active_applications($targetEmail, 'Account suspended by ' . $adminName);
            }
            $notice = 'suspended';
        } elseif ($action === 'edit_user' && function_exists('db_save_user')) {
            if (!db_get_user($targetEmail)) {
                $qs = $buildKeepQs(['error' => 'user_not_found']);
                header('Location: Adopters_and_User_Management_V1.php?' . http_build_query($qs));
                exit;
            }
            $editName = trim((string)($_POST['full_name'] ?? ''));
            $editPhone = trim((string)($_POST['phone'] ?? ''));
            $editAddress = trim((string)($_POST['address'] ?? ''));
            $editCity = trim((string)($_POST['city'] ?? ''));
            $editState = trim((string)($_POST['state'] ?? ''));
            $editZip = trim((string)($_POST['zip'] ?? ''));
            $editRole = $normalizeAdopterRole((string)($_POST['assigned_role'] ?? ''));
            $editStatus = trim((string)($_POST['account_status'] ?? 'active'));
            $newPass = (string)($_POST['new_password'] ?? '');
            $confirmPass = (string)($_POST['confirm_password'] ?? '');

            if ($editName === '') {
                $qs = $buildKeepQs(['email' => $targetEmail, 'error' => 'edit_invalid', 'error_detail' => 'Legal full name is required.']);
                header('Location: Adopters_and_User_Management_V1.php?' . http_build_query($qs) . '#inspector-panel');
                exit;
            }
            if ($newPass !== '') {
                if (strlen($newPass) < 6) {
                    $qs = $buildKeepQs(['email' => $targetEmail, 'error' => 'edit_invalid', 'error_detail' => 'New password must be at least 6 characters long.']);
                    header('Location: Adopters_and_User_Management_V1.php?' . http_build_query($qs) . '#inspector-panel');
                    exit;
                }
                if ($newPass !== $confirmPass) {
                    $qs = $buildKeepQs(['email' => $targetEmail, 'error' => 'edit_invalid', 'error_detail' => 'New password and confirmation do not match.']);
                    header('Location: Adopters_and_User_Management_V1.php?' . http_build_query($qs) . '#inspector-panel');
                    exit;
                }
            }

            $nameParts = preg_split('/\s+/', $editName, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $firstName = count($nameParts) > 1 ? implode(' ', array_slice($nameParts, 0, -1)) : ($nameParts[0] ?? $editName);
            $lastName = count($nameParts) > 1 ? end($nameParts) : '';
            $locationStr = trim($editCity . ($editState !== '' ? ($editCity !== '' ? ', ' : '') . $editState : ''));
            $safeStatus = in_array($editStatus, ['active', 'suspended'], true) ? $editStatus : 'active';

            if ($editRole !== '') {
                $audit['assigned_role'] = $editRole;
            }
            if ($safeStatus === 'suspended') {
                $audit['risk_level'] = 'blacklisted';
            } else {
                if (($audit['verification_status'] ?? '') === 'fraud') {
                    $audit['verification_status'] = 'pending';
                }
                $audit['risk_level'] = (($audit['verification_status'] ?? '') === 'resubmit') ? 'audit' : 'clear';
            }
            $audit['updated_by'] = $adminName;
            $audit['updated_at'] = $nowPht;

            db_save_user($targetEmail, $editName, '', [
                'first_name' => $firstName,
                'last_name' => $lastName,
                'phone' => $editPhone,
                'address' => $editAddress,
                'city' => $editCity,
                'state' => $editState,
                'zip' => $editZip,
                'location' => $locationStr !== '' ? $locationStr : (string)($prof['location'] ?? ''),
                'account_status' => $safeStatus,
                'admin_audit' => $audit,
            ]);

            if ($safeStatus === 'suspended' && function_exists('db_pause_user_active_applications')) {
                $pausedAppsCount = db_pause_user_active_applications($targetEmail, 'Account suspended via admin edit by ' . $adminName);
            } elseif ($safeStatus === 'active' && function_exists('db_resume_user_paused_applications')) {
                $resumedAppsCount = db_resume_user_paused_applications($targetEmail, $adminName);
            }

            if ($newPass !== '' && function_exists('db_update_user_password')) {
                db_update_user_password($targetEmail, $newPass);
                $notice = 'edited_pw';
            } else {
                $notice = 'edited';
            }
        } elseif ($action === 'save_audit') {
            $verifChoice = trim((string)($_POST['verification_decision'] ?? ''));
            if (in_array($verifChoice, ['verified', 'pending', 'resubmit', 'fraud', 'unverified'], true)) {
                $audit['verification_status'] = $verifChoice;
            }
            $audit['audit_note'] = trim((string)($_POST['audit_note'] ?? ($audit['audit_note'] ?? '')));
            $roleChoice = $normalizeAdopterRole((string)($_POST['assigned_role'] ?? ''));
            if ($roleChoice !== '') {
                $audit['assigned_role'] = $roleChoice;
            }
            // Preserve existing account_status unless explicitly flagging fraud (never silently un-suspend suspended users)
            $existingAcctStatus = strtolower(trim((string)($prof['account_status'] ?? 'active')));
            if (($audit['verification_status'] ?? '') === 'fraud') {
                $audit['risk_level'] = 'blacklisted';
                db_save_user_profile_section($targetEmail, 'account_status', 'suspended');
                if (function_exists('db_pause_user_active_applications')) {
                    $pausedAppsCount = db_pause_user_active_applications($targetEmail, 'Account flagged for fraud by ' . $adminName);
                }
            } elseif ($existingAcctStatus === 'suspended') {
                $audit['risk_level'] = 'blacklisted';
            } elseif (($audit['verification_status'] ?? '') === 'resubmit') {
                $audit['risk_level'] = 'audit';
            } else {
                $audit['risk_level'] = 'clear';
            }
            $audit['updated_by'] = $adminName;
            $audit['updated_at'] = $nowPht;
            db_save_user_profile_section($targetEmail, 'admin_audit', $audit);
            $notice = 'saved';
        }

        $qsExtra = ['email' => $targetEmail, 'notice' => $notice];
        if ($pausedAppsCount > 0) $qsExtra['paused'] = $pausedAppsCount;
        if ($resumedAppsCount > 0) $qsExtra['resumed'] = $resumedAppsCount;
        $qs = $buildKeepQs($qsExtra);
        header('Location: Adopters_and_User_Management_V1.php?' . http_build_query($qs) . '#inspector-panel');
        exit;
    }
}

$allUsers = $buildUserDirectory();

// Handle CSV Export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="adoptly_ph_adopters_directory_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['User ID', 'Full Name', 'Email', 'Phone', 'Address', 'Role', 'Verification Status', 'Housing', 'Applications', 'Account Status', 'Joined']);
    foreach ($allUsers as $u) {
        fputcsv($out, [
            $u['user_code'],
            $u['full_name'],
            $u['email'],
            $u['phone'],
            $u['full_address'],
            $u['role'],
            strtoupper($u['verification']),
            $u['housing_primary'] . ($u['housing_sub'] !== '' ? ' (' . $u['housing_sub'] . ')' : ''),
            $u['app_count'],
            $u['account_status'],
            substr((string)$u['created_at'], 0, 10),
        ]);
    }
    fclose($out);
    exit;
}

// Compute Real KPIs
$totalUsers = count($allUsers);
$verifiedCount = 0;
$pendingReviewCount = 0;
$flaggedCount = 0;
foreach ($allUsers as $u) {
    if ($u['verification'] === 'verified') {
        $verifiedCount++;
    } elseif (in_array($u['verification'], ['pending', 'resubmit'], true)) {
        $pendingReviewCount++;
    }
    if ($u['risk'] === 'blacklisted' || in_array($u['account_status'], ['Banned', 'Suspended'], true)) {
        $flaggedCount++;
    }
}
$verifiedRate = $totalUsers > 0 ? round(($verifiedCount / $totalUsers) * 100, 1) : 0;

// Filters
$searchQ = trim((string)($_GET['q'] ?? ($_GET['search'] ?? '')));
$roleFilter = trim((string)($_GET['role'] ?? ''));
$verifFilter = trim((string)($_GET['verification'] ?? ''));
$housingFilter = trim((string)($_GET['housing'] ?? 'all'));

$filteredUsers = array_values(array_filter($allUsers, static function (array $u) use ($searchQ, $roleFilter, $verifFilter, $housingFilter): bool {
    if ($searchQ !== '') {
        $haystack = strtolower($u['full_name'] . ' ' . $u['email'] . ' ' . $u['user_code'] . ' ' . $u['phone'] . ' ' . $u['full_address']);
        if (!str_contains($haystack, strtolower($searchQ))) {
            return false;
        }
    }
    if ($roleFilter !== '') {
        $rLower = strtolower($u['role']);
        if ($roleFilter === 'adopter-first' && !str_contains($rLower, 'first')) return false;
        if ($roleFilter === 'adopter-exp' && !str_contains($rLower, 'experienced')) return false;
        if ($roleFilter === 'volunteer' && !str_contains($rLower, 'volunteer') && !str_contains($rLower, 'foster')) return false;
        if ($roleFilter === 'inspector' && !str_contains($rLower, 'inspector')) return false;
        if ($roleFilter === 'shelter-admin' && !str_contains($rLower, 'shelter')) return false;
    }
    if ($verifFilter !== '') {
        if ($verifFilter !== $u['verification']) return false;
    }
    if ($housingFilter === 'owns' && !str_contains(strtolower($u['housing_primary']), 'owns')) {
        return false;
    }
    if ($housingFilter === 'renting' && !str_contains(strtolower($u['housing_primary']), 'rent') && !str_contains(strtolower($u['housing_primary']), 'apartment')) {
        return false;
    }
    if ($housingFilter === 'pending' && $u['housing_primary'] !== 'Not Specified' && !str_contains(strtolower($u['housing_sub']), 'pending')) {
        return false;
    }
    return true;
}));

$perPage = 8;
$totalFiltered = count($filteredUsers);
$totalPages = max(1, (int)ceil($totalFiltered / $perPage));
$currentPage = max(1, min($totalPages, (int)($_GET['page'] ?? 1)));
$offset = ($currentPage - 1) * $perPage;
$pagedUsers = array_slice($filteredUsers, $offset, $perPage);

// Determine Inspected User
$selectedEmail = strtolower(trim((string)($_GET['email'] ?? '')));
$inspectedUser = null;
foreach ($allUsers as $u) {
    if ($selectedEmail !== '' && strtolower($u['email']) === $selectedEmail) {
        $inspectedUser = $u;
        break;
    }
}
if ($inspectedUser === null) {
    $inspectedUser = $pagedUsers[0] ?? ($allUsers[0] ?? null);
}
$alertBadgeCount = function_exists('get_admin_alert_badge_count') ? get_admin_alert_badge_count() : 0;
$passwordResetRequests = function_exists('db_get_password_reset_requests') ? db_get_password_reset_requests(null, 25) : [];
$pendingResetCount = count(array_filter($passwordResetRequests, static fn($r) => ($r['status'] ?? '') === 'pending'));
$activeResetQueue = array_values(array_filter($passwordResetRequests, static fn($r) => in_array((string)($r['status'] ?? ''), ['pending', 'code_issued'], true)));
$lastIssuedReset = is_array($_SESSION['last_issued_reset_code'] ?? null) ? $_SESSION['last_issued_reset_code'] : null;
unset($_SESSION['last_issued_reset_code']);
$noticeMsg = '';
if (isset($_GET['notice'])) {
    $n = (string)$_GET['notice'];
    if ($n === 'reset_code_issued') {
        $noticeMsg = $lastIssuedReset
            ? ('Verified password reset for ' . $lastIssuedReset['email'] . ' — 6-digit code issued: ' . $lastIssuedReset['code'] . ' (valid for 30 minutes). Share this code with the adopter.')
            : '6-digit password reset code generated and saved. Share the code below with the adopter.';
    } elseif ($n === 'reset_rejected') {
        $noticeMsg = 'Password reset request has been declined and closed.';
    } elseif ($n === 'batch_done') {
        $noticeMsg = 'Batch ID verification completed (' . (int)($_GET['count'] ?? 0) . ' pending user(s) verified).';
    } elseif ($n === 'bulk_done') {
        $opLabel = match ((string)($_GET['op'] ?? '')) {
            'verify' => 'verified',
            'suspend' => 'suspended',
            'reactivate' => 'reactivated',
            default => 'updated',
        };
        $pCnt = (int)($_GET['paused'] ?? 0);
        $rCnt = (int)($_GET['resumed'] ?? 0);
        $suffix = $pCnt > 0 ? (' (' . $pCnt . ' active application' . ($pCnt === 1 ? '' : 's') . ' auto-paused)') : ($rCnt > 0 ? (' (' . $rCnt . ' paused application' . ($rCnt === 1 ? '' : 's') . ' resumed)') : '');
        $noticeMsg = 'Bulk action completed: ' . (int)($_GET['count'] ?? 0) . ' selected account(s) ' . $opLabel . $suffix . '.';
    } elseif ($n === 'registered') {
        $noticeMsg = 'New adopter user account registered and saved to the directory.';
    } elseif ($n === 'edited') {
        $pCnt = (int)($_GET['paused'] ?? 0);
        $rCnt = (int)($_GET['resumed'] ?? 0);
        $noticeMsg = 'Adopter account details updated successfully' . ($pCnt > 0 ? ('; ' . $pCnt . ' active application(s) auto-paused.') : ($rCnt > 0 ? ('; ' . $rCnt . ' paused application(s) resumed.') : '.'));
    } elseif ($n === 'edited_pw') {
        $noticeMsg = 'Adopter account details and new password updated successfully.';
    } elseif ($n === 'reactivated') {
        $rCnt = (int)($_GET['resumed'] ?? 0);
        $noticeMsg = 'User account reactivated and restored to active status' . ($rCnt > 0 ? (' (' . $rCnt . ' paused application' . ($rCnt === 1 ? '' : 's') . ' resumed).') : '.');
    } elseif ($n === 'suspended') {
        $pCnt = (int)($_GET['paused'] ?? 0);
        $noticeMsg = 'User account suspended; active sign-ins are blocked' . ($pCnt > 0 ? (' and ' . $pCnt . ' active application' . ($pCnt === 1 ? ' was' : 's were') . ' automatically paused.') : '.');
    } elseif ($n === 'deleted') {
        $noticeMsg = 'User account and non-finalized application drafts permanently deleted.';
    } elseif ($n === 'verified') {
        $rCnt = (int)($_GET['resumed'] ?? 0);
        $noticeMsg = 'Adopter PhilSys / Government ID marked as Verified' . ($rCnt > 0 ? (' (' . $rCnt . ' paused application(s) resumed).') : '.');
    } elseif ($n === 'flagged') {
        $pCnt = (int)($_GET['paused'] ?? 0);
        $noticeMsg = 'Account flagged and blacklisted in the directory' . ($pCnt > 0 ? (' (' . $pCnt . ' active application' . ($pCnt === 1 ? '' : 's') . ' auto-paused).') : '.');
    } elseif ($n === 'saved') {
        $pCnt = (int)($_GET['paused'] ?? 0);
        $noticeMsg = 'Audit log note, verification decision, and role updated in database' . ($pCnt > 0 ? (' (' . $pCnt . ' active application(s) auto-paused).') : '.');
    }
}

$errorMsg = '';
if (isset($_GET['error'])) {
    $errCode = (string)$_GET['error'];
    $errDetail = trim((string)($_GET['error_detail'] ?? ''));
    if ($errCode === 'reg_invalid') {
        $errorMsg = 'Registration failed: please provide a valid full name and email address.';
    } elseif ($errCode === 'reg_email_exists') {
        $errorMsg = 'Registration failed: an adopter account with that email already exists.';
    } elseif ($errCode === 'reg_password_short') {
        $errorMsg = 'Registration failed: temporary password must be at least 6 characters.';
    } elseif ($errCode === 'reg_password_mismatch') {
        $errorMsg = 'Registration failed: password and confirm password do not match.';
    } elseif ($errCode === 'edit_invalid') {
        $errorMsg = $errDetail !== '' ? $errDetail : 'Update failed: please check the entered fields.';
    } elseif ($errCode === 'bulk_empty') {
        $errorMsg = 'Please select at least one user row checkbox before running a bulk action.';
    } elseif ($errCode === 'delete_blocked') {
        $errorMsg = $errDetail !== '' ? $errDetail : 'Cannot delete this user because they have a finalized or approved adoption.';
    } elseif ($errCode === 'user_not_found') {
        $errorMsg = 'Update failed: Target adopter account does not exist in the users registry.';
    }
}
$dismissParams = array_filter([
    'q' => $searchQ,
    'role' => $roleFilter,
    'verification' => $verifFilter,
    'housing' => $housingFilter !== 'all' ? $housingFilter : '',
    'page' => $currentPage > 1 ? $currentPage : '',
    'email' => $inspectedUser ? $inspectedUser['email'] : '',
], static fn($v) => $v !== '' && $v !== null);
$dismissUrl = 'Adopters_and_User_Management_V1.php' . (!empty($dismissParams) ? ('?' . http_build_query($dismissParams)) : '');
?>
<!DOCTYPE html><html lang="en"><head>
<meta charset="utf-8">
<meta content="width=device-width, initial-scale=1.0" name="viewport"><link href="../assets/vendor/fonts/fonts.css" rel="stylesheet">
<title>Adoptly Admin Portal - Adopters &amp; Users</title>
<!-- Load Tailwind CSS v3 with forms and container queries plugins -->
<script src="../assets/vendor/tailwindcss.js"></script>
<script data-purpose="tailwind-config">
    tailwind.config = {
      theme: {
        extend: {
          fontFamily: {
            sans: ['"Hanken Grotesk"', 'sans-serif'],
            mono: ['"JetBrains Mono"', 'monospace'],
          },
          colors: {
            primary: {
              DEFAULT: '#E05A4F',
              50: '#FDF3F2',
              100: '#FBE8E6',
              500: '#E05A4F',
              600: '#CA483D',
              700: '#B03A30'
            },
            adminBg: '#F8FAFC',
            sidebarBg: '#FFFFFF',
            surfaceBorder: '#E2E8F0',
            cardBg: '#FFFFFF'
          }
        }
      }
    };
  </script>
<style data-purpose="custom-scrollbars">
    ::-webkit-scrollbar {
      width: 6px;
      height: 6px;
    }
    ::-webkit-scrollbar-track {
      background: #f1f5f9;
    }
    ::-webkit-scrollbar-thumb {
      background: #cbd5e1;
      border-radius: 3px;
    }
    ::-webkit-scrollbar-thumb:hover {
      background: #94a3b8;
    }
  </style>
</head>
<body class="bg-[#F8FAFC] text-slate-800 font-sans antialiased min-h-screen flex flex-col">
<!-- BEGIN: MasterLayoutWrapper -->
<div class="flex min-h-screen w-full">
<!-- BEGIN: LeftSidebar -->
<?php require __DIR__ . '/admin_sidebar.php'; ?>
<!-- END: LeftSidebar -->
<!-- BEGIN: MainContentArea -->
<div class="ml-64 flex-1 flex flex-col min-w-0 overflow-hidden">
<!-- BEGIN: TopGlobalHeader -->
<header class="h-16 bg-white border-b border-slate-200 px-8 flex items-center justify-between shrink-0">
<!-- Breadcrumbs & Global Search -->
<div class="flex items-center gap-6">
<div class="flex items-center gap-2 text-xs font-semibold tracking-wide uppercase">
<a href="v1_dashboard.php" class="text-slate-400 hover:text-slate-700">ADMIN PORTAL</a>
<span class="text-slate-300">›</span>
<span class="text-slate-400">USER &amp; PARTNER MANAGEMENT</span>
<span class="text-slate-300">›</span>
<span class="text-primary-600">ADOPTERS &amp; USERS</span>
</div>
<!-- Search Input -->
<form action="Adopters_and_User_Management_V1.php" method="GET" class="relative w-80">
<span class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path></svg>
</span>
<input id="global-user-search" name="q" value="<?= htmlspecialchars($searchQ ?? '') ?>" class="w-full pl-9 pr-10 py-1.5 bg-slate-50 border border-slate-200 rounded-lg text-xs placeholder:text-slate-400 focus:bg-white focus:outline-none focus:ring-1 focus:ring-primary-500 focus:border-primary-500 transition-all" placeholder="Search adopters, email, phone..." type="text">
<span class="absolute inset-y-0 right-0 pr-2.5 flex items-center pointer-events-none">
<kbd class="px-1.5 py-0.5 text-[10px] font-semibold text-slate-400 bg-slate-200/60 border border-slate-300 rounded font-mono">⌘K</kbd>
</span>
</form>
</div>
<!-- Right Header Icons & Admin Profile -->
<div class="flex items-center gap-4">
<!-- Notification Bell -->
<button onclick="window.location.href='alert_notif.php'" class="relative p-2 text-slate-400 hover:text-slate-600 rounded-lg hover:bg-slate-50 transition-colors" title="Notifications">
<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path></svg>
<?php if ($alertBadgeCount > 0): ?>
<span class="absolute top-1.5 right-1.5 w-4 h-4 bg-primary-600 text-white text-[9px] font-bold rounded-full flex items-center justify-center ring-2 ring-white"><?= (int)$alertBadgeCount ?></span>
<?php endif; ?>
</button>
<!-- Help Icon -->
<button onclick="window.location.href='alert_notif.php'" class="p-2 text-slate-400 hover:text-slate-600 rounded-lg hover:bg-slate-50 transition-colors" title="Help">
<svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M8.228 9c.549-1.165 2.03-2 3.772-2 2.21 0 4 1.343 4 3 0 1.4-1.278 2.575-3.006 2.907-.542.104-.994.54-.994 1.093m0 3h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path></svg>
</button>
<div class="h-6 w-px bg-slate-200 mx-1"></div>
<!-- Profile Badge -->
<div onclick="window.location.href='STAFF_ACCESS_AND_ROLE_PERMISSION.php'" class="flex items-center gap-3 pl-2 cursor-pointer" title="Staff Access Settings">
<div class="w-8 h-8 rounded-full bg-slate-200 border border-slate-300 flex items-center justify-center text-slate-600 font-bold text-xs">
  <?= htmlspecialchars(get_logged_in_admin_profile()['initials']) ?>
</div>
<div class="text-left leading-tight">
<span class="block text-xs font-bold text-slate-900"><?= htmlspecialchars(get_current_admin_name()) ?></span>
<span class="block text-[10px] text-slate-400"><?= htmlspecialchars(get_current_admin_role()) ?></span>
</div>
</div>
</div>
</header>
<!-- END: TopGlobalHeader -->
<!-- BEGIN: SubActionBar -->
<section class="bg-white border-b border-slate-200 px-8 py-5">
<div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
<div>
<div class="flex items-center gap-2 mb-1">
<span class="px-2 py-0.5 rounded bg-rose-50 text-[#CA483D] font-mono text-[11px] font-semibold tracking-wide uppercase border border-rose-200">Directory</span>
<span class="px-2.5 py-0.5 rounded bg-slate-100 text-slate-600 font-mono text-[11px] font-medium tracking-tight">Hub: PH-MNL-QC</span>
<span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 font-bold text-[11px] uppercase tracking-wider border border-emerald-200">
<span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
      Live Directory
    </span>
</div>
<h1 class="text-2xl font-bold tracking-tight text-slate-900">Adopters &amp; User Management</h1>
<p class="text-xs text-slate-500 max-w-3xl mt-1">
    Verify identity documents, audit housing eligibility, manage adopter risk profiles, and supervise platform user access.
  </p>
</div>
<!-- Header CTA Buttons -->
<div class="flex items-center gap-2.5 shrink-0">
<button onclick="window.location.href='Adopters_and_User_Management_V1.php?export=csv';" class="inline-flex items-center gap-2 px-3 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-200 rounded-lg hover:bg-slate-50 transition-colors shadow-sm">
<svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path></svg>
    Export Adopters CSV
  </button>
<form method="POST" action="Adopters_and_User_Management_V1.php" onsubmit="return confirm('Mark all active pending users who have uploaded a government ID as Verified?');" class="inline">
<input type="hidden" name="action" value="batch_verify">
<input type="hidden" name="keep_q" value="<?= htmlspecialchars($searchQ) ?>">
<input type="hidden" name="keep_role" value="<?= htmlspecialchars($roleFilter) ?>">
<input type="hidden" name="keep_verification" value="<?= htmlspecialchars($verifFilter) ?>">
<input type="hidden" name="keep_housing" value="<?= htmlspecialchars($housingFilter) ?>">
<input type="hidden" name="keep_page" value="<?= (int)$currentPage ?>">
<button type="submit" class="inline-flex items-center gap-2 px-3 py-2 text-xs font-semibold text-slate-700 bg-white border border-slate-200 rounded-lg hover:bg-slate-50 transition-colors shadow-sm">
<svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path></svg>
    Run Batch ID Verification
  </button>
</form>
<button type="button" onclick="openRegisterUserModal();" class="inline-flex items-center gap-2 px-3.5 py-2 text-xs font-bold text-white bg-[#E05A4F] hover:bg-[#CA483D] rounded-lg shadow-sm transition-colors">
<svg class="w-3.5 h-3.5 stroke-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M12 4v16m8-8H4" stroke-linecap="round" stroke-linejoin="round"></path></svg>
    Register New User
  </button>
</div>
</div>
</section>
<!-- END: SubActionBar -->
<!-- BEGIN: ScrollableMainViewport -->
<main class="flex-1 overflow-y-auto px-8 py-6 space-y-6">
<?php if ($noticeMsg !== ''): ?>
<div class="bg-emerald-50 border border-emerald-200 text-emerald-800 px-4 py-3 rounded-xl text-xs font-semibold flex items-center justify-between">
  <span><?= htmlspecialchars($noticeMsg) ?></span>
  <a href="<?= htmlspecialchars($dismissUrl) ?>" class="text-emerald-700 underline">Dismiss</a>
</div>
<?php endif; ?>
<?php if ($errorMsg !== ''): ?>
<div class="bg-rose-50 border border-rose-200 text-rose-800 px-4 py-3 rounded-xl text-xs font-semibold flex items-center justify-between">
  <span><?= htmlspecialchars($errorMsg) ?></span>
  <a href="<?= htmlspecialchars($dismissUrl) ?>" class="text-rose-700 underline">Dismiss</a>
</div>
<?php endif; ?>
<?php if (!empty($activeResetQueue) || $lastIssuedReset): ?>
<!-- BEGIN: Admin-Verified Password Reset Queue -->
<section id="password-resets" class="bg-white border border-amber-200 rounded-xl shadow-sm overflow-hidden">
  <div class="px-5 py-3.5 bg-amber-50/80 border-b border-amber-200/80 flex flex-wrap items-center justify-between gap-3">
    <div class="flex items-center gap-2.5">
      <span class="w-8 h-8 rounded-lg bg-[#E05A4F] text-white flex items-center justify-center font-bold text-sm">🔑</span>
      <div>
        <h2 class="text-sm font-bold text-slate-900 flex items-center gap-2">
          Adopter Password Reset Verification Desk
          <?php if ($pendingResetCount > 0): ?>
          <span class="px-2 py-0.5 rounded-full bg-rose-100 text-rose-700 text-[10px] font-bold uppercase tracking-wider"><?= $pendingResetCount ?> Pending</span>
          <?php endif; ?>
        </h2>
        <p class="text-[11px] text-slate-600">Verify adopter password recovery requests and generate a single-use 6-digit verification code to send back to the user.</p>
      </div>
    </div>
  </div>
  <div class="divide-y divide-slate-100">
    <?php foreach ($activeResetQueue as $pwr): ?>
      <?php
        $pwrId = (int)($pwr['id'] ?? 0);
        $pwrStatus = (string)($pwr['status'] ?? 'pending');
        $pwrEmail = (string)($pwr['user_email'] ?? '');
        $pwrName = trim((string)($pwr['user_name'] ?? '')) ?: 'Adoptly Member';
        $pwrCode = (string)($pwr['reset_code'] ?? '');
        $pwrExpires = !empty($pwr['expires_at']) ? date('M j, g:i A', strtotime((string)$pwr['expires_at'])) : '';
        $pwrCreated = !empty($pwr['created_at']) ? date('M j, Y • g:i A', strtotime((string)$pwr['created_at'])) : '';
      ?>
      <div class="px-5 py-3.5 flex flex-wrap items-center justify-between gap-4">
        <div class="min-w-0 flex-1">
          <div class="flex flex-wrap items-center gap-2">
            <span class="text-xs font-bold text-slate-900"><?= htmlspecialchars($pwrName) ?></span>
            <span class="text-xs text-slate-500 font-mono"><?= htmlspecialchars($pwrEmail) ?></span>
            <?php if ($pwrStatus === 'pending'): ?>
              <span class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[10px] font-bold uppercase">Awaiting Admin Verification</span>
            <?php else: ?>
              <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-bold uppercase">6-Digit Code Active</span>
            <?php endif; ?>
          </div>
          <p class="text-[11px] text-slate-500 mt-1">
            Request #<?= $pwrId ?> • Submitted <?= htmlspecialchars($pwrCreated) ?>
            <?php if (!empty($pwr['reason'])): ?> — <span class="text-slate-700">"<?= htmlspecialchars((string)$pwr['reason']) ?>"</span><?php endif; ?>
          </p>
        </div>

        <div class="flex flex-wrap items-center gap-2 shrink-0">
          <?php if ($pwrStatus === 'code_issued' && $pwrCode !== ''): ?>
            <div class="flex items-center gap-2 px-3 py-1.5 rounded-lg bg-emerald-50 border border-emerald-200">
              <span class="text-[10px] font-bold uppercase tracking-wider text-emerald-700">6-Digit Code:</span>
              <strong class="font-mono text-base font-extrabold tracking-[0.22em] text-emerald-900"><?= htmlspecialchars($pwrCode) ?></strong>
              <button type="button" onclick="(function(b,c){if(navigator.clipboard){navigator.clipboard.writeText(c);}b.textContent='Copied!';setTimeout(function(){b.textContent='Copy';},1600);})(this, <?= htmlspecialchars(json_encode($pwrCode), ENT_QUOTES, 'UTF-8') ?>)" class="px-2 py-0.5 rounded bg-emerald-600 hover:bg-emerald-700 text-white text-[10px] font-bold cursor-pointer">Copy</button>
              <?php if ($pwrExpires !== ''): ?><span class="text-[10px] text-emerald-700">exp <?= htmlspecialchars($pwrExpires) ?></span><?php endif; ?>
            </div>
          <?php endif; ?>
          <form method="POST" action="Adopters_and_User_Management_V1.php" class="inline">
            <input type="hidden" name="action" value="issue_reset_code">
            <input type="hidden" name="reset_request_id" value="<?= $pwrId ?>">
            <input type="hidden" name="keep_q" value="<?= htmlspecialchars($searchQ) ?>">
            <input type="hidden" name="keep_role" value="<?= htmlspecialchars($roleFilter) ?>">
            <input type="hidden" name="keep_verification" value="<?= htmlspecialchars($verifFilter) ?>">
            <input type="hidden" name="keep_housing" value="<?= htmlspecialchars($housingFilter) ?>">
            <input type="hidden" name="keep_page" value="<?= (int)$currentPage ?>">
            <button type="submit" class="px-3 py-1.5 rounded-lg bg-[#E05A4F] hover:bg-[#CA483D] text-white text-xs font-bold shadow-sm transition-colors cursor-pointer">
              <?= $pwrStatus === 'code_issued' ? 'Regenerate 6-Digit Code' : 'Verify &amp; Issue 6-Digit Code' ?>
            </button>
          </form>
          <form method="POST" action="Adopters_and_User_Management_V1.php" class="inline" onsubmit="return confirm('Decline this password reset request?');">
            <input type="hidden" name="action" value="reject_reset_request">
            <input type="hidden" name="reset_request_id" value="<?= $pwrId ?>">
            <input type="hidden" name="keep_q" value="<?= htmlspecialchars($searchQ) ?>">
            <input type="hidden" name="keep_role" value="<?= htmlspecialchars($roleFilter) ?>">
            <input type="hidden" name="keep_verification" value="<?= htmlspecialchars($verifFilter) ?>">
            <input type="hidden" name="keep_housing" value="<?= htmlspecialchars($housingFilter) ?>">
            <input type="hidden" name="keep_page" value="<?= (int)$currentPage ?>">
            <button type="submit" class="px-2.5 py-1.5 rounded-lg bg-white border border-slate-200 hover:bg-rose-50 hover:text-rose-700 hover:border-rose-200 text-slate-600 text-xs font-semibold transition-colors cursor-pointer">
              Decline
            </button>
          </form>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
</section>
<!-- END: Admin-Verified Password Reset Queue -->
<?php endif; ?>
<!-- BEGIN: TopKPIs (1. Summary Overview Bar) -->
<section class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4" data-purpose="kpi-metrics-grid">
<!-- Card 1: Total Registered Users -->
<div class="bg-white border border-slate-200 rounded-xl p-4 shadow-sm relative overflow-hidden">
<div class="flex items-center justify-between">
<span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Total Registered</span>
<div class="w-8 h-8 rounded-lg bg-blue-50 text-blue-600 flex items-center justify-center">
<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path></svg>
</div>
</div>
<div class="mt-2 flex items-baseline gap-2">
<span class="text-2xl font-bold tracking-tight text-slate-900"><?= number_format($totalUsers) ?></span>
<span class="text-[11px] font-semibold text-emerald-600 bg-emerald-50 px-1.5 py-0.5 rounded font-mono">Live DB</span>
</div>
<p class="text-[11px] text-slate-400 mt-1 font-medium">Across all role authorizations</p>
</div>
<!-- Card 2: Verified Adopters -->
<div class="bg-white border border-slate-200 rounded-xl p-4 shadow-sm relative overflow-hidden">
<div class="flex items-center justify-between">
<span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Verified Adopters</span>
<div class="w-8 h-8 rounded-lg bg-emerald-50 text-emerald-600 flex items-center justify-center">
<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path></svg>
</div>
</div>
<div class="mt-2 flex items-baseline gap-2">
<span class="text-2xl font-bold tracking-tight text-slate-900"><?= number_format($verifiedCount) ?></span>
<span class="text-[11px] font-semibold text-emerald-700 bg-emerald-50 px-1.5 py-0.5 rounded font-mono"><?= $verifiedRate ?>% Rate</span>
</div>
<p class="text-[11px] text-slate-400 mt-1 font-medium">Gov ID &amp; Housing verified</p>
</div>
<!-- Card 3: Pending Verifications -->
<div class="bg-white border border-slate-200 rounded-xl p-4 shadow-sm relative overflow-hidden">
<div class="flex items-center justify-between">
<span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Pending Review</span>
<div class="w-8 h-8 rounded-lg bg-amber-50 text-amber-600 flex items-center justify-center">
<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path></svg>
</div>
</div>
<div class="mt-2 flex items-baseline gap-2">
<span class="text-2xl font-bold tracking-tight text-slate-900"><?= number_format($pendingReviewCount) ?></span>
<span class="text-[11px] font-semibold text-amber-700 bg-amber-50 px-1.5 py-0.5 rounded font-mono"><?= $pendingReviewCount > 0 ? 'Immediate Action' : 'All Clear' ?></span>
</div>
<p class="text-[11px] text-slate-400 mt-1 font-medium">Awaiting manual document check</p>
</div>
<!-- Card 4: Flagged / Blacklisted -->
<div class="bg-white border border-slate-200 rounded-xl p-4 shadow-sm relative overflow-hidden">
<div class="flex items-center justify-between">
<span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Flagged / Blacklisted</span>
<div class="w-8 h-8 rounded-lg bg-rose-50 text-rose-600 flex items-center justify-center">
<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M18.364 18.364A9 9 0 005.636 5.636m12.728 12.728A9 9 0 015.636 5.636m12.728 12.728L5.636 5.636" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path></svg>
</div>
</div>
<div class="mt-2 flex items-baseline gap-2">
<span class="text-2xl font-bold tracking-tight text-slate-900"><?= number_format($flaggedCount) ?></span>
<span class="text-[11px] font-semibold text-rose-700 bg-rose-50 px-1.5 py-0.5 rounded font-mono"><?= $flaggedCount > 0 ? 'High Risk' : 'Zero Flags' ?></span>
</div>
<p class="text-[11px] text-slate-400 mt-1 font-medium">Violations, fraud alerts, or risks</p>
</div>
</section>
<!-- END: TopKPIs -->
<!-- BEGIN: MasterDetailContainer -->
<div class="grid grid-cols-1 2xl:grid-cols-12 gap-6 items-start">
<!-- BEGIN: LeftTableSection (7 Cols / 2xl:col-span-7) -->
<div class="2xl:col-span-7 space-y-4">
<!-- Filters Toolbar -->
<form method="GET" action="Adopters_and_User_Management_V1.php" class="bg-white border border-slate-200 rounded-xl p-4 shadow-sm space-y-3">
<input type="hidden" name="housing" id="housing-filter-input" value="<?= htmlspecialchars($housingFilter) ?>">
<div class="grid grid-cols-1 md:grid-cols-3 gap-2.5">
<!-- Search -->
<div class="relative">
<input name="q" value="<?= htmlspecialchars($searchQ) ?>" class="w-full pl-8 pr-3 py-1.5 bg-slate-50 border border-slate-200 rounded-lg text-xs placeholder:text-slate-400 focus:bg-white focus:outline-none focus:ring-1 focus:ring-primary-500" placeholder="Filter by name, email, or USR ID..." type="text">
<svg class="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path></svg>
</div>
<!-- Role Filter -->
<select name="role" onchange="this.form.submit()" class="text-xs bg-slate-50 border border-slate-200 rounded-lg py-1.5 px-3 text-slate-700 focus:bg-white focus:outline-none focus:ring-1 focus:ring-primary-500">
<option value="">Role: All Roles</option>
<option value="adopter-first" <?= $roleFilter === 'adopter-first' ? 'selected' : '' ?>>Adopter - First Time</option>
<option value="adopter-exp" <?= $roleFilter === 'adopter-exp' ? 'selected' : '' ?>>Adopter - Experienced</option>
<option value="volunteer" <?= $roleFilter === 'volunteer' ? 'selected' : '' ?>>Volunteer / Foster</option>
<option value="inspector" <?= $roleFilter === 'inspector' ? 'selected' : '' ?>>Home Inspector</option>
<option value="shelter-admin" <?= $roleFilter === 'shelter-admin' ? 'selected' : '' ?>>Shelter Partner Admin</option>
</select>
<!-- Verification Status Filter -->
<select name="verification" onchange="this.form.submit()" class="text-xs bg-slate-50 border border-slate-200 rounded-lg py-1.5 px-3 text-slate-700 focus:bg-white focus:outline-none focus:ring-1 focus:ring-primary-500">
<option value="">Status: All Clearances</option>
<option value="verified" <?= $verifFilter === 'verified' ? 'selected' : '' ?>>Verified</option>
<option value="pending" <?= $verifFilter === 'pending' ? 'selected' : '' ?>>Pending ID Check</option>
<option value="unverified" <?= $verifFilter === 'unverified' ? 'selected' : '' ?>>Unverified</option>
<option value="resubmit" <?= $verifFilter === 'resubmit' ? 'selected' : '' ?>>Resubmit Req</option>
<option value="fraud" <?= $verifFilter === 'fraud' ? 'selected' : '' ?>>Flagged / Fraud</option>
</select>
</div>
<!-- Housing Type Filter Row -->
<div class="flex items-center justify-between pt-1 border-t border-slate-100 text-xs">
<div class="flex items-center gap-1.5 flex-wrap">
<span class="text-[11px] font-semibold text-slate-400 uppercase tracking-wider mr-1">Housing Filter:</span>
<button type="submit" onclick="document.getElementById('housing-filter-input').value='all';" class="px-2.5 py-1 rounded <?= $housingFilter === 'all' ? 'bg-slate-800 text-white font-semibold' : 'bg-slate-100 text-slate-600 font-medium hover:bg-slate-200' ?> text-[11px] transition-colors">All</button>
<button type="submit" onclick="document.getElementById('housing-filter-input').value='owns';" class="px-2.5 py-1 rounded <?= $housingFilter === 'owns' ? 'bg-slate-800 text-white font-semibold' : 'bg-slate-100 text-slate-600 font-medium hover:bg-slate-200' ?> text-[11px] transition-colors">Owns Home</button>
<button type="submit" onclick="document.getElementById('housing-filter-input').value='renting';" class="px-2.5 py-1 rounded <?= $housingFilter === 'renting' ? 'bg-slate-800 text-white font-semibold' : 'bg-slate-100 text-slate-600 font-medium hover:bg-slate-200' ?> text-[11px] transition-colors">Renting (Landlord Approved)</button>
<button type="submit" onclick="document.getElementById('housing-filter-input').value='pending';" class="px-2.5 py-1 rounded <?= $housingFilter === 'pending' ? 'bg-slate-800 text-white font-semibold' : 'bg-slate-100 text-slate-600 font-medium hover:bg-slate-200' ?> text-[11px] transition-colors">Pending Approval</button>
</div>
<div class="flex items-center gap-2">
<a href="Adopters_and_User_Management_V1.php" class="text-[11px] font-semibold text-slate-500 hover:text-slate-800 flex items-center gap-1">
<svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path></svg>
        Reset Filters
      </a>
</div>
</div>
</form>
<!-- Bulk Selection Toolbar -->
<div id="bulk-action-bar" class="hidden bg-slate-900 text-white rounded-xl px-4 py-2.5 shadow-sm flex flex-wrap items-center justify-between gap-3">
  <div class="flex items-center gap-2 text-xs">
    <span class="inline-flex items-center justify-center px-2 py-0.5 rounded-full bg-[#E05A4F] text-white font-bold font-mono" id="bulk-selected-count">0</span>
    <span class="font-medium text-slate-200">user(s) selected for bulk management</span>
  </div>
  <form id="bulk-action-form" method="POST" action="Adopters_and_User_Management_V1.php" class="flex flex-wrap items-center gap-2">
    <input type="hidden" name="action" value="bulk_action">
    <input type="hidden" name="bulk_op" id="bulk-op-input" value="">
    <input type="hidden" name="keep_q" value="<?= htmlspecialchars($searchQ) ?>">
    <input type="hidden" name="keep_role" value="<?= htmlspecialchars($roleFilter) ?>">
    <input type="hidden" name="keep_verification" value="<?= htmlspecialchars($verifFilter) ?>">
    <input type="hidden" name="keep_housing" value="<?= htmlspecialchars($housingFilter) ?>">
    <input type="hidden" name="keep_page" value="<?= (int)$currentPage ?>">
    <div id="bulk-emails-container"></div>
    <button type="button" onclick="submitBulkAction('verify');" class="px-2.5 py-1.5 text-[11px] font-bold bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg transition-colors">Verify ID</button>
    <button type="button" onclick="submitBulkAction('reactivate');" class="px-2.5 py-1.5 text-[11px] font-bold bg-sky-600 hover:bg-sky-700 text-white rounded-lg transition-colors">Reactivate</button>
    <button type="button" onclick="submitBulkAction('suspend');" class="px-2.5 py-1.5 text-[11px] font-bold bg-rose-600 hover:bg-rose-700 text-white rounded-lg transition-colors">Suspend</button>
    <button type="button" onclick="clearBulkSelection();" class="px-2.5 py-1.5 text-[11px] font-semibold bg-slate-700 hover:bg-slate-600 text-slate-200 rounded-lg transition-colors">Clear</button>
  </form>
</div>
<!-- Adopters Table Container (All 8 Columns) -->
<div class="bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden">
<div class="overflow-x-auto">
<table class="w-full text-left text-xs border-collapse min-w-[780px]">
<thead>
<tr class="bg-slate-50 border-b border-slate-200 text-slate-400 font-semibold uppercase tracking-wider text-[10px]">
<th class="py-3 px-3 w-8 text-center">
<input id="select-all-users" title="Select all rows on this page" class="rounded border-slate-300 text-primary-600 focus:ring-primary-500 cursor-pointer" type="checkbox">
</th>
<th class="py-3 px-3">User Information</th>
<th class="py-3 px-2">Role</th>
<th class="py-3 px-2">Verification</th>
<th class="py-3 px-2">Housing Type</th>
<th class="py-3 px-2 text-center">Activity</th>
<th class="py-3 px-2">Risk</th>
<th class="py-3 px-2 text-center">Status</th>
<th class="py-3 px-3 text-right">Admin Actions</th>
</tr>
</thead>
<tbody class="divide-y divide-slate-100 text-slate-700">
<?php if (empty($pagedUsers)): ?>
<tr>
<td colspan="9" class="py-10 px-4 text-center text-xs text-slate-500">
No adopters matched your current filters. <a href="Adopters_and_User_Management_V1.php" class="text-primary-600 font-semibold underline ml-1">Clear filters</a>
</td>
</tr>
<?php else: ?>
<?php foreach ($pagedUsers as $row):
    $isSelected = $inspectedUser && strtolower($inspectedUser['email']) === strtolower($row['email']);
    $inspectQuery = http_build_query(array_filter([
        'email' => $row['email'],
        'q' => $searchQ,
        'role' => $roleFilter,
        'verification' => $verifFilter,
        'housing' => $housingFilter !== 'all' ? $housingFilter : '',
        'page' => $currentPage > 1 ? $currentPage : '',
    ]));
    $rowUrl = 'Adopters_and_User_Management_V1.php?' . $inspectQuery . '#inspector-panel';
    $activeAppsCount = 0;
    $adoptedAppsCount = 0;
    foreach ($row['apps'] as $ra) {
        $st = strtolower(trim((string)($ra['status'] ?? '')));
        if (in_array($st, ['finalized', 'adopted', 'completed'], true)) {
            $adoptedAppsCount++;
        } elseif (!in_array($st, ['withdrawn', 'rejected'], true)) {
            $activeAppsCount++;
        }
    }
    $roleBadgeClass = str_contains($row['role'], 'Experienced')
        ? 'bg-purple-50 text-purple-700 border-purple-100'
        : (str_contains($row['role'], 'Inspector') ? 'bg-emerald-50 text-emerald-700 border-emerald-100' : 'bg-blue-50 text-blue-700 border-blue-100');
?>
<tr onclick="if(!event.target.closest('button,form,a,input')){window.location.href=<?= htmlspecialchars(json_encode($rowUrl)) ?>;}" class="<?= $isSelected ? 'bg-red-50/40 border-l-4 border-l-[#E05A4F] hover:bg-red-50/60' : 'hover:bg-slate-50' ?> transition-colors cursor-pointer">
<td class="py-3.5 px-3 text-center">
<input value="<?= htmlspecialchars($row['email']) ?>" class="user-row-checkbox rounded border-slate-300 text-primary-600 focus:ring-primary-500 cursor-pointer" type="checkbox">
</td>
<td class="py-3.5 px-3">
<div class="flex items-center gap-2.5">
<div class="relative w-8 h-8 rounded-full border <?= $row['risk'] === 'blacklisted' ? 'border-rose-300 bg-rose-50 text-rose-600' : 'border-slate-300 bg-slate-100 text-slate-600' ?> flex items-center justify-center font-bold text-xs shrink-0 font-mono">
<?= htmlspecialchars($row['initials']) ?>
<?php if ($row['verification'] === 'verified'): ?>
<span class="absolute -bottom-0.5 -right-0.5 w-2.5 h-2.5 bg-emerald-500 rounded-full ring-2 ring-white"></span>
<?php endif; ?>
</div>
<div>
<a class="font-bold text-slate-900 hover:text-primary-600 flex items-center gap-1" href="<?= htmlspecialchars($rowUrl) ?>">
<?= htmlspecialchars($row['full_name']) ?>
<span class="text-[10px] <?= $isSelected ? 'text-primary-600 font-semibold' : 'text-slate-400' ?> font-mono"><?= htmlspecialchars($row['user_code']) ?></span>
</a>
<div class="text-[11px] text-slate-400"><?= htmlspecialchars($row['email']) ?></div>
</div>
</div>
</td>
<td class="py-3.5 px-2">
<span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-semibold border whitespace-nowrap <?= $roleBadgeClass ?>">
<?= htmlspecialchars($row['role_short']) ?>
</span>
</td>
<td class="py-3.5 px-2">
<?php if ($row['verification'] === 'verified'): ?>
<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 whitespace-nowrap">
<svg class="w-2.5 h-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M5 13l4 4L19 7" stroke-linecap="round" stroke-linejoin="round" stroke-width="3"></path></svg>
Verified
</span>
<?php elseif ($row['verification'] === 'pending'): ?>
<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200 whitespace-nowrap">
Pending ID
</span>
<?php elseif ($row['verification'] === 'resubmit'): ?>
<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-orange-50 text-orange-700 border border-orange-200 whitespace-nowrap">
Resubmit Req
</span>
<?php elseif ($row['verification'] === 'fraud'): ?>
<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200 whitespace-nowrap">
Fraud ID
</span>
<?php else: ?>
<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600 border border-slate-200 whitespace-nowrap">
Unverified
</span>
<?php endif; ?>
</td>
<td class="py-3.5 px-2">
<span class="text-[11px] text-slate-700 font-medium block"><?= htmlspecialchars($row['housing_primary']) ?></span>
<span class="text-[10px] <?= $row['verification'] === 'fraud' ? 'text-rose-600' : ($row['verification'] === 'resubmit' ? 'text-amber-600' : 'text-slate-400') ?>"><?= htmlspecialchars($row['housing_sub']) ?></span>
</td>
<td class="py-3.5 px-2 text-center">
<span class="font-mono text-[11px] font-semibold text-slate-800 bg-slate-100 px-1.5 py-0.5 rounded whitespace-nowrap"><?= $activeAppsCount ?> Act · <?= $adoptedAppsCount ?> Ado</span>
</td>
<td class="py-3.5 px-2">
<?php if ($row['risk'] === 'blacklisted'): ?>
<span class="inline-flex items-center gap-1 text-[11px] font-semibold text-rose-600 whitespace-nowrap">
<span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span> Blacklisted
</span>
<?php elseif ($row['risk'] === 'audit'): ?>
<span class="inline-flex items-center gap-1 text-[11px] font-semibold text-amber-600 whitespace-nowrap">
<span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span> Under Audit
</span>
<?php else: ?>
<span class="inline-flex items-center gap-1 text-[11px] font-semibold text-emerald-600">
<span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span> Clear
</span>
<?php endif; ?>
</td>
<td class="py-3.5 px-2 text-center">
<?php
$acctBadge = match ($row['account_status']) {
    'Banned' => 'bg-rose-100 text-rose-800',
    'Suspended', 'Pending' => 'bg-amber-100 text-amber-800',
    default => 'bg-emerald-100 text-emerald-800',
};
?>
<span class="px-2 py-0.5 rounded text-[10px] font-bold <?= $acctBadge ?>"><?= htmlspecialchars($row['account_status']) ?></span>
</td>
<td class="py-3.5 px-3 text-right whitespace-nowrap">
<div class="inline-flex items-center gap-1">
<a href="<?= htmlspecialchars($rowUrl) ?>" class="<?= $isSelected ? 'px-2 py-1 text-[11px] font-bold text-primary-600 bg-white border border-primary-200 rounded hover:bg-primary-50' : 'px-2 py-1 text-[11px] font-medium text-slate-600 bg-slate-50 border border-slate-200 rounded hover:bg-slate-100' ?>"><?= $isSelected ? 'Auditing' : 'Inspect' ?></a>
<form method="POST" action="Adopters_and_User_Management_V1.php" class="inline">
<input type="hidden" name="action" value="quick_verify">
<input type="hidden" name="target_email" value="<?= htmlspecialchars($row['email']) ?>">
<input type="hidden" name="keep_q" value="<?= htmlspecialchars($searchQ) ?>">
<input type="hidden" name="keep_role" value="<?= htmlspecialchars($roleFilter) ?>">
<input type="hidden" name="keep_verification" value="<?= htmlspecialchars($verifFilter) ?>">
<input type="hidden" name="keep_housing" value="<?= htmlspecialchars($housingFilter) ?>">
<input type="hidden" name="keep_page" value="<?= (int)$currentPage ?>">
<button type="submit" class="p-1 text-slate-400 hover:text-emerald-600 hover:bg-slate-100 rounded" title="Verify ID">
<svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path></svg>
</button>
</form>
<?php if (in_array($row['account_status'], ['Suspended', 'Banned'], true)): ?>
<form method="POST" action="Adopters_and_User_Management_V1.php" onsubmit="return confirm('Reactivate this user account and restore sign-in access?');" class="inline">
<input type="hidden" name="action" value="reactivate_account">
<input type="hidden" name="target_email" value="<?= htmlspecialchars($row['email']) ?>">
<input type="hidden" name="keep_q" value="<?= htmlspecialchars($searchQ) ?>">
<input type="hidden" name="keep_role" value="<?= htmlspecialchars($roleFilter) ?>">
<input type="hidden" name="keep_verification" value="<?= htmlspecialchars($verifFilter) ?>">
<input type="hidden" name="keep_housing" value="<?= htmlspecialchars($housingFilter) ?>">
<input type="hidden" name="keep_page" value="<?= (int)$currentPage ?>">
<button type="submit" class="p-1 text-emerald-600 hover:bg-emerald-50 rounded" title="Reactivate Account">
<svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path></svg>
</button>
</form>
<?php else: ?>
<form method="POST" action="Adopters_and_User_Management_V1.php" onsubmit="return confirm('Flag and suspend this user account?');" class="inline">
<input type="hidden" name="action" value="quick_flag">
<input type="hidden" name="target_email" value="<?= htmlspecialchars($row['email']) ?>">
<input type="hidden" name="keep_q" value="<?= htmlspecialchars($searchQ) ?>">
<input type="hidden" name="keep_role" value="<?= htmlspecialchars($roleFilter) ?>">
<input type="hidden" name="keep_verification" value="<?= htmlspecialchars($verifFilter) ?>">
<input type="hidden" name="keep_housing" value="<?= htmlspecialchars($housingFilter) ?>">
<input type="hidden" name="keep_page" value="<?= (int)$currentPage ?>">
<button type="submit" class="p-1 <?= $row['risk'] === 'blacklisted' ? 'text-rose-600' : 'text-slate-400 hover:text-rose-600' ?> hover:bg-slate-100 rounded" title="Flag / Blacklist">
<svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path></svg>
</button>
</form>
<?php endif; ?>
</div>
</td>
</tr>
<?php endforeach; ?>
<?php endif; ?>
</tbody>
</table>
</div>
<!-- Pagination Footer -->
<?php
$showStart = $totalFiltered > 0 ? ($offset + 1) : 0;
$showEnd = min($totalFiltered, $offset + $perPage);
$pageLink = static function (int $p) use ($searchQ, $roleFilter, $verifFilter, $housingFilter, $selectedEmail): string {
    return 'Adopters_and_User_Management_V1.php?' . http_build_query(array_filter([
        'q' => $searchQ,
        'role' => $roleFilter,
        'verification' => $verifFilter,
        'housing' => $housingFilter !== 'all' ? $housingFilter : '',
        'email' => $selectedEmail,
        'page' => $p,
    ]));
};
?>
<div class="bg-slate-50 px-4 py-3 border-t border-slate-200 flex items-center justify-between text-xs text-slate-500">
<span>Showing <strong class="text-slate-800 font-semibold"><?= $showStart ?> to <?= $showEnd ?></strong> of <strong class="text-slate-800 font-semibold"><?= number_format($totalFiltered) ?></strong> users</span>
<div class="flex items-center gap-1">
<a href="<?= $currentPage > 1 ? htmlspecialchars($pageLink($currentPage - 1)) : '#' ?>" class="px-2.5 py-1 rounded border border-slate-200 bg-white text-slate-600 <?= $currentPage <= 1 ? 'opacity-40 pointer-events-none' : 'hover:bg-slate-100' ?>">&lt;</a>
<?php for ($p = 1; $p <= $totalPages; $p++): ?>
<a href="<?= htmlspecialchars($pageLink($p)) ?>" class="px-2.5 py-1 rounded border <?= $p === $currentPage ? 'border-primary-500 bg-primary-50 text-primary-600 font-bold' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-100' ?>"><?= $p ?></a>
<?php endfor; ?>
<a href="<?= $currentPage < $totalPages ? htmlspecialchars($pageLink($currentPage + 1)) : '#' ?>" class="px-2.5 py-1 rounded border border-slate-200 bg-white text-slate-600 <?= $currentPage >= $totalPages ? 'opacity-40 pointer-events-none' : 'hover:bg-slate-100' ?>">&gt;</a>
</div>
</div>
</div>
</div>
<!-- END: LeftTableSection -->
<!-- BEGIN: RightDetailSection (5 Cols - Inspector Panel) -->
<div class="2xl:col-span-5 space-y-4" id="inspector-panel">
<?php if (!$inspectedUser): ?>
<div class="bg-white border border-slate-200 rounded-xl shadow-sm p-8 text-center text-xs text-slate-500">
Select an adopter from the directory table or register a new user to view their live profile and verification dossier.
</div>
<?php else:
    $insProf = $inspectedUser['profile'];
    $insHH = $inspectedUser['household'];
    $insAdopt = $inspectedUser['adopt_info'];
    $insDocs = $inspectedUser['docs'];
    $insAudit = $inspectedUser['audit'];
    $insGovInfo = $inspectedUser['gov_id_info'] ?? $extractGovIdInfo($insDocs);
    $govDoc = $insGovInfo['doc'] ?? null;
    $govDocPath = (string)($insGovInfo['web_path'] ?? '');
    $govDocDisplayName = trim((string)($insGovInfo['name'] ?? '')) ?: 'PhilSys National ID / Gov ID';
    $joinedDisplay = !empty($inspectedUser['created_at']) ? date('M d, Y', strtotime((string)$inspectedUser['created_at'])) : 'Registered Member';
    $resPetsDesc = [];
    if ((int)($insHH['dogs'] ?? 0) > 0) $resPetsDesc[] = (int)$insHH['dogs'] . ' Dog(s)';
    if ((int)($insHH['cats'] ?? 0) > 0) $resPetsDesc[] = (int)$insHH['cats'] . ' Cat(s)';
    foreach ((array)($insHH['additional_pets'] ?? []) as $ap) {
        if (!empty($ap['type'])) $resPetsDesc[] = (int)($ap['count'] ?? 1) . ' ' . $ap['type'];
    }
    $hhAdults = (int)($insHH['adults'] ?? 0);
    $hhChildren = (int)($insHH['children'] ?? 0);
    $hhSeniors = (int)($insHH['seniors'] ?? 0);
    $hhParts = [];
    if ($hhAdults > 0) $hhParts[] = $hhAdults . ' Adult(s)';
    if ($hhChildren > 0) $hhParts[] = $hhChildren . ' Child(ren)';
    if ($hhSeniors > 0) $hhParts[] = $hhSeniors . ' Senior(s)';
    $hhSummaryText = !empty($hhParts) ? implode(', ', $hhParts) : ((string)($insAdopt['occupants_details'] ?? 'Not specified'));
    $expRaw = (string)($insAdopt['experience_level'] ?? '');
    $expDisplay = match ($expRaw) {
        'experienced' => 'Experienced Pet Owner',
        'family_pets' => 'Grew Up With Family Pets',
        'first_time' => 'First-Time Primary Adopter',
        default => ($inspectedUser['role'] === 'Adopter - Experienced' ? 'Experienced Caregiver' : 'First-Time Adopter'),
    };
    $finResp = trim((string)($insAdopt['financial_responsibility'] ?? ''));
    $declaredIncome = trim((string)($insAdopt['monthly_income'] ?? ($insAdopt['income_range'] ?? ($insHH['monthly_income'] ?? ($inspectedUser['latest_app']['income_range'] ?? '')))));
    $declaredBudget = trim((string)($insAdopt['emergency_budget'] ?? ($insHH['vet_budget'] ?? '')));
    $budgetParts = array_values(array_filter([$finResp, $declaredIncome !== '' ? ('Income: ' . $declaredIncome) : '', $declaredBudget], static fn($v) => $v !== ''));
    $budgetText = !empty($budgetParts) ? implode(' • ', $budgetParts) : 'Not Declared';
    $auditNoteVal = trim((string)($insAudit['audit_note'] ?? ''));
?>
<!-- Profile Audit Inspector Box -->
<div class="bg-white border border-slate-200 rounded-xl shadow-sm overflow-hidden">
<!-- Inspector Header -->
<div class="p-5 border-b border-slate-200 bg-slate-50/50">
<div class="flex items-start justify-between">
<div class="flex items-center gap-3">
<div class="relative w-14 h-14 bg-slate-200 border-2 border-slate-300 rounded-xl overflow-hidden flex items-center justify-center shrink-0 font-mono font-bold text-slate-600 text-xs">
<svg class="absolute inset-0 w-full h-full text-slate-300 stroke-1" preserveAspectRatio="none" viewBox="0 0 100 100">
<line stroke="currentColor" x1="0" x2="100" y1="0" y2="100"></line>
<line stroke="currentColor" x1="0" x2="100" y1="100" y2="0"></line>
</svg>
<span class="relative text-xs font-bold text-slate-600"><?= htmlspecialchars($inspectedUser['initials']) ?></span>
<span class="absolute bottom-1 right-1 w-3 h-3 <?= $inspectedUser['verification'] === 'verified' ? 'bg-emerald-500' : 'bg-amber-400' ?> rounded-full border-2 border-white"></span>
</div>
<div>
<div class="flex items-center gap-2">
<h2 class="text-lg font-bold text-slate-900 tracking-tight"><?= htmlspecialchars($inspectedUser['full_name']) ?></h2>
<span class="text-[11px] font-mono bg-slate-100 text-slate-700 px-1.5 py-0.5 rounded font-semibold border border-slate-200"><?= htmlspecialchars($inspectedUser['user_code']) ?></span>
</div>
<p class="text-xs text-slate-500 font-normal">Joined <?= htmlspecialchars($joinedDisplay) ?> • <?= htmlspecialchars($inspectedUser['hub_label']) ?></p>
<div class="flex items-center gap-1.5 mt-1.5 flex-wrap">
<span class="px-2 py-0.5 rounded text-[10px] font-bold <?= $inspectedUser['verification'] === 'verified' ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-amber-50 text-amber-700 border-amber-200' ?> border uppercase tracking-wider"><?= htmlspecialchars(strtoupper($inspectedUser['verification'])) ?></span>
<span class="px-2 py-0.5 rounded text-[10px] font-bold bg-purple-50 text-purple-700 border border-purple-200 uppercase tracking-wider"><?= htmlspecialchars($inspectedUser['role_short']) ?></span>
<span class="px-2 py-0.5 rounded text-[10px] font-semibold bg-slate-100 text-slate-600 uppercase tracking-wider">Risk: <?= htmlspecialchars(ucfirst($inspectedUser['risk'])) ?></span>
</div>
</div>
</div>
</div>
<!-- Tabs: Profile & Housing | Activity & Contracts | Document Auditor -->
<div class="flex border-b border-slate-200 mt-4 -mb-5 gap-1">
<button type="button" onclick="switchInspectorTab('all')" id="tab-all" class="inspector-tab pb-2.5 px-3 text-xs font-bold uppercase tracking-wider text-primary-600 border-b-2 border-primary-600">Profile &amp; Housing</button>
<button type="button" onclick="switchInspectorTab('activity')" id="tab-activity" class="inspector-tab pb-2.5 px-3 text-xs font-semibold uppercase tracking-wider text-slate-500 hover:text-slate-800">Activity &amp; Contracts</button>
<button type="button" onclick="switchInspectorTab('audit')" id="tab-audit" class="inspector-tab pb-2.5 px-3 text-xs font-semibold uppercase tracking-wider text-slate-500 hover:text-slate-800">Document Auditor</button>
</div>
</div>
<!-- Inspector Body Modules -->
<form method="POST" action="Adopters_and_User_Management_V1.php" id="audit-form">
<input type="hidden" name="action" id="audit-form-action" value="save_audit">
<input type="hidden" name="target_email" value="<?= htmlspecialchars($inspectedUser['email']) ?>">
<input type="hidden" name="verification_decision" id="verification-decision-input" value="<?= htmlspecialchars($inspectedUser['verification']) ?>">
<input type="hidden" name="keep_q" value="<?= htmlspecialchars($searchQ) ?>">
<input type="hidden" name="keep_role" value="<?= htmlspecialchars($roleFilter) ?>">
<input type="hidden" name="keep_verification" value="<?= htmlspecialchars($verifFilter) ?>">
<input type="hidden" name="keep_housing" value="<?= htmlspecialchars($housingFilter) ?>">
<input type="hidden" name="keep_page" value="<?= (int)$currentPage ?>">
<div class="p-5 space-y-6">
<!-- Module A: Personal & Contact Details -->
<div class="space-y-3 inspector-mod mod-profile">
<div class="flex items-center justify-between border-b border-slate-100 pb-1.5 gap-2 flex-wrap">
<span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">A. Personal &amp; Contact Details</span>
<div class="flex items-center gap-2.5">
  <span class="text-[11px] font-semibold text-emerald-600 flex items-center gap-1">
    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M5 13l4 4L19 7" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path></svg>
    <?= htmlspecialchars($inspectedUser['email']) ?>
  </span>
  <button type="button" onclick="openEditUserModal();" class="inline-flex items-center gap-1 px-2 py-0.5 text-[11px] font-bold text-slate-700 bg-slate-100 hover:bg-slate-200 border border-slate-200 rounded transition-colors" title="Edit user details or reset password">
    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path></svg>
    Edit / Password
  </button>
</div>
</div>
<div class="grid grid-cols-2 gap-3 text-xs">
<div>
<span class="text-slate-400 block text-[10px] uppercase font-semibold">Legal Full Name</span>
<span class="text-slate-800 font-medium"><?= htmlspecialchars($inspectedUser['full_name']) ?></span>
</div>
<div>
<span class="text-slate-400 block text-[10px] uppercase font-semibold">Direct Phone</span>
<span class="text-slate-800 font-medium font-mono"><?= htmlspecialchars($inspectedUser['phone']) ?></span>
</div>
<div class="col-span-2">
<span class="text-slate-400 block text-[10px] uppercase font-semibold">Residential Address</span>
<span class="text-slate-800 font-medium"><?= htmlspecialchars($inspectedUser['full_address']) ?></span>
</div>
</div>
<?php
    $govExt = $govDocPath !== '' ? strtolower(pathinfo($govDocPath, PATHINFO_EXTENSION)) : '';
    $isGovImage = in_array($govExt, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true);
    $isGovPdf = ($govExt === 'pdf');
?>
<!-- Gov ID Document Box with preview -->
<div class="bg-slate-50 border border-slate-200 rounded-lg p-3 flex items-center justify-between gap-2">
<div class="flex items-center gap-2.5 min-w-0">
<?php if ($govDocPath !== '' && $isGovImage): ?>
<a href="<?= htmlspecialchars($govDocPath) ?>" target="_blank" class="w-12 h-9 bg-white border border-slate-300 rounded overflow-hidden flex items-center justify-center shrink-0 hover:ring-2 hover:ring-[#E05A4F] transition-all" title="Open full Government ID">
  <img src="<?= htmlspecialchars($govDocPath) ?>" alt="Government ID" class="w-full h-full object-cover">
</a>
<?php elseif ($govDocPath !== '' && $isGovPdf): ?>
<a href="<?= htmlspecialchars($govDocPath) ?>" target="_blank" class="w-12 h-9 bg-rose-50 border border-rose-200 rounded flex items-center justify-center shrink-0 text-[10px] font-bold text-rose-700 font-mono">PDF</a>
<?php else: ?>
<div class="w-10 h-7 bg-white border border-slate-300 rounded relative overflow-hidden flex items-center justify-center shrink-0">
<svg class="absolute inset-0 w-full h-full text-slate-300 stroke-1" preserveAspectRatio="none" viewBox="0 0 100 100">
<line stroke="currentColor" x1="0" x2="100" y1="0" y2="100"></line>
<line stroke="currentColor" x1="0" x2="100" y1="100" y2="0"></line>
</svg>
</div>
<?php endif; ?>
<div class="min-w-0">
<span class="text-xs font-bold text-slate-800 block truncate"><?= htmlspecialchars($govDocDisplayName) ?></span>
<span class="text-[10px] text-slate-400"><?= $govDocPath !== '' ? 'Uploaded Document • Verified via Adoptly PH Review' : 'No ID file uploaded by user yet' ?></span>
</div>
</div>
<?php if ($govDocPath !== ''): ?>
<a href="<?= htmlspecialchars($govDocPath) ?>" target="_blank" class="text-xs font-semibold text-primary-600 hover:underline shrink-0">View File</a>
<?php else: ?>
<span class="text-[11px] font-semibold text-slate-400 shrink-0">Pending</span>
<?php endif; ?>
</div>
</div>
<!-- Module B: Housing & Living Conditions -->
<div class="space-y-3 inspector-mod mod-profile">
<div class="flex items-center justify-between border-b border-slate-100 pb-1.5">
<span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">B. Housing &amp; Environment Audit</span>
<span class="text-[10px] font-mono bg-emerald-50 text-emerald-700 px-1.5 py-0.5 rounded font-bold border border-emerald-200"><?= !empty($insHH) ? 'ON FILE' : 'PENDING' ?></span>
</div>
<div class="grid grid-cols-2 gap-3 text-xs">
<div>
<span class="text-slate-400 block text-[10px] uppercase font-semibold">Property Type</span>
<span class="text-slate-800 font-medium"><?= htmlspecialchars((string)($insHH['residence_type'] ?? 'Not specified')) ?></span>
</div>
<div>
<span class="text-slate-400 block text-[10px] uppercase font-semibold">Ownership</span>
<span class="text-slate-800 font-medium"><?= htmlspecialchars((string)($insHH['residence_ownership'] ?? 'Not specified')) ?></span>
</div>
<div>
<span class="text-slate-400 block text-[10px] uppercase font-semibold">Yard &amp; Perimeter</span>
<span class="text-slate-800 font-medium"><?= !empty($insHH['property_features']) ? htmlspecialchars(ucwords(str_replace('_', ' ', implode(', ', (array)$insHH['property_features'])))) : 'Standard Indoor Setup' ?></span>
</div>
<div>
<span class="text-slate-400 block text-[10px] uppercase font-semibold">Household Composition</span>
<span class="text-slate-800 font-medium"><?= htmlspecialchars($hhSummaryText) ?></span>
</div>
</div>
<div class="bg-blue-50/50 border border-blue-100 rounded-lg p-2.5 text-xs text-blue-900 flex items-start gap-2">
<svg class="w-4 h-4 text-blue-500 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path></svg>
<span><?= !empty($resPetsDesc) ? ('Current Resident Pets: ' . htmlspecialchars(implode(', ', $resPetsDesc)) . '.') : 'Current Resident Pets: None declared in household profile.' ?></span>
</div>
</div>
<!-- Module C: Caregiver Experience & Pet Care Readiness -->
<div class="space-y-3 inspector-mod mod-profile">
<div class="flex items-center justify-between border-b border-slate-100 pb-1.5">
<span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">C. Caregiver Experience &amp; Lifestyle</span>
</div>
<div class="grid grid-cols-2 gap-3 text-xs">
<div>
<span class="text-slate-400 block text-[10px] uppercase font-semibold">Caregiver History</span>
<span class="text-slate-800 font-medium"><?= htmlspecialchars($expDisplay) ?></span>
</div>
<div>
<span class="text-slate-400 block text-[10px] uppercase font-semibold">Household Consent</span>
<span class="text-slate-800 font-medium"><?= htmlspecialchars((string)($insHH['household_agreement'] ?? ($insAdopt['adoption_category'] ?? 'Standard Application'))) ?></span>
</div>
<div class="col-span-2">
<span class="text-slate-400 block text-[10px] uppercase font-semibold">Emergency Vet Budget</span>
<span class="text-slate-800 font-medium"><?= htmlspecialchars($budgetText) ?></span>
</div>
</div>
</div>
<!-- Module D: Active Applications, Scheduled Meet & Greet, Adoption Contracts & Microchip -->
<div class="space-y-3 inspector-mod mod-activity">
<div class="flex items-center justify-between border-b border-slate-100 pb-1.5">
<span class="text-[11px] font-bold uppercase tracking-wider text-slate-400">D. Platform Activity &amp; Applications</span>
</div>
<?php if (empty($inspectedUser['apps'])): ?>
<div class="border border-slate-200 rounded-lg p-3 text-xs text-slate-500 bg-slate-50/50">
No adoption applications submitted by this user yet.
</div>
<?php else: ?>
<?php foreach ($inspectedUser['apps'] as $appRow):
    $stLabel = $appRow['status_label'] ?: ('Stage ' . (int)$appRow['stage']);
    $appTime = !empty($appRow['created_at']) ? date('Y-m-d H:i', strtotime((string)$appRow['created_at'])) . ' PHT' : 'Recent';
?>
<div class="border border-slate-200 rounded-lg p-3 space-y-2 hover:border-slate-300 transition-colors bg-white">
<div class="flex items-center justify-between">
<div class="flex items-center gap-2">
<span class="font-bold text-xs text-slate-900"><?= htmlspecialchars((string)($appRow['pet_name'] ?: 'Unnamed Pet')) ?></span>
<span class="text-[10px] font-mono text-slate-400"><?= htmlspecialchars((string)$appRow['reference_id']) ?></span>
</div>
<span class="px-2 py-0.5 rounded text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200">Stage <?= (int)$appRow['stage'] ?>: <?= htmlspecialchars((string)$stLabel) ?></span>
</div>
<div class="flex items-center justify-between text-[11px] text-slate-500">
<span>Submitted: <strong class="font-mono text-slate-700"><?= htmlspecialchars($appTime) ?></strong></span>
<a href="ADOPTION_REVIEW_V1.php?search=<?= urlencode((string)$appRow['reference_id']) ?>" class="text-primary-600 font-semibold hover:underline">Open Review &rarr;</a>
</div>
</div>
<?php endforeach; ?>
<?php endif; ?>
</div>
<!-- Module E: Safety, Screening & Verification Controls (Document Auditor) -->
<div class="space-y-3 pt-2 border-t border-slate-200 inspector-mod mod-audit">
<span class="text-[11px] font-bold uppercase tracking-wider text-slate-400 block">E. Safety, Screening &amp; Verification Controls</span>
<!-- Auditor Action Buttons: Approved | Requires Resubmission | Fake Document / Flag Fraud -->
<div class="grid grid-cols-3 gap-2">
<button type="button" onclick="selectAuditDecision('verified', this)" class="decision-btn px-2.5 py-1.5 text-xs rounded-lg flex items-center justify-center gap-1 transition-colors <?= $inspectedUser['verification'] === 'verified' ? 'font-bold bg-emerald-600 hover:bg-emerald-700 text-white shadow-sm' : 'font-medium bg-slate-100 text-slate-700 hover:bg-slate-200' ?>">
<svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M5 13l4 4L19 7" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path></svg>
          Approved
        </button>
<button type="button" onclick="selectAuditDecision('resubmit', this)" class="decision-btn px-2.5 py-1.5 text-xs rounded-lg text-center transition-colors <?= $inspectedUser['verification'] === 'resubmit' ? 'font-bold bg-amber-600 text-white shadow-sm' : 'font-medium bg-slate-100 text-slate-700 hover:bg-slate-200' ?>">
          Requires Resubmission
        </button>
<button type="button" onclick="selectAuditDecision('fraud', this)" class="decision-btn px-2.5 py-1.5 text-xs rounded-lg text-center transition-colors <?= $inspectedUser['verification'] === 'fraud' ? 'font-bold bg-rose-600 text-white border border-rose-700 shadow-sm' : 'font-medium bg-rose-50 text-rose-700 hover:bg-rose-100 border border-rose-200' ?>">
          Fake Document / Flag Fraud
        </button>
</div>
<!-- Blacklist & Warning System: Staff Audit Log Notes Textarea -->
<div>
<label class="block text-[10px] uppercase font-bold text-slate-400 mb-1">Staff Audit Log Note</label>
<textarea name="audit_note" class="w-full text-xs rounded-lg border-slate-200 focus:ring-primary-500 focus:border-primary-500 placeholder:text-slate-400 text-slate-700" rows="2" placeholder="Record PhilSys verification, Barangay clearance, or screening notes..."><?= htmlspecialchars($auditNoteVal) ?></textarea>
</div>
<!-- Role Management: Super-Admin Platform Role Assignment -->
<div class="flex items-center justify-between pt-1">
<span class="text-xs text-slate-600 font-medium">Assigned Platform Role:</span>
<select name="assigned_role" class="text-xs border-slate-200 rounded-lg py-1 px-2 font-semibold text-slate-700 focus:ring-primary-500">
<option value="Adopter - First Time" <?= $inspectedUser['role'] === 'Adopter - First Time' ? 'selected' : '' ?>>Adopter - First Time</option>
<option value="Adopter - Experienced" <?= $inspectedUser['role'] === 'Adopter - Experienced' ? 'selected' : '' ?>>Adopter - Experienced</option>
<option value="Volunteer / Foster" <?= $inspectedUser['role'] === 'Volunteer / Foster' ? 'selected' : '' ?>>Volunteer / Foster</option>
<option value="Home Inspector" <?= $inspectedUser['role'] === 'Home Inspector' ? 'selected' : '' ?>>Home Inspector</option>
<option value="Shelter Partner Admin" <?= $inspectedUser['role'] === 'Shelter Partner Admin' ? 'selected' : '' ?>>Shelter Partner Admin</option>
</select>
</div>
</div>
</div>
<!-- Inspector Sticky Footer CTA: Flag / Reactivate / Delete and Save & Update Audit -->
<div class="bg-slate-50 border-t border-slate-200 px-5 py-3.5 flex flex-wrap items-center justify-between gap-2">
  <div class="flex items-center gap-2">
    <?php if (in_array($inspectedUser['account_status'], ['Suspended', 'Banned'], true)): ?>
    <button type="submit" onclick="if(!confirm('Reactivate this adopter account and allow sign-in again?')){return false;} document.getElementById('audit-form-action').value='reactivate_account'; return true;" class="px-3 py-1.5 text-xs font-bold text-emerald-700 bg-emerald-50 hover:bg-emerald-100 border border-emerald-300 rounded-lg transition-colors">
      Reactivate Account
    </button>
    <?php else: ?>
    <button type="submit" onclick="if(!confirm('Flag and blacklist/suspend this account?')){return false;} document.getElementById('audit-form-action').value='flag_account'; return true;" class="px-3 py-1.5 text-xs font-bold text-rose-600 hover:bg-rose-50 border border-rose-300 rounded-lg transition-colors">
      Flag Account / Blacklist
    </button>
    <?php endif; ?>
    <button type="submit" onclick="if(!confirm('Permanently delete this user and any non-finalized application drafts? Users with approved/finalized contracts cannot be deleted.')){return false;} document.getElementById('audit-form-action').value='delete_user'; return true;" class="px-2.5 py-1.5 text-xs font-semibold text-slate-500 hover:text-rose-700 hover:bg-rose-50 border border-slate-200 rounded-lg transition-colors" title="Delete User">
      Delete
    </button>
  </div>
  <button type="submit" onclick="document.getElementById('audit-form-action').value='save_audit';" class="px-4 py-1.5 text-xs font-bold text-white bg-[#E05A4F] hover:bg-[#CA483D] rounded-lg shadow-sm transition-colors flex items-center gap-1.5">
    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M5 13l4 4L19 7" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path></svg>
    Save &amp; Update Audit
  </button>
</div>
</form>
</div>
<?php endif; ?>
</div>
<!-- END: RightDetailSection -->
</div>
<!-- END: MasterDetailContainer -->
</main>
<!-- END: ScrollableMainViewport -->
</div>
<!-- END: MainContentArea -->
</div>
<!-- END: MasterLayoutWrapper -->
<script>
function selectAuditDecision(val, btn) {
  var input = document.getElementById('verification-decision-input');
  if (input) input.value = val;
  document.querySelectorAll('.decision-btn').forEach(function(b) {
    b.className = 'decision-btn px-2.5 py-1.5 text-xs rounded-lg text-center transition-colors font-medium bg-slate-100 text-slate-700 hover:bg-slate-200';
  });
  if (val === 'verified') {
    btn.className = 'decision-btn px-2.5 py-1.5 text-xs rounded-lg flex items-center justify-center gap-1 transition-colors font-bold bg-emerald-600 text-white shadow-sm';
  } else if (val === 'resubmit') {
    btn.className = 'decision-btn px-2.5 py-1.5 text-xs rounded-lg text-center transition-colors font-bold bg-amber-600 text-white shadow-sm';
  } else {
    btn.className = 'decision-btn px-2.5 py-1.5 text-xs rounded-lg text-center transition-colors font-bold bg-rose-600 text-white border border-rose-700 shadow-sm';
  }
}
function switchInspectorTab(tab) {
  document.querySelectorAll('.inspector-tab').forEach(function(t) {
    t.className = 'inspector-tab pb-2.5 px-3 text-xs font-semibold uppercase tracking-wider text-slate-500 hover:text-slate-800';
  });
  var activeBtn = document.getElementById('tab-' + tab);
  if (activeBtn) {
    activeBtn.className = 'inspector-tab pb-2.5 px-3 text-xs font-bold uppercase tracking-wider text-primary-600 border-b-2 border-primary-600';
  }
  document.querySelectorAll('.inspector-mod').forEach(function(m) {
    if (tab === 'all') {
      m.style.display = '';
    } else if (tab === 'activity') {
      m.style.display = m.classList.contains('mod-activity') ? '' : 'none';
    } else if (tab === 'audit') {
      m.style.display = m.classList.contains('mod-audit') ? '' : 'none';
    }
  });
}

function openRegisterUserModal() {
  var modal = document.getElementById('register-user-modal');
  if (modal) {
    modal.classList.remove('hidden');
    modal.classList.add('flex');
    var firstInput = modal.querySelector('input[name="full_name"]');
    if (firstInput) firstInput.focus();
  }
}

function closeRegisterUserModal() {
  var modal = document.getElementById('register-user-modal');
  if (modal) {
    modal.classList.add('hidden');
    modal.classList.remove('flex');
  }
}

function openEditUserModal() {
  var modal = document.getElementById('edit-user-modal');
  if (modal) {
    modal.classList.remove('hidden');
    modal.classList.add('flex');
    var firstInput = modal.querySelector('input[name="full_name"]');
    if (firstInput) firstInput.focus();
  }
}

function closeEditUserModal() {
  var modal = document.getElementById('edit-user-modal');
  if (modal) {
    modal.classList.add('hidden');
    modal.classList.remove('flex');
  }
}

function updateBulkBar() {
  var boxes = Array.prototype.slice.call(document.querySelectorAll('.user-row-checkbox'));
  var checked = boxes.filter(function(cb) { return cb.checked; });
  var bar = document.getElementById('bulk-action-bar');
  var countEl = document.getElementById('bulk-selected-count');
  var selectAll = document.getElementById('select-all-users');
  if (countEl) countEl.textContent = String(checked.length);
  if (bar) {
    if (checked.length > 0) {
      bar.classList.remove('hidden');
    } else {
      bar.classList.add('hidden');
    }
  }
  if (selectAll && boxes.length > 0) {
    selectAll.checked = checked.length === boxes.length;
    selectAll.indeterminate = checked.length > 0 && checked.length < boxes.length;
  }
}

function clearBulkSelection() {
  document.querySelectorAll('.user-row-checkbox').forEach(function(cb) {
    cb.checked = false;
  });
  var selectAll = document.getElementById('select-all-users');
  if (selectAll) {
    selectAll.checked = false;
    selectAll.indeterminate = false;
  }
  updateBulkBar();
}

function submitBulkAction(op) {
  var checked = Array.prototype.slice.call(document.querySelectorAll('.user-row-checkbox')).filter(function(cb) { return cb.checked; });
  if (checked.length === 0) {
    alert('Please select at least one user row first.');
    return;
  }
  var labelMap = {
    verify: 'mark IDs as Verified for',
    reactivate: 'reactivate accounts for',
    suspend: 'suspend sign-in access for'
  };
  if (!confirm('Are you sure you want to ' + (labelMap[op] || 'update') + ' ' + checked.length + ' selected user(s)?')) {
    return;
  }
  var container = document.getElementById('bulk-emails-container');
  var opInput = document.getElementById('bulk-op-input');
  var form = document.getElementById('bulk-action-form');
  if (!container || !opInput || !form) return;
  container.innerHTML = '';
  opInput.value = op;
  checked.forEach(function(cb) {
    var hidden = document.createElement('input');
    hidden.type = 'hidden';
    hidden.name = 'selected_emails[]';
    hidden.value = cb.value;
    container.appendChild(hidden);
  });
  form.submit();
}

document.addEventListener('DOMContentLoaded', function() {
  var selectAll = document.getElementById('select-all-users');
  if (selectAll) {
    selectAll.addEventListener('change', function() {
      var target = !!selectAll.checked;
      document.querySelectorAll('.user-row-checkbox').forEach(function(cb) {
        cb.checked = target;
      });
      updateBulkBar();
    });
  }
  document.querySelectorAll('.user-row-checkbox').forEach(function(cb) {
    cb.addEventListener('change', updateBulkBar);
  });

  document.addEventListener('keydown', function(e) {
    if ((e.metaKey || e.ctrlKey) && String(e.key).toLowerCase() === 'k') {
      e.preventDefault();
      var searchInput = document.getElementById('global-user-search');
      if (searchInput) {
        searchInput.focus();
        searchInput.select();
      }
    } else if (e.key === 'Escape') {
      closeRegisterUserModal();
      closeEditUserModal();
    }
  });
});
</script>

<!-- Register New User Modal -->
<div id="register-user-modal" class="hidden fixed inset-0 z-50 items-center justify-center bg-slate-900/50 backdrop-blur-sm p-4" onclick="if(event.target===this){closeRegisterUserModal();}">
  <div class="bg-white border border-slate-200 rounded-2xl shadow-xl w-full max-w-lg overflow-hidden">
    <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between bg-slate-50">
      <div>
        <h2 class="text-base font-bold text-slate-900">Register New Adopter / User</h2>
        <p class="text-[11px] text-slate-500">Creates a full user account directly in the Adoptly users database.</p>
      </div>
      <button type="button" onclick="closeRegisterUserModal();" class="text-slate-400 hover:text-slate-700 p-1 rounded-lg">✕</button>
    </div>
    <form method="POST" action="Adopters_and_User_Management_V1.php" class="p-6 space-y-4 text-xs">
      <input type="hidden" name="action" value="register_user">
      <input type="hidden" name="keep_q" value="<?= htmlspecialchars($searchQ) ?>">
      <input type="hidden" name="keep_role" value="<?= htmlspecialchars($roleFilter) ?>">
      <input type="hidden" name="keep_verification" value="<?= htmlspecialchars($verifFilter) ?>">
      <input type="hidden" name="keep_housing" value="<?= htmlspecialchars($housingFilter) ?>">
      <input type="hidden" name="keep_page" value="<?= (int)$currentPage ?>">

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <div>
          <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Full Name <span class="text-rose-500">*</span></label>
          <input type="text" name="full_name" required placeholder="e.g. Maria Clara Santos" class="w-full px-3 py-2 border border-slate-200 rounded-lg text-xs focus:ring-1 focus:ring-primary-500 focus:border-primary-500">
        </div>
        <div>
          <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Email Address <span class="text-rose-500">*</span></label>
          <input type="email" name="email" required placeholder="adopter@example.com" class="w-full px-3 py-2 border border-slate-200 rounded-lg text-xs focus:ring-1 focus:ring-primary-500 focus:border-primary-500">
        </div>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <div>
          <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Temporary Password <span class="text-rose-500">*</span></label>
          <input type="password" name="password" required minlength="6" placeholder="Min. 6 characters" class="w-full px-3 py-2 border border-slate-200 rounded-lg text-xs focus:ring-1 focus:ring-primary-500 focus:border-primary-500">
        </div>
        <div>
          <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Confirm Password <span class="text-rose-500">*</span></label>
          <input type="password" name="confirm_password" required minlength="6" placeholder="Repeat password" class="w-full px-3 py-2 border border-slate-200 rounded-lg text-xs focus:ring-1 focus:ring-primary-500 focus:border-primary-500">
        </div>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <div>
          <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Mobile Phone</label>
          <input type="text" name="phone" placeholder="+63 917 555 0100" class="w-full px-3 py-2 border border-slate-200 rounded-lg text-xs focus:ring-1 focus:ring-primary-500 focus:border-primary-500">
        </div>
        <div>
          <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Street Address</label>
          <input type="text" name="address" placeholder="Barangay / Street" class="w-full px-3 py-2 border border-slate-200 rounded-lg text-xs focus:ring-1 focus:ring-primary-500 focus:border-primary-500">
        </div>
      </div>

      <div class="grid grid-cols-3 gap-3">
        <div>
          <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">City</label>
          <input type="text" name="city" placeholder="Quezon City" class="w-full px-3 py-2 border border-slate-200 rounded-lg text-xs focus:ring-1 focus:ring-primary-500 focus:border-primary-500">
        </div>
        <div>
          <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Province / NCR</label>
          <input type="text" name="state" placeholder="Metro Manila" class="w-full px-3 py-2 border border-slate-200 rounded-lg text-xs focus:ring-1 focus:ring-primary-500 focus:border-primary-500">
        </div>
        <div>
          <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">ZIP</label>
          <input type="text" name="zip" placeholder="1100" class="w-full px-3 py-2 border border-slate-200 rounded-lg text-xs focus:ring-1 focus:ring-primary-500 focus:border-primary-500">
        </div>
      </div>

      <div class="grid grid-cols-3 gap-3">
        <div>
          <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Assigned Role</label>
          <select name="assigned_role" class="w-full px-2.5 py-2 border border-slate-200 rounded-lg text-xs bg-white">
            <option value="Adopter - First Time">Adopter - First Time</option>
            <option value="Adopter - Experienced">Adopter - Experienced</option>
            <option value="Volunteer / Foster">Volunteer / Foster</option>
            <option value="Home Inspector">Home Inspector</option>
            <option value="Shelter Partner Admin">Shelter Partner Admin</option>
          </select>
        </div>
        <div>
          <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Initial Verification</label>
          <select name="initial_verification" class="w-full px-2.5 py-2 border border-slate-200 rounded-lg text-xs bg-white">
            <option value="pending">Pending Review</option>
            <option value="verified">Pre-Verified ID</option>
          </select>
        </div>
        <div>
          <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Account Status</label>
          <select name="initial_status" class="w-full px-2.5 py-2 border border-slate-200 rounded-lg text-xs bg-white">
            <option value="active">Active</option>
            <option value="suspended">Suspended</option>
          </select>
        </div>
      </div>

      <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2">
        <button type="button" onclick="closeRegisterUserModal();" class="px-4 py-2 text-xs font-semibold text-slate-600 bg-slate-100 hover:bg-slate-200 rounded-lg">Cancel</button>
        <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-[#E05A4F] hover:bg-[#CA483D] rounded-lg shadow-sm">Create User Account</button>
      </div>
    </form>
  </div>
</div>

<?php if ($inspectedUser):
    $edProf = $inspectedUser['profile'];
    $edAcctRaw = strtolower((string)($edProf['account_status'] ?? 'active'));
    $edCity = (string)($edProf['city'] ?? '');
    $edState = (string)($edProf['state'] ?? '');
    $edZip = (string)($edProf['zip'] ?? '');
    $edAddr = (string)($edProf['address'] ?? '');
?>
<!-- Edit User / Password Reset Modal -->
<div id="edit-user-modal" class="hidden fixed inset-0 z-50 items-center justify-center bg-slate-900/50 backdrop-blur-sm p-4" onclick="if(event.target===this){closeEditUserModal();}">
  <div class="bg-white border border-slate-200 rounded-2xl shadow-xl w-full max-w-lg overflow-hidden">
    <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between bg-slate-50">
      <div>
        <h2 class="text-base font-bold text-slate-900">Edit User Details &amp; Password</h2>
        <p class="text-[11px] text-slate-500 font-mono"><?= htmlspecialchars($inspectedUser['email']) ?></p>
      </div>
      <button type="button" onclick="closeEditUserModal();" class="text-slate-400 hover:text-slate-700 p-1 rounded-lg">✕</button>
    </div>
    <form method="POST" action="Adopters_and_User_Management_V1.php" class="p-6 space-y-4 text-xs">
      <input type="hidden" name="action" value="edit_user">
      <input type="hidden" name="target_email" value="<?= htmlspecialchars($inspectedUser['email']) ?>">
      <input type="hidden" name="keep_q" value="<?= htmlspecialchars($searchQ) ?>">
      <input type="hidden" name="keep_role" value="<?= htmlspecialchars($roleFilter) ?>">
      <input type="hidden" name="keep_verification" value="<?= htmlspecialchars($verifFilter) ?>">
      <input type="hidden" name="keep_housing" value="<?= htmlspecialchars($housingFilter) ?>">
      <input type="hidden" name="keep_page" value="<?= (int)$currentPage ?>">

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <div>
          <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Legal Full Name <span class="text-rose-500">*</span></label>
          <input type="text" name="full_name" required value="<?= htmlspecialchars($inspectedUser['full_name']) ?>" class="w-full px-3 py-2 border border-slate-200 rounded-lg text-xs focus:ring-1 focus:ring-primary-500 focus:border-primary-500">
        </div>
        <div>
          <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Direct Phone</label>
          <input type="text" name="phone" value="<?= htmlspecialchars((string)($edProf['phone'] ?? $inspectedUser['phone'])) ?>" class="w-full px-3 py-2 border border-slate-200 rounded-lg text-xs focus:ring-1 focus:ring-primary-500 focus:border-primary-500">
        </div>
      </div>

      <div>
        <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Street Address</label>
        <input type="text" name="address" value="<?= htmlspecialchars($edAddr) ?>" class="w-full px-3 py-2 border border-slate-200 rounded-lg text-xs focus:ring-1 focus:ring-primary-500 focus:border-primary-500">
      </div>

      <div class="grid grid-cols-3 gap-3">
        <div>
          <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">City</label>
          <input type="text" name="city" value="<?= htmlspecialchars($edCity) ?>" class="w-full px-3 py-2 border border-slate-200 rounded-lg text-xs focus:ring-1 focus:ring-primary-500 focus:border-primary-500">
        </div>
        <div>
          <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Province / NCR</label>
          <input type="text" name="state" value="<?= htmlspecialchars($edState) ?>" class="w-full px-3 py-2 border border-slate-200 rounded-lg text-xs focus:ring-1 focus:ring-primary-500 focus:border-primary-500">
        </div>
        <div>
          <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">ZIP</label>
          <input type="text" name="zip" value="<?= htmlspecialchars($edZip) ?>" class="w-full px-3 py-2 border border-slate-200 rounded-lg text-xs focus:ring-1 focus:ring-primary-500 focus:border-primary-500">
        </div>
      </div>

      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Assigned Role</label>
          <select name="assigned_role" class="w-full px-2.5 py-2 border border-slate-200 rounded-lg text-xs bg-white">
            <option value="Adopter - First Time" <?= $inspectedUser['role'] === 'Adopter - First Time' ? 'selected' : '' ?>>Adopter - First Time</option>
            <option value="Adopter - Experienced" <?= $inspectedUser['role'] === 'Adopter - Experienced' ? 'selected' : '' ?>>Adopter - Experienced</option>
            <option value="Volunteer / Foster" <?= $inspectedUser['role'] === 'Volunteer / Foster' ? 'selected' : '' ?>>Volunteer / Foster</option>
            <option value="Home Inspector" <?= $inspectedUser['role'] === 'Home Inspector' ? 'selected' : '' ?>>Home Inspector</option>
            <option value="Shelter Partner Admin" <?= $inspectedUser['role'] === 'Shelter Partner Admin' ? 'selected' : '' ?>>Shelter Partner Admin</option>
          </select>
        </div>
        <div>
          <label class="block text-[11px] font-bold text-slate-600 uppercase mb-1">Account Status</label>
          <select name="account_status" class="w-full px-2.5 py-2 border border-slate-200 rounded-lg text-xs bg-white">
            <option value="active" <?= $edAcctRaw !== 'suspended' ? 'selected' : '' ?>>Active</option>
            <option value="suspended" <?= $edAcctRaw === 'suspended' ? 'selected' : '' ?>>Suspended</option>
          </select>
        </div>
      </div>

      <div class="pt-3 border-t border-slate-100">
        <p class="text-[11px] font-bold text-slate-700 mb-2">Password Reset (Optional — leave blank to keep current password)</p>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
          <div>
            <input type="password" name="new_password" minlength="6" placeholder="New password (min. 6 chars)" class="w-full px-3 py-2 border border-slate-200 rounded-lg text-xs focus:ring-1 focus:ring-primary-500 focus:border-primary-500">
          </div>
          <div>
            <input type="password" name="confirm_password" minlength="6" placeholder="Confirm new password" class="w-full px-3 py-2 border border-slate-200 rounded-lg text-xs focus:ring-1 focus:ring-primary-500 focus:border-primary-500">
          </div>
        </div>
      </div>

      <div class="pt-3 border-t border-slate-100 flex items-center justify-end gap-2">
        <button type="button" onclick="closeEditUserModal();" class="px-4 py-2 text-xs font-semibold text-slate-600 bg-slate-100 hover:bg-slate-200 rounded-lg">Cancel</button>
        <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-[#E05A4F] hover:bg-[#CA483D] rounded-lg shadow-sm">Save Changes</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>
</body></html>
