<?php
declare(strict_types=1);

/**
 * Admin Portal Helper Library.
 * Provides pet photo resolution, session validation, and formatting helpers.
 */

require_once __DIR__ . '/../database/db.php';

if (!function_exists('get_admin_pet_image')) {
    /**
     * Resolves a pet's name to an existing local photo with ../ relative path for admin pages.
     */
    function get_admin_pet_image(?string $petName): string
    {
        return db_resolve_pet_photo($petName, true);
    }
}

if (!function_exists('get_admin_pet_applicant_badge')) {
    /**
     * Renders dynamic applicant count badge for admin tables based on real Applications Review data.
     * When there are no verified people / applicants in the review pipeline for this pet, displays 0 Applicants.
     */
    function get_admin_pet_applicant_badge(string $petName, string $listingStatus = 'available'): string
    {
        $statusLower = strtolower(trim($listingStatus));
        $encName = rawurlencode($petName);

        if ($statusLower === 'adopted' || $statusLower === 'placed') {
            return <<<HTML
<div class="flex items-center gap-2">
  <a href="Adoption_Contracts_.php?pet={$encName}" class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-gray-100 hover:bg-blue-50 text-gray-700 hover:text-blue-700 text-[12px] font-medium transition-colors" title="View Placement Record">
    <span class="material-symbols-outlined text-[15px] text-gray-500">verified_user</span>
    <span>Placed #AD-490</span>
  </a>
</div>
HTML;
        }

        $stats = db_get_pet_applicant_stats($petName);
        $count = $stats['pipeline_count'];
        $reviewCount = $stats['review_count'];
        $unread = $stats['unread_count'];

        // If no applicants in review pipeline for this pet
        if ($count === 0 && $reviewCount === 0) {
            return <<<HTML
<div class="flex items-center gap-2">
  <a class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-gray-100 hover:bg-[#FFE1DD] text-gray-500 hover:text-[#E05A4F] text-[12px] font-medium transition-colors" href="ADOPTION_REVIEW_V1.php?search={$encName}" title="No active applicants in Applications Review">
    <span class="material-symbols-outlined text-[15px] text-gray-400">group</span>
    <span>0 Applicants</span>
  </a>
</div>
HTML;
        }

        // 1 applicant active in review
        if ($count === 1) {
            $unreadDot = $unread > 0 ? '<span class="w-2 h-2 rounded-full bg-[#E05A4F]" title="New unread application"></span>' : '';
            return <<<HTML
<div class="flex items-center gap-2">
  <a class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-amber-50 hover:bg-amber-100 text-amber-800 text-[12px] font-semibold transition-colors" href="ADOPTION_REVIEW_V1.php?search={$encName}" title="1 applicant in Applications Review">
    <span class="material-symbols-outlined text-[15px] text-amber-600">pending_actions</span>
    <span>1 Active Review</span>
  </a>
  {$unreadDot}
</div>
HTML;
        }

        // Multiple applicants active in review
        $unreadDot = $unread > 0 ? '<span class="w-2 h-2 rounded-full bg-[#E05A4F]" title="New unread applications"></span>' : '';
        return <<<HTML
<div class="flex items-center gap-2">
  <a class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md bg-gray-100 hover:bg-[#FFE1DD] text-gray-700 hover:text-[#E05A4F] text-[12px] font-medium transition-colors" href="ADOPTION_REVIEW_V1.php?search={$encName}" title="{$count} applicants in Applications Review">
    <span class="material-symbols-outlined text-[15px] text-gray-500">group</span>
    <span>{$count} Applicants</span>
  </a>
  {$unreadDot}
</div>
HTML;
    }
}

if (!function_exists('admin_get_permission_catalog')) {
    /**
     * Canonical RBAC capability flags shared across Staff Access, Provisioning, and page guards.
     *
     * @return array<string, array<string, string>>
     */
    function admin_get_permission_catalog(): array
    {
        return [
            'pipeline_approval' => [
                'label' => 'Application Pipeline Approval (Stage 1-3)',
                'description' => 'Permits moving applicants through preliminary reviews and triage queues',
            ],
            'gov_id_audit' => [
                'label' => 'Gov ID & Barangay Clearance Verification',
                'description' => 'Authorized to inspect PhilSys IDs, adopter profiles, and landlord consent letters',
            ],
            'schedule_meet_greet' => [
                'label' => 'Schedule Meet & Greet Sessions',
                'description' => 'Calendar booking access and interview rubric evaluation for visitation rooms',
            ],
            'final_contract' => [
                'label' => 'Final Contract Sign-off & Handover Release',
                'description' => 'Requires Tier 1 Shelter Admin clearance to counter-sign legal contracts and release pets',
            ],
            'medical_records' => [
                'label' => 'Modify Pet Medical & Clinical Records',
                'description' => 'Requires Clinical / Caretaker or Tier 1 scope for listings, intake, and health clearances',
            ],
            'audit_export' => [
                'label' => 'Security Audit Log & CSV Metrics Exports',
                'description' => 'Access security audit trails and export operational shelter analytics CSVs',
            ],
            'staff_management' => [
                'label' => 'Staff Roster, Provisioning & Access Control',
                'description' => 'Requires Tier 1 Admin clearance to invite staff, change role tiers, or reset credentials',
            ],
        ];
    }
}

if (!function_exists('admin_normalize_role_tier')) {
    /**
     * Maps any legacy or canonical staff role_level string into normalized Tier 1-4 RBAC policy rules.
     *
     * @return array<string, mixed>
     */
    function admin_normalize_role_tier(string $roleLevel): array
    {
        $r = strtolower(trim($roleLevel));
        if (str_contains($r, 'super') || str_contains($r, 'admin')) {
            $isSuper = str_contains($r, 'super');
            return [
                'tier_num' => 1,
                'tier_label' => 'Tier 1 Policy',
                'tier_group' => 'Tier 1',
                'role_label' => $isSuper ? 'Super Administration' : 'Shelter Admin',
                'tier_select' => $isSuper
                    ? 'Tier 1: Super Administration (Root Access)'
                    : 'Tier 1: Shelter Admin (Full Access)',
                'default_flags' => ['pipeline_approval', 'gov_id_audit', 'schedule_meet_greet', 'final_contract', 'medical_records', 'audit_export', 'staff_management'],
                'locked_flags' => [],
                'default_timeout' => $isSuper ? 15 : 30,
            ];
        }
        if (str_contains($r, 'screener') || str_contains($r, 'counselor') || str_contains($r, 'coordinator')) {
            return [
                'tier_num' => 2,
                'tier_label' => 'Tier 2 Policy',
                'tier_group' => 'Tier 2',
                'role_label' => 'Adoption Screener',
                'tier_select' => 'Tier 2: Adoption Screener (Vetting Access)',
                'default_flags' => ['pipeline_approval', 'gov_id_audit', 'schedule_meet_greet'],
                'locked_flags' => ['final_contract', 'medical_records', 'staff_management'],
                'default_timeout' => 30,
            ];
        }
        if (str_contains($r, 'caretaker') || str_contains($r, 'vet')) {
            return [
                'tier_num' => 3,
                'tier_label' => 'Tier 3 Policy',
                'tier_group' => 'Tier 3',
                'role_label' => 'Shelter Caretaker',
                'tier_select' => 'Tier 3: Shelter Caretaker (Pet & Health Log Access)',
                'default_flags' => ['medical_records'],
                'locked_flags' => ['final_contract', 'staff_management'],
                'default_timeout' => 30,
            ];
        }
        return [
            'tier_num' => 4,
            'tier_label' => 'Tier 4 Policy',
            'tier_group' => 'Tier 4',
            'role_label' => 'Home Inspector',
            'tier_select' => 'Tier 4: Home Inspector (Field Verification Access)',
            'default_flags' => ['gov_id_audit', 'schedule_meet_greet'],
            'locked_flags' => ['final_contract', 'medical_records', 'staff_management'],
            'default_timeout' => 30,
        ];
    }
}

if (!function_exists('admin_is_protected_super_admin')) {
    /**
     * Checks whether a staff row or formatted profile is a protected Super Admin account.
     */
    function admin_is_protected_super_admin(array $staffOrRow): bool
    {
        if (function_exists('db_is_protected_super_admin_row')) {
            return db_is_protected_super_admin_row($staffOrRow);
        }
        $roleLower = strtolower(trim((string)($staffOrRow['role_level'] ?? $staffOrRow['role'] ?? '')));
        return str_contains($roleLower, 'super');
    }
}

if (!function_exists('admin_get_staff_effective_flags')) {
    /**
     * Resolves canonical active capability flags from a staff row or formatted profile.
     *
     * @return array<int, string>
     */
    function admin_get_staff_effective_flags(array $staffOrRow): array
    {
        $validKeys = array_keys(admin_get_permission_catalog());
        if (admin_is_protected_super_admin($staffOrRow)) {
            return $validKeys;
        }

        $perms = [];
        if (isset($staffOrRow['permissions']) && is_array($staffOrRow['permissions'])) {
            $perms = $staffOrRow['permissions'];
        } elseif (!empty($staffOrRow['permissions_json'])) {
            $dec = is_array($staffOrRow['permissions_json'])
                ? $staffOrRow['permissions_json']
                : json_decode((string)$staffOrRow['permissions_json'], true);
            if (is_array($dec)) {
                $perms = $dec;
            }
        }

        $roleRaw = (string)($staffOrRow['role_level'] ?? $staffOrRow['role'] ?? 'Adoption Screener');
        $tierMeta = admin_normalize_role_tier($roleRaw);
        $locked = $tierMeta['locked_flags'];

        if (!empty($perms['flags_configured']) && isset($perms['flags']) && is_array($perms['flags'])) {
            $flags = array_values(array_intersect($validKeys, array_map('strval', $perms['flags'])));
            return array_values(array_diff($flags, $locked));
        }

        if (isset($perms['flags']) && is_array($perms['flags']) && !empty($perms['flags'])) {
            $flags = array_values(array_intersect($validKeys, array_map('strval', $perms['flags'])));
            return array_values(array_diff($flags, $locked));
        }

        // Convert legacy boolean keys seeded into staff_accounts.
        $legacyMap = [
            'all_modules' => $tierMeta['default_flags'],
            'review_applications' => ['pipeline_approval', 'gov_id_audit'],
            'schedule_interviews' => ['schedule_meet_greet'],
            'approve_contracts' => ['final_contract'],
            'intake_health' => ['medical_records'],
            'vet_clearance' => ['medical_records'],
            'manage_staff' => ['staff_management'],
        ];
        $mapped = [];
        $hasLegacyKey = false;
        foreach ($legacyMap as $k => $targets) {
            if (!empty($perms[$k])) {
                $hasLegacyKey = true;
                foreach ($targets as $t) {
                    $mapped[] = $t;
                }
            }
        }
        if ($hasLegacyKey) {
            return array_values(array_diff(array_unique($mapped), $locked));
        }

        return $tierMeta['default_flags'];
    }
}

if (!function_exists('admin_require_login')) {
    /**
     * Enforces an authenticated, verified active staff session on protected admin portal pages.
     */
    function admin_require_login(): void
    {
        if (PHP_SAPI === 'cli' && !defined('ADOPTLY_ENFORCE_ADMIN_AUTH_IN_CLI')) {
            return;
        }
        if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
            session_start();
        }
        $sessionIdentity = trim((string)($_SESSION['admin_email'] ?? $_SESSION['admin_raw_login'] ?? $_SESSION['admin_username'] ?? ''));
        $verifiedStaff = null;
        if (!empty($_SESSION['admin_logged_in']) && $sessionIdentity !== '') {
            if (function_exists('db_get_verified_staff_by_identifier')) {
                $verifiedStaff = db_get_verified_staff_by_identifier($sessionIdentity);
            } elseif (function_exists('db_get_staff_by_identifier')) {
                $candidate = db_get_staff_by_identifier($sessionIdentity);
                if ($candidate && strtolower(trim((string)($candidate['status'] ?? ''))) === 'active') {
                    $verifiedStaff = $candidate;
                }
            }
        }

        // Enforce inactivity session timeout if configured in staff permissions.
        if ($verifiedStaff) {
            $perms = !empty($verifiedStaff['permissions_json']) ? json_decode((string)$verifiedStaff['permissions_json'], true) : [];
            $tierMeta = admin_normalize_role_tier((string)($verifiedStaff['role_level'] ?? ''));
            $timeoutMin = is_array($perms) && !empty($perms['session_timeout_min'])
                ? max(5, (int)$perms['session_timeout_min'])
                : (int)$tierMeta['default_timeout'];
            $lastAct = (int)($_SESSION['admin_last_activity'] ?? 0);
            if ($lastAct > 0 && (time() - $lastAct) > ($timeoutMin * 60)) {
                $verifiedStaff = null;
                $expiredRedirect = true;
            }
        }

        if (!$verifiedStaff) {
            unset(
                $_SESSION['admin_logged_in'],
                $_SESSION['admin_raw_login'],
                $_SESSION['admin_username'],
                $_SESSION['admin_user'],
                $_SESSION['admin_role'],
                $_SESSION['admin_email'],
                $_SESSION['admin_id'],
                $_SESSION['admin_last_activity']
            );
            $qs = !empty($expiredRedirect) ? 'error=session_expired' : 'error=unverified';
            header('Location: LOG_IN_ADMIN.php?' . $qs);
            exit;
        }
        $_SESSION['admin_last_activity'] = time();
        $_SESSION['admin_id'] = (int)($verifiedStaff['id'] ?? 0);
        $_SESSION['admin_email'] = (string)($verifiedStaff['email'] ?? $_SESSION['admin_email'] ?? '');
        $_SESSION['admin_username'] = (string)($verifiedStaff['full_name'] ?? $verifiedStaff['username'] ?? $_SESSION['admin_username'] ?? '');
        $_SESSION['admin_user'] = $_SESSION['admin_username'];
        $_SESSION['admin_role'] = (string)($verifiedStaff['role_level'] ?? $_SESSION['admin_role'] ?? 'Super Admin');
    }
}

if (!function_exists('admin_has_permission')) {
    /**
     * Checks whether the current or given staff member holds a specific RBAC flag.
     */
    function admin_has_permission(string $flag, ?array $staffProfile = null): bool
    {
        $profile = $staffProfile ?? get_logged_in_admin_profile();
        $flags = $profile['effective_flags'] ?? admin_get_staff_effective_flags($profile);
        return in_array($flag, $flags, true);
    }
}

if (!function_exists('admin_can_access_page')) {
    /**
     * Determines whether the current or provided staff profile may access an admin portal page.
     */
    function admin_can_access_page(string $hrefOrFilename, ?array $staffProfile = null): bool
    {
        $path = basename((string)(parse_url($hrefOrFilename, PHP_URL_PATH) ?: $hrefOrFilename));
        parse_str((string)(parse_url($hrefOrFilename, PHP_URL_QUERY) ?: ''), $qs);
        $reqs = match ($path) {
            'v1_dashboard.php', 'alert_notif.php' => [],
            'ADOPTION_REVIEW_V1.php' => ['pipeline_approval', 'gov_id_audit'],
            'Meet_and_Greet_V1_.php' => ['schedule_meet_greet'],
            'Adoption_Contracts_.php', 'READY_FOR_ADOPTION_V1.php' => ['final_contract'],
            'PET_LISTING_V1.php', 'INTAKE_AND_HEALTH_MANAGEMENT_V1.php', 'ADD_PET_LISTING.php' => ['medical_records'],
            'Adopters_and_User_Management_V1.php' => ['gov_id_audit', 'pipeline_approval'],
            'STAFF_ACCESS_AND_ROLE_PERMISION_.php', 'Provision_New_Staff_Account_V1.php' => ['staff_management'],
            'ADOPTION_METRICS_V1_.php' => ((($qs['tab'] ?? '') === 'audit' || ($qs['tab'] ?? '') === 'export') ? ['audit_export'] : ['audit_export', 'pipeline_approval']),
            default => [],
        };
        if (empty($reqs)) {
            return true;
        }
        foreach ($reqs as $flag) {
            if (admin_has_permission($flag, $staffProfile)) {
                return true;
            }
        }
        return false;
    }
}

if (!function_exists('admin_require_permission')) {
    /**
     * Enforces one or more acceptable RBAC flags on a module or action; blocks unauthorized tiers.
     *
     * @param string|array<int, string> $requiredFlags
     */
    function admin_require_permission(string|array $requiredFlags, string $moduleName = 'this module'): void
    {
        if (PHP_SAPI === 'cli' && !defined('ADOPTLY_ENFORCE_ADMIN_AUTH_IN_CLI')) {
            return;
        }
        $flags = is_array($requiredFlags) ? $requiredFlags : [$requiredFlags];
        $profile = get_logged_in_admin_profile();
        foreach ($flags as $f) {
            if ($f !== '' && admin_has_permission((string)$f, $profile)) {
                return;
            }
        }

        if (function_exists('db_log_staff_audit')) {
            db_log_staff_audit([
                'staff_id' => (int)($profile['db_id'] ?? 0),
                'staff_email' => (string)($profile['email'] ?? ''),
                'staff_name' => (string)($profile['name'] ?? ''),
                'action_type' => 'access_denied',
                'target_ref' => basename((string)($_SERVER['PHP_SELF'] ?? 'admin')),
                'summary' => 'Blocked access to ' . $moduleName . ' (missing permission: ' . implode(' or ', $flags) . ')',
                'actor_name' => (string)($profile['name'] ?? ''),
                'actor_email' => (string)($profile['email'] ?? ''),
            ]);
        }

        $isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH'])
            || (isset($_SERVER['CONTENT_TYPE']) && str_contains($_SERVER['CONTENT_TYPE'], 'application/json'))
            || isset($_POST['ajax'])
            || isset($_POST['ajax_action']);
        if ($isAjax) {
            if (!headers_sent()) {
                http_response_code(403);
                header('Content-Type: application/json; charset=UTF-8');
            }
            echo json_encode([
                'success' => false,
                'status' => 'error',
                'message' => 'Access denied: Your role (' . ($profile['role'] ?? 'Staff') . ') lacks permission for ' . $moduleName . '.',
            ]);
            exit;
        }

        header('Location: v1_dashboard.php?denied=1&module=' . urlencode($moduleName) . '&req=' . urlencode(implode(',', $flags)));
        exit;
    }
}

if (!function_exists('get_verified_admin_staff_list')) {
    /**
     * Returns only verified active admins from staff_accounts formatted for selector UIs.
     *
     * @return array<int, array<string, mixed>>
     */
    function get_verified_admin_staff_list(): array
    {
        $rows = function_exists('db_get_verified_staff_accounts')
            ? db_get_verified_staff_accounts()
            : array_values(array_filter(db_get_staff_accounts(), function ($row) {
                return strtolower(trim((string)($row['status'] ?? ''))) === 'active';
            }));
        $list = [];
        foreach ($rows as $row) {
            $formatted = admin_format_staff_record($row, '');
            $formatted['is_verified'] = true;
            $formatted['position'] = (string)($formatted['role'] ?? ($row['role_level'] ?? 'Adoption Coordinator'));
            $formatted['hub'] = (string)($row['hub'] ?? ($formatted['hub'] ?? 'Quezon City Shelter Hub'));
            $list[] = $formatted;
        }
        return $list;
    }
}

if (!function_exists('admin_format_staff_record')) {
    /**
     * Normalizes a database staff_accounts row into the UI metadata card array.
     */
    function admin_format_staff_record(array $row, ?string $activeEmail = null): array
    {
        $perms = [];
        if (!empty($row['permissions_json'])) {
            $decodedPerms = is_array($row['permissions_json']) ? $row['permissions_json'] : json_decode((string)$row['permissions_json'], true);
            if (is_array($decodedPerms)) {
                $perms = $decodedPerms;
            }
        }

        $name = trim((string)($row['full_name'] ?? 'Adoptly Staff'));
        $email = trim((string)($row['email'] ?? 'staff@adoptly.ph'));
        $roleRaw = trim((string)($row['role_level'] ?? $row['role'] ?? 'Adoption Screener'));
        $hub = trim((string)($row['shelter_hub'] ?? $row['hub'] ?? 'Quezon City Shelter HQ'));
        $status = trim((string)($row['status'] ?? 'active'));
        $dept = trim((string)($row['department'] ?? ($perms['department'] ?? 'Operations Command')));
        $secMethod = trim((string)($row['security_method'] ?? ($perms['security_method'] ?? 'Authenticator App')));

        $parts = preg_split('/\s+/', preg_replace('/[^A-Za-z\s]/', '', $name)) ?: ['A', 'S'];
        $initials = strtoupper(substr($parts[0] ?? 'A', 0, 1) . substr($parts[1] ?? ($parts[0] ?? 'S'), 0, 1));
        if ($initials === '') {
            $initials = 'AS';
        }

        $tierMeta = admin_normalize_role_tier($roleRaw);
        $tierNum = (int)$tierMeta['tier_num'];
        if ($tierNum === 1) {
            $avatarBg = 'bg-primary text-white border-primary';
            $rolePill = 'bg-primary/10 text-primary border-primary/20';
            $roleDot = 'bg-primary';
        } elseif ($tierNum === 2) {
            $avatarBg = 'bg-amber-100 text-amber-800 border-amber-300';
            $rolePill = 'bg-amber-50 text-amber-800 border-amber-200';
            $roleDot = 'bg-amber-600';
        } elseif ($tierNum === 3) {
            $avatarBg = 'bg-emerald-100 text-emerald-800 border-emerald-300';
            $rolePill = 'bg-emerald-50 text-emerald-800 border-emerald-200';
            $roleDot = 'bg-emerald-600';
        } else {
            $avatarBg = 'bg-tertiary/10 text-tertiary border-tertiary/20';
            $rolePill = 'bg-tertiary/10 text-tertiary border-tertiary/20';
            $roleDot = 'bg-tertiary';
        }
        $role = $roleRaw !== '' ? $roleRaw : (string)$tierMeta['role_label'];
        $tier = trim((string)($perms['tier'] ?? $tierMeta['tier_label']));
        $tierSelect = (string)$tierMeta['tier_select'];
        $effectiveFlags = admin_get_staff_effective_flags(array_merge($row, ['permissions' => $perms, 'role' => $role]));
        $timeoutMin = !empty($perms['session_timeout_min']) ? max(5, (int)$perms['session_timeout_min']) : (int)$tierMeta['default_timeout'];
        $ipBoundary = trim((string)($perms['ip_boundary'] ?? 'Quezon City HQ (PH-MNL-QC LAN)'));

        $isActiveNow = $activeEmail !== null && $activeEmail !== '' && strcasecmp($email, $activeEmail) === 0;
        $codeNum = str_pad((string)((int)($row['id'] ?? 1)), 4, '0', STR_PAD_LEFT);
        $rawLastActive = $row['last_login'] ?? $row['last_active_at'] ?? '';
        $lastActive = $isActiveNow
            ? 'Active Now'
            : (!empty($rawLastActive) ? date('M d, g:i A', strtotime((string)$rawLastActive)) : ($status === 'suspended' ? 'Suspended' : 'Active'));

        return [
            'db_id' => (int)($row['id'] ?? 0),
            'key' => strtolower(explode('@', $email)[0] ?: ('staff_' . $codeNum)),
            'id' => !empty($perms['staff_code']) ? (string)$perms['staff_code'] : ('#STF-' . $codeNum),
            'staff_code' => !empty($perms['staff_code']) ? (string)$perms['staff_code'] : ('STF-' . $codeNum),
            'name' => $name,
            'full_name' => $name,
            'username' => trim((string)($row['username'] ?? '')),
            'role' => $role,
            'role_normalized' => (string)$tierMeta['role_label'],
            'tier' => $tier,
            'tier_num' => $tierNum,
            'tier_filter_group' => (string)$tierMeta['tier_group'],
            'tier_select' => $tierSelect,
            'email' => $email,
            'department' => $dept,
            'hub' => db_normalize_ph_location($hub) === '' ? $hub : db_normalize_ph_location($hub),
            'security' => $secMethod,
            'security_method' => $secMethod,
            'session_timeout_min' => $timeoutMin,
            'ip_boundary' => $ipBoundary,
            'security_icon' => stripos($secMethod, 'hardware') !== false ? 'verified_user' : (stripos($secMethod, 'yubikey') !== false ? 'vpn_key' : 'lock'),
            'security_class' => $status === 'suspended'
                ? 'text-red-800 bg-red-50 border-red-200'
                : 'text-emerald-800 bg-emerald-50 border-emerald-200',
            'phone' => trim((string)($row['phone'] ?? '+63 917 555 0100')),
            'station' => (db_normalize_ph_location($hub) ?: $hub) . ' Terminal',
            'initials' => $initials,
            'avatar_bg' => $avatarBg,
            'role_pill' => $rolePill,
            'role_dot' => $roleDot,
            'joined' => !empty($row['created_at']) ? date('F Y', strtotime((string)$row['created_at'])) . ' · ' . $hub : $hub,
            'last_active' => $lastActive,
            'default_last_active' => $lastActive,
            'status' => $status,
            'is_active_now' => $isActiveNow,
            'effective_flags' => $effectiveFlags,
            'flags_configured' => !empty($perms['flags_configured']),
            'is_protected_super_admin' => admin_is_protected_super_admin($row),
            'permissions' => $perms,
        ];
    }
}

if (!function_exists('get_logged_in_admin_profile')) {
    /**
     * Resolves the profile details of the currently authenticated administrator from database staff_accounts.
     */
    function get_logged_in_admin_profile(): array
    {
        if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
            session_start();
        }

        $rawLogin = trim((string)($_SESSION['admin_email'] ?? $_SESSION['admin_raw_login'] ?? $_SESSION['admin_username'] ?? ''));
        $staffRow = ($rawLogin !== '' && function_exists('db_get_verified_staff_by_identifier'))
            ? db_get_verified_staff_by_identifier($rawLogin)
            : ($rawLogin !== '' ? db_get_staff_by_identifier($rawLogin) : null);
        if ($staffRow && strtolower(trim((string)($staffRow['status'] ?? ''))) !== 'active') {
            $staffRow = null;
        }
        if (!$staffRow) {
            $all = function_exists('db_get_verified_staff_accounts')
                ? db_get_verified_staff_accounts()
                : array_values(array_filter(db_get_staff_accounts(), function ($row) {
                    return strtolower(trim((string)($row['status'] ?? ''))) === 'active';
                }));
            if (!empty($all)) {
                $staffRow = $all[0];
            }
        }
        if ($staffRow) {
            $formatted = admin_format_staff_record($staffRow, (string)($staffRow['email'] ?? ''));
            $formatted['is_verified'] = true;
            $formatted['position'] = (string)($formatted['role'] ?? ($staffRow['role_level'] ?? 'Adoption Coordinator'));
            return $formatted;
        }

        return [
            'db_id' => 0,
            'key' => 'spmatienzo',
            'id' => '#STF-0001',
            'name' => 'Sean Matienzo',
            'role' => 'Super Administration',
            'tier' => 'Tier 1 Policy',
            'tier_select' => 'Tier 1: Super Administration (Root Access)',
            'email' => 'spmatienzo0210qc@student.fatima.edu.ph',
            'department' => 'Executive Administration / System Operations',
            'hub' => 'Quezon City HQ Command',
            'security' => 'Hardware Key (FIDO2)',
            'security_icon' => 'verified_user',
            'security_class' => 'text-emerald-800 bg-emerald-50 border-emerald-200',
            'phone' => '+63 917 892 0210',
            'station' => 'Quezon City HQ / System Terminal A',
            'initials' => 'SM',
            'avatar_bg' => 'bg-primary text-white border-primary',
            'role_pill' => 'bg-primary/10 text-primary border-primary/20',
            'role_dot' => 'bg-primary',
            'joined' => 'Founding Administrator · Quezon City Hub',
            'default_last_active' => 'Active Now',
            'status' => 'active',
            'is_active_now' => true,
            'is_protected_super_admin' => true,
            'tier_num' => 1,
            'tier_filter_group' => 'Tier 1',
            'effective_flags' => ['pipeline_approval', 'gov_id_audit', 'schedule_meet_greet', 'final_contract', 'medical_records', 'audit_export', 'staff_management'],
            'session_timeout_min' => 15,
            'ip_boundary' => 'Quezon City HQ (PH-MNL-QC LAN)',
            'permissions' => ['tier' => 'Tier 1 Policy', 'all_modules' => true],
        ];
    }
}

