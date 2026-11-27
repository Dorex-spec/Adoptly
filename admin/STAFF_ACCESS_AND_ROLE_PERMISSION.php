<?php
if (!headers_sent()) {
    header('Content-Type: text/html; charset=UTF-8');
}
if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    session_start();
}
require_once __DIR__ . '/admin_helpers.php';
admin_require_login();
admin_require_permission('staff_management', 'Staff Access & Role Permissions');

$activeOperator = get_logged_in_admin_profile();

/**
 * Resolve a target staff account row from POST db id, email, or key identifier.
 */
if (!function_exists('staff_access_resolve_target_row')) {
function staff_access_resolve_target_row(int $dbId, string $email): ?array
{
    $pdo = db_get_connection();
    if ($dbId > 0) {
        $st = $pdo->prepare("SELECT * FROM staff_accounts WHERE id = :id LIMIT 1");
        $st->execute([':id' => $dbId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            return $row;
        }
    }
    if ($email !== '' && function_exists('db_get_staff_by_identifier')) {
        return db_get_staff_by_identifier($email);
    }
    return null;
}
}

/**
 * Count active Tier 1 Administrators in staff_accounts to protect against last-admin lockout.
 */
if (!function_exists('staff_access_count_active_tier1')) {
function staff_access_count_active_tier1(?int $excludeId = null): int
{
    $rows = function_exists('db_get_verified_staff_accounts') ? db_get_verified_staff_accounts() : db_get_staff_accounts();
    $cnt = 0;
    foreach ($rows as $row) {
        if (strtolower(trim((string)($row['status'] ?? ''))) !== 'active') {
            continue;
        }
        if ($excludeId !== null && (int)($row['id'] ?? 0) === $excludeId) {
            continue;
        }
        $norm = admin_normalize_role_tier((string)($row['role_level'] ?? ''));
        if ((int)$norm['tier_num'] === 1) {
            $cnt++;
        }
    }
    return $cnt;
}
}

// Handle POST updates to staff accounts (role/permissions/contact/security/password/status/delete)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postAction = trim((string)($_POST['action'] ?? ''));
    $staffEmail = strtolower(trim((string)($_POST['staff_email'] ?? '')));
    $staffDbId = (int)($_POST['staff_db_id'] ?? 0);
    $redirectInspect = trim((string)($_POST['inspect_key'] ?? $staffEmail));
    $targetRow = staff_access_resolve_target_row($staffDbId, $staffEmail);
    $resolvedId = (int)($targetRow['id'] ?? $staffDbId);
    $currentOperatorDbId = (int)($activeOperator['db_id'] ?? 0);

    if ($postAction === 'toggle_status' && $resolvedId > 0 && function_exists('db_update_staff_status')) {
        $newStatus = trim((string)($_POST['new_status'] ?? 'suspended')) === 'active' ? 'active' : 'suspended';
        if ($newStatus === 'suspended') {
            if ($targetRow && admin_is_protected_super_admin($targetRow)) {
                if (function_exists('db_log_staff_audit')) {
                    db_log_staff_audit([
                        'staff_id' => $resolvedId,
                        'staff_email' => (string)($targetRow['email'] ?? $staffEmail),
                        'staff_name' => (string)($targetRow['full_name'] ?? ''),
                        'action_type' => 'access_denied',
                        'target_ref' => '#STF-' . str_pad((string)$resolvedId, 4, '0', STR_PAD_LEFT),
                        'summary' => 'Blocked attempt to suspend protected Super Admin account (' . (string)($targetRow['full_name'] ?? $staffEmail) . ')',
                        'actor_name' => $activeOperator['name'],
                        'actor_email' => $activeOperator['email'],
                    ]);
                }
                header('Location: STAFF_ACCESS_AND_ROLE_PERMISSION.php?inspect=' . urlencode($redirectInspect) . '&notice=super_admin_suspend_protected');
                exit;
            }
            if ($currentOperatorDbId > 0 && $resolvedId === $currentOperatorDbId) {
                header('Location: STAFF_ACCESS_AND_ROLE_PERMISSION.php?inspect=' . urlencode($redirectInspect) . '&notice=self_suspend_blocked');
                exit;
            }
            $activeStaff = function_exists('db_get_verified_staff_accounts') ? db_get_verified_staff_accounts() : [];
            $targetNorm = admin_normalize_role_tier((string)($targetRow['role_level'] ?? ''));
            $remainingTier1 = staff_access_count_active_tier1($resolvedId);
            if ((count($activeStaff) <= 1 && !empty($activeStaff) && (int)($activeStaff[0]['id'] ?? 0) === $resolvedId)
                || ((int)$targetNorm['tier_num'] === 1 && $remainingTier1 === 0)) {
                header('Location: STAFF_ACCESS_AND_ROLE_PERMISSION.php?inspect=' . urlencode($redirectInspect) . '&notice=last_admin_protected');
                exit;
            }
        }
        db_update_staff_status($resolvedId, $newStatus);
        if (function_exists('db_log_staff_audit')) {
            db_log_staff_audit([
                'staff_id' => $resolvedId,
                'staff_email' => (string)($targetRow['email'] ?? $staffEmail),
                'staff_name' => (string)($targetRow['full_name'] ?? ''),
                'action_type' => 'status_changed',
                'target_ref' => '#STF-' . str_pad((string)$resolvedId, 4, '0', STR_PAD_LEFT),
                'summary' => ($newStatus === 'suspended' ? 'Suspended' : 'Reactivated') . ' staff account (' . (string)($targetRow['full_name'] ?? $staffEmail) . ')',
                'actor_name' => $activeOperator['name'],
                'actor_email' => $activeOperator['email'],
            ]);
        }
        header('Location: STAFF_ACCESS_AND_ROLE_PERMISSION.php?inspect=' . urlencode($redirectInspect) . '&notice=' . ($newStatus === 'suspended' ? 'suspended' : 'activated'));
        exit;
    }

    if ($postAction === 'save_permissions' && $targetRow && function_exists('db_save_staff_account')) {
        $existingPerms = !empty($targetRow['permissions_json']) ? json_decode((string)$targetRow['permissions_json'], true) : [];
        if (!is_array($existingPerms)) {
            $existingPerms = [];
        }

        $newEmail = strtolower(trim((string)($_POST['staff_new_email'] ?? $targetRow['email'] ?? $staffEmail)));
        $newName = trim((string)($_POST['staff_name'] ?? ($targetRow['full_name'] ?? 'Adoptly Staff')));
        $newPhone = trim((string)($_POST['staff_phone'] ?? ($targetRow['phone'] ?? '+63 917 555 0100')));
        $newDept = trim((string)($_POST['staff_department'] ?? ($existingPerms['department'] ?? 'Operations Command')));
        $newHub = trim((string)($_POST['staff_hub'] ?? ($targetRow['shelter_hub'] ?? 'Quezon City Shelter Hub')));
        $newCode = trim((string)($_POST['staff_code'] ?? ($existingPerms['staff_code'] ?? '')));

        if ($newName === '' || !filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
            header('Location: STAFF_ACCESS_AND_ROLE_PERMISSION.php?inspect=' . urlencode($redirectInspect) . '&notice=validation_error');
            exit;
        }

        $selectedTierLabel = trim((string)($_POST['assigned_role_profile'] ?? ''));
        $roleMap = [
            'Tier 1: Super Administration (Root Access)' => ['role' => 'Super Administration', 'tier' => 'Tier 1 Policy'],
            'Tier 1: Shelter Admin (Full Access)' => ['role' => 'Shelter Admin', 'tier' => 'Tier 1 Policy'],
            'Tier 2: Adoption Screener (Vetting Access)' => ['role' => 'Adoption Screener', 'tier' => 'Tier 2 Policy'],
            'Tier 3: Shelter Caretaker (Pet & Health Log Access)' => ['role' => 'Shelter Caretaker', 'tier' => 'Tier 3 Policy'],
            'Tier 4: Home Inspector (Field Verification Access)' => ['role' => 'Home Inspector', 'tier' => 'Tier 4 Policy'],
        ];
        $mapped = $roleMap[$selectedTierLabel] ?? [
            'role' => (string)($targetRow['role_level'] ?? 'Adoption Screener'),
            'tier' => (string)($existingPerms['tier'] ?? 'Tier 2 Policy'),
        ];

        $tierMeta = admin_normalize_role_tier($mapped['role']);
        $rawFlags = array_values(array_map('strval', (array)($_POST['perm_flags'] ?? [])));
        $validFlagKeys = array_keys(admin_get_permission_catalog());
        $sanitizedFlags = array_values(array_diff(array_intersect($validFlagKeys, $rawFlags), $tierMeta['locked_flags']));

        // Protect Super Admin against any power restriction, flag removal, or role downgrade.
        $isProtectedSuperAdminTarget = admin_is_protected_super_admin($targetRow);
        if ($isProtectedSuperAdminTarget) {
            $missingPowers = array_diff($validFlagKeys, $sanitizedFlags);
            $tryingDowngrade = !str_contains(strtolower($mapped['role']), 'super');
            if ($tryingDowngrade || !empty($missingPowers)) {
                if (function_exists('db_log_staff_audit')) {
                    db_log_staff_audit([
                        'staff_id' => $resolvedId,
                        'staff_email' => (string)($targetRow['email'] ?? $staffEmail),
                        'staff_name' => (string)($targetRow['full_name'] ?? ''),
                        'action_type' => 'access_denied',
                        'target_ref' => '#STF-' . str_pad((string)$resolvedId, 4, '0', STR_PAD_LEFT),
                        'summary' => 'Blocked attempt to restrict powers or downgrade role of Super Admin (' . (string)($targetRow['full_name'] ?? $staffEmail) . ')',
                        'actor_name' => $activeOperator['name'],
                        'actor_email' => $activeOperator['email'],
                    ]);
                }
                header('Location: STAFF_ACCESS_AND_ROLE_PERMISSION.php?inspect=' . urlencode($redirectInspect) . '&notice=super_admin_power_protected');
                exit;
            }
            $mapped['role'] = (string)($targetRow['role_level'] ?? 'Super Admin');
            if (!str_contains(strtolower($mapped['role']), 'super')) {
                $mapped['role'] = 'Super Administration';
            }
            $tierMeta = admin_normalize_role_tier($mapped['role']);
            $sanitizedFlags = $validFlagKeys;
        }

        // Protect the last active Tier 1 administrator from losing Tier 1 / staff_management control.
        $existingTierMeta = admin_normalize_role_tier((string)($targetRow['role_level'] ?? ''));
        $isLastActiveTier1 = ((int)$existingTierMeta['tier_num'] === 1
            && strtolower(trim((string)($targetRow['status'] ?? ''))) === 'active'
            && staff_access_count_active_tier1($resolvedId) === 0);
        if ($isLastActiveTier1 && ((int)$tierMeta['tier_num'] !== 1 || !in_array('staff_management', $sanitizedFlags, true))) {
            header('Location: STAFF_ACCESS_AND_ROLE_PERMISSION.php?inspect=' . urlencode($redirectInspect) . '&notice=self_demote_blocked');
            exit;
        }

        $newPerms = array_merge($existingPerms, [
            'tier' => $tierMeta['tier_label'],
            'department' => $newDept !== '' ? $newDept : 'Operations Command',
            'flags' => $sanitizedFlags,
            'flags_configured' => true,
            'updated_by' => $activeOperator['name'],
            'updated_at' => date('Y-m-d H:i') . ' PHT',
        ]);
        if ($newCode !== '') {
            $newPerms['staff_code'] = '#' . ltrim($newCode, '#');
        }

        $savedResult = db_save_staff_account([
            'staff_db_id' => $resolvedId,
            'username' => ($newEmail !== strtolower((string)$targetRow['email']))
                ? preg_replace('/[^a-z0-9._-]/', '', explode('@', $newEmail)[0])
                : (string)($targetRow['username'] ?? ''),
            'full_name' => $newName,
            'email' => $newEmail,
            'phone' => $newPhone !== '' ? $newPhone : '+63 917 555 0100',
            'role_level' => $mapped['role'],
            'shelter_hub' => $newHub !== '' ? $newHub : 'Quezon City Shelter Hub',
            'status' => (string)($targetRow['status'] ?? 'active'),
            'permissions_json' => $newPerms,
        ]);

        if (!$savedResult) {
            header('Location: STAFF_ACCESS_AND_ROLE_PERMISSION.php?inspect=' . urlencode($redirectInspect) . '&notice=validation_error');
            exit;
        }

        if ($currentOperatorDbId > 0 && $resolvedId === $currentOperatorDbId) {
            $_SESSION['admin_email'] = $newEmail;
            $_SESSION['admin_raw_login'] = $newEmail;
            $_SESSION['admin_username'] = $newName;
            $_SESSION['admin_user'] = $newName;
            $_SESSION['admin_role'] = $mapped['role'];
        }

        if (function_exists('db_log_staff_audit')) {
            db_log_staff_audit([
                'staff_id' => $resolvedId,
                'staff_email' => $newEmail,
                'staff_name' => $newName,
                'action_type' => 'permissions_updated',
                'target_ref' => (string)($newPerms['staff_code'] ?? ('#STF-' . str_pad((string)$resolvedId, 4, '0', STR_PAD_LEFT))),
                'summary' => "Updated role to {$mapped['role']} (" . count($sanitizedFlags) . " active flags) for {$newName}",
                'actor_name' => $activeOperator['name'],
                'actor_email' => $activeOperator['email'],
            ]);
        }

        $nextInspectKey = strtolower(explode('@', $newEmail)[0] ?: $redirectInspect);
        header('Location: STAFF_ACCESS_AND_ROLE_PERMISSION.php?inspect=' . urlencode($nextInspectKey) . '&notice=saved');
        exit;
    }

    if ($postAction === 'update_security' && $targetRow && function_exists('db_save_staff_account')) {
        $existingPerms = !empty($targetRow['permissions_json']) ? json_decode((string)$targetRow['permissions_json'], true) : [];
        if (!is_array($existingPerms)) {
            $existingPerms = [];
        }
        $secMethod = trim((string)($_POST['security_method'] ?? 'Authenticator App'));
        $allowedSec = ['Hardware Key (FIDO2)', 'YubiKey Security Key', 'Authenticator App'];
        if (!in_array($secMethod, $allowedSec, true)) {
            $secMethod = 'Authenticator App';
        }
        $timeoutMin = (int)($_POST['session_timeout_min'] ?? 30);
        if (!in_array($timeoutMin, [15, 30, 60], true)) {
            $timeoutMin = 30;
        }
        $ipBoundary = trim((string)($_POST['ip_boundary'] ?? 'Quezon City HQ (PH-MNL-QC LAN)'));
        $newPerms = array_merge($existingPerms, [
            'security_method' => $secMethod,
            'session_timeout_min' => $timeoutMin,
            'ip_boundary' => $ipBoundary !== '' ? $ipBoundary : 'Quezon City HQ (PH-MNL-QC LAN)',
            'security_updated_by' => $activeOperator['name'],
            'security_updated_at' => date('Y-m-d H:i') . ' PHT',
        ]);
        db_save_staff_account([
            'staff_db_id' => $resolvedId,
            'username' => (string)($targetRow['username'] ?? ''),
            'full_name' => (string)($targetRow['full_name'] ?? 'Adoptly Staff'),
            'email' => (string)($targetRow['email'] ?? $staffEmail),
            'phone' => (string)($targetRow['phone'] ?? '+63 917 555 0100'),
            'role_level' => (string)($targetRow['role_level'] ?? 'Adoption Screener'),
            'shelter_hub' => (string)($targetRow['shelter_hub'] ?? 'Quezon City Shelter Hub'),
            'status' => (string)($targetRow['status'] ?? 'active'),
            'permissions_json' => $newPerms,
        ]);
        if (function_exists('db_log_staff_audit')) {
            db_log_staff_audit([
                'staff_id' => $resolvedId,
                'staff_email' => (string)($targetRow['email'] ?? $staffEmail),
                'staff_name' => (string)($targetRow['full_name'] ?? ''),
                'action_type' => 'security_updated',
                'target_ref' => '#SEC-' . str_pad((string)$resolvedId, 4, '0', STR_PAD_LEFT),
                'summary' => "Updated 2FA shield ({$secMethod}, {$timeoutMin}m timeout, {$ipBoundary})",
                'actor_name' => $activeOperator['name'],
                'actor_email' => $activeOperator['email'],
            ]);
        }
        header('Location: STAFF_ACCESS_AND_ROLE_PERMISSION.php?inspect=' . urlencode($redirectInspect) . '&notice=security_updated');
        exit;
    }

    if ($postAction === 'reset_password' && $targetRow && function_exists('db_save_staff_account')) {
        $newPw = (string)($_POST['new_password'] ?? '');
        $confirmPw = (string)($_POST['confirm_password'] ?? '');
        if (strlen($newPw) < 6 || $newPw !== $confirmPw) {
            header('Location: STAFF_ACCESS_AND_ROLE_PERMISSION.php?inspect=' . urlencode($redirectInspect) . '&notice=validation_error');
            exit;
        }
        $existingPerms = !empty($targetRow['permissions_json']) ? json_decode((string)$targetRow['permissions_json'], true) : [];
        if (!is_array($existingPerms)) {
            $existingPerms = [];
        }
        db_save_staff_account([
            'staff_db_id' => $resolvedId,
            'username' => (string)($targetRow['username'] ?? ''),
            'full_name' => (string)($targetRow['full_name'] ?? 'Adoptly Staff'),
            'email' => (string)($targetRow['email'] ?? $staffEmail),
            'phone' => (string)($targetRow['phone'] ?? '+63 917 555 0100'),
            'role_level' => (string)($targetRow['role_level'] ?? 'Adoption Screener'),
            'shelter_hub' => (string)($targetRow['shelter_hub'] ?? 'Quezon City Shelter Hub'),
            'status' => (string)($targetRow['status'] ?? 'active'),
            'password' => $newPw,
            'permissions_json' => $existingPerms,
        ]);
        if (function_exists('db_log_staff_audit')) {
            db_log_staff_audit([
                'staff_id' => $resolvedId,
                'staff_email' => (string)($targetRow['email'] ?? $staffEmail),
                'staff_name' => (string)($targetRow['full_name'] ?? ''),
                'action_type' => 'password_reset',
                'target_ref' => '#CRED-' . str_pad((string)$resolvedId, 4, '0', STR_PAD_LEFT),
                'summary' => 'Administrative password reset issued for ' . (string)($targetRow['full_name'] ?? $staffEmail),
                'actor_name' => $activeOperator['name'],
                'actor_email' => $activeOperator['email'],
            ]);
        }
        header('Location: STAFF_ACCESS_AND_ROLE_PERMISSION.php?inspect=' . urlencode($redirectInspect) . '&notice=password_reset');
        exit;
    }

    if ($postAction === 'delete_staff' && $targetRow && function_exists('db_delete_staff_account')) {
        if (admin_is_protected_super_admin($targetRow)) {
            if (function_exists('db_log_staff_audit')) {
                db_log_staff_audit([
                    'staff_id' => $resolvedId,
                    'staff_email' => (string)($targetRow['email'] ?? $staffEmail),
                    'staff_name' => (string)($targetRow['full_name'] ?? ''),
                    'action_type' => 'access_denied',
                    'target_ref' => '#STF-' . str_pad((string)$resolvedId, 4, '0', STR_PAD_LEFT),
                    'summary' => 'Blocked attempt to delete protected Super Admin account (' . (string)($targetRow['full_name'] ?? $staffEmail) . ')',
                    'actor_name' => $activeOperator['name'],
                    'actor_email' => $activeOperator['email'],
                ]);
            }
            header('Location: STAFF_ACCESS_AND_ROLE_PERMISSION.php?inspect=' . urlencode($redirectInspect) . '&notice=super_admin_delete_protected');
            exit;
        }
        if ($currentOperatorDbId > 0 && $resolvedId === $currentOperatorDbId) {
            header('Location: STAFF_ACCESS_AND_ROLE_PERMISSION.php?inspect=' . urlencode($redirectInspect) . '&notice=self_delete_blocked');
            exit;
        }
        if (strtolower(trim((string)($targetRow['status'] ?? 'active'))) !== 'suspended') {
            header('Location: STAFF_ACCESS_AND_ROLE_PERMISSION.php?inspect=' . urlencode($redirectInspect) . '&notice=validation_error');
            exit;
        }
        db_delete_staff_account($resolvedId);
        if (function_exists('db_log_staff_audit')) {
            db_log_staff_audit([
                'staff_id' => $resolvedId,
                'staff_email' => (string)($targetRow['email'] ?? $staffEmail),
                'staff_name' => (string)($targetRow['full_name'] ?? ''),
                'action_type' => 'account_deleted',
                'target_ref' => '#STF-' . str_pad((string)$resolvedId, 4, '0', STR_PAD_LEFT),
                'summary' => 'Permanently removed suspended staff account ' . (string)($targetRow['full_name'] ?? $staffEmail),
                'actor_name' => $activeOperator['name'],
                'actor_email' => $activeOperator['email'],
            ]);
        }
        header('Location: STAFF_ACCESS_AND_ROLE_PERMISSION.php?notice=deleted');
        exit;
    }
}

