<?php 
header('Content-Type: text/html; charset=UTF-8'); 
require_once __DIR__ . '/admin_helpers.php';
admin_require_login();
admin_require_permission('staff_management', 'Provision New Staff Account');

$provisionError = '';

// Compute dynamic next sequential staff code & active Tier 1 reporting supervisors
$allStaffForProvision = function_exists('db_get_staff_accounts') ? db_get_staff_accounts() : [];
$maxStaffId = 0;
foreach ($allStaffForProvision as $stRow) {
    $sid = (int)($stRow['id'] ?? 0);
    if ($sid > $maxStaffId) {
        $maxStaffId = $sid;
    }
}
$defaultStaffCode = '#STF-' . str_pad((string)($maxStaffId + 1), 4, '0', STR_PAD_LEFT);

$tier1Supervisors = [];
$verifiedStaffRows = function_exists('db_get_verified_staff_accounts') ? db_get_verified_staff_accounts() : [];
foreach ($verifiedStaffRows as $vsRow) {
    $norm = admin_normalize_role_tier((string)($vsRow['role_level'] ?? ''));
    if ((int)$norm['tier_num'] === 1) {
        $supLabel = trim((string)($vsRow['full_name'] ?? 'Shelter Admin')) . ' - ' . trim((string)($vsRow['role_level'] ?? 'Shelter Admin'));
        $tier1Supervisors[] = $supLabel;
    }
}
if (empty($tier1Supervisors)) {
    $curAdminProf = get_logged_in_admin_profile();
    $tier1Supervisors[] = trim((string)($curAdminProf['name'] ?? 'Sean Matienzo')) . ' - ' . trim((string)($curAdminProf['role'] ?? 'Super Admin'));
}

$formFirst = trim((string)($_POST['first_name'] ?? ''));
$formLast = trim((string)($_POST['last_name'] ?? ''));
$formEmail = strtolower(trim((string)($_POST['email'] ?? '')));
$formPhone = trim((string)($_POST['phone'] ?? '+63 917 555 0100'));
$formDept = trim((string)($_POST['department'] ?? 'Adoptions & Vetting'));
$formHub = trim((string)($_POST['shelter_hub'] ?? 'Quezon City Central Shelter (#HUB-PH-QC)'));
$formEmployment = trim((string)($_POST['employment_type'] ?? 'Full-Time Regular Staff'));
$formSupervisor = trim((string)($_POST['supervisor'] ?? $tier1Supervisors[0]));
$formTier = (int)($_POST['rbac_tier'] ?? 2);
if (!in_array($formTier, [1, 2, 3, 4], true)) {
    $formTier = 2;
}
$formStaffCode = trim((string)($_POST['staff_code'] ?? $defaultStaffCode));
if ($formStaffCode === '') {
    $formStaffCode = $defaultStaffCode;
}
$formPassword = trim((string)($_POST['initial_password'] ?? 'adoptly2026'));
$formWelcomeNote = isset($_POST['welcome_note'])
    ? trim((string)$_POST['welcome_note'])
    : 'Welcome to the Adoptly PH team! Please sign in with your @adoptly.ph work email and update your security credentials before reviewing applicant queues.';
$formPermFlagsPosted = ($_SERVER['REQUEST_METHOD'] === 'POST')
    ? array_values(array_map('strval', (array)($_POST['perm_flags'] ?? [])))
    : null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullName = trim($formFirst . ' ' . $formLast);
    $derivedUsername = $formEmail !== '' ? preg_replace('/[^a-z0-9._-]/', '', explode('@', $formEmail)[0]) : '';
    if ($formFirst === '' || $formLast === '' || $formEmail === '' || !filter_var($formEmail, FILTER_VALIDATE_EMAIL)) {
        $provisionError = 'Please provide a valid staff first name, last name, and work email address.';
    } elseif (strlen($formPassword) < 6) {
        $provisionError = 'Temporary login password must be at least 6 characters long.';
    } elseif (db_get_staff_by_identifier($formEmail) !== null || ($derivedUsername !== '' && db_get_staff_by_identifier($derivedUsername) !== null)) {
        $provisionError = 'A staff account with that work email or username already exists. Please use a unique work email address.';
    } else {
        $tierRoleMap = [
            1 => ['role' => 'Shelter Admin', 'tier' => 'Tier 1 Policy'],
            2 => ['role' => 'Adoption Screener', 'tier' => 'Tier 2 Policy'],
            3 => ['role' => 'Shelter Caretaker', 'tier' => 'Tier 3 Policy'],
            4 => ['role' => 'Home Inspector', 'tier' => 'Tier 4 Policy'],
        ];
        $chosen = $tierRoleMap[$formTier] ?? $tierRoleMap[2];
        $tierMeta = admin_normalize_role_tier($chosen['role']);
        $rawFlags = array_values(array_map('strval', (array)($_POST['perm_flags'] ?? [])));
        $validFlagKeys = array_keys(admin_get_permission_catalog());
        $sanitizedFlags = array_values(array_diff(array_intersect($validFlagKeys, $rawFlags), $tierMeta['locked_flags']));

        $staffCode = $formStaffCode !== '' ? $formStaffCode : $defaultStaffCode;
        $perms = [
            'tier' => $tierMeta['tier_label'],
            'department' => $formDept,
            'staff_code' => $staffCode,
            'employment_type' => $formEmployment !== '' ? $formEmployment : 'Full-Time Regular Staff',
            'supervisor' => $formSupervisor !== '' ? $formSupervisor : $tier1Supervisors[0],
            'flags' => $sanitizedFlags,
            'flags_configured' => true,
            'security_method' => 'Authenticator App',
            'session_timeout_min' => (int)$tierMeta['default_timeout'],
            'ip_boundary' => 'Quezon City HQ (PH-MNL-QC LAN)',
            'welcome_note' => $formWelcomeNote,
            'provisioned_by' => get_current_admin_name(),
        ];
        $savedId = db_save_staff_account([
            'create_only' => true,
            'username' => $derivedUsername,
            'full_name' => $fullName,
            'email' => $formEmail,
            'phone' => $formPhone !== '' ? $formPhone : '+63 917 555 0100',
            'role_level' => $chosen['role'],
            'shelter_hub' => preg_replace('/\s*\(#HUB-[^)]+\)/', '', $formHub) ?: 'Quezon City Shelter HQ',
            'status' => 'active',
            'password' => $formPassword,
            'permissions_json' => $perms,
        ]);
        if ($savedId) {
            if (function_exists('db_log_staff_audit')) {
                $actor = get_logged_in_admin_profile();
                db_log_staff_audit([
                    'staff_id' => (int)$savedId,
                    'staff_email' => $formEmail,
                    'staff_name' => $fullName,
                    'action_type' => 'account_provisioned',
                    'target_ref' => $staffCode,
                    'summary' => "Provisioned {$fullName} as {$chosen['role']} ({$tierMeta['tier_label']})",
                    'actor_name' => $actor['name'],
                    'actor_email' => $actor['email'],
                ]);
            }
            $inspectKey = strtolower(explode('@', $formEmail)[0]);
            header('Location: STAFF_ACCESS_AND_ROLE_PERMISSION.php?inspect=' . urlencode($inspectKey) . '&notice=provisioned');
            exit;
        }
        $provisionError = 'Could not save staff account. That email or username may already be registered.';
    }
}
$alertBadgeCount = function_exists('get_admin_alert_badge_count') ? get_admin_alert_badge_count() : 0;
?>
<!DOCTYPE html>

