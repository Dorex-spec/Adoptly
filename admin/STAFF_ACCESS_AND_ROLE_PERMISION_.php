<?php
if (!headers_sent()) {
    header('Content-Type: text/html; charset=UTF-8');
}
if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    session_start();
}
require_once __DIR__ . '/admin_helpers.php';
admin_require_login();

// Handle POST updates to staff accounts (role/permissions/contact/status)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postAction = trim((string)($_POST['action'] ?? ''));
    $staffEmail = strtolower(trim((string)($_POST['staff_email'] ?? '')));
    $staffDbId = (int)($_POST['staff_db_id'] ?? 0);
    $redirectInspect = trim((string)($_POST['inspect_key'] ?? $staffEmail));

    if ($postAction === 'toggle_status' && $staffDbId > 0 && function_exists('db_update_staff_status')) {
        $newStatus = trim((string)($_POST['new_status'] ?? 'suspended')) === 'active' ? 'active' : 'suspended';
        if ($newStatus === 'suspended' && function_exists('db_get_verified_staff_accounts')) {
            $activeStaff = db_get_verified_staff_accounts();
            if (count($activeStaff) <= 1 && !empty($activeStaff) && (int)($activeStaff[0]['id'] ?? 0) === $staffDbId) {
                header('Location: STAFF_ACCESS_AND_ROLE_PERMISION_.php?inspect=' . urlencode($redirectInspect) . '&notice=last_admin_protected');
                exit;
            }
        }
        db_update_staff_status($staffDbId, $newStatus);
        header('Location: STAFF_ACCESS_AND_ROLE_PERMISION_.php?inspect=' . urlencode($redirectInspect) . '&notice=' . ($newStatus === 'suspended' ? 'suspended' : 'activated'));
        exit;
    }

    if ($postAction === 'save_permissions' && $staffEmail !== '' && function_exists('db_save_staff_account')) {
        $existing = function_exists('db_get_staff_by_identifier') ? db_get_staff_by_identifier($staffEmail) : null;
        $existingPerms = [];
        if (!empty($existing['permissions_json'])) {
            $dec = json_decode((string)$existing['permissions_json'], true);
            if (is_array($dec)) $existingPerms = $dec;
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
            'role' => (string)($existing['role_level'] ?? 'Adoption Screener'),
            'tier' => (string)($existingPerms['tier'] ?? 'Tier 2 Policy'),
        ];

        $flags = array_values(array_map('strval', (array)($_POST['perm_flags'] ?? [])));
        $newPerms = array_merge($existingPerms, [
            'tier' => $mapped['tier'],
            'department' => trim((string)($_POST['staff_department'] ?? ($existingPerms['department'] ?? 'Operations Command'))),
            'flags' => $flags,
            'updated_by' => get_current_admin_name(),
            'updated_at' => date('Y-m-d H:i') . ' PHT',
        ]);

        db_save_staff_account([
            'username' => (string)($existing['username'] ?? ''),
            'full_name' => trim((string)($_POST['staff_name'] ?? ($existing['full_name'] ?? 'Adoptly Staff'))),
            'email' => $staffEmail,
            'phone' => trim((string)($_POST['staff_phone'] ?? ($existing['phone'] ?? '+63 917 555 0100'))),
            'role_level' => $mapped['role'],
            'shelter_hub' => trim((string)($_POST['staff_hub'] ?? ($existing['shelter_hub'] ?? 'Quezon City Shelter HQ'))),
            'status' => (string)($existing['status'] ?? 'active'),
            'permissions_json' => $newPerms,
        ]);

        header('Location: STAFF_ACCESS_AND_ROLE_PERMISION_.php?inspect=' . urlencode($redirectInspect) . '&notice=saved');
        exit;
    }
}

$activeAdmin = get_logged_in_admin_profile();
$currentAdminName = $activeAdmin['name'];
$currentAdminRole = $activeAdmin['role'];

$staffRoster = get_all_admin_staff_roster();