$activeAdmin = get_logged_in_admin_profile();
$currentAdminName = $activeAdmin['name'];
$currentAdminRole = $activeAdmin['role'];

$staffRoster = get_all_admin_staff_roster();

// Handle CSV Export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    admin_require_permission('audit_export', 'Staff Roster CSV Export');
    if (function_exists('db_log_staff_audit')) {
        db_log_staff_audit([
            'staff_id' => (int)($activeAdmin['db_id'] ?? 0),
            'staff_email' => $activeAdmin['email'],
            'staff_name' => $activeAdmin['name'],
            'action_type' => 'csv_exported',
            'target_ref' => '#EXPORT-ROSTER',
            'summary' => 'Exported full Philippine Staff Roster & RBAC CSV (' . count($staffRoster) . ' accounts)',
            'actor_name' => $activeAdmin['name'],
            'actor_email' => $activeAdmin['email'],
        ]);
    }
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="adoptly_ph_staff_roster_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Staff ID', 'Full Name', 'Email', 'Tier', 'Role', 'Department', 'Hub', 'Phone', '2FA Security', 'Session Timeout (Min)', 'Effective Flags', 'Last Active', 'Status']);
    foreach ($staffRoster as $sr) {
        fputcsv($out, [
            $sr['id'],
            $sr['name'],
            $sr['email'],
            $sr['tier'],
            $sr['role'],
            $sr['department'],
            $sr['hub'],
            $sr['phone'],
            $sr['security'],
            $sr['session_timeout_min'] ?? 30,
            implode('|', (array)($sr['effective_flags'] ?? [])),
            $sr['last_active'],
            $sr['status'],
        ]);
    }
    fclose($out);
    exit;
}

// Selected profile in right inspector column
$inspectKey = trim($_GET['inspect'] ?? '');
$inspectedStaff = $activeAdmin;
if ($inspectKey !== '') {
    foreach ($staffRoster as $s) {
        if ($s['key'] === $inspectKey || $s['id'] === $inspectKey || strtolower($s['email']) === strtolower($inspectKey)) {
            $inspectedStaff = $s;
            break;
        }
    }
}
$isInspectedCurrent = ($inspectedStaff['id'] === $activeAdmin['id'] || strtolower($inspectedStaff['email']) === strtolower($activeAdmin['email']));

// Real KPI & normalized Tier counts from database staff roster
$totalStaffCount = count($staffRoster);
$activeStaffCount = 0;
$tier1Count = 0;
$tier2Count = 0;
$tier3Count = 0;
$tier4Count = 0;
foreach ($staffRoster as $sr) {
    if (($sr['status'] ?? 'active') === 'active') {
        $activeStaffCount++;
    }
    $tNum = (int)($sr['tier_num'] ?? 2);
    if ($tNum === 1) {
        $tier1Count++;
    } elseif ($tNum === 2) {
        $tier2Count++;
    } elseif ($tNum === 3) {
        $tier3Count++;
    } else {
        $tier4Count++;
    }
}
$alertBadgeCount = function_exists('get_admin_alert_badge_count') ? get_admin_alert_badge_count() : 0;

// Real per-staff action audit trail + reviewed applications assigned to this staff member
$inspectedAuditLogs = function_exists('db_get_staff_audit_logs')
    ? db_get_staff_audit_logs((string)$inspectedStaff['email'], (string)$inspectedStaff['name'], 6)
    : [];
$inspectedAssignedApps = [];
if (function_exists('db_get_applications')) {
    $allAppsTmp = db_get_applications('all');
    foreach ($allAppsTmp as $appRow) {
        if (strcasecmp(trim((string)($appRow['reviewer'] ?? '')), trim((string)$inspectedStaff['name'])) === 0) {
            $inspectedAssignedApps[] = $appRow;
            if (count($inspectedAssignedApps) >= 3) {
                break;
            }
        }
    }
}

$staffNotice = '';
$staffNoticeKind = 'success';
if (isset($_GET['notice'])) {
    [$staffNoticeKind, $staffNotice] = match ($_GET['notice']) {
        'provisioned' => ['success', 'New staff account provisioned and saved to the Philippines Admin directory.'],
        'saved' => ['success', 'Staff profile, role tier, and granular permissions updated in database.'],
        'suspended' => ['warning', 'Staff account suspended and session access revoked immediately.'],
        'activated' => ['success', 'Staff account reactivated and cleared for login.'],
        'security_updated' => ['success', '2FA shield, session timeout, and IP whitelist policy saved.'],
        'password_reset' => ['success', 'Staff password has been securely reset and logged.'],
        'deleted' => ['success', 'Suspended staff account permanently deleted from directory.'],
        'last_admin_protected' => ['error', 'Action blocked: Cannot suspend the last active Tier 1 administrator account.'],
        'super_admin_delete_protected' => ['error', 'Protected Account: This specific admin cannot be deleted as it is the Super Admin.'],
        'super_admin_suspend_protected' => ['error', 'Protected Account: The Super Admin account cannot be suspended or deactivated.'],
        'super_admin_power_protected' => ['error', 'Protected Account: Super Admin powers and root privileges cannot be restricted or downgraded.'],
        'self_suspend_blocked' => ['error', 'Action blocked: You cannot suspend your own currently signed-in admin account.'],
        'self_demote_blocked' => ['error', 'Action blocked: The last active Tier 1 administrator must retain Tier 1 and Staff Management privileges.'],
        'self_delete_blocked' => ['error', 'Action blocked: You cannot delete your own active session account.'],
        'validation_error' => ['error', 'Validation error: Ensure email is valid and unique, password has 6+ matching chars, and account is suspended before deletion.'],
        'access_denied' => ['error', 'Access denied: Insufficient role privileges for that operation.'],
        default => ['success', ''],
    };
}
?>
<!DOCTYPE html>

