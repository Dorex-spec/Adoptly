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

if (!function_exists('get_logged_in_admin_profile')) {
    /**
     * Resolves the profile details of the currently authenticated administrator.
     * Maps predefined identities such as spmatienzo0210qc@student.fatima.edu.ph -> Sean Matienzo, Super Administration.
     */
    function get_logged_in_admin_profile(): array
    {
        if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
            session_start();
        }

        $rawLogin = trim((string)($_SESSION['admin_raw_login'] ?? $_SESSION['admin_username'] ?? $_SESSION['admin_user'] ?? ''));
        $loginLower = strtolower($rawLogin);

        // Predefined staff catalog
        $predefined = [
            'spmatienzo' => [
                'key' => 'spmatienzo',
                'id' => '#STF-0001',
                'name' => 'Sean Matienzo',
                'role' => 'Super Administration',
                'tier' => 'Tier 1 Policy',
                'tier_select' => 'Tier 1: Super Administration (Root Access)',
                'email' => 'spmatienzo0210qc@student.fatima.edu.ph',
                'department' => 'Executive Administration / System Operations',
                'hub' => 'Austin HQ Command',
                'security' => 'Hardware Key (FIDO2)',
                'security_icon' => 'verified_user',
                'security_class' => 'text-emerald-800 bg-emerald-50 border-emerald-200',
                'phone' => '+1 (512) 892-0210',
                'station' => 'Austin HQ / System Terminal A',
                'initials' => 'SM',
                'avatar_bg' => 'bg-primary text-white border-primary',
                'role_pill' => 'bg-primary/10 text-primary border-primary/20',
                'role_dot' => 'bg-primary',
                'joined' => 'Founding Administrator · Austin Hub',
                'default_last_active' => '5m ago'
            ],
            'aris.thorne' => [
                'key' => 'aris.thorne',
                'id' => '#STF-0841',
                'name' => 'Dr. Aris Thorne, DVM',
                'role' => 'Shelter Admin',
                'tier' => 'Tier 1 Policy',
                'tier_select' => 'Tier 1: Shelter Admin (Full Access)',
                'email' => 'aris.thorne@adoptly.org',
                'department' => 'Clinical Director',
                'hub' => 'Austin Central Clinic',
                'security' => 'Hardware Key',
                'security_icon' => 'verified_user',
                'security_class' => 'text-emerald-800 bg-emerald-50 border-emerald-200',
                'phone' => '+1 (512) 892-3301',
                'station' => 'Austin Central Clinic / Rm 104',
                'initials' => 'AT',
                'avatar_bg' => 'bg-primary/10 text-primary border-primary/20',
                'role_pill' => 'bg-primary/10 text-primary border-primary/20',
                'role_dot' => 'bg-primary',
                'joined' => 'January 2024 · Austin Central',
                'default_last_active' => '5m ago'
            ],
            'maya.lin' => [
                'key' => 'maya.lin',
                'id' => '#STF-1029',
                'name' => 'Maya Lin',
                'full_name' => 'Maya Evelyn Lin',
                'role' => 'Adoption Screener',
                'tier' => 'Tier 2 Policy',
                'tier_select' => 'Tier 2: Adoption Screener (Vetting Access)',
                'email' => 'maya.lin@adoptly.org',
                'department' => 'Adopter Vetting Team',
                'hub' => 'Remote / Austin Hub',
                'security' => 'YubiKey 5C',
                'security_icon' => 'vpn_key',
                'security_class' => 'text-emerald-800 bg-emerald-50 border-emerald-200',
                'phone' => '+1 (512) 892-4410',
                'station' => 'Austin HQ / Remote Hybrid',
                'initials' => 'ML',
                'avatar_bg' => 'bg-amber-100 text-amber-800 border-amber-300',
                'role_pill' => 'bg-amber-50 text-amber-800 border-amber-200',
                'role_dot' => 'bg-amber-600',
                'joined' => 'March 2025 · Austin Hub',
                'default_last_active' => '12m ago'
            ],
            'carlos.mendez' => [
                'key' => 'carlos.mendez',
                'id' => '#STF-2194',
                'name' => 'Carlos Mendez',
                'role' => 'Shelter Caretaker',
                'tier' => 'Tier 3 Policy',
                'tier_select' => 'Tier 3: Shelter Caretaker (Pet & Health Log Access)',
                'email' => 'carlos.mendez@adoptly.org',
                'department' => 'Kennels & Medical Intake',
                'hub' => 'Canine Ward A',
                'security' => 'Authenticator App',
                'security_icon' => 'lock',
                'security_class' => 'text-emerald-800 bg-emerald-50 border-emerald-200',
                'phone' => '+1 (512) 892-5522',
                'station' => 'Canine Ward A / Intake',
                'initials' => 'CM',
                'avatar_bg' => 'bg-emerald-100 text-emerald-800 border-emerald-300',
                'role_pill' => 'bg-emerald-50 text-emerald-800 border-emerald-200',
                'role_dot' => 'bg-emerald-600',
                'joined' => 'August 2024 · Austin Hub',
                'default_last_active' => '34m ago'
            ],
            'elena.rostova' => [
                'key' => 'elena.rostova',
                'id' => '#STF-3012',
                'name' => 'Elena Rostova',
                'role' => 'Home Inspector',
                'tier' => 'Tier 4 Policy',
                'tier_select' => 'Tier 4: Home Inspector (Field Verification Access)',
                'email' => 'elena.rostova@adoptly.org',
                'department' => 'Austin Field Operations',
                'hub' => 'South Austin Route',
                'security' => 'Authenticator App',
                'security_icon' => 'phonelink_lock',
                'security_class' => 'text-emerald-800 bg-emerald-50 border-emerald-200',
                'phone' => '+1 (512) 892-6633',
                'station' => 'Field Route Station / Austin South',
                'initials' => 'ER',
                'avatar_bg' => 'bg-tertiary/10 text-tertiary border-tertiary/20',
                'role_pill' => 'bg-tertiary/10 text-tertiary border-tertiary/20',
                'role_dot' => 'bg-tertiary',
                'joined' => 'November 2024 · Austin Hub',
                'default_last_active' => '2h ago'
            ],
            'sarah.jenkins' => [
                'key' => 'sarah.jenkins',
                'id' => '#STF-4418',
                'name' => 'Sarah Jenkins',
                'role' => 'Adoption Screener',
                'tier' => 'Tier 2 Policy',
                'tier_select' => 'Tier 2: Adoption Screener (Vetting Access)',
                'email' => 's.jenkins@adoptly.org',
                'department' => 'Adoptions Team',
                'hub' => 'Onboarding Phase',
                'security' => 'Setup Pending',
                'security_icon' => 'pending',
                'security_class' => 'text-amber-800 bg-amber-50 border-amber-200',
                'phone' => '+1 (512) 892-7744',
                'station' => 'Austin HQ / Trainee Desk',
                'initials' => 'SJ',
                'avatar_bg' => 'bg-surface-container text-secondary border-outline-variant/30',
                'role_pill' => 'bg-amber-50 text-amber-800 border-amber-200',
                'role_dot' => 'bg-amber-600',
                'joined' => 'October 2025 · Austin Hub',
                'default_last_active' => 'Yesterday'
            ]
        ];

        // Specific mapping checks
        if ($loginLower === '' || $loginLower === 'ops-lead' || $loginLower === 'admin' || strpos($loginLower, 'spmatienzo') !== false || strpos($loginLower, 'matienzo') !== false || strpos($loginLower, 'sean') !== false) {
            return $predefined['spmatienzo'];
        }

        if (strpos($loginLower, 'aris') !== false) {
            return $predefined['aris.thorne'];
        }

        if (strpos($loginLower, 'maya') !== false) {
            return $predefined['maya.lin'];
        }

        if (strpos($loginLower, 'carlos') !== false) {
            return $predefined['carlos.mendez'];
        }

        if (strpos($loginLower, 'elena') !== false) {
            return $predefined['elena.rostova'];
        }

        if (strpos($loginLower, 'jenkins') !== false || strpos($loginLower, 'sarah') !== false) {
            return $predefined['sarah.jenkins'];
        }

        // Custom admin fallback
        $cleanName = ucwords(str_replace(['.', '_', '-'], ' ', (strpos($rawLogin, '@') !== false ? explode('@', $rawLogin)[0] : $rawLogin)));
        $parts = explode(' ', $cleanName);
        $initials = strtoupper(substr($parts[0] ?? 'A', 0, 1) . substr($parts[1] ?? 'U', 0, 1));
        return [
            'key' => 'custom',
            'id' => '#STF-9901',
            'name' => $cleanName,
            'role' => 'Shelter Administrator',
            'tier' => 'Tier 1 Policy',
            'tier_select' => 'Tier 1: Shelter Admin (Full Access)',
            'email' => (strpos($rawLogin, '@') !== false ? $rawLogin : $rawLogin . '@adoptly.org'),
            'department' => 'Operations Command',
            'hub' => 'Austin Central Hub',
            'security' => 'Authenticator App',
            'security_icon' => 'lock',
            'security_class' => 'text-emerald-800 bg-emerald-50 border-emerald-200',
            'phone' => '+1 (512) 892-0000',
            'station' => 'Austin HQ / Admin Terminal',
            'initials' => $initials,
            'avatar_bg' => 'bg-primary/10 text-primary border-primary/20',
            'role_pill' => 'bg-primary/10 text-primary border-primary/20',
            'role_dot' => 'bg-primary',
            'joined' => 'Active Administrator · Austin Hub',
            'default_last_active' => 'Active Now'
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
     * Returns all staff members, dynamically marking the currently logged-in admin as active now.
     */
    function get_all_admin_staff_roster(): array
    {
        $activeProfile = get_logged_in_admin_profile();

        $roster = [
            'spmatienzo' => [
                'key' => 'spmatienzo',
                'id' => '#STF-0001',
                'name' => 'Sean Matienzo',
                'role' => 'Super Administration',
                'tier' => 'Tier 1 Policy',
                'tier_select' => 'Tier 1: Super Administration (Root Access)',
                'email' => 'spmatienzo0210qc@student.fatima.edu.ph',
                'department' => 'Executive Administration / System Operations',
                'hub' => 'Austin HQ Command',
                'security' => 'Hardware Key (FIDO2)',
                'security_icon' => 'verified_user',
                'security_class' => 'text-emerald-800 bg-emerald-50 border-emerald-200',
                'phone' => '+1 (512) 892-0210',
                'station' => 'Austin HQ / System Terminal A',
                'initials' => 'SM',
                'avatar_bg' => 'bg-primary text-white border-primary',
                'role_pill' => 'bg-primary/10 text-primary border-primary/20',
                'role_dot' => 'bg-primary',
                'joined' => 'Founding Administrator · Austin Hub',
                'last_active' => '5m ago'
            ],
            'aris.thorne' => [
                'key' => 'aris.thorne',
                'id' => '#STF-0841',
                'name' => 'Dr. Aris Thorne, DVM',
                'role' => 'Shelter Admin',
                'tier' => 'Tier 1 Policy',
                'tier_select' => 'Tier 1: Shelter Admin (Full Access)',
                'email' => 'aris.thorne@adoptly.org',
                'department' => 'Clinical Director',
                'hub' => 'Austin Central Clinic',
                'security' => 'Hardware Key',
                'security_icon' => 'verified_user',
                'security_class' => 'text-emerald-800 bg-emerald-50 border-emerald-200',
                'phone' => '+1 (512) 892-3301',
                'station' => 'Austin Central Clinic / Rm 104',
                'initials' => 'AT',
                'avatar_bg' => 'bg-primary/10 text-primary border-primary/20',
                'role_pill' => 'bg-primary/10 text-primary border-primary/20',
                'role_dot' => 'bg-primary',
                'joined' => 'January 2024 · Austin Central',
                'last_active' => '5m ago'
            ],
            'maya.lin' => [
                'key' => 'maya.lin',
                'id' => '#STF-1029',
                'name' => 'Maya Lin',
                'full_name' => 'Maya Evelyn Lin',
                'role' => 'Adoption Screener',
                'tier' => 'Tier 2 Policy',
                'tier_select' => 'Tier 2: Adoption Screener (Vetting Access)',
                'email' => 'maya.lin@adoptly.org',
                'department' => 'Adopter Vetting Team',
                'hub' => 'Remote / Austin Hub',
                'security' => 'YubiKey 5C',
                'security_icon' => 'vpn_key',
                'security_class' => 'text-emerald-800 bg-emerald-50 border-emerald-200',
                'phone' => '+1 (512) 892-4410',
                'station' => 'Austin HQ / Remote Hybrid',
                'initials' => 'ML',
                'avatar_bg' => 'bg-amber-100 text-amber-800 border-amber-300',
                'role_pill' => 'bg-amber-50 text-amber-800 border-amber-200',
                'role_dot' => 'bg-amber-600',
                'joined' => 'March 2025 · Austin Hub',
                'last_active' => '12m ago'
            ],
            'carlos.mendez' => [
                'key' => 'carlos.mendez',
                'id' => '#STF-2194',
                'name' => 'Carlos Mendez',
                'role' => 'Shelter Caretaker',
                'tier' => 'Tier 3 Policy',
                'tier_select' => 'Tier 3: Shelter Caretaker (Pet & Health Log Access)',
                'email' => 'carlos.mendez@adoptly.org',
                'department' => 'Kennels & Medical Intake',
                'hub' => 'Canine Ward A',
                'security' => 'Authenticator App',
                'security_icon' => 'lock',
                'security_class' => 'text-emerald-800 bg-emerald-50 border-emerald-200',
                'phone' => '+1 (512) 892-5522',
                'station' => 'Canine Ward A / Intake',
                'initials' => 'CM',
                'avatar_bg' => 'bg-emerald-100 text-emerald-800 border-emerald-300',
                'role_pill' => 'bg-emerald-50 text-emerald-800 border-emerald-200',
                'role_dot' => 'bg-emerald-600',
                'joined' => 'August 2024 · Austin Hub',
                'last_active' => '34m ago'
            ],
            'elena.rostova' => [
                'key' => 'elena.rostova',
                'id' => '#STF-3012',
                'name' => 'Elena Rostova',
                'role' => 'Home Inspector',
                'tier' => 'Tier 4 Policy',
                'tier_select' => 'Tier 4: Home Inspector (Field Verification Access)',
                'email' => 'elena.rostova@adoptly.org',
                'department' => 'Austin Field Operations',
                'hub' => 'South Austin Route',
                'security' => 'Authenticator App',
                'security_icon' => 'phonelink_lock',
                'security_class' => 'text-emerald-800 bg-emerald-50 border-emerald-200',
                'phone' => '+1 (512) 892-6633',
                'station' => 'Field Route Station / Austin South',
                'initials' => 'ER',
                'avatar_bg' => 'bg-tertiary/10 text-tertiary border-tertiary/20',
                'role_pill' => 'bg-tertiary/10 text-tertiary border-tertiary/20',
                'role_dot' => 'bg-tertiary',
                'joined' => 'November 2024 · Austin Hub',
                'last_active' => '2h ago'
            ],
            'sarah.jenkins' => [
                'key' => 'sarah.jenkins',
                'id' => '#STF-4418',
                'name' => 'Sarah Jenkins',
                'role' => 'Adoption Screener',
                'tier' => 'Tier 2 Policy',
                'tier_select' => 'Tier 2: Adoption Screener (Vetting Access)',
                'email' => 's.jenkins@adoptly.org',
                'department' => 'Adoptions Team',
                'hub' => 'Onboarding Phase',
                'security' => 'Setup Pending',
                'security_icon' => 'pending',
                'security_class' => 'text-amber-800 bg-amber-50 border-amber-200',
                'phone' => '+1 (512) 892-7744',
                'station' => 'Austin HQ / Trainee Desk',
                'initials' => 'SJ',
                'avatar_bg' => 'bg-surface-container text-secondary border-outline-variant/30',
                'role_pill' => 'bg-amber-50 text-amber-800 border-amber-200',
                'role_dot' => 'bg-amber-600',
                'joined' => 'October 2025 · Austin Hub',
                'last_active' => 'Yesterday'
            ]
        ];

        // If active admin is custom, prepend them to the roster
        if (!isset($roster[$activeProfile['key']])) {
            $roster = array_merge([$activeProfile['key'] => $activeProfile], $roster);
        }

        // Set active flag and label
        foreach ($roster as $k => &$item) {
            $isCur = ($item['id'] === $activeProfile['id'] || strtolower($item['email']) === strtolower($activeProfile['email']));
            $item['is_active_now'] = $isCur;
            if ($isCur) {
                $item['last_active'] = 'Active Now';
            }
        }
        unset($item);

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