// Handle CSV Export
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="adoptly_ph_staff_roster_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Staff ID', 'Full Name', 'Email', 'Role', 'Department', 'Hub', 'Phone', '2FA Security', 'Status']);
    foreach ($staffRoster as $sr) {
        fputcsv($out, [$sr['id'], $sr['name'], $sr['email'], $sr['role'], $sr['department'], $sr['hub'], $sr['phone'], $sr['security'], $sr['status']]);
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

// Real KPI & tier counts from database staff roster
$totalStaffCount = count($staffRoster);
$activeStaffCount = 0;
$tier1Count = 0;
$tier2Count = 0;
$tier3Count = 0;
$tier4Count = 0;
foreach ($staffRoster as $sr) {
    if (($sr['status'] ?? 'active') === 'active') $activeStaffCount++;
    $rLow = strtolower((string)($sr['role'] ?? ''));
    if (str_contains($rLow, 'super') || str_contains($rLow, 'admin')) {
        $tier1Count++;
    } elseif (str_contains($rLow, 'screener') || str_contains($rLow, 'counselor')) {
        $tier2Count++;
    } elseif (str_contains($rLow, 'caretaker') || str_contains($rLow, 'vet')) {
        $tier3Count++;
    } else {
        $tier4Count++;
    }
}
$alertBadgeCount = function_exists('get_admin_alert_badge_count') ? get_admin_alert_badge_count() : 0;
$recentApps = function_exists('db_get_applications') ? array_slice(db_get_applications(), 0, 3) : [];
$staffNotice = '';
if (isset($_GET['notice'])) {
    $staffNotice = match ($_GET['notice']) {
        'provisioned' => 'New staff account provisioned and saved to the Philippines Admin directory.',
        'saved' => 'Staff profile, role tier, and permissions updated in database.',
        'suspended' => 'Staff account suspended.',
        'activated' => 'Staff account reactivated.',
        default => '',
    };
}
?>
<!DOCTYPE html>

<html lang="en" style=""><head><link href="https://fonts.googleapis.com" rel="preconnect"/><link crossorigin="" href="https://fonts.gstatic.com" rel="preconnect"/><link href="https://fonts.googleapis.com/css2?family=Poppins:ital,wght@0,300;0,400;0,500;0,600;0,700;1,400&amp;display=swap" rel="stylesheet"/><meta charset="utf-8"/><meta content="width=device-width, initial-scale=1.0" name="viewport"/><link href="https://fonts.googleapis.com/css2?family=Hanken+Grotesk:ital,wght@0,300..900;1,300..900&amp;family=JetBrains+Mono:wght@400;500;600&amp;display=swap" rel="stylesheet"/><link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20..48,100..700,0..1,-50..200" rel="stylesheet"/>
<link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&amp;display=swap" rel="stylesheet"/><style>@layer base{html,body{margin:0;padding:0;}body{overscroll-behavior:none;}main>:first-child{margin-top:0!important;}main>:last-child{margin-bottom:0!important;}}::-webkit-scrollbar{display:none;}</style><script src="https://cdn.tailwindcss.com"></script><script id="tailwind-config">tailwind.config = {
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
  }</script><style id="brand-style-overrides">:root { --font-poppins: 'Poppins', sans-serif; } body, input, button, select, textarea, h1, h2, h3, h4, h5, h6, p, span:not(.material-symbols-outlined), a, label, table, td, th { font-family: 'Poppins', sans-serif !important; } .material-symbols-outlined { font-family: 'Material Symbols Outlined' !important; } body, main { background-color: #F2F2F2 !important; color: #1F1F1F !important; } aside, header { background-color: #FFFFFF !important; border-color: #E5E5E5 !important; } aside .bg-surface-container-low, aside .bg-surface-container-lowest, header .bg-surface-container-lowest { background-color: #FFFFFF !important; border-color: #E5E5E5 !important; } aside a[data-path="staff-access"] { background-color: #E05A4F !important; color: #FFFFFF !important; } aside a[data-path="staff-access"] .material-symbols-outlined { color: #FFFFFF !important; } .bg-surface-container-lowest, .bg-surface-container-low, .bg-surface-container, .bg-surface { background-color: #FFFFFF !important; border-color: #E5E5E5 !important; } .border-outline-variant\/20, .border-outline-variant\/30, .border-outline-variant\/40, .divide-outline-variant\/20 > :not([hidden]) ~ :not([hidden]) { border-color: #E5E5E5 !important; } .text-on-surface, .text-headline-xl, .text-headline-md, .text-headline-sm { color: #1F1F1F !important; } .text-secondary, .text-on-surface-variant { color: #555555 !important; } .text-primary { color: #E05A4F !important; } .bg-primary { background-color: #E05A4F !important; color: #FFFFFF !important; } button.bg-primary:hover, a.bg-primary:hover { background-color: #c94a40 !important; } .border-primary, .border-primary\/40, .border-primary\/20 { border-color: #E05A4F !important; } .bg-primary\/10, .bg-primary\/5 { background-color: #FFE1DD !important; } .bg-primary\/10.text-primary, .bg-primary\/5.text-primary { color: #E05A4F !important; } .accent-primary { accent-color: #E05A4F !important; } tr.border-l-primary { border-left-color: #E05A4F !important; background-color: #FFF5F4 !important; } .bg-amber-50, .bg-amber-100 { background-color: #F7E9D7 !important; border-color: #EAD4BD !important; } .text-amber-800, .text-amber-900, .text-amber-700, .text-amber-600 { color: #8F520A !important; } .bg-emerald-50, .bg-emerald-100 { background-color: #E8F5E9 !important; border-color: #C8E6C9 !important; } .text-emerald-600, .text-emerald-700, .text-emerald-800, #10b981 { color: #4CAF50 !important; } .bg-emerald-600, .bg-\[\#10b981\] { background-color: #4CAF50 !important; } .text-error, .text-on-error-container { color: #E53935 !important; } .bg-error-container { background-color: #FFEBEE !important; color: #E53935 !important; } .border-error\/40 { border-color: #E53935 !important; } input:focus, select:focus { border-color: #E05A4F !important; outline-color: #E05A4F !important; } .bg-tertiary\/10 { background-color: #F7E9D7 !important; } .text-tertiary { color: #8F520A !important; } .border-tertiary, .border-tertiary\/20 { border-color: #EAD4BD !important; }</style></head><body class="bg-background font-body-md text-body-md text-on-surface antialiased"><?php require __DIR__ . '/admin_sidebar.php'; ?><div class="pl-64"><header class="fixed top-0 left-64 right-0 h-14 bg-surface-container-lowest border-b border-outline-variant/30 z-40 px-gutter-desktop flex items-center justify-between"><div class="flex items-center gap-space-sm"><span class="font-label-sm text-label-sm text-secondary uppercase font-semibold">Admin Portal</span><span class="material-symbols-outlined text-[14px] text-secondary">chevron_right</span><span class="font-label-sm text-label-sm text-on-surface font-bold">Dashboard</span></div><div class="flex items-center gap-space-lg"><form action="ADOPTION_REVIEW_V1.php" method="GET" class="relative flex items-center"><span class="material-symbols-outlined absolute left-2.5 text-[18px] text-secondary">search</span><input name="search" class="w-80 h-[34px] pl-9 pr-12 rounded bg-surface border border-outline-variant/40 font-body-sm text-body-sm text-on-surface placeholder:text-secondary focus:outline-none focus:border-primary" placeholder="Search pets, applications, users..." type="text"/><div class="absolute right-2.5 px-1 py-0.2 rounded border border-outline-variant/40 bg-surface-container font-code-num text-[10px] text-secondary select-none">⌘K</div></form><div class="flex items-center gap-space-xs"><button onclick="window.location.href='alert_notif.php'" class="relative p-1.5 rounded hover:bg-surface-container-high text-on-surface-variant transition-colors" title="Notifications" type="button"><span class="material-symbols-outlined text-[20px]">notifications</span><?php if ($alertBadgeCount > 0): ?><span class="absolute top-1 right-1 w-4 h-4 bg-primary text-on-primary font-code-num text-[10px] font-bold rounded-full flex items-center justify-center leading-none"><?= (int)$alertBadgeCount ?></span><?php endif; ?></button><button onclick="window.location.href='alert_notif.php'" class="p-1.5 rounded hover:bg-surface-container-high text-on-surface-variant transition-colors" title="Help &amp; Support" type="button"><span class="material-symbols-outlined text-[20px]">help</span></button></div><div class="h-6 w-px bg-outline-variant/30"></div><div onclick="window.location.href='STAFF_ACCESS_AND_ROLE_PERMISION_.php'" class="flex items-center gap-space-sm pl-space-xs cursor-pointer select-none" title="Staff Access &amp; Permissions"><div class="w-8 h-8 rounded-full bg-primary flex items-center justify-center"><span class="material-symbols-outlined text-on-primary text-[18px]">person</span></div><div class="flex flex-col"><span class="font-label-md text-label-md text-on-surface font-semibold leading-tight"><?= htmlspecialchars($currentAdminName) ?></span><span class="font-label-sm text-label-sm text-secondary leading-tight"><?= htmlspecialchars($currentAdminRole) ?></span></div><span class="material-symbols-outlined text-[16px] text-secondary">arrow_drop_down</span></div></div></header><main class="w-full pt-14 px-gutter-desktop pb-margin-desktop bg-background min-h-screen"><div class="flex flex-col w-full space-y-space-lg">
<?php if ($staffNotice !== ''): ?>
<div class="mt-4 p-3 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold flex items-center justify-between">
<span><?= htmlspecialchars($staffNotice) ?></span>
<a href="STAFF_ACCESS_AND_ROLE_PERMISION_.php?inspect=<?= urlencode($inspectedStaff['key']) ?>" class="underline">Dismiss</a>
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
<button onclick="window.location.href='ADOPTION_METRICS_V1_.php?tab=audit'" class="h-[34px] px-3 rounded bg-surface-container-lowest border border-outline-variant/40 text-on-surface font-label-md text-label-md hover:bg-surface-container-high transition-colors flex items-center gap-1.5 shadow-sm" type="button">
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
<div class="flex items-center justify-between">
<div class="flex items-center gap-2">
<span class="material-symbols-outlined text-secondary text-[20px]">badge</span>
<h2 class="font-headline-sm text-headline-sm text-on-surface font-bold uppercase tracking-tight">Access Privilege Tiers (4 Assigned Roles)</h2>
</div>
<span class="font-label-sm text-label-sm text-secondary">Click tier to view inheritance tree</span>
</div>
<div class="grid grid-cols-1 md:grid-cols-2 gap-space-md">
<!-- Tier 1: Shelter Admin -->
<div class="p-space-md rounded-lg bg-surface-container-lowest border border-primary/40 flex flex-col justify-between relative overflow-hidden group hover:border-primary transition-colors">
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
<div class="p-space-md rounded-lg bg-surface-container-lowest border border-outline-variant/30 flex flex-col justify-between relative overflow-hidden group hover:border-amber-500 transition-colors">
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
<div class="p-space-md rounded-lg bg-surface-container-lowest border border-outline-variant/30 flex flex-col justify-between relative overflow-hidden group hover:border-emerald-600 transition-colors">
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
<div class="p-space-md rounded-lg bg-surface-container-lowest border border-outline-variant/30 flex flex-col justify-between relative overflow-hidden group hover:border-tertiary transition-colors">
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
</div>
<!-- Staff Directory Table Section -->
<div class="bg-surface-container-lowest border border-outline-variant/30 rounded-lg flex flex-col overflow-hidden">
<!-- Table Filter / Search Header Toolbar -->
<div class="p-space-md border-b border-outline-variant/20 bg-surface-container-low flex flex-col md:flex-row md:items-center justify-between gap-space-sm">
<div class="flex items-center gap-space-sm flex-wrap flex-1">
<div class="relative flex items-center">
<span class="material-symbols-outlined absolute left-2.5 text-[16px] text-secondary">search</span>
<input id="staffSearchInput" oninput="filterStaffTable()" class="h-[32px] w-64 pl-8 pr-3 rounded bg-surface-container-lowest border border-outline-variant/40 font-body-sm text-body-sm text-on-surface placeholder:text-secondary focus:outline-none focus:border-primary" placeholder="Filter by staff name, ID, or email..." type="text"/>
</div>
<!-- Role Selector -->
<select id="roleFilterSelect" onchange="filterStaffTable()" class="h-[32px] px-2.5 rounded bg-surface-container-lowest border border-outline-variant/40 font-body-sm text-body-sm text-on-surface focus:outline-none focus:border-primary">
<option value="">All Staff Roles (<?= count($staffRoster) ?>)</option>
<option value="Super Administration">Super Administration</option>
<option value="Shelter Admin">Shelter Admin</option>
<option value="Adoption Screener">Adoption Screener</option>
<option value="Shelter Caretaker">Shelter Caretaker</option>
<option value="Home Inspector">Home Inspector</option>
</select>
<!-- Status Selector -->
<select id="statusFilterSelect" onchange="filterStaffTable()" class="h-[32px] px-2.5 rounded bg-surface-container-lowest border border-outline-variant/40 font-body-sm text-body-sm text-on-surface focus:outline-none focus:border-primary">
<option value="">Status: All Active</option>
<option value="Active Now">Active Now</option>
<option value="Active">Active Roster</option>
</select>
<!-- 2FA Selector -->
<select id="twofaFilterSelect" onchange="filterStaffTable()" class="h-[32px] px-2.5 rounded bg-surface-container-lowest border border-outline-variant/40 font-body-sm text-body-sm text-on-surface focus:outline-none focus:border-primary">
<option value="">2FA: Enforced</option>
<option value="Hardware Key">Hardware Key / FIDO2</option>
<option value="YubiKey">YubiKey</option>
<option value="Authenticator App">Authenticator App</option>
</select>
</div>
<div class="flex items-center gap-2 shrink-0">
<span id="showingCount" class="font-code-num text-code-num text-secondary">Showing <?= count($staffRoster) ?> of <?= count($staffRoster) ?></span>
<button onclick="window.location.href='STAFF_ACCESS_AND_ROLE_PERMISION_.php?export=csv'" class="p-1 rounded hover:bg-surface-container text-secondary transition-colors" title="Export CSV" type="button">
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
    $isInspected = ($inspectedStaff['id'] === $staff['id']);
?>
<tr data-role="<?= htmlspecialchars($staff['role']) ?>" data-status="<?= $isActive ? 'Active Now' : 'Active' ?>" data-security="<?= htmlspecialchars($staff['security']) ?>" class="<?= $isActive ? 'bg-primary/5 border-l-4 border-l-primary hover:bg-primary/10' : ($isInspected ? 'bg-surface-container/50 border-l-4 border-l-outline hover:bg-surface-container-low' : 'hover:bg-surface-container-low') ?> transition-colors group cursor-pointer" onclick="window.location.href='STAFF_ACCESS_AND_ROLE_PERMISION_.php?inspect=<?= urlencode($staff['key']) ?>'">
<td class="px-space-md py-2.5">
<div class="flex items-center gap-space-sm">
<div class="w-8 h-8 rounded-full <?= $staff['avatar_bg'] ?> font-bold flex items-center justify-center font-code-num text-[12px] shrink-0 border">
<?= htmlspecialchars($staff['initials']) ?>
</div>
<div class="flex flex-col min-w-0">
<div class="flex items-center gap-1.5 flex-wrap">
<span class="font-headline-sm text-headline-sm font-semibold <?= $isActive ? 'text-primary' : 'text-on-surface' ?> truncate"><?= htmlspecialchars($staff['name']) ?></span>
<span class="font-code-num text-[11px] <?= $isActive ? 'text-primary font-bold' : 'text-secondary' ?>"><?= htmlspecialchars($staff['id']) ?></span>
<?php if (($staff['status'] ?? 'active') === 'active'): ?>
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
<?= htmlspecialchars($isActive ? 'Active Now' : $staff['last_active']) ?>
</td>
<td class="px-space-md py-2.5 text-center">
<?php if ($isActive): ?>
<span class="material-symbols-outlined text-[18px] text-primary" title="Currently Active Operator Session">arrow_forward</span>
<?php else: ?>
<button class="p-1 rounded hover:bg-surface-container text-secondary transition-colors" title="Manage Staff Profile" type="button" onclick="event.stopPropagation(); window.location.href='STAFF_ACCESS_AND_ROLE_PERMISION_.php?inspect=<?= urlencode($staff['key']) ?>'">
<span class="material-symbols-outlined text-[18px]">more_vert</span>
</button>
<?php endif; ?>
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
<span class="font-code-num text-[12px] font-bold text-on-surface"><?= count($staffRoster) ?></span>
</div>
<div class="flex items-center gap-space-sm">
<span class="font-code-num text-code-num text-secondary">Page 1 of 1</span>
<div class="flex items-center gap-1">
<button class="p-1 rounded border border-outline-variant/30 text-secondary opacity-40 cursor-not-allowed" disabled="" type="button">
<span class="material-symbols-outlined text-[16px]">chevron_left</span>
</button>
<button class="p-1 rounded border border-outline-variant/30 text-secondary opacity-40 cursor-not-allowed" disabled="" type="button">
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
<button class="px-3 py-1.5 font-label-sm text-label-sm font-medium text-secondary hover:text-on-surface transition-colors" type="button" onclick="window.location.href='ADOPTION_REVIEW_V1.php'">
Assigned Queue
</button>
</div>
</div>
<!-- Inspector Body Scrollable Contents -->
<form method="POST" action="STAFF_ACCESS_AND_ROLE_PERMISION_.php" id="staff-permissions-form">
<input type="hidden" name="action" value="save_permissions">
<input type="hidden" name="staff_email" value="<?= htmlspecialchars($inspectedStaff['email']) ?>">
<input type="hidden" name="inspect_key" value="<?= htmlspecialchars($inspectedStaff['key']) ?>">
<input type="hidden" name="staff_hub" value="<?= htmlspecialchars($inspectedStaff['hub']) ?>">
<div class="p-space-md flex flex-col gap-space-md">
<!-- Section A: Identity & Contact -->
<div class="flex flex-col gap-2 staff-mod staff-mod-perm">
<div class="flex items-center justify-between">
<span class="font-label-sm text-label-sm text-secondary uppercase font-bold tracking-wider">Staff Identity &amp; Role</span>
<button class="text-primary font-label-sm text-[11px] font-semibold hover:underline" type="button" onclick="toggleStaffContactEdit()">Edit Contact</button>
</div>
<div class="p-space-sm rounded bg-surface-container-low border border-outline-variant/20 space-y-1.5">
<div class="flex justify-between items-center text-[13px]">
<span class="text-secondary">Work Email</span>
<span class="font-code-num text-[12px] font-semibold text-on-surface select-all"><?= htmlspecialchars($inspectedStaff['email']) ?></span>
</div>
<div class="flex justify-between items-center text-[13px]">
<span class="text-secondary">Full Name</span>
<span class="staff-view-field font-medium text-on-surface"><?= htmlspecialchars($inspectedStaff['name']) ?></span>
<input name="staff_name" value="<?= htmlspecialchars($inspectedStaff['name']) ?>" class="staff-edit-field hidden h-7 px-2 rounded border border-outline-variant/40 text-xs text-on-surface w-44" type="text">
</div>
<div class="flex justify-between items-center text-[13px]">
<span class="text-secondary">Department</span>
<span class="staff-view-field font-medium text-on-surface"><?= htmlspecialchars($inspectedStaff['department']) ?></span>
<input name="staff_department" value="<?= htmlspecialchars($inspectedStaff['department']) ?>" class="staff-edit-field hidden h-7 px-2 rounded border border-outline-variant/40 text-xs text-on-surface w-44" type="text">
</div>
<div class="flex justify-between items-center text-[13px]">
<span class="text-secondary">Work Phone</span>
<span class="staff-view-field font-code-num text-[12px] text-on-surface"><?= htmlspecialchars($inspectedStaff['phone']) ?></span>
<input name="staff_phone" value="<?= htmlspecialchars($inspectedStaff['phone']) ?>" class="staff-edit-field hidden h-7 px-2 rounded border border-outline-variant/40 text-xs font-code-num text-on-surface w-44" type="text">
</div>
<div class="flex justify-between items-center text-[13px]">
<span class="text-secondary">Work Station</span>
<span class="font-medium text-on-surface"><?= htmlspecialchars($inspectedStaff['station']) ?></span>
</div>
</div>
</div>
<!-- Section B: Role Assignment & Granular Overrides -->
<?php
$savedFlags = is_array($inspectedStaff['permissions']['flags'] ?? null) ? $inspectedStaff['permissions']['flags'] : ['pipeline_approval', 'gov_id_audit', 'schedule_meet_greet'];
$canFinalSign = in_array($inspectedStaff['role'], ['Super Administration', 'Shelter Admin'], true);
$canMedical = in_array($inspectedStaff['role'], ['Super Administration', 'Shelter Admin', 'Shelter Caretaker'], true);
?>
<div class="flex flex-col gap-2 staff-mod staff-mod-perm">
<div class="flex items-center justify-between">
<span class="font-label-sm text-label-sm text-secondary uppercase font-bold tracking-wider">Role Matrix &amp; Overrides</span>
<span class="font-code-num text-[11px] text-amber-700 bg-amber-50 px-1.5 py-0.2 rounded border border-amber-200"><?= htmlspecialchars($inspectedStaff['tier']) ?></span>
</div>
<div class="space-y-2">
<label class="block font-label-sm text-[11px] text-secondary font-semibold">Assigned Access Profile</label>
<select name="assigned_role_profile" class="w-full h-8 px-2.5 rounded bg-surface-container-lowest border border-outline-variant/40 font-body-sm text-body-sm text-on-surface font-medium focus:outline-none focus:border-primary">
<option value="Tier 1: Super Administration (Root Access)" <?= ($inspectedStaff['role'] === 'Super Administration') ? 'selected=""' : '' ?>>Tier 1: Super Administration (Root Access)</option>
<option value="Tier 1: Shelter Admin (Full Access)" <?= ($inspectedStaff['role'] === 'Shelter Admin') ? 'selected=""' : '' ?>>Tier 1: Shelter Admin (Full Access)</option>
<option value="Tier 2: Adoption Screener (Vetting Access)" <?= ($inspectedStaff['role'] === 'Adoption Screener') ? 'selected=""' : '' ?>>Tier 2: Adoption Screener (Vetting Access)</option>
<option value="Tier 3: Shelter Caretaker (Pet & Health Log Access)" <?= ($inspectedStaff['role'] === 'Shelter Caretaker') ? 'selected=""' : '' ?>>Tier 3: Shelter Caretaker (Pet &amp; Health Log Access)</option>
<option value="Tier 4: Home Inspector (Field Verification Access)" <?= ($inspectedStaff['role'] === 'Home Inspector') ? 'selected=""' : '' ?>>Tier 4: Home Inspector (Field Verification Access)</option>
</select>
</div>
<!-- Granular Checkbox Permissions -->
<div class="mt-2 space-y-2">
<span class="block font-label-sm text-[11px] text-secondary uppercase tracking-wider font-semibold">Granular Access Flags</span>
<!-- Active Toggle 1 -->
<label class="flex items-start gap-2.5 p-2 rounded hover:bg-surface-container-low transition-colors cursor-pointer border border-outline-variant/20">
<input name="perm_flags[]" value="pipeline_approval" <?= in_array('pipeline_approval', $savedFlags, true) ? 'checked=""' : '' ?> class="mt-0.5 rounded text-primary focus:ring-primary accent-primary h-4 w-4" type="checkbox"/>
<div class="flex flex-col">
<span class="font-body-sm text-[12px] font-semibold text-on-surface leading-tight">Application Pipeline Approval (Stage 1-3)</span>
<span class="font-label-sm text-[11px] text-secondary">Permits moving applicants through preliminary reviews</span>
</div>
</label>
<!-- Active Toggle 2 -->
<label class="flex items-start gap-2.5 p-2 rounded hover:bg-surface-container-low transition-colors cursor-pointer border border-outline-variant/20">
<input name="perm_flags[]" value="gov_id_audit" <?= in_array('gov_id_audit', $savedFlags, true) ? 'checked=""' : '' ?> class="mt-0.5 rounded text-primary focus:ring-primary accent-primary h-4 w-4" type="checkbox"/>
<div class="flex flex-col">
<span class="font-body-sm text-[12px] font-semibold text-on-surface leading-tight">Gov ID &amp; Barangay Clearance Verification</span>
<span class="font-label-sm text-[11px] text-secondary">Authorized to inspect PhilSys IDs and landlord consent letters</span>
</div>
</label>
<!-- Active Toggle 3 -->
<label class="flex items-start gap-2.5 p-2 rounded hover:bg-surface-container-low transition-colors cursor-pointer border border-outline-variant/20">
<input name="perm_flags[]" value="schedule_meet_greet" <?= in_array('schedule_meet_greet', $savedFlags, true) ? 'checked=""' : '' ?> class="mt-0.5 rounded text-primary focus:ring-primary accent-primary h-4 w-4" type="checkbox"/>
<div class="flex flex-col">
<span class="font-body-sm text-[12px] font-semibold text-on-surface leading-tight">Schedule Meet &amp; Greet Sessions</span>
<span class="font-label-sm text-[11px] text-secondary">Direct calendar booking access for shelter visitation rooms</span>
</div>
</label>
<!-- Toggle 4: Final Contract Sign-off -->
<label class="flex items-start gap-2.5 p-2 rounded <?= $canFinalSign ? 'hover:bg-surface-container-low cursor-pointer' : 'bg-surface-container/50 cursor-not-allowed opacity-75' ?> border border-outline-variant/20">
<input name="perm_flags[]" value="final_contract" <?= ($canFinalSign || in_array('final_contract', $savedFlags, true)) ? 'checked=""' : '' ?> <?= $canFinalSign ? '' : 'disabled=""' ?> class="mt-0.5 rounded text-primary focus:ring-primary accent-primary h-4 w-4 <?= $canFinalSign ? '' : 'opacity-40' ?>" type="checkbox"/>
<div class="flex flex-col">
<div class="flex items-center gap-1.5">
<span class="font-body-sm text-[12px] font-semibold <?= $canFinalSign ? 'text-on-surface' : 'text-secondary' ?> leading-tight">Final Contract Sign-off</span>
<?php if (!$canFinalSign): ?>
<span class="material-symbols-outlined text-[13px] text-primary">lock</span>
<?php endif; ?>
</div>
<span class="font-label-sm text-[10px] text-primary font-bold uppercase tracking-wide"><?= $canFinalSign ? 'Active Clearance Granted' : 'Requires Tier 1 Shelter Admin Clearance' ?></span>
</div>
</label>
<!-- Toggle 5: Modify Pet Medical & Clinical Records -->
<label class="flex items-start gap-2.5 p-2 rounded <?= $canMedical ? 'hover:bg-surface-container-low cursor-pointer' : 'bg-surface-container/50 cursor-not-allowed opacity-75' ?> border border-outline-variant/20">
<input name="perm_flags[]" value="medical_records" <?= ($canMedical || in_array('medical_records', $savedFlags, true)) ? 'checked=""' : '' ?> <?= $canMedical ? '' : 'disabled=""' ?> class="mt-0.5 rounded text-primary focus:ring-primary accent-primary h-4 w-4 <?= $canMedical ? '' : 'opacity-40' ?>" type="checkbox"/>
<div class="flex flex-col">
<div class="flex items-center gap-1.5">
<span class="font-body-sm text-[12px] font-semibold <?= $canMedical ? 'text-on-surface' : 'text-secondary' ?> leading-tight">Modify Pet Medical &amp; Clinical Records</span>
<?php if (!$canMedical): ?>
<span class="material-symbols-outlined text-[13px] text-emerald-700">lock</span>
<?php endif; ?>
</div>
<span class="font-label-sm text-[10px] text-emerald-800 font-bold uppercase tracking-wide"><?= $canMedical ? 'Active Medical Clearance' : 'Requires Caretaker / Clinical Scope' ?></span>
</div>
</label>
</div>
</div>
<!-- Section C: Security & Authentication Controls -->
<div class="flex flex-col gap-2 staff-mod staff-mod-perm">
<span class="font-label-sm text-label-sm text-secondary uppercase font-bold tracking-wider">Authentication &amp; Security Shield</span>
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
<span class="font-code-num text-on-surface font-semibold"><?= ($inspectedStaff['role'] === 'Super Administration') ? '15 Min (Root Policy)' : '30 Min Inactivity' ?></span>
</div>
<div class="flex items-center justify-between text-[12px] text-secondary">
<span>IP Whitelist Boundary</span>
<span class="font-code-num text-on-surface font-semibold">Quezon City HQ (PH-MNL-QC LAN)</span>
</div>
</div>
</div>
<!-- Section D: Recent Access & Action Trail -->
<div class="flex flex-col gap-2 staff-mod staff-mod-audit">
<span class="font-label-sm text-label-sm text-secondary uppercase font-bold tracking-wider">Recent Staff Action Trail</span>
<div class="space-y-2 font-body-sm text-[12px]">
<?php if ($inspectedStaff['role'] === 'Super Administration'): ?>
<div class="flex items-start gap-2 p-1.5 rounded hover:bg-surface-container-low transition-colors">
<span class="material-symbols-outlined text-[16px] text-emerald-700 shrink-0 mt-0.5">verified_user</span>
<div class="flex flex-col flex-1">
<span class="text-on-surface font-medium">Root session authenticated on Adoptly PH Console</span>
<div class="flex items-center justify-between text-[11px] text-secondary">
<span class="font-code-num">#AUTH-ROOT</span>
<span class="font-code-num">Active PHT</span>
</div>
</div>
</div>
<?php endif; ?>
<?php if (!empty($recentApps)): ?>
<?php foreach ($recentApps as $rApp): ?>
<div class="flex items-start gap-2 p-1.5 rounded hover:bg-surface-container-low transition-colors">
<span class="material-symbols-outlined text-[16px] text-primary shrink-0 mt-0.5">fact_check</span>
<div class="flex flex-col flex-1">
<span class="text-on-surface font-medium">Reviewed <?= htmlspecialchars((string)($rApp['applicant_name'] ?? 'Adopter')) ?> &rarr; <?= htmlspecialchars((string)($rApp['pet_name'] ?? 'Pet')) ?></span>
<div class="flex items-center justify-between text-[11px] text-secondary">
<span class="font-code-num"><?= htmlspecialchars((string)($rApp['reference_id'] ?? '#APP')) ?></span>
<span class="font-code-num"><?= htmlspecialchars(!empty($rApp['updated_at']) ? date('M d, g:i A', strtotime((string)$rApp['updated_at'])) . ' PHT' : 'Recent') ?></span>
</div>
</div>
</div>
<?php endforeach; ?>
<?php else: ?>
<div class="flex items-start gap-2 p-1.5 rounded hover:bg-surface-container-low transition-colors">
<span class="material-symbols-outlined text-[16px] text-emerald-700 shrink-0 mt-0.5">security</span>
<div class="flex flex-col flex-1">
<span class="text-on-surface font-medium">Validated RBAC role permissions &amp; Quezon City shelter roster</span>
<div class="flex items-center justify-between text-[11px] text-secondary">
<span class="font-code-num">#SEC-PH01</span>
<span class="font-code-num">Active Today (PHT)</span>
</div>
</div>
</div>
<?php endif; ?>
</div>
</div>
<!-- Section E: Staff Action Bar -->
<div class="pt-2 border-t border-outline-variant/20 flex items-center justify-between gap-2">
<button form="staff-status-toggle-form" onclick="return confirm('Update activation status for <?= htmlspecialchars(addslashes($inspectedStaff['name'])) ?>?');" class="h-8 px-3 rounded bg-surface-container-lowest border <?= ($inspectedStaff['status'] ?? 'active') === 'suspended' ? 'border-emerald-300 text-emerald-700 hover:bg-emerald-50' : 'border-error/40 text-error hover:bg-error-container hover:text-on-error-container' ?> font-label-md text-label-md transition-colors flex items-center gap-1" type="submit">
<span class="material-symbols-outlined text-[16px]"><?= ($inspectedStaff['status'] ?? 'active') === 'suspended' ? 'check_circle' : 'block' ?></span>
<?= ($inspectedStaff['status'] ?? 'active') === 'suspended' ? 'Reactivate Account' : 'Suspend Account' ?>
</button>
<button class="h-8 px-4 rounded bg-primary text-on-primary font-label-md text-label-md font-semibold hover:bg-primary-container transition-colors flex items-center gap-1 shadow-sm" type="submit">
<span class="material-symbols-outlined text-[16px]">save</span>
Save &amp; Update Permissions
</button>
</div>
</div>
</form>
<form method="POST" action="STAFF_ACCESS_AND_ROLE_PERMISION_.php" id="staff-status-toggle-form" class="hidden">
<input type="hidden" name="action" value="toggle_status">
<input type="hidden" name="staff_db_id" value="<?= (int)($inspectedStaff['db_id'] ?? 0) ?>">
<input type="hidden" name="inspect_key" value="<?= htmlspecialchars($inspectedStaff['key']) ?>">
<input type="hidden" name="new_status" value="<?= ($inspectedStaff['status'] ?? 'active') === 'suspended' ? 'active' : 'suspended' ?>">
</form>
</div>
</div>
</div>
</div>
</div></main></div>

<script>
function toggleStaffContactEdit() {
  document.querySelectorAll('.staff-view-field').forEach(function(el) { el.classList.toggle('hidden'); });
  document.querySelectorAll('.staff-edit-field').forEach(function(el) { el.classList.toggle('hidden'); });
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
function filterStaffTable() {
  var term = (document.getElementById('staffSearchInput') ? document.getElementById('staffSearchInput').value : '').toLowerCase().trim();
  var role = (document.getElementById('roleFilterSelect') ? document.getElementById('roleFilterSelect').value : '').toLowerCase().trim();
  var status = (document.getElementById('statusFilterSelect') ? document.getElementById('statusFilterSelect').value : '').toLowerCase().trim();
  var twofa = (document.getElementById('twofaFilterSelect') ? document.getElementById('twofaFilterSelect').value : '').toLowerCase().trim();
  var rows = document.querySelectorAll('#staffTableBody tr');
  var visibleCount = 0;

  rows.forEach(function(row) {
    var text = row.innerText.toLowerCase();
    var rowRole = (row.getAttribute('data-role') || '').toLowerCase();
    var rowStatus = (row.getAttribute('data-status') || '').toLowerCase();
    var rowSecurity = (row.getAttribute('data-security') || '').toLowerCase();

    var matchSearch = !term || text.indexOf(term) !== -1;
    var matchRole = !role || rowRole.indexOf(role) !== -1;
    var matchStatus = !status || rowStatus.indexOf(status) !== -1;
    var matchTwofa = !twofa || rowSecurity.indexOf(twofa) !== -1;

    if (matchSearch && matchRole && matchStatus && matchTwofa) {
      row.style.display = '';
      visibleCount++;
    } else {
      row.style.display = 'none';
    }
  });

  var countSpan = document.getElementById('showingCount');
  if (countSpan) {
    countSpan.textContent = 'Showing ' + visibleCount + ' of ' + rows.length;
  }
}
</script>
</body></html>