<html lang="en" style=""><head><meta charset="utf-8"/><meta content="width=device-width, initial-scale=1.0" name="viewport"/><link href="../assets/vendor/fonts/fonts.css" rel="stylesheet"/><link href="../assets/vendor/fonts/material-symbols.css" rel="stylesheet"/>
<style>@layer base{html,body{margin:0;padding:0;}body{overscroll-behavior:none;}main>:first-child{margin-top:0!important;}main>:last-child{margin-bottom:0!important;}}::-webkit-scrollbar{display:none;}</style><script src="../assets/vendor/tailwindcss.js"></script><script id="tailwind-config">tailwind.config = {
    darkMode: "class",
    theme: {
      extend: {
        "colors": {
          "outline-variant": "#dfbfbb",
          "surface-variant": "#d3e4fe",
          "primary-container": "#c94940",
          "on-primary-container": "#fffbff",
          "secondary-fixed": "#d5e3fd",
          "on-background": "#0b1c30",
          "on-tertiary-fixed": "#001d31",
          "on-primary": "#ffffff",
          "tertiary-fixed-dim": "#93ccff",
          "surface-container-highest": "#d3e4fe",
          "primary-fixed": "#ffdad6",
          "background": "#f8f9ff",
          "on-secondary-fixed": "#0d1c2f",
          "secondary": "#515f74",
          "on-tertiary-fixed-variant": "#004b73",
          "on-error-container": "#93000a",
          "on-secondary-container": "#57657b",
          "on-surface-variant": "#58413e",
          "on-tertiary-container": "#fdfcff",
          "on-error": "#ffffff",
          "on-surface": "#0b1c30",
          "error": "#ba1a1a",
          "surface-container": "#e5eeff",
          "on-primary-fixed": "#410002",
          "primary": "#a8312a",
          "inverse-primary": "#ffb4ab",
          "surface-container-low": "#eff4ff",
          "surface-bright": "#f8f9ff",
          "on-secondary": "#ffffff",
          "inverse-on-surface": "#eaf1ff",
          "surface": "#f8f9ff",
          "primary-fixed-dim": "#ffb4ab",
          "secondary-container": "#d5e3fd",
          "on-secondary-fixed-variant": "#3a485c",
          "tertiary-fixed": "#cce5ff",
          "outline": "#8c716d",
          "on-primary-fixed-variant": "#8a1b18",
          "surface-container-high": "#dce9ff",
          "tertiary-container": "#007bb9",
          "surface-dim": "#cbdbf5",
          "on-tertiary": "#ffffff",
          "surface-tint": "#ab342c",
          "surface-container-lowest": "#ffffff",
          "tertiary": "#006194",
          "inverse-surface": "#213145",
          "error-container": "#ffdad6",
          "secondary-fixed-dim": "#b9c7e0"
        },
        "borderRadius": {
          "DEFAULT": "0.125rem",
          "lg": "0.25rem",
          "xl": "0.5rem",
          "full": "0.75rem"
        },
        "spacing": {
          "margin": "1rem",
          "space-lg": "1rem",
          "space-xs": "0.25rem",
          "margin-desktop": "2rem",
          "space-sm": "0.5rem",
          "space-xl": "1.5rem",
          "space-md": "0.75rem",
          "gutter-desktop": "1.5rem",
          "gutter": "1rem"
        },
        "fontFamily": {
          "code-num": [
            "JetBrains Mono"
          ],
          "body-md": [
            "Hanken Grotesk"
          ],
          "headline-lg": [
            "Hanken Grotesk"
          ],
          "headline-md": [
            "Hanken Grotesk"
          ],
          "body-lg": [
            "Hanken Grotesk"
          ],
          "headline-lg-mobile": [
            "Hanken Grotesk"
          ],
          "body-sm": [
            "Hanken Grotesk"
          ],
          "label-sm": [
            "Hanken Grotesk"
          ],
          "headline-xl": [
            "Hanken Grotesk"
          ],
          "headline-sm": [
            "Hanken Grotesk"
          ],
          "label-md": [
            "Hanken Grotesk"
          ]
        },
        "fontSize": {
          "code-num": [
            "12px",
            {
              "lineHeight": "16px",
              "fontWeight": "500"
            }
          ],
          "body-md": [
            "14px",
            {
              "lineHeight": "20px",
              "fontWeight": "400"
            }
          ],
          "headline-lg": [
            "24px",
            {
              "lineHeight": "32px",
              "letterSpacing": "-0.015em",
              "fontWeight": "600"
            }
          ],
          "headline-md": [
            "18px",
            {
              "lineHeight": "24px",
              "letterSpacing": "-0.01em",
              "fontWeight": "600"
            }
          ],
          "body-lg": [
            "16px",
            {
              "lineHeight": "24px",
              "fontWeight": "400"
            }
          ],
          "headline-lg-mobile": [
            "20px",
            {
              "lineHeight": "28px",
              "letterSpacing": "-0.01em",
              "fontWeight": "600"
            }
          ],
          "body-sm": [
            "13px",
            {
              "lineHeight": "18px",
              "fontWeight": "400"
            }
          ],
          "label-sm": [
            "11px",
            {
              "lineHeight": "14px",
              "letterSpacing": "0.04em",
              "fontWeight": "600"
            }
          ],
          "headline-xl": [
            "32px",
            {
              "lineHeight": "40px",
              "letterSpacing": "-0.02em",
              "fontWeight": "700"
            }
          ],
          "headline-sm": [
            "15px",
            {
              "lineHeight": "20px",
              "fontWeight": "600"
            }
          ],
          "label-md": [
            "12px",
            {
              "lineHeight": "16px",
              "letterSpacing": "0.02em",
              "fontWeight": "600"
            }
          ]
        }
      },
    },
  }</script><style id="brand-style-overrides">:root { --font-poppins: 'Poppins', sans-serif; } body, input, button, select, textarea, h1, h2, h3, h4, h5, h6, p, span:not(.material-symbols-outlined), a, label, table, td, th { font-family: 'Poppins', sans-serif !important; } .material-symbols-outlined { font-family: 'Material Symbols Outlined' !important; } body, main { background-color: #F2F2F2 !important; color: #1F1F1F !important; } aside, header { background-color: #FFFFFF !important; border-color: #E5E5E5 !important; } aside .bg-surface-container-low, aside .bg-surface-container-lowest, header .bg-surface-container-lowest { background-color: #FFFFFF !important; border-color: #E5E5E5 !important; } aside a[data-path="staff-access"] { background-color: #E05A4F !important; color: #FFFFFF !important; } aside a[data-path="staff-access"] .material-symbols-outlined { color: #FFFFFF !important; } .bg-surface-container-lowest, .bg-surface { background-color: #FFFFFF !important; border-color: #E5E5E5 !important; } .bg-surface-container-low { background-color: #FAF8F7 !important; border-color: #E5E5E5 !important; } .bg-surface-container { background-color: #F3EFEF !important; border-color: #E5E5E5 !important; } .border-outline-variant\/20, .border-outline-variant\/30, .border-outline-variant\/40, .divide-outline-variant\/20 > :not([hidden]) ~ :not([hidden]) { border-color: #E5E5E5 !important; } .text-on-surface, .text-headline-xl, .text-headline-md, .text-headline-sm { color: #1F1F1F !important; } .text-secondary, .text-on-surface-variant { color: #555555 !important; } .text-primary { color: #E05A4F !important; } .bg-primary { background-color: #E05A4F !important; color: #FFFFFF !important; } button.bg-primary:hover, a.bg-primary:hover { background-color: #c94a40 !important; } .border-primary, .border-primary\/40, .border-primary\/20 { border-color: #E05A4F !important; } .bg-primary\/10, .bg-primary\/5 { background-color: #FFE1DD !important; } .bg-primary\/10.text-primary, .bg-primary\/5.text-primary { color: #E05A4F !important; } .accent-primary { accent-color: #E05A4F !important; } tr.border-l-primary { border-left-color: #E05A4F !important; background-color: #FFF5F4 !important; } .bg-amber-50, .bg-amber-100 { background-color: #F7E9D7 !important; border-color: #EAD4BD !important; } .text-amber-800, .text-amber-900, .text-amber-700, .text-amber-600 { color: #8F520A !important; } .bg-emerald-50, .bg-emerald-100 { background-color: #E8F5E9 !important; border-color: #C8E6C9 !important; } .text-emerald-600, .text-emerald-700, .text-emerald-800, #10b981 { color: #4CAF50 !important; } .bg-emerald-600, .bg-\[\#10b981\] { background-color: #4CAF50 !important; } .text-error, .text-on-error-container { color: #E53935 !important; } .bg-error-container { background-color: #FFEBEE !important; color: #E53935 !important; } .border-error\/40 { border-color: #E53935 !important; } input:focus, select:focus { border-color: #E05A4F !important; outline-color: #E05A4F !important; } .bg-tertiary\/10 { background-color: #F7E9D7 !important; } .text-tertiary { color: #8F520A !important; } .border-tertiary, .border-tertiary\/20 { border-color: #EAD4BD !important; }</style></head><body class="bg-background font-body-md text-body-md text-on-surface antialiased"><?php require __DIR__ . '/admin_sidebar.php'; ?><div class="pl-64"><header class="fixed top-0 left-64 right-0 h-14 bg-surface-container-lowest border-b border-outline-variant/30 z-40 px-gutter-desktop flex items-center justify-between"><div class="flex items-center gap-space-sm"><a href="v1_dashboard.php" class="font-label-sm text-label-sm text-secondary uppercase font-semibold hover:text-primary">Admin Portal</a><span class="material-symbols-outlined text-[14px] text-secondary">chevron_right</span><span class="font-label-sm text-label-sm text-on-surface font-bold">Staff Access &amp; Roles</span></div><div class="flex items-center gap-space-lg"><form action="ADOPTION_REVIEW_V1.php" method="GET" class="relative flex items-center"><span class="material-symbols-outlined absolute left-2.5 text-[18px] text-secondary">search</span><input name="search" class="w-80 h-[34px] pl-9 pr-12 rounded bg-surface border border-outline-variant/40 font-body-sm text-body-sm text-on-surface placeholder:text-secondary focus:outline-none focus:border-primary" placeholder="Search pets, applications, users..." type="text"/><div class="absolute right-2.5 px-1 py-0.2 rounded border border-outline-variant/40 bg-surface-container font-code-num text-[10px] text-secondary select-none">⌘K</div></form><div class="flex items-center gap-space-xs"><button onclick="window.location.href='alert_notif.php'" class="relative p-1.5 rounded hover:bg-surface-container-high text-on-surface-variant transition-colors" title="Notifications" type="button"><span class="material-symbols-outlined text-[20px]">notifications</span><?php if ($alertBadgeCount > 0): ?><span class="absolute top-1 right-1 w-4 h-4 bg-primary text-on-primary font-code-num text-[10px] font-bold rounded-full flex items-center justify-center leading-none"><?= (int)$alertBadgeCount ?></span><?php endif; ?></button><button onclick="window.location.href='alert_notif.php'" class="p-1.5 rounded hover:bg-surface-container-high text-on-surface-variant transition-colors" title="Help &amp; Support" type="button"><span class="material-symbols-outlined text-[20px]">help</span></button></div><div class="h-6 w-px bg-outline-variant/30"></div><div onclick="window.location.href='STAFF_ACCESS_AND_ROLE_PERMISSION.php'" class="flex items-center gap-space-sm pl-space-xs cursor-pointer select-none" title="Staff Access &amp; Permissions"><div class="w-8 h-8 rounded-full bg-primary flex items-center justify-center"><span class="material-symbols-outlined text-on-primary text-[18px]">person</span></div><div class="flex flex-col"><span class="font-label-md text-label-md text-on-surface font-semibold leading-tight"><?= htmlspecialchars($currentAdminName) ?></span><span class="font-label-sm text-label-sm text-secondary leading-tight"><?= htmlspecialchars($currentAdminRole) ?></span></div><span class="material-symbols-outlined text-[16px] text-secondary">arrow_drop_down</span></div></div></header><main class="w-full pt-14 px-gutter-desktop pb-margin-desktop bg-background min-h-screen"><div class="flex flex-col w-full space-y-space-lg">
<?php if ($staffNotice !== ''):
    $noticeClasses = match ($staffNoticeKind) {
        'error' => 'bg-error-container border-error/40 text-error',
        'warning' => 'bg-amber-50 border-amber-200 text-amber-800',
        default => 'bg-emerald-50 border-emerald-200 text-emerald-800',
    };
?>
<div class="mt-4 p-3 rounded-lg border text-xs font-semibold flex items-center justify-between <?= $noticeClasses ?>">
<span><?= htmlspecialchars($staffNotice) ?></span>
<a href="STAFF_ACCESS_AND_ROLE_PERMISSION.php?inspect=<?= urlencode($inspectedStaff['key']) ?>" class="underline">Dismiss</a>
</div>
<?php endif; ?>
<!-- Top Command & Breadcrumb Context Bar -->
<div class="flex flex-col md:flex-row md:items-center justify-between gap-space-md border-b border-outline-variant/30 pb-space-md">
<div class="flex flex-col gap-1">
<div class="flex items-center gap-2">
<a href="v1_dashboard.php" class="font-label-sm text-label-sm uppercase tracking-wider text-secondary hover:text-primary">Admin Portal</a>
<span class="material-symbols-outlined text-[14px] text-secondary">chevron_right</span>
<span class="font-label-sm text-label-sm uppercase tracking-wider text-primary font-bold">Staff Access</span>
<span class="inline-flex items-center px-2 py-0.5 rounded bg-primary/10 text-primary font-code-num text-[11px] font-semibold">RBAC DIRECTORY</span>
<span class="inline-flex items-center px-2 py-0.5 rounded bg-surface-container text-secondary font-code-num text-[11px]">Hub: PH-MNL-QC</span>
<span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded bg-emerald-50 text-emerald-800 font-label-sm text-[11px] font-semibold border border-emerald-200">
<span class="w-1.5 h-1.5 rounded-full bg-emerald-600 animate-pulse"></span>
          LIVE ACCESS CONTROL
        </span>
</div>
<div class="flex items-baseline gap-space-md">
<h1 class="font-headline-xl text-headline-xl text-on-surface tracking-tight">Staff Access &amp; Role Permissions</h1>
</div>
<p class="font-body-sm text-body-sm text-secondary">
        Manage role-based permissions, govern administrative access tiers, audit security activity, and coordinate staff onboarding across Philippine shelter facilities.
      </p>
</div>
<!-- Quick Actions Header Cluster -->
<div class="flex items-center gap-space-sm self-start md:self-auto shrink-0">
<button onclick="window.location.href='ADOPTION_METRICS_V1.php?tab=audit'" class="h-[34px] px-3 rounded bg-surface-container-lowest border border-outline-variant/40 text-on-surface font-label-md text-label-md hover:bg-surface-container-high transition-colors flex items-center gap-1.5 shadow-sm" type="button">
<span class="material-symbols-outlined text-[16px] text-secondary">security_update_good</span>
        Security Audit Log
      </button>
<button onclick="document.getElementById('role-tiers-section')?.scrollIntoView({behavior:'smooth'});" class="h-[34px] px-3 rounded bg-surface-container-lowest border border-outline-variant/40 text-on-surface font-label-md text-label-md hover:bg-surface-container-high transition-colors flex items-center gap-1.5 shadow-sm" type="button">
<span class="material-symbols-outlined text-[16px] text-secondary">shield</span>
        Role Matrix Config
      </button>
<button class="h-[34px] px-3.5 rounded bg-primary text-on-primary font-label-md text-label-md font-semibold hover:bg-primary-container transition-colors flex items-center gap-1.5 shadow-sm" type="button" onclick="window.location.href='Provision_New_Staff_Account_V1.php'">
<span class="material-symbols-outlined text-[18px]">person_add</span>
        + Invite New Staff Member
      </button>
</div>
</div>
<!-- KPI Metric Summary Bar -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-space-md">
<!-- Card 1 -->
<div class="p-space-md rounded-lg bg-surface-container-lowest border border-outline-variant/30 flex flex-col justify-between">
<div class="flex items-center justify-between text-secondary mb-1">
<span class="font-label-sm text-label-sm uppercase tracking-wider font-semibold">Total Active Staff</span>
<span class="material-symbols-outlined text-[18px] text-primary">groups</span>
</div>
<div class="flex items-baseline gap-2">
<span class="font-code-num text-[28px] font-bold text-on-surface leading-tight"><?= (int)$activeStaffCount ?></span>
<span class="font-label-sm text-label-sm text-secondary">of <?= (int)$totalStaffCount ?> Accounts</span>
</div>
<div class="mt-2 pt-2 border-t border-outline-variant/20 flex items-center justify-between text-secondary">
<span class="inline-flex items-center gap-1 font-label-sm text-label-sm text-emerald-700 font-semibold">
<span class="material-symbols-outlined text-[14px]">trending_up</span> Live DB Roster
        </span>
<span class="font-code-num text-code-num text-secondary">4 Core Tiers</span>
</div>
</div>
<!-- Card 2 -->
<div class="p-space-md rounded-lg bg-surface-container-lowest border border-outline-variant/30 flex flex-col justify-between">
<div class="flex items-center justify-between text-secondary mb-1">
<span class="font-label-sm text-label-sm uppercase tracking-wider font-semibold">Shelter Admins</span>
<span class="material-symbols-outlined text-[18px] text-primary">admin_panel_settings</span>
</div>
<div class="flex items-baseline gap-2">
<span class="font-code-num text-[28px] font-bold text-on-surface leading-tight"><?= (int)$tier1Count ?></span>
<span class="font-label-sm text-label-sm text-secondary">Root / Admins</span>
</div>
<div class="mt-2 pt-2 border-t border-outline-variant/20 flex items-center justify-between text-secondary">
<span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-primary/10 text-primary font-label-sm text-[10px] font-bold">
          Full Governance
        </span>
<span class="font-body-sm text-[11px] text-secondary">Operational &amp; Sign-off</span>
</div>
</div>
<!-- Card 3 -->
<div class="p-space-md rounded-lg bg-surface-container-lowest border border-outline-variant/30 flex flex-col justify-between">
<div class="flex items-center justify-between text-secondary mb-1">
<span class="font-label-sm text-label-sm uppercase tracking-wider font-semibold">Adoption Screeners</span>
<span class="material-symbols-outlined text-[18px] text-amber-600">fact_check</span>
</div>
<div class="flex items-baseline gap-2">
<span class="font-code-num text-[28px] font-bold text-on-surface leading-tight"><?= (int)$tier2Count ?></span>
<span class="font-label-sm text-label-sm text-secondary">Specialists</span>
</div>
<div class="mt-2 pt-2 border-t border-outline-variant/20 flex items-center justify-between text-secondary">
<span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-amber-50 text-amber-800 border border-amber-200 font-label-sm text-[10px] font-bold">
          Active Pipelines
        </span>
<span class="font-code-num text-code-num text-secondary">Application Vetting</span>
</div>
</div>
<!-- Card 4 -->
<div class="p-space-md rounded-lg bg-surface-container-lowest border border-outline-variant/30 flex flex-col justify-between">
<div class="flex items-center justify-between text-secondary mb-1">
<span class="font-label-sm text-label-sm uppercase tracking-wider font-semibold">Care &amp; Inspection</span>
<span class="material-symbols-outlined text-[18px] text-tertiary">home_repair_service</span>
</div>
<div class="flex items-baseline gap-2">
<span class="font-code-num text-[28px] font-bold text-on-surface leading-tight"><?= (int)($tier3Count + $tier4Count) ?></span>
<span class="font-label-sm text-label-sm text-secondary">Field Staff</span>
</div>
<div class="mt-2 pt-2 border-t border-outline-variant/20 flex items-center justify-between text-secondary">
<span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-tertiary/10 text-tertiary font-label-sm text-[10px] font-bold">
          Care &amp; Field Teams
        </span>
<span class="font-code-num text-code-num text-secondary"><?= (int)$tier3Count ?> Caretakers · <?= (int)$tier4Count ?> Inspectors</span>
</div>
</div>
</div>
<!-- Main 2-Column Responsive Layout -->
<div class="grid grid-cols-1 lg:grid-cols-12 gap-space-lg items-start">
<!-- Left Column (~65% width: 8 cols) -->
<div class="lg:col-span-8 flex flex-col gap-space-lg">
<!-- Role Matrix Breakdown Cards -->
<div id="role-tiers-section" class="flex flex-col gap-space-sm">
<div class="flex items-center justify-between flex-wrap gap-2">
<div class="flex items-center gap-2">
<span class="material-symbols-outlined text-secondary text-[20px]">badge</span>
<h2 class="font-headline-sm text-headline-sm text-on-surface font-bold uppercase tracking-tight">Access Privilege Tiers (4 Assigned Roles)</h2>
</div>
<div class="flex items-center gap-2">
<span id="activeTierFilterLabel" class="hidden px-2 py-0.5 rounded bg-primary/10 text-primary font-code-num text-[11px] font-semibold"></span>
<button id="clearTierFilterBtn" onclick="clearRoleTierSelection()" class="hidden text-[11px] font-semibold text-primary hover:underline" type="button">Show All Tiers</button>
<span class="font-label-sm text-label-sm text-secondary">Click tier card to inspect inheritance &amp; filter roster</span>
</div>
</div>
<div class="grid grid-cols-1 md:grid-cols-2 gap-space-md">
<!-- Tier 1: Shelter Admin -->
<div data-tier-card="1" onclick="selectRoleTierCard(1)" class="tier-matrix-card cursor-pointer p-space-md rounded-lg bg-surface-container-lowest border border-primary/40 flex flex-col justify-between relative overflow-hidden group hover:border-primary transition-all">
<div class="absolute top-0 left-0 right-0 h-1 bg-primary"></div>
<div>
<div class="flex items-center justify-between mb-1.5">
<span class="font-headline-sm text-headline-sm text-on-surface font-bold">Shelter Admin</span>
<span class="px-2 py-0.5 rounded bg-primary/10 text-primary border border-primary/20 font-label-sm text-[10px] font-bold uppercase tracking-wide">
                  Full Access
                </span>
</div>
<p class="font-body-sm text-body-sm text-secondary mb-3">
                Complete control over shelter operations, staff user accounts, pet listings, and final adoption approvals.
              </p>
<ul class="space-y-1.5 mb-3">
<li class="flex items-start gap-2 font-body-sm text-[12px] text-on-surface">
<span class="material-symbols-outlined text-[15px] text-primary shrink-0">check_circle</span>
<span class="">Manage staff roles, invites &amp; credential revocations</span>
</li>
<li class="flex items-start gap-2 font-body-sm text-[12px] text-on-surface">
<span class="material-symbols-outlined text-[15px] text-primary shrink-0">check_circle</span>
<span class="">Legal sign-off on binding adoption contracts</span>
</li>
<li class="flex items-start gap-2 font-body-sm text-[12px] text-on-surface">
<span class="material-symbols-outlined text-[15px] text-primary shrink-0">check_circle</span>
<span class="">Direct read/write access to shelter financial &amp; health ledgers</span>
</li>
</ul>
</div>
<div class="pt-2 border-t border-outline-variant/20 flex items-center justify-between text-secondary">
<span class="font-code-num text-code-num text-on-surface font-bold"><?= (int)$tier1Count ?> Staff Member<?= $tier1Count === 1 ? '' : 's' ?></span>
<span class="font-label-sm text-label-sm text-primary font-semibold flex items-center gap-0.5">Tier 1 Highest <span class="material-symbols-outlined text-[14px]">north</span></span>
</div>
</div>
<!-- Tier 2: Adoption Screener -->
<div data-tier-card="2" onclick="selectRoleTierCard(2)" class="tier-matrix-card cursor-pointer p-space-md rounded-lg bg-surface-container-lowest border border-outline-variant/30 flex flex-col justify-between relative overflow-hidden group hover:border-amber-500 transition-all">
<div class="absolute top-0 left-0 right-0 h-1 bg-amber-500"></div>
<div>
<div class="flex items-center justify-between mb-1.5">
<span class="font-headline-sm text-headline-sm text-on-surface font-bold">Adoption Screener</span>
<span class="px-2 py-0.5 rounded bg-amber-50 text-amber-800 border border-amber-200 font-label-sm text-[10px] font-bold uppercase tracking-wide">
                  Vetting Access
                </span>
</div>
<p class="font-body-sm text-body-sm text-secondary mb-3">
                Access focused on evaluating adopters, reviewing documents, and managing application pipelines.
              </p>
<ul class="space-y-1.5 mb-3">
<li class="flex items-start gap-2 font-body-sm text-[12px] text-on-surface">
<span class="material-symbols-outlined text-[15px] text-amber-600 shrink-0">check_circle</span>
<span class="">Review applications and household questionnaires</span>
</li>
<li class="flex items-start gap-2 font-body-sm text-[12px] text-on-surface">
<span class="material-symbols-outlined text-[15px] text-amber-600 shrink-0">check_circle</span>
<span class="">Verify government IDs and landlord approval letters</span>
</li>
<li class="flex items-start gap-2 font-body-sm text-[12px] text-on-surface">
<span class="material-symbols-outlined text-[15px] text-amber-600 shrink-0">check_circle</span>
<span class="">Schedule virtual &amp; in-person meet-and-greets</span>
</li>
</ul>
</div>
<div class="pt-2 border-t border-outline-variant/20 flex items-center justify-between text-secondary">
<span class="font-code-num text-code-num text-on-surface font-bold"><?= (int)$tier2Count ?> Staff Member<?= $tier2Count === 1 ? '' : 's' ?></span>
<span class="font-label-sm text-label-sm text-amber-700 font-semibold">Tier 2 Operations</span>
</div>
</div>
<!-- Tier 3: Shelter Caretaker -->
<div data-tier-card="3" onclick="selectRoleTierCard(3)" class="tier-matrix-card cursor-pointer p-space-md rounded-lg bg-surface-container-lowest border border-outline-variant/30 flex flex-col justify-between relative overflow-hidden group hover:border-emerald-600 transition-all">
<div class="absolute top-0 left-0 right-0 h-1 bg-emerald-600"></div>
<div>
<div class="flex items-center justify-between mb-1.5">
<span class="font-headline-sm text-headline-sm text-on-surface font-bold">Shelter Caretaker</span>
<span class="px-2 py-0.5 rounded bg-emerald-50 text-emerald-800 border border-emerald-200 font-label-sm text-[10px] font-bold uppercase tracking-wide">
                  Clinical &amp; Pet Care
                </span>
</div>
<p class="font-body-sm text-body-sm text-secondary mb-3">
                Operational access centered on animal care, medical logging, and listing preparation.
              </p>
<ul class="space-y-1.5 mb-3">
<li class="flex items-start gap-2 font-body-sm text-[12px] text-on-surface">
<span class="material-symbols-outlined text-[15px] text-emerald-600 shrink-0">check_circle</span>
<span class="">Fill intake, medical histories &amp; vaccination forms</span>
</li>
<li class="flex items-start gap-2 font-body-sm text-[12px] text-on-surface">
<span class="material-symbols-outlined text-[15px] text-emerald-600 shrink-0">check_circle</span>
<span class="">Update kennel wards &amp; quarantine housing slots</span>
</li>
<li class="flex items-start gap-2 font-body-sm text-[12px] text-on-surface">
<span class="material-symbols-outlined text-[15px] text-emerald-600 shrink-0">check_circle</span>
<span class="">Draft and sync verified pet listings into catalog</span>
</li>
</ul>
</div>
<div class="pt-2 border-t border-outline-variant/20 flex items-center justify-between text-secondary">
<span class="font-code-num text-code-num text-on-surface font-bold"><?= (int)$tier3Count ?> Staff Member<?= $tier3Count === 1 ? '' : 's' ?></span>
<span class="font-label-sm text-label-sm text-emerald-700 font-semibold">Tier 3 Animal Care</span>
</div>
</div>
<!-- Tier 4: Home Inspector -->
<div data-tier-card="4" onclick="selectRoleTierCard(4)" class="tier-matrix-card cursor-pointer p-space-md rounded-lg bg-surface-container-lowest border border-outline-variant/30 flex flex-col justify-between relative overflow-hidden group hover:border-tertiary transition-all">
<div class="absolute top-0 left-0 right-0 h-1 bg-tertiary"></div>
<div>
<div class="flex items-center justify-between mb-1.5">
<span class="font-headline-sm text-headline-sm text-on-surface font-bold">Home Inspector</span>
<span class="px-2 py-0.5 rounded bg-tertiary/10 text-tertiary border border-tertiary/20 font-label-sm text-[10px] font-bold uppercase tracking-wide">
                  Field Verification
                </span>
</div>
<p class="font-body-sm text-body-sm text-secondary mb-3">
                Restricted mobile access limited to assigned applicant details and evaluation forms.
              </p>
<ul class="space-y-1.5 mb-3">
<li class="flex items-start gap-2 font-body-sm text-[12px] text-on-surface">
<span class="material-symbols-outlined text-[15px] text-tertiary shrink-0">check_circle</span>
<span class="">Inspect applicant residence parameters &amp; yards</span>
</li>
<li class="flex items-start gap-2 font-body-sm text-[12px] text-on-surface">
<span class="material-symbols-outlined text-[15px] text-tertiary shrink-0">check_circle</span>
<span class="">Submit digital perimeter &amp; fence safety checklists</span>
</li>
<li class="flex items-start gap-2 font-body-sm text-[12px] text-on-surface">
<span class="material-symbols-outlined text-[15px] text-tertiary shrink-0">check_circle</span>
<span class="">Zero access to financial logs, medical ledgers or contracts</span>
</li>
</ul>
</div>
<div class="pt-2 border-t border-outline-variant/20 flex items-center justify-between text-secondary">
<span class="font-code-num text-code-num text-on-surface font-bold"><?= (int)$tier4Count ?> Staff Member<?= $tier4Count === 1 ? '' : 's' ?></span>
<span class="font-label-sm text-label-sm text-tertiary font-semibold">Tier 4 Field Scope</span>
</div>
</div>
</div>
<!-- Interactive Role Inheritance Panel (revealed when clicking any Tier card) -->
<div id="tierInheritancePanel" class="hidden p-space-md rounded-lg bg-surface-container-lowest border border-primary/30 shadow-xs space-y-2.5">
<div class="flex items-center justify-between gap-2">
<div class="flex items-center gap-2">
<span class="material-symbols-outlined text-primary text-[18px]">account_tree</span>
<span id="tierInheritanceTitle" class="font-headline-sm text-headline-sm font-bold text-on-surface">Tier Inheritance &amp; Accessible Modules</span>
</div>
<div class="flex items-center gap-2">
<button onclick="applySelectedTierToInspector()" class="h-7 px-2.5 rounded bg-primary text-on-primary text-[11px] font-semibold hover:bg-primary-container transition-colors" type="button">Apply Tier to Selected Staff</button>
<button onclick="clearRoleTierSelection()" class="text-[11px] text-secondary hover:text-on-surface font-semibold" type="button">Close</button>
</div>
</div>
<p id="tierInheritanceDesc" class="font-body-sm text-[12px] text-secondary"></p>
<div id="tierInheritanceBadges" class="flex flex-wrap gap-1.5"></div>
</div>
</div>
<!-- Staff Directory Table Section -->
<div class="bg-surface-container-lowest border border-outline-variant/30 rounded-lg flex flex-col overflow-hidden">
<!-- Table Filter / Search Header Toolbar -->
<div class="p-space-md border-b border-outline-variant/20 bg-surface-container-low flex flex-col md:flex-row md:items-center justify-between gap-space-sm">
<div class="flex items-center gap-space-sm flex-wrap flex-1">
<div class="relative flex items-center">
<span class="material-symbols-outlined absolute left-2.5 text-[16px] text-secondary">search</span>
<input id="staffSearchInput" oninput="currentStaffPage=1; filterStaffTable()" class="h-[32px] w-64 pl-8 pr-3 rounded bg-surface-container-lowest border border-outline-variant/40 font-body-sm text-body-sm text-on-surface placeholder:text-secondary focus:outline-none focus:border-primary" placeholder="Filter by staff name, ID, or email..." type="text"/>
</div>
<!-- Role Selector (matches normalized Tier 1-4 + specific roles) -->
<select id="roleFilterSelect" onchange="syncRoleTierFromSelect()" class="h-[32px] px-2.5 rounded bg-surface-container-lowest border border-outline-variant/40 font-body-sm text-body-sm text-on-surface focus:outline-none focus:border-primary">
<option value="">All Staff Roles (<?= count($staffRoster) ?>)</option>
<option value="tier:1">Tier 1 · Super &amp; Shelter Admins (<?= (int)$tier1Count ?>)</option>
<option value="tier:2">Tier 2 · Adoption Screeners / Coordinators (<?= (int)$tier2Count ?>)</option>
<option value="tier:3">Tier 3 · Shelter Caretakers / Vets (<?= (int)$tier3Count ?>)</option>
<option value="tier:4">Tier 4 · Home Inspectors (<?= (int)$tier4Count ?>)</option>
</select>
<!-- Status Selector -->
<select id="statusFilterSelect" onchange="currentStaffPage=1; filterStaffTable()" class="h-[32px] px-2.5 rounded bg-surface-container-lowest border border-outline-variant/40 font-body-sm text-body-sm text-on-surface focus:outline-none focus:border-primary">
<option value="">Status: All Accounts</option>
<option value="Active Now">Active Now</option>
<option value="Active">Active Roster</option>
<option value="Suspended">Suspended Accounts</option>
</select>
<!-- 2FA Selector -->
<select id="twofaFilterSelect" onchange="currentStaffPage=1; filterStaffTable()" class="h-[32px] px-2.5 rounded bg-surface-container-lowest border border-outline-variant/40 font-body-sm text-body-sm text-on-surface focus:outline-none focus:border-primary">
<option value="">2FA: All Methods</option>
<option value="Hardware Key">Hardware Key / FIDO2</option>
<option value="YubiKey">YubiKey</option>
<option value="Authenticator App">Authenticator App</option>
</select>
</div>
<div class="flex items-center gap-2 shrink-0">
<span id="showingCount" class="font-code-num text-code-num text-secondary">Showing <?= count($staffRoster) ?> of <?= count($staffRoster) ?></span>
<button onclick="window.location.href='STAFF_ACCESS_AND_ROLE_PERMISSION.php?export=csv'" class="p-1 rounded hover:bg-surface-container text-secondary transition-colors" title="Export CSV" type="button">
<span class="material-symbols-outlined text-[18px]">download</span>
</button>
<button onclick="window.location.reload()" class="p-1 rounded hover:bg-surface-container text-secondary transition-colors" title="Reload List" type="button">
<span class="material-symbols-outlined text-[18px]">refresh</span>
</button>
</div>
</div>
<!-- High-Density Table View -->
<div class="overflow-x-auto">
<table class="w-full text-left border-collapse">
<thead>
<tr class="h-9 bg-surface-container border-b border-outline-variant/30 font-label-sm text-label-sm text-secondary uppercase tracking-wider">
<th class="px-space-md py-1 font-bold">Staff Member</th>
<th class="px-space-md py-1 font-bold">Assigned Tier Role</th>
<th class="px-space-md py-1 font-bold">Department / Hub</th>
<th class="px-space-md py-1 font-bold">2FA Security</th>
<th class="px-space-md py-1 font-bold text-right">Last Active</th>
<th class="px-space-md py-1 font-bold text-center w-16">Actions</th>
</tr>
</thead>
<tbody id="staffTableBody" class="divide-y divide-outline-variant/20 font-body-sm text-body-sm">
<?php foreach ($staffRoster as $staff): 
    $isActive = !empty($staff['is_active_now']);
    $isSuspendedRow = (strtolower(trim((string)($staff['status'] ?? 'active'))) === 'suspended');
    $rowStatusAttr = $isSuspendedRow ? 'Suspended' : ($isActive ? 'Active Now' : 'Active');
    $isInspected = ($inspectedStaff['id'] === $staff['id']);
?>
<tr data-db-id="<?= (int)($staff['db_id'] ?? 0) ?>"
    data-key="<?= htmlspecialchars($staff['key']) ?>"
    data-name="<?= htmlspecialchars($staff['name']) ?>"
    data-email="<?= htmlspecialchars($staff['email']) ?>"
    data-id-code="<?= htmlspecialchars($staff['id']) ?>"
    data-initials="<?= htmlspecialchars($staff['initials']) ?>"
    data-role="<?= htmlspecialchars($staff['role']) ?>"
    data-tier-num="<?= (int)($staff['tier_num'] ?? 2) ?>"
    data-status="<?= $rowStatusAttr ?>"
    data-raw-status="<?= $isSuspendedRow ? 'suspended' : 'active' ?>"
    data-security="<?= htmlspecialchars($staff['security']) ?>"
    data-timeout="<?= (int)($staff['session_timeout_min'] ?? 30) ?>"
    data-ip="<?= htmlspecialchars($staff['ip_boundary'] ?? 'Quezon City HQ (PH-MNL-QC LAN)') ?>"
    data-is-self="<?= $isActive ? '1' : '0' ?>"
    data-is-super-admin="<?= !empty($staff['is_protected_super_admin']) ? '1' : '0' ?>"
    class="<?= $isActive ? 'bg-primary/5 border-l-4 border-l-primary hover:bg-primary/10' : ($isInspected ? 'bg-surface-container/50 border-l-4 border-l-outline hover:bg-surface-container-low' : 'hover:bg-surface-container-low') ?> transition-colors group cursor-pointer" onclick="window.location.href='STAFF_ACCESS_AND_ROLE_PERMISSION.php?inspect=<?= urlencode($staff['key']) ?>'">
<td class="px-space-md py-2.5">
<div class="flex items-center gap-space-sm">
<div class="w-8 h-8 rounded-full <?= $staff['avatar_bg'] ?> font-bold flex items-center justify-center font-code-num text-[12px] shrink-0 border">
<?= htmlspecialchars($staff['initials']) ?>
</div>
<div class="flex flex-col min-w-0">
<div class="flex items-center gap-1.5 flex-wrap">
<span class="font-headline-sm text-headline-sm font-semibold <?= $isActive ? 'text-primary' : 'text-on-surface' ?> truncate"><?= htmlspecialchars($staff['name']) ?></span>
<span class="font-code-num text-[11px] <?= $isActive ? 'text-primary font-bold' : 'text-secondary' ?>"><?= htmlspecialchars($staff['id']) ?></span>
<?php if (!$isSuspendedRow): ?>
<span class="inline-flex items-center gap-0.5 px-1.5 py-0.2 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 text-[9px] font-bold uppercase tracking-wider">Verified Admin</span>
<?php else: ?>
<span class="inline-flex items-center gap-0.5 px-1.5 py-0.2 rounded bg-error-container text-error border border-error/40 text-[9px] font-bold uppercase tracking-wider">Suspended</span>
<?php endif; ?>
<?php if ($isActive): ?>
<span class="px-1 py-0.2 rounded bg-primary text-on-primary text-[9px] font-bold uppercase tracking-wider">Active View</span>
<?php endif; ?>
</div>
<span class="font-body-sm text-[12px] text-secondary truncate"><?= htmlspecialchars($staff['email']) ?></span>
</div>
</div>
</td>
<td class="px-space-md py-2.5">
<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded <?= $staff['role_pill'] ?> border font-label-sm text-[11px] font-bold">
<span class="w-1.5 h-1.5 rounded-full <?= $staff['role_dot'] ?>"></span>
<?= htmlspecialchars($staff['role']) ?>
</span>
</td>
<td class="px-space-md py-2.5">
<div class="flex flex-col">
<span class="text-on-surface font-medium"><?= htmlspecialchars($staff['department']) ?></span>
<span class="font-code-num text-[11px] text-secondary"><?= htmlspecialchars($staff['hub']) ?></span>
</div>
</td>
<td class="px-space-md py-2.5">
<span class="inline-flex items-center gap-1 <?= $staff['security_class'] ?> px-2 py-0.5 rounded text-[11px] font-medium border">
<span class="material-symbols-outlined text-[13px]"><?= htmlspecialchars($staff['security_icon']) ?></span>
<?= htmlspecialchars($staff['security']) ?>
</span>
</td>
<td class="px-space-md py-2.5 text-right font-code-num text-code-num <?= $isActive ? 'text-primary font-semibold' : 'text-secondary' ?>">
<?= htmlspecialchars($isSuspendedRow ? 'Suspended' : ($isActive ? 'Active Now' : $staff['last_active'])) ?>
</td>
<td class="px-space-md py-2.5 text-center">
<button class="staff-action-trigger p-1.5 rounded-lg hover:bg-surface-container text-secondary hover:text-primary transition-colors inline-flex items-center justify-center" title="Open Staff Actions" aria-haspopup="menu" type="button" onclick="event.stopPropagation(); openRowActionMenu(event, this);">
<span class="material-symbols-outlined text-[18px]">more_vert</span>
</button>
</td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>
<!-- Table Pagination Footer -->
<div class="p-space-sm border-t border-outline-variant/20 bg-surface-container-low flex items-center justify-between text-secondary">
<div class="flex items-center gap-2">
<span class="font-body-sm text-[12px]">Rows per page:</span>
<select id="rowsPerPageSelect" onchange="currentStaffPage=1; filterStaffTable()" class="h-7 px-2 rounded bg-surface-container-lowest border border-outline-variant/40 font-code-num text-[12px] font-bold text-on-surface focus:outline-none focus:border-primary">
<option value="10" selected="">10</option>
<option value="5">5</option>
<option value="25">25</option>
<option value="all">All (<?= count($staffRoster) ?>)</option>
</select>
</div>
<div class="flex items-center gap-space-sm">
<span id="staffPageLabel" class="font-code-num text-code-num text-secondary">Page 1 of 1</span>
<div class="flex items-center gap-1">
<button id="staffPrevPageBtn" onclick="changeStaffPage(-1)" class="p-1 rounded border border-outline-variant/30 text-secondary hover:bg-surface-container transition-colors" type="button">
<span class="material-symbols-outlined text-[16px]">chevron_left</span>
</button>
<button id="staffNextPageBtn" onclick="changeStaffPage(1)" class="p-1 rounded border border-outline-variant/30 text-secondary hover:bg-surface-container transition-colors" type="button">
<span class="material-symbols-outlined text-[16px]">chevron_right</span>
</button>
</div>
</div>
</div>
</div>
</div>
<!-- Right Column (~35% width: 4 cols) - Selected Staff Profile & Permission Inspector -->
<div class="lg:col-span-4 flex flex-col gap-space-md" id="staff-inspector">
<div class="bg-surface-container-lowest border border-outline-variant/30 rounded-lg flex flex-col overflow-hidden shadow-sm">
<!-- Inspector Top Header & Identity Card -->
<div class="p-space-md border-b border-outline-variant/20 bg-surface-container-low flex flex-col gap-space-sm">
<div class="flex items-start justify-between">
<div class="flex items-center gap-3">
<div class="w-12 h-12 rounded-full <?= $inspectedStaff['avatar_bg'] ?> border-2 flex items-center justify-center font-bold font-code-num text-[16px]">
<?= htmlspecialchars($inspectedStaff['initials']) ?>
</div>
<div class="flex flex-col">
<div class="flex items-center gap-1.5 flex-wrap">
<h3 class="font-headline-md text-headline-md text-on-surface font-bold"><?= htmlspecialchars($inspectedStaff['full_name'] ?? $inspectedStaff['name']) ?></h3>
<?php if (($inspectedStaff['status'] ?? 'active') === 'suspended'): ?>
<span class="inline-flex items-center gap-1 px-2 py-0.2 rounded bg-error-container text-error border border-error/40 font-label-sm text-[10px] font-bold">
Suspended • Unverified
</span>
<?php elseif ($isInspectedCurrent): ?>
<span class="inline-flex items-center gap-1 px-2 py-0.2 rounded bg-emerald-50 text-emerald-800 border border-emerald-200 font-label-sm text-[10px] font-bold">
<span class="material-symbols-outlined text-[12px]">verified</span>
Verified Admin • Active Now
</span>
<?php else: ?>
<span class="inline-flex items-center gap-1 px-2 py-0.2 rounded bg-emerald-50 text-emerald-800 border border-emerald-200 font-label-sm text-[10px] font-bold">
<span class="material-symbols-outlined text-[12px]">verified</span>
Verified Admin
</span>
<?php endif; ?>
</div>
<span class="font-code-num text-code-num text-secondary">Staff ID: <?= htmlspecialchars($inspectedStaff['id']) ?></span>
<span class="font-label-sm text-[11px] text-secondary"><?= htmlspecialchars($inspectedStaff['joined']) ?></span>
</div>
</div>
<a href="Provision_New_Staff_Account_V1.php" class="p-1 rounded hover:bg-surface-container text-secondary transition-colors" title="Provision New Staff Member">
<span class="material-symbols-outlined text-[20px]">person_add</span>
</a>
</div>
<!-- Inspector Tabs -->
<div class="flex items-center gap-1 border-b border-outline-variant/20 -mb-space-md pt-2">
<button id="staffTabAll" class="staff-tab px-3 py-1.5 font-label-sm text-label-sm font-bold text-primary border-b-2 border-primary" type="button" onclick="switchStaffInspectorTab('all')">
Permissions &amp; Scope
</button>
<button id="staffTabAudit" class="staff-tab px-3 py-1.5 font-label-sm text-label-sm font-medium text-secondary hover:text-on-surface transition-colors" type="button" onclick="switchStaffInspectorTab('audit')">
Activity Audit Log
</button>
<button class="px-3 py-1.5 font-label-sm text-label-sm font-medium text-secondary hover:text-on-surface transition-colors" type="button" onclick="window.location.href='ADOPTION_REVIEW_V1.php?reviewer=<?= urlencode($inspectedStaff['name']) ?>'">
Assigned Queue
</button>
</div>
</div>
<!-- Inspector Body Scrollable Contents -->
<form method="POST" action="STAFF_ACCESS_AND_ROLE_PERMISSION.php" id="staff-permissions-form">
<input type="hidden" name="action" value="save_permissions">
<input type="hidden" name="staff_db_id" value="<?= (int)($inspectedStaff['db_id'] ?? 0) ?>">
<input type="hidden" name="staff_email" value="<?= htmlspecialchars($inspectedStaff['email']) ?>">
<input type="hidden" name="inspect_key" value="<?= htmlspecialchars($inspectedStaff['key']) ?>">
<div class="p-space-md flex flex-col gap-space-md">
<!-- Section A: Identity & Contact -->
<div class="flex flex-col gap-2 staff-mod staff-mod-perm">
<div class="flex items-center justify-between">
<span class="font-label-sm text-label-sm text-secondary uppercase font-bold tracking-wider">Staff Identity &amp; Role</span>
<button id="toggleContactEditBtn" class="text-primary font-label-sm text-[11px] font-semibold hover:underline" type="button" onclick="toggleStaffContactEdit()">Edit Contact</button>
</div>
<div class="p-space-sm rounded bg-surface-container-low border border-outline-variant/20 space-y-1.5">
<div class="flex justify-between items-center text-[13px]">
<span class="text-secondary">Work Email</span>
<span class="staff-view-field font-code-num text-[12px] font-semibold text-on-surface select-all"><?= htmlspecialchars($inspectedStaff['email']) ?></span>
<input name="staff_new_email" value="<?= htmlspecialchars($inspectedStaff['email']) ?>" class="staff-edit-field hidden h-7 px-2 rounded border border-outline-variant/40 text-xs font-code-num text-on-surface w-48" type="email">
</div>
<div class="flex justify-between items-center text-[13px]">
<span class="text-secondary">Staff System ID</span>
<span class="staff-view-field font-code-num text-[12px] text-on-surface"><?= htmlspecialchars($inspectedStaff['id']) ?></span>
<input name="staff_code" value="<?= htmlspecialchars($inspectedStaff['id']) ?>" class="staff-edit-field hidden h-7 px-2 rounded border border-outline-variant/40 text-xs font-code-num text-on-surface w-48" type="text">
</div>
<div class="flex justify-between items-center text-[13px]">
<span class="text-secondary">Full Name</span>
<span class="staff-view-field font-medium text-on-surface"><?= htmlspecialchars($inspectedStaff['name']) ?></span>
<input name="staff_name" value="<?= htmlspecialchars($inspectedStaff['name']) ?>" class="staff-edit-field hidden h-7 px-2 rounded border border-outline-variant/40 text-xs text-on-surface w-48" type="text">
</div>
<div class="flex justify-between items-center text-[13px]">
<span class="text-secondary">Department</span>
<span class="staff-view-field font-medium text-on-surface"><?= htmlspecialchars($inspectedStaff['department']) ?></span>
<input name="staff_department" value="<?= htmlspecialchars($inspectedStaff['department']) ?>" class="staff-edit-field hidden h-7 px-2 rounded border border-outline-variant/40 text-xs text-on-surface w-48" type="text">
</div>
<div class="flex justify-between items-center text-[13px]">
<span class="text-secondary">Shelter Hub</span>
<span class="staff-view-field font-medium text-on-surface"><?= htmlspecialchars($inspectedStaff['hub']) ?></span>
<?php
$hubChoices = array_unique(array_filter([
    $inspectedStaff['hub'],
    'Quezon City Shelter Hub',
    'Makati Care Hub',
    'Manila Veterinary Wing',
    'BGC Intake Center',
    'Cebu City Regional Hub',
    'Davao City Intake Annex',
    'Remote / Field Inspector Unit',
]));
?>
<select name="staff_hub" class="staff-edit-field hidden h-7 px-2 rounded border border-outline-variant/40 text-xs text-on-surface w-48 bg-surface-container-lowest">
<?php foreach ($hubChoices as $hc): ?>
<option value="<?= htmlspecialchars($hc) ?>" <?= (strcasecmp($hc, (string)$inspectedStaff['hub']) === 0) ? 'selected=""' : '' ?>><?= htmlspecialchars($hc) ?></option>
<?php endforeach; ?>
</select>
</div>
<div class="flex justify-between items-center text-[13px]">
<span class="text-secondary">Work Phone</span>
<span class="staff-view-field font-code-num text-[12px] text-on-surface"><?= htmlspecialchars($inspectedStaff['phone']) ?></span>
<input name="staff_phone" value="<?= htmlspecialchars($inspectedStaff['phone']) ?>" class="staff-edit-field hidden h-7 px-2 rounded border border-outline-variant/40 text-xs font-code-num text-on-surface w-48" type="text">
</div>
<div class="flex justify-between items-center text-[13px]">
<span class="text-secondary">Work Station</span>
<span class="font-medium text-on-surface"><?= htmlspecialchars($inspectedStaff['station']) ?></span>
</div>
</div>
</div>
<!-- Section B: Role Assignment & Granular Overrides -->
<?php
$isInspectedSuperAdmin = !empty($inspectedStaff['is_protected_super_admin']);
$savedFlags = is_array($inspectedStaff['effective_flags'] ?? null)
    ? $inspectedStaff['effective_flags']
    : admin_get_staff_effective_flags($inspectedStaff);
$inspectedTierNum = (int)($inspectedStaff['tier_num'] ?? 2);
$canFinalSign = ($inspectedTierNum === 1);
$canMedical = in_array($inspectedTierNum, [1, 3], true);
$canStaffMgmt = ($inspectedTierNum === 1);
$tierSelectVal = (string)($inspectedStaff['tier_select'] ?? '');

$flagUiRows = [
    ['key' => 'pipeline_approval', 'title' => 'Application Pipeline Approval (Stage 1-3)', 'desc' => 'Permits moving applicants through preliminary reviews', 'locked' => false, 'lockHint' => ''],
    ['key' => 'gov_id_audit', 'title' => 'Gov ID & Barangay Clearance Verification', 'desc' => 'Authorized to inspect PhilSys IDs and landlord consent letters', 'locked' => false, 'lockHint' => ''],
    ['key' => 'schedule_meet_greet', 'title' => 'Schedule Meet & Greet Sessions', 'desc' => 'Direct calendar booking access for shelter visitation rooms', 'locked' => false, 'lockHint' => ''],
    ['key' => 'audit_export', 'title' => 'Security Audit Log & CSV Exports', 'desc' => 'View shelter security audit trail & export operational CSVs', 'locked' => false, 'lockHint' => ''],
    ['key' => 'final_contract', 'title' => 'Final Contract Sign-off', 'desc' => '', 'locked' => !$canFinalSign, 'lockHint' => $canFinalSign ? 'Active Clearance Granted' : 'Requires Tier 1 Shelter Admin Clearance', 'accent' => 'text-primary'],
    ['key' => 'medical_records', 'title' => 'Modify Pet Medical & Clinical Records', 'desc' => '', 'locked' => !$canMedical, 'lockHint' => $canMedical ? 'Active Medical Clearance' : 'Requires Caretaker / Clinical Scope', 'accent' => 'text-emerald-800'],
    ['key' => 'staff_management', 'title' => 'Staff Roster & Access Control', 'desc' => '', 'locked' => !$canStaffMgmt, 'lockHint' => $canStaffMgmt ? 'Active Governance Granted' : 'Requires Tier 1 Admin Clearance', 'accent' => 'text-primary'],
];
?>
<div class="flex flex-col gap-2 staff-mod staff-mod-perm">
<div class="flex items-center justify-between gap-2 flex-wrap">
<span class="font-label-sm text-label-sm text-secondary uppercase font-bold tracking-wider">Role Matrix &amp; Overrides</span>
<div class="flex items-center gap-1.5">
<?php if ($isInspectedSuperAdmin): ?>
<button type="button" onclick='openSuperAdminProtectedPopup("powers", <?= htmlspecialchars(json_encode([
    "name" => $inspectedStaff["name"],
    "email" => $inspectedStaff["email"],
    "idCode" => $inspectedStaff["id"],
]), ENT_QUOTES, "UTF-8") ?>)' class="inline-flex items-center gap-1 px-1.5 py-0.2 rounded bg-primary/10 text-primary border border-primary/20 font-code-num text-[10px] font-bold hover:bg-primary/20 transition-colors" title="Root Super Admin privileges cannot be restricted">
<span class="material-symbols-outlined text-[12px]">lock</span>
Locked Root Powers
</button>
<?php endif; ?>
<span id="inspectorTierBadge" class="font-code-num text-[11px] text-amber-700 bg-amber-50 px-1.5 py-0.2 rounded border border-amber-200"><?= htmlspecialchars($inspectedStaff['tier']) ?></span>
</div>
</div>
<div class="space-y-2">
<label class="block font-label-sm text-[11px] text-secondary font-semibold">Assigned Access Profile</label>
<?php if ($isInspectedSuperAdmin): ?>
<input type="hidden" name="assigned_role_profile" value="Tier 1: Super Administration (Root Access)">
<?php endif; ?>
<select id="assignedRoleProfileSelect" <?= $isInspectedSuperAdmin ? 'disabled="" title="Super Admin role cannot be downgraded"' : 'onchange="onRoleProfileChange(this.value)" name="assigned_role_profile"' ?> class="w-full h-8 px-2.5 rounded bg-surface-container-lowest border border-outline-variant/40 font-body-sm text-body-sm text-on-surface font-medium focus:outline-none focus:border-primary <?= $isInspectedSuperAdmin ? 'opacity-75 cursor-not-allowed' : '' ?>">
<option value="Tier 1: Super Administration (Root Access)" <?= ($tierSelectVal === 'Tier 1: Super Administration (Root Access)') ? 'selected=""' : '' ?>>Tier 1: Super Administration (Root Access)</option>
<option value="Tier 1: Shelter Admin (Full Access)" <?= ($tierSelectVal === 'Tier 1: Shelter Admin (Full Access)') ? 'selected=""' : '' ?>>Tier 1: Shelter Admin (Full Access)</option>
<option value="Tier 2: Adoption Screener (Vetting Access)" <?= ($tierSelectVal === 'Tier 2: Adoption Screener (Vetting Access)') ? 'selected=""' : '' ?>>Tier 2: Adoption Screener (Vetting Access)</option>
<option value="Tier 3: Shelter Caretaker (Pet & Health Log Access)" <?= ($tierSelectVal === 'Tier 3: Shelter Caretaker (Pet & Health Log Access)') ? 'selected=""' : '' ?>>Tier 3: Shelter Caretaker (Pet &amp; Health Log Access)</option>
<option value="Tier 4: Home Inspector (Field Verification Access)" <?= ($tierSelectVal === 'Tier 4: Home Inspector (Field Verification Access)') ? 'selected=""' : '' ?>>Tier 4: Home Inspector (Field Verification Access)</option>
</select>
<?php if ($isInspectedSuperAdmin): ?>
<p class="text-[11px] text-primary font-medium flex items-center gap-1">
<span class="material-symbols-outlined text-[13px]">verified_user</span>
Protected Super Admin: Powers &amp; Tier 1 root privileges are permanently locked on.
</p>
<?php endif; ?>
</div>
<!-- Granular Checkbox Permissions -->
<div class="mt-2 space-y-2" id="granularFlagsList">
<span class="block font-label-sm text-[11px] text-secondary uppercase tracking-wider font-semibold">Granular Access Flags</span>
<?php foreach ($flagUiRows as $fRow):
    $fKey = $fRow['key'];
    $isLockedByTier = !empty($fRow['locked']);
    $isChecked = $isInspectedSuperAdmin ? true : (!$isLockedByTier && in_array($fKey, $savedFlags, true));
    $disableInput = $isLockedByTier || $isInspectedSuperAdmin;
