<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../database/db.php';
require_once __DIR__ . '/admin_helpers.php';
admin_require_login();
admin_require_permission(['pipeline_approval', 'gov_id_audit'], 'Adoption Review Queue');

if (!function_exists('admin_resolve_doc_preview_list')) {
    /**
     * Route .htaccess-protected adoption-documents URLs through the authenticated admin stream endpoint.
     */
    function admin_resolve_doc_preview_list(array $items, int|string $appIdOrRef, string $docType): array {
        $resolved = [];
        foreach (array_values($items) as $idx => $item) {
            if (!is_array($item)) {
                continue;
            }
            $relPath = (string)($item['path'] ?? $item['url'] ?? '');
            if (str_contains($relPath, 'uploads/adoption-documents/')) {
                $item['url'] = 'ADOPTION_REVIEW_V1.php?view_doc=1&app_id='
                    . rawurlencode((string)$appIdOrRef)
                    . '&doc=' . rawurlencode($docType)
                    . '&idx=' . (int)$idx;
            }
            $resolved[] = $item;
        }
        return $resolved;
    }
}

if (!function_exists('admin_stream_application_document')) {
    /**
     * Serve an authenticated inline preview of an applicant-uploaded document inside uploads/.
     */
    function admin_stream_application_document($appIdOrRef, string $docType, int $index = 0): void {
        if (!in_array($docType, ['gov_id', 'home_proof', 'home_photos', 'vet_ref'], true)) {
            http_response_code(400);
            echo 'Invalid document category.';
            exit;
        }
        $app = db_get_application($appIdOrRef);
        if (!$app) {
            http_response_code(404);
            echo 'Application not found.';
            exit;
        }
        $items = db_get_application_uploaded_photos($app, $docType);
        if (!isset($items[$index])) {
            http_response_code(404);
            echo 'Document attachment not found.';
            exit;
        }
        $rawPath = (string)($items[$index]['path'] ?? $items[$index]['url'] ?? '');
        $cleanRel = ltrim(preg_replace('/^(?:\.\.\/)+/', '', str_replace('\\', '/', $rawPath)), '/');
        $uploadsRoot = realpath(dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads');
        $targetFs = realpath(dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $cleanRel));

        if ($uploadsRoot === false || $targetFs === false || !str_starts_with($targetFs, $uploadsRoot . DIRECTORY_SEPARATOR) || !is_file($targetFs)) {
            http_response_code(404);
            echo 'Uploaded file not found on disk.';
            exit;
        }

        $finfo = function_exists('finfo_open') ? finfo_open(FILEINFO_MIME_TYPE) : false;
        $mime = $finfo ? (string)finfo_file($finfo, $targetFs) : '';
        if ($finfo) {
            finfo_close($finfo);
        }
        $extMap = [
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            'pdf' => 'application/pdf',
        ];
        if ($mime === '' || $mime === 'application/octet-stream') {
            $ext = strtolower(pathinfo($targetFs, PATHINFO_EXTENSION));
            $mime = $extMap[$ext] ?? '';
        }
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'application/pdf'], true)) {
            http_response_code(415);
            echo 'Unsupported document media type.';
            exit;
        }

        $safeDownloadName = preg_replace('/[^A-Za-z0-9._-]/', '_', (string)($items[$index]['name'] ?? basename($targetFs)));
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . (string)filesize($targetFs));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, max-age=300');
        header('Content-Disposition: inline; filename="' . $safeDownloadName . '"');
        readfile($targetFs);
        exit;
    }
}

if (!function_exists('admin_render_full_document_page')) {
    /**
     * Render a standalone themed Full Document Viewer page with a prominent Back button to return to Review.
     */
    function admin_render_full_document_page($appIdOrRef, string $docType, int $index = 0, string $returnTab = 'review_applications', string $openDoc = ''): void {
        if (!in_array($docType, ['gov_id', 'home_proof', 'home_photos', 'vet_ref'], true)) {
            http_response_code(400);
            echo 'Invalid document category.';
            exit;
        }
        $app = db_get_application($appIdOrRef);
        if (!$app) {
            http_response_code(404);
            echo 'Application not found.';
            exit;
        }
        $items = db_get_application_uploaded_photos($app, $docType);
        $index = max(0, $index);
        $docItem = $items[$index] ?? null;

        $appKey = !empty($app['id']) ? (string)$app['id'] : (string)($app['reference_id'] ?? $appIdOrRef);
        $allowedTabs = ['all', 'review_applications', 'verify_documents', 'schedule_interviews', 'record_adoptions'];
        $safeTab = in_array($returnTab, $allowedTabs, true) ? $returnTab : 'review_applications';
        $safeOpenDoc = in_array($openDoc, ['gov_id', 'home_proof', 'home_photos'], true) ? $openDoc : $docType;
        $backHref = 'ADOPTION_REVIEW_V1.php?tab=' . rawurlencode($safeTab)
            . '&app_id=' . rawurlencode($appKey)
            . '&drawer_tab=documents&open_doc=' . rawurlencode($safeOpenDoc);

        $docTitles = [
            'gov_id' => 'Government Photo ID',
            'home_proof' => 'Proof of Home Ownership / Deed',
            'home_photos' => 'Home Living Space & Yard Photo',
            'vet_ref' => 'Veterinary Reference',
        ];
        $docLabel = $docTitles[$docType] ?? 'Applicant Document';
        $applicantName = (string)($app['applicant_name'] ?? 'Applicant');
        $refId = (string)($app['reference_id'] ?? '#APP');
        $streamUrl = 'ADOPTION_REVIEW_V1.php?view_doc=1&app_id=' . rawurlencode($appKey)
            . '&doc=' . rawurlencode($docType)
            . '&idx=' . $index;
        $isPdf = !empty($docItem['is_pdf']) || ($docItem && str_ends_with(strtolower((string)($docItem['path'] ?? $docItem['name'] ?? '')), '.pdf'));
        $fileName = (string)($docItem['name'] ?? 'No File Uploaded');
        $fileSize = (string)($docItem['size'] ?? 'Uploaded Attachment');

        header('Content-Type: text/html; charset=UTF-8');
        ?><!DOCTYPE html>
<html lang="en" class="h-full">
<head>
<meta charset="utf-8"/>
<meta name="viewport" content="width=device-width, initial-scale=1.0"/>
<title>Full Document Viewer - <?= htmlspecialchars($docLabel) ?></title>
<link href="../assets/vendor/fonts/fonts.css" rel="stylesheet"/>
<link href="../assets/vendor/fonts/material-symbols.css" rel="stylesheet"/>
<script src="../assets/vendor/tailwindcss.js"></script>
</head>
<body class="h-full bg-slate-950 text-slate-100 flex flex-col font-['Plus_Jakarta_Sans',sans-serif]">
  <header class="px-4 sm:px-6 py-3 bg-slate-900 border-b border-slate-800 flex flex-wrap items-center justify-between gap-3 shrink-0">
    <div class="flex items-center gap-3 min-w-0">
      <a href="<?= htmlspecialchars($backHref) ?>" id="fullDocBackLink" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 border border-slate-700 text-white text-xs font-bold transition-colors shrink-0">
        <span class="material-symbols-outlined text-[18px]">arrow_back</span>
        <span>Back</span>
      </a>
      <div class="min-w-0">
        <h1 class="text-sm font-bold text-white truncate"><?= htmlspecialchars($docLabel) ?></h1>
        <p class="text-[11px] text-slate-400 truncate"><?= htmlspecialchars($applicantName) ?> • <?= htmlspecialchars($refId) ?> • <?= htmlspecialchars($fileName) ?> (<?= htmlspecialchars($fileSize) ?>)</p>
      </div>
    </div>
    <div class="flex items-center gap-2 shrink-0">
      <?php if ($docItem && !$isPdf): ?>
        <button type="button" onclick="adjustStandaloneZoom(-0.2)" class="px-2.5 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 border border-slate-700 text-xs font-bold cursor-pointer">-</button>
        <span id="standaloneZoomPct" class="text-[11px] font-mono text-slate-300 w-12 text-center">100%</span>
        <button type="button" onclick="adjustStandaloneZoom(0.2)" class="px-2.5 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 border border-slate-700 text-xs font-bold cursor-pointer">+</button>
      <?php endif; ?>
      <?php if ($docItem): ?>
        <a href="<?= htmlspecialchars($streamUrl) ?>" download="<?= htmlspecialchars($fileName) ?>" class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-[#E05A4F] hover:bg-[#c94a3f] text-white text-xs font-bold transition-colors">
          <span class="material-symbols-outlined text-[15px]">download</span>
          <span>Download</span>
        </a>
      <?php endif; ?>
    </div>
  </header>

  <main class="flex-1 overflow-auto p-4 sm:p-6 flex items-center justify-center">
    <?php if (!$docItem): ?>
      <div class="max-w-md w-full bg-slate-900 border border-slate-800 rounded-2xl p-6 text-center space-y-3">
        <span class="material-symbols-outlined text-amber-400 text-[40px]">description</span>
        <h2 class="text-sm font-bold text-white">Document Not Found</h2>
        <p class="text-xs text-slate-400">No uploaded file is available for this document slot.</p>
        <a href="<?= htmlspecialchars($backHref) ?>" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-xs font-bold text-white">
          <span class="material-symbols-outlined text-[16px]">arrow_back</span>
          <span>Back to Review</span>
        </a>
      </div>
    <?php elseif ($isPdf): ?>
      <iframe src="<?= htmlspecialchars($streamUrl) ?>#view=FitH" title="<?= htmlspecialchars($fileName) ?>" class="w-full h-full min-h-[82vh] rounded-xl border border-slate-800 bg-white"></iframe>
    <?php else: ?>
      <img id="standaloneDocImg" src="<?= htmlspecialchars($streamUrl) ?>" alt="<?= htmlspecialchars($fileName) ?>" class="max-w-full max-h-[84vh] object-contain rounded-xl shadow-2xl border border-slate-800 transition-transform duration-150">
    <?php endif; ?>
  </main>

<script>
let standaloneScale = 1;
function adjustStandaloneZoom(delta) {
  standaloneScale = Math.min(3, Math.max(0.4, standaloneScale + delta));
  const img = document.getElementById('standaloneDocImg');
  const pct = document.getElementById('standaloneZoomPct');
  if (img) img.style.transform = `scale(${standaloneScale.toFixed(2)})`;
  if (pct) pct.textContent = `${Math.round(standaloneScale * 100)}%`;
}
document.addEventListener('keydown', function (e) {
  if (e.key === 'Escape' || e.key === 'Backspace') {
    e.preventDefault();
    window.location.href = <?= json_encode($backHref) ?>;
  }
});
</script>
</body>
</html><?php
        exit;
    }
}

if (isset($_GET['view_doc']) && (string)$_GET['view_doc'] === '1') {
    admin_stream_application_document(
        $_GET['app_id'] ?? '',
        trim((string)($_GET['doc'] ?? '')),
        max(0, (int)($_GET['idx'] ?? 0))
    );
}
if (isset($_GET['full_doc']) && (string)$_GET['full_doc'] === '1') {
    admin_render_full_document_page(
        $_GET['app_id'] ?? '',
        trim((string)($_GET['doc'] ?? '')),
        max(0, (int)($_GET['idx'] ?? 0)),
        trim((string)($_GET['tab'] ?? 'review_applications')),
        trim((string)($_GET['open_doc'] ?? ''))
    );
}
header('Content-Type: text/html; charset=UTF-8');

if (!function_exists('get_application_stage_level')) {
    /**
     * Resolves an application's pipeline stage level (1 to 4):
     * 1: Review Applications (Questionnaire)
     * 2: Verify Documents (Documents)
     * 3: Schedule Interviews (Interview)
     * 4: Record Adoptions (Agreements)
     */
    function get_application_stage_level(?array $app): int {
        if (!$app) return 1;
        $cat = $app['tab_category'] ?? '';
        if ($cat === 'record_adoptions') return 4;
        if ($cat === 'schedule_interviews') return 3;
        if ($cat === 'verify_documents') return 2;
        if ($cat === 'review_applications') return 1;

        $status = $app['status'] ?? '';
        if (in_array($status, ['approved', 'rejected', 'finalized'], true)) return 4;
        if ($status === 'interview_scheduled') return 3;
        if ($status === 'verify_docs') return 2;
        if ($status === 'pending_review') return 1;

        $s = (int)($app['stage'] ?? 1);
        if ($s >= 4) return 4;
        if ($s === 3) return 3;
        if ($s === 2) return 2;
        return 1;
    }
}

$currentAdminName = get_current_admin_name();
$platformDisplay = 'Google Meet';
$adopterPlatform = 'meet';
$platformShort = 'Google Meet';

$adminFeedback = null;
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' && isset($_GET['revoked']) && (string)$_GET['revoked'] === '1') {
    $adminFeedback = [
        'type' => 'warning',
        'text' => 'Contract draft revoked. Adopter signature has been cleared and the application was returned to Schedule Interviews for re-evaluation.'
    ];
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['admin_action'])) {
    $postAdminAction = trim((string)$_POST['admin_action']);
    if ($postAdminAction === 'switch_admin_user') {
        admin_require_permission('staff_management', 'Switch Active Admin Operator');
    } elseif ($postAdminAction === 'review_document') {
        admin_require_permission(['gov_id_audit', 'pipeline_approval'], 'Document Verification');
    } elseif ($postAdminAction === 'save_meeting_link') {
        admin_require_permission(['pipeline_approval', 'schedule_meet_greet'], 'Meet & Greet Conferencing Links');
    } elseif ($postAdminAction === 'verify_payment') {
        admin_require_permission(['pipeline_approval', 'final_contract'], 'Adoption Fee Payment Verification');
    } else {
        admin_require_permission('pipeline_approval', 'Application Pipeline Decisions');
    }

    $isAjaxPost = !empty($_SERVER['HTTP_X_REQUESTED_WITH'])
        || (isset($_SERVER['CONTENT_TYPE']) && strpos($_SERVER['CONTENT_TYPE'], 'application/json') !== false)
        || isset($_POST['ajax']);

    $targetAppId = $_POST['target_app_id'] ?? null;
    $targetApp = ($targetAppId !== null && trim((string)$targetAppId) !== '' && (string)$targetAppId !== '0')
        ? db_get_application($targetAppId)
        : null;
    $targetRef = $targetApp ? (string)($targetApp['reference_id'] ?? '') : '';
    $targetApplicant = $targetApp ? (string)($targetApp['applicant_name'] ?? 'Applicant') : 'Applicant';
    $targetPet = $targetApp ? (string)($targetApp['pet_name'] ?? 'Pet') : 'Pet';
    $curAppStatus = $targetApp ? strtolower(trim((string)($targetApp['status'] ?? ''))) : '';
    $curAppStage = $targetApp ? (int)($targetApp['stage'] ?? 1) : 0;
    $isClosedApp = in_array($curAppStatus, ['finalized', 'adopted', 'completed', 'withdrawn', 'rejected'], true);

    $isCurrentSessionUser = $targetApp && (
        (!empty($_SESSION['current_app_ref']) && $targetRef !== '' && $_SESSION['current_app_ref'] === $targetRef)
        || (!empty($_SESSION['loggedInUser']) && strtolower((string)$_SESSION['loggedInUser']) === strtolower((string)($targetApp['user_email'] ?? '')))
    );

    if ($postAdminAction !== 'switch_admin_user' && !$targetApp) {
        if ($isAjaxPost) {
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode(['success' => false, 'error' => 'Target application not found.']);
            exit;
        }
        $adminFeedback = ['type' => 'rejected', 'text' => 'Action aborted: Target application could not be found in the database.'];
    } elseif ($postAdminAction === 'save_meeting_link' && function_exists('db_save_application_meeting_link')) {
        $platPost = trim((string)($_POST['platform'] ?? 'meet'));
        $urlPost = trim((string)($_POST['url'] ?? ''));
        $passPost = trim((string)($_POST['passcode'] ?? ''));
        $actorName = trim((string)($_SESSION['admin_name'] ?? ($_SESSION['admin_email'] ?? 'Shelter Admin')));
        $saveRes = db_save_application_meeting_link((int)$targetApp['id'], $platPost, $urlPost, $actorName, $passPost);
        if ($isAjaxPost) {
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode([
                'success' => !empty($saveRes['ok']),
                'message' => (string)($saveRes['message'] ?? ''),
                'meeting_links' => $saveRes['meeting_links'] ?? null,
            ]);
            exit;
        }
        $adminFeedback = [
            'type' => !empty($saveRes['ok']) ? 'approved' : 'rejected',
            'text' => (string)($saveRes['message'] ?? 'Updated conferencing link.'),
        ];
    } elseif ($postAdminAction === 'verify_payment' && function_exists('db_review_payment_settlement')) {
        $payDecision = trim((string)($_POST['payment_decision'] ?? 'verify'));
        $payNote = trim((string)($_POST['payment_note'] ?? ''));
        $resPay = db_review_payment_settlement((int)$targetApp['id'], $payDecision, get_current_admin_name(), $payNote);
        $adminFeedback = [
            'type' => (!empty($resPay['ok']) && ($resPay['decision'] ?? '') === 'verified') ? 'approved' : 'warning',
            'text' => (string)($resPay['message'] ?? 'Updated payment verification status.'),
        ];
    } elseif ($postAdminAction === 'reject') {
        if (in_array($curAppStatus, ['finalized', 'adopted', 'completed', 'withdrawn'], true)) {
            $adminFeedback = ['type' => 'rejected', 'text' => "Action blocked: Application {$targetRef} is already {$curAppStatus} and cannot be rejected."];
        } else {
            $verifiedStaffId = trim((string)($_POST['verified_admin_id'] ?? ($_SESSION['admin_id'] ?? ($_SESSION['admin_email'] ?? ''))));
            $verifiedStaff = $verifiedStaffId !== '' && function_exists('db_get_verified_staff_by_identifier')
                ? db_get_verified_staff_by_identifier($verifiedStaffId)
                : null;
            $customPosition = trim((string)($_POST['admin_position'] ?? ''));
            $reasonCategory = trim((string)($_POST['reason_category'] ?? 'Pet Compatibility'));
            $headline = trim((string)($_POST['headline'] ?? ''));
            $personalNote = trim((string)($_POST['note'] ?? ''));

            if (!$verifiedStaff) {
                $adminFeedback = ['type' => 'rejected', 'text' => 'Action blocked: Only Verified Active Administrators can issue a rejection decision.'];
            } elseif ($personalNote === '') {
                $adminFeedback = ['type' => 'rejected', 'text' => "Rejection paused for {$targetApplicant}: Please write a personalized note explaining the decision."];
            } else {
                // Atomic rejection: db_save_application_rejection validates & updates status/tab/stage/note together
                $saveRes = db_save_application_rejection($targetRef !== '' ? $targetRef : (int)$targetApp['id'], [
                    'verified_admin_id' => (int)($verifiedStaff['id'] ?? 0),
                    'admin_identifier' => (string)($verifiedStaff['email'] ?? $verifiedStaffId),
                    'admin_position' => $customPosition !== '' ? $customPosition : (string)($verifiedStaff['role_level'] ?? 'Adoption Coordinator'),
                    'reason_category' => $reasonCategory,
                    'headline' => $headline,
                    'note' => $personalNote,
                ]);
                if (!empty($saveRes['success'])) {
                    if (function_exists('db_sync_pet_status_for_application')) {
                        db_sync_pet_status_for_application($targetPet, 'rejected', (int)$targetApp['id']);
                    }
                    if ($isCurrentSessionUser) {
                        $_SESSION['adoption_submitted'] = true;
                        $_SESSION['adoption_milestone_stage'] = 3;
                        $_SESSION['adoption_decision'] = 'rejected';
                    }
                    $savedName = (string)($verifiedStaff['full_name'] ?? 'Verified Admin');
                    $savedPos = (string)($saveRes['rejection_feedback']['admin_position'] ?? ($customPosition ?: (string)($verifiedStaff['role_level'] ?? 'Adoption Coordinator')));
                    $adminFeedback = ['type' => 'rejected', 'text' => "Application for {$targetApplicant} (adopting {$targetPet}) marked REJECTED with personalized note signed by Verified Admin {$savedName} ({$savedPos})."];
                } else {
                    $adminFeedback = ['type' => 'rejected', 'text' => 'Rejection failed: ' . (string)($saveRes['error'] ?? 'Could not save rejection note.')];
                }
            }
        }
    } elseif ($postAdminAction === 'save_rejection_note') {
        $verifiedStaffId = trim((string)($_POST['verified_admin_id'] ?? ($_SESSION['admin_id'] ?? ($_SESSION['admin_email'] ?? ''))));
        $verifiedStaff = $verifiedStaffId !== '' && function_exists('db_get_verified_staff_by_identifier')
            ? db_get_verified_staff_by_identifier($verifiedStaffId)
            : null;
        $customPosition = trim((string)($_POST['admin_position'] ?? ''));
        $reasonCategory = trim((string)($_POST['reason_category'] ?? 'Pet Compatibility'));
        $headline = trim((string)($_POST['headline'] ?? ''));
        $personalNote = trim((string)($_POST['note'] ?? ''));

        if (!$verifiedStaff) {
            $adminFeedback = ['type' => 'rejected', 'text' => 'Action blocked: Only Verified Active Administrators can sign or edit a rejection note.'];
        } elseif ($personalNote === '') {
            $adminFeedback = ['type' => 'rejected', 'text' => "Could not save note for {$targetApplicant}: Personalized rejection note cannot be blank."];
        } else {
            $saveRes = db_save_application_rejection($targetRef !== '' ? $targetRef : (int)$targetApp['id'], [
                'verified_admin_id' => (int)($verifiedStaff['id'] ?? 0),
                'admin_identifier' => (string)($verifiedStaff['email'] ?? $verifiedStaffId),
                'admin_position' => $customPosition !== '' ? $customPosition : (string)($verifiedStaff['role_level'] ?? 'Adoption Coordinator'),
                'reason_category' => $reasonCategory,
                'headline' => $headline,
                'note' => $personalNote,
            ]);
            if (!empty($saveRes['success'])) {
                $savedName = (string)($verifiedStaff['full_name'] ?? 'Verified Admin');
                $savedPos = (string)($saveRes['rejection_feedback']['admin_position'] ?? ($customPosition ?: 'Adoption Coordinator'));
                $adminFeedback = ['type' => 'approved', 'text' => "Personalized rejection note for {$targetApplicant} updated and verified under {$savedName} ({$savedPos})."];
            } else {
                $adminFeedback = ['type' => 'rejected', 'text' => 'Could not save rejection note: ' . (string)($saveRes['error'] ?? 'Unknown error')];
            }
        }
    } elseif ($postAdminAction === 'advance_verify') {
        // Stage 1 -> Stage 2: Review Applications to Verify Documents
        if ($isClosedApp) {
            $adminFeedback = ['type' => 'rejected', 'text' => "Action blocked: Application {$targetRef} is already closed ({$curAppStatus}) and cannot be re-opened to Verify Documents."];
        } elseif ($curAppStage >= 2 || in_array($curAppStatus, ['verify_docs', 'interview_scheduled', 'contract_pending', 'approved'], true)) {
            $adminFeedback = ['type' => 'warning', 'text' => "Application {$targetRef} is already at or beyond Stage 02 ({$targetApp['status_label']})."];
        } else {
            $updated = db_update_application_stage($targetRef, 'verify_documents', 2, 'verify_docs', 'Docs in Review', null, false);
            if ($updated) {
                if ($isCurrentSessionUser) {
                    $_SESSION['adoption_submitted'] = true;
                    $_SESSION['adoption_milestone_stage'] = 1;
                    $_SESSION['adoption_decision'] = 'pending';
                }
                $adminFeedback = ['type' => 'verify', 'text' => "Application for {$targetApplicant} (adopting {$targetPet}) accepted & advanced to Verify Documents (Stage 02)."];
            } else {
                $adminFeedback = ['type' => 'rejected', 'text' => "Could not advance application {$targetRef} to Verify Documents."];
            }
        }
    } elseif ($postAdminAction === 'advance_meet') {
        // Stage 2 -> Stage 3: Approve application to proceed to Meet & Greet (do NOT downgrade contract_pending/approved/closed apps)
        if ($isClosedApp) {
            if ($isAjaxPost) {
                header('Content-Type: application/json; charset=UTF-8');
                echo json_encode(['success' => false, 'error' => "Application {$targetRef} is already closed ({$curAppStatus})."]);
                exit;
            }
            $adminFeedback = ['type' => 'rejected', 'text' => "Action blocked: Application {$targetRef} is already closed ({$curAppStatus}) and cannot move to Meet & Greet."];
        } elseif (in_array($curAppStatus, ['contract_pending', 'approved'], true)) {
            if ($isAjaxPost) {
                header('Content-Type: application/json; charset=UTF-8');
                echo json_encode(['success' => true, 'preserved' => true, 'status' => $curAppStatus]);
                exit;
            }
            $adminFeedback = ['type' => 'warning', 'text' => "Application {$targetRef} is already at '{$targetApp['status_label']}' and was not downgraded."];
        } else {
            $updated = db_update_application_stage($targetRef, 'schedule_interviews', 3, 'interview_scheduled', 'Interview Scheduled', null, false);
            if ($updated && $isCurrentSessionUser) {
                $_SESSION['adoption_submitted'] = true;
                $_SESSION['adoption_milestone_stage'] = 2;
                $_SESSION['adoption_decision'] = 'pending';
            }
            if ($isAjaxPost) {
                header('Content-Type: application/json; charset=UTF-8');
                echo json_encode(['success' => (bool)$updated, 'status' => 'interview_scheduled']);
                exit;
            }
            if ($updated) {
                $petParam = urlencode($targetPet);
                $adminFeedback = [
                    'type' => 'meet',
                    'text' => "Application for {$targetApplicant} (adopting {$targetPet}) advanced to Schedule Interviews (Stage 03)!",
                    'link_href' => "Meet_and_Greet_V1.php?app_id=" . (int)$targetApp['id'] . "&pet={$petParam}",
                    'link_label' => 'Open Meet & Greet Room →',
                ];
            } else {
                $adminFeedback = ['type' => 'rejected', 'text' => "Could not advance application {$targetRef} to Schedule Interviews."];
            }
        }
    } elseif ($postAdminAction === 'advance_records' || $postAdminAction === 'approve_advance') {
        // Stage 3/4 -> Approve for Ready for Adoption (prevent un-rejecting, downgrading finalized, or duplicate same-pet approvals)
        if ($isClosedApp) {
            $adminFeedback = ['type' => 'rejected', 'text' => "Action blocked: Application {$targetRef} is already closed ({$curAppStatus}) and cannot be approved."];
        } else {
            $updated = db_update_application_stage($targetRef, 'record_adoptions', 4, 'approved', 'Ready for Adoption', null, false);
            if (!$updated) {
                $otherApproved = function_exists('db_pet_has_other_approved_application')
                    ? db_pet_has_other_approved_application($targetPet, (int)$targetApp['id'])
                    : null;
                if ($otherApproved) {
                    $conflictRef = (string)($otherApproved['reference_id'] ?? '#APP');
                    $conflictName = (string)($otherApproved['applicant_name'] ?? 'another applicant');
                    $adminFeedback = [
                        'type' => 'warning',
                        'text' => "Approval blocked: {$targetPet} already has an approved or finalized adoption application ({$conflictRef} — {$conflictName}). Only one applicant can be approved per pet."
                    ];
                } else {
                    $adminFeedback = ['type' => 'rejected', 'text' => "Could not approve application {$targetRef}. Please refresh and verify its current stage."];
                }
            } else {
                if ($isCurrentSessionUser) {
                    $_SESSION['adoption_submitted'] = true;
                    $_SESSION['adoption_milestone_stage'] = 3;
                    $_SESSION['adoption_decision'] = 'approved';
                }
                $adminFeedback = [
                    'type' => 'approved',
                    'text' => ($postAdminAction === 'approve_advance')
                        ? "Application for {$targetApplicant} (adopting {$targetPet}) APPROVED for Ready for Adoption (Stage 04)!"
                        : "Application for {$targetApplicant} (adopting {$targetPet}) approved & advanced to Ready for Adoption (Stage 04)!"
                ];
            }
        }
    } elseif ($postAdminAction === 'review_document') {
        $docKey = trim((string)($_POST['doc_key'] ?? ''));
        $decision = trim((string)($_POST['doc_decision'] ?? $_POST['decision'] ?? 'accept'));
        $adminName = $currentAdminName;

        $reviewResult = db_update_document_review((int)$targetApp['id'], $docKey, $decision, $adminName);

        if ($isAjaxPost) {
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode($reviewResult);
            exit;
        }

        $docTitles = [
            'gov_id' => 'Government Photo ID',
            'home_proof' => 'Proof of Home Ownership / Deed',
            'home_photos' => 'Home Living Space Photos',
        ];
        $docTitle = $docTitles[$docKey] ?? 'Submitted Document';
        $statusWord = ($decision === 'accept' || $decision === 'verified') ? "verified by {$adminName}" : "rejected by {$adminName}";
        $adminFeedback = [
            'type' => ($decision === 'accept' || $decision === 'verified') ? 'approved' : 'rejected',
            'text' => "{$docTitle} for {$targetApplicant} {$statusWord}."
        ];
    } elseif ($postAdminAction === 'switch_admin_user') {
        $staffIdentifier = trim((string)($_POST['verified_staff_id'] ?? ($_POST['new_admin_username'] ?? '')));
        $verifiedStaff = $staffIdentifier !== '' && function_exists('db_get_verified_staff_by_identifier')
            ? db_get_verified_staff_by_identifier($staffIdentifier)
            : null;
        if ($verifiedStaff) {
            $verifiedName = (string)($verifiedStaff['full_name'] ?? $verifiedStaff['username'] ?? 'Verified Admin');
            $verifiedRole = (string)($verifiedStaff['role_level'] ?? 'Adoption Coordinator');
            $_SESSION['admin_id'] = (int)($verifiedStaff['id'] ?? 0);
            $_SESSION['admin_email'] = (string)($verifiedStaff['email'] ?? '');
            $_SESSION['admin_raw_login'] = (string)($verifiedStaff['email'] ?? '');
            $_SESSION['admin_username'] = $verifiedName;
            $_SESSION['admin_user'] = $verifiedName;
            $_SESSION['admin_role'] = $verifiedRole;
            $currentAdminName = $verifiedName;
            $adminFeedback = [
                'type' => 'approved',
                'text' => "Active Verified Administrator switched to: {$verifiedName} ({$verifiedRole})"
            ];
        } else {
            $adminFeedback = [
                'type' => 'rejected',
                'text' => 'Switch denied: Selected account is not an active Verified Administrator.'
            ];
        }
    } elseif ($postAdminAction === 'reassign_reviewer') {
        $staffIdentifier = trim((string)($_POST['verified_staff_id'] ?? ''));
        $verifiedStaff = $staffIdentifier !== '' && function_exists('db_get_verified_staff_by_identifier')
            ? db_get_verified_staff_by_identifier($staffIdentifier)
            : null;
        if ($verifiedStaff && ($targetRef !== '' || !empty($targetApp['id']))) {
            $verifiedName = (string)($verifiedStaff['full_name'] ?? 'Verified Admin');
            try {
                $pdo = db_get_connection();
                $pdo->prepare("UPDATE adoption_applications SET reviewer = :rev, updated_at = CURRENT_TIMESTAMP WHERE id = :id")
                    ->execute([':rev' => $verifiedName, ':id' => (int)$targetApp['id']]);
                $adminFeedback = [
                    'type' => 'approved',
                    'text' => "Application {$targetRef} reassigned to Verified Admin {$verifiedName} (" . (string)($verifiedStaff['role_level'] ?? 'Adoption Coordinator') . ")."
                ];
            } catch (Throwable $e) {
                $adminFeedback = ['type' => 'rejected', 'text' => 'Failed to reassign verified reviewer.'];
            }
        } else {
            $adminFeedback = ['type' => 'rejected', 'text' => 'Reassignment denied: Only Verified Active Administrators can be assigned as reviewers.'];
        }
    }
    if ($adminFeedback && !in_array($adminFeedback['type'] ?? '', ['rejected', 'warning'], true) && function_exists('db_log_staff_audit')) {
        $actProf = get_logged_in_admin_profile();
        db_log_staff_audit([
            'staff_id' => (int)($actProf['db_id'] ?? 0),
            'staff_email' => $actProf['email'],
            'staff_name' => $actProf['name'],
            'action_type' => 'application_reviewed',
            'target_ref' => (string)($targetRef ?: '#APP'),
            'summary' => (string)($adminFeedback['text'] ?? 'Updated adoption review application'),
            'actor_name' => $actProf['name'],
            'actor_email' => $actProf['email'],
        ]);
    }
}