if (!function_exists('get_current_admin_name')) {
    /**
     * Retrieves the display name of the currently logged-in admin operator.
     */
    function get_current_admin_name(): string
    {
        $profile = get_logged_in_admin_profile();
        return $profile['name'];
    }
}

if (!function_exists('get_current_admin_role')) {
    /**
     * Retrieves the designated role of the currently logged-in admin operator.
     */
    function get_current_admin_role(): string
    {
        $profile = get_logged_in_admin_profile();
        return $profile['role'];
    }
}

if (!function_exists('get_all_admin_staff_roster')) {
    /**
     * Returns all staff members from database staff_accounts, highlighting the logged-in admin.
     */
    function get_all_admin_staff_roster(): array
    {
        $activeProfile = get_logged_in_admin_profile();
        $rows = db_get_staff_accounts();
        $roster = [];
        foreach ($rows as $row) {
            $formatted = admin_format_staff_record($row, $activeProfile['email'] ?? '');
            $roster[$formatted['key']] = $formatted;
        }
        if ($roster === []) {
            $roster[$activeProfile['key']] = $activeProfile;
        }
        return $roster;
    }
}


if (!function_exists('get_admin_alert_badge_count')) {
    /**
     * Resolves the real-time operational alerts badge count for admin navigation.
     */
    function get_admin_alert_badge_count(): int
    {
        try {
            $counts = db_get_operational_alert_counts();
            return (int)($counts['total'] ?? 0);
        } catch (Throwable $e) {
            return 0;
        }
    }
}