?>
<?php if ($isInspectedSuperAdmin): ?>
<input type="hidden" name="perm_flags[]" value="<?= htmlspecialchars($fKey) ?>">
<?php endif; ?>
<label id="flag-row-<?= htmlspecialchars($fKey) ?>" <?= $isInspectedSuperAdmin ? 'onclick=\'event.preventDefault(); openSuperAdminProtectedPopup("powers", ' . htmlspecialchars(json_encode([
    "name" => $inspectedStaff["name"],
    "email" => $inspectedStaff["email"],
    "idCode" => $inspectedStaff["id"],
]), ENT_QUOTES, "UTF-8") . ');\'' : '' ?> class="flex items-start gap-2.5 p-2 rounded <?= $isLockedByTier ? 'bg-surface-container/50 cursor-not-allowed opacity-75' : ($isInspectedSuperAdmin ? 'bg-primary/5 cursor-not-allowed border-primary/20' : 'hover:bg-surface-container-low cursor-pointer') ?> transition-colors border border-outline-variant/20">
<input id="flag-cb-<?= htmlspecialchars($fKey) ?>" <?= $isInspectedSuperAdmin ? '' : 'name="perm_flags[]"' ?> value="<?= htmlspecialchars($fKey) ?>" <?= $isChecked ? 'checked=""' : '' ?> <?= $disableInput ? 'disabled=""' : '' ?> class="mt-0.5 rounded text-primary focus:ring-primary accent-primary h-4 w-4 <?= $isLockedByTier ? 'opacity-40' : '' ?>" type="checkbox"/>
<div class="flex flex-col">
<div class="flex items-center gap-1.5">
<span id="flag-title-<?= htmlspecialchars($fKey) ?>" class="font-body-sm text-[12px] font-semibold <?= $isLockedByTier ? 'text-secondary' : 'text-on-surface' ?> leading-tight"><?= htmlspecialchars($fRow['title']) ?></span>
<span id="flag-lock-<?= htmlspecialchars($fKey) ?>" class="material-symbols-outlined text-[13px] <?= ($fKey === 'medical_records') ? 'text-emerald-700' : 'text-primary' ?> <?= ($isLockedByTier || $isInspectedSuperAdmin) ? '' : 'hidden' ?>">lock</span>
</div>
<?php if ($fRow['desc'] !== ''): ?>
<span class="font-label-sm text-[11px] text-secondary"><?= htmlspecialchars($fRow['desc']) ?></span>
<?php else: ?>
<span id="flag-hint-<?= htmlspecialchars($fKey) ?>" class="font-label-sm text-[10px] <?= htmlspecialchars($fRow['accent'] ?? 'text-primary') ?> font-bold uppercase tracking-wide"><?= htmlspecialchars($fRow['lockHint']) ?></span>
<?php endif; ?>
</div>
</label>
<?php endforeach; ?>
</div>
</div>
<!-- Section C: Security & Authentication Controls (Display + Interactive Shield/Password Triggers) -->
<div class="flex flex-col gap-2 staff-mod staff-mod-perm">
<div class="flex items-center justify-between">
<span class="font-label-sm text-label-sm text-secondary uppercase font-bold tracking-wider">Authentication &amp; Security Shield</span>
<div class="flex items-center gap-2">
<button class="text-primary font-label-sm text-[11px] font-semibold hover:underline" type="button" onclick="toggleSecurityShieldEdit()">Edit Shield</button>
<span class="text-outline-variant">|</span>
<button class="text-primary font-label-sm text-[11px] font-semibold hover:underline" type="button" onclick="togglePasswordResetPanel()">Reset Password</button>
</div>
</div>
<div class="p-space-sm rounded bg-surface-container-low border border-outline-variant/20 space-y-2">
<div class="flex items-center justify-between">
<div class="flex items-center gap-2">
<span class="material-symbols-outlined text-[16px] text-emerald-700"><?= htmlspecialchars($inspectedStaff['security_icon']) ?></span>
<span class="font-body-sm text-[12px] font-medium text-on-surface"><?= htmlspecialchars($inspectedStaff['security']) ?></span>
</div>
<span class="px-1.5 py-0.2 rounded bg-emerald-50 text-emerald-800 border border-emerald-200 font-code-num text-[10px] font-bold">Enforced</span>
</div>
<div class="flex items-center justify-between text-[12px] text-secondary">
<span>Session Timeout</span>
<span class="font-code-num text-on-surface font-semibold"><?= (int)($inspectedStaff['session_timeout_min'] ?? 30) ?> Min <?= $inspectedTierNum === 1 ? '(Root Policy)' : 'Inactivity' ?></span>
</div>
<div class="flex items-center justify-between text-[12px] text-secondary">
<span>IP Whitelist Boundary</span>
<span class="font-code-num text-on-surface font-semibold"><?= htmlspecialchars($inspectedStaff['ip_boundary'] ?? 'Quezon City HQ (PH-MNL-QC LAN)') ?></span>
</div>
<!-- Inline Shield Editor (submits standalone staff-security-form) -->
<div id="securityShieldEditor" class="hidden pt-2 border-t border-outline-variant/20 space-y-2">
<div class="flex flex-col gap-1">
<label class="text-[11px] font-semibold text-secondary">2FA Enforcement Method</label>
<select form="staff-security-form" name="security_method" class="h-7 px-2 rounded border border-outline-variant/40 text-xs bg-surface-container-lowest">
<?php foreach (['Hardware Key (FIDO2)', 'YubiKey Security Key', 'Authenticator App'] as $sm): ?>
<option value="<?= htmlspecialchars($sm) ?>" <?= (strcasecmp($sm, (string)$inspectedStaff['security']) === 0) ? 'selected=""' : '' ?>><?= htmlspecialchars($sm) ?></option>
<?php endforeach; ?>
</select>
</div>
<div class="grid grid-cols-2 gap-2">
<div class="flex flex-col gap-1">
<label class="text-[11px] font-semibold text-secondary">Inactivity Timeout</label>
<select form="staff-security-form" name="session_timeout_min" class="h-7 px-2 rounded border border-outline-variant/40 text-xs bg-surface-container-lowest">
<?php foreach ([15 => '15 Min', 30 => '30 Min', 60 => '60 Min'] as $tMin => $tLbl): ?>
<option value="<?= $tMin ?>" <?= ((int)($inspectedStaff['session_timeout_min'] ?? 30) === $tMin) ? 'selected=""' : '' ?>><?= $tLbl ?></option>
<?php endforeach; ?>
</select>
</div>
<div class="flex flex-col gap-1">
<label class="text-[11px] font-semibold text-secondary">Network Boundary</label>
<select form="staff-security-form" name="ip_boundary" class="h-7 px-2 rounded border border-outline-variant/40 text-xs bg-surface-container-lowest">
<?php foreach (['Quezon City HQ (PH-MNL-QC LAN)', 'All PH Shelter Hubs Verified', 'Remote Field VPN (NCR)'] as $ipB): ?>
<option value="<?= htmlspecialchars($ipB) ?>" <?= (strcasecmp($ipB, (string)($inspectedStaff['ip_boundary'] ?? '')) === 0) ? 'selected=""' : '' ?>><?= htmlspecialchars($ipB) ?></option>
<?php endforeach; ?>
</select>
</div>
</div>
<div class="flex justify-end gap-2 pt-1">
<button type="button" onclick="toggleSecurityShieldEdit()" class="h-7 px-2.5 rounded border border-outline-variant/40 text-xs text-secondary hover:text-on-surface">Cancel</button>
<button form="staff-security-form" type="submit" class="h-7 px-3 rounded bg-primary text-on-primary text-xs font-semibold hover:bg-primary-container">Apply Security Policy</button>
</div>
</div>
<!-- Inline Password Reset Panel (submits standalone staff-password-reset-form) -->
<div id="passwordResetPanel" class="hidden pt-2 border-t border-outline-variant/20 space-y-2">
<div class="text-[11px] font-bold text-on-surface uppercase tracking-wider">Issue Administrative Password Reset</div>
<div class="grid grid-cols-2 gap-2">
<input form="staff-password-reset-form" name="new_password" type="password" minlength="6" placeholder="New password (6+ chars)" class="h-7 px-2 rounded border border-outline-variant/40 text-xs bg-surface-container-lowest">
<input form="staff-password-reset-form" name="confirm_password" type="password" minlength="6" placeholder="Confirm password" class="h-7 px-2 rounded border border-outline-variant/40 text-xs bg-surface-container-lowest">
</div>
<div class="flex justify-end gap-2">
<button type="button" onclick="togglePasswordResetPanel()" class="h-7 px-2.5 rounded border border-outline-variant/40 text-xs text-secondary hover:text-on-surface">Cancel</button>
<button form="staff-password-reset-form" type="submit" class="h-7 px-3 rounded bg-amber-600 text-white text-xs font-semibold hover:bg-amber-700">Save New Password</button>
</div>
</div>
</div>
</div>
<!-- Section D: Real Per-Staff Recent Access & Action Trail -->
<div class="flex flex-col gap-2 staff-mod staff-mod-audit">
<div class="flex items-center justify-between">
<span class="font-label-sm text-label-sm text-secondary uppercase font-bold tracking-wider">Recent Staff Action Trail</span>
<a href="ADOPTION_METRICS_V1.php?tab=audit&staff=<?= urlencode($inspectedStaff['email']) ?>" class="text-[11px] font-semibold text-primary hover:underline">Full Audit Log &rarr;</a>
</div>
<div class="space-y-2 font-body-sm text-[12px]">
<?php if (!empty($inspectedAuditLogs)): ?>
<?php foreach ($inspectedAuditLogs as $aLog):
    $actType = (string)($aLog['action_type'] ?? 'event');
    $actIcon = match ($actType) {
        'login' => 'verified_user',
        'access_denied' => 'gpp_bad',
        'password_reset' => 'password',
        'security_updated' => 'shield',
        'status_changed' => 'manage_accounts',
        default => 'fact_check',
    };
    $actColor = ($actType === 'access_denied') ? 'text-error' : (($actType === 'login') ? 'text-emerald-700' : 'text-primary');