<html lang="en" style=""><head><meta charset="utf-8"/><meta content="width=device-width, initial-scale=1.0" name="viewport"/><link href="../assets/vendor/fonts/fonts.css" rel="stylesheet"/><link href="../assets/vendor/fonts/fonts.css" rel="stylesheet"/><link href="../assets/vendor/fonts/material-symbols.css" rel="stylesheet"/>
<link href="../assets/vendor/fonts/material-symbols.css" rel="stylesheet"/><style>@layer base{html,body{margin:0;padding:0;}body{overscroll-behavior:none;}main>:first-child{margin-top:0!important;}main>:last-child{margin-bottom:0!important;}}::-webkit-scrollbar{display:none;}</style><script src="../assets/vendor/tailwindcss.js"></script><script id="tailwind-config">tailwind.config = {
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
  }</script><style id="brand-style-overrides">body, input, button, select, textarea, span, p, div, a, label, h1, h2, h3, h4, h5, h6 { font-family: 'Poppins', sans-serif !important; } .material-symbols-outlined { font-family: 'Material Symbols Outlined' !important; } body, main { background-color: #F2F2F2 !important; } aside, header { background-color: #FFFFFF !important; border-color: #E5E5E5 !important; } .bg-background { background-color: #F2F2F2 !important; } .bg-surface-container-lowest, .bg-surface-container-low, .bg-surface { background-color: #FFFFFF !important; } .border-surface-container-high, .border-surface-container-low, .border-outline-variant\/20, .border-outline-variant\/30, .border-outline-variant\/40, .border-outline-variant\/50 { border-color: #E5E5E5 !important; } .text-on-surface, .text-on-surface-variant { color: #1F1F1F !important; } .bg-primary, .hover\:bg-primary-container:hover { background-color: #E05A4F !important; } .text-primary, .hover\:text-primary:hover { color: #E05A4F !important; } .border-primary { border-color: #E05A4F !important; } .bg-primary-fixed { background-color: #FFE1DD !important; } .text-on-primary-fixed { color: #E05A4F !important; } .accent-primary { accent-color: #E05A4F !important; } .bg-\[\#10b981\] { background-color: #4CAF50 !important; } .bg-error { background-color: #E53935 !important; color: #FFFFFF !important; } .bg-error-container { background-color: #FFEBEE !important; color: #B71C1C !important; }</style></head><body class="bg-background font-body-md text-body-md text-on-surface antialiased"><?php require __DIR__ . '/admin_sidebar.php'; ?><div class="pl-64"><header class="fixed top-0 left-64 right-0 h-14 bg-surface-container-lowest border-b border-outline-variant/30 z-40 px-gutter-desktop flex items-center justify-between"><div class="flex items-center gap-space-sm"><a href="v1_dashboard.php" class="font-label-sm text-label-sm text-secondary uppercase font-semibold hover:text-primary">Admin Portal</a><span class="material-symbols-outlined text-[14px] text-secondary">chevron_right</span><a href="STAFF_ACCESS_AND_ROLE_PERMISSION.php" class="font-label-sm text-label-sm text-secondary uppercase font-semibold hover:text-primary">Staff Access</a><span class="material-symbols-outlined text-[14px] text-secondary">chevron_right</span><span class="font-label-sm text-label-sm text-on-surface font-bold">Provision New Staff Account</span></div><div class="flex items-center gap-space-lg"><form action="ADOPTION_REVIEW_V1.php" method="GET" class="relative flex items-center"><span class="material-symbols-outlined absolute left-2.5 text-[18px] text-secondary">search</span><input name="search" class="w-80 h-[34px] pl-9 pr-12 rounded bg-surface border border-outline-variant/40 font-body-sm text-body-sm text-on-surface placeholder:text-secondary focus:outline-none focus:border-primary" placeholder="Search pets, applications, users..." type="text"/><div class="absolute right-2.5 px-1 py-0.2 rounded border border-outline-variant/40 bg-surface-container font-code-num text-[10px] text-secondary select-none">⌘K</div></form><div class="flex items-center gap-space-xs"><button onclick="window.location.href='alert_notif.php'" class="relative p-1.5 rounded hover:bg-surface-container-high text-on-surface-variant transition-colors" title="Notifications" type="button"><span class="material-symbols-outlined text-[20px]">notifications</span><?php if ($alertBadgeCount > 0): ?><span class="absolute top-1 right-1 w-4 h-4 bg-primary text-on-primary font-code-num text-[10px] font-bold rounded-full flex items-center justify-center leading-none"><?= (int)$alertBadgeCount ?></span><?php endif; ?></button><button onclick="window.location.href='alert_notif.php'" class="p-1.5 rounded hover:bg-surface-container-high text-on-surface-variant transition-colors" title="Help &amp; Support" type="button"><span class="material-symbols-outlined text-[20px]">help</span></button></div><div class="h-6 w-px bg-outline-variant/30"></div><div onclick="window.location.href='STAFF_ACCESS_AND_ROLE_PERMISSION.php'" class="flex items-center gap-space-sm pl-space-xs cursor-pointer select-none" title="Staff Access Settings"><div class="w-8 h-8 rounded-full bg-primary flex items-center justify-center"><span class="material-symbols-outlined text-on-primary text-[18px]">person</span></div><div class="flex flex-col"><span class="font-label-md text-label-md text-on-surface font-semibold leading-tight"><?= htmlspecialchars(get_current_admin_name()) ?></span><span class="font-label-sm text-label-sm text-secondary leading-tight"><?= htmlspecialchars(get_current_admin_role()) ?></span></div><span class="material-symbols-outlined text-[16px] text-secondary">arrow_drop_down</span></div></div></header><main class="w-full pt-14 px-gutter-desktop pb-margin-desktop bg-background min-h-screen"><div class="flex flex-col w-full">
<!-- Top Auxiliary Action / Sub-Header Breadcrumb Bar -->
<div class="flex flex-wrap items-center justify-between gap-space-md pb-space-lg mb-space-lg border-b border-surface-container-high">
<div class="flex flex-col gap-1">
<div class="flex items-center gap-space-xs text-secondary font-label-sm uppercase tracking-wider">
<a href="v1_dashboard.php" class="hover:text-primary transition-colors">Admin Portal</a>
<span class="material-symbols-outlined text-[14px]">chevron_right</span>
<span class="">User &amp; Partner Management</span>
<span class="material-symbols-outlined text-[14px]">chevron_right</span>
<a class="hover:text-primary transition-colors" href="STAFF_ACCESS_AND_ROLE_PERMISSION.php">Staff Access</a>
<span class="material-symbols-outlined text-[14px]">chevron_right</span>
<span class="text-on-surface font-semibold">Invite New Staff Member</span>
</div>
<div class="flex items-center gap-space-sm mt-1">
<a class="inline-flex items-center gap-1.5 px-space-sm py-1 rounded bg-surface-container-low hover:bg-surface-container text-on-surface-variant font-label-md transition-colors" href="STAFF_ACCESS_AND_ROLE_PERMISSION.php">
<span class="material-symbols-outlined text-[16px]">arrow_back</span>
<span class="">Back to Staff Roster</span>
</a>
<div class="h-4 w-px bg-outline-variant/40"></div>
<span class="font-headline-lg text-headline-lg text-on-surface tracking-tight">Provision New Staff Account</span>
<span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded bg-surface-container text-secondary font-label-sm">
<span class="w-1.5 h-1.5 rounded-full bg-secondary"></span>
          Draft Onboarding Invitation
        </span>
</div>
</div>
<!-- Top Action Buttons -->
<div class="flex items-center gap-space-sm">
<button onclick="window.location.href='STAFF_ACCESS_AND_ROLE_PERMISSION.php'" class="px-space-md py-1.5 rounded bg-surface-container hover:bg-surface-container-high text-secondary hover:text-on-surface font-label-md font-semibold transition-colors flex items-center gap-1.5" type="button">
<span class="material-symbols-outlined text-[16px]">delete</span>
        Discard Draft
      </button>
<button onclick="document.getElementById('btnSubmitInvite')?.click()" class="px-space-lg py-1.5 rounded bg-primary text-on-primary hover:bg-primary-container font-label-md font-semibold transition-all shadow-sm flex items-center gap-1.5" type="button">
<span class="material-symbols-outlined text-[18px]">forward_to_inbox</span>
<span class="">Send Onboarding Invitation &amp; Provision</span>
</button>
</div>
</div>
<?php if ($provisionError !== ''): ?>
<div class="mb-4 p-3.5 rounded-lg bg-[#FFEBEE] text-[#B71C1C] border border-[#EF9A9A] text-xs font-semibold flex items-center gap-2"><span class="material-symbols-outlined text-[18px]">error</span><span><?= htmlspecialchars($provisionError) ?></span></div>
<?php endif; ?>
<!-- Main Split Content Grid -->
<form method="POST" action="Provision_New_Staff_Account_V1.php" id="provisionStaffForm">
<input type="hidden" name="staff_code" id="inputStaffCode" value="<?= htmlspecialchars($formStaffCode) ?>">
<input type="hidden" name="rbac_tier" id="inputRbacTier" value="<?= (int)$formTier ?>">
<div class="grid grid-cols-1 lg:grid-cols-12 gap-gutter-desktop items-start">
<!-- LEFT COLUMN: Primary Forms (~68% width -> 8 cols) -->
<div class="lg:col-span-8 flex flex-col gap-space-xl">
<!-- SECTION 1: Staff Identity & Operational Assignment -->
<div class="bg-surface-container-lowest rounded-xl p-space-lg shadow-sm border border-surface-container-high">
<div class="flex items-center justify-between pb-space-md border-b border-surface-container-low mb-space-md">
<div class="flex items-center gap-space-sm">
<div class="w-7 h-7 rounded bg-surface-container-low text-primary flex items-center justify-center">
<span class="material-symbols-outlined text-[18px]">badge</span>
</div>
<div class="flex flex-col">
<span class="font-headline-sm text-headline-sm text-on-surface">Staff Identity &amp; Contact Information</span>
<span class="font-body-sm text-body-sm text-secondary">Operational demographic profile, Philippine facility allocation, and internal directory listing.</span>
</div>
</div>
<span class="font-label-sm text-label-sm text-secondary uppercase tracking-widest font-mono">Sec 01 / 04</span>
</div>
<div class="grid grid-cols-1 sm:grid-cols-2 gap-space-md">
<!-- Legal First Name -->
<div class="flex flex-col gap-1.5">
<label class="font-label-md text-label-md text-on-surface flex items-center gap-1">
              Legal First Name <span class="text-primary">*</span>
</label>
<input name="first_name" required="" class="w-full h-[34px] px-2.5 rounded bg-surface border border-outline-variant/50 font-body-sm text-body-sm text-on-surface focus:outline-none focus:border-primary" id="inputFirstName" placeholder="e.g. Camille" type="text" value="<?= htmlspecialchars($formFirst) ?>"/>
</div>
<!-- Legal Last Name -->
<div class="flex flex-col gap-1.5">
<label class="font-label-md text-label-md text-on-surface flex items-center gap-1">
              Legal Last Name <span class="text-primary">*</span>
</label>
<input name="last_name" required="" class="w-full h-[34px] px-2.5 rounded bg-surface border border-outline-variant/50 font-body-sm text-body-sm text-on-surface focus:outline-none focus:border-primary" id="inputLastName" placeholder="e.g. Santos" type="text" value="<?= htmlspecialchars($formLast) ?>"/>
</div>
<!-- Work Email Address -->
<div class="flex flex-col gap-1.5 sm:col-span-2">
<label class="font-label-md text-label-md text-on-surface flex items-center justify-between">
<span class="flex items-center gap-1">Work Email Address (Adoptly PH Login) <span class="text-primary">*</span></span>
<span class="inline-flex items-center gap-1 text-[11px] font-label-sm text-secondary font-mono">
<span class="material-symbols-outlined text-[12px] text-tertiary">lock</span> Domain Lock: @adoptly.ph
              </span>
</label>
<div class="relative flex items-center">
<span class="material-symbols-outlined absolute left-2.5 text-[18px] text-secondary">mail</span>
<input name="email" required="" class="w-full h-[34px] pl-9 pr-36 rounded bg-surface border border-outline-variant/50 font-body-sm text-body-sm text-on-surface focus:outline-none focus:border-primary" id="inputEmail" placeholder="username@adoptly.ph" type="email" value="<?= htmlspecialchars($formEmail) ?>"/>
<span class="absolute right-2 px-2 py-0.5 rounded bg-surface-container font-code-num text-code-num text-secondary">Adoptly PH Portal</span>
</div>
</div>
<!-- Personal Phone & Internal Ext -->
<div class="flex flex-col gap-1.5">
<label class="font-label-md text-label-md text-on-surface flex items-center gap-1">
              Mobile Contact Phone (+63 PH) <span class="text-primary">*</span>
</label>
<div class="relative flex items-center">
<span class="material-symbols-outlined absolute left-2.5 text-[18px] text-secondary">smartphone</span>
<input name="phone" class="w-full h-[34px] pl-9 pr-2.5 rounded bg-surface border border-outline-variant/50 font-body-sm text-body-sm text-on-surface focus:outline-none focus:border-primary" placeholder="+63 917 555 0100" type="tel" value="<?= htmlspecialchars($formPhone) ?>"/>
</div>
</div>
<!-- Initial Temporary Password -->
<div class="flex flex-col gap-1.5">
<label class="font-label-md text-label-md text-on-surface flex items-center justify-between">
<span>Temporary Login Password <span class="text-primary">*</span></span>
<span class="text-[11px] font-label-sm text-secondary">Hashed in DB</span>
</label>
<input name="initial_password" class="w-full h-[34px] px-2.5 rounded bg-surface border border-outline-variant/50 font-code-num text-code-num text-on-surface focus:outline-none focus:border-primary" placeholder="Minimum 6 chars" type="text" value="<?= htmlspecialchars($formPassword) ?>"/>
</div>
<!-- Employee ID with Regenerator -->
<div class="flex flex-col gap-1.5">
<label class="font-label-md text-label-md text-on-surface flex items-center justify-between">
<span class="">Employee System ID</span>
<span class="text-[11px] font-label-sm text-secondary">Auto-Sequenced</span>
</label>
<div class="flex items-center gap-1.5">
<div class="flex-1 h-[34px] px-2.5 rounded bg-surface-container-low flex items-center justify-between border border-outline-variant/30">
<span class="font-code-num text-code-num text-on-surface font-semibold" id="stf-id-val"><?= htmlspecialchars($formStaffCode) ?></span>
<span class="inline-flex items-center px-1.5 py-0.2 rounded bg-surface-container font-code-num text-[10px] text-secondary">Active Ledger</span>
</div>
<button onclick="var nid='#STF-'+Math.floor(1000+Math.random()*9000); document.getElementById('stf-id-val').textContent=nid; document.getElementById('inputStaffCode').value=nid; if(document.getElementById('summaryCode')) document.getElementById('summaryCode').textContent=nid;" class="h-[34px] px-2 rounded bg-surface border border-outline-variant/50 hover:bg-surface-container text-secondary hover:text-on-surface transition-colors flex items-center justify-center cursor-pointer" title="Regenerate ID" type="button">
<span class="material-symbols-outlined text-[16px]">autorenew</span>
</button>
</div>
</div>
<!-- Department / Functional Unit -->
<div class="flex flex-col gap-1.5">
<label class="font-label-md text-label-md text-on-surface flex items-center gap-1">
              Department / Functional Unit <span class="text-primary">*</span>
</label>
<select name="department" class="w-full h-[34px] px-2 rounded bg-surface border border-outline-variant/50 font-body-sm text-body-sm text-on-surface focus:outline-none focus:border-primary" id="selectDept">
<?php foreach ([
    'Adoptions & Vetting' => 'Adoptions & Vetting Pipeline',
    'Animal Health & Intake' => 'Animal Health & Clinical Intake',
    'Operations & Shelter Management' => 'Operations & Shelter Management',
    'Field Welfare & Inspections' => 'Field Welfare & Home Inspections',
] as $deptVal => $deptLabel): ?>
<option value="<?= htmlspecialchars($deptVal) ?>" <?= ($formDept === $deptVal) ? 'selected' : '' ?>><?= htmlspecialchars($deptLabel) ?></option>
<?php endforeach; ?>
</select>
</div>
<!-- Primary Facility Hub -->
<div class="flex flex-col gap-1.5">
<label class="font-label-md text-label-md text-on-surface flex items-center gap-1">
              Primary Facility / Regional Hub <span class="text-primary">*</span>
</label>
<select name="shelter_hub" class="w-full h-[34px] px-2 rounded bg-surface border border-outline-variant/50 font-body-sm text-body-sm text-on-surface focus:outline-none focus:border-primary" id="selectFacility">
<?php foreach ([
    'Quezon City Central Shelter (#HUB-PH-QC)' => 'Quezon City Central Shelter (#HUB-PH-QC)',
    'Makati Companion Clinic (#HUB-PH-MKT)' => 'Makati Companion Clinic (#HUB-PH-MKT)',
    'Cebu City Regional Hub (#HUB-PH-CEB)' => 'Cebu City Regional Hub (#HUB-PH-CEB)',
    'Davao City Intake Annex (#HUB-PH-DVO)' => 'Davao City Intake Annex (#HUB-PH-DVO)',
    'Remote / Field Inspector Unit' => 'Remote / Field Inspector Unit (NCR & Luzon)',
] as $hubVal => $hubLabel): ?>
<option value="<?= htmlspecialchars($hubVal) ?>" <?= ($formHub === $hubVal) ? 'selected' : '' ?>><?= htmlspecialchars($hubLabel) ?></option>
<?php endforeach; ?>
</select>
</div>
<!-- Employment Classification -->
<div class="flex flex-col gap-1.5">
<label class="font-label-md text-label-md text-on-surface">Employment Classification</label>
<select name="employment_type" class="w-full h-[34px] px-2 rounded bg-surface border border-outline-variant/50 font-body-sm text-body-sm text-on-surface focus:outline-none focus:border-primary">
<?php foreach ([
    'Full-Time Regular Staff',
    'Part-Time Specialist',
    'Certified Volunteer Screener',
    'External Vet Contractor',
] as $empOpt): ?>
<option value="<?= htmlspecialchars($empOpt) ?>" <?= ($formEmployment === $empOpt) ? 'selected' : '' ?>><?= htmlspecialchars($empOpt) ?></option>
<?php endforeach; ?>
</select>
</div>
<!-- Direct Supervisor -->
<div class="flex flex-col gap-1.5 sm:col-span-2">
<label class="font-label-md text-label-md text-on-surface">Reporting Supervisor (Active Tier 1 Admin)</label>
<select name="supervisor" id="selectSupervisor" class="w-full h-[34px] px-2 rounded bg-surface border border-outline-variant/50 font-body-sm text-body-sm text-on-surface focus:outline-none focus:border-primary">
<?php foreach ($tier1Supervisors as $supOpt): ?>
<option value="<?= htmlspecialchars($supOpt) ?>" <?= ($formSupervisor === $supOpt) ? 'selected' : '' ?>><?= htmlspecialchars($supOpt) ?></option>
<?php endforeach; ?>
</select>
</div>
</div>
</div>
<!-- SECTION 2: Role-Based Access Control (RBAC) Tier Selection -->
<div class="bg-surface-container-lowest rounded-xl p-space-lg shadow-sm border border-surface-container-high">
<div class="flex items-center justify-between pb-space-md border-b border-surface-container-low mb-space-md">
<div class="flex items-center gap-space-sm">
<div class="w-7 h-7 rounded bg-surface-container-low text-primary flex items-center justify-center">
<span class="material-symbols-outlined text-[18px]">shield_person</span>
</div>
<div class="flex flex-col">
<span class="font-headline-sm text-headline-sm text-on-surface">Privilege Tier &amp; Role-Based Access Control (RBAC)</span>
<span class="font-body-sm text-body-sm text-secondary">Assign global boundary permissions. This defines menu visibility and data mutation limits.</span>
</div>
</div>
<span class="font-label-sm text-label-sm text-secondary uppercase tracking-widest font-mono">Sec 02 / 04</span>
</div>
<!-- 4-Card Selector Grid -->
<div class="grid grid-cols-1 sm:grid-cols-2 gap-space-md" id="roleTierSelector">
<!-- Tier 1: Shelter Admin -->
<div class="tier-card p-space-md rounded-lg border-2 border-surface-container-high hover:border-outline-variant cursor-pointer transition-all bg-surface flex flex-col justify-between gap-space-sm" data-tier="1">
<div class="flex flex-col gap-1">
<div class="flex items-center justify-between">
<span class="font-label-sm font-semibold uppercase tracking-wider text-secondary">Tier 01</span>
<span class="px-2 py-0.5 rounded font-label-sm font-bold bg-primary-fixed text-on-primary-fixed">Full Access</span>
</div>
<div class="flex items-center gap-2 mt-1">
<span class="material-symbols-outlined text-[20px] text-primary">admin_panel_settings</span>
<span class="font-headline-sm text-headline-sm text-on-surface">Shelter Admin</span>
</div>
<p class="font-body-sm text-body-sm text-secondary mt-1">Complete governance across facility roster, adoption legal deeds, financial accounts, and intake archives.</p>
</div>
<div class="pt-2 border-t border-surface-container-high flex items-center justify-between">
<span class="font-label-sm text-[11px] text-primary flex items-center gap-1">
<span class="material-symbols-outlined text-[14px]">warning</span> Requires Super Admin Sign-off
              </span>
<span class="tier-indicator w-4 h-4 rounded-full border border-secondary flex items-center justify-center">
<span class="w-2 h-2 rounded-full hidden"></span>
</span>
</div>
</div>
<!-- Tier 2: Adoption Screener (Default Active) -->
<div class="tier-card p-space-md rounded-lg border-2 bg-surface-container-lowest cursor-pointer transition-all flex flex-col justify-between gap-space-sm border-surface-container-high" data-tier="2">
<div class="flex flex-col gap-1">
<div class="flex items-center justify-between">
<span class="font-label-sm font-semibold uppercase tracking-wider text-primary">Tier 02 · Recommended</span>
<span class="px-2 py-0.5 rounded font-label-sm font-bold bg-[#fef3c7] text-[#92400e]">Vetting Access</span>
</div>
<div class="flex items-center gap-2 mt-1">
<span class="material-symbols-outlined text-[20px] text-[#b45309]">rule</span>
<span class="font-headline-sm text-headline-sm text-on-surface">Adoption Screener</span>
</div>
<p class="font-body-sm text-body-sm text-secondary mt-1">Application triage, applicant identity verification, landlord approvals, interview management, and contract queuing.</p>
</div>
<div class="pt-2 border-t border-surface-container-high flex items-center justify-between">
<span class="font-label-sm text-[11px] text-secondary">Optimal for Intake &amp; Match Coordinators</span>
<span class="tier-indicator w-4 h-4 rounded-full border-2 flex items-center justify-center border-secondary">
<span class="w-2 h-2 rounded-full bg-primary block hidden"></span>
</span>
</div>
</div>
<!-- Tier 3: Shelter Caretaker -->
<div class="tier-card p-space-md rounded-lg border-2 border-surface-container-high hover:border-outline-variant cursor-pointer transition-all bg-surface flex flex-col justify-between gap-space-sm" data-tier="3">
<div class="flex flex-col gap-1">
<div class="flex items-center justify-between">
<span class="font-label-sm font-semibold uppercase tracking-wider text-secondary">Tier 03</span>
<span class="px-2 py-0.5 rounded font-label-sm font-bold bg-[#d1fae5] text-[#065f46]">Clinical &amp; Pet Care</span>
</div>
<div class="flex items-center gap-2 mt-1">
<span class="material-symbols-outlined text-[20px] text-[#047857]">vaccines</span>
<span class="font-headline-sm text-headline-sm text-on-surface">Shelter Caretaker</span>
</div>
<p class="font-body-sm text-body-sm text-secondary mt-1">Kennel assignment, vaccination logging, daily wellness logs, microchip tracking, and photo gallery uploads.</p>
</div>
<div class="pt-2 border-t border-surface-container-high flex items-center justify-between">
<span class="font-label-sm text-[11px] text-secondary">Direct Animal Care Personnel</span>
<span class="tier-indicator w-4 h-4 rounded-full border border-secondary flex items-center justify-center">
<span class="w-2 h-2 rounded-full hidden"></span>
</span>
</div>
</div>
<!-- Tier 4: Home Inspector -->
<div class="tier-card p-space-md rounded-lg border-2 border-surface-container-high hover:border-outline-variant cursor-pointer transition-all bg-surface flex flex-col justify-between gap-space-sm" data-tier="4"><div class="flex flex-col gap-1"><div class="flex items-center justify-between"><span class="font-label-sm font-semibold uppercase tracking-wider text-secondary">Tier 04</span><span class="px-2 py-0.5 rounded font-label-sm font-bold bg-[#e0f2fe] text-[#075985]">Field Verification</span></div><div class="flex items-center gap-2 mt-1"><span class="material-symbols-outlined text-[20px] text-tertiary">fact_check</span><span class="font-headline-sm text-headline-sm text-on-surface">Home Inspector</span></div><p class="font-body-sm text-body-sm text-secondary mt-1">Conduct residence perimeter checks &amp; virtual meet &amp; greet assessments, verify IDs, and record household evaluation outcomes.</p></div><div class="pt-2 border-t border-surface-container-high flex items-center justify-between"><span class="font-label-sm text-[11px] text-secondary">Field &amp; Virtual Assessment Team</span><span class="tier-indicator w-4 h-4 rounded-full border border-secondary flex items-center justify-center"><span class="w-2 h-2 rounded-full hidden"></span></span></div></div>
</div>
</div>
<!-- SECTION 3: Granular Scope & Permission Flags -->
<div class="bg-surface-container-lowest rounded-xl p-space-lg shadow-sm border border-surface-container-high">
<div class="flex items-center justify-between pb-space-md border-b border-surface-container-low mb-space-md">
<div class="flex items-center gap-space-sm">
<div class="w-7 h-7 rounded bg-surface-container-low text-primary flex items-center justify-center">
<span class="material-symbols-outlined text-[18px]">checklist</span>
</div>
<div class="flex flex-col">
<span class="font-headline-sm text-headline-sm text-on-surface">Granular Operational Permission Overrides</span>
<span id="provPermSubtitle" class="font-body-sm text-body-sm text-secondary">Pre-populated based on selected Tier (Adoption Screener). Toggle specific capabilities if authorized.</span>
</div>
</div>
<span class="font-label-sm text-label-sm text-secondary uppercase tracking-widest font-mono">Sec 03 / 04</span>
</div>
<div class="grid grid-cols-1 sm:grid-cols-2 gap-space-sm" id="permissionsGrid">
<!-- Perm 1 -->
<label id="prov-row-pipeline_approval" class="flex items-start gap-space-sm p-space-sm rounded bg-surface-container-low hover:bg-surface-container cursor-pointer transition-colors">
<input id="prov-cb-pipeline_approval" name="perm_flags[]" value="pipeline_approval" checked="" class="mt-0.5 h-4 w-4 rounded accent-primary text-primary focus:ring-0" type="checkbox"/>
<div class="flex flex-col">
<span class="font-label-md text-label-md text-on-surface font-semibold flex items-center gap-1.5">
                Application Pipeline Approval
                <span class="px-1.5 py-0.2 rounded text-[10px] font-bold bg-[#d1fae5] text-[#065f46]">Stage 1-3</span>
</span>
<span class="font-body-sm text-body-sm text-secondary">Can advance applications through intake review, landlord vetting, and home compatibility.</span>
</div>
</label>
<!-- Perm 2 -->
<label id="prov-row-gov_id_audit" class="flex items-start gap-space-sm p-space-sm rounded bg-surface-container-low hover:bg-surface-container cursor-pointer transition-colors">
<input id="prov-cb-gov_id_audit" name="perm_flags[]" value="gov_id_audit" checked="" class="mt-0.5 h-4 w-4 rounded accent-primary text-primary focus:ring-0" type="checkbox"/>
<div class="flex flex-col">
<span class="font-label-md text-label-md text-on-surface font-semibold flex items-center gap-1.5">
                PhilSys ID &amp; Barangay Clearance Auditing
                <span class="px-1.5 py-0.2 rounded text-[10px] font-bold bg-secondary-fixed text-on-secondary-fixed">PII Access</span>
</span>
<span class="font-body-sm text-body-sm text-secondary">Authorized to inspect uploaded PhilSys/government IDs and residential landlord consent letters.</span>
</div>
</label>
<!-- Perm 3 -->
<label id="prov-row-schedule_meet_greet" class="flex items-start gap-space-sm p-space-sm rounded bg-surface-container-low hover:bg-surface-container cursor-pointer transition-colors">
<input id="prov-cb-schedule_meet_greet" name="perm_flags[]" value="schedule_meet_greet" checked="" class="mt-0.5 h-4 w-4 rounded accent-primary text-primary focus:ring-0" type="checkbox"/>
<div class="flex flex-col">
<span class="font-label-md text-label-md text-on-surface font-semibold">Meet &amp; Greet Calendar Control</span>
<span class="font-body-sm text-body-sm text-secondary">Schedule, reschedule, and assign shelter visiting slots to foster families and adopters.</span>
</div>
</label>
<!-- Perm 4 -->
<label id="prov-row-audit_export" class="flex items-start gap-space-sm p-space-sm rounded bg-surface-container-low hover:bg-surface-container cursor-pointer transition-colors">
<input id="prov-cb-audit_export" name="perm_flags[]" value="audit_export" class="mt-0.5 h-4 w-4 rounded accent-primary text-primary focus:ring-0" type="checkbox"/>
<div class="flex flex-col">
<span class="font-label-md text-label-md text-on-surface font-semibold flex items-center gap-1.5">
                Global Audit Log &amp; CSV Exports
                <span class="px-1.5 py-0.2 rounded text-[10px] font-bold bg-surface-container-highest text-secondary">SecOps</span>
</span>
<span class="font-body-sm text-body-sm text-secondary">View shelter security audit trails and export filtered adoption metrics CSV reports.</span>
</div>
</label>
<!-- Perm 5 (Tier 1 Exclusive) -->
<label id="prov-row-final_contract" class="flex items-start gap-space-sm p-space-sm rounded bg-surface-container/50 opacity-60 cursor-not-allowed">
<input id="prov-cb-final_contract" name="perm_flags[]" value="final_contract" class="mt-0.5 h-4 w-4 rounded accent-primary text-primary" disabled="" type="checkbox"/>
<div class="flex flex-col">
<span class="font-label-md text-label-md text-on-surface font-semibold flex items-center gap-1.5">
                Final Legal Contract Execution
                <span id="prov-badge-final_contract" class="px-1.5 py-0.2 rounded text-[10px] font-bold bg-error-container text-on-error-container">Tier 1 Exclusive</span>
</span>
<span class="font-body-sm text-body-sm text-secondary">Countersigning legal adoption ownership certificates and authorizing handover release.</span>
</div>
</label>
<!-- Perm 6 (Clinical / Tier 1 & 3) -->
<label id="prov-row-medical_records" class="flex items-start gap-space-sm p-space-sm rounded bg-surface-container/50 opacity-60 cursor-not-allowed">
<input id="prov-cb-medical_records" name="perm_flags[]" value="medical_records" class="mt-0.5 h-4 w-4 rounded accent-primary text-primary" disabled="" type="checkbox"/>
<div class="flex flex-col">
<span class="font-label-md text-label-md text-on-surface font-semibold flex items-center gap-1.5">
                Pet Listings &amp; Clinical Medical Logging
                <span id="prov-badge-medical_records" class="px-1.5 py-0.2 rounded text-[10px] font-bold bg-secondary-fixed text-on-secondary-fixed">Tier 1 / 3 Clinical</span>
</span>
<span class="font-body-sm text-body-sm text-secondary">Updating pet listings, intake exams, vaccination status, and microchip clearance.</span>
</div>
</label>
<!-- Perm 7 (Tier 1 Exclusive) -->
<label id="prov-row-staff_management" class="flex items-start gap-space-sm p-space-sm rounded bg-surface-container/50 opacity-60 cursor-not-allowed sm:col-span-2">
<input id="prov-cb-staff_management" name="perm_flags[]" value="staff_management" class="mt-0.5 h-4 w-4 rounded accent-primary text-primary" disabled="" type="checkbox"/>
<div class="flex flex-col">
<span class="font-label-md text-label-md text-on-surface font-semibold flex items-center gap-1.5">
                Staff Roster Provisioning &amp; Access Control
                <span id="prov-badge-staff_management" class="px-1.5 py-0.2 rounded text-[10px] font-bold bg-error-container text-on-error-container">Tier 1 Exclusive</span>
</span>
<span class="font-body-sm text-body-sm text-secondary">Adding or suspending colleagues and modifying access tiers across shelter portals.</span>
</div>
</label>
</div>
</div>
<!-- SECTION 4: Security Shield & Authentication Perimeter -->
</div>
<!-- RIGHT COLUMN: Live Authorization Matrix & Onboarding Inspector (~32% -> 4 cols) -->
<div class="lg:col-span-4 flex flex-col gap-space-lg sticky top-20">
<!-- CARD 1: Live Provisioning Summary Card -->
<div class="bg-surface-container-lowest rounded-xl p-space-lg shadow-sm border border-surface-container-high flex flex-col gap-space-md">
<div class="flex items-center justify-between pb-space-sm border-b border-surface-container-low">
<div class="flex items-center gap-1.5">
<span class="material-symbols-outlined text-[18px] text-primary">account_tree</span>
<span class="font-label-sm uppercase tracking-wider font-bold text-on-surface">Provisioning Dossier</span>
</div>
<span class="px-2 py-0.5 rounded font-code-num text-[10px] font-semibold bg-surface-container text-secondary">LIVE AUDIT</span>
</div>
<!-- Identity Pill & Avatar Preview -->
<div class="flex items-center gap-space-md p-space-sm rounded-lg bg-surface-container-low">
<div class="w-12 h-12 rounded-full bg-primary-container text-on-primary-container font-headline-md text-headline-md flex items-center justify-center font-bold shadow-sm" id="avatarPreview">
            ST
          </div>
<div class="flex flex-col min-w-0">
<span class="font-headline-sm text-headline-sm text-on-surface truncate" id="summaryName">New Staff Member</span>
<span class="font-body-sm text-body-sm text-secondary truncate" id="summaryEmail">pending@adoptly.ph</span>
<div class="flex items-center gap-1.5 mt-0.5">
<span class="px-1.5 py-0.2 rounded font-code-num text-[10px] font-bold bg-[#fef3c7] text-[#92400e]" id="summaryTierBadge">TIER 02 · SCREENER</span>
<span class="font-code-num text-[10px] text-secondary" id="summaryCode"><?= htmlspecialchars($formStaffCode) ?></span>
</div>
</div>
</div>
<!-- Metric Details Spec Matrix -->
<div class="flex flex-col gap-2 font-body-sm text-body-sm text-secondary divide-y divide-surface-container-low">
<div class="flex items-center justify-between pt-1">
<span class="">Facility Hub</span>
<span class="font-label-md text-on-surface font-semibold" id="summaryFacility">Quezon City Central (#HUB-PH-QC)</span>
</div>
<div class="flex items-center justify-between pt-2">
<span class="">Department</span>
<span class="font-label-md text-on-surface font-semibold" id="summaryDept">Adoptions &amp; Vetting</span>
</div>
<div class="flex items-center justify-between pt-2">
<span class="">Authentication</span>
<span class="font-label-md text-on-surface font-semibold">Hardware/TOTP 2FA Required</span>
</div>
<div class="flex items-center justify-between pt-2">
<span class="">Network Gateway</span>
<span class="font-label-md text-[#065f46] font-semibold flex items-center gap-1">
<span class="w-1.5 h-1.5 rounded-full bg-[#10b981]"></span>
              Enforced PH Metro Network
            </span>
</div>
<div class="flex items-center justify-between pt-2">
<span class="">Supervisory Escalation</span>
<span class="font-label-md text-on-surface font-semibold" id="summarySupervisor"><?= htmlspecialchars(explode(' - ', $formSupervisor)[0]) ?></span>
</div>
</div>
<!-- Access Surface Radar Chart / Visual Representation -->
<div class="p-space-sm rounded-lg bg-surface border border-surface-container-high flex flex-col gap-1.5">
<span class="font-label-sm uppercase tracking-wider text-secondary">Access Surface Matrix</span>
<div class="flex items-center justify-between text-[11px] font-label-sm">
<span class="">Adoptions Pipeline</span>
<span id="surfLblPipeline" class="font-code-num font-bold text-primary">100% Full</span>
</div>
<div class="w-full h-1.5 rounded-full bg-surface-container overflow-hidden">
<div id="surfBarPipeline" class="w-full h-full bg-primary rounded-full transition-all"></div>
</div>
<div class="flex items-center justify-between text-[11px] font-label-sm mt-1">
<span class="">Medical Records</span>
<span id="surfLblMedical" class="font-code-num font-bold text-secondary">0% Restricted</span>
</div>
<div class="w-full h-1.5 rounded-full bg-surface-container overflow-hidden">
<div id="surfBarMedical" class="w-0 h-full bg-secondary rounded-full transition-all"></div>
</div>
<div class="flex items-center justify-between text-[11px] font-label-sm mt-1">
<span class="">Legal Deeds &amp; Staff Admin</span>
<span id="surfLblLegal" class="font-code-num font-bold text-secondary">0% Restricted</span>
</div>
<div class="w-full h-1.5 rounded-full bg-surface-container overflow-hidden">
<div id="surfBarLegal" class="w-0 h-full bg-error rounded-full transition-all"></div>
</div>
</div>
</div>
<!-- CARD 2: Automated Onboarding Sequence Steps -->
<div class="bg-surface-container-lowest rounded-xl p-space-lg shadow-sm border border-surface-container-high flex flex-col gap-space-md">
<div class="flex items-center justify-between pb-space-sm border-b border-surface-container-low">
<div class="flex items-center gap-1.5">
<span class="material-symbols-outlined text-[18px] text-tertiary">task_alt</span>
<span class="font-label-sm uppercase tracking-wider font-bold text-on-surface">Provisioning Sequence</span>
</div>
<span class="font-code-num text-code-num text-secondary">3 Steps</span>
</div>
<div class="flex flex-col gap-3 relative before:absolute before:left-3 before:top-2 before:bottom-2 before:w-0.5 before:bg-surface-container">
<!-- Step 1 -->
<div class="flex items-start gap-space-sm relative z-10">
<div class="w-6 h-6 rounded-full bg-primary text-on-primary flex items-center justify-center font-code-num text-[11px] font-bold">1</div>
<div class="flex flex-col">
<span class="font-label-md text-label-md text-on-surface font-semibold leading-tight">Account Provisioning &amp; Mail Dispatch</span>
<span class="font-body-sm text-[12px] text-secondary">Immediate email invitation token dispatched with zero initial permissions.</span>
</div>
</div>
<!-- Step 2 -->
<div class="flex items-start gap-space-sm relative z-10">
<div class="w-6 h-6 rounded-full bg-surface-container text-secondary flex items-center justify-center font-code-num text-[11px] font-bold">2</div>
<div class="flex flex-col">
<span class="font-label-md text-label-md text-on-surface font-semibold leading-tight">2FA Device Pairing</span>
<span class="font-body-sm text-[12px] text-secondary">Staff member configures TOTP authenticator key. Token valid for 48h.</span>
</div>
</div>
<!-- Step 3 -->
<div class="flex items-start gap-space-sm relative z-10">
<div class="w-6 h-6 rounded-full bg-surface-container text-secondary flex items-center justify-center font-code-num text-[11px] font-bold">3</div>
<div class="flex flex-col">
<span class="font-label-md text-label-md text-on-surface font-semibold leading-tight">Welfare &amp; Privacy Sign-off</span>
<span class="font-body-sm text-[12px] text-secondary">Digital agreement for applicant PII confidentiality and shelter animal handling codes.</span>
</div>
</div>
<!-- Step 4 -->
<!-- Step 5 -->
</div>
</div>
<!-- CARD 3: Invitation Dispatch Protocol -->
<div class="bg-surface-container-lowest rounded-xl p-space-lg shadow-sm border border-surface-container-high flex flex-col gap-space-md">
<div class="flex items-center justify-between pb-space-sm border-b border-surface-container-low">
<div class="flex items-center gap-1.5">
<span class="material-symbols-outlined text-[18px] text-primary">send</span>
<span class="font-label-sm uppercase tracking-wider font-bold text-on-surface">Invitation Dispatch</span>
</div>
<span class="px-1.5 py-0.2 rounded font-code-num text-[10px] font-bold bg-[#d1fae5] text-[#065f46]">READY</span>
</div>
<div class="flex flex-col gap-2">
<label class="flex items-center gap-2 text-on-surface font-body-sm text-body-sm cursor-pointer">
<input checked="" class="h-4 w-4 rounded accent-primary" type="checkbox"/>
<span class="">Send invite immediately via secure email</span>
</label>
<label class="flex items-center gap-2 text-on-surface font-body-sm text-body-sm cursor-pointer">
<input checked="" class="h-4 w-4 rounded accent-primary" type="checkbox"/>
<span class="">Send SMS verification link to personal phone</span>
</label>
</div>
<div class="flex flex-col gap-1.5 mt-1">
<label class="font-label-md text-label-md text-on-surface">Invitation Expiration Window</label>
<select class="w-full h-[32px] px-2 rounded bg-surface border border-outline-variant/50 font-body-sm text-body-sm text-on-surface focus:outline-none focus:border-primary">
<option selected="">48 Hours (Standard Shelter Policy)</option>
<option>72 Hours (Weekend Contingency)</option>
<option>7 Days (Field Contractor)</option>
</select>
</div>
<div class="flex flex-col gap-1.5 mt-1">
<label class="font-label-md text-label-md text-on-surface">Custom Welcome Message</label>
<textarea name="welcome_note" class="w-full p-2 rounded bg-surface border border-outline-variant/50 font-body-sm text-body-sm text-on-surface placeholder:text-secondary focus:outline-none focus:border-primary" placeholder="Add an onboarding note..." rows="3"><?= htmlspecialchars($formWelcomeNote) ?></textarea>
</div>
</div>
</div>
</div>
<!-- Bottom Operational Action Bar -->
<div class="mt-space-xl p-space-md rounded-xl bg-surface-container-lowest border border-surface-container-high flex flex-wrap items-center justify-between gap-space-md shadow-sm">
<div class="flex items-center gap-2 text-secondary font-body-sm text-body-sm">
<span class="material-symbols-outlined text-primary text-[18px]">info</span>
<span class="">All fields marked with an asterisk (<span class="text-primary">*</span>) are mandatory for shelter compliance and Philippine Animal Welfare Act (RA 8485 / BAI) auditing.</span>
</div>
<div class="flex items-center gap-space-sm ml-auto">
<button onclick="window.location.href='STAFF_ACCESS_AND_ROLE_PERMISSION.php'" class="px-space-md py-2 rounded bg-surface border border-outline-variant/50 hover:bg-surface-container text-secondary hover:text-on-surface font-label-md font-semibold transition-colors" type="button">
        Cancel &amp; Revert
      </button>
<button class="px-space-xl py-2 rounded bg-primary text-on-primary hover:bg-primary-container font-label-md font-semibold transition-all shadow-md flex items-center gap-2" id="btnSubmitInvite" type="submit">
<span class="material-symbols-outlined text-[18px]">how_to_reg</span>
<span class="">Send Invitation &amp; Provision Staff Account</span>
</button>
</div>
</div>
</form>
</div>
<!-- Client-side Interactive Synchronization Script -->
<script>
  (function() {
    const fName = document.getElementById('inputFirstName');
    const lName = document.getElementById('inputLastName');
    const email = document.getElementById('inputEmail');
    const dept = document.getElementById('selectDept');
    const facility = document.getElementById('selectFacility');
    const supervisor = document.getElementById('selectSupervisor');
   
    const summaryName = document.getElementById('summaryName');
    const summaryEmail = document.getElementById('summaryEmail');
    const avatar = document.getElementById('avatarPreview');
    const summaryDept = document.getElementById('summaryDept');
    const summaryFacility = document.getElementById('summaryFacility');
    const summarySupervisor = document.getElementById('summarySupervisor');
    const summaryTierBadge = document.getElementById('summaryTierBadge');

    function updateProfile() {
      const first = (fName.value || '').trim();
      const last = (lName.value || '').trim();
      const full = (first + ' ' + last).trim() || 'New Staff Member';
      summaryName.textContent = full;
      summaryEmail.textContent = email.value || 'pending@adoptly.ph';
     
      const firstParts = first.split(/\s+/).filter(Boolean);
      const initials = (firstParts.length >= 2
        ? (firstParts[0][0] + firstParts[1][0])
        : ((first ? first[0] : '') + (last ? last[0] : ''))
      ).toUpperCase() || (first ? first.slice(0, 2).toUpperCase() : 'ST');
      avatar.textContent = initials;
      if (dept && summaryDept) summaryDept.textContent = dept.value;
      if (facility && summaryFacility) summaryFacility.textContent = facility.value.split('(')[0].trim();
      if (supervisor && summarySupervisor) summarySupervisor.textContent = (supervisor.value || '').split(' - ')[0].trim();
    }

    if(fName) fName.addEventListener('input', updateProfile);
    if(lName) lName.addEventListener('input', updateProfile);
    if(email) email.addEventListener('input', updateProfile);
    if(dept) dept.addEventListener('change', updateProfile);
    if(facility) facility.addEventListener('change', updateProfile);
    if(supervisor) supervisor.addEventListener('change', updateProfile);

    // Interactive Tier Card Selector & Permission Sync
    const tierMatrixConfig = {
      '1': {
        badgeText: 'TIER 01 · SHELTER ADMIN',
        badgeClass: 'px-1.5 py-0.2 rounded font-code-num text-[10px] font-bold bg-primary-fixed text-on-primary-fixed',
        subtitle: 'Pre-populated based on selected Tier (Shelter Admin — Full Governance).',
        defaults: ['pipeline_approval', 'gov_id_audit', 'schedule_meet_greet', 'audit_export', 'final_contract', 'medical_records', 'staff_management'],
        locked: [],
        surface: { pipe: ['100% Full', '100%'], med: ['100% Clinical Write', '100%'], leg: ['100% Sign-off & Admin', '100%'] }
      },
      '2': {
        badgeText: 'TIER 02 · SCREENER',
        badgeClass: 'px-1.5 py-0.2 rounded font-code-num text-[10px] font-bold bg-[#fef3c7] text-[#92400e]',
        subtitle: 'Pre-populated based on selected Tier (Adoption Screener). Toggle specific capabilities if authorized.',
        defaults: ['pipeline_approval', 'gov_id_audit', 'schedule_meet_greet'],
        locked: ['final_contract', 'medical_records', 'staff_management'],
        surface: { pipe: ['100% Full', '100%'], med: ['0% Restricted', '0%'], leg: ['0% Restricted', '0%'] }
      },
      '3': {
        badgeText: 'TIER 03 · CARETAKER',
        badgeClass: 'px-1.5 py-0.2 rounded font-code-num text-[10px] font-bold bg-[#d1fae5] text-[#065f46]',
        subtitle: 'Pre-populated based on selected Tier (Shelter Caretaker). Clinical & pet listings unlocked.',
        defaults: ['medical_records'],
        locked: ['final_contract', 'staff_management'],
        surface: { pipe: ['0% Restricted', '0%'], med: ['100% Clinical Write', '100%'], leg: ['0% Restricted', '0%'] }
      },
      '4': {
        badgeText: 'TIER 04 · INSPECTOR',
        badgeClass: 'px-1.5 py-0.2 rounded font-code-num text-[10px] font-bold bg-[#e0f2fe] text-[#075985]',
        subtitle: 'Pre-populated based on selected Tier (Home Inspector). Field & ID verification access.',
        defaults: ['gov_id_audit', 'schedule_meet_greet'],
        locked: ['final_contract', 'medical_records', 'staff_management'],
        surface: { pipe: ['65% Field & Meet', '65%'], med: ['0% Restricted', '0%'], leg: ['0% Restricted', '0%'] }
      }
    };

    function applyTierSelection(tier) {
      const cfg = tierMatrixConfig[String(tier)] || tierMatrixConfig['2'];
      if (hiddenTier) hiddenTier.value = String(tier);
      if (summaryTierBadge) {
        summaryTierBadge.textContent = cfg.badgeText;
        summaryTierBadge.className = cfg.badgeClass;
      }
      const subEl = document.getElementById('provPermSubtitle');
      if (subEl) subEl.textContent = cfg.subtitle;

      ['pipeline_approval', 'gov_id_audit', 'schedule_meet_greet', 'audit_export', 'final_contract', 'medical_records', 'staff_management'].forEach(flag => {
        const cb = document.getElementById('prov-cb-' + flag);
        const row = document.getElementById('prov-row-' + flag);
        const isLocked = cfg.locked.indexOf(flag) !== -1;
        const isDefault = cfg.defaults.indexOf(flag) !== -1;
        if (cb) {
          cb.disabled = isLocked;
          cb.checked = !isLocked && isDefault;
        }
        if (row) {
          row.className = 'flex items-start gap-space-sm p-space-sm rounded transition-colors ' +
            (isLocked ? 'bg-surface-container/50 opacity-60 cursor-not-allowed' : 'bg-surface-container-low hover:bg-surface-container cursor-pointer') +
            (flag === 'staff_management' ? ' sm:col-span-2' : '');
        }
      });

      const sp = document.getElementById('surfLblPipeline');
      const bp = document.getElementById('surfBarPipeline');
      const sm = document.getElementById('surfLblMedical');
      const bm = document.getElementById('surfBarMedical');
      const sl = document.getElementById('surfLblLegal');
      const bl = document.getElementById('surfBarLegal');
      if (sp) sp.textContent = cfg.surface.pipe[0];
      if (bp) bp.style.width = cfg.surface.pipe[1];
      if (sm) sm.textContent = cfg.surface.med[0];
      if (bm) bm.style.width = cfg.surface.med[1];
      if (sl) sl.textContent = cfg.surface.leg[0];
      if (bl) bl.style.width = cfg.surface.leg[1];
    }

    const cards = document.querySelectorAll('.tier-card');
    const hiddenTier = document.getElementById('inputRbacTier');
    cards.forEach(card => {
      card.addEventListener('click', () => {
        cards.forEach(c => {
          c.classList.remove('border-primary', 'shadow-sm');
          c.classList.add('border-surface-container-high');
          const dot = c.querySelector('.tier-indicator span');
          const circle = c.querySelector('.tier-indicator');
          if (dot) dot.classList.add('hidden');
          if (circle) {
            circle.classList.remove('border-primary');
            circle.classList.add('border-secondary');
          }
        });

        card.classList.remove('border-surface-container-high');
        card.classList.add('border-primary', 'shadow-sm');
        const activeDot = card.querySelector('.tier-indicator span');
        const activeCircle = card.querySelector('.tier-indicator');
        if (activeDot) {
          activeDot.classList.remove('hidden');
          activeDot.classList.add('block', 'bg-primary');
        }
        if (activeCircle) {
          activeCircle.classList.remove('border-secondary');
          activeCircle.classList.add('border-primary', 'border-2');
        }

        const tier = card.getAttribute('data-tier');
        if (tier) applyTierSelection(tier);
      });
    });

    // Ensure card visual state matches initial or preserved POST tier cleanly
    const initialTier = <?= json_encode((string)$formTier) ?>;
    const initialPermFlags = <?= json_encode($formPermFlagsPosted) ?>;
    const defaultTierCard = document.querySelector('.tier-card[data-tier="' + initialTier + '"]') || document.querySelector('.tier-card[data-tier="2"]');
    if (defaultTierCard) defaultTierCard.click();
    if (Array.isArray(initialPermFlags)) {
      ['pipeline_approval', 'gov_id_audit', 'schedule_meet_greet', 'audit_export', 'final_contract', 'medical_records', 'staff_management'].forEach(flag => {
        const cb = document.getElementById('prov-cb-' + flag);
        if (cb && !cb.disabled) {
          cb.checked = initialPermFlags.indexOf(flag) !== -1;
        }
      });
    }
    updateProfile();

    const form = document.getElementById('provisionStaffForm');
    const btnSubmit = document.getElementById('btnSubmitInvite');
    if (form && btnSubmit) {
      form.addEventListener('submit', () => {
        btnSubmit.disabled = true;
        btnSubmit.innerHTML = '<span class="material-symbols-outlined text-[18px] animate-spin">progress_activity</span> Provisioning Credentials...';
      });
    }
  })();
</script></main></div>
</body></html>