// Stage counts from SQL database + exclude rejected/withdrawn from Recorded Adoptions counter
$counts = db_get_stage_counts();
$recordedAdoptionsCount = 0;
foreach (db_get_applications('record_adoptions') as $recRow) {
    $recSt = strtolower(trim((string)($recRow['status'] ?? '')));
    if (!in_array($recSt, ['rejected', 'withdrawn'], true)) {
        $recordedAdoptionsCount++;
    }
}
$reviewerFilter = trim((string)($_GET['reviewer'] ?? ''));
$activeTab = $_POST['tab'] ?? ($_GET['tab'] ?? ($reviewerFilter !== '' ? 'all' : 'review_applications'));
$searchQuery = $_GET['search'] ?? '';
$speciesFilter = $_GET['species'] ?? 'all';
$applications = db_get_applications($activeTab, $searchQuery, $speciesFilter);
if ($reviewerFilter !== '') {
    $applications = array_values(array_filter($applications, static function (array $row) use ($reviewerFilter): bool {
        $rev = trim((string)($row['reviewer'] ?? ''));
        return strcasecmp($rev, $reviewerFilter) === 0 || stripos($rev, $reviewerFilter) !== false;
    }));
}

$selectedAppId = $_POST['target_app_id'] ?? ($_GET['app_id'] ?? null);
$selectedApp = null;
if ($selectedAppId) {
    $selectedApp = db_get_application($selectedAppId);
}
if (!$selectedApp && !empty($applications)) {
    $selectedApp = $applications[0];
}
$reviewedDocs = (!empty($selectedApp['id'])) ? db_get_application_reviewed_documents($selectedApp['id']) : [];
$docOwnerKey = !empty($selectedApp['id']) ? $selectedApp['id'] : ($selectedApp['reference_id'] ?? '');
$appUploadedHomePhotos = (!empty($selectedApp)) ? admin_resolve_doc_preview_list(db_get_application_uploaded_photos($selectedApp, 'home_photos'), $docOwnerKey, 'home_photos') : [];
$appUploadedIdPhotos = (!empty($selectedApp)) ? admin_resolve_doc_preview_list(db_get_application_uploaded_photos($selectedApp, 'gov_id'), $docOwnerKey, 'gov_id') : [];
$appUploadedHomeProof = (!empty($selectedApp)) ? admin_resolve_doc_preview_list(db_get_application_uploaded_photos($selectedApp, 'home_proof'), $docOwnerKey, 'home_proof') : [];
?>
<!DOCTYPE html>

<html class="h-full" lang="en"><head>
<meta charset="utf-8"/>
<meta content="width=device-width, initial-scale=1.0" name="viewport"/>
<title>Adoptly Admin Portal - Applications Review</title>
<!-- Google Fonts: Poppins & Plus Jakarta Sans -->
<!-- Material Symbols Outlined -->
<!-- Tailwind CSS CDN -->
<script src="../assets/vendor/tailwindcss.js"></script>
<script id="tailwind-config">
    tailwind.config = {
      darkMode: "class",
      theme: {
        extend: {
          colors: {
            brand: {
              DEFAULT: "#E05A4F",
              50: "#FDFAF9",
              100: "#FBECEB",
              200: "#F7D3D0",
              500: "#E05A4F",
              600: "#CB493E",
              700: "#B0372D",
            },
            surface: "#F8F9FA",
            card: "#FFFFFF",
            slate: {
              850: "#15202B",
            }
          },
          fontFamily: {
            sans: ['Poppins', 'Plus Jakarta Sans', 'sans-serif'],
            mono: ['JetBrains Mono', 'monospace'],
          }
        }
      }
    }
  </script>
<style>
    .material-symbols-outlined {
      font-family: 'Material Symbols Outlined';
      font-weight: normal;
      font-style: normal;
      font-size: 20px;
      line-height: 1;
      display: inline-block;
      text-transform: none;
      letter-spacing: normal;
      word-wrap: normal;
      white-space: nowrap;
      direction: ltr;
      -webkit-font-smoothing: antialiased;
      vertical-align: middle;
    }
    ::-webkit-scrollbar {
      width: 5px;
      height: 5px;
    }
    ::-webkit-scrollbar-track {
      background: #F1F3F5;
    }
    ::-webkit-scrollbar-thumb {
      background: #D1D5DB;
      border-radius: 4px;
    }
  </style>
</head>
<body class="h-full bg-[#f8f9fa] font-sans text-slate-800 antialiased overflow-x-hidden">
<div class="flex min-h-screen w-full">
<!-- 1. LEFT SIDEBAR (fixed width 64) -->
<?php require __DIR__ . '/admin_sidebar.php'; ?>
<!-- 2. MAIN CONTENT AREA (fluid, flex-1, overflow-y-auto) -->
<div class="ml-64 flex-1 min-w-0 flex flex-col h-screen overflow-y-auto bg-[#f8f9fa]">
<!-- Top Header Navigation Bar -->
<header class="h-16 bg-white border-b border-slate-200 flex-shrink-0 px-8 flex items-center justify-between sticky top-0 z-20">
<!-- Breadcrumbs Navigation -->
<div class="flex items-center gap-2 text-xs text-slate-500 font-medium">
<a href="v1_dashboard.php" class="hover:text-slate-800 cursor-pointer">ADMIN PORTAL</a>
<span class="material-symbols-outlined text-slate-400 text-[16px]">chevron_right</span>
<span class="text-slate-800 font-semibold">Adoption Workflow</span>
</div>
<!-- Center & Right Utilities -->
<div class="flex items-center gap-6">
<!-- Search Bar -->
<form action="ADOPTION_REVIEW_V1.php" method="GET" class="relative w-80">
<span class="material-symbols-outlined absolute left-3 top-2.5 text-slate-400 text-[18px]">search</span>
<input name="search" value="<?= htmlspecialchars($searchQuery ?? '') ?>" class="w-full h-9 pl-9 pr-12 rounded-lg bg-slate-100/80 border-transparent text-xs text-slate-700 placeholder-slate-400 focus:bg-white focus:border-brand focus:ring-1 focus:ring-brand outline-none transition-all" placeholder="Search pets, applications, users..." type="text"/>
<span class="absolute right-2.5 top-2 px-1.5 py-0.5 rounded border border-slate-200 bg-white font-mono text-[10px] text-slate-400 select-none">⌘K</span>
</form>
<!-- Notification & Help Icons -->
<div class="flex items-center gap-2 text-slate-500">
<button onclick="window.location.href='alert_notif.php'" class="relative p-2 rounded-lg hover:bg-slate-100 hover:text-slate-700 transition-colors" title="Notifications">
<span class="material-symbols-outlined text-[20px]">notifications</span>
<span class="absolute top-1.5 right-1.5 w-4 h-4 bg-brand text-white font-mono text-[10px] font-bold rounded-full flex items-center justify-center leading-none"><?= get_admin_alert_badge_count() ?></span>
</button>
<button onclick="window.location.href='alert_notif.php'" class="p-2 rounded-lg hover:bg-slate-100 hover:text-slate-700 transition-colors" title="Help &amp; Support">
<span class="material-symbols-outlined text-[20px]">help</span>
</button>
</div>
<div class="h-6 w-px bg-slate-200"></div>
<!-- User Profile -->
<div class="flex items-center gap-3">
  <div onclick="openSwitchAdminModal()" class="flex items-center gap-2.5 cursor-pointer group p-1.5 rounded-xl hover:bg-slate-100 transition-colors" title="Verified Active Admin: <?= htmlspecialchars($currentAdminName) ?>. Click to switch verified operator.">
    <div class="w-9 h-9 rounded-full bg-brand text-white flex items-center justify-center font-bold text-sm shadow-sm group-hover:bg-brand-600 transition-colors relative">
      <span class="material-symbols-outlined text-[20px]">person</span>
      <span class="absolute -bottom-0.5 -right-0.5 w-4 h-4 rounded-full bg-emerald-600 text-white border-2 border-white flex items-center justify-center" title="Verified Admin">
        <span class="material-symbols-outlined text-[10px]">verified</span>
      </span>
    </div>
    <div class="flex flex-col text-left">
      <span class="text-xs font-semibold text-slate-900 leading-tight flex items-center gap-1">
        <?= htmlspecialchars($currentAdminName) ?>
        <span class="inline-flex items-center gap-0.5 px-1.5 py-0.2 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 text-[9px] font-bold uppercase tracking-wider">Verified</span>
        <span class="material-symbols-outlined text-[13px] text-slate-400 group-hover:text-brand transition-colors">swap_horiz</span>
      </span>
      <span class="text-[11px] text-slate-400 leading-tight"><?= htmlspecialchars(get_current_admin_role()) ?></span>
    </div>
  </div>
  <a href="LOG_IN_ADMIN.php?logout=1" class="p-1.5 text-slate-400 hover:text-brand rounded-lg transition-colors" title="Sign Out">
    <span class="material-symbols-outlined text-[18px]">logout</span>
  </a>
</div>
</div>
</header>
<!-- Main Operational Body -->
<main class="flex-1 p-8 space-y-6">
<?php if ($adminFeedback):
  $fbType = (string)($adminFeedback['type'] ?? 'approved');
  $fbClasses = match ($fbType) {
      'rejected' => 'bg-rose-50 border border-rose-200 text-rose-800',
      'warning' => 'bg-amber-50 border border-amber-200 text-amber-900',
      default => 'bg-emerald-50 border border-emerald-200 text-emerald-800',
  };
  $fbIcon = match ($fbType) {
      'rejected' => 'cancel',
      'warning' => 'warning',
      default => 'check_circle',
  };
?>
<div class="p-4 rounded-xl <?= $fbClasses ?> text-xs font-bold flex items-center justify-between shadow-sm">
  <div class="flex items-center gap-2">
    <span class="material-symbols-outlined text-[20px]"><?= $fbIcon ?></span>
    <span><?= htmlspecialchars($adminFeedback['text']) ?><?php if (!empty($adminFeedback['link_href'])): ?> <a href="<?= htmlspecialchars($adminFeedback['link_href']) ?>" class="underline font-bold ml-1.5 hover:opacity-80 inline-flex items-center gap-0.5"><?= htmlspecialchars($adminFeedback['link_label']) ?></a><?php endif; ?></span>
  </div>
  <div class="flex items-center gap-3 shrink-0 ml-4">
    <a href="../Dashboard_userProfile.php" target="_blank" class="underline font-bold hover:opacity-80">
      Preview User Dashboard ↗
    </a>
    <button type="button" onclick="this.closest('div.p-4').remove()" class="opacity-60 hover:opacity-100 font-bold cursor-pointer">✕</button>
  </div>
</div>
<?php endif; ?>
<!-- Breadcrumb & SLA Queue Indicator Row -->
<div class="flex items-center justify-between">
<div class="flex items-center gap-1.5 text-xs text-slate-400">
<a href="v1_dashboard.php" class="hover:text-slate-700 cursor-pointer">Admin Portal</a>
<span class="material-symbols-outlined text-[14px]">chevron_right</span>
<a href="ADOPTION_REVIEW_V1.php" class="hover:text-slate-700 cursor-pointer">Adoption Management</a>
<span class="material-symbols-outlined text-[14px]">chevron_right</span>
<span class="text-brand font-semibold">Applications Review</span>
</div>
<div class="flex items-center gap-3 text-xs">
<div class="flex items-center gap-2 px-3 py-1 rounded-full bg-slate-100 border border-slate-200/60 font-mono text-slate-700">
<span class="w-2 h-2 rounded-full bg-brand animate-ping"></span>
<span class="font-bold"><?= (int)$counts['total'] ?></span>
<span class="text-slate-500 font-sans">Active in Intake Queue</span>
</div>
<div class="h-3.5 w-px bg-slate-300"></div>
<span class="font-mono text-slate-500">SLA Target: &lt; 48 hrs</span>
</div>
</div>
<!-- Page Title & Operational Action Buttons -->
<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
<div>
<div class="flex items-center gap-3">
<h1 class="text-2xl font-bold tracking-tight text-slate-900">Adoption Workflow</h1>
<span class="px-2.5 py-0.5 rounded text-[11px] font-bold tracking-wider uppercase bg-brand-100 text-brand">Live Pipeline</span>
</div>
<p class="text-xs text-slate-500 mt-1">
              Review, verify qualifications, and advance live adopter applications across all affiliated municipal shelters.
            </p>
</div>
<div class="flex items-center gap-2.5">
<button onclick="const lbl = this.querySelector('span:last-child'); if (lbl) { lbl.textContent = 'Queue Synced'; setTimeout(() => { lbl.textContent = 'Batch Actions'; }, 1800); }" class="px-3.5 py-2 rounded-lg bg-white border border-slate-200 text-slate-700 text-xs font-semibold hover:bg-slate-50 hover:border-slate-300 transition-colors flex items-center gap-1.5 shadow-sm" type="button">
<span class="material-symbols-outlined text-slate-500 text-[18px]">checklist</span>
<span>Batch Actions</span>
</button>
<button onclick="window.location.href='ADOPTION_METRICS_V1.php?tab=export'" class="px-3.5 py-2 rounded-lg bg-white border border-slate-200 text-slate-700 text-xs font-semibold hover:bg-slate-50 hover:border-slate-300 transition-colors flex items-center gap-1.5 shadow-sm">
<span class="material-symbols-outlined text-slate-500 text-[18px]">file_download</span>
<span>Export Queue CSV</span>
</button>
<button onclick="window.location.href='../Adoption_process_form.php'" class="px-4 py-2 rounded-lg bg-brand text-white text-xs font-semibold hover:bg-brand-600 transition-all flex items-center gap-1.5 shadow-sm">
<span class="material-symbols-outlined text-white text-[18px]">add</span>
<span>+ Manual Application</span>
</button>
</div>
</div>
<!-- Pipeline Stages Tabs -->
<div class="flex items-center gap-2 p-1.5 bg-slate-200/60 rounded-xl overflow-x-auto text-xs font-medium">
  <!-- Tab 1: Review Applications -->
  <a href="?tab=review_applications" class="flex items-center gap-2 px-4 py-2 rounded-lg transition-all <?= ($activeTab === 'review_applications') ? 'bg-white text-slate-900 font-semibold shadow-sm' : 'text-slate-600 hover:text-slate-900 hover:bg-white/60' ?>">
    <span class="material-symbols-outlined <?= ($activeTab === 'review_applications') ? 'text-brand' : 'text-slate-400' ?> text-[18px]">rate_review</span>
    <span>1. Review Applications</span>
    <span class="px-1.5 py-0.5 rounded text-[11px] <?= ($activeTab === 'review_applications') ? 'bg-brand text-white font-mono font-bold' : 'bg-slate-300/60 text-slate-600 font-mono font-bold' ?>">
      <?= (int)$counts['review_applications'] ?>
    </span>
  </a>

  <!-- Tab 2: Verify Documents -->
  <a href="?tab=verify_documents" class="flex items-center gap-2 px-4 py-2 rounded-lg transition-all <?= ($activeTab === 'verify_documents') ? 'bg-white text-slate-900 font-semibold shadow-sm' : 'text-slate-600 hover:text-slate-900 hover:bg-white/60' ?>">
    <span class="material-symbols-outlined <?= ($activeTab === 'verify_documents') ? 'text-brand' : 'text-slate-400' ?> text-[18px]">verified_user</span>
    <span>2. Verify Documents</span>
    <span class="px-1.5 py-0.5 rounded text-[11px] <?= ($activeTab === 'verify_documents') ? 'bg-brand text-white font-mono font-bold' : 'bg-slate-300/60 text-slate-600 font-mono font-bold' ?>">
      <?= (int)$counts['verify_documents'] ?>
    </span>
  </a>

  <!-- Tab 3: Schedule Interviews -->
  <a href="?tab=schedule_interviews" class="flex items-center gap-2 px-4 py-2 rounded-lg transition-all <?= ($activeTab === 'schedule_interviews') ? 'bg-white text-slate-900 font-semibold shadow-sm' : 'text-slate-600 hover:text-slate-900 hover:bg-white/60' ?>">
    <span class="material-symbols-outlined <?= ($activeTab === 'schedule_interviews') ? 'text-brand' : 'text-slate-400' ?> text-[18px]">calendar_add_on</span>
    <span>3. Schedule Interviews</span>
    <span class="px-1.5 py-0.5 rounded text-[11px] <?= ($activeTab === 'schedule_interviews') ? 'bg-brand text-white font-mono font-bold' : 'bg-slate-300/60 text-slate-600 font-mono font-bold' ?>">
      <?= (int)$counts['schedule_interviews'] ?>
    </span>
  </a>

  <!-- Tab 4: Record Adoptions -->
  <a href="?tab=record_adoptions" class="flex items-center gap-2 px-4 py-2 rounded-lg transition-all <?= ($activeTab === 'record_adoptions') ? 'bg-white text-slate-900 font-semibold shadow-sm' : 'text-slate-600 hover:text-slate-900 hover:bg-white/60' ?>">
    <span class="material-symbols-outlined <?= ($activeTab === 'record_adoptions') ? 'text-brand' : 'text-slate-400' ?> text-[18px]">inventory_2</span>
    <span>4. Record Adoptions</span>
    <span class="px-1.5 py-0.5 rounded text-[11px] <?= ($activeTab === 'record_adoptions') ? 'bg-brand text-white font-mono font-bold' : 'bg-slate-300/60 text-slate-600 font-mono font-bold' ?>">
      <?= (int)$counts['record_adoptions'] ?>
    </span>
  </a>

  <!-- Tab All -->
  <a href="?tab=all" class="flex items-center gap-1.5 px-3 py-2 rounded-lg transition-all <?= ($activeTab === 'all') ? 'bg-white text-slate-900 font-semibold shadow-sm' : 'text-slate-500 hover:text-slate-900 hover:bg-white/60' ?>">
    <span class="material-symbols-outlined text-[16px]">list</span>
    <span>All</span>
    <span class="px-1.5 py-0.5 rounded text-[10px] bg-slate-200 text-slate-600 font-mono font-bold">
      <?= (int)$counts['total'] ?>
    </span>
  </a>
</div>
<!-- Filter & Control Toolbar -->
<form method="get" class="bg-white p-3.5 rounded-xl border border-slate-200/80 shadow-sm flex flex-col lg:flex-row items-stretch lg:items-center justify-between gap-3 text-xs">
  <input type="hidden" name="tab" value="<?= htmlspecialchars($activeTab) ?>">
  <?php if ($reviewerFilter !== ''): ?>
  <input type="hidden" name="reviewer" value="<?= htmlspecialchars($reviewerFilter) ?>">
  <?php endif; ?>
  <!-- Applicant Search -->
  <div class="relative flex-1 max-w-md">
    <span class="material-symbols-outlined absolute left-3 top-2.5 text-slate-400 text-[18px]">search</span>
    <input name="search" class="w-full h-9 pl-9 pr-8 rounded-lg bg-slate-50 border border-slate-200 text-xs text-slate-800 placeholder-slate-400 focus:bg-white focus:border-brand focus:ring-1 focus:ring-brand outline-none" placeholder="Search applicant, pet, or email..." type="text" value="<?= htmlspecialchars($searchQuery) ?>"/>
    <?php if ($searchQuery !== ''): ?>
      <a href="?tab=<?= htmlspecialchars($activeTab) ?><?= $reviewerFilter !== '' ? '&reviewer=' . urlencode($reviewerFilter) : '' ?>" class="absolute right-2.5 top-2.5 text-slate-400 hover:text-slate-600" title="Clear search">
        <span class="material-symbols-outlined text-[16px]">cancel</span>
      </a>
    <?php endif; ?>
  </div>
  <?php if ($reviewerFilter !== ''): ?>
  <div class="flex items-center gap-1.5 px-3 h-9 rounded-lg bg-amber-50 border border-amber-200 text-amber-800 font-semibold">
    <span class="material-symbols-outlined text-[16px]">badge</span>
    <span>Assigned Reviewer: <?= htmlspecialchars($reviewerFilter) ?></span>
    <a href="?tab=<?= urlencode($activeTab) ?>" class="ml-1 underline text-[11px] hover:text-amber-950">Clear</a>
  </div>
  <?php endif; ?>
  <!-- Dropdowns & Tags Filter Group -->
  <div class="flex items-center gap-2 flex-wrap">
    <!-- Species Filter -->
    <div class="flex items-center gap-1 px-3 h-9 rounded-lg bg-slate-50 border border-slate-200 text-slate-700">
      <span class="text-slate-400">Species:</span>
      <select name="species" onchange="this.form.submit()" class="bg-transparent border-none text-slate-800 font-medium text-xs focus:ring-0 cursor-pointer outline-none">
        <option value="all" <?= ($speciesFilter === 'all') ? 'selected' : '' ?>>All Species</option>
        <option value="cat" <?= ($speciesFilter === 'cat') ? 'selected' : '' ?>>Cats</option>
        <option value="dog" <?= ($speciesFilter === 'dog') ? 'selected' : '' ?>>Dogs</option>
        <option value="small pet" <?= ($speciesFilter === 'small pet') ? 'selected' : '' ?>>Small Pets</option>
      </select>
    </div>
    <!-- Queue Counter Tag -->
    <div class="flex items-center gap-1.5 px-3 h-9 rounded-lg bg-brand-50 border border-brand-200 text-brand font-medium">
      <span class="w-1.5 h-1.5 rounded-full bg-brand"></span>
      <span><?= count($applications) ?> Applicants in Queue</span>
    </div>
  </div>
</form>
<!-- Two-Column Primary Workspace Grid -->
<div class="grid grid-cols-12 gap-6 items-start">
<!-- LEFT COLUMN: Applications Review Table (Col 7) -->
<div id="reviewTableCol" class="col-span-12 xl:col-span-7 bg-white rounded-xl border border-slate-200/80 shadow-sm overflow-hidden flex flex-col">
<!-- Table Header Utility -->
<div class="px-4 py-3 bg-slate-50/80 border-b border-slate-200 flex items-center justify-between text-xs gap-2 flex-wrap">
<div class="flex items-center gap-2 text-slate-500">
<span id="reviewShowingCount">Showing <strong class="text-slate-800"><?= count($applications) ?></strong> applications under <strong class="text-slate-900"><?= ucwords(str_replace('_', ' ', $activeTab)) ?></strong></span>
<span class="w-1 h-1 rounded-full bg-slate-300"></span>
<span class="text-brand font-semibold flex items-center gap-1">
<span class="material-symbols-outlined text-[15px]">pets</span> Live Adoption Database
</span>
</div>
<div class="flex items-center gap-1.5">
<button type="button" id="reopenDrawerBtn" class="hidden px-2.5 py-1 rounded-md bg-brand-50 border border-brand-200 text-brand font-bold text-[11px] hover:bg-brand hover:text-white transition-colors cursor-pointer">
  Open Dossier Panel
</button>
<a href="?tab=<?= htmlspecialchars($activeTab) ?>" class="p-1 rounded text-slate-400 hover:text-slate-700 hover:bg-slate-100 transition-colors" title="Refresh queue">
<span class="material-symbols-outlined text-[16px]">sync</span>
</a>
</div>
</div>
<!-- Table -->
<div class="overflow-x-auto">
<table class="w-full text-left border-collapse text-xs">
<thead>
<tr class="bg-slate-100/70 border-b border-slate-200 text-[11px] font-bold text-slate-400 uppercase tracking-wider h-9">
<th class="pl-4 pr-2 py-2.5 w-8">
<input class="rounded border-slate-300 text-brand focus:ring-brand accent-brand" type="checkbox"/>
</th>
<th class="px-3 py-2.5">APPLICANT</th>
<th class="px-3 py-2.5">PET REQUESTED</th>
<th class="px-3 py-2.5"><?= ($activeTab === 'record_adoptions') ? 'FINALIZED AT / DATE' : 'QUEUE AGE / SLA' ?></th>
<th class="px-3 py-2.5">STATUS</th>
<th class="px-3 py-2.5">REVIEWER</th>
</tr>
</thead>
<tbody class="divide-y divide-slate-100 text-slate-700">
<?php if (empty($applications)): ?>
<tr>
  <td colspan="6" class="px-4 py-12 text-center text-slate-400 text-xs">
    <div class="flex flex-col items-center justify-center gap-1.5">
      <span class="material-symbols-outlined text-[32px] text-slate-300">inbox</span>
      <span class="font-bold text-slate-700 text-sm">No applications in this category</span>
      <span class="text-[11px] text-slate-400">Applications submitted from the adopter portal will automatically appear here.</span>
      <?php 
        $otherMatches = ($searchQuery !== '' && $activeTab !== 'all') ? db_get_applications('all', $searchQuery, $speciesFilter) : [];
      ?>
      <?php if (!empty($otherMatches)): ?>
        <div class="mt-2 text-xs text-slate-600 bg-slate-50 border border-slate-200 px-3 py-1.5 rounded-lg inline-flex items-center gap-1.5">
          <span>Found <strong><?= count($otherMatches) ?></strong> record(s) matching "<strong><?= htmlspecialchars($searchQuery) ?></strong>" in other pipeline stages.</span>
          <a href="?tab=all&search=<?= urlencode($searchQuery) ?>" class="text-brand font-bold underline hover:text-brand-600">View in 'All' Tab &rarr;</a>
        </div>
      <?php endif; ?>
    </div>
  </td>
</tr>
<?php else: ?>
<?php foreach ($applications as $app): 
  $isSelected = ($selectedApp && (int)$selectedApp['id'] === (int)$app['id']);
  $petImg = db_resolve_pet_photo($app['pet_name'] ?? 'Bella', true);
  $rowQueryParams = ['tab' => $activeTab, 'app_id' => (int)$app['id']];
  if ($searchQuery !== '') $rowQueryParams['search'] = $searchQuery;
  if ($speciesFilter !== 'all') $rowQueryParams['species'] = $speciesFilter;
  if ($reviewerFilter !== '') $rowQueryParams['reviewer'] = $reviewerFilter;
  $appUrl = '?' . http_build_query($rowQueryParams);
  $rowStatusLower = strtolower(trim((string)($app['status'] ?? '')));
?>
<tr data-selected-row="<?= $isSelected ? '1' : '0' ?>" class="review-app-row <?= $isSelected ? 'bg-brand-50/40 hover:bg-brand-50/70 border-l-4 border-brand font-semibold' : 'hover:bg-slate-50 transition-colors border-l-4 border-transparent' ?> cursor-pointer" onclick="window.location.href=<?= htmlspecialchars(json_encode($appUrl), ENT_QUOTES, 'UTF-8') ?>">
  <td class="pl-3 pr-2 py-3.5 align-middle" onclick="event.stopPropagation()">
    <input <?= $isSelected ? 'checked' : '' ?> class="rounded border-slate-300 text-brand focus:ring-brand accent-brand cursor-pointer" type="checkbox"/>
  </td>
  <td class="px-3 py-3.5 align-middle">
    <div class="flex flex-col">
      <span class="font-bold text-slate-900 text-[13px] flex items-center gap-1.5">
        <?= htmlspecialchars($app['applicant_name']) ?>
        <?php if (!empty($app['user_email'])): ?>
          <span class="px-1.5 py-0.2 rounded text-[9px] bg-brand text-white font-bold tracking-wider">VERIFIED USER</span>
        <?php endif; ?>
      </span>
      <span class="text-slate-400 font-mono text-[11px]"><?= htmlspecialchars($app['email']) ?></span>
      <span class="text-slate-400 text-[11px] flex items-center gap-0.5 mt-0.5">
        <span class="material-symbols-outlined text-[12px]">location_on</span> <?= htmlspecialchars($app['location']) ?>
      </span>
    </div>
  </td>
  <td class="px-3 py-3.5 align-middle">
    <div class="flex items-center gap-2.5">
      <div class="w-10 h-10 rounded-lg overflow-hidden bg-slate-100 flex-shrink-0 border border-slate-200">
        <img alt="<?= htmlspecialchars($app['pet_name']) ?>" class="w-full h-full object-cover" loading="lazy" decoding="async" src="<?= htmlspecialchars($petImg) ?>" onerror="this.src='../photos/images/Cats/Puspin/Bella/091ec49b-fc17-4f62-895e-5259b873fce0.jpg'"/>
      </div>
      <div class="flex flex-col">
        <span class="font-semibold text-slate-900"><?= htmlspecialchars($app['pet_name']) ?></span>
        <span class="text-[11px] text-slate-400"><?= htmlspecialchars($app['pet_breed'] ?: $app['pet_type']) ?></span>
        <span class="font-mono text-[10px] text-brand font-semibold"><?= htmlspecialchars($app['pet_id']) ?></span>
      </div>
    </div>
  </td>
  <td class="px-3 py-3.5 align-middle">
    <div class="flex flex-col">
      <?php if ($activeTab === 'record_adoptions' || (!empty($app['finalized_at']) && in_array($rowStatusLower, ['approved', 'rejected', 'finalized', 'adopted', 'completed', 'withdrawn'], true) && ($app['tab_category'] ?? '') === 'record_adoptions')): ?>
        <span class="font-mono text-[11px] font-bold text-slate-900 flex items-center gap-1">
          <?php if ($rowStatusLower === 'withdrawn'): ?>
            <span class="material-symbols-outlined text-[14px] text-slate-500">undo</span>
          <?php elseif ($rowStatusLower === 'rejected'): ?>
            <span class="material-symbols-outlined text-[14px] text-rose-600">cancel</span>
          <?php else: ?>
            <span class="material-symbols-outlined text-[14px] text-emerald-600">verified</span>
          <?php endif; ?>
          <?= date('M d, Y', strtotime($app['finalized_at'] ?: $app['updated_at'])) ?>
        </span>
        <span class="text-[10px] text-slate-400 font-mono pl-4"><?= date('g:i A', strtotime($app['finalized_at'] ?: $app['updated_at'])) ?></span>
        <?php
          $recTagClass = match ($rowStatusLower) {
              'rejected' => 'bg-rose-100 text-rose-700',
              'withdrawn' => 'bg-slate-200 text-slate-700',
              'approved' => 'bg-blue-100 text-blue-800',
              default => 'bg-emerald-100 text-emerald-800',
          };
          $recTagLabel = match ($rowStatusLower) {
              'rejected' => 'Rejected in Records',
              'withdrawn' => 'Withdrawn',
              'approved' => 'Approved • Handover',
              default => 'Finalized Record',
          };
        ?>
        <span class="mt-1 px-1.5 py-0.5 rounded text-[10px] font-bold <?= $recTagClass ?> w-fit">
          <?= $recTagLabel ?>
        </span>
      <?php else: ?>
        <span class="font-mono text-[11px] font-medium text-slate-900"><?= date('M d, Y', strtotime($app['created_at'])) ?></span>
        <span class="mt-1 px-1.5 py-0.5 rounded text-[10px] font-bold <?= ($app['sla_type'] === 'urgent') ? 'bg-brand-100 text-brand' : (($app['sla_type'] === 'overdue') ? 'bg-rose-100 text-rose-700' : 'bg-slate-100 text-slate-600') ?> w-fit">
          <?= htmlspecialchars($app['sla_badge']) ?>
        </span>
      <?php endif; ?>
    </div>
  </td>
  <td class="px-3 py-3.5 align-middle">
    <?php
      $statusClass = match($rowStatusLower) {
        'approved', 'finalized', 'adopted', 'completed' => 'bg-emerald-50 text-emerald-700',
        'rejected' => 'bg-rose-50 text-rose-700',
        'withdrawn' => 'bg-slate-100 text-slate-600',
        'contract_pending' => 'bg-indigo-50 text-indigo-700',
        'interview_scheduled' => 'bg-amber-50 text-amber-700',
        'verify_docs' => 'bg-purple-50 text-purple-700',
        default => 'bg-blue-50 text-blue-700',
      };
      $dotClass = match($rowStatusLower) {
        'approved', 'finalized', 'adopted', 'completed' => 'bg-emerald-500',
        'rejected' => 'bg-rose-500',
        'withdrawn' => 'bg-slate-400',
        'contract_pending' => 'bg-indigo-500',
        'interview_scheduled' => 'bg-amber-500',
        'verify_docs' => 'bg-purple-500',
        default => 'bg-blue-500',
      };
    ?>
    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full <?= $statusClass ?> font-medium text-[11px]">
      <span class="w-1.5 h-1.5 rounded-full <?= $dotClass ?>"></span>
      <?= htmlspecialchars($app['status_label']) ?>
    </span>
  </td>
  <td class="px-3 py-3.5 align-middle">
    <?php
      $rowReviewerMeta = function_exists('db_resolve_verified_staff_meta')
          ? db_resolve_verified_staff_meta($app['reviewer'] ?? '')
          : ['name' => $app['reviewer'] ?: 'Marco Reyes', 'initials' => 'MR', 'position' => 'Adoption Coordinator'];
    ?>
    <div class="flex items-center gap-1.5" title="Verified Admin • <?= htmlspecialchars($rowReviewerMeta['position']) ?>">
      <div class="w-6 h-6 rounded-full bg-slate-800 text-white font-mono text-[10px] flex items-center justify-center font-bold">
        <?= htmlspecialchars($rowReviewerMeta['initials']) ?>
      </div>
      <span class="text-slate-800 font-medium"><?= htmlspecialchars($rowReviewerMeta['name']) ?></span>
      <span class="material-symbols-outlined text-emerald-600 text-[13px]" title="Verified Active Admin">verified</span>
    </div>
  </td>