?>
<div class="flex items-start gap-2 p-1.5 rounded hover:bg-surface-container-low transition-colors">
<span class="material-symbols-outlined text-[16px] <?= $actColor ?> shrink-0 mt-0.5"><?= $actIcon ?></span>
<div class="flex flex-col flex-1">
<span class="text-on-surface font-medium"><?= htmlspecialchars((string)($aLog['summary'] ?? 'Recorded staff event')) ?></span>
<div class="flex items-center justify-between text-[11px] text-secondary">
<span class="font-code-num"><?= htmlspecialchars((string)($aLog['target_ref'] ?: $actType)) ?></span>
<span class="font-code-num"><?= htmlspecialchars(!empty($aLog['created_at']) ? date('M d, g:i A', strtotime((string)$aLog['created_at'])) . ' PHT' : 'Recent') ?></span>
</div>
</div>
</div>
<?php endforeach; ?>
<?php endif; ?>
<?php if (!empty($inspectedAssignedApps)): ?>
<?php foreach ($inspectedAssignedApps as $rApp): ?>
<div class="flex items-start gap-2 p-1.5 rounded hover:bg-surface-container-low transition-colors">
<span class="material-symbols-outlined text-[16px] text-primary shrink-0 mt-0.5">assignment_ind</span>
<div class="flex flex-col flex-1">
<span class="text-on-surface font-medium">Assigned Reviewer: <?= htmlspecialchars((string)($rApp['applicant_name'] ?? 'Adopter')) ?> &rarr; <?= htmlspecialchars((string)($rApp['pet_name'] ?? 'Pet')) ?></span>
<div class="flex items-center justify-between text-[11px] text-secondary">
<span class="font-code-num"><?= htmlspecialchars((string)($rApp['reference_id'] ?? '#APP')) ?></span>
<span class="font-code-num"><?= htmlspecialchars(!empty($rApp['updated_at']) ? date('M d, g:i A', strtotime((string)$rApp['updated_at'])) . ' PHT' : 'Recent') ?></span>
</div>
</div>
</div>
<?php endforeach; ?>
<?php elseif (empty($inspectedAuditLogs)): ?>
<div class="flex items-start gap-2 p-1.5 rounded bg-surface-container-low/60">
<span class="material-symbols-outlined text-[16px] text-secondary shrink-0 mt-0.5">history</span>
<div class="flex flex-col flex-1">
<span class="text-secondary font-medium">No individual security events or assigned applications logged yet for <?= htmlspecialchars($inspectedStaff['name']) ?>.</span>
<span class="font-code-num text-[10px] text-secondary">Verified RBAC profile ready • Updates &amp; logins will appear here automatically.</span>
</div>
</div>
<?php endif; ?>
</div>
</div>
<!-- Section E: Staff Action Bar -->
<div class="pt-2 border-t border-outline-variant/20 flex items-center justify-between gap-2 flex-wrap">
<div class="flex items-center gap-1.5">
<?php
$inspIsSusp = ($inspectedStaff['status'] ?? 'active') === 'suspended';
$inspStaffPayload = [
    'dbId' => (int)($inspectedStaff['db_id'] ?? 0),
    'key' => (string)$inspectedStaff['key'],
    'name' => (string)$inspectedStaff['name'],
    'email' => (string)$inspectedStaff['email'],
    'idCode' => (string)$inspectedStaff['id'],
    'rawStatus' => $inspIsSusp ? 'suspended' : 'active',
    'isSelf' => $isInspectedCurrent ? '1' : '0',
    'isSuperAdmin' => $isInspectedSuperAdmin ? '1' : '0',
];
?>
<?php if ($isInspectedSuperAdmin): ?>
<button onclick='openSuperAdminProtectedPopup("suspend", <?= htmlspecialchars(json_encode($inspStaffPayload), ENT_QUOTES, "UTF-8") ?>)' class="h-8 px-3 rounded bg-[#FFF5F4] border border-[#FADCD8] text-[#E05A4F] font-label-md text-xs font-semibold hover:bg-[#FFE1DD] transition-colors flex items-center gap-1" type="button" title="Super Admin cannot be suspended">
<span class="material-symbols-outlined text-[15px]">shield_lock</span>
Suspend (Protected)
</button>
<button onclick='openSuperAdminProtectedPopup("delete", <?= htmlspecialchars(json_encode($inspStaffPayload), ENT_QUOTES, "UTF-8") ?>)' class="h-8 px-2.5 rounded bg-white border border-[#E5E5E5] text-[#736360] hover:bg-[#FFF5F4] hover:text-[#E05A4F] font-label-md text-xs font-semibold transition-colors flex items-center gap-1" type="button" title="Super Admin cannot be deleted">
<span class="material-symbols-outlined text-[15px]">lock</span>
Delete
</button>
<?php else: ?>
<button onclick='openStaffConfirmModal("toggle_status", <?= htmlspecialchars(json_encode($inspStaffPayload), ENT_QUOTES, "UTF-8") ?>)' class="h-8 px-3 rounded bg-surface-container-lowest border <?= $inspIsSusp ? 'border-emerald-300 text-emerald-700 hover:bg-emerald-50' : 'border-error/40 text-error hover:bg-error-container hover:text-on-error-container' ?> font-label-md text-label-md transition-colors flex items-center gap-1" type="button">
<span class="material-symbols-outlined text-[16px]"><?= $inspIsSusp ? 'check_circle' : 'block' ?></span>
<?= $inspIsSusp ? 'Reactivate' : 'Suspend Account' ?>
</button>
<?php if ($inspIsSusp && !$isInspectedCurrent): ?>
<button onclick='openStaffConfirmModal("delete_staff", <?= htmlspecialchars(json_encode($inspStaffPayload), ENT_QUOTES, "UTF-8") ?>)' class="h-8 px-2.5 rounded bg-error-container text-error border border-error/40 font-label-md text-xs font-semibold hover:bg-error hover:text-on-error transition-colors flex items-center gap-1" type="button" title="Delete Suspended Account">
<span class="material-symbols-outlined text-[15px]">delete</span>
Delete
</button>
<?php endif; ?>
<?php endif; ?>
</div>
<button class="h-8 px-4 rounded bg-primary text-on-primary font-label-md text-label-md font-semibold hover:bg-primary-container transition-colors flex items-center gap-1 shadow-sm" type="submit">
<span class="material-symbols-outlined text-[16px]">save</span>
<?= $isInspectedSuperAdmin ? 'Save Contact Info' : 'Save &amp; Update Permissions' ?>
</button>
</div>
</div>
</form>
<form method="POST" action="STAFF_ACCESS_AND_ROLE_PERMISSION.php" id="staff-status-toggle-form" class="hidden">
<input type="hidden" name="action" value="toggle_status">
<input type="hidden" name="staff_db_id" value="<?= (int)($inspectedStaff['db_id'] ?? 0) ?>">
<input type="hidden" name="staff_email" value="<?= htmlspecialchars($inspectedStaff['email']) ?>">
<input type="hidden" name="inspect_key" value="<?= htmlspecialchars($inspectedStaff['key']) ?>">
<input type="hidden" name="new_status" value="<?= ($inspectedStaff['status'] ?? 'active') === 'suspended' ? 'active' : 'suspended' ?>">
</form>
<form method="POST" action="STAFF_ACCESS_AND_ROLE_PERMISSION.php" id="staff-security-form" class="hidden">
<input type="hidden" name="action" value="update_security">
<input type="hidden" name="staff_db_id" value="<?= (int)($inspectedStaff['db_id'] ?? 0) ?>">
<input type="hidden" name="staff_email" value="<?= htmlspecialchars($inspectedStaff['email']) ?>">
<input type="hidden" name="inspect_key" value="<?= htmlspecialchars($inspectedStaff['key']) ?>">
</form>
<form method="POST" action="STAFF_ACCESS_AND_ROLE_PERMISSION.php" id="staff-password-reset-form" class="hidden">
<input type="hidden" name="action" value="reset_password">
<input type="hidden" name="staff_db_id" value="<?= (int)($inspectedStaff['db_id'] ?? 0) ?>">
<input type="hidden" name="staff_email" value="<?= htmlspecialchars($inspectedStaff['email']) ?>">
<input type="hidden" name="inspect_key" value="<?= htmlspecialchars($inspectedStaff['key']) ?>">
</form>
<form method="POST" action="STAFF_ACCESS_AND_ROLE_PERMISSION.php" id="staff-delete-form" class="hidden">
<input type="hidden" name="action" value="delete_staff">
<input type="hidden" name="staff_db_id" value="<?= (int)($inspectedStaff['db_id'] ?? 0) ?>">
<input type="hidden" name="staff_email" value="<?= htmlspecialchars($inspectedStaff['email']) ?>">
<input type="hidden" name="inspect_key" value="<?= htmlspecialchars($inspectedStaff['key']) ?>">
</form>
</div>
</div>
</div>
</div>
</div></main></div>

