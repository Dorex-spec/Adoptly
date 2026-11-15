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
        if (!$verifiedStaff) {
            unset(
                $_SESSION['admin_logged_in'],
                $_SESSION['admin_raw_login'],
                $_SESSION['admin_username'],
                $_SESSION['admin_user'],
                $_SESSION['admin_role'],
                $_SESSION['admin_email'],
                $_SESSION['admin_id']
            );
            header('Location: LOG_IN_ADMIN.php?error=unverified');
            exit;
        }
        $_SESSION['admin_id'] = (int)($verifiedStaff['id'] ?? 0);
        $_SESSION['admin_email'] = (string)($verifiedStaff['email'] ?? $_SESSION['admin_email'] ?? '');
        $_SESSION['admin_username'] = (string)($verifiedStaff['full_name'] ?? $verifiedStaff['username'] ?? $_SESSION['admin_username'] ?? '');
        $_SESSION['admin_user'] = $_SESSION['admin_username'];
        $_SESSION['admin_role'] = (string)($verifiedStaff['role_level'] ?? $_SESSION['admin_role'] ?? 'Super Admin');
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
        $role = trim((string)($row['role_level'] ?? $row['role'] ?? 'Adoption Screener'));
        $hub = trim((string)($row['shelter_hub'] ?? $row['hub'] ?? 'Quezon City Shelter HQ'));
        $status = trim((string)($row['status'] ?? 'active'));
        $dept = trim((string)($row['department'] ?? ($perms['department'] ?? 'Operations Command')));
        $secMethod = trim((string)($row['security_method'] ?? ($perms['security_method'] ?? 'Authenticator App')));

        $parts = preg_split('/\s+/', preg_replace('/[^A-Za-z\s]/', '', $name)) ?: ['A', 'S'];
        $initials = strtoupper(substr($parts[0] ?? 'A', 0, 1) . substr($parts[1] ?? ($parts[0] ?? 'S'), 0, 1));
        if ($initials === '') {
            $initials = 'AS';
        }

        $roleLower = strtolower($role);
        if (strpos($roleLower, 'super') !== false || strpos($roleLower, 'admin') !== false) {
            $avatarBg = 'bg-primary text-white border-primary';
            $rolePill = 'bg-primary/10 text-primary border-primary/20';
            $roleDot = 'bg-primary';
            $tier = trim((string)($perms['tier'] ?? 'Tier 1 Policy'));
            $tierSelect = strpos($roleLower, 'super') !== false
                ? 'Tier 1: Super Administration (Root Access)'
                : 'Tier 1: Shelter Admin (Full Access)';
        } elseif (strpos($roleLower, 'screener') !== false || strpos($roleLower, 'counselor') !== false) {
            $avatarBg = 'bg-amber-100 text-amber-800 border-amber-300';
            $rolePill = 'bg-amber-50 text-amber-800 border-amber-200';
            $roleDot = 'bg-amber-600';
            $tier = trim((string)($perms['tier'] ?? 'Tier 2 Policy'));
            $tierSelect = 'Tier 2: Adoption Screener (Vetting Access)';
        } elseif (strpos($roleLower, 'caretaker') !== false || strpos($roleLower, 'vet') !== false) {
            $avatarBg = 'bg-emerald-100 text-emerald-800 border-emerald-300';
            $rolePill = 'bg-emerald-50 text-emerald-800 border-emerald-200';
            $roleDot = 'bg-emerald-600';
            $tier = trim((string)($perms['tier'] ?? 'Tier 3 Policy'));
            $tierSelect = 'Tier 3: Shelter Caretaker (Pet & Health Log Access)';
        } else {
            $avatarBg = 'bg-tertiary/10 text-tertiary border-tertiary/20';
            $rolePill = 'bg-tertiary/10 text-tertiary border-tertiary/20';
            $roleDot = 'bg-tertiary';
            $tier = trim((string)($perms['tier'] ?? 'Tier 4 Policy'));
            $tierSelect = 'Tier 4: Home Inspector (Field Verification Access)';
        }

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
            'tier' => $tier,
            'tier_select' => $tierSelect,
            'email' => $email,
            'department' => $dept,
            'hub' => db_normalize_ph_location($hub) === '' ? $hub : db_normalize_ph_location($hub),
            'security' => $secMethod,
            'security_icon' => stripos($secMethod, 'hardware') !== false ? 'verified_user' : 'lock',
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
