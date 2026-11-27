<?php
header('Content-Type: text/html; charset=UTF-8');
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/admin_helpers.php';

if (isset($_GET['logout'])) {
    if (function_exists('db_clear_remember_admin_cookie')) {
        db_clear_remember_admin_cookie((int)($_SESSION['admin_id'] ?? 0));
    }
    unset(
        $_SESSION['admin_logged_in'],
        $_SESSION['admin_raw_login'],
        $_SESSION['admin_username'],
        $_SESSION['admin_user'],
        $_SESSION['admin_role'],
        $_SESSION['admin_email'],
        $_SESSION['admin_id'],
        $_SESSION['admin_last_activity'],
        $_SESSION['read_alerts'],
        $_SESSION['resolved_alerts'],
        $_SESSION['intake_draft'],
        $_SESSION['flash']
    );
    header('Location: LOG_IN_ADMIN.php?logged_out=1');
    exit;
}

// Auto-restore remembered admin session on GET (not right after explicit logout/error)
if ($_SERVER['REQUEST_METHOD'] === 'GET' && empty($_SESSION['admin_logged_in']) && empty($_GET['logged_out']) && empty($_GET['error']) && function_exists('db_try_auto_login_remembered_admin')) {
    $rememberedStaff = db_try_auto_login_remembered_admin();
    if ($rememberedStaff) {
        $_SESSION['admin_logged_in'] = true;
        $_SESSION['admin_last_activity'] = time();
        $_SESSION['admin_email'] = (string)($rememberedStaff['email'] ?? '');
        $_SESSION['admin_raw_login'] = (string)($rememberedStaff['email'] ?? '');
        $profile = function_exists('admin_format_staff_record')
            ? admin_format_staff_record($rememberedStaff, (string)($rememberedStaff['email'] ?? ''))
            : get_logged_in_admin_profile();
        $_SESSION['admin_username'] = $profile['name'];
        $_SESSION['admin_user'] = $profile['name'];
        $_SESSION['admin_role'] = $profile['role'];
        $_SESSION['admin_email'] = $profile['email'];
        $_SESSION['admin_id'] = (int)($rememberedStaff['id'] ?? $profile['db_id'] ?? 0);
        header('Location: v1_dashboard.php');
        exit;
    }
}