<!-- Floating 3-Dots Row Action Choices Popup Menu (Adoptly Warm Theme) -->
<div id="staffRowActionMenu" role="menu" aria-hidden="true" class="hidden fixed z-[60] w-64 rounded-xl bg-white border border-[#E5E5E5] shadow-[0_18px_40px_-8px_rgba(31,31,31,0.18),0_4px_12px_rgba(224,90,79,0.12)] overflow-hidden transition-opacity duration-150">
  <div class="px-3.5 py-2.5 bg-[#FFF5F4] border-b border-[#FADCD8] flex items-center gap-2.5">
    <div id="menuStaffAvatar" class="w-8 h-8 rounded-full bg-[#E05A4F] text-white font-bold text-xs flex items-center justify-center shrink-0">ST</div>
    <div class="min-w-0 flex-1">
      <div id="menuStaffName" class="text-xs font-bold text-[#1F1F1F] truncate">Staff Name</div>
      <div id="menuStaffMeta" class="font-code-num text-[10px] text-[#736360] truncate">#STF-0001 • Role</div>
    </div>
  </div>
  <div class="p-1.5 space-y-0.5 text-xs">
    <button type="button" onclick="handleMenuAction('inspect')" class="w-full px-2.5 py-2 rounded-lg flex items-center gap-2.5 text-left text-[#1F1F1F] hover:bg-[#FFF5F4] hover:text-[#E05A4F] font-medium transition-colors">
      <span class="material-symbols-outlined text-[17px] text-[#E05A4F]">tune</span>
      <span>Inspect &amp; Edit Permissions</span>
    </button>
    <button type="button" onclick="handleMenuAction('security')" class="w-full px-2.5 py-2 rounded-lg flex items-center gap-2.5 text-left text-[#1F1F1F] hover:bg-[#FFF5F4] hover:text-[#E05A4F] font-medium transition-colors">
      <span class="material-symbols-outlined text-[17px] text-[#E05A4F]">shield_lock</span>
      <span>2FA &amp; Security Shield</span>
    </button>
    <button type="button" onclick="handleMenuAction('password')" class="w-full px-2.5 py-2 rounded-lg flex items-center gap-2.5 text-left text-[#1F1F1F] hover:bg-[#FFF5F4] hover:text-[#E05A4F] font-medium transition-colors">
      <span class="material-symbols-outlined text-[17px] text-[#E05A4F]">key</span>
      <span>Reset Password</span>
    </button>
    <button type="button" onclick="handleMenuAction('audit')" class="w-full px-2.5 py-2 rounded-lg flex items-center gap-2.5 text-left text-[#1F1F1F] hover:bg-[#F5F5F5] font-medium transition-colors">
      <span class="material-symbols-outlined text-[17px] text-[#555555]">history</span>
      <span>View Activity Audit Log</span>
    </button>
    <button type="button" onclick="handleMenuAction('queue')" class="w-full px-2.5 py-2 rounded-lg flex items-center gap-2.5 text-left text-[#1F1F1F] hover:bg-[#F5F5F5] font-medium transition-colors">
      <span class="material-symbols-outlined text-[17px] text-[#555555]">assignment_ind</span>
      <span>Assigned Review Queue</span>
    </button>
    <div class="my-1 border-t border-[#EEEEEE]"></div>
    <button id="menuToggleStatusBtn" type="button" onclick="handleMenuAction('toggle_status')" class="w-full px-2.5 py-2 rounded-lg flex items-center gap-2.5 text-left font-semibold transition-colors">
      <span id="menuToggleStatusIcon" class="material-symbols-outlined text-[17px]">block</span>
      <span id="menuToggleStatusLabel">Suspend Account</span>
    </button>
    <button id="menuDeleteBtn" type="button" onclick="handleMenuAction('delete_staff')" class="hidden w-full px-2.5 py-2 rounded-lg flex items-center gap-2.5 text-left text-[#E53935] hover:bg-[#FFEBEE] font-semibold transition-colors">
      <span class="material-symbols-outlined text-[17px]">delete</span>
      <span>Delete Suspended Account</span>
    </button>
  </div>
</div>

<!-- Themed Confirm Action Popup Modal (Suspend / Reactivate / Delete) -->
<div id="staffConfirmModal" class="hidden fixed inset-0 z-[70] flex items-center justify-center p-4 bg-[#1F1F1F]/50 backdrop-blur-[2px]">
  <div class="w-full max-w-md rounded-2xl bg-white border border-[#E5E5E5] shadow-2xl overflow-hidden">
    <div class="px-5 py-4 bg-[#FFF5F4] border-b border-[#FADCD8] flex items-center justify-between">
      <div class="flex items-center gap-2.5">
        <div id="confirmModalIconBox" class="w-9 h-9 rounded-xl bg-[#E05A4F] text-white flex items-center justify-center shrink-0">
          <span id="confirmModalIcon" class="material-symbols-outlined text-[20px]">admin_panel_settings</span>
        </div>
        <div>
          <h3 id="confirmModalTitle" class="text-sm font-bold text-[#1F1F1F]">Confirm Staff Action</h3>
          <p id="confirmModalSubtitle" class="font-code-num text-[11px] text-[#736360]">Staff Account Governance</p>
        </div>
      </div>
      <button type="button" onclick="closeAllStaffPopups()" class="w-8 h-8 rounded-lg hover:bg-white/80 text-[#736360] hover:text-[#1F1F1F] flex items-center justify-center transition-colors">
        <span class="material-symbols-outlined text-[18px]">close</span>
      </button>
    </div>
    <form method="POST" action="STAFF_ACCESS_AND_ROLE_PERMISSION.php" id="modalConfirmForm" class="p-5 space-y-4">
      <input type="hidden" name="action" id="modalConfirmAction" value="toggle_status">
      <input type="hidden" name="staff_db_id" id="modalConfirmDbId" value="">
      <input type="hidden" name="staff_email" id="modalConfirmEmail" value="">
      <input type="hidden" name="inspect_key" id="modalConfirmKey" value="">
      <input type="hidden" name="new_status" id="modalConfirmNewStatus" value="">
      <p id="confirmModalBody" class="text-xs text-[#555555] leading-relaxed"></p>
      <div id="confirmModalNoteBox" class="p-3 rounded-xl bg-[#FAF7F5] border border-[#EFE8E3] text-[11px] text-[#736360] flex items-start gap-2">
        <span class="material-symbols-outlined text-[16px] text-[#E05A4F] shrink-0">info</span>
        <span id="confirmModalNote">This governance event is recorded in the Security &amp; RBAC Audit Trail.</span>
      </div>
      <div class="flex items-center justify-end gap-2.5 pt-2 border-t border-[#F0F0F0]">
        <button type="button" onclick="closeAllStaffPopups()" class="h-9 px-4 rounded-xl bg-white border border-[#E5E5E5] text-[#555555] hover:bg-[#F5F5F5] text-xs font-semibold transition-colors">Cancel</button>
        <button id="confirmModalSubmitBtn" type="submit" class="h-9 px-4 rounded-xl bg-[#E05A4F] hover:bg-[#c94a40] text-white text-xs font-semibold transition-colors shadow-sm flex items-center gap-1.5">
          <span class="material-symbols-outlined text-[16px]">check</span>
          <span id="confirmModalSubmitText">Confirm</span>
        </button>
      </div>
    </form>
  </div>
</div>

<!-- Themed Security Shield / 2FA Modal -->
<div id="staffSecurityModal" class="hidden fixed inset-0 z-[70] flex items-center justify-center p-4 bg-[#1F1F1F]/50 backdrop-blur-[2px]">
  <div class="w-full max-w-md rounded-2xl bg-white border border-[#E5E5E5] shadow-2xl overflow-hidden">
    <div class="px-5 py-4 bg-[#FFF5F4] border-b border-[#FADCD8] flex items-center justify-between">
      <div class="flex items-center gap-2.5">
        <div class="w-9 h-9 rounded-xl bg-[#E05A4F] text-white flex items-center justify-center shrink-0">
          <span class="material-symbols-outlined text-[20px]">shield_lock</span>
        </div>
        <div>
          <h3 class="text-sm font-bold text-[#1F1F1F]">Authentication &amp; Security Shield</h3>
          <p id="secModalStaffLabel" class="font-code-num text-[11px] text-[#736360]">Staff Member</p>
        </div>
      </div>
      <button type="button" onclick="closeAllStaffPopups()" class="w-8 h-8 rounded-lg hover:bg-white/80 text-[#736360] hover:text-[#1F1F1F] flex items-center justify-center">
        <span class="material-symbols-outlined text-[18px]">close</span>
      </button>
    </div>
    <form method="POST" action="STAFF_ACCESS_AND_ROLE_PERMISSION.php" class="p-5 space-y-3.5">
      <input type="hidden" name="action" value="update_security">
      <input type="hidden" name="staff_db_id" id="secModalDbId" value="">
      <input type="hidden" name="staff_email" id="secModalEmail" value="">
      <input type="hidden" name="inspect_key" id="secModalKey" value="">
      <div class="space-y-1">
        <label class="block text-[11px] font-bold uppercase tracking-wider text-[#555555]">2FA Enforcement Method</label>
        <select name="security_method" id="secModalMethod" class="w-full h-9 px-3 rounded-lg border border-[#E5E5E5] text-xs bg-white focus:border-[#E05A4F] outline-none">
          <option value="Hardware Key (FIDO2)">Hardware Key (FIDO2)</option>
          <option value="YubiKey Security Key">YubiKey Security Key</option>
          <option value="Authenticator App">Authenticator App</option>
        </select>
      </div>
      <div class="grid grid-cols-2 gap-3">
        <div class="space-y-1">
          <label class="block text-[11px] font-bold uppercase tracking-wider text-[#555555]">Session Timeout</label>
          <select name="session_timeout_min" id="secModalTimeout" class="w-full h-9 px-3 rounded-lg border border-[#E5E5E5] text-xs bg-white focus:border-[#E05A4F] outline-none">
            <option value="15">15 Min</option>
            <option value="30">30 Min</option>
            <option value="60">60 Min</option>
          </select>
        </div>
        <div class="space-y-1">
          <label class="block text-[11px] font-bold uppercase tracking-wider text-[#555555]">Network Boundary</label>
          <select name="ip_boundary" id="secModalIp" class="w-full h-9 px-3 rounded-lg border border-[#E5E5E5] text-xs bg-white focus:border-[#E05A4F] outline-none">
            <option value="Quezon City HQ (PH-MNL-QC LAN)">Quezon City HQ (PH-MNL-QC LAN)</option>
            <option value="All PH Shelter Hubs Verified">All PH Shelter Hubs Verified</option>
            <option value="Remote Field VPN (NCR)">Remote Field VPN (NCR)</option>
          </select>
        </div>
      </div>
      <div class="flex items-center justify-end gap-2.5 pt-2 border-t border-[#F0F0F0]">
        <button type="button" onclick="closeAllStaffPopups()" class="h-9 px-4 rounded-xl bg-white border border-[#E5E5E5] text-[#555555] hover:bg-[#F5F5F5] text-xs font-semibold">Cancel</button>
        <button type="submit" class="h-9 px-4 rounded-xl bg-[#E05A4F] hover:bg-[#c94a40] text-white text-xs font-semibold shadow-sm">Save Security Policy</button>
      </div>
    </form>
  </div>