</tr>
<?php endforeach; ?>
<?php endif; ?>
</tbody>
</table>
</div>
<!-- Pagination Footer -->
<div class="px-4 py-3 bg-slate-50/80 border-t border-slate-200 flex items-center justify-between text-xs text-slate-500 mt-auto">
<div class="flex items-center gap-2">
<span>Rows per page:</span>
<select id="reviewRowsPerPage" class="bg-white border border-slate-200 rounded px-2 py-1 text-slate-700 font-mono text-xs focus:ring-1 focus:ring-brand outline-none cursor-pointer">
<option value="10" selected>10</option>
<option value="25">25</option>
<option value="50">50</option>
</select>
</div>
<div class="flex items-center gap-3">
<span id="reviewPageInfo" class="font-mono">Page 1 of 1</span>
<div class="flex items-center gap-1">
<button type="button" id="reviewPrevPageBtn" class="p-1.5 rounded bg-slate-100 text-slate-400 cursor-not-allowed transition-colors" disabled aria-label="Previous page">
<span class="material-symbols-outlined text-[16px]">chevron_left</span>
</button>
<button type="button" id="reviewNextPageBtn" class="p-1.5 rounded bg-white border border-slate-200 text-slate-600 hover:bg-slate-50 transition-colors shadow-xs cursor-pointer" aria-label="Next page">
<span class="material-symbols-outlined text-[16px]">chevron_right</span>
</button>
</div>
</div>
</div>
</div>
<!-- RIGHT COLUMN: Inspection Dossier Drawer (Col 5) -->
<div id="reviewDrawerCol" class="col-span-12 xl:col-span-5 bg-white rounded-xl border border-slate-200/80 shadow-md flex flex-col overflow-hidden">
<?php if ($selectedApp): ?>
<!-- Drawer Header Bar -->
<div class="p-4 bg-slate-50/90 border-b border-slate-200 flex items-start justify-between">
<div class="flex items-center gap-3">
<div class="w-14 h-14 rounded-xl overflow-hidden bg-white border border-slate-200 shrink-0 shadow-sm">
  <img src="<?= htmlspecialchars(db_resolve_pet_photo($selectedApp['pet_name'] ?? 'Bella', true)) ?>" alt="<?= htmlspecialchars($selectedApp['pet_name'] ?? 'Pet') ?>" class="w-full h-full object-cover" onerror="this.src='../photos/images/Cats/Puspin/Bella/091ec49b-fc17-4f62-895e-5259b873fce0.jpg'"/>
</div>
<div>
<div class="flex items-center gap-2">
<span class="font-mono text-xs font-bold text-brand"><?= htmlspecialchars($selectedApp['reference_id']) ?></span>
<?php if ($selectedApp['sla_type'] === 'urgent'): ?>
<span class="px-2 py-0.5 rounded text-[10px] font-bold tracking-wider uppercase bg-rose-100 text-rose-700">
  URGENT SLA
</span>
<?php elseif ($selectedApp['sla_type'] === 'overdue'): ?>
<span class="px-2 py-0.5 rounded text-[10px] font-bold tracking-wider uppercase bg-rose-200 text-rose-800">
  OVERDUE
</span>
<?php else: ?>
<span class="px-2 py-0.5 rounded text-[10px] font-bold tracking-wider uppercase bg-emerald-50 text-emerald-700 border border-emerald-200">
  <?= htmlspecialchars($selectedApp['sla_badge'] ?: 'ON SCHEDULE') ?>
</span>
<?php endif; ?>
</div>
<h2 class="text-lg font-bold text-slate-900 mt-1"><?= htmlspecialchars($selectedApp['applicant_name']) ?></h2>
<div class="flex items-center gap-2 mt-1 text-xs text-slate-500">
<span>Target:</span>
<div class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-white border border-slate-200 font-medium text-slate-800">
<span class="material-symbols-outlined text-[14px] text-brand">pets</span>
<span><?= htmlspecialchars($selectedApp['pet_name']) ?> (<?= htmlspecialchars($selectedApp['pet_breed'] ?: $selectedApp['pet_type']) ?> <?= htmlspecialchars($selectedApp['pet_id']) ?>)</span>
</div>
<span class="font-mono text-[11px] text-slate-400">• <?= date('M d, Y', strtotime($selectedApp['created_at'])) ?></span>
</div>
</div>
</div>
<div class="flex items-center gap-1 text-slate-400">
<button type="button" id="drawerExpandBtn" class="p-1.5 rounded hover:bg-slate-200/60 hover:text-slate-700 transition-colors cursor-pointer" title="Expand dossier view" aria-label="Expand dossier view" aria-pressed="false">
<span id="drawerExpandIcon" class="material-symbols-outlined text-[18px]">open_in_full</span>
</button>
<button type="button" id="drawerCloseBtn" class="p-1.5 rounded hover:bg-slate-200/60 hover:text-slate-700 transition-colors cursor-pointer" title="Close dossier" aria-label="Close dossier">
<span class="material-symbols-outlined text-[18px]">close</span>
</button>
</div>
</div>

<!-- Adoptly Compatibility Index Banner -->
<div class="px-4 py-3 bg-brand-50/60 border-b border-brand-100 flex items-center justify-between text-xs">
<div class="flex items-center gap-2.5">
<span class="material-symbols-outlined text-brand text-[22px]">verified</span>
<div>
<span class="font-bold text-slate-900 block">Adoptly Compatibility Index: 94% Match</span>
<span class="text-[11px] text-slate-500">Household structure matches <?= htmlspecialchars($selectedApp['pet_name']) ?>'s low-stress temperament profile.</span>
</div>
</div>
<span class="px-2 py-0.5 rounded font-mono font-bold text-[11px] bg-brand text-white">HIGH</span>
</div>

<?php
// Compute progressive stage level for the active application (1 to 4)
$appStageLevel = get_application_stage_level($selectedApp);

// Direct top workflow stage to drawer sub-tab connection:
// Review Applications -> Questionnaire
// Verify Documents    -> Documents
// Schedule Interviews -> Interview
// Record Adoptions    -> Agreements
$stageTabMap = [
    'review_applications' => 'questionnaire',
    'verify_documents' => 'documents',
    'schedule_interviews' => 'interview',
    'record_adoptions' => 'agreements',
];

$requestedDrawerTab = $_GET['drawer_tab'] ?? ($stageTabMap[$activeTab] ?? 'questionnaire');
$validDrawerTabs = ['questionnaire', 'documents', 'interview', 'agreements'];
if (!in_array($requestedDrawerTab, $validDrawerTabs, true)) {
    $requestedDrawerTab = 'questionnaire';
}

$tabRequirements = [
    'questionnaire' => [
        'stage' => 1,
        'title' => 'Review Applications',
        'label' => 'Questionnaire',
        'icon' => 'quiz',
    ],
    'documents' => [
        'stage' => 2,
        'title' => 'Verify Documents',
        'label' => 'Documents',
        'icon' => 'folder_open',
    ],
    'interview' => [
        'stage' => 3,
        'title' => 'Schedule Interviews',
        'label' => 'Interview',
        'icon' => 'video_chat',
    ],
    'agreements' => [
        'stage' => 4,
        'title' => 'Record Adoptions',
        'label' => 'Agreements',
        'icon' => 'description',
    ],
];

// Clamp initial drawer tab so a user never lands on a locked stage tab
if ($tabRequirements[$requestedDrawerTab]['stage'] > $appStageLevel) {
    foreach (array_reverse($tabRequirements, true) as $tKey => $tInfo) {
        if ($tInfo['stage'] <= $appStageLevel) {
            $requestedDrawerTab = $tKey;
            break;
        }
    }
}
$activeDrawerTab = $requestedDrawerTab;

// Parse applicant's submitted Adoption Process Form data
$formData = [];
if (!empty($selectedApp['form_data'])) {
    if (is_array($selectedApp['form_data'])) {
        $formData = $selectedApp['form_data'];
    } else {
        $decoded = json_decode($selectedApp['form_data'], true);
        if (is_array($decoded)) {
            $formData = $decoded;
        }
    }
}

$getAns = function(string $key, $default = '') use ($formData) {
    if (isset($formData[$key])) {
        $val = $formData[$key];
        if (is_array($val)) {
            return !empty($val) ? implode(', ', $val) : $default;
        }
        $t = trim((string)$val);
        if ($t !== '') return $t;
    }
    return $default;
};

// Form value maps matching Adoption_process_form.php
$residenceTypeMap = [
    'house' => 'Single Family House (with yard)',
    'townhouse' => 'Townhouse / Duplex',
    'condo' => 'Apartment / Condominium',
    'gated' => 'Gated Community Compound',
    'rural' => 'Rural / Farm Property',
    'other' => 'Other Residence Type'
];
$residenceTypeVal = $getAns('residence_type', '');
$residenceTypeDisplay = $residenceTypeMap[$residenceTypeVal] ?? ($residenceTypeVal ?: ($selectedApp['household_info'] ?: 'Single Family Residence'));

$ownershipMap = [
    'owned' => 'Owned (Sole Owner / Family)',
    'rented' => 'Rented (Pet-Friendly Approved)',
    'family' => 'Living with Parents / Relatives',
    'employer' => 'Employer-Provided Housing'
];
$ownershipVal = $getAns('residence', '');
$ownershipDisplay = $ownershipMap[$ownershipVal] ?? ($ownershipVal ?: 'Owned');

$agreementMap = [
    'yes' => 'Yes, everyone is enthusiastic and fully supportive',
    'mostly' => 'Mostly on board — some members have questions',
    'surprise' => 'Surprise gift / not everyone is aware yet'
];
$agreementVal = $getAns('agreement', '');
$agreementDisplay = $agreementMap[$agreementVal] ?? ($agreementVal ?: 'Yes, everyone is enthusiastic and fully supportive');

$experienceMap = [
    'current' => 'Currently has companion pets at home',
    'lifelong' => 'Lifelong companion animal guardian',
    'rescue' => 'Previous rescue pet guardian',
    'special' => 'Experienced with senior or special-needs pets',
    'first' => 'First-time primary caregiver',
    'experienced' => 'Experienced guardian'
];
$expVal = $getAns('care_experience', '') ?: $getAns('prior_experience', '');
$experienceDisplay = $experienceMap[$expVal] ?? ($expVal ?: ($selectedApp['care_experience'] ?: 'Has cared for domestic pets with regular wellness checkups, routine vaccinations, and proper enrichment.'));

$currentAnimalsRaw = $formData['current_animals'] ?? [];
$currentAnimalsList = is_array($currentAnimalsRaw) ? implode(', ', array_map('ucfirst', $currentAnimalsRaw)) : (string)$currentAnimalsRaw;
if (!$currentAnimalsList || $currentAnimalsList === 'none' || $currentAnimalsList === 'None') {
    $currentAnimalsList = 'None currently';
}

$pastRescueMap = [
    'shelter' => 'Yes, from registered shelter / rescue haven',
    'street' => 'Yes, rescued stray/abandoned animal directly',
    'no' => 'First-time rescue adoption'
];
$pastRescueVal = $getAns('past_rescue', '');
$pastRescueDisplay = $pastRescueMap[$pastRescueVal] ?? ($pastRescueVal ?: 'Yes, from registered shelter');

$outdoorMap = [
    'fenced' => 'Fully fenced private yard (height: 5ft+)',
    'unfenced' => 'Unfenced private yard / open lawn',
    'balcony' => 'Balcony / Terrace with secure pet railing or netting',
    'park' => 'Common apartment park / community dog run',
    'indoor' => 'No outdoor yard / Indoor-only home'
];
$outdoorRaw = $formData['outdoor_space'] ?? [];
if (is_array($outdoorRaw)) {
    $outdoorDisplays = array_map(function($v) use ($outdoorMap) { return $outdoorMap[$v] ?? ucfirst($v); }, $outdoorRaw);
    $outdoorSpaceDisplay = !empty($outdoorDisplays) ? implode('; ', $outdoorDisplays) : 'Fenced / Enclosed (Verified)';
} else {
    $outdoorSpaceDisplay = $outdoorMap[$outdoorRaw] ?? ($outdoorRaw ?: 'Fenced / Enclosed (Verified)');
}

$petStayMap = [
    'inside' => 'Inside main home with family',
    'room' => 'Designated indoor pet room',
    'mixed' => 'Indoors at night, secure yard during day',
    'crate' => 'Crated / Penned when away',
    'porch' => 'Enclosed porch / climate-controlled terrace'
];
$petStayRaw = $formData['pet_stay'] ?? [];
if (is_array($petStayRaw)) {
    $petStayDisplays = array_map(function($v) use ($petStayMap) { return $petStayMap[$v] ?? ucfirst($v); }, $petStayRaw);
    $petStayDisplay = !empty($petStayDisplays) ? implode('; ', $petStayDisplays) : 'Inside main home with family';
} else {
    $petStayDisplay = $petStayMap[$petStayRaw] ?? ($petStayRaw ?: 'Inside main home with family');
}

$platformMap = [
    'meet' => 'Google Meet (Email Calendar Invite)',
    'zoom' => 'Zoom Video Meeting',
    'viber' => 'WhatsApp / Viber Direct Video Call'
];
$incomeSourceMap = [
    'employed' => 'Employed (Full-time)',
    'freelance' => 'Freelance / Remote Contractor',
    'allowance' => 'Allowance / Student Support',
    'retired' => 'Retired / Pensioner',
    'other' => 'Other Income Source',
];
$incomeSourceRaw = $formData['income_source'] ?? [];
$incomeSourceOtherText = trim((string)($formData['income_source_other'] ?? ''));
if (is_array($incomeSourceRaw)) {
    $incomeSourceParts = array_map(function ($v) use ($incomeSourceMap, $incomeSourceOtherText) {
        if ($v === 'other' && $incomeSourceOtherText !== '') {
            return 'Other: ' . $incomeSourceOtherText;
        }
        return $incomeSourceMap[$v] ?? ucfirst((string)$v);
    }, $incomeSourceRaw);
    $incomeSourceDisplay = !empty($incomeSourceParts) ? implode(', ', $incomeSourceParts) : 'Employed';
} else {
    $incKey = trim((string)$incomeSourceRaw);
    if ($incKey === 'other' && $incomeSourceOtherText !== '') {
        $incomeSourceDisplay = 'Other: ' . $incomeSourceOtherText;
    } else {
        $incomeSourceDisplay = $incomeSourceMap[$incKey] ?? ($incKey !== '' ? ucfirst($incKey) : 'Employed');
    }
}
$platformVal = $getAns('platform', 'meet');
$platformDisplay = $platformMap[$platformVal] ?? ($platformVal ?: 'Google Meet');

// Resolve adopter's preferred meeting platform
$adopterPlatformChoice = strtolower(trim((string)$platformVal));
if (strpos($adopterPlatformChoice, 'zoom') !== false) {
    $adopterPlatform = 'zoom';
    $platformShort = 'Zoom';
} elseif (strpos($adopterPlatformChoice, 'viber') !== false || strpos($adopterPlatformChoice, 'whatsapp') !== false) {
    $adopterPlatform = 'viber';
    $platformShort = 'WhatsApp';
} else {
    $adopterPlatform = 'meet';
    $platformShort = 'Google Meet';
}

$cleanPhone = preg_replace('/[^0-9]/', '', (string)($selectedApp['phone'] ?? ''));
if (str_starts_with($cleanPhone, '09')) {
    $cleanPhone = '63' . substr($cleanPhone, 1);
} elseif (strlen($cleanPhone) === 10 && str_starts_with($cleanPhone, '9')) {
    $cleanPhone = '63' . $cleanPhone;
}

// Hydrate real admin-configured meeting links (strictly locked until Admin adds a link)
$appMeetingLinks = function_exists('db_get_application_meeting_links')
    ? db_get_application_meeting_links($selectedApp ?? null)
    : [
        'meet' => ['url' => '', 'display' => '', 'raw_input' => '', 'unlocked' => false],
        'zoom' => ['url' => '', 'display' => '', 'raw_input' => '', 'passcode' => '', 'unlocked' => false],
        'viber' => ['url' => '', 'viber_url' => '', 'display' => '', 'raw_input' => '', 'unlocked' => false],
        'active_platform' => $adopterPlatform,
        'any_unlocked' => false,
        'unlocked_count' => 0,
    ];
$activeReviewPlatform = (string)($appMeetingLinks['active_platform'] ?? $adopterPlatform);
$meetEntry = $appMeetingLinks['meet'];
$zoomEntry = $appMeetingLinks['zoom'];
$viberEntry = $appMeetingLinks['viber'];
$meetDirectUrl = (string)($meetEntry['url'] ?? '');
$meetUrl = $meetDirectUrl;
$meetCode = (string)($meetEntry['display'] ?? '');
$zoomJoinUrl = (string)($zoomEntry['url'] ?? '');
$zoomUrl = $zoomJoinUrl;
$zoomFormattedId = (string)($zoomEntry['display'] ?? '');
$zoomPwd = (string)($zoomEntry['passcode'] ?? '');
$waUrl = (string)($viberEntry['url'] ?? '');
$viberUrl = (string)($viberEntry['viber_url'] ?? $waUrl);

$financialPayerMap = [
    'primary' => 'Primary Applicant',
    'shared' => 'Shared Household',
    'sponsor' => 'Co-sign / Sponsor'
];

$emergencyMap = [
    'yes' => 'Yes, 24/7 emergency facility',
    'partner' => 'Standard hours with 24/7 emergency partner',
    'no' => 'Standard clinic hours only',
    'unsure' => 'Unsure / Need shelter recommendation'
];

$formatSlot = function($d, $t) {
    if (empty($d) && empty($t)) return null;
    $timeStr = !empty($t) ? $t : '';
    $ts = @strtotime((string)$d);
    if ($ts && $ts > 0 && $ts < 2147483647) {
        $dateStr = date('D, M d, Y', $ts);
    } else {
        $dateStr = (string)$d;
    }
    return $dateStr . ($timeStr !== '' ? ' at ' . $timeStr : '');
};

$slot1 = $formatSlot($getAns('date'), $getAns('time'));
$slot2 = $formatSlot($getAns('date2'), $getAns('time2'));
$slot3 = $formatSlot($getAns('date3'), $getAns('time3'));

$reviewedDocs = !empty($selectedApp['id']) ? db_get_application_reviewed_documents($selectedApp['id']) : [];
$appCleanName = preg_replace('/[^a-zA-Z0-9]/', '', $selectedApp['applicant_name'] ?? 'Applicant');

$docChecklist = [
    'gov_id' => [
        'key' => 'gov_id',
        'title' => 'Government Photo ID',
        'icon' => 'badge',
        'filename' => (!empty($appUploadedIdPhotos) ? $appUploadedIdPhotos[0]['name'] : 'No ID image uploaded'),
        'badge_label' => 'Valid PH Government ID',
        'type' => 'id_card',
    ],
    'home_proof' => [
        'key' => 'home_proof',
        'title' => 'Proof of Home Ownership / Deed',
        'icon' => 'receipt_long',
        'filename' => (!empty($appUploadedHomeProof) ? $appUploadedHomeProof[0]['name'] : (!empty($appUploadedIdPhotos) ? ('No deed uploaded • ID: ' . $appUploadedIdPhotos[0]['name']) : 'No proof document uploaded')),
        'badge_label' => 'Barangay Residency / Title',
        'type' => 'deed_certificate',
    ],
    'home_photos' => [
        'key' => 'home_photos',
        'title' => 'Home Living Space Photos' . (!empty($appUploadedHomePhotos) ? ' (' . count($appUploadedHomePhotos) . ')' : ''),
        'icon' => 'photo_camera',
        'filename' => (!empty($appUploadedHomePhotos) ? (count($appUploadedHomePhotos) . ' Uploaded Photo(s) Attached') : 'No uploaded photos attached'),
        'badge_label' => 'Uploaded Living Space Photos',
        'type' => 'photos_gallery',
    ],
];

$vCount = 0;
$rCount = 0;
foreach ($docChecklist as $dKey => $dCfg) {
    $st = $reviewedDocs[$dKey]['status'] ?? 'pending';
    if ($st === 'verified') $vCount++;
    elseif ($st === 'rejected') $rCount++;
}
$uploadedDocCount = (!empty($appUploadedIdPhotos) ? 1 : 0)
    + (!empty($appUploadedHomeProof) ? 1 : 0)
    + (!empty($appUploadedHomePhotos) ? 1 : 0);

if ($rCount > 0) {
    $summaryBadgeClass = 'text-rose-600 bg-rose-50 border-rose-200';
    $summaryBadgeText = "Action Needed ({$rCount} Rejected)";
} elseif ($vCount === count($docChecklist)) {
    $summaryBadgeClass = 'text-emerald-700 bg-emerald-50 border-emerald-200';
    $summaryBadgeText = "All 3 Verified";
} elseif ($vCount > 0) {
    $summaryBadgeClass = 'text-brand bg-brand-50 border-brand-200';
    $summaryBadgeText = "{$vCount} of 3 Verified";
} elseif ($uploadedDocCount === 0) {
    $summaryBadgeClass = 'text-amber-700 bg-amber-50 border-amber-200';
    $summaryBadgeText = "0 of 3 Submitted • Awaiting Uploads";
} else {
    $summaryBadgeClass = 'text-slate-600 bg-slate-100 border-slate-200';
    $summaryBadgeText = "{$uploadedDocCount} of 3 Submitted • Pending Review";
}

$tabRequirements['documents']['label'] = "Documents (" . ($vCount > 0 || $rCount > 0 ? "{$vCount}/3" : "{$uploadedDocCount}/3 Uploaded") . ")";
?>

<!-- Drawer Tab Bar with Progressive Stage Unlocking -->
<div class="flex items-center border-b border-slate-200 px-3 pt-2 gap-1 text-xs font-medium bg-white overflow-x-auto" id="drawerTabBar">
<?php foreach ($tabRequirements as $tKey => $tInfo): 
    $isUnlocked = ($appStageLevel >= $tInfo['stage']);
    $isActive = ($activeDrawerTab === $tKey);
?>
  <?php if ($isUnlocked): ?>
    <button type="button"
            id="tab-btn-<?= $tKey ?>"
            onclick="switchDrawerTab('<?= $tKey ?>')"
            class="drawer-tab-btn pb-2.5 px-2.5 flex items-center gap-1.5 transition-all cursor-pointer whitespace-nowrap <?= $isActive ? 'border-b-2 border-brand text-brand font-bold bg-brand-50/20' : 'text-slate-500 hover:text-slate-800 hover:bg-slate-50 border-b-2 border-transparent' ?>">
      <span class="material-symbols-outlined text-[16px] <?= $isActive ? 'text-brand' : 'text-slate-400' ?>"><?= $tInfo['icon'] ?></span>
      <span><?= htmlspecialchars($tInfo['label']) ?></span>
      <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 ml-0.5" title="Stage reached &amp; unlocked"></span>
    </button>
  <?php else: ?>
    <button type="button"
            id="tab-btn-<?= $tKey ?>"
            data-tab-label="<?= htmlspecialchars($tInfo['label'], ENT_QUOTES, 'UTF-8') ?>"
            data-req-stage="<?= (int)$tInfo['stage'] ?>"
            data-cur-stage="<?= (int)$appStageLevel ?>"
            data-stage-title="<?= htmlspecialchars($tInfo['title'], ENT_QUOTES, 'UTF-8') ?>"
            onclick="handleLockedTabClick(this.dataset.tabLabel, Number(this.dataset.reqStage), Number(this.dataset.curStage), this.dataset.stageTitle)"
            title="Locked: Stage 0<?= $tInfo['stage'] ?> (<?= htmlspecialchars($tInfo['title']) ?>) has not been reached yet"
            class="drawer-tab-btn pb-2.5 px-2.5 flex items-center gap-1.5 text-slate-400 bg-slate-50/70 opacity-60 cursor-not-allowed border-b-2 border-transparent select-none transition-colors whitespace-nowrap">
      <span class="material-symbols-outlined text-[15px] text-slate-400">lock</span>
      <span><?= htmlspecialchars($tInfo['label']) ?></span>
      <span class="text-[9px] font-mono px-1 py-0.2 rounded bg-slate-200/80 text-slate-500 uppercase font-bold">Locked</span>
    </button>
  <?php endif; ?>
<?php endforeach; ?>
</div>

<!-- Locked Stage Inline Toast Notice -->
<div id="lockedStageToast" class="hidden mx-4 mt-3 p-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 text-xs flex items-center justify-between shadow-xs">
  <div class="flex items-center gap-2">
    <span class="material-symbols-outlined text-amber-600 text-[18px]">lock</span>
    <span id="lockedStageToastMsg">Stage not reached yet.</span>
  </div>
  <button type="button" onclick="document.getElementById('lockedStageToast').classList.add('hidden')" class="text-amber-500 hover:text-amber-700 font-bold px-1.5 cursor-pointer">✕</button>
</div>