$loginError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $adminInput = trim($_POST['admin_username'] ?? $_POST['adminEmail'] ?? $_POST['email'] ?? '');
    $adminPassword = (string)($_POST['admin_password'] ?? $_POST['password'] ?? '');
    $rememberAdmin = !empty($_POST['remember_me']);
    $isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH'])
        || (isset($_SERVER['CONTENT_TYPE']) && strpos($_SERVER['CONTENT_TYPE'], 'application/json') !== false)
        || isset($_POST['ajax']);

    $staff = ($adminInput !== '' && $adminPassword !== '') ? db_authenticate_staff($adminInput, $adminPassword) : null;
    if ($staff) {
        unset(
            $_SESSION['admin_email'],
            $_SESSION['admin_username'],
            $_SESSION['admin_user'],
            $_SESSION['admin_role'],
            $_SESSION['admin_id'],
            $_SESSION['admin_raw_login']
        );
        $_SESSION['admin_logged_in'] = true;
        $_SESSION['admin_last_activity'] = time();
        $_SESSION['admin_email'] = (string)($staff['email'] ?? '');
        $_SESSION['admin_raw_login'] = (string)($staff['email'] ?? '');
        $profile = function_exists('admin_format_staff_record')
            ? admin_format_staff_record($staff, (string)($staff['email'] ?? ''))
            : get_logged_in_admin_profile();
        $_SESSION['admin_username'] = $profile['name'];
        $_SESSION['admin_user'] = $profile['name'];
        $_SESSION['admin_role'] = $profile['role'];
        $_SESSION['admin_email'] = $profile['email'];
        $_SESSION['admin_id'] = (int)($staff['id'] ?? $profile['db_id'] ?? 0);

        if ($rememberAdmin && function_exists('db_set_remember_admin_cookie')) {
            db_set_remember_admin_cookie((int)$_SESSION['admin_id'], 14);
        } elseif (function_exists('db_clear_remember_admin_cookie')) {
            db_clear_remember_admin_cookie((int)$_SESSION['admin_id']);
        }

        if ($isAjax) {
            header('Content-Type: application/json');
            echo json_encode([
                'status' => 'success',
                'username' => $profile['name'],
                'role' => $profile['role'],
                'email' => $profile['email'],
            ]);
            exit;
        }

        header('Location: v1_dashboard.php');
        exit;
    }

    $loginError = ($adminInput === '' || $adminPassword === '')
        ? 'Administrator email/ID and password are required.'
        : 'Invalid administrator credentials or inactive staff account.';
    if ($isAjax) {
        http_response_code(401);
        header('Content-Type: application/json');
        echo json_encode([
            'status' => 'error',
            'message' => $loginError,
        ]);
        exit;
    }
}
$savedAdminName = (string)($_POST['admin_username'] ?? $_SESSION['admin_raw_login'] ?? '');
?>
<!DOCTYPE html><html lang="en" style=""><head><meta charset="utf-8"><meta content="width=device-width, initial-scale=1.0" name="viewport"><link href="../assets/vendor/fonts/fonts.css" rel="stylesheet"><link href="../assets/vendor/fonts/material-symbols.css" rel="stylesheet"><style>@layer base{html,body{margin:0;padding:0;}body{overscroll-behavior:none;}main>:first-child{margin-top:0!important;}main>:last-child{margin-bottom:0!important;}}::-webkit-scrollbar{display:none;}</style><script src="../assets/vendor/tailwindcss.js"></script><script id="tailwind-config">tailwind.config = {
  darkMode: "class",
  theme: {
    extend: {
      "colors": {
        "tertiary-container": "#007bb9",
        "primary": "#a8312a",
        "outline": "#8c716d",
        "surface-variant": "#d3e4fe",
        "secondary": "#515f74",
        "tertiary-fixed": "#cce5ff",
        "surface-tint": "#ab342c",
        "on-secondary-fixed": "#0d1c2f",
        "primary-container": "#c94940",
        "on-background": "#0b1c30",
        "inverse-primary": "#ffb4ab",
        "surface-container-low": "#eff4ff",
        "background": "#f8f9ff",
        "surface-container-highest": "#d3e4fe",
        "on-tertiary-fixed-variant": "#004b73",
        "secondary-container": "#d5e3fd",
        "error-container": "#ffdad6",
        "on-tertiary-fixed": "#001d31",
        "primary-fixed": "#ffdad6",
        "surface": "#f8f9ff",
        "surface-container-high": "#dce9ff",
        "on-secondary": "#ffffff",
        "surface-dim": "#cbdbf5",
        "on-surface-variant": "#58413e",
        "on-primary-fixed-variant": "#8a1b18",
        "tertiary-fixed-dim": "#93ccff",
        "secondary-fixed": "#d5e3fd",
        "outline-variant": "#dfbfbb",
        "on-secondary-container": "#57657b",
        "on-secondary-fixed-variant": "#3a485c",
        "on-error-container": "#93000a",
        "on-primary-fixed": "#410002",
        "surface-bright": "#f8f9ff",
        "on-tertiary": "#ffffff",
        "tertiary": "#006194",
        "on-surface": "#0b1c30",
        "on-primary-container": "#fffbff",
        "inverse-surface": "#213145",
        "primary-fixed-dim": "#ffb4ab",
        "surface-container": "#e5eeff",
        "surface-container-lowest": "#ffffff",
        "on-error": "#ffffff",
        "error": "#ba1a1a",
        "on-tertiary-container": "#fdfcff",
        "on-primary": "#ffffff",
        "inverse-on-surface": "#eaf1ff",
        "secondary-fixed-dim": "#b9c7e0"
      },
      "borderRadius": {
        "DEFAULT": "0.125rem",
        "lg": "0.25rem",
        "xl": "0.5rem",
        "full": "0.75rem"
      },
      "spacing": {
        "space-lg": "1rem",
        "margin": "1rem",
        "space-md": "0.75rem",
        "space-xs": "0.25rem",
        "space-sm": "0.5rem",
        "space-xl": "1.5rem",
        "gutter": "1rem",
        "margin-desktop": "2rem",
        "gutter-desktop": "1.5rem"
      },
      "fontFamily": {
        "headline-xl": [
          "Hanken Grotesk"
        ],
        "headline-sm": [
          "Hanken Grotesk"
        ],
        "label-sm": [
          "Hanken Grotesk"
        ],
        "body-sm": [
          "Hanken Grotesk"
        ],
        "headline-lg-mobile": [
          "Hanken Grotesk"
        ],
        "headline-md": [
          "Hanken Grotesk"
        ],
        "label-md": [
          "Hanken Grotesk"
        ],
        "code-num": [
          "JetBrains Mono"
        ],
        "headline-lg": [
          "Hanken Grotesk"
        ],
        "body-md": [
          "Hanken Grotesk"
        ],
        "body-lg": [
          "Hanken Grotesk"
        ]
      },
      "fontSize": {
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
        "label-sm": [
          "11px",
          {
            "lineHeight": "14px",
            "letterSpacing": "0.04em",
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
        "headline-lg-mobile": [
          "20px",
          {
            "lineHeight": "28px",
            "letterSpacing": "-0.01em",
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
        "label-md": [
          "12px",
          {
            "lineHeight": "16px",
            "letterSpacing": "0.02em",
            "fontWeight": "600"
          }
        ],
        "code-num": [
          "12px",
          {
            "lineHeight": "16px",
            "fontWeight": "500"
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
        "body-md": [
          "14px",
          {
            "lineHeight": "20px",
            "fontWeight": "400"
          }
        ],
        "body-lg": [
          "16px",
          {
            "lineHeight": "24px",
            "fontWeight": "400"
          }
        ]
      }
    }
  }
};</script></head><body class="bg-[#FAF7F5] font-body-md text-[#221B1A] antialiased min-h-screen flex flex-col justify-between selection:bg-primary-container selection:text-on-primary-container"><header class="w-full bg-white/90 backdrop-blur-md border-b border-[#F2ECE7] shadow-sm sticky top-0 z-20"><div class="w-full px-6 md:px-10 h-16 flex items-center justify-between"><a href="../Html/index.html" class="flex items-center gap-space-sm hover:opacity-90 transition-opacity" title="Adoptly Home"><div class="w-8 h-8 bg-[#E05A4F] flex items-center justify-center rounded-lg shadow-sm shadow-[#E05A4F]/20"><span class="material-symbols-outlined text-white text-[19px]">pets</span></div><div class="flex flex-col"><span class="font-headline-sm text-headline-sm uppercase tracking-wider text-[#221B1A] font-bold leading-none">Adoptly</span><span class="font-label-sm text-label-sm uppercase tracking-widest text-[#E05A4F] font-semibold leading-tight mt-0.5">Admin System</span></div></a><div class="flex items-center gap-space-md"></div></div></header><main class="w-full flex-1 flex flex-col items-center justify-center relative px-4 py-8 overflow-hidden"><div class="w-full flex-1 flex items-center justify-center relative"><div class="absolute inset-0 pointer-events-none opacity-40 [background-image:radial-gradient(#E05A4F_1px,transparent_1px)] [background-size:24px_24px]"></div><div class="relative z-10 w-full max-w-xl bg-white border border-[#EFE8E3] shadow-[0_20px_50px_-12px_rgba(224,90,79,0.12),0_4px_20px_rgba(34,27,26,0.05)] rounded-2xl overflow-hidden"><div class="p-8 sm:p-12 flex flex-col gap-7"><div class="flex flex-col items-center text-center"><div class="relative mb-5"><div class="w-20 h-20 bg-[#FDF2F1] border border-[#FADCD8] text-[#E05A4F] rounded-2xl flex items-center justify-center shadow-md shadow-[#E05A4F]/15"><span class="material-symbols-outlined text-[42px]" style="font-variation-settings: 'FILL' 1;">admin_panel_settings</span></div></div><h1 class="font-headline-lg text-2xl sm:text-3xl text-[#221B1A] font-bold tracking-tight">System Administration</h1><p class="font-body-md text-base text-[#736360] mt-2 max-w-sm">Sign in to manage shelter operations and staff credentials.</p></div><div id="loginErrorBanner" class="<?= $loginError !== '' ? '' : 'hidden ' ?>p-3.5 rounded-xl bg-error-container/70 border border-error/30 text-on-error-container text-sm font-medium flex items-center gap-2 text-left" role="alert"><span class="material-symbols-outlined text-error text-[20px] shrink-0">error</span><span id="loginErrorText"><?= htmlspecialchars($loginError, ENT_QUOTES, 'UTF-8') ?></span></div><form class="flex flex-col gap-5" id="authForm" method="POST" action="LOG_IN_ADMIN.php" novalidate="" onsubmit="event.preventDefault(); triggerAuth();"><div class="flex flex-col gap-2 text-left"><div class="flex items-center justify-between"><label class="font-label-md text-sm uppercase tracking-wider text-[#221B1A] font-semibold" for="adminEmail">Admin Username / Email</label></div><div class="relative flex items-center bg-white border border-[#E3DBD5] rounded-xl focus-within:border-[#E05A4F] focus-within:ring-2 focus-within:ring-[#E05A4F]/20 transition-all"><div class="absolute left-4 text-[#E05A4F] flex items-center pointer-events-none"><span class="material-symbols-outlined text-[22px]">account_circle</span></div><input class="w-full h-14 pl-12 pr-4 text-[#221B1A] bg-transparent font-body-md text-base placeholder:text-outline focus:outline-none rounded-xl" id="adminEmail" name="admin_username" placeholder="spmatienzo@adoptly.ph" required="" type="text" value="<?= htmlspecialchars($savedAdminName, ENT_QUOTES, 'UTF-8') ?>"></div></div><div class="flex flex-col gap-2 text-left"><div class="flex items-center justify-between"><label class="font-label-md text-sm uppercase tracking-wider text-[#221B1A] font-semibold" for="adminPassword">Password</label></div><div class="relative flex items-center bg-white border border-[#E3DBD5] rounded-xl focus-within:border-[#E05A4F] focus-within:ring-2 focus-within:ring-[#E05A4F]/20 transition-all"><div class="absolute left-4 text-[#E05A4F] flex items-center pointer-events-none"><span class="material-symbols-outlined text-[22px]">key</span></div><input class="w-full h-14 pl-12 pr-12 text-[#221B1A] bg-transparent font-body-md text-base placeholder:text-outline focus:outline-none rounded-xl" id="adminPassword" name="admin_password" placeholder="••••••••••••••••" required="" type="password"><button aria-label="Toggle password visibility" class="absolute right-3 text-[#8A7976] hover:text-[#E05A4F] p-2 rounded-lg transition-colors" id="togglePasswordBtn" onclick="togglePasscodeVisibility()" type="button"><span class="material-symbols-outlined text-[22px] block" id="eyeIcon">visibility</span></button></div></div><div class="flex items-start gap-2 mt-1 select-none"><label class="relative flex items-center justify-center cursor-pointer mt-0.5"><input checked="" class="peer sr-only" id="trustStation" name="remember_me" value="1" type="checkbox"><div class="w-5 h-5 bg-[#F2ECE7] border border-[#DBD2CB] rounded peer-checked:bg-[#E05A4F] peer-checked:border-[#E05A4F] peer-focus-visible:ring-2 peer-focus-visible:ring-[#E05A4F] flex items-center justify-center transition-colors"><span class="material-symbols-outlined text-white text-[15px] opacity-0 peer-checked:opacity-100 font-bold">check</span></div></label><label class="cursor-pointer font-body-md text-sm text-[#736360] leading-snug" for="trustStation">Remember this device</label></div><div class="mt-2 flex flex-col gap-4"><button class="w-full h-14 bg-[#E05A4F] hover:bg-[#c94a40] text-white font-headline-sm text-base uppercase tracking-wider rounded-xl flex items-center justify-center gap-2 transition-colors group shadow-md shadow-[#E05A4F]/25 active:scale-[0.99]" id="loginSubmitBtn" type="submit"><span class="font-semibold text-base" id="btnLabel">Log In</span><span class="material-symbols-outlined text-[20px] group-hover:translate-x-1 transition-transform">arrow_forward</span></button><div class="text-center pt-1"><a class="font-body-md text-sm text-[#736360] hover:text-[#E05A4F] transition-colors underline underline-offset-4 decoration-[#DFBFBB] hover:decoration-[#E05A4F]" href="#recovery-dialog" onclick="event.preventDefault(); showAuditModal('Contact your Quezon City HQ Super Administrator to reset your staff credentials.');">Forgot password?</a></div></div></form></div></div><div class="fixed bottom-6 right-6 z-50 pointer-events-none opacity-0 translate-y-4 transition-all duration-300 bg-inverse-surface text-inverse-on-surface px-4 py-3 rounded-xl shadow-lg flex items-center gap-2 max-w-sm border border-white/10" id="systemToast"><span class="material-symbols-outlined text-[#E05A4F] text-[20px]">info</span><div class="flex flex-col"><span class="font-label-sm text-label-sm uppercase tracking-wider font-bold text-white" id="toastTitle">System Broadcast</span><span class="font-body-sm text-body-sm text-inverse-on-surface/90 text-left" id="toastMessage">Default Notification</span></div></div></div>
<script>
  var toastTimer = null;

  function setInlineLoginError(msg) {
    var banner = document.getElementById('loginErrorBanner');
    var textEl = document.getElementById('loginErrorText');
    if (!banner || !textEl) return;
    if (msg) {
      textEl.textContent = msg;
      banner.classList.remove('hidden');
    } else {
      textEl.textContent = '';
      banner.classList.add('hidden');
    }
  }

  function togglePasscodeVisibility() {
    var passInput = document.getElementById('adminPassword');
    var icon = document.getElementById('eyeIcon');
    if (passInput.type === 'password') {
      passInput.type = 'text';
      icon.textContent = 'visibility_off';
    } else {
      passInput.type = 'password';
      icon.textContent = 'visibility';
    }
  }

  function triggerAuth() {
    var email = document.getElementById('adminEmail').value.trim();
    var password = document.getElementById('adminPassword').value;
    var btn = document.getElementById('loginSubmitBtn');
    var label = document.getElementById('btnLabel');

    setInlineLoginError('');
    if (!email || !password.trim()) {
      var errEmpty = 'Input error: Administrator email/ID and password are required.';
      setInlineLoginError(errEmpty);
      showAuditModal(errEmpty);
      return;
    }

    label.textContent = 'VERIFYING CREDENTIALS...';
    btn.classList.add('opacity-80', 'pointer-events-none');

    var trustEl = document.getElementById('trustStation');
    var formData = new FormData();
    formData.append('admin_username', email);
    formData.append('admin_password', password);
    if (trustEl && trustEl.checked) {
      formData.append('remember_me', '1');
    }
    formData.append('ajax', '1');

    fetch('LOG_IN_ADMIN.php', {
      method: 'POST',
      body: formData
    })
    .then(function(res) { return res.json(); })
    .then(function(data) {
      if (data && data.status === 'success') {
        setInlineLoginError('');
        label.textContent = 'AUTHENTICATED // REDIRECTING...';
        btn.classList.remove('bg-on-surface');
        btn.classList.add('bg-tertiary');
        showAuditModal('Credentials verified. Opening Admin Portal for ' + (data.username || email) + '.');
        setTimeout(function() { window.location.href = 'v1_dashboard.php'; }, 700);
      } else {
        label.textContent = 'Log In';
        btn.classList.remove('opacity-80', 'pointer-events-none', 'bg-tertiary');
        var errMsg = (data && data.message) ? data.message : 'Invalid administrator credentials.';
        setInlineLoginError(errMsg);
        showAuditModal(errMsg);
      }
    })
    .catch(function() {
      label.textContent = 'Log In';
      btn.classList.remove('opacity-80', 'pointer-events-none');
      var netErr = 'Unable to verify credentials. Please try again.';
      setInlineLoginError(netErr);
      showAuditModal(netErr);
    });
  }

  function triggerSSOHandshake() {
    showAuditModal('Initiating WebAuthn handshake. Insert your YubiKey or authenticate via hardware biometrics.');
  }

  function showAuditModal(msg) {
    var toast = document.getElementById('systemToast');
    var toastMsg = document.getElementById('toastMessage');
    if (!toast || !toastMsg) return;
    if (toastTimer) {
      clearTimeout(toastTimer);
      toastTimer = null;
    }
    toastMsg.textContent = msg;
    toast.classList.remove('translate-y-4', 'translate-y-20', 'opacity-0', 'pointer-events-none');
    toast.classList.add('translate-y-0', 'opacity-100');

    toastTimer = setTimeout(function() {
      toast.classList.remove('translate-y-0', 'opacity-100');
      toast.classList.add('translate-y-4', 'opacity-0', 'pointer-events-none');
      toastTimer = null;
    }, 4500);
  }
  document.addEventListener('DOMContentLoaded', function() {
    <?php if ($loginError !== ''): ?>
      showAuditModal(<?= json_encode($loginError, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>);
    <?php elseif (($_GET['error'] ?? '') === 'session_expired'): ?>
      showAuditModal('Your admin session expired due to inactivity. Please log in again.');
    <?php elseif (($_GET['error'] ?? '') === 'unverified'): ?>
      showAuditModal('Please sign in with an active verified staff account.');
    <?php elseif (!empty($_GET['logged_out'])): ?>
      showAuditModal('Signed out cleanly from Adoptly Admin Console.');
    <?php endif; ?>
  });
</script></main><footer class="w-full bg-white/80 backdrop-blur-md border-t border-[#F2ECE7] py-space-md"><div class="w-full px-6 md:px-10 flex flex-col sm:flex-row items-center justify-between gap-space-sm"><div class="flex items-center gap-space-sm"><span class="font-label-sm text-label-sm text-[#8A7976] tracking-wider">© Adoptly Animal Shelter System</span></div><div class="flex items-center gap-space-lg text-secondary"></div></div></footer>


<script src="../Js/lazy-load.js" async></script>
</body></html>