</div>

<!-- Themed Password Reset Modal -->
<div id="staffPasswordModal" class="hidden fixed inset-0 z-[70] flex items-center justify-center p-4 bg-[#1F1F1F]/50 backdrop-blur-[2px]">
  <div class="w-full max-w-md rounded-2xl bg-white border border-[#E5E5E5] shadow-2xl overflow-hidden">
    <div class="px-5 py-4 bg-[#FFF5F4] border-b border-[#FADCD8] flex items-center justify-between">
      <div class="flex items-center gap-2.5">
        <div class="w-9 h-9 rounded-xl bg-[#E05A4F] text-white flex items-center justify-center shrink-0">
          <span class="material-symbols-outlined text-[20px]">key</span>
        </div>
        <div>
          <h3 class="text-sm font-bold text-[#1F1F1F]">Reset Staff Password</h3>
          <p id="pwModalStaffLabel" class="font-code-num text-[11px] text-[#736360]">Staff Member</p>
        </div>
      </div>
      <button type="button" onclick="closeAllStaffPopups()" class="w-8 h-8 rounded-lg hover:bg-white/80 text-[#736360] hover:text-[#1F1F1F] flex items-center justify-center">
        <span class="material-symbols-outlined text-[18px]">close</span>
      </button>
    </div>
    <form method="POST" action="STAFF_ACCESS_AND_ROLE_PERMISSION.php" onsubmit="return validateModalPasswordForm()" class="p-5 space-y-3.5">
      <input type="hidden" name="action" value="reset_password">
      <input type="hidden" name="staff_db_id" id="pwModalDbId" value="">
      <input type="hidden" name="staff_email" id="pwModalEmail" value="">
      <input type="hidden" name="inspect_key" id="pwModalKey" value="">
      <div class="space-y-1">
        <label class="block text-[11px] font-bold uppercase tracking-wider text-[#555555]">New Password (Min 6 Characters)</label>
        <input id="pwModalNewInput" name="new_password" type="password" minlength="6" required placeholder="Enter temporary or custom password" class="w-full h-9 px-3 rounded-lg border border-[#E5E5E5] text-xs focus:border-[#E05A4F] outline-none">
      </div>
      <div class="space-y-1">
        <label class="block text-[11px] font-bold uppercase tracking-wider text-[#555555]">Confirm New Password</label>
        <input id="pwModalConfirmInput" name="confirm_password" type="password" minlength="6" required placeholder="Re-enter password to confirm" class="w-full h-9 px-3 rounded-lg border border-[#E5E5E5] text-xs focus:border-[#E05A4F] outline-none">
      </div>
      <p id="pwModalErr" class="hidden text-[11px] font-semibold text-[#E53935] bg-[#FFEBEE] px-2.5 py-1.5 rounded-lg border border-[#E53935]/30"></p>
      <div class="flex items-center justify-end gap-2.5 pt-2 border-t border-[#F0F0F0]">
        <button type="button" onclick="closeAllStaffPopups()" class="h-9 px-4 rounded-xl bg-white border border-[#E5E5E5] text-[#555555] hover:bg-[#F5F5F5] text-xs font-semibold">Cancel</button>
        <button type="submit" class="h-9 px-4 rounded-xl bg-[#E05A4F] hover:bg-[#c94a40] text-white text-xs font-semibold shadow-sm">Save New Password</button>
      </div>
    </form>
  </div>
</div>

<!-- Themed Protected Super Admin Warning Popup -->
<div id="staffSuperAdminProtectedModal" class="hidden fixed inset-0 z-[75] flex items-center justify-center p-4 bg-[#1F1F1F]/50 backdrop-blur-[2px]">
  <div class="w-full max-w-md rounded-2xl bg-white border border-[#E5E5E5] shadow-2xl overflow-hidden">
    <div class="px-5 py-4 bg-[#FFF5F4] border-b border-[#FADCD8] flex items-center justify-between">
      <div class="flex items-center gap-2.5">
        <div class="w-9 h-9 rounded-xl bg-[#E05A4F] text-white flex items-center justify-center shrink-0">
          <span class="material-symbols-outlined text-[20px]">verified_user</span>
        </div>
        <div>
          <h3 id="saProtectTitle" class="text-sm font-bold text-[#1F1F1F]">Protected Super Admin Account</h3>
          <p id="saProtectSubtitle" class="font-code-num text-[11px] text-[#E05A4F] font-semibold">Root Security Governance</p>
        </div>
      </div>
      <button type="button" onclick="closeAllStaffPopups()" class="w-8 h-8 rounded-lg hover:bg-white/80 text-[#736360] hover:text-[#1F1F1F] flex items-center justify-center transition-colors">
        <span class="material-symbols-outlined text-[18px]">close</span>
      </button>
    </div>
    <div class="p-5 space-y-4">
      <div class="p-3.5 rounded-xl bg-[#FFF5F4] border border-[#FADCD8] flex items-start gap-2.5">
        <span class="material-symbols-outlined text-[20px] text-[#E05A4F] shrink-0 mt-0.5">shield_lock</span>
        <p id="saProtectMessage" class="text-xs text-[#1F1F1F] font-medium leading-relaxed">
          This specific admin cannot be deleted as it is the Super Admin.
        </p>
      </div>
      <p class="text-[11px] text-[#736360] leading-relaxed">
        To preserve uninterrupted emergency governance of Adoptly Philippines shelter operations, the Super Admin account cannot be suspended, downgraded, restricted of its powers, or deleted.
      </p>
      <div class="flex items-center justify-end pt-2 border-t border-[#F0F0F0]">
        <button type="button" onclick="closeAllStaffPopups()" class="h-9 px-5 rounded-xl bg-[#E05A4F] hover:bg-[#c94a40] text-white text-xs font-semibold shadow-sm transition-colors">I Understand</button>
      </div>
    </div>
  </div>
</div>

<script>
var currentMenuStaff = null;

function readStaffPayloadFromButton(btnEl) {
  var tr = btnEl ? btnEl.closest('tr') : null;
  if (!tr) return null;
  return {
    dbId: Number(tr.getAttribute('data-db-id') || 0),
    key: tr.getAttribute('data-key') || '',
    name: tr.getAttribute('data-name') || 'Staff Member',
    email: tr.getAttribute('data-email') || '',
    idCode: tr.getAttribute('data-id-code') || '',
    initials: tr.getAttribute('data-initials') || 'ST',
    role: tr.getAttribute('data-role') || '',
    rawStatus: tr.getAttribute('data-raw-status') || 'active',
    security: tr.getAttribute('data-security') || 'Authenticator App',
    timeout: Number(tr.getAttribute('data-timeout') || 30),
    ip: tr.getAttribute('data-ip') || 'Quezon City HQ (PH-MNL-QC LAN)',
    isSelf: tr.getAttribute('data-is-self') === '1',
    isSuperAdmin: tr.getAttribute('data-is-super-admin') === '1'
  };
}

function openRowActionMenu(evt, btnEl) {
  var payload = readStaffPayloadFromButton(btnEl);
  if (!payload) return;

  var menu = document.getElementById('staffRowActionMenu');
  if (!menu) return;

  if (currentMenuStaff && currentMenuStaff.dbId === payload.dbId && !menu.classList.contains('hidden')) {
    closeRowActionMenu();
    return;
  }
  currentMenuStaff = payload;

  document.getElementById('menuStaffAvatar').textContent = payload.initials;
  document.getElementById('menuStaffName').textContent = payload.name;
  document.getElementById('menuStaffMeta').textContent = payload.idCode + ' • ' + payload.role;

  var toggleBtn = document.getElementById('menuToggleStatusBtn');
  var toggleIcon = document.getElementById('menuToggleStatusIcon');
  var toggleLbl = document.getElementById('menuToggleStatusLabel');
  var delBtn = document.getElementById('menuDeleteBtn');
  var isSusp = payload.rawStatus === 'suspended';

  if (toggleBtn && toggleIcon && toggleLbl) {
    toggleBtn.disabled = false;
    if (payload.isSuperAdmin) {
      toggleBtn.className = 'w-full px-2.5 py-2 rounded-lg flex items-center gap-2.5 text-left text-[#E05A4F] hover:bg-[#FFF5F4] font-semibold transition-colors';
      toggleIcon.textContent = 'shield_lock';
      toggleLbl.textContent = 'Suspend Account (Protected)';
    } else if (payload.isSelf) {
      toggleBtn.disabled = true;
      toggleBtn.className = 'w-full px-2.5 py-2 rounded-lg flex items-center gap-2.5 text-left text-slate-400 cursor-not-allowed opacity-60 font-medium';
      toggleIcon.textContent = 'shield';
      toggleLbl.textContent = 'Current Active Session';
    } else if (isSusp) {
      toggleBtn.className = 'w-full px-2.5 py-2 rounded-lg flex items-center gap-2.5 text-left text-[#4CAF50] hover:bg-[#E8F5E9] font-semibold transition-colors';
      toggleIcon.textContent = 'check_circle';
      toggleLbl.textContent = 'Reactivate Account';
    } else {
      toggleBtn.className = 'w-full px-2.5 py-2 rounded-lg flex items-center gap-2.5 text-left text-[#E53935] hover:bg-[#FFEBEE] font-semibold transition-colors';
      toggleIcon.textContent = 'block';
      toggleLbl.textContent = 'Suspend Account';
    }
  }
  if (delBtn) {
    if (payload.isSuperAdmin) {
      delBtn.classList.remove('hidden');
      delBtn.className = 'w-full px-2.5 py-2 rounded-lg flex items-center gap-2.5 text-left text-[#736360] hover:bg-[#FFF5F4] hover:text-[#E05A4F] font-semibold transition-colors';
      delBtn.querySelector('span:last-child').textContent = 'Delete Super Admin (Protected)';
    } else {
      delBtn.className = 'w-full px-2.5 py-2 rounded-lg flex items-center gap-2.5 text-left text-[#E53935] hover:bg-[#FFEBEE] font-semibold transition-colors';
      delBtn.querySelector('span:last-child').textContent = 'Delete Suspended Account';
      delBtn.classList.toggle('hidden', !isSusp || payload.isSelf);
    }
  }

  menu.classList.remove('hidden');
  menu.setAttribute('aria-hidden', 'false');

  // Position cleanly inside viewport near clicked 3-dots trigger
  var rect = btnEl.getBoundingClientRect();
  var menuWidth = menu.offsetWidth || 256;
  var menuHeight = menu.offsetHeight || 290;
  var left = Math.max(12, Math.min(window.innerWidth - menuWidth - 12, rect.right - menuWidth));
  var top = rect.bottom + 6;
  if (top + menuHeight > window.innerHeight - 12) {
    top = Math.max(12, rect.top - menuHeight - 6);
  }
  menu.style.left = left + 'px';
  menu.style.top = top + 'px';
}

function closeRowActionMenu() {
  var menu = document.getElementById('staffRowActionMenu');
  if (menu) {
    menu.classList.add('hidden');
    menu.setAttribute('aria-hidden', 'true');
  }
}

function closeAllStaffPopups() {
  closeRowActionMenu();
  ['staffConfirmModal', 'staffSecurityModal', 'staffPasswordModal', 'staffSuperAdminProtectedModal'].forEach(function(id) {
    var el = document.getElementById(id);
    if (el) el.classList.add('hidden');
  });
}

function openSuperAdminProtectedPopup(reason, staff) {
  closeAllStaffPopups();
  var modal = document.getElementById('staffSuperAdminProtectedModal');
  if (!modal) return;
  var name = (staff && staff.name) ? staff.name : 'Sean Matienzo';
  var idCode = (staff && staff.idCode) ? staff.idCode : '#STF-0001';
  var titleEl = document.getElementById('saProtectTitle');
  var subEl = document.getElementById('saProtectSubtitle');
  var msgEl = document.getElementById('saProtectMessage');

  if (subEl) subEl.textContent = name + ' (' + idCode + ') • Super Admin';
  if (reason === 'delete') {
    if (titleEl) titleEl.textContent = 'Cannot Delete Super Admin';
    if (msgEl) msgEl.textContent = 'This specific admin (' + name + ') cannot be deleted as it is the Super Admin.';
  } else if (reason === 'powers') {
    if (titleEl) titleEl.textContent = 'Super Admin Powers Locked';
    if (msgEl) msgEl.textContent = 'This specific admin (' + name + ') cannot have its powers restricted or its role downgraded because it is the Super Admin.';
  } else {
    if (titleEl) titleEl.textContent = 'Cannot Suspend Super Admin';
    if (msgEl) msgEl.textContent = 'This specific admin (' + name + ') cannot be suspended or restricted of its powers as it is the Super Admin.';
  }
  modal.classList.remove('hidden');
}

function handleMenuAction(action) {
  if (!currentMenuStaff) return;
  var staff = currentMenuStaff;
  closeRowActionMenu();

  if (action === 'inspect') {
    window.location.href = 'STAFF_ACCESS_AND_ROLE_PERMISSION.php?inspect=' + encodeURIComponent(staff.key);
  } else if (action === 'audit') {
    window.location.href = 'ADOPTION_METRICS_V1.php?tab=audit&staff=' + encodeURIComponent(staff.email);
  } else if (action === 'queue') {
    window.location.href = 'ADOPTION_REVIEW_V1.php?reviewer=' + encodeURIComponent(staff.name);
  } else if (action === 'security') {
    openRowSecurityModal(staff);
  } else if (action === 'password') {
    openRowPasswordModal(staff);
  } else if (action === 'toggle_status') {
    if (staff.isSuperAdmin) {
      openSuperAdminProtectedPopup('suspend', staff);
    } else if (!staff.isSelf) {
      openStaffConfirmModal('toggle_status', staff);
    }
  } else if (action === 'delete_staff') {
    if (staff.isSuperAdmin) {
      openSuperAdminProtectedPopup('delete', staff);
    } else if (!staff.isSelf) {
      openStaffConfirmModal('delete_staff', staff);
    }
  }
}

function openStaffConfirmModal(mode, staff) {
  if (!staff) return;
  if (staff.isSuperAdmin) {
    openSuperAdminProtectedPopup(mode === 'delete_staff' ? 'delete' : 'suspend', staff);
    return;
  }
  closeAllStaffPopups();
  var modal = document.getElementById('staffConfirmModal');
  if (!modal) return;

  var isSusp = staff.rawStatus === 'suspended';
  var isDelete = (mode === 'delete_staff');
  var nextStatus = isSusp ? 'active' : 'suspended';

  document.getElementById('modalConfirmDbId').value = staff.dbId;
  document.getElementById('modalConfirmEmail').value = staff.email;
  document.getElementById('modalConfirmKey').value = staff.key;
  document.getElementById('modalConfirmAction').value = isDelete ? 'delete_staff' : 'toggle_status';
  document.getElementById('modalConfirmNewStatus').value = nextStatus;
  document.getElementById('confirmModalSubtitle').textContent = staff.name + ' (' + staff.idCode + ')';

  var iconBox = document.getElementById('confirmModalIconBox');
  var iconEl = document.getElementById('confirmModalIcon');
  var titleEl = document.getElementById('confirmModalTitle');
  var bodyEl = document.getElementById('confirmModalBody');
  var btn = document.getElementById('confirmModalSubmitBtn');
  var btnTxt = document.getElementById('confirmModalSubmitText');

  if (isDelete) {
    iconBox.className = 'w-9 h-9 rounded-xl bg-[#E53935] text-white flex items-center justify-center shrink-0';
    iconEl.textContent = 'delete_forever';
    titleEl.textContent = 'Delete Suspended Account';
    bodyEl.textContent = 'Are you sure you want to permanently remove ' + staff.name + ' (' + staff.email + ') from the Adoptly Philippines staff directory? Historical audit logs remain preserved.';
    btn.className = 'h-9 px-4 rounded-xl bg-[#E53935] hover:bg-[#c62828] text-white text-xs font-semibold transition-colors shadow-sm flex items-center gap-1.5';
    btnTxt.textContent = 'Permanently Delete';
  } else if (nextStatus === 'suspended') {
    iconBox.className = 'w-9 h-9 rounded-xl bg-[#E05A4F] text-white flex items-center justify-center shrink-0';
    iconEl.textContent = 'block';
    titleEl.textContent = 'Suspend Staff Account';
    bodyEl.textContent = 'Suspend access for ' + staff.name + '? Any active admin session will terminate immediately and login will be disabled until reactivated.';
    btn.className = 'h-9 px-4 rounded-xl bg-[#E05A4F] hover:bg-[#c94a40] text-white text-xs font-semibold transition-colors shadow-sm flex items-center gap-1.5';
    btnTxt.textContent = 'Confirm Suspension';
  } else {
    iconBox.className = 'w-9 h-9 rounded-xl bg-[#4CAF50] text-white flex items-center justify-center shrink-0';
    iconEl.textContent = 'check_circle';
    titleEl.textContent = 'Reactivate Staff Account';
    bodyEl.textContent = 'Restore verified admin access for ' + staff.name + ' with their assigned role tier and granular permissions?';
    btn.className = 'h-9 px-4 rounded-xl bg-[#4CAF50] hover:bg-[#3d9140] text-white text-xs font-semibold transition-colors shadow-sm flex items-center gap-1.5';
    btnTxt.textContent = 'Reactivate Account';
  }

  modal.classList.remove('hidden');
}

function setSelectValueSafe(selEl, val, fallbackVal) {
  if (!selEl) return;
  var target = (val !== undefined && val !== null && String(val).trim() !== '') ? String(val).trim() : String(fallbackVal || '');
  var found = false;
  for (var i = 0; i < selEl.options.length; i++) {
    if (selEl.options[i].value === target) {
      found = true;
      break;
    }
  }
  if (!found && target !== '') {
    var opt = document.createElement('option');
    opt.value = target;
    opt.textContent = target;
    selEl.appendChild(opt);
  }
  selEl.value = target;
}