<!-- Scrollable Drawer Body with 4 Individual Stage Panels -->
<div class="p-4 space-y-4 max-h-[580px] overflow-y-auto text-xs" id="drawerBodyContainer">

  <!-- ============================================================== -->
  <!-- TAB PANEL 1: QUESTIONNAIRE (Review Applications - Stage 1)     -->
  <!-- ============================================================== -->
  <div id="tab-panel-questionnaire" class="drawer-tab-panel <?= ($activeDrawerTab === 'questionnaire') ? '' : 'hidden' ?> space-y-4">
    <!-- Housing & Living Environment Card -->
    <div class="bg-slate-50 p-3.5 rounded-xl border border-slate-200/80 space-y-2">
      <div class="flex items-center justify-between">
        <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">HOUSING &amp; ENVIRONMENT</span>
        <span class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[10px] font-bold">Verified Guardian</span>
      </div>
      <div class="grid grid-cols-2 gap-2.5 pt-1">
        <div>
          <span class="text-[11px] text-slate-400 block">Home Type &amp; Space</span>
          <span class="font-semibold text-slate-900 text-xs"><?= htmlspecialchars($residenceTypeDisplay) ?></span>
        </div>
        <div>
          <span class="text-[11px] text-slate-400 block">Residence Ownership</span>
          <span class="font-semibold text-slate-900 text-xs"><?= htmlspecialchars($ownershipDisplay) ?></span>
        </div>
        <div>
          <span class="text-[11px] text-slate-400 block">Yard / Outdoor Safety</span>
          <span class="font-semibold text-slate-900 text-xs"><?= htmlspecialchars($outdoorSpaceDisplay) ?></span>
        </div>
        <div>
          <span class="text-[11px] text-slate-400 block">Primary Pet Living Area</span>
          <span class="font-semibold text-slate-900 text-xs"><?= htmlspecialchars($petStayDisplay) ?></span>
        </div>
        <div>
          <span class="text-[11px] text-slate-400 block">Household Members</span>
          <span class="font-semibold text-slate-900 text-xs"><?= htmlspecialchars($getAns('household_count', $getAns('household_members', '2-3 people'))) ?></span>
          <?php if ($getAns('household_people')): ?>
            <span class="text-slate-500 text-[10px] block truncate"><?= htmlspecialchars($getAns('household_people')) ?></span>
          <?php endif; ?>
        </div>
        <div>
          <span class="text-[11px] text-slate-400 block">Household Agreement</span>
          <span class="text-slate-800 text-xs font-semibold"><?= htmlspecialchars($agreementDisplay) ?></span>
        </div>
        <div>
          <span class="text-[11px] text-slate-400 block">Contact Information</span>
          <span class="text-slate-800 text-xs truncate block"><?= htmlspecialchars($selectedApp['email']) ?></span>
          <span class="text-slate-500 text-[11px] font-mono"><?= htmlspecialchars($selectedApp['phone']) ?></span>
        </div>
        <div>
          <span class="text-[11px] text-slate-400 block">Location &amp; Facility</span>
          <span class="text-slate-800 text-xs font-semibold"><?= htmlspecialchars(db_normalize_ph_location($selectedApp['location'] ?? '') ?: 'Quezon City, Metro Manila') ?></span>
          <span class="text-slate-500 text-[11px] block"><?= htmlspecialchars(db_normalize_ph_location($selectedApp['shelter_location'] ?? '') ?: 'Quezon City Animal Shelter') ?></span>
        </div>
      </div>
      <?php if ($getAns('household_notes')): ?>
        <div class="mt-2 pt-2 border-t border-slate-200/60 text-[11px] text-slate-600">
          <span class="font-bold text-slate-500">Household Notes:</span> <?= htmlspecialchars($getAns('household_notes')) ?>
        </div>
      <?php endif; ?>
    </div>

    <!-- Pet Ownership & Care Experience Card -->
    <div class="bg-slate-50 p-3.5 rounded-xl border border-slate-200/80 space-y-2">
      <div class="flex items-center justify-between">
        <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">PET OWNERSHIP &amp; CARE EXPERIENCE</span>
        <span class="px-2 py-0.5 rounded bg-blue-50 text-blue-700 border border-blue-200 text-[10px] font-bold">Tier A Caregiver</span>
      </div>
      <p class="text-slate-700 leading-relaxed text-xs">
        "<?= htmlspecialchars($experienceDisplay) ?>"
      </p>
      <div class="grid grid-cols-2 gap-2 pt-1 text-[11px]">
        <div class="p-2 bg-white rounded-lg border border-slate-200">
          <span class="text-slate-400 block text-[10px]">CURRENT PETS AT HOME</span>
          <span class="font-semibold text-slate-800 text-xs"><?= htmlspecialchars($currentAnimalsList) ?></span>
        </div>
        <div class="p-2 bg-white rounded-lg border border-slate-200">
          <span class="text-slate-400 block text-[10px]">PAST RESCUE EXPERIENCE</span>
          <span class="font-semibold text-slate-800 text-xs"><?= htmlspecialchars($pastRescueDisplay) ?></span>
        </div>
      </div>
      <div class="p-2.5 bg-white rounded-lg border border-slate-200 flex items-center justify-between mt-1">
        <div class="flex items-center gap-2">
          <span class="material-symbols-outlined text-brand text-[20px]">local_hospital</span>
          <div class="flex flex-col">
            <span class="font-semibold text-slate-900 text-xs"><?= htmlspecialchars($getAns('clinic', 'Makati Pet Care Veterinary Clinic')) ?></span>
            <span class="text-[10px] font-mono text-slate-400"><?= htmlspecialchars($getAns('clinic_location', 'Veterinary Ref #VET-8820')) ?> • <?= htmlspecialchars($emergencyMap[$getAns('emergency', 'yes')] ?? '24/7 Facility') ?></span>
          </div>
        </div>
        <span class="px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-bold">Verified Vet</span>
      </div>
    </div>

    <!-- Applicant Statement & Motivation Card -->
    <div class="bg-slate-50 p-3.5 rounded-xl border border-slate-200/80 space-y-2">
      <div class="flex items-center justify-between">
        <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">APPLICANT MOTIVATION &amp; CARE PLAN</span>
        <span class="text-[10px] text-slate-400 font-mono">From Form Section #ADP-INF</span>
      </div>
      <div class="text-slate-700 italic bg-white p-3 rounded-lg border border-slate-200 leading-relaxed text-xs">
        "<?= htmlspecialchars($getAns('reason', $selectedApp['notes'] ?: 'Looking for an affectionate indoor companion that gets along well with gentle family members. Ready to give a loving forever home.')) ?>"
      </div>
      <div class="grid grid-cols-2 gap-2 pt-1 text-[11px]">
        <div>
          <span class="text-slate-400 block text-[10px]">ALTERNATIVE PET PREFERENCE</span>
          <span class="font-medium text-slate-800"><?= htmlspecialchars($getAns('alternative') === 'open' ? 'Open to other compatible rescues' : 'Specifically interested in this rescue') ?></span>
        </div>
        <div>
          <span class="text-slate-400 block text-[10px]">PRIMARY CAREGIVER</span>
          <span class="font-medium text-slate-800"><?= htmlspecialchars($financialPayerMap[$getAns('daily_care', 'primary')] ?? 'Primary Applicant') ?></span>
        </div>
      </div>
      <?php if ($getAns('care_plan')): ?>
        <div class="p-2 bg-white rounded-lg border border-slate-200 text-[11px]">
          <span class="text-slate-400 block text-[10px] font-bold">DAYTIME SUPERVISION &amp; CARE PLAN:</span>
          <span class="text-slate-700"><?= htmlspecialchars($getAns('care_plan')) ?></span>
        </div>
      <?php endif; ?>
    </div>

    <!-- Financial Feasibility & Readiness Card -->
    <div class="bg-slate-50 p-3.5 rounded-xl border border-slate-200/80 space-y-2">
      <div class="flex items-center justify-between">
        <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">FINANCIAL &amp; CARE READINESS</span>
        <span class="font-mono text-xs font-bold text-brand bg-brand-50 px-2 py-0.5 rounded border border-brand-200">Tier A Approved</span>
      </div>
      <div class="grid grid-cols-2 gap-2 text-[11px]">
        <div class="p-2 bg-white rounded-lg border border-slate-200">
          <span class="text-slate-400 block text-[10px]">MONTHLY INCOME RANGE</span>
          <span class="font-semibold text-slate-900"><?= htmlspecialchars($getAns('income', $selectedApp['income_range'] ?: '₱50k – ₱100k')) ?></span>
        </div>
        <div class="p-2 bg-white rounded-lg border border-slate-200">
          <span class="text-slate-400 block text-[10px]">INCOME SOURCE</span>
          <span class="font-semibold text-slate-900"><?= htmlspecialchars($incomeSourceDisplay) ?></span>
        </div>
      </div>
      <!-- 5-Point Readiness Scale Summary -->
      <div class="bg-white p-2.5 rounded-lg border border-slate-200 space-y-1.5">
        <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block">APPLICANT SELF-ASSESSMENT RATINGS (OUT OF 5)</span>
        <div class="grid grid-cols-2 gap-x-3 gap-y-1 text-[11px] text-slate-600">
          <div class="flex items-center justify-between">
            <span>Patience &amp; Positive Training:</span>
            <span class="font-bold text-brand font-mono"><?= (int)$getAns('readiness-patience', 4) ?>/5 ★</span>
          </div>
          <div class="flex items-center justify-between">
            <span>Ongoing Financial Budget:</span>
            <span class="font-bold text-brand font-mono"><?= (int)$getAns('readiness-financial', 4) ?>/5 ★</span>
          </div>
          <div class="flex items-center justify-between">
            <span>Emergency Medical Cushion:</span>
            <span class="font-bold text-brand font-mono"><?= (int)$getAns('readiness-medical', 4) ?>/5 ★</span>
          </div>
          <div class="flex items-center justify-between">
            <span>Daily Time &amp; Stimulation:</span>
            <span class="font-bold text-brand font-mono"><?= (int)$getAns('readiness-time', 4) ?>/5 ★</span>
          </div>
          <div class="flex items-center justify-between col-span-2">
            <span>Rescue 3-3-3 Decompression Rule:</span>
            <span class="font-bold text-brand font-mono"><?= (int)$getAns('readiness-decompression', 4) ?>/5 ★</span>
          </div>
        </div>
      </div>
      <div class="flex items-center justify-between p-2 bg-white rounded-lg border border-slate-200 text-[11px]">
        <span class="text-slate-600 font-medium">Spay/Neuter (Kapon) Agreement:</span>
        <span class="px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 font-bold border border-emerald-200">✓ Fully Committed</span>
      </div>
    </div>
  </div>

  <!-- ============================================================== -->
  <!-- TAB PANEL 2: DOCUMENTS (Verify Documents - Stage 2)            -->
  <!-- ============================================================== -->
  <div id="tab-panel-documents" class="drawer-tab-panel <?= ($activeDrawerTab === 'documents') ? '' : 'hidden' ?> space-y-4">
    <!-- Document Verification Status Header Card -->
    <div class="bg-slate-50 p-3.5 rounded-xl border border-slate-200/80 space-y-2">
      <div class="flex items-center justify-between">
        <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">UPLOADED DOCUMENTS STATUS</span>
        <span class="text-[11px] font-mono px-2 py-0.5 rounded border <?= $summaryBadgeClass ?> font-semibold" id="doc_overall_status"><?= htmlspecialchars($summaryBadgeText) ?></span>
      </div>
      <p class="text-slate-600 text-xs leading-relaxed">
        Supporting identity, proof of residence, and home photos submitted through the adoption application form. Click <strong>Review</strong> or <strong>View</strong> to examine credentials in detail.
      </p>
    </div>

    <!-- Document Checklist Rows -->
    <div class="space-y-2" id="documents_list_container">
      <?php foreach ($docChecklist as $dKey => $dCfg): 
          $review = $reviewedDocs[$dKey] ?? null;
          $status = $review['status'] ?? 'pending';
          $docAdmin = $review['admin'] ?? '';
          $revDate = $review['formatted_date'] ?? ($review['reviewed_at'] ?? '');
      ?>
        <div class="flex items-center justify-between p-3 bg-white rounded-xl border border-slate-200 hover:border-slate-300 transition-colors shadow-2xs" id="doc_row_<?= $dKey ?>">
          <div class="flex items-center gap-2.5">
            <div class="w-9 h-9 rounded-lg bg-slate-100 flex items-center justify-center text-slate-600">
              <span class="material-symbols-outlined text-[20px]"><?= $dCfg['icon'] ?></span>
            </div>
            <div>
              <span class="font-semibold text-slate-900 block text-xs"><?= htmlspecialchars($dCfg['title']) ?></span>
              <span class="font-mono text-[10px] text-slate-400 truncate block max-w-[180px]"><?= htmlspecialchars($dCfg['filename']) ?></span>
            </div>
          </div>
          <div class="flex items-center gap-2">
            <?php if ($status === 'verified'): ?>
              <span class="px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 text-[10px] font-bold flex items-center gap-1 border border-emerald-200" title="Verified by <?= htmlspecialchars($docAdmin) ?> on <?= htmlspecialchars($revDate) ?>">
                <span class="material-symbols-outlined text-[12px] text-emerald-600 font-bold">check</span>
                <span>Verified<?= $docAdmin ? ' by ' . htmlspecialchars($docAdmin) : '' ?></span>
              </span>
              <button type="button" onclick="openDocReviewModal('<?= $dKey ?>')" class="px-2.5 py-1 rounded bg-slate-50 border border-slate-200 text-slate-700 text-[11px] font-semibold hover:bg-slate-100 transition-colors shadow-2xs cursor-pointer flex items-center gap-1">
                <span class="material-symbols-outlined text-[14px]">visibility</span>
                <span>View</span>
              </button>
            <?php elseif ($status === 'rejected'): ?>
              <span class="px-2 py-0.5 rounded bg-rose-50 text-rose-700 text-[10px] font-bold flex items-center gap-1 border border-rose-200" title="Rejected by <?= htmlspecialchars($docAdmin) ?> on <?= htmlspecialchars($revDate) ?>">
                <span class="material-symbols-outlined text-[12px] text-rose-600 font-bold">close</span>
                <span>Rejected<?= $docAdmin ? ' by ' . htmlspecialchars($docAdmin) : '' ?></span>
              </span>
              <button type="button" onclick="openDocReviewModal('<?= $dKey ?>')" class="px-2.5 py-1 rounded bg-slate-50 border border-slate-200 text-slate-700 text-[11px] font-semibold hover:bg-slate-100 transition-colors shadow-2xs cursor-pointer flex items-center gap-1">
                <span class="material-symbols-outlined text-[14px]">visibility</span>
                <span>View</span>
              </button>
            <?php else: ?>
              <span class="px-2 py-0.5 rounded bg-amber-50 text-amber-700 text-[10px] font-medium flex items-center gap-1 border border-amber-200/80">
                <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                <span>Pending Review</span>
              </span>
              <button type="button" onclick="openDocReviewModal('<?= $dKey ?>')" class="px-3 py-1 rounded bg-brand text-white text-[11px] font-semibold hover:bg-brand-600 transition-all shadow-xs flex items-center gap-1 cursor-pointer">
                <span class="material-symbols-outlined text-[13px]">visibility</span>
                <span>Review</span>
              </button>
            <?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>

    <!-- Home Living Space Physical Safeguards Card (bound to real document reviews & form_data) -->
    <?php
      $homePhotosRev = $reviewedDocs['home_photos']['status'] ?? 'pending';
      $homeProofRev = $reviewedDocs['home_proof']['status'] ?? 'pending';
      $govIdRev = $reviewedDocs['gov_id']['status'] ?? 'pending';

      $sgHeaderClass = ($vCount === 3)
          ? 'bg-emerald-100 text-emerald-800'
          : (($rCount > 0) ? 'bg-rose-100 text-rose-700' : 'bg-amber-50 text-amber-800 border border-amber-200');
      $sgHeaderLabel = ($vCount === 3)
          ? 'All Verified'
          : (($rCount > 0) ? 'Flagged / Action Needed' : ($vCount > 0 ? "{$vCount}/3 Verified" : 'Pending Inspection'));

      $renderDocStatePill = static function (string $revStatus, bool $hasUpload, string $verifiedText): array {
          if ($revStatus === 'verified') {
              return ['class' => 'text-emerald-700', 'icon' => 'check_circle', 'label' => $verifiedText];
          }
          if ($revStatus === 'rejected') {
              return ['class' => 'text-rose-600', 'icon' => 'cancel', 'label' => 'Rejected / Resubmit Req'];
          }
          if ($hasUpload) {
              return ['class' => 'text-amber-700', 'icon' => 'schedule', 'label' => 'Uploaded • Pending Review'];
          }
          return ['class' => 'text-slate-500', 'icon' => 'hourglass_empty', 'label' => 'Awaiting Upload'];
      };

      $sgFence = $renderDocStatePill($homePhotosRev, !empty($appUploadedHomePhotos), 'Verified (' . $outdoorSpaceDisplay . ')');
      $sgIndoor = $renderDocStatePill($homePhotosRev, !empty($appUploadedHomePhotos), 'Verified (' . $petStayDisplay . ')');
      $sgDeed = $renderDocStatePill($homeProofRev, !empty($appUploadedHomeProof), 'Verified Residence Proof');
      $sgId = $renderDocStatePill($govIdRev, !empty($appUploadedIdPhotos), 'Government ID Verified');
    ?>
    <div class="bg-slate-50 p-3.5 rounded-xl border border-slate-200/80 space-y-2">
      <div class="flex items-center justify-between">
        <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">ENVIRONMENT &amp; DOCUMENT CHECKS</span>
        <span class="px-2 py-0.5 rounded <?= $sgHeaderClass ?> text-[10px] font-bold"><?= htmlspecialchars($sgHeaderLabel) ?></span>
      </div>
      <div class="space-y-1.5 text-xs text-slate-700">
        <div class="p-2 bg-white rounded-lg border border-slate-200 flex items-center justify-between gap-2">
          <span class="font-medium text-slate-700">Government Identity Check</span>
          <span class="font-mono <?= $sgId['class'] ?> font-bold text-[11px] flex items-center gap-1 text-right">
            <span class="material-symbols-outlined text-[14px]"><?= $sgId['icon'] ?></span> <?= htmlspecialchars($sgId['label']) ?>
          </span>
        </div>
        <div class="p-2 bg-white rounded-lg border border-slate-200 flex items-center justify-between gap-2">
          <span class="font-medium text-slate-700">Perimeter Fence &amp; Balcony Safety</span>
          <span class="font-mono <?= $sgFence['class'] ?> font-bold text-[11px] flex items-center gap-1 text-right truncate max-w-[60%]" title="<?= htmlspecialchars($sgFence['label']) ?>">
            <span class="material-symbols-outlined text-[14px] shrink-0"><?= $sgFence['icon'] ?></span> <span class="truncate"><?= htmlspecialchars($sgFence['label']) ?></span>
          </span>
        </div>
        <div class="p-2 bg-white rounded-lg border border-slate-200 flex items-center justify-between gap-2">
          <span class="font-medium text-slate-700">Indoor Pet Living &amp; Sleeping Area</span>
          <span class="font-mono <?= $sgIndoor['class'] ?> font-bold text-[11px] flex items-center gap-1 text-right truncate max-w-[60%]" title="<?= htmlspecialchars($sgIndoor['label']) ?>">
            <span class="material-symbols-outlined text-[14px] shrink-0"><?= $sgIndoor['icon'] ?></span> <span class="truncate"><?= htmlspecialchars($sgIndoor['label']) ?></span>
          </span>
        </div>
        <div class="p-2 bg-white rounded-lg border border-slate-200 flex items-center justify-between gap-2">
          <span class="font-medium text-slate-700">Address Verification Deed Match</span>
          <span class="font-mono <?= $sgDeed['class'] ?> font-bold text-[11px] flex items-center gap-1 text-right">
            <span class="material-symbols-outlined text-[14px]"><?= $sgDeed['icon'] ?></span> <?= htmlspecialchars($sgDeed['label']) ?>
          </span>
        </div>
      </div>
    </div>
  </div>

  <!-- ============================================================== -->
  <!-- TAB PANEL 3: INTERVIEW (Schedule Interviews - Stage 3)         -->
  <!-- ============================================================== -->
  <div id="tab-panel-interview" class="drawer-tab-panel <?= ($activeDrawerTab === 'interview') ? '' : 'hidden' ?> space-y-4">
    <!-- Applicant's Submitted Interview Availability Card (From Section #APP-SLOTS) -->
    <div class="bg-slate-50 p-3.5 rounded-xl border border-slate-200/80 space-y-2">
      <div class="flex items-center justify-between">
        <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">APPLICANT SUBMITTED INTERVIEW SLOTS</span>
        <span class="px-2 py-0.5 rounded bg-brand-50 text-brand border border-brand-200 text-[10px] font-bold">Stage 03 Active</span>
      </div>
      <div class="grid grid-cols-2 gap-2 text-[11px] pt-1">
        <div class="p-2 bg-white rounded-lg border border-slate-200">
          <span class="text-slate-400 block text-[10px]">PREFERRED PLATFORM</span>
          <span class="font-semibold text-slate-800 text-xs flex items-center gap-1">
            <span class="material-symbols-outlined text-[14px] text-brand">video_camera_front</span>
            <?= htmlspecialchars($platformDisplay) ?>
          </span>
        </div>
        <div class="p-2 bg-white rounded-lg border border-slate-200">
          <span class="text-slate-400 block text-[10px]">TIMEZONE</span>
          <span class="font-semibold text-slate-800 text-xs"><?= htmlspecialchars($getAns('timezone') === 'manila' ? 'Asia/Manila (PHT)' : ($getAns('timezone') ?: 'Asia/Manila (PHT)')) ?></span>
        </div>
      </div>
      <div class="space-y-1.5 pt-1">
        <div class="p-2.5 bg-white rounded-lg border border-brand-200 flex items-center justify-between">
          <div>
            <span class="text-[10px] font-bold text-brand uppercase tracking-wider block">OPTION 1 (PRIMARY PREFERRED DATE)</span>
            <span class="font-semibold text-slate-900 text-xs"><?= htmlspecialchars($slot1 ?: 'Thu, Nov 05, 2026 at 2:00 PM – 3:00 PM') ?></span>
          </div>
          <span class="px-2 py-0.5 rounded bg-brand text-white font-mono text-[10px] font-bold">Preferred</span>
        </div>
        <?php if ($slot2): ?>
          <div class="p-2.5 bg-white rounded-lg border border-slate-200 flex items-center justify-between text-slate-700">
            <div>
              <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block">OPTION 2 (ALTERNATIVE DATE)</span>
              <span class="font-medium text-xs"><?= htmlspecialchars($slot2) ?></span>
            </div>
            <span class="text-slate-400 text-[10px] font-mono">Backup</span>
          </div>
        <?php endif; ?>
        <?php if ($slot3): ?>
          <div class="p-2.5 bg-white rounded-lg border border-slate-200 flex items-center justify-between text-slate-700">
            <div>
              <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider block">OPTION 3 (ALTERNATIVE DATE)</span>
              <span class="font-medium text-xs"><?= htmlspecialchars($slot3) ?></span>
            </div>
            <span class="text-slate-400 text-[10px] font-mono">Backup</span>
          </div>
        <?php endif; ?>
      </div>
      <?php if ($getAns('interview_notes')): ?>
        <div class="mt-2 p-2 bg-white rounded-lg border border-slate-200 text-[11px] text-slate-700">
          <span class="font-bold text-slate-500 block text-[10px]">ADOPTER SCHEDULING NOTES:</span>
          <?= htmlspecialchars($getAns('interview_notes')) ?>
        </div>
      <?php endif; ?>
    </div>

    <!-- Confirmed Virtual Session Details Card with Dynamic Platform Meeting Generator -->
    <div class="bg-gradient-to-br from-amber-50/70 to-orange-50/50 p-4 rounded-xl border border-amber-200/80 space-y-3">
      <div class="flex items-center justify-between">
        <span class="text-[11px] font-bold text-amber-900 uppercase tracking-wider flex items-center gap-1.5">
          <span class="material-symbols-outlined text-[16px] text-amber-600">event_available</span>
          CONFIRMED MEET &amp; GREET SESSION
        </span>
        <div class="flex items-center gap-1.5">
          <span id="review-meeting-overall-badge" class="px-2 py-0.5 rounded <?= !empty($appMeetingLinks['any_unlocked']) ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-amber-50 text-amber-700 border border-amber-200' ?> text-[10px] font-bold flex items-center gap-1">
            <span class="w-1.5 h-1.5 rounded-full <?= !empty($appMeetingLinks['any_unlocked']) ? 'bg-emerald-500 animate-pulse' : 'bg-amber-500' ?>"></span>
            <?= !empty($appMeetingLinks['any_unlocked']) ? ((int)$appMeetingLinks['unlocked_count'] . ' Platform' . ((int)$appMeetingLinks['unlocked_count'] === 1 ? '' : 's') . ' Unlocked') : 'Locked — Add Link' ?>
          </span>
          <span class="px-2 py-0.5 rounded bg-amber-100 text-amber-800 text-[10px] font-bold font-mono">SCHEDULED</span>
        </div>
      </div>

      <!-- Platform Selector & Adopter Preferred Platform Indicator -->
      <div class="p-2.5 bg-white/95 rounded-xl border border-amber-200/80 space-y-2">
        <div class="flex items-center justify-between text-[11px]">
          <span class="text-slate-500 font-medium">Selected Conferencing Platform:</span>
          <span class="text-[10px] font-mono text-brand font-bold bg-brand-50 px-2 py-0.5 rounded border border-brand-200 flex items-center gap-1">
            <span class="material-symbols-outlined text-[12px] text-brand">star</span>
            Adopter Choice: <?= htmlspecialchars($platformDisplay) ?>
          </span>
        </div>
        
        <!-- Platform Toggle Tabs -->
        <div class="grid grid-cols-3 gap-1 p-1 bg-slate-100 rounded-lg text-center font-semibold text-[11px]">
          <button type="button" onclick="setMeetingPlatform('meet')" id="platform-btn-meet" class="platform-tab-btn py-1.5 px-2 rounded-md transition-all flex items-center justify-center gap-1 cursor-pointer <?= ($activeReviewPlatform === 'meet') ? 'bg-white text-emerald-700 shadow-xs' : 'text-slate-600 hover:text-slate-900' ?>">
            <span class="material-symbols-outlined text-[14px]">videocam</span>
            <span>Google Meet</span>
            <span id="rev-dot-meet" class="w-1.5 h-1.5 rounded-full bg-emerald-500 ml-0.5 <?= !empty($meetEntry['unlocked']) ? '' : 'hidden' ?>" title="Unlocked"></span>
            <span id="rev-lock-meet" class="material-symbols-outlined text-[12px] text-slate-400 <?= !empty($meetEntry['unlocked']) ? 'hidden' : '' ?>" title="Locked">lock</span>
          </button>
          <button type="button" onclick="setMeetingPlatform('zoom')" id="platform-btn-zoom" class="platform-tab-btn py-1.5 px-2 rounded-md transition-all flex items-center justify-center gap-1 cursor-pointer <?= ($activeReviewPlatform === 'zoom') ? 'bg-white text-blue-600 shadow-xs' : 'text-slate-600 hover:text-slate-900' ?>">
            <span class="material-symbols-outlined text-[14px]">video_chat</span>
            <span>Zoom Video</span>
            <span id="rev-dot-zoom" class="w-1.5 h-1.5 rounded-full bg-blue-500 ml-0.5 <?= !empty($zoomEntry['unlocked']) ? '' : 'hidden' ?>" title="Unlocked"></span>
            <span id="rev-lock-zoom" class="material-symbols-outlined text-[12px] text-slate-400 <?= !empty($zoomEntry['unlocked']) ? 'hidden' : '' ?>" title="Locked">lock</span>
          </button>
          <button type="button" onclick="setMeetingPlatform('viber')" id="platform-btn-viber" class="platform-tab-btn py-1.5 px-2 rounded-md transition-all flex items-center justify-center gap-1 cursor-pointer <?= ($activeReviewPlatform === 'viber') ? 'bg-white text-purple-700 shadow-xs' : 'text-slate-600 hover:text-slate-900' ?>">
            <span class="material-symbols-outlined text-[14px]">call</span>
            <span>WhatsApp / Viber</span>
            <span id="rev-dot-viber" class="w-1.5 h-1.5 rounded-full bg-purple-500 ml-0.5 <?= !empty($viberEntry['unlocked']) ? '' : 'hidden' ?>" title="Unlocked"></span>
            <span id="rev-lock-viber" class="material-symbols-outlined text-[12px] text-slate-400 <?= !empty($viberEntry['unlocked']) ? 'hidden' : '' ?>" title="Locked">lock</span>
          </button>
        </div>
      </div>

      <!-- Admin-Managed Meeting Credentials Cards (Locked until link is added; synced across all 3 pages) -->
      <!-- 1. Google Meet Box -->
      <?php $meetUnlocked = !empty($meetEntry['unlocked']); ?>
      <div id="meet-card-meet" class="meeting-platform-card <?= ($activeReviewPlatform === 'meet') ? '' : 'hidden' ?> p-3.5 bg-white rounded-xl border border-emerald-200 shadow-2xs space-y-3">
        <div class="flex items-start justify-between gap-2">
          <div>
            <div class="flex items-center gap-1.5">
              <span class="px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 font-bold text-[10px] border border-emerald-200 flex items-center gap-1">
                <span class="material-symbols-outlined text-[13px]">videocam</span> Google Meet Room
              </span>
              <?php if ($adopterPlatform === 'meet'): ?>
                <span class="text-[9px] font-bold uppercase tracking-wider text-amber-700 bg-amber-50 px-1.5 py-0.2 rounded border border-amber-200">★ Adopter Choice</span>
              <?php endif; ?>
            </div>
            <h4 class="text-xs font-bold text-slate-900 mt-1"><?= htmlspecialchars($slot1 ?: 'Nov 05, 2026 • 2:00 PM PHT') ?></h4>
            <span id="rev-status-meet" class="font-mono text-[11px] <?= $meetUnlocked ? 'text-emerald-700 font-semibold' : 'text-amber-600 font-semibold' ?> block mt-0.5"><?= $meetUnlocked ? htmlspecialchars($meetCode) : 'Locked — add Google Meet link below to unlock' ?></span>
          </div>
          <button type="button" id="rev-launch-meet" onclick="launchAdopterMeeting('meet')" <?= $meetUnlocked ? '' : 'disabled' ?> class="px-3.5 py-2 rounded-lg <?= $meetUnlocked ? 'bg-emerald-600 hover:bg-emerald-700 text-white cursor-pointer hover:scale-[1.02]' : 'bg-slate-200 text-slate-500 cursor-not-allowed' ?> text-xs font-bold transition-all flex items-center gap-1.5 shadow-sm shrink-0">
            <span class="material-symbols-outlined text-[16px]" id="rev-launch-icon-meet"><?= $meetUnlocked ? 'videocam' : 'lock' ?></span>
            <span id="rev-launch-text-meet"><?= $meetUnlocked ? 'Join Google Meet' : 'Locked' ?></span>
          </button>
        </div>
        <div class="flex items-center gap-1.5">
          <input type="text" id="rev-input-meet" value="<?= htmlspecialchars((string)($meetEntry['raw_input'] ?? '')) ?>" placeholder="https://meet.google.com/abc-defg-hij" class="flex-1 min-w-0 px-2.5 py-1.5 rounded-lg border border-slate-200 bg-slate-50 focus:bg-white text-[11px] font-mono text-slate-800 focus:outline-none focus:ring-2 focus:ring-emerald-500/25 focus:border-emerald-500" />
          <button type="button" id="rev-save-meet" onclick="saveReviewMeetingLink('meet', false)" class="px-2.5 py-1.5 rounded-lg bg-slate-900 hover:bg-slate-800 text-white text-[11px] font-bold shrink-0 cursor-pointer"><?= $meetUnlocked ? 'Update' : 'Add & Unlock' ?></button>
          <button type="button" id="rev-clear-meet" onclick="saveReviewMeetingLink('meet', true)" class="<?= $meetUnlocked ? '' : 'hidden' ?> px-2 py-1.5 rounded-lg border border-rose-200 bg-rose-50 hover:bg-rose-100 text-rose-700 text-[11px] font-bold shrink-0 cursor-pointer">Lock</button>
        </div>
        <div class="p-2 bg-slate-50 rounded-lg border border-slate-200/80 flex items-center justify-between text-[11px] text-slate-600 gap-2">
          <div class="flex items-center gap-1.5 truncate">
            <span class="material-symbols-outlined text-emerald-600 text-[15px]">link</span>
            <span class="font-mono truncate select-all" id="text-meet-link"><?= $meetUnlocked ? htmlspecialchars($meetDirectUrl) : 'No Google Meet link added yet' ?></span>
          </div>
          <button type="button" id="rev-copy-meet" onclick="copyMeetingDetails('meet')" <?= $meetUnlocked ? '' : 'disabled' ?> class="px-2.5 py-1 rounded bg-white border border-slate-200 <?= $meetUnlocked ? 'hover:bg-slate-100 text-slate-700 cursor-pointer' : 'text-slate-300 cursor-not-allowed' ?> font-semibold text-[10px] shrink-0 transition-colors flex items-center gap-1">
            <span class="material-symbols-outlined text-[12px]">content_copy</span>
            <span>Copy Link</span>
          </button>
        </div>
      </div>

      <!-- 2. Zoom Video Box -->
      <?php $zoomUnlocked = !empty($zoomEntry['unlocked']); ?>
      <div id="meet-card-zoom" class="meeting-platform-card <?= ($activeReviewPlatform === 'zoom') ? '' : 'hidden' ?> p-3.5 bg-white rounded-xl border border-blue-200 shadow-2xs space-y-3">
        <div class="flex items-start justify-between gap-2">
          <div>
            <div class="flex items-center gap-1.5">
              <span class="px-2 py-0.5 rounded bg-blue-50 text-blue-700 font-bold text-[10px] border border-blue-200 flex items-center gap-1">
                <span class="material-symbols-outlined text-[13px]">video_chat</span> Zoom Video Conference
              </span>
              <?php if ($adopterPlatform === 'zoom'): ?>
                <span class="text-[9px] font-bold uppercase tracking-wider text-amber-700 bg-amber-50 px-1.5 py-0.2 rounded border border-amber-200">★ Adopter Choice</span>
              <?php endif; ?>
            </div>
            <h4 class="text-xs font-bold text-slate-900 mt-1"><?= htmlspecialchars($slot1 ?: 'Nov 05, 2026 • 2:00 PM PHT') ?></h4>
            <span id="rev-status-zoom" class="font-mono text-[11px] <?= $zoomUnlocked ? 'text-blue-700 font-semibold' : 'text-amber-600 font-semibold' ?> block mt-0.5"><?= $zoomUnlocked ? htmlspecialchars($zoomFormattedId . ($zoomPwd !== '' ? (' • Passcode: ' . $zoomPwd) : '')) : 'Locked — add Zoom link or Meeting ID below to unlock' ?></span>
          </div>
          <button type="button" id="rev-launch-zoom" onclick="launchAdopterMeeting('zoom')" <?= $zoomUnlocked ? '' : 'disabled' ?> class="px-3.5 py-2 rounded-lg <?= $zoomUnlocked ? 'bg-blue-600 hover:bg-blue-700 text-white cursor-pointer hover:scale-[1.02]' : 'bg-slate-200 text-slate-500 cursor-not-allowed' ?> text-xs font-bold transition-all flex items-center gap-1.5 shadow-sm shrink-0">
            <span class="material-symbols-outlined text-[16px]" id="rev-launch-icon-zoom"><?= $zoomUnlocked ? 'video_chat' : 'lock' ?></span>
            <span id="rev-launch-text-zoom"><?= $zoomUnlocked ? 'Launch Zoom Meeting' : 'Locked' ?></span>
          </button>
        </div>
        <div class="flex items-center gap-1.5">
          <input type="text" id="rev-input-zoom" value="<?= htmlspecialchars((string)($zoomEntry['raw_input'] ?? '')) ?>" placeholder="https://zoom.us/j/1234567890 or Meeting ID" class="flex-1 min-w-0 px-2.5 py-1.5 rounded-lg border border-slate-200 bg-slate-50 focus:bg-white text-[11px] font-mono text-slate-800 focus:outline-none focus:ring-2 focus:ring-blue-500/25 focus:border-blue-500" />
          <button type="button" id="rev-save-zoom" onclick="saveReviewMeetingLink('zoom', false)" class="px-2.5 py-1.5 rounded-lg bg-slate-900 hover:bg-slate-800 text-white text-[11px] font-bold shrink-0 cursor-pointer"><?= $zoomUnlocked ? 'Update' : 'Add & Unlock' ?></button>
          <button type="button" id="rev-clear-zoom" onclick="saveReviewMeetingLink('zoom', true)" class="<?= $zoomUnlocked ? '' : 'hidden' ?> px-2 py-1.5 rounded-lg border border-rose-200 bg-rose-50 hover:bg-rose-100 text-rose-700 text-[11px] font-bold shrink-0 cursor-pointer">Lock</button>
        </div>
        <div class="p-2 bg-slate-50 rounded-lg border border-slate-200/80 flex items-center justify-between text-[11px] text-slate-600 gap-2">
          <div class="flex items-center gap-1.5 truncate">
            <span class="material-symbols-outlined text-blue-600 text-[15px]">badge</span>
            <span class="font-mono truncate select-all" id="text-zoom-link"><?= $zoomUnlocked ? htmlspecialchars($zoomJoinUrl) : 'No Zoom link added yet' ?></span>
          </div>
          <button type="button" id="rev-copy-zoom" onclick="copyMeetingDetails('zoom')" <?= $zoomUnlocked ? '' : 'disabled' ?> class="px-2.5 py-1 rounded bg-white border border-slate-200 <?= $zoomUnlocked ? 'hover:bg-slate-100 text-slate-700 cursor-pointer' : 'text-slate-300 cursor-not-allowed' ?> font-semibold text-[10px] shrink-0 transition-colors flex items-center gap-1">
            <span class="material-symbols-outlined text-[12px]">content_copy</span>
            <span>Copy Invite</span>
          </button>
        </div>
      </div>

      <!-- 3. WhatsApp / Viber Box -->
      <?php $viberUnlocked = !empty($viberEntry['unlocked']); ?>
      <div id="meet-card-viber" class="meeting-platform-card <?= ($activeReviewPlatform === 'viber') ? '' : 'hidden' ?> p-3.5 bg-white rounded-xl border border-purple-200 shadow-2xs space-y-3">
        <div class="flex items-start justify-between gap-2">
          <div>
            <div class="flex items-center gap-1.5">
              <span class="px-2 py-0.5 rounded bg-purple-50 text-purple-700 font-bold text-[10px] border border-purple-200 flex items-center gap-1">
                <span class="material-symbols-outlined text-[13px]">call</span> WhatsApp / Viber Direct Video
              </span>
              <?php if ($adopterPlatform === 'viber'): ?>
                <span class="text-[9px] font-bold uppercase tracking-wider text-amber-700 bg-amber-50 px-1.5 py-0.2 rounded border border-amber-200">★ Adopter Choice</span>
              <?php endif; ?>
            </div>
            <h4 class="text-xs font-bold text-slate-900 mt-1"><?= htmlspecialchars($slot1 ?: 'Nov 05, 2026 • 2:00 PM PHT') ?></h4>
            <span id="rev-status-viber" class="font-mono text-[11px] <?= $viberUnlocked ? 'text-purple-700 font-bold' : 'text-amber-600 font-semibold' ?> block mt-0.5"><?= $viberUnlocked ? htmlspecialchars((string)$viberEntry['display']) : 'Locked — enter mobile number or WhatsApp/Viber link below' ?></span>
          </div>
          <button type="button" id="rev-launch-viber" onclick="launchAdopterMeeting('viber')" <?= $viberUnlocked ? '' : 'disabled' ?> class="px-3.5 py-2 rounded-lg <?= $viberUnlocked ? 'bg-purple-600 hover:bg-purple-700 text-white cursor-pointer hover:scale-[1.02]' : 'bg-slate-200 text-slate-500 cursor-not-allowed' ?> text-xs font-bold transition-all flex items-center gap-1.5 shadow-sm shrink-0">
            <span class="material-symbols-outlined text-[16px]" id="rev-launch-icon-viber"><?= $viberUnlocked ? 'call' : 'lock' ?></span>
            <span id="rev-launch-text-viber"><?= $viberUnlocked ? 'Launch Call' : 'Locked' ?></span>
          </button>
        </div>
        <div class="flex items-center gap-1.5">
          <input type="text" id="rev-input-viber" value="<?= htmlspecialchars((string)($viberEntry['raw_input'] ?? '')) ?>" placeholder="+63 917 555 0199 or https://wa.me/639..." class="flex-1 min-w-0 px-2.5 py-1.5 rounded-lg border border-slate-200 bg-slate-50 focus:bg-white text-[11px] font-mono text-slate-800 focus:outline-none focus:ring-2 focus:ring-purple-500/25 focus:border-purple-500" />
          <button type="button" id="rev-save-viber" onclick="saveReviewMeetingLink('viber', false)" class="px-2.5 py-1.5 rounded-lg bg-slate-900 hover:bg-slate-800 text-white text-[11px] font-bold shrink-0 cursor-pointer"><?= $viberUnlocked ? 'Update' : 'Add & Unlock' ?></button>
          <button type="button" id="rev-clear-viber" onclick="saveReviewMeetingLink('viber', true)" class="<?= $viberUnlocked ? '' : 'hidden' ?> px-2 py-1.5 rounded-lg border border-rose-200 bg-rose-50 hover:bg-rose-100 text-rose-700 text-[11px] font-bold shrink-0 cursor-pointer">Lock</button>
        </div>
        <div class="p-2 bg-slate-50 rounded-lg border border-slate-200/80 flex items-center justify-between text-[11px] text-slate-600 gap-2">
          <div class="flex items-center gap-1.5 truncate">
            <span class="material-symbols-outlined text-purple-600 text-[15px]">phone</span>
            <span class="font-mono truncate select-all" id="text-viber-link"><?= $viberUnlocked ? htmlspecialchars($waUrl) : 'No WhatsApp / Viber link added yet' ?></span>
          </div>
          <button type="button" id="rev-copy-viber" onclick="copyMeetingDetails('viber')" <?= $viberUnlocked ? '' : 'disabled' ?> class="px-2.5 py-1 rounded bg-white border border-slate-200 <?= $viberUnlocked ? 'hover:bg-slate-100 text-slate-700 cursor-pointer' : 'text-slate-300 cursor-not-allowed' ?> font-semibold text-[10px] shrink-0 transition-colors flex items-center gap-1">
            <span class="material-symbols-outlined text-[12px]">content_copy</span>
            <span>Copy Contact</span>
          </button>
        </div>
      </div>

      <!-- Counselor Attribution & Notification Dispatch Footer -->
      <?php
        $interviewLeadMeta = function_exists('db_resolve_verified_staff_meta')
            ? db_resolve_verified_staff_meta($selectedApp['reviewer'] ?? '')
            : ['name' => 'Marco Reyes', 'position' => 'Adoption Coordinator'];
      ?>
      <div class="pt-2 border-t border-amber-200/60 flex items-center justify-between text-[11px] text-slate-600">
        <span class="inline-flex items-center gap-1">Lead Counselor: <strong class="text-slate-800 font-semibold"><?= htmlspecialchars($interviewLeadMeta['name']) ?> (<?= htmlspecialchars($interviewLeadMeta['position']) ?>)</strong> <span class="material-symbols-outlined text-emerald-600 text-[13px]" title="Verified Admin">verified</span></span>
        <span id="review-sync-footer-note" class="<?= !empty($appMeetingLinks['any_unlocked']) ? 'text-emerald-700' : 'text-amber-700' ?> font-medium flex items-center gap-0.5">
          <span class="material-symbols-outlined text-[13px]"><?= !empty($appMeetingLinks['any_unlocked']) ? 'lock_open' : 'lock' ?></span>
          <span><?= !empty($appMeetingLinks['any_unlocked']) ? 'Synced to Meet & Greet & Adopter Dashboard' : 'Add a link above to unlock across all 3 pages' ?></span>
        </span>
      </div>
    </div>

    <!-- Behavioral & Household Assessment Evaluation -->
    <div class="bg-slate-50 p-3.5 rounded-xl border border-slate-200/80 space-y-2">
      <div class="flex items-center justify-between">
        <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">BEHAVIORAL ASSESSMENT CRITERIA</span>
        <span class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[10px] font-bold">100% Passed</span>
      </div>
      <div class="space-y-1.5 text-xs text-slate-700">
        <div class="p-2 bg-white rounded-lg border border-slate-200 flex items-center justify-between">
          <span>Energy &amp; Exercise Routine Match</span>
          <span class="font-mono text-emerald-700 font-bold text-[11px] flex items-center gap-1">
            <span class="material-symbols-outlined text-[13px]">check_circle</span> Suitable Match
          </span>
        </div>
        <div class="p-2 bg-white rounded-lg border border-slate-200 flex items-center justify-between">
          <span>Rescue Decompression (3-3-3 Rule)</span>
          <span class="font-mono text-emerald-700 font-bold text-[11px] flex items-center gap-1">
            <span class="material-symbols-outlined text-[13px]">check_circle</span> Fully Understood
          </span>
        </div>
        <div class="p-2 bg-white rounded-lg border border-slate-200 flex items-center justify-between">
          <span>Handling Unexpected Medical Expenses</span>
          <span class="font-mono text-emerald-700 font-bold text-[11px] flex items-center gap-1">
            <span class="material-symbols-outlined text-[13px]">check_circle</span> Budget Approved
          </span>
        </div>
      </div>
      <div class="p-2.5 bg-white rounded-lg border border-emerald-200 text-emerald-800 text-xs flex items-center gap-2 mt-2">
        <span class="material-symbols-outlined text-emerald-600 text-[18px]">verified</span>
        <span><strong>Counselor Recommendation:</strong> Strong positive recommendation for final adoption agreement release.</span>
      </div>
    </div>
  </div>

  <!-- ============================================================== -->
  <!-- TAB PANEL 4: AGREEMENTS (Record Adoptions - Stage 4)           -->
  <!-- ============================================================== -->
  <?php
    $selectedPetListing = !empty($selectedApp['pet_name']) ? db_get_pet_listing((string)$selectedApp['pet_name']) : null;
    $realAdoptionFee = db_format_peso($selectedPetListing['fee'] ?? 1500);
    $selectedAppSig = function_exists('db_get_adopter_signature') ? db_get_adopter_signature($selectedApp) : null;
    $execTsRaw = !empty($selectedAppSig['signed_at'])
        ? (string)$selectedAppSig['signed_at']
        : (!empty($selectedApp['finalized_at']) ? (string)$selectedApp['finalized_at'] : '');
    $execTs = $execTsRaw !== '' ? strtotime($execTsRaw) : false;
    $executionDateDisplay = ($execTs !== false && $execTs > 0) ? date('M d, Y', $execTs) : 'Pending Execution';

    $payInfoRev = function_exists('db_get_payment_settlement') ? db_get_payment_settlement($selectedApp) : [
        'submitted' => false, 'is_verified' => false, 'is_rejected' => false, 'is_pending' => false,
        'proof_name' => '', 'proof_path' => '', 'reference_number' => '', 'channel' => '', 'verified_by' => '',
    ];
    $payProofName = (string)($payInfoRev['proof_name'] ?? '');
    $payProofPath = (string)($payInfoRev['proof_path'] ?? '');
    $payRefNum = (string)($payInfoRev['reference_number'] ?? '');
    $payChannel = (string)($payInfoRev['channel'] ?: 'GCash');
    $isPaymentSubmittedRev = !empty($payInfoRev['submitted']);
    $isPaymentVerifiedRev = !empty($payInfoRev['is_verified']);
    $isPaymentRejectedRev = !empty($payInfoRev['is_rejected']);
    $isPaymentSettled = $isPaymentVerifiedRev;
  ?>
  <div id="tab-panel-agreements" class="drawer-tab-panel <?= ($activeDrawerTab === 'agreements') ? '' : 'hidden' ?> space-y-4">
    <!-- Adoption Agreement Overview Card -->
    <div class="bg-slate-50 p-3.5 rounded-xl border border-slate-200/80 space-y-2">
      <div class="flex items-center justify-between">
        <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">OFFICIAL ADOPTION AGREEMENT &amp; CONTRACT</span>
        <span class="px-2 py-0.5 rounded <?= !empty($selectedAppSig) ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-50 text-amber-800 border border-amber-200' ?> text-[10px] font-bold font-mono"><?= !empty($selectedAppSig) ? 'SIGNED RECORD' : 'PENDING E-SIGN' ?></span>
      </div>
      <div class="grid grid-cols-2 gap-2 text-[11px] pt-1">
        <div class="p-2 bg-white rounded-lg border border-slate-200">
          <span class="text-slate-400 block text-[10px]">CONTRACT IDENTIFIER</span>
          <span class="font-mono font-bold text-brand text-xs"><?= htmlspecialchars(!empty($selectedAppSig['contract_doc_id']) ? (string)$selectedAppSig['contract_doc_id'] : ('#AGR-2026-' . strtoupper(substr(md5($selectedApp['reference_id'] ?? 'rec'), 0, 6)))) ?></span>
        </div>
        <div class="p-2 bg-white rounded-lg border border-slate-200">
          <span class="text-slate-400 block text-[10px]">EXECUTION DATE</span>
          <span class="font-semibold text-slate-900 text-xs"><?= htmlspecialchars($executionDateDisplay) ?></span>
        </div>
        <div class="p-2 bg-white rounded-lg border border-slate-200">
          <span class="text-slate-400 block text-[10px]">ADOPTER LEGAL NAME</span>
          <span class="font-semibold text-slate-900 text-xs"><?= htmlspecialchars($selectedApp['applicant_name']) ?></span>
        </div>
        <div class="p-2 bg-white rounded-lg border border-slate-200">
          <span class="text-slate-400 block text-[10px]">ADOPTED RESCUE</span>
          <span class="font-semibold text-slate-900 text-xs"><?= htmlspecialchars($selectedApp['pet_name']) ?> (<?= htmlspecialchars($selectedApp['pet_breed'] ?: $selectedApp['pet_type']) ?>)</span>
        </div>
      </div>
    </div>

    <!-- Signed Affirmations & Legal Covenants (From Section #APP-READY) -->
    <div class="bg-slate-50 p-3.5 rounded-xl border border-slate-200/80 space-y-2">
      <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider block">CORE LEGAL COVENANTS &amp; AFFIRMATIONS</span>
      <div class="space-y-2 text-xs text-slate-700">
        <div class="p-2.5 bg-white rounded-lg border border-slate-200 flex items-start gap-2">
          <span class="material-symbols-outlined text-emerald-600 text-[18px] shrink-0 mt-0.5">verified</span>
          <div>
            <span class="font-bold text-slate-900 block text-xs">Zero Commercial Breeding Pledge</span>
            <p class="text-[11px] text-slate-600 mt-0.5 leading-relaxed">
              Applicant has sworn this rescue shall remain exclusively a domestic companion animal. Commercial breeding, resale, or exploitation is strictly forbidden under covenant penalty.
            </p>
          </div>
        </div>
        <div class="p-2.5 bg-white rounded-lg border border-slate-200 flex items-start gap-2">
          <span class="material-symbols-outlined text-emerald-600 text-[18px] shrink-0 mt-0.5">verified</span>
          <div>
            <span class="font-bold text-slate-900 block text-xs">Mandatory Spay &amp; Neuter Compliance</span>
            <p class="text-[11px] text-slate-600 mt-0.5 leading-relaxed">
              Strict agreement to maintain altered status and ensure ongoing veterinary wellness checkups and anti-rabies immunizations.
            </p>
          </div>
        </div>
        <div class="p-2.5 bg-white rounded-lg border border-slate-200 flex items-start gap-2">
          <span class="material-symbols-outlined text-emerald-600 text-[18px] shrink-0 mt-0.5">verified</span>
          <div>
            <span class="font-bold text-slate-900 block text-xs">Shelter First Refusal &amp; Welfare Protection</span>
            <p class="text-[11px] text-slate-600 mt-0.5 leading-relaxed">
              If adopter becomes unable to provide shelter or care, the animal must be returned directly to Adoptly. Pet shall live indoors as part of the family.
            </p>
          </div>
        </div>
      </div>
    </div>

    <!-- Adoption Fee & Registry Certification -->
    <div class="bg-slate-50 p-3.5 rounded-xl border border-slate-200/80 space-y-2">
      <div class="flex items-center justify-between">
        <span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">ADOPTION FEE &amp; MEDICAL PASSPORT</span>
        <?php if ($isPaymentVerifiedRev): ?>
          <span class="px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-bold">✓ VERIFIED &amp; APPROVED</span>
        <?php elseif ($isPaymentRejectedRev): ?>
          <span class="px-2 py-0.5 rounded bg-rose-50 text-rose-700 border border-rose-200 text-[10px] font-bold">RE-UPLOAD REQUESTED</span>
        <?php elseif ($isPaymentSubmittedRev): ?>
          <span class="px-2 py-0.5 rounded bg-amber-100 text-amber-800 border border-amber-300 text-[10px] font-bold">RECEIPT PENDING APPROVAL</span>
        <?php else: ?>
          <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-600 border border-slate-200 text-[10px] font-bold">PAYMENT PENDING</span>
        <?php endif; ?>
      </div>
      <div class="p-3 bg-white rounded-lg border border-slate-200 flex items-center justify-between gap-2 text-xs">
        <div>
          <span class="font-bold text-slate-900 block text-sm"><?= htmlspecialchars($realAdoptionFee) ?> Non-Profit Adoption Fee</span>
          <?php if ($isPaymentVerifiedRev): ?>
            <span class="text-[11px] text-emerald-700 font-medium">Verified by <?= htmlspecialchars((string)($payInfoRev['verified_by'] ?: 'Shelter Admin')) ?> • <?= htmlspecialchars($payChannel) ?> (<?= htmlspecialchars($payProofName) ?>).</span>
          <?php elseif ($isPaymentSubmittedRev): ?>
            <span class="text-[11px] text-amber-700 font-medium">Receipt uploaded via <?= htmlspecialchars($payChannel) ?> (<?= htmlspecialchars($payProofName) ?>) — awaiting admin approval.</span>
          <?php else: ?>
            <span class="text-[11px] text-slate-500">Awaiting adopter fee settlement &amp; payment receipt upload from Stage 03 dashboard.</span>
          <?php endif; ?>
        </div>
        <span class="px-2 py-1 rounded <?= $isPaymentVerifiedRev ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : ($isPaymentSubmittedRev ? 'bg-amber-50 text-amber-800 border border-amber-200' : 'bg-slate-100 text-slate-600') ?> font-mono text-[11px] font-bold shrink-0"><?= $isPaymentSubmittedRev ? ('REF #' . htmlspecialchars($payRefNum)) : 'UNPAID' ?></span>
      </div>
      <?php if ($isPaymentSubmittedRev): ?>
      <div class="flex flex-wrap items-center gap-2 pt-1">
        <a href="../<?= htmlspecialchars(ltrim($payProofPath, '/')) ?>" target="_blank" rel="noopener noreferrer" onclick="return openPaymentReceiptInLightbox(event, <?= htmlspecialchars(json_encode(['url' => '../' . ltrim($payProofPath, '/'), 'name' => $payProofName ?: 'payment_receipt.png', 'size' => (string)($payInfoRev['proof_size'] ?? 'Uploaded'), 'ref' => $payRefNum, 'channel' => $payChannel], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES, 'UTF-8') ?>);" class="px-2.5 py-1.5 rounded-lg bg-white border border-slate-200 hover:border-brand text-slate-700 text-[11px] font-semibold inline-flex items-center gap-1 cursor-pointer">
          <span class="material-symbols-outlined text-[15px]">receipt_long</span>
          <span>View Receipt</span>
        </a>
        <?php if (!$isPaymentVerifiedRev): ?>
        <form method="POST" action="ADOPTION_REVIEW_V1.php?tab=<?= urlencode($activeTab) ?>&amp;app_id=<?= (int)($selectedApp['id'] ?? 0) ?>&amp;drawer_tab=agreements" class="inline-flex">
          <input type="hidden" name="admin_action" value="verify_payment">
          <input type="hidden" name="target_app_id" value="<?= (int)($selectedApp['id'] ?? 0) ?>">
          <input type="hidden" name="payment_decision" value="verify">
          <button type="submit" class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-bold inline-flex items-center gap-1 shadow-xs cursor-pointer">
            <span class="material-symbols-outlined text-[15px]">verified</span>
            <span>Verify &amp; Approve Payment</span>
          </button>
        </form>
        <?php endif; ?>
        <?php if (!$isPaymentRejectedRev): ?>
        <form method="POST" action="ADOPTION_REVIEW_V1.php?tab=<?= urlencode($activeTab) ?>&amp;app_id=<?= (int)($selectedApp['id'] ?? 0) ?>&amp;drawer_tab=agreements" class="inline-flex" onsubmit="const r=prompt('Reason for rejecting this receipt:','Please verify the reference number and upload a clearer screenshot.'); if(r===null) return false; this.querySelector('[name=payment_note]').value=r; return true;">
          <input type="hidden" name="admin_action" value="verify_payment">
          <input type="hidden" name="target_app_id" value="<?= (int)($selectedApp['id'] ?? 0) ?>">
          <input type="hidden" name="payment_decision" value="reject">
          <input type="hidden" name="payment_note" value="">
          <button type="submit" class="px-2.5 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-100 border border-rose-200 text-rose-700 text-[11px] font-semibold inline-flex items-center gap-1 cursor-pointer">
            <span class="material-symbols-outlined text-[15px]">close</span>
            <span>Reject</span>
          </button>
        </form>
        <?php endif; ?>
      </div>
      <?php endif; ?>
      <div class="flex items-center gap-2 pt-1">
        <button type="button" onclick="window.location.href='Adoption_Contracts.php?app_id=<?= (int)($selectedApp['id'] ?? 0) ?>';" class="flex-1 px-3 py-2 rounded-lg bg-white border border-slate-200 text-slate-700 text-xs font-semibold hover:bg-slate-50 hover:border-slate-300 transition-colors flex items-center justify-center gap-1.5 shadow-2xs cursor-pointer">
          <span class="material-symbols-outlined text-[16px] text-slate-500">download</span>
          <span>Download Contract PDF</span>
        </button>
        <button type="button" onclick="window.print()" class="flex-1 px-3 py-2 rounded-lg bg-brand text-white text-xs font-bold hover:bg-brand-600 transition-colors flex items-center justify-center gap-1.5 shadow-xs cursor-pointer">
          <span class="material-symbols-outlined text-[16px]">verified</span>
          <span>Adoption Registry Cert</span>
        </button>
      </div>
    </div>
  </div>

</div>

<!-- Drawer Operational Action Footer -->
<div class="p-4 bg-slate-50 border-t border-slate-200 space-y-2 mt-auto">
<?php
  // Determine progressive stage level for selected application (1 to 4)
  $selectedAppStage = get_application_stage_level($selectedApp);
  $selectedAppStatusLow = strtolower(trim((string)($selectedApp['status'] ?? '')));
  $isSelectedAppWithdrawn = ($selectedAppStatusLow === 'withdrawn');
  $isSelectedAppRejected = ($selectedAppStatusLow === 'rejected') || str_contains(strtolower($selectedApp['status_label'] ?? ''), 'reject');
  $isSelectedAppFinalized = in_array($selectedAppStatusLow, ['approved', 'finalized', 'adopted', 'completed'], true) || (!empty($selectedApp['finalized_at']) && $selectedAppStage >= 4 && !$isSelectedAppRejected && !$isSelectedAppWithdrawn);
  $selectedAppRejection = function_exists('db_get_application_rejection_data')
      ? db_get_application_rejection_data($selectedApp)
      : [];
  $verifiedAdminRoster = function_exists('get_verified_admin_staff_list')
      ? get_verified_admin_staff_list()
      : [];
  $drawerReviewerMeta = function_exists('db_resolve_verified_staff_meta')
      ? db_resolve_verified_staff_meta($selectedApp['reviewer'] ?? '')
      : ['name' => 'Marco Reyes', 'position' => 'Adoption Coordinator', 'initials' => 'MR'];
?>
<?php if ($isSelectedAppRejected): ?>
  <div class="p-3 rounded-xl bg-rose-50/80 border border-rose-200 space-y-1.5 text-xs">
    <div class="flex items-center justify-between gap-2">
      <div class="flex items-center gap-1.5 font-bold text-rose-800">
        <span class="material-symbols-outlined text-[16px]">edit_note</span>
        <span>Personalized Applicant Rejection Note</span>
      </div>
      <?php if (!empty($selectedAppRejection['admin_verified'])): ?>
        <span class="inline-flex items-center gap-0.5 px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-bold">
          <span class="material-symbols-outlined text-[12px]">verified</span>
          Verified Admin
        </span>
      <?php endif; ?>
    </div>
    <div class="text-[11px] text-slate-600">
      <strong class="text-slate-900"><?= htmlspecialchars((string)($selectedAppRejection['admin_name'] ?? 'Marco Reyes')) ?></strong>
      • <span><?= htmlspecialchars((string)($selectedAppRejection['admin_position'] ?? 'Adoption Coordinator')) ?></span>
      <?php if (!empty($selectedAppRejection['reason_category'])): ?>
        • <span class="px-1.5 py-0.2 rounded bg-white border border-rose-200 text-rose-700 font-semibold text-[10px]"><?= htmlspecialchars((string)$selectedAppRejection['reason_category']) ?></span>
      <?php endif; ?>
    </div>
    <?php if (!empty($selectedAppRejection['has_custom_note']) && !empty($selectedAppRejection['note'])): ?>
      <p class="text-[11px] text-slate-700 bg-white/90 border border-rose-100 rounded-lg p-2 leading-relaxed italic">
        “<?= htmlspecialchars((string)$selectedAppRejection['note']) ?>”
      </p>
    <?php else: ?>
      <p class="text-[11px] text-rose-700 bg-white/80 border border-dashed border-rose-300 rounded-lg p-2">
        No custom personalized note saved yet. Click below to write a note signed by a Verified Admin for <?= htmlspecialchars((string)($selectedApp['applicant_name'] ?? 'this applicant')) ?>.
      </p>
    <?php endif; ?>
  </div>
<?php endif; ?>
<div class="flex items-center justify-between gap-2">
<?php if ($isSelectedAppWithdrawn): ?>
  <!-- Application Withdrawn State -->
  <div class="w-full px-4 py-2.5 rounded-lg bg-slate-100 border border-slate-200 text-slate-600 text-xs font-bold shadow-xs flex items-center justify-center gap-2 select-none">
    <span class="material-symbols-outlined text-[18px]">undo</span>
    <span>Application Withdrawn by Adopter</span>
  </div>
<?php elseif ($isSelectedAppRejected): ?>
  <!-- Application Rejected State -->
  <button type="button" disabled class="px-3 py-2.5 rounded-lg bg-rose-50 border border-rose-200 text-rose-600 text-xs font-bold shadow-xs flex items-center justify-center gap-1.5 cursor-not-allowed select-none" title="This application has been rejected and cannot advance further.">
    <span class="material-symbols-outlined text-[16px]">block</span>
    <span>Rejected</span>
  </button>
  <button type="button" onclick="openRejectDecisionModal('save_rejection_note')" class="flex-1 px-3.5 py-2.5 rounded-lg bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold shadow-sm flex items-center justify-center gap-1.5 cursor-pointer transition-colors">
    <span class="material-symbols-outlined text-[16px]">edit_note</span>
    <span><?= !empty($selectedAppRejection['has_custom_note']) ? 'Edit Personalized Rejection Note' : 'Write Personalized Rejection Note' ?></span>
  </button>
<?php elseif ($selectedAppStage >= 4 && $isSelectedAppFinalized): ?>
  <!-- Stage 4 Finalized State -->
  <div class="w-full px-4 py-2.5 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-700 text-xs font-bold shadow-xs flex items-center justify-center gap-2 select-none">
    <span class="material-symbols-outlined text-[18px]">verified</span>
    <span>Adoption Finalized &amp; Recorded</span>
  </div>
<?php else: ?>
  <!-- Standard Action Bar: Left = Reject Button (Opens Verified Admin Personalized Note Modal) -->
  <button type="button" onclick="openRejectDecisionModal('reject')" class="px-3.5 py-2 rounded-lg bg-white border border-slate-200 text-rose-600 text-xs font-semibold hover:bg-rose-50 hover:border-rose-200 transition-colors flex items-center gap-1 shadow-xs cursor-pointer">
    <span class="material-symbols-outlined text-[16px]">close</span>
    <span>Reject</span>
  </button>

  <?php if ($selectedAppStage === 1): ?>
    <!-- Stage 1 (Review Applications) -> Advance to Stage 2 (Verify Documents) -->
    <form method="post" class="flex-1 flex">
      <input type="hidden" name="tab" value="<?= ($activeTab === 'all') ? 'all' : 'verify_documents' ?>">
      <input type="hidden" name="target_app_id" value="<?= (int)($selectedApp['id'] ?? 0) ?>">
      <input type="hidden" name="admin_action" value="advance_verify">
      <button type="submit" class="w-full px-4 py-2 rounded-lg bg-brand text-white text-xs font-bold hover:bg-brand-600 transition-all shadow-sm flex items-center justify-center gap-1.5 cursor-pointer">
        <span>Accept &amp; Advance to Verify Documents</span>
        <span class="material-symbols-outlined text-[16px]">arrow_forward</span>
      </button>
    </form>
  <?php elseif ($selectedAppStage === 2): ?>
    <!-- Stage 2 (Verify Documents) -> Advance to Stage 3 (Schedule Interviews) -->
    <form method="post" class="flex-1 flex">
      <input type="hidden" name="tab" value="<?= ($activeTab === 'all') ? 'all' : 'schedule_interviews' ?>">
      <input type="hidden" name="target_app_id" value="<?= (int)($selectedApp['id'] ?? 0) ?>">
      <input type="hidden" name="admin_action" value="advance_meet">
      <button type="submit" class="w-full px-4 py-2 rounded-lg bg-brand text-white text-xs font-bold hover:bg-brand-600 transition-all shadow-sm flex items-center justify-center gap-1.5 cursor-pointer">
        <span>Advance to Schedule Interview</span>
        <span class="material-symbols-outlined text-[16px]">calendar_add_on</span>
      </button>
    </form>
  <?php elseif ($selectedAppStage === 3): ?>
    <!-- Stage 3 (Schedule Interviews) -> Meet & Greet button + Advance to Stage 4 (Record Adoptions) -->
    <button type="button" onclick="openMeetAndGreetPlatformModal()" class="px-3.5 py-2 rounded-lg bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold transition-all shadow-sm flex items-center justify-center gap-1.5 cursor-pointer hover:scale-[1.01]">
      <span class="material-symbols-outlined text-[16px]">video_call</span>
      <span>Meet &amp; Greet Room</span>
    </button>
    <form method="post" class="flex-1 flex">
      <input type="hidden" name="tab" value="<?= ($activeTab === 'all') ? 'all' : 'record_adoptions' ?>">
      <input type="hidden" name="target_app_id" value="<?= (int)($selectedApp['id'] ?? 0) ?>">
      <input type="hidden" name="admin_action" value="advance_records">
      <button type="submit" class="w-full px-4 py-2 rounded-lg bg-brand text-white text-xs font-bold hover:bg-brand-600 transition-all shadow-sm flex items-center justify-center gap-1.5 cursor-pointer">
        <span>Advance to Record Adoptions</span>
        <span class="material-symbols-outlined text-[16px]">inventory_2</span>
      </button>
    </form>
  <?php else: ?>
    <!-- Stage 4 (Record Adoptions) -> Approve & Finalize -->
    <form method="post" class="flex-1 flex">
      <input type="hidden" name="tab" value="<?= htmlspecialchars($activeTab) ?>">
      <input type="hidden" name="target_app_id" value="<?= (int)($selectedApp['id'] ?? 0) ?>">
      <input type="hidden" name="admin_action" value="approve_advance">
      <button type="submit" class="w-full px-4 py-2 rounded-lg bg-brand text-white text-xs font-bold hover:bg-brand-600 transition-all shadow-sm flex items-center justify-center gap-1.5 cursor-pointer">
        <span>Approve &amp; Finalize Adoption</span>
        <span class="material-symbols-outlined text-[16px]">task_alt</span>
      </button>
    </form>
  <?php endif; ?>
<?php endif; ?>
</div>
<div class="flex items-center justify-between text-[11px] text-slate-400 px-1 pt-1">
<span class="inline-flex items-center gap-1">Assigned to: <strong class="text-slate-800 font-semibold"><?= htmlspecialchars($drawerReviewerMeta['name']) ?></strong> <span class="text-slate-400">(<?= htmlspecialchars($drawerReviewerMeta['position']) ?>)</span> <span class="material-symbols-outlined text-emerald-600 text-[13px]" title="Verified Active Admin">verified</span></span>
<button type="button" onclick="openReassignReviewerModal()" class="cursor-pointer text-brand hover:underline font-medium">Reassign Verified Reviewer</button>
</div>
</div>
<?php else: ?>
<!-- Empty Dossier State -->
<div class="p-12 text-center text-slate-400 my-auto flex flex-col items-center justify-center">
  <span class="material-symbols-outlined text-5xl mb-3 text-slate-300">folder_open</span>
  <h3 class="text-sm font-bold text-slate-700">No Application Selected</h3>
  <p class="text-xs text-slate-400 mt-1 max-w-xs">Please choose an application from the queue table on the left to inspect applicant credentials, housing verification, and pet records.</p>
</div>
<?php endif; ?>
</div>
</div>
<!-- 3. BOTTOM WORKSPACE METRIC & VELOCITY BAR -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 pt-2">
<!-- Card 1 -->
<div class="p-4 rounded-xl bg-white border border-slate-200/80 shadow-xs flex items-center justify-between">
<div class="flex flex-col">
<span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">AVG REVIEW TURNAROUND</span>
<span class="text-xl font-bold text-slate-900 mt-0.5">26.4 hrs</span>
<span class="text-[11px] text-emerald-600 font-medium flex items-center gap-0.5 mt-0.5">
<span class="material-symbols-outlined text-[13px]">trending_down</span> 4.2h faster than last week
              </span>
</div>
<div class="w-10 h-10 rounded-xl bg-brand-50 flex items-center justify-center text-brand">
<span class="material-symbols-outlined text-[22px]">speed</span>
</div>
</div>
<!-- Card 2 -->
<div class="p-4 rounded-xl bg-white border border-slate-200/80 shadow-xs flex items-center justify-between">
<div class="flex flex-col">
<span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">RECORDED ADOPTIONS</span>
<span class="text-xl font-bold text-slate-900 mt-0.5"><?= (int)$recordedAdoptionsCount ?> Pet<?= $recordedAdoptionsCount === 1 ? '' : 's' ?></span>
<span class="text-[11px] text-slate-400 mt-0.5">Approved &amp; finalized (excl. rejected/withdrawn)</span>
</div>
<div class="w-10 h-10 rounded-xl bg-blue-50 flex items-center justify-center text-blue-600">
<span class="material-symbols-outlined text-[22px]">task_alt</span>
</div>
</div>
<!-- Card 3 -->
<div class="p-4 rounded-xl bg-white border border-slate-200/80 shadow-xs flex items-center justify-between">
<div class="flex flex-col">
<span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">PENDING MEET &amp; GREETS</span>
<span class="text-xl font-bold text-slate-900 mt-0.5"><?= (int)$counts['schedule_interviews'] ?> Scheduled</span>
<span class="text-[11px] text-brand font-medium mt-0.5">Stage 03 queue</span>
</div>
<div class="w-10 h-10 rounded-xl bg-rose-50 flex items-center justify-center text-brand">
<span class="material-symbols-outlined text-[22px]">handshake</span>
</div>
</div>
<!-- Card 4 -->
<div class="p-4 rounded-xl bg-white border border-slate-200/80 shadow-xs flex items-center justify-between">
<div class="flex flex-col">
<span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">SYSTEM THROUGHPUT</span>
<span class="text-xl font-bold text-slate-900 mt-0.5">91.8%</span>
<span class="text-[11px] text-slate-400 mt-0.5">Target SLA Compliance (&lt;48h)</span>
</div>
<div class="w-10 h-10 rounded-xl bg-slate-100 flex items-center justify-center text-slate-600">
<span class="material-symbols-outlined text-[22px]">analytics</span>
</div>
</div>
</div>
</main>
</div>
</div>

<!-- ============================================================== -->
<!-- DOCUMENT REVIEW & PREVIEW MODAL                               -->
<!-- ============================================================== -->
<div id="docReviewModal" class="fixed inset-0 z-50 hidden bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-3 sm:p-5 transition-opacity duration-200">
  <div class="bg-white rounded-2xl max-w-2xl w-full max-h-[92vh] flex flex-col shadow-2xl border border-slate-200 overflow-hidden transform transition-all duration-200">
    <!-- Modal Header -->
    <div class="px-5 py-4 border-b border-slate-200 bg-slate-50 flex items-center justify-between">
      <div class="flex items-center gap-3">
        <div class="w-10 h-10 rounded-xl bg-brand-50 text-brand flex items-center justify-center border border-brand-200" id="modalDocIconBox">
          <span class="material-symbols-outlined text-[22px]" id="modalDocIcon">badge</span>
        </div>
        <div>
          <h2 class="text-sm sm:text-base font-bold text-slate-900 leading-tight" id="modalDocTitle">Document Inspection</h2>
          <p class="text-[11px] text-slate-500 mt-0.5" id="modalDocSubtitle">Applicant: <?= htmlspecialchars($selectedApp['applicant_name'] ?? 'Applicant') ?> • Ref: <?= htmlspecialchars($selectedApp['reference_id'] ?? '#APP') ?></p>
        </div>
      </div>
      <div class="flex items-center gap-2">
        <span class="hidden sm:inline-flex px-2 py-0.5 rounded text-[10px] font-mono bg-slate-200 text-slate-700 font-semibold" title="Logged in Administrator">
          Admin: <?= htmlspecialchars($currentAdminName) ?>
        </span>
        <button type="button" onclick="closeDocReviewModal()" class="w-8 h-8 rounded-lg hover:bg-slate-200 text-slate-400 hover:text-slate-700 flex items-center justify-center transition-colors cursor-pointer" title="Close dialog">
          <span class="material-symbols-outlined text-[20px]">close</span>
        </button>
      </div>
    </div>

    <!-- Modal Body (Photo / Document Viewer) -->
    <div class="p-5 overflow-y-auto space-y-4 max-h-[60vh] bg-slate-100/50" id="modalPreviewBody">
      <!-- Dynamic Document Container injected via JavaScript -->
    </div>

    <!-- Review Status & Attribution Bar -->
    <div class="px-5 py-3 bg-white border-t border-slate-200 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-2 text-xs">
      <div class="flex items-center gap-2" id="modalCurrentStatusBadge">
        <span class="text-slate-500 font-medium text-[11px]">Current Status:</span>
        <span class="px-2 py-0.5 rounded bg-amber-50 text-amber-700 border border-amber-200 text-[10px] font-semibold" id="modalStatusText">
          Pending Initial Review
        </span>
      </div>
      <div class="text-[11px] text-slate-500">
        Operator Credential: <strong class="text-slate-800 font-mono font-semibold"><?= htmlspecialchars($currentAdminName) ?></strong>
      </div>
    </div>

    <!-- Modal Footer Actions: Accept vs Reject Choice -->
    <div class="px-5 py-3.5 bg-slate-50 border-t border-slate-200 flex flex-col sm:flex-row items-center justify-between gap-2.5">
      <button type="button" onclick="closeDocReviewModal()" class="w-full sm:w-auto px-4 py-2 rounded-xl bg-white border border-slate-200 text-slate-600 hover:bg-slate-100 text-xs font-semibold transition-colors cursor-pointer order-3 sm:order-1">
        Close / Cancel
      </button>

      <div class="flex items-center gap-2 w-full sm:w-auto order-1 sm:order-2">
        <!-- Reject Button -->
        <button type="button" id="modalRejectBtn" onclick="submitDocDecision('reject')" class="flex-1 sm:flex-none px-4 py-2 rounded-xl bg-white border-2 border-rose-300 text-rose-600 hover:bg-rose-50 hover:border-rose-400 text-xs font-bold transition-all shadow-xs flex items-center justify-center gap-1.5 cursor-pointer group">
          <span class="material-symbols-outlined text-[16px] group-hover:scale-110 transition-transform">close</span>
          <span>Reject Document</span>
        </button>

        <!-- Accept / Verify Button -->
        <button type="button" id="modalAcceptBtn" onclick="submitDocDecision('accept')" class="flex-1 sm:flex-none px-5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition-all shadow-sm shadow-emerald-600/20 flex items-center justify-center gap-1.5 cursor-pointer group">
          <span class="material-symbols-outlined text-[16px] group-hover:scale-110 transition-transform">check_circle</span>
          <span>Accept &amp; Verify</span>
        </button>
      </div>
    </div>
  </div>
</div>

<!-- ============================================================== -->
<!-- FULL DOCUMENT LIGHTBOX VIEWER (WITH BACK BUTTON)              -->
<!-- ============================================================== -->
<div id="fullDocViewerModal" class="fixed inset-0 z-[70] hidden bg-slate-950/95 backdrop-blur-sm flex flex-col">
  <div class="px-4 sm:px-6 py-3 bg-slate-900 border-b border-slate-800 flex flex-wrap items-center justify-between gap-3 shrink-0">
    <div class="flex items-center gap-3 min-w-0">
      <button type="button" id="fullDocBackBtn" onclick="closeFullDocumentViewer()" class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 border border-slate-700 text-white text-xs font-bold transition-colors cursor-pointer shrink-0">
        <span class="material-symbols-outlined text-[18px]">arrow_back</span>
        <span>Back</span>
      </button>
      <div class="min-w-0">
        <h3 id="fullDocTitle" class="text-sm font-bold text-white truncate">Full Document View</h3>
        <p id="fullDocMeta" class="text-[11px] text-slate-400 truncate font-mono"></p>
      </div>
    </div>
    <div class="flex items-center gap-2 shrink-0">
      <div id="fullDocNavGroup" class="hidden items-center gap-1 mr-1">
        <button type="button" onclick="stepFullDoc(-1)" class="px-2.5 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 border border-slate-700 text-slate-200 text-xs font-semibold cursor-pointer flex items-center gap-0.5" title="Previous file">
          <span class="material-symbols-outlined text-[16px]">chevron_left</span>
        </button>
        <span id="fullDocIndexLabel" class="text-[11px] font-mono text-slate-300 px-1.5">1 / 1</span>
        <button type="button" onclick="stepFullDoc(1)" class="px-2.5 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 border border-slate-700 text-slate-200 text-xs font-semibold cursor-pointer flex items-center gap-0.5" title="Next file">
          <span class="material-symbols-outlined text-[16px]">chevron_right</span>
        </button>
      </div>
      <div id="fullDocZoomControls" class="flex items-center gap-1">
        <button type="button" onclick="adjustFullDocZoom(-0.2)" class="px-2.5 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 border border-slate-700 text-slate-200 text-xs font-bold cursor-pointer" title="Zoom out">-</button>
        <button type="button" onclick="resetFullDocZoom()" id="fullDocZoomPct" class="px-2 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 border border-slate-700 text-[11px] font-mono text-slate-300 min-w-[48px] text-center cursor-pointer" title="Reset zoom">100%</button>
        <button type="button" onclick="adjustFullDocZoom(0.2)" class="px-2.5 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 border border-slate-700 text-slate-200 text-xs font-bold cursor-pointer" title="Zoom in">+</button>
      </div>
      <a id="fullDocNewTabLink" href="#" target="_blank" class="hidden sm:inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 border border-slate-700 text-slate-200 text-xs font-semibold transition-colors" title="Open viewer in new tab">
        <span class="material-symbols-outlined text-[15px]">open_in_new</span>
        <span>New Tab</span>
      </a>
      <a id="fullDocDownloadLink" href="#" download class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-brand hover:bg-brand-600 text-white text-xs font-bold transition-colors">
        <span class="material-symbols-outlined text-[15px]">download</span>
        <span class="hidden sm:inline">Download</span>
      </a>
    </div>
  </div>
  <div id="fullDocStage" class="flex-1 overflow-auto p-4 sm:p-6 flex items-center justify-center"></div>
  <div class="px-4 py-2 bg-slate-900/90 border-t border-slate-800 text-center text-[11px] text-slate-400">
    Click <strong class="text-slate-200">Back</strong> or press <kbd class="px-1.5 py-0.5 rounded bg-slate-800 border border-slate-700 font-mono text-[10px] text-slate-200">Backspace</kbd> / <kbd class="px-1.5 py-0.5 rounded bg-slate-800 border border-slate-700 font-mono text-[10px] text-slate-200">Esc</kbd> to return to document verification.
  </div>
</div>

<!-- ============================================================== -->
<!-- SWITCH VERIFIED ADMIN MODAL                                      -->
<!-- ============================================================== -->
<?php
  $loggedInAdmin = function_exists('get_logged_in_admin_profile') ? get_logged_in_admin_profile() : [];
  $modalVerifiedAdmins = isset($verifiedAdminRoster) && is_array($verifiedAdminRoster) && !empty($verifiedAdminRoster)
      ? $verifiedAdminRoster
      : (function_exists('get_verified_admin_staff_list') ? get_verified_admin_staff_list() : []);
  $activeAdminId = (int)($loggedInAdmin['db_id'] ?? ($_SESSION['admin_id'] ?? 0));
  $modalRej = isset($selectedAppRejection) && is_array($selectedAppRejection)
      ? $selectedAppRejection
      : (isset($selectedApp) && function_exists('db_get_application_rejection_data') ? db_get_application_rejection_data($selectedApp) : []);
  $defaultRejAdminId = (int)($modalRej['admin_id'] ?? 0);
  if ($defaultRejAdminId <= 0) {
      $defaultRejAdminId = $activeAdminId;
  }
  $defaultRejPos = trim((string)($modalRej['admin_position'] ?? ''));
  if ($defaultRejPos === '') {
      $defaultRejPos = (string)($loggedInAdmin['role'] ?? get_current_admin_role());
  }
  $defaultRejCategory = trim((string)($modalRej['reason_category'] ?? 'Pet Compatibility')) ?: 'Pet Compatibility';
  $defaultRejHeadline = trim((string)($modalRej['headline'] ?? ''));
  $defaultRejNote = trim((string)($modalRej['note'] ?? ''));
?>
<div id="switchAdminModal" class="fixed inset-0 z-50 hidden bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
  <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl border border-slate-200 space-y-4">
    <div class="flex items-center justify-between border-b border-slate-100 pb-3">
      <div class="flex items-center gap-2">
        <span class="material-symbols-outlined text-emerald-600 text-[22px]">verified_user</span>
        <h3 class="text-sm font-bold text-slate-900">Switch Verified Administrator</h3>
      </div>
      <button type="button" onclick="closeSwitchAdminModal()" class="text-slate-400 hover:text-slate-600 cursor-pointer">✕</button>
    </div>
    <form method="POST" action="ADOPTION_REVIEW_V1.php" class="space-y-4">
      <input type="hidden" name="tab" value="<?= htmlspecialchars($activeTab) ?>">
      <input type="hidden" name="target_app_id" value="<?= (int)($selectedApp['id'] ?? 0) ?>">
      <input type="hidden" name="admin_action" value="switch_admin_user">
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Select Verified Active Administrator</label>
        <select name="verified_staff_id" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-xs text-slate-800 bg-white focus:ring-2 focus:ring-brand focus:border-brand outline-none">
          <?php foreach ($modalVerifiedAdmins as $va): ?>
            <option value="<?= (int)($va['db_id'] ?? 0) ?>" <?= ((int)($va['db_id'] ?? 0) === $activeAdminId) ? 'selected' : '' ?>>
              <?= htmlspecialchars((string)$va['name']) ?> — <?= htmlspecialchars((string)($va['role'] ?? 'Admin')) ?> (<?= htmlspecialchars((string)($va['hub'] ?? 'PH Hub')) ?>)
            </option>
          <?php endforeach; ?>
        </select>
        <p class="text-[11px] text-emerald-700 bg-emerald-50 border border-emerald-200 rounded-lg px-2.5 py-2 mt-2 flex items-start gap-1.5">
          <span class="material-symbols-outlined text-[15px] shrink-0 mt-0.5">verified</span>
          <span>Only active Verified Administrators registered in Staff Access &amp; Role Permissions can act, approve, or author rejection notes.</span>
        </p>
      </div>
      <div class="flex items-center justify-end gap-2 pt-2">
        <button type="button" onclick="closeSwitchAdminModal()" class="px-3.5 py-2 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-600 text-xs font-medium cursor-pointer">Cancel</button>
        <button type="submit" class="px-4 py-2 rounded-lg bg-brand hover:bg-brand-600 text-white text-xs font-bold shadow-sm cursor-pointer">Switch Verified Admin</button>
      </div>
    </form>
  </div>
</div>

<!-- REASSIGN VERIFIED REVIEWER MODAL -->
<div id="reassignReviewerModal" class="fixed inset-0 z-50 hidden bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
  <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl border border-slate-200 space-y-4">
    <div class="flex items-center justify-between border-b border-slate-100 pb-3">
      <div class="flex items-center gap-2">
        <span class="material-symbols-outlined text-brand text-[22px]">assignment_ind</span>
        <h3 class="text-sm font-bold text-slate-900">Assign Verified Application Reviewer</h3>
      </div>
      <button type="button" onclick="closeReassignReviewerModal()" class="text-slate-400 hover:text-slate-600 cursor-pointer">✕</button>
    </div>
    <form method="POST" action="ADOPTION_REVIEW_V1.php" class="space-y-4">
      <input type="hidden" name="tab" value="<?= htmlspecialchars($activeTab) ?>">
      <input type="hidden" name="target_app_id" value="<?= (int)($selectedApp['id'] ?? 0) ?>">
      <input type="hidden" name="admin_action" value="reassign_reviewer">
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Verified Active Reviewer</label>
        <select name="verified_staff_id" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-xs text-slate-800 bg-white focus:ring-2 focus:ring-brand focus:border-brand outline-none">
          <?php foreach ($modalVerifiedAdmins as $va): ?>
            <option value="<?= (int)($va['db_id'] ?? 0) ?>" <?= (strcasecmp((string)$va['name'], (string)($drawerReviewerMeta['name'] ?? '')) === 0) ? 'selected' : '' ?>>
              <?= htmlspecialchars((string)$va['name']) ?> — <?= htmlspecialchars((string)($va['role'] ?? 'Admin')) ?> (Verified)
            </option>
          <?php endforeach; ?>
        </select>
        <p class="text-[11px] text-slate-500 mt-1.5">Unverified or suspended accounts are excluded automatically.</p>
      </div>
      <div class="flex items-center justify-end gap-2 pt-2">
        <button type="button" onclick="closeReassignReviewerModal()" class="px-3.5 py-2 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-600 text-xs font-medium cursor-pointer">Cancel</button>
        <button type="submit" class="px-4 py-2 rounded-lg bg-brand hover:bg-brand-600 text-white text-xs font-bold shadow-sm cursor-pointer">Save Reviewer</button>
      </div>
    </form>
  </div>
</div>

<!-- PERSONALIZED REJECTION DECISION & NOTE MODAL (Verified Admin Only) -->
<div id="rejectDecisionModal" class="fixed inset-0 z-50 hidden bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
  <div class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-2xl border border-slate-200 space-y-4 max-h-[92vh] overflow-y-auto">
    <div class="flex items-start justify-between border-b border-slate-100 pb-3">
      <div class="flex items-center gap-2.5">
        <div class="w-9 h-9 rounded-xl bg-rose-50 text-rose-600 border border-rose-200 flex items-center justify-center">
          <span class="material-symbols-outlined text-[20px]">edit_note</span>
        </div>
        <div>
          <h3 id="rejectModalTitle" class="text-sm font-bold text-slate-900">Reject Application &amp; Write Personalized Note</h3>
          <p class="text-[11px] text-slate-500 mt-0.5">
            Applicant: <strong class="text-slate-800"><?= htmlspecialchars((string)($selectedApp['applicant_name'] ?? 'Applicant')) ?></strong>
            • Pet: <strong class="text-slate-800"><?= htmlspecialchars((string)($selectedApp['pet_name'] ?? 'Pet')) ?></strong>
            • Ref: <span class="font-mono"><?= htmlspecialchars((string)($selectedApp['reference_id'] ?? '')) ?></span>
          </p>
        </div>
      </div>
      <button type="button" onclick="closeRejectDecisionModal()" class="text-slate-400 hover:text-slate-600 cursor-pointer">✕</button>
    </div>

    <form method="POST" action="ADOPTION_REVIEW_V1.php" class="space-y-3.5">
      <input type="hidden" name="tab" value="<?= htmlspecialchars($activeTab) ?>">
      <input type="hidden" name="target_app_id" value="<?= (int)($selectedApp['id'] ?? 0) ?>">
      <input type="hidden" name="admin_action" id="rejectModalActionInput" value="reject">

      <div class="p-3 rounded-xl bg-emerald-50/70 border border-emerald-200 flex items-center justify-between gap-2 text-[11px] text-emerald-800">
        <span class="inline-flex items-center gap-1.5 font-semibold">
          <span class="material-symbols-outlined text-[16px]">verified</span>
          <span>Verified Admin Attribution Required</span>
        </span>
        <span class="text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded bg-white border border-emerald-200">Active Staff Only</span>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">Verified Admin Name *</label>
          <select name="verified_admin_id" id="rejectModalAdminSelect" onchange="onVerifiedRejectAdminChange()" required class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs text-slate-800 bg-white focus:ring-2 focus:ring-brand focus:border-brand outline-none">
            <?php foreach ($modalVerifiedAdmins as $va):
              $vaId = (int)($va['db_id'] ?? 0);
              $vaName = (string)($va['name'] ?? '');
              $vaPos = (string)($va['role'] ?? 'Adoption Coordinator');
              $vaHub = (string)($va['hub'] ?? 'Quezon City Shelter Hub');
            ?>
              <option value="<?= $vaId ?>"
                      data-name="<?= htmlspecialchars($vaName) ?>"
                      data-position="<?= htmlspecialchars($vaPos) ?>"
                      data-hub="<?= htmlspecialchars($vaHub) ?>"
                      <?= ($vaId === $defaultRejAdminId) ? 'selected' : '' ?>>
                <?= htmlspecialchars($vaName) ?> (Verified)
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">Admin Position / Role Title *</label>
          <input type="text" name="admin_position" id="rejectModalAdminPosition" value="<?= htmlspecialchars($defaultRejPos) ?>" placeholder="e.g. Adoption Coordinator" required class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs text-slate-800 focus:ring-2 focus:ring-brand focus:border-brand outline-none">
        </div>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">Primary Reason Category</label>
          <select name="reason_category" id="rejectModalReasonCategory" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs text-slate-800 bg-white focus:ring-2 focus:ring-brand focus:border-brand outline-none">
            <?php foreach (['Pet Compatibility', 'Housing & Landlord Approval', 'Household Readiness', 'Incomplete Verification Documents', 'Meet & Greet Assessment', 'Other Shelter Criteria'] as $cat): ?>
              <option value="<?= htmlspecialchars($cat) ?>" <?= ($defaultRejCategory === $cat) ? 'selected' : '' ?>><?= htmlspecialchars($cat) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="block text-xs font-semibold text-slate-700 mb-1">Short Summary Headline (Optional)</label>
          <input type="text" name="headline" id="rejectModalHeadline" value="<?= htmlspecialchars($defaultRejHeadline) ?>" placeholder="e.g. Specific pet compatibility note" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs text-slate-800 focus:ring-2 focus:ring-brand focus:border-brand outline-none">
        </div>
      </div>

      <div>
        <div class="flex items-center justify-between mb-1">
          <label class="block text-xs font-semibold text-slate-700">Personalized Note to Applicant *</label>
          <button type="button" onclick="fillRejectStarterTemplate()" class="text-[11px] font-semibold text-brand hover:underline cursor-pointer">
            Insert Helpful Starter Template
          </button>
        </div>
        <textarea name="note" id="rejectModalNoteInput" rows="4" required placeholder="Write a personal, constructive explanation tailored to <?= htmlspecialchars((string)($selectedApp['applicant_name'] ?? 'this applicant')) ?> and <?= htmlspecialchars((string)($selectedApp['pet_name'] ?? 'this pet')) ?>..." class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-xs text-slate-800 leading-relaxed focus:ring-2 focus:ring-brand focus:border-brand outline-none"><?= htmlspecialchars($defaultRejNote) ?></textarea>
        <p class="text-[11px] text-slate-400 mt-1">Visible immediately on this adopter's Dashboard and Decision Notice with your verified admin name &amp; position.</p>
      </div>

      <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
        <button type="button" onclick="closeRejectDecisionModal()" class="px-3.5 py-2 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-600 text-xs font-medium cursor-pointer">Cancel</button>
        <button type="submit" id="rejectModalSubmitBtn" class="px-4 py-2 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold shadow-sm cursor-pointer">Confirm Rejection &amp; Publish Note</button>
      </div>
    </form>
  </div>
</div>

<!-- Hidden fallback form for standard form submission if needed -->
<form id="hiddenDocDecisionForm" method="POST" action="ADOPTION_REVIEW_V1.php" class="hidden">
  <input type="hidden" name="tab" value="<?= htmlspecialchars($activeTab) ?>">
  <input type="hidden" name="target_app_id" value="<?= (int)($selectedApp['id'] ?? 0) ?>">
  <input type="hidden" name="admin_action" value="review_document">
  <input type="hidden" name="doc_key" id="hiddenDocDecisionForm_docKey" value="">
  <input type="hidden" name="doc_decision" id="hiddenDocDecisionForm_decision" value="">
</form>

<!-- ============================================================== -->
<!-- MEET & GREET PLATFORM SELECTION MODAL (Matches Pic 2)          -->
<!-- ============================================================== -->
<div id="meetAndGreetPlatformModal" class="fixed inset-0 z-50 hidden bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
  <div class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-2xl border border-slate-200 space-y-4 animate-in fade-in zoom-in duration-150">
    <!-- Header matching Pic 2 -->
    <div class="flex items-center justify-between pb-3 border-b border-slate-100">
      <div class="flex items-center gap-2">
        <span class="material-symbols-outlined text-amber-600 text-[22px]">event_available</span>
        <h3 class="text-sm font-bold text-amber-950 uppercase tracking-wider">Confirmed Meet &amp; Greet Session</h3>
      </div>
      <div class="flex items-center gap-2">
        <span id="modal-meeting-ready-badge" class="px-2 py-0.5 rounded <?= !empty($appMeetingLinks['any_unlocked']) ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-amber-50 text-amber-700 border border-amber-200' ?> text-[10px] font-bold flex items-center gap-1">
          <span class="w-1.5 h-1.5 rounded-full <?= !empty($appMeetingLinks['any_unlocked']) ? 'bg-emerald-500 animate-pulse' : 'bg-amber-500' ?>"></span>
          <?= !empty($appMeetingLinks['any_unlocked']) ? ((int)$appMeetingLinks['unlocked_count'] . ' Unlocked') : 'Locked — Add Link' ?>
        </span>
        <span class="px-2 py-0.5 rounded bg-amber-100 text-amber-800 text-[10px] font-bold font-mono">SCHEDULED</span>
        <button type="button" onclick="closeMeetAndGreetPlatformModal()" class="text-slate-400 hover:text-slate-600 text-sm font-bold ml-1 cursor-pointer">✕</button>
      </div>
    </div>

    <!-- Adopter & Pet summary banner -->
    <div class="p-3 bg-amber-50/60 rounded-xl border border-amber-200/80 flex items-center justify-between text-xs">
      <div>
        <span class="text-slate-500 block text-[11px]">Appointment with Applicant:</span>
        <span class="font-bold text-slate-900 text-xs"><?= htmlspecialchars($selectedApp['applicant_name'] ?? 'Applicant') ?></span>
      </div>
      <div class="text-right">
        <span class="text-slate-500 block text-[11px]">Rescue Pet:</span>
        <span class="font-bold text-brand text-xs"><?= htmlspecialchars($selectedApp['pet_name'] ?? 'Pet') ?> (<?= htmlspecialchars(!empty($selectedApp['pet_breed']) ? $selectedApp['pet_breed'] : (!empty($selectedApp['pet_type']) ? $selectedApp['pet_type'] : 'Companion')) ?>)</span>
      </div>
    </div>

    <!-- Platform Selection Section (Pic 2) -->
    <div class="p-3.5 bg-white rounded-xl border border-slate-200 space-y-2.5">
      <div class="flex items-center justify-between text-[11px]">
        <span class="text-slate-600 font-semibold">Selected Conferencing Platform:</span>
        <span class="text-[10px] font-mono text-brand font-bold bg-brand-50 px-2 py-0.5 rounded border border-brand-200 flex items-center gap-1">
          <span class="material-symbols-outlined text-[12px] text-brand">star</span>
          Adopter Choice: <?= htmlspecialchars($platformDisplay) ?>
        </span>
      </div>

      <!-- 3 Platform Selector Buttons (Pic 2) -->
      <div class="grid grid-cols-3 gap-1.5 p-1 bg-slate-100 rounded-xl text-center font-semibold text-[11px]">
        <button type="button" onclick="selectModalPlatform('meet')" id="modal-plat-meet" class="modal-plat-btn py-2 px-2 rounded-lg transition-all flex items-center justify-center gap-1 cursor-pointer bg-white text-emerald-700 shadow-xs font-bold">
          <span class="material-symbols-outlined text-[16px]">videocam</span>
          <span>Google Meet</span>
          <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 ml-0.5 <?= !empty($appMeetingLinks['meet']['unlocked']) ? '' : 'hidden' ?>" id="modal-dot-meet"></span>
          <span class="material-symbols-outlined text-[12px] text-amber-500 <?= !empty($appMeetingLinks['meet']['unlocked']) ? 'hidden' : '' ?>" id="modal-lock-meet">lock</span>
        </button>
        <button type="button" onclick="selectModalPlatform('zoom')" id="modal-plat-zoom" class="modal-plat-btn py-2 px-2 rounded-lg transition-all flex items-center justify-center gap-1 cursor-pointer text-slate-600 hover:text-slate-900">
          <span class="material-symbols-outlined text-[16px]">video_chat</span>
          <span>Zoom Video</span>
          <span class="w-1.5 h-1.5 rounded-full bg-blue-500 ml-0.5 <?= !empty($appMeetingLinks['zoom']['unlocked']) ? '' : 'hidden' ?>" id="modal-dot-zoom"></span>
          <span class="material-symbols-outlined text-[12px] text-amber-500 <?= !empty($appMeetingLinks['zoom']['unlocked']) ? 'hidden' : '' ?>" id="modal-lock-zoom">lock</span>
        </button>
        <button type="button" onclick="selectModalPlatform('viber')" id="modal-plat-viber" class="modal-plat-btn py-2 px-2 rounded-lg transition-all flex items-center justify-center gap-1 cursor-pointer text-slate-600 hover:text-slate-900">
          <span class="material-symbols-outlined text-[16px]">call</span>
          <span>WhatsApp / Viber</span>
          <span class="w-1.5 h-1.5 rounded-full bg-purple-500 ml-0.5 <?= !empty($appMeetingLinks['viber']['unlocked']) ? '' : 'hidden' ?>" id="modal-dot-viber"></span>
          <span class="material-symbols-outlined text-[12px] text-amber-500 <?= !empty($appMeetingLinks['viber']['unlocked']) ? 'hidden' : '' ?>" id="modal-lock-viber">lock</span>
        </button>
      </div>

      <!-- Platform details note -->
      <div id="modal-platform-details" class="p-2.5 bg-slate-50 rounded-lg border border-slate-200 text-[11px] text-slate-600 flex items-center gap-2">
        <span class="material-symbols-outlined text-amber-600 text-[18px]" id="modal-plat-icon">lock</span>
        <span id="modal-plat-description">Locked — add a link in Adoption Review or Meet &amp; Greet to unlock this platform across all 3 pages.</span>
      </div>
    </div>

    <!-- Modal Action Footer -->
    <div class="flex items-center justify-end gap-2 pt-2">
      <button type="button" onclick="closeMeetAndGreetPlatformModal()" class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-600 text-xs font-medium cursor-pointer">Cancel</button>
      <button type="button" onclick="confirmAndGoToMeetAndGreet()" class="px-5 py-2.5 rounded-xl bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold shadow-sm flex items-center gap-1.5 cursor-pointer hover:scale-[1.01] transition-all">
        <span>Proceed to Meet &amp; Greet Room</span>
        <span class="material-symbols-outlined text-[16px]">arrow_forward</span>
      </button>
    </div>
  </div>
</div>

<script>
// Application and Document Context
const appData = {
  id: <?= (int)($selectedApp['id'] ?? 0) ?>,
  petName: <?= json_encode($selectedApp['pet_name'] ?? 'Bella') ?>,
  status: <?= json_encode($selectedApp['status'] ?? '') ?>,
  statusLabel: <?= json_encode($selectedApp['status_label'] ?? '') ?>,
  isRejected: <?= (!empty($selectedApp) && ((($selectedApp['status'] ?? '') === 'rejected') || str_contains(strtolower($selectedApp['status_label'] ?? ''), 'reject'))) ? 'true' : 'false' ?>,
  referenceId: <?= json_encode($selectedApp['reference_id'] ?? '') ?>,
  applicantName: <?= json_encode($selectedApp['applicant_name'] ?? 'Applicant') ?>,
  location: <?= json_encode(db_normalize_ph_location($selectedApp['location'] ?? '') ?: 'Quezon City, Metro Manila') ?>,
  residenceType: <?= json_encode($residenceTypeDisplay ?? 'Single Family Residence') ?>,
  ownershipStatus: <?= json_encode($ownershipDisplay ?? 'Owned') ?>,
  email: <?= json_encode($selectedApp['email'] ?? 'adopter@adoptly.ph') ?>,
  phone: <?= json_encode($selectedApp['phone'] ?? '+63 917 555 0199') ?>,
  adminName: <?= json_encode($currentAdminName) ?>,
  activeTab: <?= json_encode($activeTab) ?>,
  searchQuery: <?= json_encode((string)$searchQuery) ?>,
  speciesFilter: <?= json_encode((string)$speciesFilter) ?>,
  reviewerFilter: <?= json_encode((string)$reviewerFilter) ?>,
  stageLevel: <?= json_encode($appStageLevel ?? 1) ?>,
  activeDrawerTab: <?= json_encode($activeDrawerTab ?? 'questionnaire') ?>,
};

const reviewedDocsMap = <?= json_encode($reviewedDocs, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
const appUploadedHomePhotos = <?= json_encode($appUploadedHomePhotos, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
const appUploadedIdPhotos = <?= json_encode($appUploadedIdPhotos, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
const appUploadedHomeProof = <?= json_encode($appUploadedHomeProof, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
let activeDocKey = 'gov_id';
let activePhotoIdx = 0;
let activeHomeProofIdx = 0;
let currentAppStage = <?= (int)($appStageLevel ?? 1) ?>;
let activeDrawerTabKey = <?= json_encode($activeDrawerTab ?? 'questionnaire') ?>;

function switchDrawerTab(tabKey) {
  const tabRequirements = {
    'questionnaire': 1,
    'documents': 2,
    'interview': 3,
    'agreements': 4
  };

  const reqStage = tabRequirements[tabKey] || 1;
  if (reqStage > currentAppStage) {
    const stageTitles = {
      1: 'Review Applications',
      2: 'Verify Documents',
      3: 'Schedule Interviews',
      4: 'Record Adoptions'
    };
    handleLockedTabClick(tabKey.charAt(0).toUpperCase() + tabKey.slice(1), reqStage, currentAppStage, stageTitles[reqStage]);
    return;
  }

  // Update button tab highlights
  const allBtns = document.querySelectorAll('.drawer-tab-btn');
  allBtns.forEach(btn => {
    btn.classList.remove('border-b-2', 'border-brand', 'text-brand', 'font-bold', 'bg-brand-50/20');
    if (!btn.classList.contains('cursor-not-allowed')) {
      btn.classList.add('text-slate-500', 'hover:text-slate-800', 'hover:bg-slate-50', 'border-b-2', 'border-transparent');
      const icon = btn.querySelector('.material-symbols-outlined');
      if (icon) {
        icon.classList.remove('text-brand');
        icon.classList.add('text-slate-400');
      }
    }
  });

  const activeBtn = document.getElementById('tab-btn-' + tabKey);
  if (activeBtn) {
    activeBtn.classList.remove('text-slate-500', 'hover:text-slate-800', 'hover:bg-slate-50', 'border-transparent');
    activeBtn.classList.add('border-b-2', 'border-brand', 'text-brand', 'font-bold', 'bg-brand-50/20');
    const icon = activeBtn.querySelector('.material-symbols-outlined');
    if (icon) {
      icon.classList.remove('text-slate-400');
      icon.classList.add('text-brand');
    }
  }

  // Hide all panels
  const allPanels = document.querySelectorAll('.drawer-tab-panel');
  allPanels.forEach(panel => panel.classList.add('hidden'));

  // Show active panel
  const activePanel = document.getElementById('tab-panel-' + tabKey);
  if (activePanel) {
    activePanel.classList.remove('hidden');
  }

  activeDrawerTabKey = tabKey;

  // Hide locked toast if shown
  const toast = document.getElementById('lockedStageToast');
  if (toast) toast.classList.add('hidden');
}

function handleLockedTabClick(tabLabel, reqStage, currentStage, stageTitle) {
  const toast = document.getElementById('lockedStageToast');
  const toastMsg = document.getElementById('lockedStageToastMsg');
  const stageLabels = {
    1: 'Stage 01 • Review Applications (Questionnaire)',
    2: 'Stage 02 • Verify Documents (Documents)',
    3: 'Stage 03 • Schedule Interviews (Interview)',
    4: 'Stage 04 • Record Adoptions (Agreements)'
  };

  const reqName = stageLabels[reqStage] || ('Stage 0' + reqStage);
  const currentName = stageLabels[currentStage] || ('Stage 0' + currentStage);

  if (toast && toastMsg) {
    toastMsg.innerHTML = `<strong>🔒 ${escapeHtml(tabLabel)} is Locked:</strong> You haven't reached this stage yet. Application is currently at <strong>${currentName}</strong>. Complete previous stages first to unlock.`;
    toast.classList.remove('hidden');
    toast.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  }
}

// Meeting Link Configuration (DB-backed lock/unlock synced across all 3 pages)
let activeMeetingPlatform = <?= json_encode($activeReviewPlatform ?? 'meet') ?>;

const meetingInfo = {
  platform: <?= json_encode($activeReviewPlatform ?? 'meet') ?>,
  applicant: <?= json_encode($selectedApp['applicant_name'] ?? 'Applicant') ?>,
  pet: <?= json_encode($selectedApp['pet_name'] ?? 'Pet') ?>,
  links: <?= json_encode($appMeetingLinks, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>
};

function syncReviewMeetingCardsUI() {
  const ml = meetingInfo.links || {};
  const plats = [
    { key: 'meet', colorBtn: 'bg-emerald-600 hover:bg-emerald-700 text-white cursor-pointer hover:scale-[1.02]', unlockedLabel: 'Join Google Meet', unlockedIcon: 'videocam', emptyText: 'No Google Meet link added yet', lockedHint: 'Locked — add Google Meet link below to unlock' },
    { key: 'zoom', colorBtn: 'bg-blue-600 hover:bg-blue-700 text-white cursor-pointer hover:scale-[1.02]', unlockedLabel: 'Launch Zoom Meeting', unlockedIcon: 'video_chat', emptyText: 'No Zoom link added yet', lockedHint: 'Locked — add Zoom link or Meeting ID below to unlock' },
    { key: 'viber', colorBtn: 'bg-purple-600 hover:bg-purple-700 text-white cursor-pointer hover:scale-[1.02]', unlockedLabel: 'Launch Call', unlockedIcon: 'call', emptyText: 'No WhatsApp / Viber link added yet', lockedHint: 'Locked — enter mobile number or WhatsApp/Viber link below' }
  ];
  let unlockedCount = 0;

  plats.forEach(cfg => {
    const entry = ml[cfg.key] || { url: '', display: '', raw_input: '', unlocked: false };
    const unlocked = Boolean(entry.unlocked && entry.url);
    if (unlocked) unlockedCount++;

    const dot = document.getElementById('rev-dot-' + cfg.key);
    const lock = document.getElementById('rev-lock-' + cfg.key);
    if (dot) dot.classList.toggle('hidden', !unlocked);
    if (lock) lock.classList.toggle('hidden', unlocked);

    const statusEl = document.getElementById('rev-status-' + cfg.key);
    if (statusEl) {
      statusEl.textContent = unlocked ? (entry.display || entry.url) : cfg.lockedHint;
      statusEl.className = 'font-mono text-[11px] block mt-0.5 ' + (unlocked ? 'text-emerald-700 font-semibold' : 'text-amber-600 font-semibold');
    }

    const launchBtn = document.getElementById('rev-launch-' + cfg.key);
    const launchIcon = document.getElementById('rev-launch-icon-' + cfg.key);
    const launchText = document.getElementById('rev-launch-text-' + cfg.key);
    if (launchBtn) {
      launchBtn.disabled = !unlocked;
      launchBtn.className = 'px-3.5 py-2 rounded-lg text-xs font-bold transition-all flex items-center gap-1.5 shadow-sm shrink-0 ' + (unlocked ? cfg.colorBtn : 'bg-slate-200 text-slate-500 cursor-not-allowed');
    }
    if (launchIcon) launchIcon.textContent = unlocked ? cfg.unlockedIcon : 'lock';
    if (launchText) launchText.textContent = unlocked ? cfg.unlockedLabel : 'Locked';

    const saveBtn = document.getElementById('rev-save-' + cfg.key);
    const clearBtn = document.getElementById('rev-clear-' + cfg.key);
    const inputEl = document.getElementById('rev-input-' + cfg.key);
    if (saveBtn) saveBtn.textContent = unlocked ? 'Update' : 'Add & Unlock';
    if (clearBtn) clearBtn.classList.toggle('hidden', !unlocked);
    if (inputEl && document.activeElement !== inputEl) inputEl.value = entry.raw_input || entry.url || '';

    const linkTextEl = document.getElementById('text-' + cfg.key + '-link');
    const copyBtn = document.getElementById('rev-copy-' + cfg.key);
    if (linkTextEl) linkTextEl.textContent = unlocked ? entry.url : cfg.emptyText;
    if (copyBtn) {
      copyBtn.disabled = !unlocked;
      copyBtn.className = 'px-2.5 py-1 rounded bg-white border border-slate-200 font-semibold text-[10px] shrink-0 transition-colors flex items-center gap-1 ' + (unlocked ? 'hover:bg-slate-100 text-slate-700 cursor-pointer' : 'text-slate-300 cursor-not-allowed');
    }
  });

  const overallBadge = document.getElementById('review-meeting-overall-badge');
  if (overallBadge) {
    overallBadge.className = 'px-2 py-0.5 rounded text-[10px] font-bold flex items-center gap-1 ' + (unlockedCount > 0 ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-amber-50 text-amber-700 border border-amber-200');
    overallBadge.innerHTML = `<span class="w-1.5 h-1.5 rounded-full ${unlockedCount > 0 ? 'bg-emerald-500 animate-pulse' : 'bg-amber-500'}"></span>${unlockedCount > 0 ? (unlockedCount + ' Platform' + (unlockedCount === 1 ? '' : 's') + ' Unlocked') : 'Locked — Add Link'}`;
  }
  const footerNote = document.getElementById('review-sync-footer-note');
  if (footerNote) {
    footerNote.className = (unlockedCount > 0 ? 'text-emerald-700' : 'text-amber-700') + ' font-medium flex items-center gap-0.5';
    footerNote.innerHTML = `<span class="material-symbols-outlined text-[13px]">${unlockedCount > 0 ? 'lock_open' : 'lock'}</span><span>${unlockedCount > 0 ? 'Synced to Meet & Greet & Adopter Dashboard' : 'Add a link above to unlock across all 3 pages'}</span>`;
  }
}

async function saveReviewMeetingLink(plat, clearLink = false) {
  const inputEl = document.getElementById('rev-input-' + plat);
  const saveBtn = document.getElementById('rev-save-' + plat);
  const urlVal = clearLink ? '' : (inputEl ? inputEl.value.trim() : '');
  const toast = document.getElementById('lockedStageToast');
  const toastMsg = document.getElementById('lockedStageToastMsg');

  if (!clearLink && !urlVal) {
    if (toast && toastMsg) {
      toastMsg.innerHTML = '<strong>🔒 Link Required:</strong> Paste a valid link or mobile number first to unlock this platform.';
      toast.classList.remove('hidden');
    }
    if (inputEl) inputEl.focus();
    return;
  }

  if (saveBtn) saveBtn.disabled = true;
  try {
    const fd = new FormData();
    fd.append('admin_action', 'save_meeting_link');
    fd.append('ajax', '1');
    fd.append('target_app_id', String(appData.id || 0));
    fd.append('platform', plat);
    fd.append('url', urlVal);

    const res = await fetch('ADOPTION_REVIEW_V1.php', {
      method: 'POST',
      headers: { 'X-Requested-With': 'XMLHttpRequest' },
      body: fd
    });
    const data = await res.json();
    if (data.success && data.meeting_links) {
      meetingInfo.links = data.meeting_links;
      syncReviewMeetingCardsUI();
      if (toast && toastMsg) {
        toastMsg.innerHTML = `<strong>${clearLink ? '🔒 Platform Locked:' : '🔓 Platform Unlocked:'}</strong> ${escapeHtml(data.message || 'Meeting link saved.')}`;
        toast.classList.remove('hidden');
        toast.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
      }
    } else if (toast && toastMsg) {
      toastMsg.innerHTML = `<strong>⚠️ Save Failed:</strong> ${escapeHtml(data.message || data.error || 'Could not save link.')}`;
      toast.classList.remove('hidden');
    }
  } catch (err) {
    if (toast && toastMsg) {
      toastMsg.innerHTML = '<strong>⚠️ Network Error:</strong> Unable to save meeting link right now.';
      toast.classList.remove('hidden');
    }
  } finally {
    if (saveBtn) saveBtn.disabled = false;
  }
}

function setMeetingPlatform(platform) {
  activeMeetingPlatform = platform;

  // Toggle button tab styling
  const btns = document.querySelectorAll('.platform-tab-btn');
  btns.forEach(btn => {
    btn.classList.remove('bg-white', 'text-emerald-700', 'text-blue-600', 'text-purple-700', 'shadow-xs');
    btn.classList.add('text-slate-600');
  });

  const activeBtn = document.getElementById('platform-btn-' + platform);
  if (activeBtn) {
    activeBtn.classList.remove('text-slate-600');
    if (platform === 'meet') {
      activeBtn.classList.add('bg-white', 'text-emerald-700', 'shadow-xs');
    } else if (platform === 'zoom') {
      activeBtn.classList.add('bg-white', 'text-blue-600', 'shadow-xs');
    } else if (platform === 'viber') {
      activeBtn.classList.add('bg-white', 'text-purple-700', 'shadow-xs');
    }
  }

  // Toggle card displays
  const cards = document.querySelectorAll('.meeting-platform-card');
  cards.forEach(card => card.classList.add('hidden'));

  const activeCard = document.getElementById('meet-card-' + platform);
  if (activeCard) {
    activeCard.classList.remove('hidden');
  }
}

function launchAdopterMeeting(targetPlatform = null) {
  const plat = (targetPlatform === 'whatsapp') ? 'viber' : (targetPlatform || activeMeetingPlatform || 'meet');
  const entry = (meetingInfo.links && meetingInfo.links[plat]) ? meetingInfo.links[plat] : null;
  const url = entry && entry.unlocked ? entry.url : '';
  const toast = document.getElementById('lockedStageToast');
  const toastMsg = document.getElementById('lockedStageToastMsg');

  if (!url) {
    if (toast && toastMsg) {
      toastMsg.innerHTML = '<strong>🔒 Locked:</strong> Add and save a meeting link for this platform first to unlock launch.';
      toast.classList.remove('hidden');
    }
    return;
  }
  if (toast && toastMsg) {
    toastMsg.innerHTML = `<strong>🚀 Launching Meeting:</strong> Opening ${escapeHtml(entry.display || url)} with ${escapeHtml(meetingInfo.applicant)}...`;
    toast.classList.remove('hidden');
    toast.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  }
  window.open(url, '_blank', 'noopener,noreferrer');
}

function copyMeetingDetails(plat) {
  const key = (plat === 'whatsapp') ? 'viber' : plat;
  const entry = (meetingInfo.links && meetingInfo.links[key]) ? meetingInfo.links[key] : null;
  if (!entry || !entry.unlocked || !entry.url) return;
  const text = `Adoptly Meet & Greet (${key.toUpperCase()})\nApplicant: ${meetingInfo.applicant} (Adopting ${meetingInfo.pet})\nMeeting Link: ${entry.url}`;

  navigator.clipboard.writeText(text).then(() => {
    const toast = document.getElementById('lockedStageToast');
    const toastMsg = document.getElementById('lockedStageToastMsg');
    if (toast && toastMsg) {
      toastMsg.innerHTML = `<strong>✓ Copied to Clipboard:</strong> Meeting link for ${escapeHtml(key.toUpperCase())} ready to share with applicant.`;
      toast.classList.remove('hidden');
      toast.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }
  }).catch(() => {
    const toast = document.getElementById('lockedStageToast');
    const toastMsg = document.getElementById('lockedStageToastMsg');
    if (toast && toastMsg) {
      toastMsg.textContent = text;
      toast.classList.remove('hidden');
    }
  });
}

function openSwitchAdminModal() {
  const modal = document.getElementById('switchAdminModal');
  if (modal) modal.classList.remove('hidden');
}

function closeSwitchAdminModal() {
  const modal = document.getElementById('switchAdminModal');
  if (modal) modal.classList.add('hidden');
}

function openReassignReviewerModal() {
  const modal = document.getElementById('reassignReviewerModal');
  if (modal) modal.classList.remove('hidden');
}

function closeReassignReviewerModal() {
  const modal = document.getElementById('reassignReviewerModal');
  if (modal) modal.classList.add('hidden');
}

function onVerifiedRejectAdminChange() {
  const sel = document.getElementById('rejectModalAdminSelect');
  const posInput = document.getElementById('rejectModalAdminPosition');
  if (!sel || !posInput) return;
  const opt = sel.options[sel.selectedIndex];
  if (opt && opt.dataset.position) {
    posInput.value = opt.dataset.position;
  }
}

function openRejectDecisionModal(actionMode) {
  const modal = document.getElementById('rejectDecisionModal');
  const actionInput = document.getElementById('rejectModalActionInput');
  const titleEl = document.getElementById('rejectModalTitle');
  const btnEl = document.getElementById('rejectModalSubmitBtn');
  if (!modal) return;
  const mode = actionMode === 'save_rejection_note' ? 'save_rejection_note' : 'reject';
  if (actionInput) actionInput.value = mode;
  if (mode === 'save_rejection_note') {
    if (titleEl) titleEl.textContent = 'Write / Update Personalized Rejection Note';
    if (btnEl) {
      btnEl.textContent = 'Save Personalized Rejection Note';
      btnEl.className = 'px-4 py-2 rounded-lg bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold shadow-sm cursor-pointer';
    }
  } else {
    if (titleEl) titleEl.textContent = 'Reject Application & Write Personalized Note';
    if (btnEl) {
      btnEl.textContent = 'Confirm Rejection & Publish Note';
      btnEl.className = 'px-4 py-2 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold shadow-sm cursor-pointer';
    }
  }
  const posInput = document.getElementById('rejectModalAdminPosition');
  if (posInput && !posInput.value.trim()) {
    onVerifiedRejectAdminChange();
  }
  modal.classList.remove('hidden');
}

function closeRejectDecisionModal() {
  const modal = document.getElementById('rejectDecisionModal');
  if (modal) modal.classList.add('hidden');
}

function fillRejectStarterTemplate() {
  const noteEl = document.getElementById('rejectModalNoteInput');
  const catEl = document.getElementById('rejectModalReasonCategory');
  if (!noteEl) return;
  const applicantName = <?= json_encode((string)($selectedApp['applicant_name'] ?? 'Applicant')) ?>;
  const firstName = applicantName.trim().split(/\s+/)[0] || 'there';
  const petName = <?= json_encode((string)($selectedApp['pet_name'] ?? 'this rescue')) ?>;
  const cat = catEl ? catEl.value : 'Pet Compatibility';
  noteEl.value = `Hi ${firstName}, thank you for applying to adopt ${petName} and sharing your household details with us. After careful shelter review under ${cat}, we determined ${petName} needs a slightly different match for long-term comfort. Your profile remains verified and in good standing, and we encourage browsing our available rescues for a wonderful alternative fit.`;
}

let selectedModalPlatform = <?= json_encode($adopterPlatform ?: 'meet') ?>;

function openMeetAndGreetPlatformModal() {
  if (appData.isRejected || appData.status === 'rejected') {
    const toast = document.getElementById('lockedStageToast');
    const toastMsg = document.getElementById('lockedStageToastMsg');
    if (toast && toastMsg) {
      toastMsg.textContent = 'This application has been rejected and cannot be advanced to Meet & Greet.';
      toast.classList.remove('hidden');
      toast.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }
    return;
  }
  const modal = document.getElementById('meetAndGreetPlatformModal');
  if (modal) modal.classList.remove('hidden');
  selectModalPlatform(activeMeetingPlatform || selectedModalPlatform || 'meet');
}

function closeMeetAndGreetPlatformModal() {
  const modal = document.getElementById('meetAndGreetPlatformModal');
  if (modal) modal.classList.add('hidden');
}

function selectModalPlatform(platform) {
  selectedModalPlatform = (platform === 'whatsapp') ? 'viber' : (platform || 'meet');
  const btnMeet = document.getElementById('modal-plat-meet');
  const btnZoom = document.getElementById('modal-plat-zoom');
  const btnViber = document.getElementById('modal-plat-viber');
  const platIcon = document.getElementById('modal-plat-icon');
  const platDesc = document.getElementById('modal-plat-description');
  const readyBadge = document.getElementById('modal-meeting-ready-badge');
  const ml = meetingInfo.links || {};

  [btnMeet, btnZoom, btnViber].forEach(b => {
    if (b) b.className = 'modal-plat-btn py-2 px-2 rounded-lg transition-all flex items-center justify-center gap-1 cursor-pointer text-slate-600 hover:text-slate-900';
  });

  let unlockedCount = 0;
  ['meet', 'zoom', 'viber'].forEach(k => {
    const isUnl = Boolean(ml[k] && ml[k].unlocked && ml[k].url);
    if (isUnl) unlockedCount++;
    const dot = document.getElementById('modal-dot-' + k);
    const lock = document.getElementById('modal-lock-' + k);
    if (dot) dot.classList.toggle('hidden', !isUnl);
    if (lock) lock.classList.toggle('hidden', isUnl);
  });

  if (readyBadge) {
    readyBadge.className = 'px-2 py-0.5 rounded text-[10px] font-bold flex items-center gap-1 ' + (unlockedCount > 0 ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-amber-50 text-amber-700 border border-amber-200');
    readyBadge.innerHTML = `<span class="w-1.5 h-1.5 rounded-full ${unlockedCount > 0 ? 'bg-emerald-500 animate-pulse' : 'bg-amber-500'}"></span>${unlockedCount > 0 ? (unlockedCount + ' Unlocked') : 'Locked — Add Link'}`;
  }

  const entry = ml[selectedModalPlatform] || { unlocked: false, url: '', display: '' };
  const unlocked = Boolean(entry.unlocked && entry.url);

  if (selectedModalPlatform === 'zoom') {
    if (btnZoom) btnZoom.className = 'modal-plat-btn py-2 px-2 rounded-lg transition-all flex items-center justify-center gap-1 cursor-pointer bg-white text-blue-600 shadow-xs font-bold';
    if (platIcon) {
      platIcon.textContent = unlocked ? 'video_chat' : 'lock';
      platIcon.className = 'material-symbols-outlined text-[18px] ' + (unlocked ? 'text-blue-600' : 'text-amber-600');
    }
    if (platDesc) platDesc.textContent = unlocked
      ? `Zoom Video unlocked (${entry.display || entry.url}). Ready to launch in Meet & Greet and Adopter Dashboard.`
      : 'Zoom Video is currently locked. Add and save a Zoom link or Meeting ID in Meet & Greet or Adoption Review to unlock it across all 3 pages.';
  } else if (selectedModalPlatform === 'viber') {
    if (btnViber) btnViber.className = 'modal-plat-btn py-2 px-2 rounded-lg transition-all flex items-center justify-center gap-1 cursor-pointer bg-white text-purple-700 shadow-xs font-bold';
    if (platIcon) {
      platIcon.textContent = unlocked ? 'call' : 'lock';
      platIcon.className = 'material-symbols-outlined text-[18px] ' + (unlocked ? 'text-purple-600' : 'text-amber-600');
    }
    if (platDesc) platDesc.textContent = unlocked
      ? `WhatsApp / Viber unlocked (${entry.display || entry.url}). Ready to launch in Meet & Greet and Adopter Dashboard.`
      : 'WhatsApp / Viber is currently locked. Add and save a mobile number or invite link in Meet & Greet or Adoption Review to unlock it across all 3 pages.';
  } else {
    if (btnMeet) btnMeet.className = 'modal-plat-btn py-2 px-2 rounded-lg transition-all flex items-center justify-center gap-1 cursor-pointer bg-white text-emerald-700 shadow-xs font-bold';
    if (platIcon) {
      platIcon.textContent = unlocked ? 'videocam' : 'lock';
      platIcon.className = 'material-symbols-outlined text-[18px] ' + (unlocked ? 'text-emerald-600' : 'text-amber-600');
    }
    if (platDesc) platDesc.textContent = unlocked
      ? `Google Meet unlocked (${entry.display || entry.url}). Ready to launch in Meet & Greet and Adopter Dashboard.`
      : 'Google Meet is currently locked. Add and save a real Google Meet link in Meet & Greet or Adoption Review to unlock it across all 3 pages.';
  }
}

function confirmAndGoToMeetAndGreet() {
  goToMeetAndGreet(selectedModalPlatform);
}

async function goToMeetAndGreet(platform = null) {
  const plat = platform || selectedModalPlatform || activeMeetingPlatform || 'meet';
  const pet = appData.petName || 'Bella';
  const appId = appData.id || 0;
  const curStatus = String(appData.status || '').toLowerCase();

  // Only advance to interview_scheduled if not already contract_pending, approved, finalized, or closed
  if (appId > 0 && !['contract_pending', 'approved', 'finalized', 'adopted', 'completed', 'rejected', 'withdrawn'].includes(curStatus)) {
    const fd = new FormData();
    fd.append('admin_action', 'advance_meet');
    fd.append('target_app_id', String(appId));
    fd.append('tab', appData.activeTab);
    fd.append('ajax', '1');
    try {
      await fetch('ADOPTION_REVIEW_V1.php', {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: fd
      });
    } catch (e) {}
  }

  // Navigate to Meet_and_Greet_V1.php with chosen platform after state sync completes
  window.location.href = `Meet_and_Greet_V1.php?pet=${encodeURIComponent(pet)}&platform=${encodeURIComponent(plat)}&app_id=${encodeURIComponent(appId)}`;
}

function closeDocReviewModal() {
  document.getElementById('docReviewModal').classList.add('hidden');
}

function openDocReviewModal(docKey) {
  activeDocKey = docKey;
  const modal = document.getElementById('docReviewModal');
  const titleElem = document.getElementById('modalDocTitle');
  const iconElem = document.getElementById('modalDocIcon');
  const container = document.getElementById('modalPreviewBody');
  const statusBadge = document.getElementById('modalCurrentStatusBadge');

  const review = reviewedDocsMap[docKey] || null;
  const status = review ? review.status : 'pending';
  const reviewerAdmin = review ? (review.admin || appData.adminName) : '';
  const reviewTime = review ? (review.formatted_date || review.reviewed_at || 'Just now') : '';

  // Update Status Badge
  if (status === 'verified') {
    statusBadge.innerHTML = `
      <span class="text-slate-500 font-medium text-[11px]">Status:</span>
      <span class="px-2.5 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 text-xs font-bold flex items-center gap-1">
        <span class="material-symbols-outlined text-[13px] text-emerald-600 font-bold">check_circle</span>
        Verified by ${escapeHtml(reviewerAdmin)}
      </span>
      <span class="text-[10px] text-slate-400">(${escapeHtml(reviewTime)})</span>
    `;
  } else if (status === 'rejected') {
    statusBadge.innerHTML = `
      <span class="text-slate-500 font-medium text-[11px]">Status:</span>
      <span class="px-2.5 py-0.5 rounded bg-rose-50 text-rose-700 border border-rose-200 text-xs font-bold flex items-center gap-1">
        <span class="material-symbols-outlined text-[13px] text-rose-600 font-bold">cancel</span>
        Rejected by ${escapeHtml(reviewerAdmin)}
      </span>
      <span class="text-[10px] text-slate-400">(${escapeHtml(reviewTime)})</span>
    `;
  } else {
    statusBadge.innerHTML = `
      <span class="text-slate-500 font-medium text-[11px]">Status:</span>
      <span class="px-2 py-0.5 rounded bg-amber-50 text-amber-700 border border-amber-200 text-xs font-semibold flex items-center gap-1">
        <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
        Pending Initial Review
      </span>
    `;
  }

  // Render specific preview based on document type
  if (docKey === 'gov_id') {
    titleElem.textContent = 'Government Photo ID Verification';
    iconElem.textContent = 'badge';
    container.innerHTML = renderGovIdPreview();
  } else if (docKey === 'home_proof') {
    activeHomeProofIdx = 0;
    const proofCount = (appUploadedHomeProof && appUploadedHomeProof.length) ? appUploadedHomeProof.length : 0;
    titleElem.textContent = proofCount > 1
      ? `Proof of Home Ownership / Deed Verification (${proofCount})`
      : 'Proof of Home Ownership / Deed Verification';
    iconElem.textContent = 'receipt_long';
    container.innerHTML = renderHomeProofPreview();
  } else if (docKey === 'home_photos') {
    const photoCount = (appUploadedHomePhotos && appUploadedHomePhotos.length) ? appUploadedHomePhotos.length : 0;
    titleElem.textContent = photoCount > 0 
      ? `Home Living Space & Yard Photos (${photoCount})` 
      : 'Home Living Space & Yard Photos (No Attachments)';
    iconElem.textContent = 'photo_camera';
    container.innerHTML = renderHomePhotosPreview();
  }

  modal.classList.remove('hidden');
}

let fullDocState = { docKey: 'gov_id', idx: 0, sourceSlot: 'gov_id', scale: 1 };

function getDocsListForSlot(docKey) {
  if (docKey === 'gov_id') return Array.isArray(appUploadedIdPhotos) ? appUploadedIdPhotos : [];
  if (docKey === 'home_proof') return Array.isArray(appUploadedHomeProof) ? appUploadedHomeProof : [];
  if (docKey === 'home_photos') return Array.isArray(appUploadedHomePhotos) ? appUploadedHomePhotos : [];
  return [];
}

function buildFullDocHref(docKey, idx = 0, sourceSlot = '') {
  const appRefOrId = appData.id || appData.referenceId || '';
  const openDoc = sourceSlot || docKey;
  return `ADOPTION_REVIEW_V1.php?full_doc=1&app_id=${encodeURIComponent(appRefOrId)}&doc=${encodeURIComponent(docKey)}&idx=${Number(idx) || 0}&tab=${encodeURIComponent(appData.activeTab || 'review_applications')}&open_doc=${encodeURIComponent(openDoc)}`;
}

function renderFullDocActionLink(docKey, idx = 0, sourceSlot = '', label = 'View Full Document', extraClass = 'text-brand font-semibold hover:underline flex items-center gap-1 text-[11px]') {
  const href = buildFullDocHref(docKey, idx, sourceSlot);
  return `<a href="${escapeHtml(href)}" target="_blank" onclick="return openFullDocumentViewer(event, '${escapeHtml(docKey)}', ${Number(idx) || 0}, '${escapeHtml(sourceSlot || docKey)}')" class="${extraClass}"><span class="material-symbols-outlined text-[14px]">open_in_new</span><span>${escapeHtml(label)}</span></a>`;
}

function renderCurrentFullDocStage() {
  const list = getDocsListForSlot(fullDocState.docKey);
  if (!list.length) return;
  if (fullDocState.idx < 0 || fullDocState.idx >= list.length) {
    fullDocState.idx = 0;
  }
  const item = list[fullDocState.idx];
  const titles = {
    gov_id: 'Government Photo ID',
    home_proof: 'Proof of Home Ownership / Deed',
    home_photos: 'Home Living Space & Yard Photo'
  };

  const titleEl = document.getElementById('fullDocTitle');
  const metaEl = document.getElementById('fullDocMeta');
  const stageEl = document.getElementById('fullDocStage');
  const zoomControls = document.getElementById('fullDocZoomControls');
  const navGroup = document.getElementById('fullDocNavGroup');
  const indexLabel = document.getElementById('fullDocIndexLabel');
  const newTabLink = document.getElementById('fullDocNewTabLink');
  const downloadLink = document.getElementById('fullDocDownloadLink');
  const zoomPct = document.getElementById('fullDocZoomPct');

  if (titleEl) titleEl.textContent = titles[fullDocState.docKey] || 'Full Document View';
  if (metaEl) metaEl.textContent = `${appData.applicantName} • ${appData.referenceId} • ${item.name || 'Document'} (${item.size || 'Uploaded'})`;
  if (newTabLink) newTabLink.href = buildFullDocHref(fullDocState.docKey, fullDocState.idx, fullDocState.sourceSlot);
  if (downloadLink) {
    downloadLink.href = item.url;
    downloadLink.setAttribute('download', item.name || 'document');
  }

  if (navGroup && indexLabel) {
    if (list.length > 1) {
      navGroup.classList.remove('hidden');
      navGroup.classList.add('flex');
      indexLabel.textContent = `${fullDocState.idx + 1} / ${list.length}`;
    } else {
      navGroup.classList.add('hidden');
      navGroup.classList.remove('flex');
    }
  }

  if (zoomPct) zoomPct.textContent = `${Math.round(fullDocState.scale * 100)}%`;

  if (stageEl) {
    if (isPdfAttachment(item)) {
      if (zoomControls) zoomControls.classList.add('hidden');
      stageEl.innerHTML = `<iframe src="${escapeHtml(item.url)}#view=FitH" title="${escapeHtml(item.name || 'PDF Document')}" class="w-full h-full min-h-[78vh] rounded-xl border border-slate-700 bg-white shadow-2xl"></iframe>`;
    } else {
      if (zoomControls) zoomControls.classList.remove('hidden');
      stageEl.innerHTML = `<img id="fullDocStageImg" src="${escapeHtml(item.url)}" alt="${escapeHtml(item.name || 'Full Document')}" style="transform: scale(${fullDocState.scale.toFixed(2)});" class="max-w-full max-h-[80vh] object-contain rounded-xl border border-slate-800 shadow-2xl transition-transform duration-150">`;
    }
  }
}

function openFullDocumentViewer(event, docKey, idx = 0, sourceSlot = '') {
  if (event) {
    if (event.ctrlKey || event.metaKey || event.shiftKey || event.button === 1) {
      return true;
    }
    event.preventDefault();
  }
  const list = getDocsListForSlot(docKey);
  if (!list.length) return false;
  fullDocState = {
    docKey,
    idx: Math.max(0, Math.min(list.length - 1, Number(idx) || 0)),
    sourceSlot: sourceSlot || docKey,
    scale: 1
  };
  renderCurrentFullDocStage();
  const overlay = document.getElementById('fullDocViewerModal');
  if (overlay) overlay.classList.remove('hidden');
  return false;
}

function closeFullDocumentViewer() {
  const overlay = document.getElementById('fullDocViewerModal');
  if (overlay) overlay.classList.add('hidden');
  const stageEl = document.getElementById('fullDocStage');
  if (stageEl) stageEl.innerHTML = '';
}

function openPaymentReceiptInLightbox(event, item) {
  if (event) {
    if (event.ctrlKey || event.metaKey || event.shiftKey || event.button === 1) return true;
    event.preventDefault();
  }
  if (!item || !item.url) return false;
  fullDocState = { docKey: 'payment_receipt', idx: 0, sourceSlot: 'payment_receipt', scale: 1 };
  const titleEl = document.getElementById('fullDocTitle');
  const metaEl = document.getElementById('fullDocMeta');
  const stageEl = document.getElementById('fullDocStage');
  const zoomControls = document.getElementById('fullDocZoomControls');
  const navGroup = document.getElementById('fullDocNavGroup');
  const newTabLink = document.getElementById('fullDocNewTabLink');
  const downloadLink = document.getElementById('fullDocDownloadLink');
  const zoomPct = document.getElementById('fullDocZoomPct');

  if (titleEl) titleEl.textContent = 'Adoption Fee Payment Receipt';
  if (metaEl) metaEl.textContent = `${appData.applicantName} • ${appData.referenceId} • ${item.channel || 'GCash'}${item.ref ? (' • Ref #' + item.ref) : ''} • ${item.name || 'receipt'} (${item.size || 'Uploaded'})`;
  if (navGroup) { navGroup.classList.add('hidden'); navGroup.classList.remove('flex'); }
  if (newTabLink) newTabLink.href = item.url;
  if (downloadLink) {
    downloadLink.href = item.url;
    downloadLink.setAttribute('download', item.name || 'payment_receipt');
  }
  if (zoomPct) zoomPct.textContent = '100%';
  if (stageEl) {
    if (isPdfAttachment(item)) {
      if (zoomControls) zoomControls.classList.add('hidden');
      stageEl.innerHTML = `<iframe src="${escapeHtml(item.url)}#view=FitH" title="${escapeHtml(item.name || 'Receipt PDF')}" class="w-full h-full min-h-[78vh] rounded-xl border border-slate-700 bg-white shadow-2xl"></iframe>`;
    } else {
      if (zoomControls) zoomControls.classList.remove('hidden');
      stageEl.innerHTML = `<img id="fullDocStageImg" src="${escapeHtml(item.url)}" alt="${escapeHtml(item.name || 'Payment Receipt')}" style="transform: scale(1.00);" class="max-w-full max-h-[80vh] object-contain rounded-xl border border-slate-800 shadow-2xl transition-transform duration-150">`;
    }
  }
  const overlay = document.getElementById('fullDocViewerModal');
  if (overlay) overlay.classList.remove('hidden');
  return false;
}

function stepFullDoc(delta) {
  const list = getDocsListForSlot(fullDocState.docKey);
  if (list.length <= 1) return;
  fullDocState.idx = (fullDocState.idx + delta + list.length) % list.length;
  fullDocState.scale = 1;
  renderCurrentFullDocStage();
}

function adjustFullDocZoom(delta) {
  fullDocState.scale = Math.min(3, Math.max(0.4, fullDocState.scale + delta));
  const img = document.getElementById('fullDocStageImg');
  const pct = document.getElementById('fullDocZoomPct');
  if (img) img.style.transform = `scale(${fullDocState.scale.toFixed(2)})`;
  if (pct) pct.textContent = `${Math.round(fullDocState.scale * 100)}%`;
}

function resetFullDocZoom() {
  fullDocState.scale = 1;
  adjustFullDocZoom(0);
}

function isPdfAttachment(docObj) {
  if (!docObj) return false;
  if (docObj.is_pdf) return true;
  const nameOrPath = String(docObj.path || docObj.name || docObj.url || '').toLowerCase();
  return nameOrPath.endsWith('.pdf');
}

function renderDocMediaBox(docObj, altLabel, maxHeightClass = 'max-h-72', docKey = '', idx = 0, sourceSlot = '') {
  if (!docObj || !docObj.url) return '';
  if (isPdfAttachment(docObj)) {
    const openPdfAction = docKey
      ? renderFullDocActionLink(docKey, idx, sourceSlot, 'Open PDF')
      : `<a href="${escapeHtml(docObj.url)}" target="_blank" class="text-brand font-semibold hover:underline flex items-center gap-1 shrink-0"><span class="material-symbols-outlined text-[14px]">open_in_new</span><span>Open PDF</span></a>`;
    return `
      <div class="w-full space-y-2">
        <iframe src="${escapeHtml(docObj.url)}#view=FitH" title="${escapeHtml(altLabel)}" class="w-full h-72 rounded-lg border border-slate-300 bg-white"></iframe>
        <div class="flex items-center justify-between text-[11px] text-slate-600 px-1">
          <span class="font-mono truncate">${escapeHtml(docObj.name || 'document.pdf')}</span>
          ${openPdfAction}
        </div>
      </div>
    `;
  }
  return `
    <img src="${escapeHtml(docObj.url)}" alt="${escapeHtml(altLabel)}" class="w-full ${maxHeightClass} object-contain rounded-lg border border-slate-300 bg-white shadow-xs">
  `;
}

function renderGovIdPreview() {
  const hash = Math.abs(hashCode(appData.applicantName)).toString().padStart(8, '0');
  const uploadedId = (appUploadedIdPhotos && appUploadedIdPhotos.length > 0) ? appUploadedIdPhotos[0] : null;

  return `
    <div class="bg-white rounded-xl border border-slate-300 shadow-sm p-5 space-y-4">
      <div class="flex items-center justify-between border-b border-slate-200 pb-3">
        <div class="flex items-center gap-2">
          <span class="material-symbols-outlined text-blue-700 text-[26px]">badge</span>
          <div>
            <h4 class="text-xs font-bold text-slate-900 uppercase tracking-wider">GOVERNMENT-ISSUED IDENTIFICATION</h4>
            <p class="text-[10px] text-slate-500">${uploadedId ? 'Applicant Uploaded Document: ' + escapeHtml(uploadedId.name) : 'No Identification Image Uploaded Yet'}</p>
          </div>
        </div>
        <span class="px-2 py-0.5 rounded ${uploadedId ? 'bg-emerald-50 border border-emerald-200 text-emerald-700' : 'bg-amber-50 border border-amber-200 text-amber-700'} text-[10px] font-bold">
          ${uploadedId ? '✓ USER UPLOAD' : 'MISSING UPLOAD'}
        </span>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 items-center">
        <!-- Photo portrait / Real Uploaded Image -->
        <div class="flex flex-col items-center justify-center p-3 bg-slate-50 border border-slate-200 rounded-xl relative overflow-hidden group">
          ${uploadedId ? `
            ${renderDocMediaBox(uploadedId, 'Applicant Uploaded ID', 'max-h-48', 'gov_id', 0, 'gov_id')}
            <span class="mt-2 text-[10px] font-mono text-emerald-600 font-bold uppercase tracking-wider flex items-center gap-0.5">
              <span class="material-symbols-outlined text-[12px]">check_circle</span> Uploaded ID
            </span>
          ` : `
            <div class="w-24 h-28 bg-slate-200 rounded-lg border border-slate-300 flex flex-col items-center justify-center text-slate-400">
              <span class="material-symbols-outlined text-[36px]">person</span>
              <span class="text-[9px] mt-1">No ID Image</span>
            </div>
            <span class="mt-2 text-[10px] font-mono text-slate-400 uppercase tracking-wider">NO SCAN UPLOADED</span>
          `}
        </div>

        <!-- ID Details -->
        <div class="sm:col-span-2 space-y-2 text-xs">
          <div class="grid grid-cols-2 gap-2">
            <div>
              <span class="text-[10px] text-slate-400 font-mono block">APPLICATION REF</span>
              <span class="font-mono font-bold text-slate-800 text-sm">${escapeHtml(appData.referenceId)}</span>
            </div>
            <div>
              <span class="text-[10px] text-slate-400 font-mono block">DOCUMENT FILE</span>
              <span class="font-bold text-slate-800 truncate block">${uploadedId ? escapeHtml(uploadedId.name) : 'No ID image uploaded'}</span>
            </div>
          </div>

          <div>
            <span class="text-[10px] text-slate-400 font-mono block">FULL LEGAL NAME</span>
            <span class="font-bold text-slate-900 text-sm">${escapeHtml(appData.applicantName)}</span>
          </div>

          <div>
            <span class="text-[10px] text-slate-400 font-mono block">RESIDENTIAL ADDRESS</span>
            <span class="text-slate-800 font-medium">${escapeHtml(appData.location)}</span>
          </div>

          <div class="grid grid-cols-2 gap-2 pt-1 border-t border-slate-100 text-[11px]">
            <div>
              <span class="text-[10px] text-slate-400 block">SOURCE</span>
              <span class="font-semibold text-slate-800">${uploadedId ? 'Applicant Upload Form' : 'Awaiting Upload'}</span>
            </div>
            <div>
              <span class="text-[10px] text-slate-400 block">FILE DETAILS</span>
              <span class="font-semibold text-slate-800">${uploadedId ? escapeHtml(uploadedId.size || 'Uploaded Attachment') : 'Not submitted'}</span>
            </div>
          </div>
        </div>
      </div>

      <div class="p-2.5 rounded-lg bg-slate-50 border border-slate-200 flex items-center justify-between text-[11px]">
        <div class="flex items-center gap-2">
          <span class="material-symbols-outlined text-slate-400 text-[18px]">verified_user</span>
          <span class="font-mono text-slate-500 text-[10px]">APPLICANT SUBMISSION IDENTITY CHECK • #PH-${hash}</span>
        </div>
        ${uploadedId ? renderFullDocActionLink('gov_id', 0, 'gov_id', 'View Full Document') : `
          <span class="text-slate-400 font-semibold text-[11px]">Awaiting ID Scan</span>
        `}
      </div>
    </div>
  `;
}

function switchHomeProofDoc(idx) {
  activeHomeProofIdx = idx;
  const container = document.getElementById('modalPreviewBody');
  if (container) {
    container.innerHTML = renderHomeProofPreview();
  }
}

function renderHomeProofPreview() {
  const hasHomeProof = Array.isArray(appUploadedHomeProof) && appUploadedHomeProof.length > 0;
  const uploadedId = (Array.isArray(appUploadedIdPhotos) && appUploadedIdPhotos.length > 0) ? appUploadedIdPhotos[0] : null;

  if (hasHomeProof) {
    if (activeHomeProofIdx >= appUploadedHomeProof.length) {
      activeHomeProofIdx = 0;
    }
    const proofDoc = appUploadedHomeProof[activeHomeProofIdx];
    const switcherHtml = appUploadedHomeProof.length > 1 ? `
      <div class="flex items-center gap-1.5 flex-wrap pb-2 border-b border-slate-100">
        ${appUploadedHomeProof.map((item, idx) => `
          <button type="button" onclick="switchHomeProofDoc(${idx})" class="px-2.5 py-1 rounded-lg text-[11px] font-semibold cursor-pointer transition-colors ${activeHomeProofIdx === idx ? 'bg-brand text-white shadow-xs' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'}">
            File ${idx + 1}: ${escapeHtml(item.name)}
          </button>
        `).join('')}
      </div>
    ` : '';

    return `
      <div class="bg-white rounded-xl border border-slate-300 shadow-sm p-5 space-y-4 font-sans">
        <div class="flex items-center justify-between border-b border-slate-200 pb-3">
          <div class="flex items-center gap-2">
            <span class="material-symbols-outlined text-emerald-700 text-[26px]">home_work</span>
            <div>
              <h4 class="text-xs font-bold text-slate-900 uppercase tracking-wider">PROOF OF HOME OWNERSHIP / RESIDENCE UPLOAD</h4>
              <p class="text-[10px] text-slate-500">Applicant Uploaded File: ${escapeHtml(proofDoc.name)}</p>
            </div>
          </div>
          <span class="px-2.5 py-0.5 rounded bg-emerald-50 border border-emerald-200 text-emerald-700 text-[10px] font-bold">✓ USER UPLOAD</span>
        </div>

        ${switcherHtml}

        <div class="p-3 bg-slate-950/5 border border-slate-200 rounded-xl flex flex-col items-center justify-center">
          ${renderDocMediaBox(proofDoc, 'Applicant Proof of Home Ownership / Residence', 'max-h-[360px]', 'home_proof', activeHomeProofIdx, 'home_proof')}
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 bg-slate-50 p-3 rounded-xl border border-slate-200 text-[11px]">
          <div>
            <span class="text-[10px] text-slate-400 font-mono block">APPLICANT / ADDRESS</span>
            <span class="font-semibold text-slate-800 block">${escapeHtml(appData.applicantName)}</span>
            <span class="text-slate-600">${escapeHtml(appData.location)}</span>
          </div>
          <div>
            <span class="text-[10px] text-slate-400 font-mono block">DECLARED RESIDENCE / OWNERSHIP</span>
            <span class="font-semibold text-slate-800 block">${escapeHtml(appData.residenceType)}</span>
            <span class="text-slate-600">${escapeHtml(appData.ownershipStatus)}</span>
          </div>
        </div>

        <div class="p-2.5 rounded-lg bg-slate-50 border border-slate-200 flex items-center justify-between text-[11px]">
          <div class="flex items-center gap-2 min-w-0">
            <span class="material-symbols-outlined text-emerald-600 text-[18px]">attach_file</span>
            <span class="font-mono text-slate-600 truncate">${escapeHtml(proofDoc.name)} • ${escapeHtml(proofDoc.size || 'Uploaded Attachment')} • ${escapeHtml(proofDoc.uploaded_at || 'Uploaded')}</span>
          </div>
          ${renderFullDocActionLink('home_proof', activeHomeProofIdx, 'home_proof', 'View Full Document', 'text-brand font-semibold hover:underline flex items-center gap-1 shrink-0 ml-2')}
        </div>
      </div>
    `;
  }

  return `
    <div class="bg-white rounded-xl border border-slate-300 shadow-sm p-5 space-y-4 font-sans">
      <div class="flex items-center justify-between border-b border-slate-200 pb-3">
        <div class="flex items-center gap-2">
          <span class="material-symbols-outlined text-amber-600 text-[26px]">home_work</span>
          <div>
            <h4 class="text-xs font-bold text-slate-900 uppercase tracking-wider">PROOF OF HOME OWNERSHIP / DEED</h4>
            <p class="text-[10px] text-slate-500">Declared Residence: ${escapeHtml(appData.location)}</p>
          </div>
        </div>
        <span class="px-2.5 py-0.5 rounded bg-amber-50 border border-amber-200 text-amber-700 text-[10px] font-bold">NO DEED FILE UPLOADED</span>
      </div>

      <div class="p-3.5 bg-amber-50 border border-amber-200 rounded-xl text-amber-900 text-xs flex items-start gap-2.5">
        <span class="material-symbols-outlined text-amber-600 text-[20px] shrink-0 mt-0.5">info</span>
        <div>
          <strong class="block font-bold">No Separate Proof of Home Ownership / Deed File Uploaded Yet</strong>
          <p class="text-[11px] text-amber-800 mt-0.5 leading-relaxed">
            The applicant declared <strong>${escapeHtml(appData.residenceType)}</strong> (${escapeHtml(appData.ownershipStatus)}) at <strong>${escapeHtml(appData.location)}</strong>, but has not uploaded a separate deed, lease consent, or utility clearance document yet.
          </p>
        </div>
      </div>

      ${uploadedId ? `
        <div class="border border-slate-200 rounded-xl p-4 bg-slate-50/70 space-y-3">
          <div class="flex items-center justify-between">
            <div>
              <h5 class="text-xs font-bold text-slate-900 flex items-center gap-1.5">
                <span class="material-symbols-outlined text-blue-600 text-[18px]">badge</span>
                <span>Applicant Submitted Identification Picture on File</span>
              </h5>
              <p class="text-[10px] text-slate-500 mt-0.5">Shown from application upload (<code>${escapeHtml(uploadedId.name)}</code>) since no separate deed document was attached.</p>
            </div>
            <span class="px-2 py-0.5 rounded bg-blue-50 border border-blue-200 text-blue-700 text-[10px] font-bold shrink-0">VALID ID UPLOAD</span>
          </div>

          <div class="p-3 bg-white border border-slate-200 rounded-xl flex items-center justify-center">
            ${renderDocMediaBox(uploadedId, 'Applicant Uploaded Valid ID Picture', 'max-h-[320px]', 'gov_id', 0, 'home_proof')}
          </div>

          <div class="flex items-center justify-between text-[11px] pt-1">
            <span class="font-mono text-slate-500 truncate">${escapeHtml(uploadedId.name)} • ${escapeHtml(uploadedId.size || 'Uploaded')} • ${escapeHtml(uploadedId.uploaded_at || 'Application Upload')}</span>
            ${renderFullDocActionLink('gov_id', 0, 'home_proof', 'View Full Document', 'text-brand font-semibold hover:underline flex items-center gap-1 shrink-0 ml-2')}
          </div>
        </div>
      ` : `
        <div class="p-6 text-center bg-slate-50 rounded-xl border border-dashed border-slate-300 space-y-2">
          <span class="material-symbols-outlined text-slate-400 text-[36px]">upload_file</span>
          <p class="text-xs font-semibold text-slate-700">No Proof of Residence or ID Picture Uploaded by Applicant</p>
          <p class="text-[11px] text-slate-500">You may reject this document check to prompt the applicant to upload their ID, lease, or barangay proof of residence from their dashboard.</p>
        </div>
      `}
    </div>
  `;
}

function renderHomePhotosPreview() {
  if (!appUploadedHomePhotos || appUploadedHomePhotos.length === 0) {
    return `
      <div class="bg-white rounded-xl border border-slate-300 shadow-sm p-8 text-center space-y-3">
        <div class="w-16 h-16 rounded-full bg-amber-50 border border-amber-200 text-amber-600 flex items-center justify-center mx-auto">
          <span class="material-symbols-outlined text-[36px]">no_photography</span>
        </div>
        <h4 class="text-sm font-bold text-slate-800">No Uploaded Photos Provided by Applicant</h4>
        <p class="text-xs text-slate-500 max-w-md mx-auto leading-relaxed">
          The applicant has not uploaded living space or yard photos with this application submission. You can reject the document or request the applicant upload their environment photos.
        </p>
        <div class="pt-2">
          <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-amber-50 border border-amber-200 text-amber-800 text-xs font-semibold">
            <span class="material-symbols-outlined text-[16px] text-amber-600">warning</span>
            Missing Attachment: 0 pictures sent by applicant
          </span>
        </div>
      </div>
    `;
  }

  if (activePhotoIdx >= appUploadedHomePhotos.length) {
    activePhotoIdx = 0;
  }
  const currentPhoto = appUploadedHomePhotos[activePhotoIdx];

  const tabsHtml = appUploadedHomePhotos.map((photo, i) => `
    <button type="button" onclick="switchLivingPhoto(${i})" class="px-3.5 py-1.5 rounded-lg text-xs font-bold transition-all cursor-pointer ${activePhotoIdx === i ? 'bg-brand text-white shadow-sm' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'}">
      Photo 0${i + 1}
    </button>
  `).join('');

  const thumbsHtml = appUploadedHomePhotos.map((photo, i) => `
    <div onclick="switchLivingPhoto(${i})" class="cursor-pointer rounded-xl overflow-hidden border-2 transition-all p-1 bg-slate-50 ${activePhotoIdx === i ? 'border-brand ring-2 ring-brand/20 shadow-xs' : 'border-slate-200 hover:border-slate-400 opacity-75 hover:opacity-100'}">
      <img src="${escapeHtml(photo.url)}" alt="${escapeHtml(photo.name)}" class="w-full h-16 object-cover rounded-lg">
      <div class="px-1 py-1 text-center">
        <span class="block text-[10px] font-semibold text-slate-800 truncate" title="${escapeHtml(photo.name)}">Photo 0${i + 1}</span>
      </div>
    </div>
  `).join('');

  return `
    <div class="bg-white rounded-xl border border-slate-300 shadow-sm p-4 space-y-3">
      <!-- Tabs Header with Real Upload Count -->
      <div class="flex items-center justify-between border-b border-slate-200 pb-2.5">
        <div class="flex items-center gap-2 flex-wrap">
          ${tabsHtml}
        </div>
        <span class="text-[11px] font-mono text-emerald-700 bg-emerald-50 border border-emerald-200 px-2.5 py-1 rounded-lg font-bold flex items-center gap-1">
          <span class="material-symbols-outlined text-[13px]">check_circle</span>
          Photo ${activePhotoIdx + 1} of ${appUploadedHomePhotos.length} Uploaded by Applicant
        </span>
      </div>

      <!-- Main Photo Display: Strictly the Actual Uploaded Picture from User -->
      <div class="relative rounded-xl overflow-hidden bg-slate-950 border border-slate-200 flex items-center justify-center min-h-[300px] max-h-[460px]">
        <img id="activeLivingImage" src="${escapeHtml(currentPhoto.url)}" alt="${escapeHtml(currentPhoto.name)}" class="w-full max-h-[460px] object-contain">
        
        <!-- Info Banner overlay at bottom -->
        <div class="absolute bottom-0 inset-x-0 bg-gradient-to-t from-black/90 via-black/50 to-transparent p-3.5 text-white flex items-center justify-between">
          <div class="max-w-[75%]">
            <h4 class="text-xs font-bold flex items-center gap-1.5 truncate" id="activePhotoTitle">
              <span class="material-symbols-outlined text-emerald-400 text-[16px]">file_upload</span>
              ${escapeHtml(currentPhoto.name)}
            </h4>
            <p class="text-[10px] text-white/80 mt-0.5 font-mono truncate">
              File Size: ${escapeHtml(currentPhoto.size || 'Standard')} • ${escapeHtml(currentPhoto.uploaded_at || 'Uploaded by user')}
            </p>
          </div>
          ${renderFullDocActionLink('home_photos', activePhotoIdx, 'home_photos', 'View Full Document', 'px-3 py-1.5 rounded-lg bg-white/20 hover:bg-white/30 backdrop-blur-xs text-white text-[11px] font-semibold flex items-center gap-1 transition-colors shrink-0')}
        </div>
      </div>

      <!-- Thumbnails Selector for all uploaded pictures -->
      <div>
        <div class="flex items-center justify-between mb-1.5">
          <span class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">APPLICANT UPLOADED PICTURES (${appUploadedHomePhotos.length})</span>
          <span class="text-[10px] text-slate-400 font-mono">Click thumbnail to switch photo</span>
        </div>
        <div class="grid grid-cols-${Math.min(4, Math.max(2, appUploadedHomePhotos.length))} gap-2">
          ${thumbsHtml}
        </div>
      </div>
    </div>
  `;
}

function switchLivingPhoto(idx) {
  activePhotoIdx = idx;
  const container = document.getElementById('modalPreviewBody');
  if (container) {
    container.innerHTML = renderHomePhotosPreview();
  }
}

function submitDocDecision(decision) {
  const acceptBtn = document.getElementById('modalAcceptBtn');
  const rejectBtn = document.getElementById('modalRejectBtn');
  if (acceptBtn) acceptBtn.disabled = true;
  if (rejectBtn) rejectBtn.disabled = true;

  const formData = new FormData();
  formData.append('admin_action', 'review_document');
  formData.append('target_app_id', appData.id);
  formData.append('doc_key', activeDocKey);
  formData.append('doc_decision', decision);
  formData.append('tab', appData.activeTab);
  formData.append('ajax', '1');

  fetch('ADOPTION_REVIEW_V1.php', {
    method: 'POST',
    headers: { 'X-Requested-With': 'XMLHttpRequest' },
    body: formData
  })
  .then(res => res.json())
  .then(data => {
    if (data.success) {
      // Reload page preserving drawer_tab=documents, tab, app_id, search, species, and reviewer
      const params = new URLSearchParams();
      params.set('tab', appData.activeTab || 'review_applications');
      params.set('app_id', String(appData.id));
      params.set('drawer_tab', 'documents');
      if (appData.searchQuery) params.set('search', appData.searchQuery);
      if (appData.speciesFilter && appData.speciesFilter !== 'all') params.set('species', appData.speciesFilter);
      if (appData.reviewerFilter) params.set('reviewer', appData.reviewerFilter);
      window.location.href = 'ADOPTION_REVIEW_V1.php?' + params.toString();
    } else {
      alert('Error updating document: ' + (data.error || data.message || 'Failed'));
      if (acceptBtn) acceptBtn.disabled = false;
      if (rejectBtn) rejectBtn.disabled = false;
    }
  })
  .catch(err => {
    // Fallback: standard POST form submission
    const form = document.getElementById('hiddenDocDecisionForm');
    document.getElementById('hiddenDocDecisionForm_docKey').value = activeDocKey;
    document.getElementById('hiddenDocDecisionForm_decision').value = decision;
    form.submit();
  });
}

function hashCode(str) {
  let hash = 0;
  for (let i = 0; i < str.length; i++) {
    hash = ((hash << 5) - hash) + str.charCodeAt(i);
    hash |= 0;
  }
  return hash;
}

function escapeHtml(text) {
  const map = {
    '&': '&amp;',
    '<': '&lt;',
    '>': '&gt;',
    '"': '&quot;',
    "'": '&#039;'
  };
  return String(text || '').replace(/[&<>"']/g, function(m) { return map[m]; });
}

document.addEventListener('keydown', function(e) {
  const fullOverlay = document.getElementById('fullDocViewerModal');
  if (!fullOverlay || fullOverlay.classList.contains('hidden')) {
    return;
  }
  const tag = (e.target && e.target.tagName) ? e.target.tagName.toUpperCase() : '';
  const isEditable = tag === 'INPUT' || tag === 'TEXTAREA' || tag === 'SELECT' || (e.target && e.target.isContentEditable);
  if (e.key === 'Escape' || (e.key === 'Backspace' && !isEditable)) {
    e.preventDefault();
    closeFullDocumentViewer();
  }
});

document.addEventListener('DOMContentLoaded', function() {
  const params = new URLSearchParams(window.location.search);
  const openDoc = params.get('open_doc');
  if (openDoc && ['gov_id', 'home_proof', 'home_photos'].includes(openDoc)) {
    openDocReviewModal(openDoc);
  }

  // ---- Working Queue Pagination ----
  const appRows = Array.from(document.querySelectorAll('tr.review-app-row'));
  const rowsSel = document.getElementById('reviewRowsPerPage');
  const pageInfoEl = document.getElementById('reviewPageInfo');
  const prevBtn = document.getElementById('reviewPrevPageBtn');
  const nextBtn = document.getElementById('reviewNextPageBtn');
  const showingEl = document.getElementById('reviewShowingCount');
  let curPage = 1;
  let perPage = rowsSel ? (parseInt(rowsSel.value, 10) || 10) : 10;

  const selectedIdx = appRows.findIndex(r => r.getAttribute('data-selected-row') === '1');
  if (selectedIdx >= 0) {
    curPage = Math.floor(selectedIdx / perPage) + 1;
  }

  function renderReviewPagination() {
    const total = appRows.length;
    const totalPages = Math.max(1, Math.ceil(total / perPage));
    curPage = Math.min(Math.max(1, curPage), totalPages);
    const start = (curPage - 1) * perPage;
    const end = Math.min(start + perPage, total);

    appRows.forEach((row, idx) => {
      row.style.display = (idx >= start && idx < end) ? '' : 'none';
    });

    if (pageInfoEl) {
      pageInfoEl.textContent = 'Page ' + curPage + ' of ' + totalPages;
    }
    if (showingEl && total > 0) {
      const tabTitle = <?= json_encode(ucwords(str_replace('_', ' ', $activeTab))) ?>;
      showingEl.innerHTML = 'Showing <strong class="text-slate-800">' + (start + 1) + '–' + end + '</strong> of <strong class="text-slate-800">' + total + '</strong> applications under <strong class="text-slate-900">' + escapeHtml(tabTitle) + '</strong>';
    }
    const activeCls = 'p-1.5 rounded bg-white border border-slate-200 text-slate-600 hover:bg-slate-50 transition-colors shadow-xs cursor-pointer';
    const disabledCls = 'p-1.5 rounded bg-slate-100 text-slate-400 cursor-not-allowed transition-colors';
    if (prevBtn) {
      prevBtn.disabled = curPage <= 1;
      prevBtn.className = prevBtn.disabled ? disabledCls : activeCls;
    }
    if (nextBtn) {
      nextBtn.disabled = curPage >= totalPages;
      nextBtn.className = nextBtn.disabled ? disabledCls : activeCls;
    }
  }

  if (rowsSel) {
    rowsSel.addEventListener('change', function() {
      perPage = parseInt(rowsSel.value, 10) || 10;
      curPage = 1;
      renderReviewPagination();
    });
  }
  if (prevBtn) {
    prevBtn.addEventListener('click', function() {
      if (curPage > 1) { curPage--; renderReviewPagination(); }
    });
  }
  if (nextBtn) {
    nextBtn.addEventListener('click', function() {
      curPage++;
      renderReviewPagination();
    });
  }
  renderReviewPagination();

  // ---- Working Dossier Drawer Expand / Close ----
  const tableCol = document.getElementById('reviewTableCol');
  const drawerCol = document.getElementById('reviewDrawerCol');
  const expandBtn = document.getElementById('drawerExpandBtn');
  const expandIcon = document.getElementById('drawerExpandIcon');
  const closeBtn = document.getElementById('drawerCloseBtn');
  const reopenBtn = document.getElementById('reopenDrawerBtn');
  let isExpanded = false;

  if (expandBtn && tableCol && drawerCol) {
    expandBtn.addEventListener('click', function() {
      isExpanded = !isExpanded;
      tableCol.classList.toggle('hidden', isExpanded);
      drawerCol.classList.toggle('xl:col-span-5', !isExpanded);
      drawerCol.classList.toggle('xl:col-span-12', isExpanded);
      expandBtn.setAttribute('aria-pressed', isExpanded ? 'true' : 'false');
      expandBtn.title = isExpanded ? 'Restore split view' : 'Expand dossier view';
      expandBtn.setAttribute('aria-label', expandBtn.title);
      if (expandIcon) expandIcon.textContent = isExpanded ? 'close_fullscreen' : 'open_in_full';
    });
  }
  if (closeBtn && tableCol && drawerCol) {
    closeBtn.addEventListener('click', function() {
      isExpanded = false;
      drawerCol.classList.add('hidden');
      drawerCol.classList.remove('xl:col-span-12');
      drawerCol.classList.add('xl:col-span-5');
      tableCol.classList.remove('hidden', 'xl:col-span-7');
      tableCol.classList.add('xl:col-span-12');
      if (expandIcon) expandIcon.textContent = 'open_in_full';
      if (expandBtn) expandBtn.setAttribute('aria-pressed', 'false');
      if (reopenBtn) reopenBtn.classList.remove('hidden');
    });
  }
  if (reopenBtn && tableCol && drawerCol) {
    reopenBtn.addEventListener('click', function() {
      drawerCol.classList.remove('hidden');
      tableCol.classList.remove('xl:col-span-12');
      tableCol.classList.add('xl:col-span-7');
      reopenBtn.classList.add('hidden');
    });
  }
});
</script>
</body></html>