function openRowSecurityModal(staff) {
  closeAllStaffPopups();
  document.getElementById('secModalDbId').value = staff.dbId;
  document.getElementById('secModalEmail').value = staff.email;
  document.getElementById('secModalKey').value = staff.key;
  document.getElementById('secModalStaffLabel').textContent = staff.name + ' • ' + staff.idCode;
  setSelectValueSafe(document.getElementById('secModalMethod'), staff.security, 'Authenticator App');
  setSelectValueSafe(document.getElementById('secModalTimeout'), String(staff.timeout || 30), '30');
  setSelectValueSafe(document.getElementById('secModalIp'), staff.ip, 'Quezon City HQ (PH-MNL-QC LAN)');
  document.getElementById('staffSecurityModal').classList.remove('hidden');
}

function openRowPasswordModal(staff) {
  closeAllStaffPopups();
  document.getElementById('pwModalDbId').value = staff.dbId;
  document.getElementById('pwModalEmail').value = staff.email;
  document.getElementById('pwModalKey').value = staff.key;
  document.getElementById('pwModalStaffLabel').textContent = staff.name + ' (' + staff.email + ')';
  document.getElementById('pwModalNewInput').value = '';
  document.getElementById('pwModalConfirmInput').value = '';
  var errEl = document.getElementById('pwModalErr');
  if (errEl) errEl.classList.add('hidden');
  document.getElementById('staffPasswordModal').classList.remove('hidden');
  setTimeout(function() {
    var inp = document.getElementById('pwModalNewInput');
    if (inp) inp.focus();
  }, 50);
}

function validateModalPasswordForm() {
  var p1 = (document.getElementById('pwModalNewInput') || {}).value || '';
  var p2 = (document.getElementById('pwModalConfirmInput') || {}).value || '';
  var errEl = document.getElementById('pwModalErr');
  if (p1.length < 6) {
    if (errEl) { errEl.textContent = 'Password must be at least 6 characters.'; errEl.classList.remove('hidden'); }
    return false;
  }
  if (p1 !== p2) {
    if (errEl) { errEl.textContent = 'Passwords do not match. Please re-enter cleanly.'; errEl.classList.remove('hidden'); }
    return false;
  }
  return true;
}

document.addEventListener('click', function(e) {
  var menu = document.getElementById('staffRowActionMenu');
  if (menu && !menu.classList.contains('hidden')) {
    if (!menu.contains(e.target) && !e.target.closest('.staff-action-trigger')) {
      closeRowActionMenu();
    }
  }
  ['staffConfirmModal', 'staffSecurityModal', 'staffPasswordModal', 'staffSuperAdminProtectedModal'].forEach(function(id) {
    var modal = document.getElementById(id);
    if (modal && !modal.classList.contains('hidden') && e.target === modal) {
      closeAllStaffPopups();
    }
  });
});

document.addEventListener('keydown', function(e) {
  if (e.key === 'Escape') {
    closeAllStaffPopups();
  }
});

var currentStaffPage = 1;
var selectedRoleTierFilter = 0;

var rbacTierMeta = {
  1: {
    title: 'Tier 1: Shelter & Super Administration (Full Inheritance)',
    desc: 'Inherits all lower-tier vetting, scheduling, and clinical privileges plus legal contract countersignature, roster management, and security auditing.',
    profileValue: 'Tier 1: Shelter Admin (Full Access)',
    badgeLabel: 'Tier 1 Policy',
    badges: ['Application Review (1-3)', 'Gov ID & PII Audit', 'Meet & Greet Control', 'Audit & CSV Export', 'Contract Countersignature', 'Medical & Intake Edit', 'Staff Roster Control'],
    defaults: ['pipeline_approval', 'gov_id_audit', 'schedule_meet_greet', 'final_contract', 'medical_records', 'audit_export', 'staff_management'],
    locked: []
  },
  2: {
    title: 'Tier 2: Adoption Screener (Application Vetting & Scheduling)',
    desc: 'Permitted to review adopter applications, verify PhilSys/landlord clearance, and manage Meet & Greet sessions. Restricted from legal contracts, clinical logs, and staff roster.',
    profileValue: 'Tier 2: Adoption Screener (Vetting Access)',
    badgeLabel: 'Tier 2 Policy',
    badges: ['Application Review (1-3)', 'Gov ID & PII Audit', 'Meet & Greet Control', 'Locked: Contract Execution', 'Locked: Clinical Records', 'Locked: Staff Provisioning'],
    defaults: ['pipeline_approval', 'gov_id_audit', 'schedule_meet_greet'],
    locked: ['final_contract', 'medical_records', 'staff_management']
  },
  3: {
    title: 'Tier 3: Shelter Caretaker / Veterinarian (Pet Listings & Medical Logs)',
    desc: 'Authorized to create/update pet dossiers, log intake exams, vaccination status, spay/neuter records, and quarantine readiness. Restricted from contract execution & staff admin.',
    profileValue: 'Tier 3: Shelter Caretaker (Pet & Health Log Access)',
    badgeLabel: 'Tier 3 Policy',
    badges: ['Medical & Clinical Logs', 'Pet Listing Creation', 'Intake Clearance', 'Locked: Contract Execution', 'Locked: Staff Provisioning'],
    defaults: ['medical_records'],
    locked: ['final_contract', 'staff_management']
  },
  4: {
    title: 'Tier 4: Home Inspector (Field & Identity Verification)',
    desc: 'Scoped strictly to field verification, Gov ID / residence inspection, and Meet & Greet coordination. Zero access to contracts, medical ledgers, or staff governance.',
    profileValue: 'Tier 4: Home Inspector (Field Verification Access)',
    badgeLabel: 'Tier 4 Policy',
    badges: ['Gov ID & Yard Verification', 'Meet & Greet Coordination', 'Locked: Contract Execution', 'Locked: Clinical Records', 'Locked: Staff Provisioning'],
    defaults: ['gov_id_audit', 'schedule_meet_greet'],
    locked: ['final_contract', 'medical_records', 'staff_management']
  }
};

function toggleStaffContactEdit() {
  var editFields = document.querySelectorAll('.staff-edit-field');
  var isCurrentlyClosed = editFields.length > 0 && editFields[0].classList.contains('hidden');
  if (isCurrentlyClosed) {
    editFields.forEach(function(el) {
      if (el.getAttribute('data-orig-value') === null) {
        el.setAttribute('data-orig-value', el.value);
      }
      el.classList.remove('hidden');
    });
    document.querySelectorAll('.staff-view-field').forEach(function(el) { el.classList.add('hidden'); });
  } else {
    editFields.forEach(function(el) {
      if (el.getAttribute('data-orig-value') !== null) {
        el.value = el.getAttribute('data-orig-value');
      }
      el.classList.add('hidden');
    });
    document.querySelectorAll('.staff-view-field').forEach(function(el) { el.classList.remove('hidden'); });
  }
  var btn = document.getElementById('toggleContactEditBtn');
  if (btn) {
    btn.textContent = isCurrentlyClosed ? 'Cancel Edit' : 'Edit Contact';
  }
}

function toggleSecurityShieldEdit() {
  var el = document.getElementById('securityShieldEditor');
  if (el) el.classList.toggle('hidden');
}

function togglePasswordResetPanel() {
  var el = document.getElementById('passwordResetPanel');
  if (el) el.classList.toggle('hidden');
}

function switchStaffInspectorTab(mode) {
  document.querySelectorAll('.staff-tab').forEach(function(b) {
    b.className = 'staff-tab px-3 py-1.5 font-label-sm text-label-sm font-medium text-secondary hover:text-on-surface transition-colors';
  });
  var active = document.getElementById(mode === 'audit' ? 'staffTabAudit' : 'staffTabAll');
  if (active) {
    active.className = 'staff-tab px-3 py-1.5 font-label-sm text-label-sm font-bold text-primary border-b-2 border-primary';
  }
  document.querySelectorAll('.staff-mod-perm').forEach(function(el) {
    el.style.display = (mode === 'audit') ? 'none' : '';
  });
}

function onRoleProfileChange(selectedVal) {
  var tierNum = 2;
  if (selectedVal.indexOf('Tier 1') === 0) tierNum = 1;
  else if (selectedVal.indexOf('Tier 3') === 0) tierNum = 3;
  else if (selectedVal.indexOf('Tier 4') === 0) tierNum = 4;

  var meta = rbacTierMeta[tierNum];
  if (!meta) return;

  var badge = document.getElementById('inspectorTierBadge');
  if (badge) badge.textContent = meta.badgeLabel;

  var allFlags = ['pipeline_approval', 'gov_id_audit', 'schedule_meet_greet', 'audit_export', 'final_contract', 'medical_records', 'staff_management'];
  allFlags.forEach(function(flag) {
    var cb = document.getElementById('flag-cb-' + flag);
    var row = document.getElementById('flag-row-' + flag);
    var title = document.getElementById('flag-title-' + flag);
    var lockIcon = document.getElementById('flag-lock-' + flag);
    var hint = document.getElementById('flag-hint-' + flag);
    var isLocked = meta.locked.indexOf(flag) !== -1;
    var isDefault = meta.defaults.indexOf(flag) !== -1;

    if (cb) {
      cb.disabled = isLocked;
      cb.checked = !isLocked && isDefault;
      cb.className = 'mt-0.5 rounded text-primary focus:ring-primary accent-primary h-4 w-4' + (isLocked ? ' opacity-40' : '');
    }
    if (row) {
      row.className = 'flex items-start gap-2.5 p-2 rounded ' + (isLocked ? 'bg-surface-container/50 cursor-not-allowed opacity-75' : 'hover:bg-surface-container-low cursor-pointer') + ' transition-colors border border-outline-variant/20';
    }
    if (title) {
      title.className = 'font-body-sm text-[12px] font-semibold ' + (isLocked ? 'text-secondary' : 'text-on-surface') + ' leading-tight';
    }
    if (lockIcon) {
      lockIcon.classList.toggle('hidden', !isLocked);
    }
    if (hint) {
      if (flag === 'final_contract') hint.textContent = isLocked ? 'Requires Tier 1 Shelter Admin Clearance' : 'Active Clearance Granted';
      if (flag === 'medical_records') hint.textContent = isLocked ? 'Requires Caretaker / Clinical Scope' : 'Active Medical Clearance';
      if (flag === 'staff_management') hint.textContent = isLocked ? 'Requires Tier 1 Admin Clearance' : 'Active Governance Granted';
    }
  });
}

function renderRoleTierFilterUi(tierNum) {
  selectedRoleTierFilter = tierNum || 0;
  document.querySelectorAll('.tier-matrix-card').forEach(function(card) {
    var cardTier = Number(card.getAttribute('data-tier-card') || 0);
    card.classList.toggle('ring-2', selectedRoleTierFilter > 0 && cardTier === selectedRoleTierFilter);
    card.classList.toggle('ring-primary', selectedRoleTierFilter > 0 && cardTier === selectedRoleTierFilter);
  });

  var panel = document.getElementById('tierInheritancePanel');
  var lbl = document.getElementById('activeTierFilterLabel');
  var clr = document.getElementById('clearTierFilterBtn');
  if (selectedRoleTierFilter && rbacTierMeta[selectedRoleTierFilter]) {
    var m = rbacTierMeta[selectedRoleTierFilter];
    if (panel) panel.classList.remove('hidden');
    if (lbl) {
      lbl.textContent = 'Filtered: Tier ' + selectedRoleTierFilter;
      lbl.classList.remove('hidden');
    }
    if (clr) clr.classList.remove('hidden');
    var tEl = document.getElementById('tierInheritanceTitle');
    var dEl = document.getElementById('tierInheritanceDesc');
    var bEl = document.getElementById('tierInheritanceBadges');
    if (tEl) tEl.textContent = m.title;
    if (dEl) dEl.textContent = m.desc;
    if (bEl) {
      bEl.innerHTML = m.badges.map(function(txt) {
        var locked = txt.indexOf('Locked:') === 0;
        return '<span class="px-2 py-0.5 rounded text-[11px] font-semibold border ' + (locked ? 'bg-surface-container text-secondary border-outline-variant/30' : 'bg-emerald-50 text-emerald-800 border-emerald-200') + '">' + txt + '</span>';
      }).join('');
    }
  } else {
    if (panel) panel.classList.add('hidden');
    if (lbl) lbl.classList.add('hidden');
    if (clr) clr.classList.add('hidden');
  }
}

function selectRoleTierCard(tierNum) {
  var nextTier = (selectedRoleTierFilter === tierNum) ? 0 : tierNum;
  var roleSel = document.getElementById('roleFilterSelect');
  if (roleSel) roleSel.value = nextTier ? ('tier:' + nextTier) : '';
  renderRoleTierFilterUi(nextTier);
  currentStaffPage = 1;
  filterStaffTable();
}

function syncRoleTierFromSelect() {
  var roleSel = document.getElementById('roleFilterSelect');
  var val = roleSel ? String(roleSel.value || '').toLowerCase().trim() : '';
  var tierNum = (val.indexOf('tier:') === 0) ? (parseInt(val.slice(5), 10) || 0) : 0;
  renderRoleTierFilterUi(tierNum);
  currentStaffPage = 1;
  filterStaffTable();
}

function clearRoleTierSelection() {
  var roleSel = document.getElementById('roleFilterSelect');
  if (roleSel) roleSel.value = '';
  renderRoleTierFilterUi(0);
  currentStaffPage = 1;
  filterStaffTable();
}

function applySelectedTierToInspector() {
  if (!selectedRoleTierFilter || !rbacTierMeta[selectedRoleTierFilter]) return;
  var sel = document.getElementById('assignedRoleProfileSelect');
  if (sel) {
    if (sel.disabled) {
      openSuperAdminProtectedPopup('powers', {
        name: <?= json_encode($inspectedStaff['name']) ?>,
        idCode: <?= json_encode($inspectedStaff['id']) ?>
      });
      return;
    }
    sel.value = rbacTierMeta[selectedRoleTierFilter].profileValue;
    onRoleProfileChange(sel.value);
    var insp = document.getElementById('staff-inspector');
    if (insp) insp.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }
}

function changeStaffPage(delta) {
  currentStaffPage += delta;
  filterStaffTable();
}

function filterStaffTable() {
  var term = (document.getElementById('staffSearchInput') ? document.getElementById('staffSearchInput').value : '').toLowerCase().trim();
  var roleFilter = (document.getElementById('roleFilterSelect') ? document.getElementById('roleFilterSelect').value : '').toLowerCase().trim();
  var statusFilter = (document.getElementById('statusFilterSelect') ? document.getElementById('statusFilterSelect').value : '').toLowerCase().trim();
  var twofaFilter = (document.getElementById('twofaFilterSelect') ? document.getElementById('twofaFilterSelect').value : '').toLowerCase().trim();
  var rppRaw = document.getElementById('rowsPerPageSelect') ? document.getElementById('rowsPerPageSelect').value : '10';
  var rows = Array.prototype.slice.call(document.querySelectorAll('#staffTableBody tr'));

  var matchedRows = [];
  rows.forEach(function(row) {
    var text = row.innerText.toLowerCase();
    var rowRole = (row.getAttribute('data-role') || '').toLowerCase();
    var rowTier = (row.getAttribute('data-tier-num') || '').trim();
    var rowStatus = (row.getAttribute('data-status') || '').toLowerCase().trim();
    var rowSecurity = (row.getAttribute('data-security') || '').toLowerCase();

    var matchSearch = !term || text.indexOf(term) !== -1;
    var matchRole = !roleFilter
      || (roleFilter.indexOf('tier:') === 0 ? (rowTier === roleFilter.slice(5)) : (rowRole.indexOf(roleFilter) !== -1));
    var matchStatus = !statusFilter
      || (statusFilter === 'active' ? (rowStatus === 'active' || rowStatus === 'active now') : (rowStatus === statusFilter));
    var matchTwofa = !twofaFilter || rowSecurity.indexOf(twofaFilter) !== -1;

    if (matchSearch && matchRole && matchStatus && matchTwofa) {
      matchedRows.push(row);
    } else {
      row.style.display = 'none';
    }
  });

  var totalMatched = matchedRows.length;
  var perPage = (rppRaw === 'all') ? Math.max(1, totalMatched) : Math.max(1, parseInt(rppRaw, 10) || 10);
  var totalPages = Math.max(1, Math.ceil(totalMatched / perPage));
  if (currentStaffPage < 1) currentStaffPage = 1;
  if (currentStaffPage > totalPages) currentStaffPage = totalPages;

  var startIdx = (currentStaffPage - 1) * perPage;
  var endIdx = startIdx + perPage;
  matchedRows.forEach(function(row, idx) {
    row.style.display = (idx >= startIdx && idx < endIdx) ? '' : 'none';
  });

  var countSpan = document.getElementById('showingCount');
  if (countSpan) {
    var visibleStart = totalMatched > 0 ? (startIdx + 1) : 0;
    var visibleEnd = Math.min(totalMatched, endIdx);
    countSpan.textContent = totalMatched > 0
      ? ('Showing ' + visibleStart + '–' + visibleEnd + ' of ' + totalMatched)
      : ('Showing 0 of ' + rows.length);
  }
  var pageLbl = document.getElementById('staffPageLabel');
  if (pageLbl) {
    pageLbl.textContent = 'Page ' + currentStaffPage + ' of ' + totalPages;
  }
  var prevBtn = document.getElementById('staffPrevPageBtn');
  var nextBtn = document.getElementById('staffNextPageBtn');
  if (prevBtn) {
    prevBtn.disabled = currentStaffPage <= 1;
    prevBtn.classList.toggle('opacity-40', currentStaffPage <= 1);
    prevBtn.classList.toggle('cursor-not-allowed', currentStaffPage <= 1);
  }
  if (nextBtn) {
    nextBtn.disabled = currentStaffPage >= totalPages;
    nextBtn.classList.toggle('opacity-40', currentStaffPage >= totalPages);
    nextBtn.classList.toggle('cursor-not-allowed', currentStaffPage >= totalPages);
  }
}

document.addEventListener('DOMContentLoaded', function() {
  filterStaffTable();
  <?php if (in_array($_GET['notice'] ?? '', ['super_admin_delete_protected', 'super_admin_suspend_protected', 'super_admin_power_protected'], true)):
    $autoReason = match ($_GET['notice']) {
        'super_admin_delete_protected' => 'delete',
        'super_admin_power_protected' => 'powers',
        default => 'suspend',
    };
  ?>
  openSuperAdminProtectedPopup(<?= json_encode($autoReason) ?>, {
    name: <?= json_encode($inspectedStaff['name']) ?>,
    idCode: <?= json_encode($inspectedStaff['id']) ?>
  });
  <?php endif; ?>
});
</script>
</body></html>
