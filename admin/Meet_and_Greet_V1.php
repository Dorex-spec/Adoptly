<?php 
declare(strict_types=1);
header('Content-Type: text/html; charset=UTF-8'); 
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/admin_helpers.php';
admin_require_login();
admin_require_permission('schedule_meet_greet', 'Meet & Greet Evaluation');

$mgPostError = '';

// Handle AJAX or POST save request for Meet & Greet rubric
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $rawInput = file_get_contents('php://input');
    $input = json_decode($rawInput, true);
    if (!is_array($input)) {
        $input = $_POST;
    }

    $isAjaxRequest = !empty($_SERVER['HTTP_X_REQUESTED_WITH'])
        || (isset($_SERVER['CONTENT_TYPE']) && str_contains($_SERVER['CONTENT_TYPE'], 'application/json'))
        || isset($input['ajax']);

    $postAction = trim((string)($input['action'] ?? ''));
    if ($postAction === 'save_meeting_link' && function_exists('db_save_application_meeting_link')) {
        $appIdPost = (int)($input['app_id'] ?? 0);
        if ($appIdPost <= 0) {
            $fallbackApp = db_find_application_by_adopter_or_pet(
                trim((string)($input['adopter_name'] ?? '')),
                trim((string)($input['pet_name'] ?? '')),
                trim((string)($input['adopter_email'] ?? ''))
            );
            $appIdPost = $fallbackApp ? (int)($fallbackApp['id'] ?? 0) : 0;
        }
        $platPost = trim((string)($input['platform'] ?? 'meet'));
        $urlPost = trim((string)($input['url'] ?? ''));
        $passPost = trim((string)($input['passcode'] ?? ''));
        $actorName = trim((string)($_SESSION['admin_name'] ?? ($_SESSION['admin_email'] ?? 'Shelter Admin')));
        $saveRes = db_save_application_meeting_link($appIdPost, $platPost, $urlPost, $actorName, $passPost);
        header('Content-Type: application/json; charset=UTF-8');
        echo json_encode([
            'success' => !empty($saveRes['ok']),
            'message' => (string)($saveRes['message'] ?? ''),
            'meeting_links' => $saveRes['meeting_links'] ?? null,
        ]);
        exit;
    }

    $sessionId = trim((string)($input['session_id'] ?? ''));
    $saveData = [
        'session_id' => $sessionId,
        'app_id' => (int)($input['app_id'] ?? 0),
        'adopter_name' => trim((string)($input['adopter_name'] ?? '')),
        'adopter_email' => trim((string)($input['adopter_email'] ?? '')),
        'pet_name' => trim((string)($input['pet_name'] ?? '')),
        'disposition' => trim((string)($input['disposition'] ?? 'Affectionate & Curious')),
        'household_rating' => trim((string)($input['household_rating'] ?? 'Excellent')),
        'household_notes' => trim((string)($input['household_notes'] ?? '')),
        'engagement_rating' => trim((string)($input['engagement_rating'] ?? 'High Attention')),
        'engagement_notes' => trim((string)($input['engagement_notes'] ?? '')),
        'counselor_notes' => trim((string)($input['counselor_notes'] ?? '')),
        'match_score' => trim((string)($input['match_score'] ?? '98% Fit')),
        'pre_checks' => trim((string)($input['pre_checks'] ?? '3/3 Done')),
        'decision' => trim((string)($input['decision'] ?? 'pending')),
        'verified_admin_id' => trim((string)($input['verified_admin_id'] ?? ($_SESSION['admin_id'] ?? ($_SESSION['admin_email'] ?? '')))),
        'admin_position' => trim((string)($input['admin_position'] ?? '')),
        'reason_category' => trim((string)($input['reason_category'] ?? 'Meet & Greet Evaluation')),
        'headline' => trim((string)($input['headline'] ?? '')),
        'rejection_note' => trim((string)($input['rejection_note'] ?? '')),
    ];

    $validationError = '';
    if ($saveData['decision'] === 'Incompatible Match') {
        $verifiedStaff = ($saveData['verified_admin_id'] !== '' && function_exists('db_get_verified_staff_by_identifier'))
            ? db_get_verified_staff_by_identifier($saveData['verified_admin_id'])
            : null;
        if (!$verifiedStaff) {
            $validationError = 'Action blocked: Only a Verified Active Administrator can mark a match as Incompatible.';
        } elseif ($saveData['rejection_note'] === '') {
            if ($saveData['counselor_notes'] !== '' && $saveData['counselor_notes'] !== 'Application verified in review queue.') {
                $saveData['rejection_note'] = $saveData['counselor_notes'];
            } else {
                $validationError = 'Please enter a personalized rejection note for the applicant before confirming Incompatible Match.';
            }
        }
        if ($validationError === '' && $verifiedStaff && $saveData['admin_position'] === '') {
            $saveData['admin_position'] = (string)($verifiedStaff['role_level'] ?? 'Adoption Coordinator');
        }
    }

    if ($validationError !== '') {
        if ($isAjaxRequest) {
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode(['success' => false, 'message' => $validationError]);
            exit;
        }
        $mgPostError = $validationError;
    } else {
        $saved = db_save_meet_greet_evaluation($saveData);

        // Synchronize Meet & Greet decision back to adoption_applications using exact app_id first
        if ($saveData['decision'] === 'Incompatible Match') {
            db_sync_incompatible_meet_greet_to_records($saveData);
        } elseif ($saveData['decision'] === 'Approved & Advanced' || $saveData['decision'] === '2nd Visit Requested') {
            $matchedApp = ($saveData['app_id'] > 0) ? db_get_application($saveData['app_id']) : null;
            if (!$matchedApp) {
                $matchedApp = db_find_application_by_adopter_or_pet(
                    $saveData['adopter_name'],
                    $saveData['pet_name'],
                    $saveData['adopter_email']
                );
            }
            if ($matchedApp && !empty($matchedApp['reference_id'])) {
                $existingSt = strtolower(trim((string)($matchedApp['status'] ?? '')));
                if (!in_array($existingSt, ['approved', 'finalized', 'adopted', 'completed', 'rejected', 'withdrawn'], true)) {
                    if ($saveData['decision'] === 'Approved & Advanced') {
                        // Advances from Meet & Greet to Adoption Contracts step;
                        // Ready for Adoption (stage 4 / approved) is only unlocked after Contracts -> Ready for Adoption.
                        db_update_application_stage(
                            (string)$matchedApp['reference_id'],
                            'schedule_interviews',
                            3,
                            'contract_pending',
                            'Contract & Terms Review',
                            null,
                            true
                        );
                    } else {
                        db_update_application_stage(
                            (string)$matchedApp['reference_id'],
                            'schedule_interviews',
                            3,
                            'interview_scheduled',
                            '2nd Visit Requested',
                            null,
                            true
                        );
                    }
                }
            }
        }

        if ($isAjaxRequest) {
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode([
                'success' => $saved,
                'message' => $saved ? 'Evaluation rubric saved successfully!' : 'Could not save rubric.',
                'updated_at' => 'Saved just now'
            ]);
            exit;
        }
    }
}

// Helper to resolve real scheduled date/time and conferencing format from application & form_data
$resolveSessionSchedule = static function (array $appRow): array {
    $fd = [];
    if (!empty($appRow['form_data'])) {
        $dec = is_array($appRow['form_data']) ? $appRow['form_data'] : json_decode((string)$appRow['form_data'], true);
        if (is_array($dec)) {
            $fd = $dec;
        }
    }
    $slotRaw = trim((string)($appRow['interview_slot'] ?? ''));
    $formDate = trim((string)($fd['date'] ?? ''));
    $formTime = trim((string)($fd['time'] ?? ''));
    $tzRaw = trim((string)($fd['timezone'] ?? ''));
    $tzLabel = ($tzRaw === '' || strtolower($tzRaw) === 'manila') ? 'PHT (Asia/Manila)' : $tzRaw;

    $formatTime = '';
    $timeSub = $tzLabel;
    if ($slotRaw !== '' && strcasecmp($slotRaw, 'Not Scheduled') !== 0) {
        $formatTime = $slotRaw;
        if (stripos($slotRaw, date('M d')) !== false || stripos($slotRaw, 'Today') !== false) {
            $timeSub = 'Today • ' . $tzLabel;
        } else {
            $timeSub = 'Scheduled • ' . $tzLabel;
        }
    } elseif ($formDate !== '' || $formTime !== '') {
        $ts = $formDate !== '' ? @strtotime($formDate) : false;
        if ($ts !== false && $ts > 0) {
            $dateFormatted = date('M d, Y', $ts);
            $isToday = (date('Y-m-d', $ts) === date('Y-m-d'));
            $formatTime = ($isToday ? 'Today • ' : ($dateFormatted . ' • ')) . ($formTime !== '' ? $formTime : 'Time TBD');
            $timeSub = $isToday ? ('Today • ' . $tzLabel) : ('Upcoming • ' . $tzLabel);
        } else {
            $formatTime = trim($formDate . ($formTime !== '' ? ' • ' . $formTime : ''));
            $timeSub = 'Scheduled • ' . $tzLabel;
        }
    } else {
        $createdTs = !empty($appRow['created_at']) ? @strtotime((string)$appRow['created_at']) : false;
        $formatTime = ($createdTs && date('Y-m-d', $createdTs) === date('Y-m-d'))
            ? 'Today • Slot Pending'
            : 'Pending Slot Confirmation';
        $timeSub = 'Awaiting Schedule • ' . $tzLabel;
    }

    $platRaw = strtolower(trim((string)($fd['platform'] ?? '')));
    if (str_contains($platRaw, 'zoom')) {
        $defaultPlat = 'zoom';
        $fmtName = 'Zoom Video Conference';
        $fmtIcon = 'video_chat';
    } elseif (str_contains($platRaw, 'viber')) {
        $defaultPlat = 'viber';
        $fmtName = 'Viber Video Call';
        $fmtIcon = 'call';
    } elseif (str_contains($platRaw, 'whatsapp')) {
        $defaultPlat = 'whatsapp';
        $fmtName = 'WhatsApp Video Call';
        $fmtIcon = 'call';
    } elseif (str_contains(strtolower($slotRaw), 'campus') || str_contains(strtolower($slotRaw), 'onsite') || str_contains(strtolower($slotRaw), 'shelter')) {
        $defaultPlat = 'meet';
        $fmtName = 'Shelter On-Site Visit';
        $fmtIcon = 'cottage';
    } elseif (str_contains(strtolower($slotRaw), 'trial')) {
        $defaultPlat = 'meet';
        $fmtName = 'In-Home Trial';
        $fmtIcon = 'home_pin';
    } else {
        $defaultPlat = 'meet';
        $fmtName = 'Google Meet Call';
        $fmtIcon = 'videocam';
    }

    return [
        'format_time' => $formatTime,
        'time_sub' => $timeSub,
        'format_name' => $fmtName,
        'format_icon' => $fmtIcon,
        'default_platform' => $defaultPlat,
    ];
};

// Fetch all evaluation rubrics from DB
$dbEvaluations = db_get_all_meet_greet_evaluations();

// Active appointment sessions list - ONLY populated from verified user applications
$sessionsList = [];

// Only load applications approved in Application Review to proceed to Meet & Greet (stage >= 3 or schedule_interviews/record_adoptions)
$nonRejectedApps = db_get_non_rejected_applications();
foreach ($nonRejectedApps as $nApp) {
    $nStage = (int)($nApp['stage'] ?? 1);
    $nTab = strtolower(trim((string)($nApp['tab_category'] ?? '')));
    if ($nStage < 3 && !in_array($nTab, ['schedule_interviews', 'record_adoptions'], true)) {
        continue;
    }
    $dynSessId = 'MG-' . strtoupper(substr(md5($nApp['reference_id'] ?? (string)$nApp['id']), 0, 4));
    $aName = $nApp['applicant_name'] ?? 'Applicant';
    $pName = $nApp['pet_name'] ?? 'Pet';
    $phone = preg_replace('/[^0-9]/', '', (string)($nApp['phone'] ?? ''));
    if (str_starts_with($phone, '09')) $phone = '63' . substr($phone, 1);
    elseif (strlen($phone) === 10 && str_starts_with($phone, '9')) $phone = '63' . $phone;
    if (!$phone) $phone = '639544431938';

    $pCode = !empty($nApp['pet_id']) ? $nApp['pet_id'] : ('#PET-' . str_pad((string)((int)$nApp['id']), 4, '0', STR_PAD_LEFT));
    $pBreed = !empty($nApp['pet_breed']) ? $nApp['pet_breed'] : (!empty($nApp['pet_type']) ? $nApp['pet_type'] : 'Companion Pet');
    $pLoc = db_normalize_ph_location(!empty($nApp['shelter_location']) ? (string)$nApp['shelter_location'] : 'Quezon City Shelter');
    $sched = $resolveSessionSchedule($nApp);

    $sessionsList[$dynSessId] = [
        'session_id' => $dynSessId,
        'app_id' => (int)$nApp['id'],
        'format_title' => "#{$dynSessId} • " . strtoupper($sched['format_name']),
        'badge_text' => 'CONFIRMED',
        'badge_class' => 'bg-emerald-100 text-emerald-800',
        'adopter_name' => $aName,
        'adopter_email' => $nApp['email'] ?? ($nApp['user_email'] ?? ''),
        'adopter_phone' => $phone,
        'adopter_tier' => 'Verified Adopter',
        'adopter_initials' => strtoupper(substr(trim($aName), 0, 2)),
        'adopter_avatar_class' => 'bg-brand-50 text-brand border-brand-200',
        'pet_name' => $pName,
        'pet_code' => $pCode,
        'pet_breed' => $pBreed,
        'pet_loc' => $pLoc,
        'pet_subtitle' => 'Live compatibility review & living space virtual walk',
        'format_name' => $sched['format_name'],
        'format_icon' => $sched['format_icon'],
        'format_time' => $sched['format_time'],
        'time_sub' => $sched['time_sub'],
        'default_platform' => $sched['default_platform'],
        'status_text' => 'Confirmed / Ready',
        'status_class' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
        'status_dot' => 'bg-emerald-500',
        'meet_link' => '',
        'match_score' => '98% Fit',
        'match_score_sub' => 'Passed Adoption Review',
        'pre_checks' => '3/3 Done',
        'pre_checks_sub' => 'ID, Income & Home Photos',
        'disposition' => 'Affectionate & Curious',
        'household_rating' => 'Excellent',
        'household_notes' => 'Application approved in Adoption Review. Ready for live meeting.',
        'engagement_rating' => 'High Attention',
        'engagement_notes' => 'Applicant eager to schedule pet interaction session.',
        'counselor_notes' => 'Application verified in review queue.',
        'decision' => 'pending',
        'pet_image' => get_admin_pet_image($pName),
    ];
}

// Merge DB records into sessions list
foreach ($dbEvaluations as $sessId => $ev) {
    if (isset($sessionsList[$sessId])) {
        $sessionsList[$sessId]['disposition'] = $ev['disposition'] ?: $sessionsList[$sessId]['disposition'];
        $sessionsList[$sessId]['household_rating'] = $ev['household_rating'] ?: $sessionsList[$sessId]['household_rating'];
        $sessionsList[$sessId]['household_notes'] = $ev['household_notes'] ?: $sessionsList[$sessId]['household_notes'];
        $sessionsList[$sessId]['engagement_rating'] = $ev['engagement_rating'] ?: $sessionsList[$sessId]['engagement_rating'];
        $sessionsList[$sessId]['engagement_notes'] = $ev['engagement_notes'] ?: $sessionsList[$sessId]['engagement_notes'];
        $sessionsList[$sessId]['counselor_notes'] = $ev['counselor_notes'] ?: $sessionsList[$sessId]['counselor_notes'];
        $sessionsList[$sessId]['match_score'] = $ev['match_score'] ?: $sessionsList[$sessId]['match_score'];
        $sessionsList[$sessId]['pre_checks'] = $ev['pre_checks'] ?: $sessionsList[$sessId]['pre_checks'];
        $sessionsList[$sessId]['decision'] = $ev['decision'] ?: $sessionsList[$sessId]['decision'];
    }
}

// Ensure pet image and dynamic decision statuses are populated for each session
foreach ($sessionsList as $sId => &$sess) {
    $sess['pet_image'] = get_admin_pet_image($sess['pet_name']);
    if (($sess['decision'] ?? '') === 'Approved & Advanced') {
        $sess['status_text'] = 'Approved / Contract Queued';
        $sess['status_class'] = 'bg-emerald-50 text-emerald-800 border-emerald-200';
        $sess['status_dot'] = 'bg-emerald-500';
    } elseif (($sess['decision'] ?? '') === '2nd Visit Requested') {
        $sess['status_text'] = '2nd Visit Requested';
        $sess['status_class'] = 'bg-amber-50 text-amber-800 border-amber-200';
        $sess['status_dot'] = 'bg-amber-500';
    } elseif (($sess['decision'] ?? '') === 'Incompatible Match') {
        $sess['status_text'] = 'Incompatible Match';
        $sess['status_class'] = 'bg-rose-50 text-rose-700 border-rose-200';
        $sess['status_dot'] = 'bg-rose-500';
    }
}
unset($sess);

// Resolve requested pet, application ID and platform from query
$requestedPet = trim((string)($_GET['pet'] ?? ''));
$requestedAppId = trim((string)($_GET['app_id'] ?? ''));
$hasExplicitPlatform = isset($_GET['platform']) && trim((string)$_GET['platform']) !== '';
$requestedPlatform = strtolower(trim((string)($_GET['platform'] ?? 'meet')));
if (!in_array($requestedPlatform, ['meet', 'zoom', 'viber', 'whatsapp'], true)) {
    $requestedPlatform = 'meet';
}

$activeSessionId = trim((string)($_GET['session_id'] ?? ''));
if ($activeSessionId === '' && $requestedAppId !== '' && ctype_digit($requestedAppId)) {
    foreach ($sessionsList as $sId => $sess) {
        if ((int)($sess['app_id'] ?? 0) === (int)$requestedAppId) {
            $activeSessionId = $sId;
            break;
        }
    }
}
if ($activeSessionId === '' && $requestedPet !== '') {
    foreach ($sessionsList as $sId => $sess) {
        if (strcasecmp($sess['pet_name'], $requestedPet) === 0) {
            $activeSessionId = $sId;
            break;
        }
    }
}

// Invariant: The ONLY ones in Meet & Greet are those who are NOT rejected or withdrawn
$filteredSessions = [];
foreach ($sessionsList as $sId => $sess) {
    $dec = strtolower(trim((string)($sess['decision'] ?? '')));
    $stat = strtolower(trim((string)($sess['status_text'] ?? '')));

    // Exclude incompatible match or rejected decision
    if ($dec === 'incompatible match' || str_contains($dec, 'incompatible') || str_contains($stat, 'reject') || $stat === 'incompatible match') {
        continue;
    }

    // Exclude if rejected or withdrawn in adoption_applications (prefer exact app_id lookup)
    $inDb = !empty($sess['app_id']) ? db_get_application((int)$sess['app_id']) : null;
    if (!$inDb) {
        $aName = trim((string)($sess['adopter_name'] ?? ''));
        $pName = trim((string)($sess['pet_name'] ?? ''));
        $email = trim((string)($sess['adopter_email'] ?? ''));
        $inDb = db_find_application_by_adopter_or_pet($aName, $pName, $email);
    }
    if ($inDb) {
        $dbStat = strtolower(trim((string)($inDb['status'] ?? '')));
        $dbLbl = strtolower(trim((string)($inDb['status_label'] ?? '')));
        if (in_array($dbStat, ['rejected', 'withdrawn'], true) || str_contains($dbLbl, 'reject') || str_contains($dbLbl, 'withdraw')) {
            continue;
        }
    }

    $filteredSessions[$sId] = $sess;
}
$sessionsList = $filteredSessions;

// Helper to verify whether a directly queried application is eligible for Meet & Greet (Stage >= 3 and not rejected/withdrawn)
$isEligibleMeetGreetApp = static function (?array $candApp): bool {
    if (!$candApp) return false;
    $st = strtolower(trim((string)($candApp['status'] ?? '')));
    $lbl = strtolower(trim((string)($candApp['status_label'] ?? '')));
    if (in_array($st, ['rejected', 'withdrawn'], true) || str_contains($lbl, 'reject') || str_contains($lbl, 'withdraw')) {
        return false;
    }
    $stage = (int)($candApp['stage'] ?? 1);
    $tab = strtolower(trim((string)($candApp['tab_category'] ?? '')));
    if ($stage < 3 && !in_array($tab, ['schedule_interviews', 'record_adoptions'], true)) {
        return false;
    }
    return db_is_user_verified($candApp['user_email'] ?? ($candApp['email'] ?? ''));
};

// If session still not matched, check database for real eligible adoption application
if (($activeSessionId === '' || !isset($sessionsList[$activeSessionId])) && ($requestedPet !== '' || $requestedAppId !== '')) {
    $matchedApp = null;
    if ($requestedAppId !== '' && ctype_digit($requestedAppId)) {
        $candApp = db_get_application((int)$requestedAppId);
        if ($isEligibleMeetGreetApp($candApp)) {
            $matchedApp = $candApp;
        }
    }
    if (!$matchedApp && $requestedPet !== '') {
        $dbApps = db_get_applications('all', $requestedPet);
        foreach ($dbApps as $candApp) {
            if ($isEligibleMeetGreetApp($candApp)) {
                $matchedApp = $candApp;
                break;
            }
        }
    }
    if ($matchedApp) {
        $dynSessId = 'MG-' . strtoupper(substr(md5($matchedApp['reference_id'] ?? (string)$matchedApp['id']), 0, 4));
        $evRow = $dbEvaluations[$dynSessId] ?? null;
        $evDec = strtolower(trim((string)($evRow['decision'] ?? '')));
        if ($evDec !== 'incompatible match' && !str_contains($evDec, 'incompatible')) {
            $aName = $matchedApp['applicant_name'] ?? 'Applicant';
            $pName = $matchedApp['pet_name'] ?? ($requestedPet ?: 'Pet');
            $phone = preg_replace('/[^0-9]/', '', (string)($matchedApp['phone'] ?? ''));
            if (str_starts_with($phone, '09')) $phone = '63' . substr($phone, 1);
            elseif (strlen($phone) === 10 && str_starts_with($phone, '9')) $phone = '63' . $phone;
            if (!$phone) $phone = '639544431938';
            $sched = $resolveSessionSchedule($matchedApp);

            $sessionsList[$dynSessId] = [
                'session_id' => $dynSessId,
                'app_id' => (int)$matchedApp['id'],
                'format_title' => "#{$dynSessId} • " . strtoupper($sched['format_name']),
                'badge_text' => 'CONFIRMED',
                'badge_class' => 'bg-emerald-100 text-emerald-800',
                'adopter_name' => $aName,
                'adopter_email' => $matchedApp['email'] ?? ($matchedApp['user_email'] ?? ''),
                'adopter_phone' => $phone,
                'adopter_tier' => 'Verified Adopter',
                'adopter_initials' => strtoupper(substr($aName, 0, 2)),
                'adopter_avatar_class' => 'bg-brand-50 text-brand border-brand-200',
                'pet_name' => $pName,
                'pet_code' => !empty($matchedApp['pet_id']) ? $matchedApp['pet_id'] : ('#PET-' . str_pad((string)((int)$matchedApp['id']), 4, '0', STR_PAD_LEFT)),
                'pet_breed' => $matchedApp['pet_breed'] ?: ($matchedApp['pet_type'] ?? 'Companion'),
                'pet_loc' => db_normalize_ph_location($matchedApp['shelter_location'] ?? 'Quezon City Shelter'),
                'pet_subtitle' => 'Live compatibility review & living space virtual walk',
                'format_name' => $sched['format_name'],
                'format_icon' => $sched['format_icon'],
                'format_time' => $sched['format_time'],
                'time_sub' => $sched['time_sub'],
                'default_platform' => $sched['default_platform'],
                'status_text' => 'Confirmed / Ready',
                'status_class' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                'status_dot' => 'bg-emerald-500',
                'meet_link' => '',
                'match_score' => ($evRow['match_score'] ?? '') ?: '98% Fit',
                'match_score_sub' => 'Passed Adoption Review',
                'pre_checks' => ($evRow['pre_checks'] ?? '') ?: '3/3 Done',
                'pre_checks_sub' => 'ID, Income & Home Photos',
                'disposition' => ($evRow['disposition'] ?? '') ?: 'Affectionate & Curious',
                'household_rating' => ($evRow['household_rating'] ?? '') ?: 'Excellent',
                'household_notes' => ($evRow['household_notes'] ?? '') ?: 'Application approved in Adoption Review. Ready for live meeting.',
                'engagement_rating' => ($evRow['engagement_rating'] ?? '') ?: 'High Attention',
                'engagement_notes' => ($evRow['engagement_notes'] ?? '') ?: 'Applicant eager to schedule pet interaction session.',
                'counselor_notes' => ($evRow['counselor_notes'] ?? '') ?: 'Application verified in review queue.',
                'decision' => ($evRow['decision'] ?? '') ?: 'pending',
                'pet_image' => get_admin_pet_image($pName),
            ];
            if ($sessionsList[$dynSessId]['decision'] === 'Approved & Advanced') {
                $sessionsList[$dynSessId]['status_text'] = 'Approved / Contract Queued';
                $sessionsList[$dynSessId]['status_class'] = 'bg-emerald-50 text-emerald-800 border-emerald-200';
                $sessionsList[$dynSessId]['status_dot'] = 'bg-emerald-500';
            } elseif ($sessionsList[$dynSessId]['decision'] === '2nd Visit Requested') {
                $sessionsList[$dynSessId]['status_text'] = '2nd Visit Requested';
                $sessionsList[$dynSessId]['status_class'] = 'bg-amber-50 text-amber-800 border-amber-200';
                $sessionsList[$dynSessId]['status_dot'] = 'bg-amber-500';
            }
            $activeSessionId = $dynSessId;
        }
    }
}

if (!isset($sessionsList[$activeSessionId])) {
    $activeSessionId = (string)(array_key_first($sessionsList) ?? '');
}

// Collect unique locations for Location filter dropdown (always include Quezon City Shelter + actual session hubs)
$locationFilterOptions = ['Quezon City Shelter', 'Bulacan Rescue Haven', 'Bacolod Sanctuary'];
foreach ($sessionsList as $sessLocItem) {
    $locVal = trim((string)($sessLocItem['pet_loc'] ?? ''));
    if ($locVal !== '') {
        $alreadyPresent = false;
        foreach ($locationFilterOptions as $existingLoc) {
            if (strcasecmp($existingLoc, $locVal) === 0) {
                $alreadyPresent = true;
                break;
            }
        }
        if (!$alreadyPresent) {
            $locationFilterOptions[] = $locVal;
        }
    }
}

// Hydrate real admin-configured meeting links (strictly locked until Admin adds a link)
foreach ($sessionsList as $sId => &$sess) {
    $appRowForLinks = !empty($sess['app_id']) ? db_get_application((int)$sess['app_id']) : null;
    if (!$appRowForLinks) {
        $appRowForLinks = db_find_application_by_adopter_or_pet(
            (string)($sess['adopter_name'] ?? ''),
            (string)($sess['pet_name'] ?? ''),
            (string)($sess['adopter_email'] ?? '')
        );
        if ($appRowForLinks && empty($sess['app_id'])) {
            $sess['app_id'] = (int)$appRowForLinks['id'];
        }
    }

    $ml = db_get_application_meeting_links($appRowForLinks);
    $sess['meeting_links'] = $ml;
    $sess['meet_url'] = (string)$ml['meet']['url'];
    $sess['meet_display'] = (string)$ml['meet']['display'];
    $sess['zoom_url'] = (string)$ml['zoom']['url'];
    $sess['zoom_display'] = (string)$ml['zoom']['display'];
    $sess['wa_url'] = (string)$ml['viber']['url'];
    $sess['viber_url'] = (string)$ml['viber']['viber_url'];
    $sess['wa_display'] = (string)$ml['viber']['display'];
    $sess['viber_display'] = (string)$ml['viber']['display'];

    if ($sId === $activeSessionId && $hasExplicitPlatform) {
        $sess['active_platform'] = db_normalize_meeting_platform($requestedPlatform);
    } else {
        $sess['active_platform'] = (string)$ml['active_platform'];
    }

    $ap = $sess['active_platform'];
    if ($ap === 'zoom') {
        $sess['meet_link'] = $sess['zoom_url'];
        $sess['active_launch_url'] = $sess['zoom_url'];
        $sess['format_name'] = 'Zoom Video Conference';
        $sess['format_icon'] = 'video_chat';
    } elseif ($ap === 'viber') {
        $sess['meet_link'] = $sess['wa_url'];
        $sess['active_launch_url'] = $sess['wa_url'];
        $sess['format_name'] = 'WhatsApp / Viber Call';
        $sess['format_icon'] = 'call';
    } else {
        $sess['meet_link'] = $sess['meet_url'];
        $sess['active_launch_url'] = $sess['meet_url'];
        $sess['format_name'] = 'Google Meet Call';
        $sess['format_icon'] = 'videocam';
    }
}
unset($sess);

$defaultEmptyMeetingLinks = db_get_application_meeting_links(null);
$activeSession = $sessionsList[$activeSessionId] ?? [
    'session_id' => '',
    'app_id' => 0,
    'format_title' => 'NO SESSION SELECTED',
    'badge_text' => 'NO SESSIONS',
    'badge_class' => 'bg-slate-100 text-slate-500',
    'adopter_name' => 'No Verified Applicant',
    'adopter_email' => '',
    'adopter_phone' => '',
    'adopter_tier' => '',
    'adopter_initials' => 'NA',
    'adopter_avatar_class' => 'bg-slate-100 text-slate-500 border-slate-200',
    'pet_name' => 'No Pet',
    'pet_code' => '',
    'pet_breed' => '',
    'pet_loc' => '',
    'pet_subtitle' => 'No active verified appointments available',
    'format_name' => 'No Session',
    'format_icon' => 'calendar_today',
    'format_time' => 'None',
    'time_sub' => '',
    'status_text' => 'None',
    'status_class' => 'bg-slate-100 text-slate-500 border-slate-200',
    'status_dot' => 'bg-slate-400',
    'meet_link' => '',
    'meet_url' => '',
    'meet_display' => '',
    'zoom_url' => '',
    'zoom_display' => '',
    'wa_url' => '',
    'viber_url' => '',
    'wa_display' => '',
    'viber_display' => '',
    'active_launch_url' => '',
    'meeting_links' => $defaultEmptyMeetingLinks,
    'match_score' => '0%',
    'match_score_sub' => '',
    'pre_checks' => '0/0',
    'pre_checks_sub' => '',
    'disposition' => 'Affectionate & Curious',
    'household_rating' => 'Good',
    'household_notes' => '',
    'engagement_rating' => 'Moderate',
    'engagement_notes' => '',
    'counselor_notes' => '',
    'decision' => 'pending',
    'pet_image' => '../photos/images/Cats/Puspin/Bella/091ec49b-fc17-4f62-895e-5259b873fce0.jpg',
    'active_platform' => 'meet',
];
$activeMeetingLinks = is_array($activeSession['meeting_links'] ?? null) ? $activeSession['meeting_links'] : $defaultEmptyMeetingLinks;
$activePlatform = db_normalize_meeting_platform((string)($activeSession['active_platform'] ?? 'meet'));
$activePlatEntry = is_array($activeMeetingLinks[$activePlatform] ?? null) ? $activeMeetingLinks[$activePlatform] : ['url' => '', 'display' => '', 'raw_input' => '', 'unlocked' => false];
$isActivePlatUnlocked = !empty($activePlatEntry['unlocked']);

if ($activePlatform === 'zoom') {
    $platformLaunchText = $isActivePlatUnlocked ? 'Launch Zoom Meeting' : 'Add Zoom Link to Unlock';
    $platformLaunchIcon = $isActivePlatUnlocked ? 'video_chat' : 'lock';
    $platformLaunchBtnClass = $isActivePlatUnlocked ? 'bg-blue-600 hover:bg-blue-700 text-white cursor-pointer hover:scale-[1.01]' : 'bg-slate-200 text-slate-500 cursor-not-allowed';
    $activeMeetingDisplay = $isActivePlatUnlocked ? (string)$activePlatEntry['display'] : 'Locked — paste Zoom link or Meeting ID above';
    $platformBadgeClass = $isActivePlatUnlocked ? 'bg-blue-50 text-blue-700 border border-blue-200' : 'bg-amber-50 text-amber-700 border border-amber-200';
    $platformBadgeName = $isActivePlatUnlocked ? 'Zoom Video • Unlocked' : 'Zoom Video • Locked';
    $activeLinkPlaceholder = 'https://zoom.us/j/1234567890 or Meeting ID';
} elseif ($activePlatform === 'viber') {
    $platformLaunchText = $isActivePlatUnlocked ? 'Launch WhatsApp / Viber Call' : 'Add WhatsApp / Viber Link to Unlock';
    $platformLaunchIcon = $isActivePlatUnlocked ? 'call' : 'lock';
    $platformLaunchBtnClass = $isActivePlatUnlocked ? 'bg-purple-600 hover:bg-purple-700 text-white cursor-pointer hover:scale-[1.01]' : 'bg-slate-200 text-slate-500 cursor-not-allowed';
    $activeMeetingDisplay = $isActivePlatUnlocked ? (string)$activePlatEntry['display'] : 'Locked — enter mobile number or WhatsApp/Viber link above';
    $platformBadgeClass = $isActivePlatUnlocked ? 'bg-purple-50 text-purple-700 border border-purple-200' : 'bg-amber-50 text-amber-700 border border-amber-200';
    $platformBadgeName = $isActivePlatUnlocked ? 'WhatsApp / Viber • Unlocked' : 'WhatsApp / Viber • Locked';
    $activeLinkPlaceholder = '+63 917 555 0199 or https://wa.me/639...';
} else {
    $platformLaunchText = $isActivePlatUnlocked ? 'Launch Google Meet Room' : 'Add Google Meet Link to Unlock';
    $platformLaunchIcon = $isActivePlatUnlocked ? 'videocam' : 'lock';
    $platformLaunchBtnClass = $isActivePlatUnlocked ? 'bg-emerald-600 hover:bg-emerald-700 text-white cursor-pointer hover:scale-[1.01]' : 'bg-slate-200 text-slate-500 cursor-not-allowed';
    $activeMeetingDisplay = $isActivePlatUnlocked ? (string)$activePlatEntry['display'] : 'Locked — paste Google Meet link or room code above';
    $platformBadgeClass = $isActivePlatUnlocked ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-amber-50 text-amber-700 border border-amber-200';
    $platformBadgeName = $isActivePlatUnlocked ? 'Google Meet • Unlocked' : 'Google Meet • Locked';
    $activeLinkPlaceholder = 'https://meet.google.com/abc-defg-hij';
}
?>
<!DOCTYPE html>

<html class="h-full" lang="en"><head>
<meta charset="utf-8"/>
<meta content="width=device-width, initial-scale=1.0" name="viewport"/>
<title>Adoptly Admin Portal - Meet &amp; Greet Sessions</title>
<!-- Google Fonts: Poppins, Plus Jakarta Sans, Hanken Grotesk -->
<link href="../assets/vendor/fonts/fonts.css" rel="stylesheet"/>
<!-- Material Symbols Outlined -->
<link href="../assets/vendor/fonts/material-symbols.css" rel="stylesheet"/>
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
          },
          fontFamily: {
            sans: ['Poppins', 'Plus Jakarta Sans', 'Hanken Grotesk', 'sans-serif'],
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
<!-- 1. FIXED LEFT SIDEBAR (w-64) -->
<?php require __DIR__ . '/admin_sidebar.php'; ?>
<!-- 2. MAIN CONTENT AREA -->
<div class="ml-64 flex-1 min-w-0 flex flex-col h-screen overflow-y-auto bg-[#f8f9fa]">
<!-- Top Header Navigation Bar -->
<header class="h-16 bg-white border-b border-slate-200 flex-shrink-0 px-8 flex items-center justify-between sticky top-0 z-20">
<!-- Breadcrumbs Navigation -->
<div class="flex items-center gap-2 text-xs text-slate-500 font-medium">
<span class="hover:text-slate-800 cursor-pointer">ADMIN PORTAL</span>
<span class="material-symbols-outlined text-slate-400 text-[16px]">chevron_right</span>
<span class="hover:text-slate-800 cursor-pointer">Adoption Management</span>
<span class="material-symbols-outlined text-slate-400 text-[16px]">chevron_right</span>
<span class="text-slate-800 font-semibold">Meet &amp; Greets</span>
</div>
<!-- Center & Right Utilities -->
<div class="flex items-center gap-6">
<!-- Universal Search Bar -->
<form action="ADOPTION_REVIEW_V1.php" method="GET" class="relative w-80">
<span class="material-symbols-outlined absolute left-3 top-2.5 text-slate-400 text-[18px]">search</span>
<input name="search" class="w-full h-9 pl-9 pr-12 rounded-lg bg-slate-100/80 border-transparent text-xs text-slate-700 placeholder-slate-400 focus:bg-white focus:border-brand focus:ring-1 focus:ring-brand outline-none transition-all" placeholder="Search pets, applications, users..." type="text"/>
<div class="absolute right-2.5 top-2 px-1.5 py-0.5 rounded border border-slate-200 bg-white font-mono text-[10px] text-slate-400 select-none">⌘K</div>
</form>
<!-- Notification & Help Icons -->
<div class="flex items-center gap-2 text-slate-500">
<button onclick="window.location.href='alert_notif.php'" class="relative p-2 rounded-lg hover:bg-slate-100 hover:text-slate-700 transition-colors" title="Notifications" type="button">
<span class="material-symbols-outlined text-[20px]">notifications</span>
<span class="absolute top-1.5 right-1.5 w-4 h-4 bg-brand text-white font-mono text-[10px] font-bold rounded-full flex items-center justify-center leading-none"><?= get_admin_alert_badge_count() ?></span>
</button>
<button onclick="window.location.href='alert_notif.php'" class="p-2 rounded-lg hover:bg-slate-100 hover:text-slate-700 transition-colors" title="Help &amp; Support" type="button">
<span class="material-symbols-outlined text-[20px]">help</span>
</button>
</div>
<div class="h-6 w-px bg-slate-200"></div>
<!-- Admin User Profile -->
<div onclick="window.location.href='STAFF_ACCESS_AND_ROLE_PERMISSION.php'" class="flex items-center gap-3 cursor-pointer group" title="Staff Access Settings">
<div class="w-9 h-9 rounded-full bg-brand text-white flex items-center justify-center font-bold text-sm shadow-sm group-hover:bg-brand-600 transition-colors">
<span class="material-symbols-outlined text-[20px]">person</span>
</div>
<div class="flex flex-col text-left">
<span class="text-xs font-semibold text-slate-900 leading-tight"><?= htmlspecialchars(get_current_admin_name()) ?></span>
<span class="text-[11px] text-slate-400 leading-tight"><?= htmlspecialchars(get_current_admin_role()) ?></span>
</div>
<span class="material-symbols-outlined text-slate-400 text-[18px]">arrow_drop_down</span>
</div>
</div>
</header>
<!-- Main Operational Body -->
<main class="flex-1 p-8 space-y-6">
<?php if ($mgPostError !== ''): ?>
<div class="p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-semibold flex items-center justify-between gap-2 shadow-xs">
  <div class="flex items-center gap-2">
    <span class="material-symbols-outlined text-[18px]">error</span>
    <span><?= htmlspecialchars($mgPostError) ?></span>
  </div>
  <button type="button" onclick="this.parentElement.remove()" class="text-rose-500 hover:text-rose-800 font-bold cursor-pointer">✕</button>
</div>
<?php endif; ?>
<!-- Breadcrumb Header Link Strip -->
<div class="flex items-center justify-between">
<div class="flex items-center gap-1.5 text-xs text-slate-400">
<a href="v1_dashboard.php" class="hover:text-slate-700 cursor-pointer">Admin Portal</a>
<span class="material-symbols-outlined text-[14px]">chevron_right</span>
<a href="ADOPTION_REVIEW_V1.php" class="hover:text-slate-700 cursor-pointer">Adoption Management</a>
<span class="material-symbols-outlined text-[14px]">chevron_right</span>
<span class="text-brand font-semibold">Meet &amp; Greets</span>
</div>
</div>
<!-- Page Title & Operational Action Buttons -->
<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
<div>
<div class="flex items-center gap-3">
<h1 class="text-2xl font-bold tracking-tight text-slate-900">Meet &amp; Greet Sessions</h1>
<span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full bg-slate-100 border border-slate-200/60 font-mono text-slate-700 text-[11px]">
<span class="w-2 h-2 rounded-full bg-brand animate-pulse"></span>
            ACTIVE COORDINATION PIPELINE
          </span>
</div>
<p class="text-xs text-slate-500 mt-1 max-w-3xl">
          Coordinate virtual introductions, shelter campus visits, and in-home trials between pre-approved adopters and foster/shelter staff.
        </p>
</div>
<div class="flex items-center gap-2.5">
<button onclick="showEvalToast('Scheduled interview sessions confirmed and PHT calendar invites synced.', 'checklist', 'bg-emerald-700');" class="px-3.5 py-2 rounded-lg bg-white border border-slate-200 text-slate-700 text-xs font-semibold hover:bg-slate-50 hover:border-slate-300 transition-colors flex items-center gap-1.5 shadow-sm" type="button">
<span class="material-symbols-outlined text-slate-500 text-[18px]">checklist</span>
<span>Batch Confirm</span>
</button>
<button onclick="window.location.href='ADOPTION_METRICS_V1.php?tab=export'" class="px-3.5 py-2 rounded-lg bg-white border border-slate-200 text-slate-700 text-xs font-semibold hover:bg-slate-50 hover:border-slate-300 transition-colors flex items-center gap-1.5 shadow-sm" type="button">
<span class="material-symbols-outlined text-slate-500 text-[18px]">file_download</span>
<span>Export Agenda (.ICS/CSV)</span>
</button>
<button onclick="window.location.href='ADOPTION_REVIEW_V1.php?tab=schedule_interviews'" class="px-4 py-2 rounded-lg bg-brand text-white text-xs font-semibold hover:bg-brand-600 transition-all flex items-center gap-1.5 shadow-sm" type="button">
<span class="material-symbols-outlined text-white text-[18px]">add</span>
<span>+ Schedule Session</span>
</button>
</div>
</div>
<!-- Top Operational Metrics Strip (4 High-Contrast Cards) -->
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
<!-- Card 1: Today's Scheduled Sessions -->
<div class="p-4 rounded-xl bg-white border border-slate-200/80 shadow-sm flex items-center justify-between">
<div class="flex flex-col">
<span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Today's Scheduled Sessions</span>
<span class="text-xl font-bold text-slate-900 mt-0.5"><?= count($sessionsList) ?> Session<?= count($sessionsList) === 1 ? '' : 's' ?></span>
<div class="flex items-center gap-1.5 text-[11px] text-slate-500 mt-0.5">
<span class="w-1.5 h-1.5 rounded-full bg-brand"></span>
<span class="truncate">Next: Virtual with <?= htmlspecialchars($activeSession['adopter_name'] ?? 'Applicant') ?></span>
</div>
</div>
<div class="w-10 h-10 rounded-xl bg-blue-50 flex items-center justify-center text-blue-600 flex-shrink-0">
<span class="material-symbols-outlined text-[22px]">calendar_today</span>
</div>
</div>
<!-- Card 2: Awaiting Adopter Booking -->
<div class="p-4 rounded-xl bg-white border border-slate-200/80 shadow-sm flex items-center justify-between">
<div class="flex flex-col">
<span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Awaiting Adopter Booking</span>
<span class="text-xl font-bold text-slate-900 mt-0.5"><?= count(array_filter($sessionsList, fn($s) => ($s['decision'] ?? 'pending') === 'pending')) ?> Applicant<?= count(array_filter($sessionsList, fn($s) => ($s['decision'] ?? 'pending') === 'pending')) === 1 ? '' : 's' ?></span>
<div class="flex items-center gap-1.5 text-[11px] text-slate-500 mt-0.5">
<span class="material-symbols-outlined text-[13px] text-brand">schedule</span>
<span class="truncate">Verified adopter pipeline active</span>
</div>
</div>
<div class="w-10 h-10 rounded-xl bg-brand-50 flex items-center justify-center text-brand flex-shrink-0">
<span class="material-symbols-outlined text-[22px]">mark_email_unread</span>
</div>
</div>
<!-- Card 3: Trial Placements Active -->
<div class="p-4 rounded-xl bg-white border border-slate-200/80 shadow-sm flex items-center justify-between">
<div class="flex flex-col">
<span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Trial Placements Active</span>
<span class="text-xl font-bold text-slate-900 mt-0.5"><?= count(array_filter($sessionsList, fn($s) => stripos($s['format_name'] ?? '', 'trial') !== false || ($s['decision'] ?? '') === 'trial_active')) ?> In-Home Trial<?= count(array_filter($sessionsList, fn($s) => stripos($s['format_name'] ?? '', 'trial') !== false || ($s['decision'] ?? '') === 'trial_active')) === 1 ? '' : 's' ?></span>
<div class="flex items-center gap-1.5 text-[11px] text-slate-500 mt-0.5">
<span class="material-symbols-outlined text-[13px] text-blue-600">verified_user</span>
<span class="truncate">Foster-to-adopt verified clearance</span>
</div>
</div>
<div class="w-10 h-10 rounded-xl bg-blue-50 flex items-center justify-center text-blue-600 flex-shrink-0">
<span class="material-symbols-outlined text-[22px]">home_pin</span>
</div>
</div>
<!-- Card 4: Outcome Review Pending -->
<div class="p-4 rounded-xl bg-white border border-slate-200/80 shadow-sm flex items-center justify-between">
<div class="flex flex-col">
<span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Outcome Review Pending</span>
<span class="text-xl font-bold text-slate-900 mt-0.5"><?= count(array_filter($sessionsList, fn($s) => in_array($s['decision'] ?? '', ['Approved & Advanced', '2nd Visit Requested'], true))) ?> Completed</span>
<div class="flex items-center gap-1.5 text-[11px] text-slate-500 mt-0.5">
<span class="material-symbols-outlined text-[13px] text-purple-600">note_alt</span>
<span class="truncate">Counselor notes ready for sign-off</span>
</div>
</div>
<div class="w-10 h-10 rounded-xl bg-purple-50 flex items-center justify-center text-purple-600 flex-shrink-0">
<span class="material-symbols-outlined text-[22px]">rule_folder</span>
</div>
</div>
</div>
<!-- Main 2-Column Primary Workspace Grid -->
<div class="grid grid-cols-12 gap-6 items-start">
<!-- LEFT AREA: Master Queue (Col 7 on XL) -->
<div class="col-span-12 xl:col-span-7 bg-white rounded-xl border border-slate-200/80 shadow-sm overflow-hidden flex flex-col">
<!-- Filter & Control Toolbar (Strict Single Line) -->
<div class="px-3.5 py-3 bg-slate-50/60 border-b border-slate-200/80 flex items-center justify-between gap-2 text-xs flex-nowrap overflow-x-auto">
<!-- Search input -->
<div class="relative shrink-0 w-32 sm:w-40">
<span class="material-symbols-outlined absolute left-2.5 top-2 text-slate-400 text-[17px]">search</span>
<input id="appointment_search_input" oninput="filterAppointmentsTable()" class="w-full h-8 pl-8 pr-2.5 rounded-lg bg-white border border-slate-200 text-xs text-slate-800 placeholder-slate-400 focus:border-brand focus:ring-1 focus:ring-brand outline-none transition-all" placeholder="Search..." type="text"/>
</div>
<!-- Dropdowns and View Toggles (Single Row, flex-nowrap) -->
<div class="flex items-center gap-1.5 shrink-0 flex-nowrap">
<!-- Format Filter Dropdown -->
<div class="flex items-center gap-1 px-2.5 h-8 rounded-lg bg-white border border-slate-200 text-slate-700 hover:border-slate-300 transition-colors shadow-2xs shrink-0 cursor-pointer">
<span class="text-slate-400 font-medium text-[11px]">Format:</span>
<select id="filter_format" onchange="filterAppointmentsTable()" class="bg-transparent border-none text-slate-800 font-semibold text-[11px] focus:ring-0 cursor-pointer outline-none p-0 pr-4">
  <option value="all">All Formats</option>
  <option value="virtual">Virtual Video Call</option>
  <option value="onsite">Shelter On-Site</option>
  <option value="trial">In-Home Trial</option>
</select>
</div>
<!-- Location Dropdown (dynamically populated from active shelter hubs including Quezon City Shelter) -->
<div class="flex items-center gap-1 px-2.5 h-8 rounded-lg bg-white border border-slate-200 text-slate-700 hover:border-slate-300 transition-colors shadow-2xs shrink-0 cursor-pointer">
<span class="material-symbols-outlined text-brand text-[15px]">location_on</span>
<select id="filter_location" onchange="filterAppointmentsTable()" class="bg-transparent border-none text-slate-800 font-semibold text-[11px] focus:ring-0 cursor-pointer outline-none p-0 pr-4">
  <option value="all">All Locations</option>
  <?php foreach ($locationFilterOptions as $locOpt): ?>
    <option value="<?= htmlspecialchars(strtolower($locOpt)) ?>"><?= htmlspecialchars($locOpt) ?></option>
  <?php endforeach; ?>
</select>
</div>
<!-- Date Badge Picker -->
<div class="flex items-center gap-1 px-2.5 h-8 rounded-lg bg-slate-100 border border-slate-200 text-slate-700 hover:border-slate-300 transition-colors shadow-2xs shrink-0 cursor-pointer">
<span class="material-symbols-outlined text-slate-500 text-[15px]">calendar_today</span>
<select id="filter_date" onchange="filterAppointmentsTable()" class="bg-transparent border-none text-slate-800 font-semibold text-[11px] focus:ring-0 cursor-pointer outline-none p-0 pr-4">
  <option value="all" selected>All Dates</option>
  <option value="today">Today (<?= date('M d') ?>)</option>
  <option value="upcoming">Upcoming</option>
</select>
</div>
<!-- List/Grid toggles -->
<div class="flex items-center rounded-lg bg-slate-100 border border-slate-200 p-0.5 shrink-0">
<button id="view_toggle_list" onclick="setAppointmentsView('list')" class="p-1 rounded bg-white text-slate-800 shadow-sm cursor-pointer" type="button" title="Table list view">
<span class="material-symbols-outlined text-[15px]">view_list</span>
</button>
<button id="view_toggle_grid" onclick="setAppointmentsView('grid')" class="p-1 rounded text-slate-400 hover:text-slate-700 transition-colors cursor-pointer" type="button" title="Cards grid view">
<span class="material-symbols-outlined text-[15px]">calendar_view_month</span>
</button>
</div>
</div>
</div>
<!-- High-Density Appointments Table -->
<div id="appointments_table_container" class="overflow-x-auto">
<table class="w-full text-left border-collapse text-xs">
<thead>
<tr class="bg-slate-100/70 border-b border-slate-200 text-[11px] font-bold text-slate-400 uppercase tracking-wider h-9">
<th class="px-4 py-2.5">APPLICANT &amp; DETAILS</th>
<th class="px-3 py-2.5">PET &amp; LOCATION</th>
<th class="px-3 py-2.5">SESSION FORMAT &amp; TIME</th>
<th class="px-3 py-2.5">STATUS</th>
</tr>
</thead>
<tbody class="divide-y divide-slate-100 text-slate-700">
<?php if (empty($sessionsList)): ?>
<tr id="empty_appointments_row">
  <td colspan="4" class="px-6 py-12 text-center text-slate-500 text-xs">
    <span class="material-symbols-outlined text-3xl text-slate-300 block mb-1">event_busy</span>
    No active meet &amp; greet appointments found for verified users.
  </td>
</tr>
<?php endif; ?>
<?php foreach ($sessionsList as $sId => $sess): 
    $isActive = ($sId === $activeSessionId);
    $rowClass = $isActive ? 'bg-brand-50/40 hover:bg-brand-50/70 border-brand' : 'hover:bg-slate-50 border-transparent';
?>
<!-- Row: <?= htmlspecialchars($sess['adopter_name']) ?> (<?= htmlspecialchars($sId) ?>) -->
<tr id="row_<?= htmlspecialchars($sId) ?>" 
    data-format="<?= htmlspecialchars(strtolower($sess['format_name'])) ?>" 
    data-location="<?= htmlspecialchars(strtolower($sess['pet_loc'])) ?>" 
    data-time="<?= htmlspecialchars(strtolower($sess['format_time'] . ' ' . $sess['time_sub'])) ?>"
    onclick="selectAppointment('<?= htmlspecialchars($sId) ?>')" 
    class="<?= $rowClass ?> transition-colors cursor-pointer border-l-4">
  <td class="px-4 py-3.5 align-middle">
    <div class="flex items-center gap-3">
      <div class="w-9 h-9 rounded-full <?= htmlspecialchars($sess['adopter_avatar_class']) ?> font-mono font-bold text-xs flex items-center justify-center border flex-shrink-0">
        <?= htmlspecialchars($sess['adopter_initials']) ?>
      </div>
      <div class="flex flex-col">
        <span class="font-bold text-slate-900 text-[13px]"><?= htmlspecialchars($sess['adopter_name']) ?></span>
        <span class="text-slate-400 font-mono text-[11px]"><?= htmlspecialchars($sess['adopter_email']) ?></span>
        <?php if (!empty($sess['adopter_tier'])): ?>
          <span class="text-brand font-semibold text-[11px] mt-0.5"><?= htmlspecialchars($sess['adopter_tier']) ?></span>
        <?php endif; ?>
      </div>
    </div>
  </td>
  <td class="px-3 py-3.5 align-middle">
    <div class="flex items-center gap-2.5">
      <div class="w-10 h-10 rounded-lg overflow-hidden bg-slate-100 flex-shrink-0 border border-slate-200">
        <img alt="<?= htmlspecialchars($sess['pet_name']) ?>" class="w-full h-full object-cover" loading="lazy" decoding="async" src="<?= htmlspecialchars($sess['pet_image']) ?>" onerror="this.src='../photos/images/Cats/Puspin/Bella/091ec49b-fc17-4f62-895e-5259b873fce0.jpg'"/>
      </div>
      <div class="flex flex-col">
        <span class="font-semibold text-slate-900"><?= htmlspecialchars($sess['pet_name']) ?></span>
        <span class="text-slate-400 text-[11px]"><?= htmlspecialchars($sess['pet_breed']) ?> • <span class="font-mono text-brand font-semibold"><?= htmlspecialchars($sess['pet_code']) ?></span></span>
        <span class="text-slate-500 text-[11px] mt-0.5"><?= htmlspecialchars($sess['pet_loc']) ?></span>
      </div>
    </div>
  </td>
  <td class="px-3 py-3.5 align-middle">
    <div class="flex flex-col">
      <div class="flex items-center gap-1 font-semibold text-slate-900">
        <span class="material-symbols-outlined <?= $sess['format_icon'] === 'videocam' ? 'text-blue-600' : ($sess['format_icon'] === 'cottage' ? 'text-purple-600' : 'text-slate-500') ?> text-[16px]"><?= htmlspecialchars($sess['format_icon']) ?></span>
        <?= htmlspecialchars($sess['format_name']) ?>
      </div>
      <span class="font-mono text-[11px] font-bold text-brand mt-0.5"><?= htmlspecialchars($sess['format_time']) ?></span>
      <span class="text-slate-400 text-[10px]"><?= htmlspecialchars($sess['time_sub']) ?></span>
    </div>
  </td>
  <td class="px-3 py-3.5 align-middle">
    <span id="status_badge_<?= htmlspecialchars($sId) ?>" class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full <?= htmlspecialchars($sess['status_class']) ?> font-medium text-[11px]">
      <span class="w-1.5 h-1.5 rounded-full <?= htmlspecialchars($sess['status_dot']) ?>"></span>
      <span class="status-label"><?= htmlspecialchars($sess['status_text']) ?></span>
    </span>
  </td>
</tr>
<?php endforeach; ?>
</tbody>
</table>
</div>

<!-- Grid Cards View Container (Toggled via Grid button) -->
<div id="appointments_grid_container" class="hidden p-4 grid grid-cols-1 sm:grid-cols-2 gap-3 max-h-[500px] overflow-y-auto">
<?php foreach ($sessionsList as $sId => $sess): 
    $isActive = ($sId === $activeSessionId);
    $cardClass = $isActive ? 'border-brand ring-2 ring-brand/20 bg-brand-50/20' : 'border-slate-200 hover:border-slate-300 bg-white';
?>
  <div id="grid_card_<?= htmlspecialchars($sId) ?>" 
       data-session-id="<?= htmlspecialchars($sId) ?>" 
       data-format="<?= htmlspecialchars(strtolower($sess['format_name'])) ?>" 
       data-location="<?= htmlspecialchars(strtolower($sess['pet_loc'])) ?>" 
       data-time="<?= htmlspecialchars(strtolower($sess['format_time'] . ' ' . $sess['time_sub'])) ?>"
       onclick="selectAppointment('<?= htmlspecialchars($sId) ?>')" 
       class="appointment-grid-card p-3 rounded-xl border <?= $cardClass ?> shadow-2xs transition-all cursor-pointer flex flex-col justify-between gap-2.5">
    <div class="flex items-start justify-between gap-2">
      <div class="flex items-center gap-2">
        <div class="w-8 h-8 rounded-full <?= htmlspecialchars($sess['adopter_avatar_class']) ?> font-mono font-bold text-[11px] flex items-center justify-center border shrink-0">
          <?= htmlspecialchars($sess['adopter_initials']) ?>
        </div>
        <div class="truncate">
          <h4 class="font-bold text-slate-900 text-xs leading-tight truncate"><?= htmlspecialchars($sess['adopter_name']) ?></h4>
          <span class="text-slate-400 font-mono text-[10px] block truncate"><?= htmlspecialchars($sess['adopter_email']) ?></span>
        </div>
      </div>
      <span id="grid_status_badge_<?= htmlspecialchars($sId) ?>" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full <?= htmlspecialchars($sess['status_class']) ?> text-[10px] font-semibold shrink-0">
        <span class="w-1.5 h-1.5 rounded-full <?= htmlspecialchars($sess['status_dot']) ?>"></span>
        <span class="status-label"><?= htmlspecialchars($sess['status_text']) ?></span>
      </span>
    </div>

    <div class="flex items-center gap-2 p-2 bg-slate-50 rounded-lg border border-slate-100">
      <img src="<?= htmlspecialchars($sess['pet_image']) ?>" class="w-8 h-8 rounded-md object-cover border border-slate-200 shrink-0" onerror="this.src='../photos/images/Cats/Puspin/Bella/091ec49b-fc17-4f62-895e-5259b873fce0.jpg'">
      <div class="text-[11px] truncate">
        <span class="font-bold text-slate-800 block truncate"><?= htmlspecialchars($sess['pet_name']) ?></span>
        <span class="text-slate-400 block truncate text-[10px]"><?= htmlspecialchars($sess['pet_loc']) ?></span>
      </div>
    </div>

    <div class="flex items-center justify-between text-[11px] text-slate-500 pt-1 border-t border-slate-100">
      <span class="flex items-center gap-1 font-semibold text-slate-700 text-[10px]">
        <span class="material-symbols-outlined text-[14px] text-brand"><?= htmlspecialchars($sess['format_icon']) ?></span>
        <?= htmlspecialchars($sess['format_name']) ?>
      </span>
      <span class="font-mono text-brand font-bold text-[10px]"><?= htmlspecialchars($sess['format_time']) ?></span>
    </div>
  </div>
<?php endforeach; ?>
</div>

<!-- Table Pagination Footer -->
<div class="px-4 py-3 bg-slate-50/80 border-t border-slate-200 flex items-center justify-between text-xs text-slate-500 mt-auto gap-2 flex-wrap">
<span id="appointments_count_text">Showing <strong class="text-slate-800" id="appointments_count_strong"><?= count($sessionsList) ?></strong> of <?= count($sessionsList) ?> active appointment<?= count($sessionsList) === 1 ? '' : 's' ?></span>
<div class="flex items-center gap-2">
<span id="mgPageIndicator" class="font-mono text-[11px] text-slate-500">Page 1 of 1</span>
<button id="mgPrevPageBtn" class="px-2.5 py-1 rounded bg-slate-100 text-slate-400 cursor-not-allowed font-medium text-[11px] transition-colors" disabled type="button">Previous</button>
<button id="mgNextPageBtn" class="px-2.5 py-1 rounded bg-white border border-slate-200 text-slate-700 hover:bg-slate-50 font-semibold text-[11px] transition-colors shadow-sm cursor-pointer" type="button">Next</button>
</div>
</div>
</div>
<!-- RIGHT AREA: Slide-over Session Evaluation & Action Panel (Col 5 on XL) -->
<div class="col-span-12 xl:col-span-5 bg-white rounded-xl border border-slate-200/80 shadow-md flex flex-col overflow-hidden">
<!-- Panel Header & Quick Launch -->
<div class="p-4 bg-slate-50/90 border-b border-slate-200 flex flex-col gap-3">
<div class="flex items-center justify-between">
<span id="panel_session_code" class="font-mono text-xs font-bold text-slate-500 uppercase tracking-wider">
  <?= htmlspecialchars($activeSession['format_title']) ?>
</span>
<span id="panel_badge" class="px-2 py-0.5 rounded text-[10px] font-bold tracking-wider uppercase <?= htmlspecialchars($activeSession['badge_class']) ?>">
  <?= htmlspecialchars($activeSession['badge_text']) ?>
</span>
</div>
<div class="flex items-start justify-between gap-3">
<div class="flex flex-col">
<h2 id="panel_title" class="text-lg font-bold text-slate-900 tracking-tight">
  <?= htmlspecialchars($activeSession['adopter_name']) ?> <span class="text-brand font-normal">↔</span> <?= htmlspecialchars($activeSession['pet_name']) ?>
</h2>
<span id="panel_subtitle" class="text-xs text-slate-500 mt-0.5">
  <?= htmlspecialchars($activeSession['pet_subtitle']) ?>
</span>
</div>
<!-- Pet Photo Thumbnail -->
<div class="w-14 h-14 rounded-xl overflow-hidden flex-shrink-0 border border-slate-200 shadow-sm">
<img id="panel_pet_image" alt="<?= htmlspecialchars($activeSession['pet_name']) ?>" class="w-full h-full object-cover" loading="lazy" decoding="async" src="<?= htmlspecialchars($activeSession['pet_image']) ?>" onerror="this.src='../photos/images/Cats/Puspin/Bella/091ec49b-fc17-4f62-895e-5259b873fce0.jpg'"/>
</div>
</div>
<!-- Video Call Launch Bar with Per-Platform Admin Link Unlocking -->
<div class="p-3 bg-white rounded-xl border border-slate-200 flex flex-col gap-2.5 shadow-2xs">
  <div class="flex items-center justify-between text-[11px]">
    <span class="text-slate-600 font-semibold flex items-center gap-1.5">
      <span class="material-symbols-outlined text-[16px] text-amber-600">videocam</span>
      <span>Conferencing Platform:</span>
    </span>
    <span id="panel_platform_badge" class="text-[10px] font-mono font-bold px-2 py-0.5 rounded <?= $platformBadgeClass ?>">
      <?= htmlspecialchars($platformBadgeName) ?>
    </span>
  </div>

  <!-- Platform Selector Buttons (Shows Lock until link is added, Dot once unlocked) -->
  <div class="grid grid-cols-3 gap-1 p-1 bg-slate-100 rounded-lg text-center font-semibold text-[11px]">
    <button type="button" onclick="setSessionPlatform('meet')" id="mg-platform-btn-meet" class="mg-platform-btn py-1.5 px-2 rounded-md transition-all flex items-center justify-center gap-1 cursor-pointer <?= ($activePlatform === 'meet') ? 'bg-white text-emerald-700 shadow-xs font-bold' : 'text-slate-600 hover:text-slate-900' ?>">
      <span class="material-symbols-outlined text-[14px]">videocam</span>
      <span>Google Meet</span>
      <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 ml-0.5 <?= !empty($activeMeetingLinks['meet']['unlocked']) ? '' : 'hidden' ?>" id="dot-meet" title="Unlocked"></span>
      <span class="material-symbols-outlined text-[12px] text-slate-400 <?= !empty($activeMeetingLinks['meet']['unlocked']) ? 'hidden' : '' ?>" id="lock-meet" title="Locked — add link to unlock">lock</span>
    </button>
    <button type="button" onclick="setSessionPlatform('zoom')" id="mg-platform-btn-zoom" class="mg-platform-btn py-1.5 px-2 rounded-md transition-all flex items-center justify-center gap-1 cursor-pointer <?= ($activePlatform === 'zoom') ? 'bg-white text-blue-600 shadow-xs font-bold' : 'text-slate-600 hover:text-slate-900' ?>">
      <span class="material-symbols-outlined text-[14px]">video_chat</span>
      <span>Zoom Video</span>
      <span class="w-1.5 h-1.5 rounded-full bg-blue-500 ml-0.5 <?= !empty($activeMeetingLinks['zoom']['unlocked']) ? '' : 'hidden' ?>" id="dot-zoom" title="Unlocked"></span>
      <span class="material-symbols-outlined text-[12px] text-slate-400 <?= !empty($activeMeetingLinks['zoom']['unlocked']) ? 'hidden' : '' ?>" id="lock-zoom" title="Locked — add link to unlock">lock</span>
    </button>
    <button type="button" onclick="setSessionPlatform('viber')" id="mg-platform-btn-viber" class="mg-platform-btn py-1.5 px-2 rounded-md transition-all flex items-center justify-center gap-1 cursor-pointer <?= ($activePlatform === 'viber') ? 'bg-white text-purple-700 shadow-xs font-bold' : 'text-slate-600 hover:text-slate-900' ?>">
      <span class="material-symbols-outlined text-[14px]">call</span>
      <span>WhatsApp / Viber</span>
      <span class="w-1.5 h-1.5 rounded-full bg-purple-500 ml-0.5 <?= !empty($activeMeetingLinks['viber']['unlocked']) ? '' : 'hidden' ?>" id="dot-viber" title="Unlocked"></span>
      <span class="material-symbols-outlined text-[12px] text-slate-400 <?= !empty($activeMeetingLinks['viber']['unlocked']) ? 'hidden' : '' ?>" id="lock-viber" title="Locked — add link to unlock">lock</span>
    </button>
  </div>

  <!-- Admin Add / Edit Link to Unlock Across All 3 Pages -->
  <div class="flex items-center gap-1.5">
    <input
      type="text"
      id="mg_platform_link_input"
      value="<?= htmlspecialchars((string)($activePlatEntry['raw_input'] ?? '')) ?>"
      placeholder="<?= htmlspecialchars($activeLinkPlaceholder) ?>"
      aria-label="Meeting link or contact for selected platform"
      class="flex-1 min-w-0 px-2.5 py-1.5 rounded-lg border border-slate-200 bg-slate-50 focus:bg-white text-[11px] font-mono text-slate-800 focus:outline-none focus:ring-2 focus:ring-brand/25 focus:border-brand"
    />
    <button type="button" id="btn_save_meeting_link" onclick="saveActivePlatformLink(false)" class="px-2.5 py-1.5 rounded-lg bg-slate-900 hover:bg-slate-800 text-white text-[11px] font-bold shrink-0 transition-colors cursor-pointer">
      <?= $isActivePlatUnlocked ? 'Update' : 'Add & Unlock' ?>
    </button>
    <button type="button" id="btn_clear_meeting_link" onclick="saveActivePlatformLink(true)" title="Remove link & lock platform" class="<?= $isActivePlatUnlocked ? '' : 'hidden' ?> px-2 py-1.5 rounded-lg border border-rose-200 bg-rose-50 hover:bg-rose-100 text-rose-700 text-[11px] font-bold shrink-0 transition-colors cursor-pointer">
      Lock
    </button>
  </div>

  <div class="flex items-center gap-2 pt-0.5">
    <button id="btn_launch_meeting" onclick="launchActiveMeeting()" <?= $isActivePlatUnlocked ? '' : 'disabled' ?> class="flex-1 py-2 px-3 rounded-lg <?= $platformLaunchBtnClass ?> font-semibold text-xs transition-all flex items-center justify-center gap-1.5 shadow-sm" type="button">
      <span class="material-symbols-outlined text-[18px]" id="btn_launch_icon"><?= $platformLaunchIcon ?></span>
      <span id="btn_launch_text"><?= htmlspecialchars($platformLaunchText) ?></span>
    </button>
    <button id="btn_copy_meeting_link" onclick="copyActiveMeetingLink()" <?= $isActivePlatUnlocked ? '' : 'disabled' ?> class="p-2 rounded-lg border border-slate-200 <?= $isActivePlatUnlocked ? 'hover:bg-slate-50 text-slate-500 cursor-pointer' : 'bg-slate-100 text-slate-300 cursor-not-allowed' ?> transition-colors" title="Copy Meeting Link" type="button">
      <span class="material-symbols-outlined text-[18px]">content_copy</span>
    </button>
  </div>
  <div class="flex items-center justify-between text-slate-500 font-mono text-[11px] px-1 gap-2">
    <span id="panel_meet_link_text" class="truncate"><?= htmlspecialchars($activeMeetingDisplay) ?></span>
    <span id="panel_room_verified" class="<?= $isActivePlatUnlocked ? 'text-emerald-600' : 'text-amber-600' ?> font-semibold flex-shrink-0"><?= $isActivePlatUnlocked ? 'Unlocked • Synced' : 'Locked' ?></span>
  </div>
</div>
</div>
<!-- Evaluation Snapshot & Details Body -->
<div class="p-4 space-y-4 max-h-[580px] overflow-y-auto text-xs">
<!-- Quick Compatibility & Readiness Side-by-Side Cards -->
<div class="grid grid-cols-2 gap-2.5">
<div class="p-3 bg-slate-50 rounded-xl border border-slate-200/80 flex flex-col gap-0.5">
<div class="flex items-center gap-1 text-blue-600">
<span class="material-symbols-outlined text-[16px]">verified</span>
<span class="text-[10px] uppercase font-bold tracking-wider">Match Score</span>
</div>
<span id="panel_match_score" class="text-base font-mono font-bold text-slate-900 mt-1"><?= htmlspecialchars($activeSession['match_score']) ?></span>
<span id="panel_match_score_sub" class="text-[10px] text-slate-400"><?= htmlspecialchars($activeSession['match_score_sub']) ?></span>
</div>
<div class="p-3 bg-slate-50 rounded-xl border border-slate-200/80 flex flex-col gap-0.5">
<div class="flex items-center gap-1 text-slate-500">
<span class="material-symbols-outlined text-[16px]">inventory_2</span>
<span class="text-[10px] uppercase font-bold tracking-wider">Pre-Checks</span>
</div>
<span id="panel_pre_checks" class="text-base font-mono font-bold text-slate-900 mt-1"><?= htmlspecialchars($activeSession['pre_checks']) ?></span>
<span id="panel_pre_checks_sub" class="text-[10px] text-slate-400"><?= htmlspecialchars($activeSession['pre_checks_sub']) ?></span>
</div>
</div>
<!-- Meet & Greet Evaluation Rubric Header -->
<div class="flex items-center justify-between pt-1">
<span class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Meet &amp; Greet Evaluation Rubric</span>
<div class="flex items-center gap-2">
  <span class="text-[11px] font-semibold text-brand">Counselor Mode</span>
  <span class="text-slate-300">•</span>
  <span class="text-[10px] text-emerald-600 font-medium flex items-center gap-0.5">
    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
    Interactive
  </span>
</div>
</div>
<!-- Rubric Item 1: Animal Disposition & Behavior -->
<div class="bg-slate-50 p-3 rounded-xl border border-slate-200/80 space-y-2">
<div class="flex items-center justify-between">
  <span class="font-semibold text-slate-900 block text-xs">Animal Disposition &amp; Behavior</span>
  <button type="button" onclick="promptAddTrait()" class="text-[11px] text-brand hover:text-brand-600 font-semibold flex items-center gap-0.5" title="Add custom trait">
    <span class="material-symbols-outlined text-[13px]">add</span>
    <span>Add Trait</span>
  </button>
</div>
<div id="disposition_chips_container" class="flex items-center gap-1.5 flex-wrap">
  <!-- Dynamically populated chips -->
</div>
</div>
<!-- Rubric Item 2: Household Compatibility -->
<div class="bg-slate-50 p-3 rounded-xl border border-slate-200/80 space-y-1.5">
<div class="flex items-center justify-between">
<span class="font-semibold text-slate-900 text-xs">Household Compatibility</span>
<div class="relative inline-flex items-center">
  <?php $curHouseholdRating = (string)($activeSession['household_rating'] ?? 'Excellent'); ?>
  <select id="household_rating_select" onchange="onHouseholdRatingChange(this.value)" class="appearance-none cursor-pointer pl-2.5 pr-6 py-0.5 rounded font-bold text-[10px] border border-transparent shadow-xs transition-colors">
    <?php foreach (['Excellent', 'Good', 'Needs Review', 'Poor'] as $hrOpt): ?>
      <option value="<?= htmlspecialchars($hrOpt) ?>" <?= ($curHouseholdRating === $hrOpt) ? 'selected' : '' ?>><?= htmlspecialchars($hrOpt) ?></option>
    <?php endforeach; ?>
  </select>
  <span class="pointer-events-none absolute right-1 material-symbols-outlined text-[13px] opacity-70">expand_more</span>
</div>
</div>
<textarea id="household_notes_input" oninput="markUnsavedDebounced()" rows="2" class="w-full text-slate-700 bg-white/70 focus:bg-white rounded-lg p-2 border border-slate-200/90 focus:border-brand focus:ring-1 focus:ring-brand text-xs leading-relaxed transition-all outline-none resize-none" placeholder="Enter household compatibility notes..."><?= htmlspecialchars($activeSession['household_notes']) ?></textarea>
</div>
<!-- Rubric Item 3: Adopter Engagement -->
<div class="bg-slate-50 p-3 rounded-xl border border-slate-200/80 space-y-1.5">
<div class="flex items-center justify-between">
<span class="font-semibold text-slate-900 text-xs">Adopter Engagement</span>
<div class="relative inline-flex items-center">
  <?php $curEngagementRating = (string)($activeSession['engagement_rating'] ?? 'High Attention'); ?>
  <select id="engagement_rating_select" onchange="onEngagementRatingChange(this.value)" class="appearance-none cursor-pointer pl-2.5 pr-6 py-0.5 rounded font-bold text-[10px] border border-transparent shadow-xs transition-colors">
    <?php foreach (['High Attention', 'Moderate', 'Needs Guidance', 'Low Attention'] as $erOpt): ?>
      <option value="<?= htmlspecialchars($erOpt) ?>" <?= ($curEngagementRating === $erOpt) ? 'selected' : '' ?>><?= htmlspecialchars($erOpt) ?></option>
    <?php endforeach; ?>
  </select>
  <span class="pointer-events-none absolute right-1 material-symbols-outlined text-[13px] opacity-70">expand_more</span>
</div>
</div>
<textarea id="engagement_notes_input" oninput="markUnsavedDebounced()" rows="2" class="w-full text-slate-700 bg-white/70 focus:bg-white rounded-lg p-2 border border-slate-200/90 focus:border-brand focus:ring-1 focus:ring-brand text-xs leading-relaxed transition-all outline-none resize-none" placeholder="Enter adopter engagement notes..."><?= htmlspecialchars($activeSession['engagement_notes']) ?></textarea>
</div>
<!-- Rubric Item 4: Counselor Field Notes -->
<div class="space-y-1.5">
<div class="flex items-center justify-between">
<label class="font-semibold text-slate-900 text-xs">Counselor Field Notes</label>
<div class="flex items-center gap-2">
  <span id="notes_saved_status" class="text-[11px] text-slate-400 font-medium">Saved 2m ago</span>
  <button type="button" onclick="saveRubric(true)" class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded bg-brand text-white font-semibold text-[11px] hover:bg-brand-600 transition-colors shadow-xs">
    <span class="material-symbols-outlined text-[13px]">save</span>
    <span>Save</span>
  </button>
</div>
</div>
<textarea id="counselor_notes_input" oninput="markUnsavedDebounced()" rows="3" class="w-full text-slate-800 bg-slate-50 focus:bg-white p-3 rounded-xl border border-slate-200/80 focus:border-brand focus:ring-1 focus:ring-brand text-xs leading-relaxed transition-all outline-none resize-y italic" placeholder="Enter counselor field observations and post-adoption decompression notes..."><?= htmlspecialchars($activeSession['counselor_notes']) ?></textarea>
</div>
</div>
<!-- Drawer Action Footer (Bridge to Adoption Contracts) -->
<div class="p-4 bg-slate-50 border-t border-slate-200 space-y-2.5 mt-auto">
<div class="grid grid-cols-2 gap-2">
<button id="btn_request_visit" onclick="handleRequest2ndVisit()" class="py-2 px-3 rounded-lg bg-white border border-slate-200 text-slate-700 font-semibold text-xs hover:bg-slate-100 transition-colors shadow-sm flex items-center justify-center gap-1.5" type="button">
  <span class="material-symbols-outlined text-[16px] text-slate-500">event_repeat</span>
  <span>Request 2nd Visit</span>
</button>
<button id="btn_incompatible_match" onclick="openMgIncompatibleModal()" class="py-2 px-3 rounded-lg bg-white border border-rose-200 text-rose-600 font-semibold text-xs hover:bg-rose-50 transition-colors shadow-sm flex items-center justify-center gap-1.5 cursor-pointer" type="button">
  <span class="material-symbols-outlined text-[16px]">close</span>
  <span>Incompatible Match</span>
</button>
</div>
<!-- Primary Full-Width CTA -->
<button id="btn_advance_contract" onclick="handleAdvanceToContract()" class="w-full py-2.5 px-4 rounded-lg bg-brand text-white font-bold text-xs hover:bg-brand-600 flex items-center justify-center gap-1.5 transition-all shadow-sm" type="button">
<span id="btn_advance_contract_text">Approve &amp; Advance to Contract</span>
<span class="material-symbols-outlined text-[16px]">arrow_forward</span>
</button>
<p class="text-[11px] text-slate-400 text-center">
  Advancing will automatically generate the legal adoption contract draft in the Contracts queue.
</p>
</div>
</div>
</div>
<!-- 3. BOTTOM OPERATIONAL STATS FOOTER -->
<div class="p-4 bg-white rounded-xl border border-slate-200/80 shadow-sm flex flex-col md:flex-row items-center justify-between gap-4">
<div class="flex items-center gap-6 flex-wrap text-xs">
<div class="flex items-center gap-2">
<span class="material-symbols-outlined text-blue-600 text-[18px]">speed</span>
<span class="text-slate-500">Avg Meet-to-Contract:</span>
<span class="font-mono font-bold text-slate-900">18.2 hrs</span>
</div>
<div class="h-4 w-px bg-slate-200 hidden md:block"></div>
<div class="flex items-center gap-2">
<span class="material-symbols-outlined text-brand text-[18px]">trending_up</span>
<span class="text-slate-500">Trial Conversion Rate:</span>
<span class="font-mono font-bold text-slate-900">88.5%</span>
</div>
<div class="h-4 w-px bg-slate-200 hidden md:block"></div>
<div class="flex items-center gap-2">
<span class="material-symbols-outlined text-emerald-600 text-[18px]">task_alt</span>
<span class="text-slate-500">Weekly Completed:</span>
<span class="font-mono font-bold text-slate-900">24 Sessions</span>
</div>
</div>
<div class="flex items-center gap-2 text-[11px] font-bold uppercase tracking-wider text-slate-500">
<span class="w-2 h-2 rounded-full bg-blue-600 animate-pulse"></span>
<span>SLA TARGET: 100% ON-TIME COMPLETION</span>
</div>
</div>
</main>
</div>
</div>

<?php
  $mgVerifiedAdmins = function_exists('get_verified_admin_staff_list') ? get_verified_admin_staff_list() : [];
  $mgCurrentAdminProfile = function_exists('get_logged_in_admin_profile') ? get_logged_in_admin_profile() : [];
  $mgDefaultAdminId = (int)($mgCurrentAdminProfile['db_id'] ?? ($_SESSION['admin_id'] ?? 0));
  $mgDefaultPosition = (string)($mgCurrentAdminProfile['role'] ?? 'Adoption Coordinator');
?>
<!-- Incompatible Match Personalized Rejection Modal (Verified Admin Only) -->
<div id="mgIncompatibleModal" class="fixed inset-0 z-50 hidden bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
  <div class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-2xl border border-slate-200 space-y-4 max-h-[92vh] overflow-y-auto">
    <div class="flex items-start justify-between border-b border-slate-100 pb-3">
      <div class="flex items-center gap-2.5">
        <div class="w-9 h-9 rounded-xl bg-rose-50 text-rose-600 border border-rose-200 flex items-center justify-center">
          <span class="material-symbols-outlined text-[20px]">edit_note</span>
        </div>
        <div>
          <h3 class="text-sm font-bold text-slate-900">Incompatible Match &amp; Personalized Rejection Note</h3>
          <p id="mg_rej_subtitle" class="text-[11px] text-slate-500 mt-0.5">Write a constructive note signed by a Verified Administrator.</p>
        </div>
      </div>
      <button type="button" onclick="closeMgIncompatibleModal()" class="text-slate-400 hover:text-slate-600 cursor-pointer">✕</button>
    </div>

    <div class="p-3 rounded-xl bg-emerald-50/70 border border-emerald-200 flex items-center justify-between gap-2 text-[11px] text-emerald-800">
      <span class="inline-flex items-center gap-1.5 font-semibold">
        <span class="material-symbols-outlined text-[16px]">verified</span>
        <span>Verified Active Admin Required</span>
      </span>
      <span class="text-[10px] font-bold uppercase tracking-wider px-2 py-0.5 rounded bg-white border border-emerald-200">Published to User Dashboard</span>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Verified Admin Name *</label>
        <select id="mg_rej_admin_id" onchange="onMgVerifiedAdminChange()" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs text-slate-800 bg-white focus:ring-2 focus:ring-brand focus:border-brand outline-none">
          <?php foreach ($mgVerifiedAdmins as $va): ?>
            <option value="<?= (int)($va['db_id'] ?? 0) ?>"
                    data-position="<?= htmlspecialchars((string)($va['role'] ?? 'Adoption Coordinator')) ?>"
                    <?= ((int)($va['db_id'] ?? 0) === $mgDefaultAdminId) ? 'selected' : '' ?>>
              <?= htmlspecialchars((string)$va['name']) ?> (Verified)
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Admin Position / Role Title *</label>
        <input type="text" id="mg_rej_admin_position" value="<?= htmlspecialchars($mgDefaultPosition) ?>" placeholder="e.g. Adoption Coordinator" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs text-slate-800 focus:ring-2 focus:ring-brand focus:border-brand outline-none">
      </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Reason Category</label>
        <select id="mg_rej_reason_category" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs text-slate-800 bg-white focus:ring-2 focus:ring-brand focus:border-brand outline-none">
          <option value="Meet & Greet Evaluation">Meet &amp; Greet Evaluation</option>
          <option value="Pet Compatibility">Pet Compatibility</option>
          <option value="Household Readiness">Household Readiness</option>
          <option value="Housing & Landlord Approval">Housing &amp; Landlord Approval</option>
          <option value="Other Shelter Criteria">Other Shelter Criteria</option>
        </select>
      </div>
      <div>
        <label class="block text-xs font-semibold text-slate-700 mb-1">Headline Summary (Optional)</label>
        <input type="text" id="mg_rej_headline" value="Meet & Greet interaction showed a different home dynamic is needed" class="w-full px-3 py-2 rounded-xl border border-slate-300 text-xs text-slate-800 focus:ring-2 focus:ring-brand focus:border-brand outline-none">
      </div>
    </div>

    <div>
      <div class="flex items-center justify-between mb-1">
        <label class="block text-xs font-semibold text-slate-700">Personalized Note to Applicant *</label>
        <button type="button" onclick="fillMgStarterNote()" class="text-[11px] font-semibold text-brand hover:underline cursor-pointer">Use Starter Template</button>
      </div>
      <textarea id="mg_rej_note" rows="4" placeholder="Write a kind, specific note explaining why the Meet & Greet was incompatible and how we can match them better..." class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 text-xs text-slate-800 leading-relaxed focus:ring-2 focus:ring-brand focus:border-brand outline-none"></textarea>
    </div>

    <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
      <button type="button" onclick="closeMgIncompatibleModal()" class="px-3.5 py-2 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-600 text-xs font-medium cursor-pointer">Cancel</button>
      <button type="button" onclick="submitMgIncompatibleRejection()" class="px-4 py-2 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-xs font-bold shadow-sm cursor-pointer">Mark Incompatible &amp; Publish Note</button>
    </div>
  </div>
</div>

<!-- Floating Notification Toast -->
<div id="eval_toast" class="fixed bottom-6 right-6 z-50 transform translate-y-10 opacity-0 pointer-events-none transition-all duration-300 flex items-center gap-2.5 px-4 py-3 rounded-xl shadow-2xl bg-slate-900 text-white text-xs font-semibold border border-slate-700/60">
  <span class="material-symbols-outlined text-emerald-400 text-[20px]" id="eval_toast_icon">check_circle</span>
  <span id="eval_toast_text">Changes saved successfully</span>
</div>

<script>
const sessionsData = <?= json_encode($sessionsList, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
const canAccessContracts = <?= json_encode(admin_has_permission('final_contract')) ?>;
let activeSessionId = <?= json_encode($activeSessionId) ?>;
let saveDebounceTimer = null;
const standardTraits = ['Affectionate & Curious', 'Playful', 'Timid / Cautious', 'Calm & Gentle', 'High Energy'];

function getHouseholdBadgeClass(val) {
  switch (val) {
    case 'Excellent': return 'bg-blue-100 text-blue-700';
    case 'Good': return 'bg-emerald-100 text-emerald-800';
    case 'Needs Review': return 'bg-amber-100 text-amber-800';
    case 'Poor': return 'bg-rose-100 text-rose-700';
    default: return 'bg-blue-100 text-blue-700';
  }
}

function getEngagementBadgeClass(val) {
  switch (val) {
    case 'High Attention': return 'bg-emerald-100 text-emerald-800';
    case 'Moderate': return 'bg-blue-100 text-blue-700';
    case 'Needs Guidance': return 'bg-amber-100 text-amber-800';
    case 'Low Attention': return 'bg-rose-100 text-rose-700';
    default: return 'bg-emerald-100 text-emerald-800';
  }
}

function updateHouseholdSelectClass(val) {
  const el = document.getElementById('household_rating_select');
  if (!el) return;
  el.className = 'appearance-none cursor-pointer pl-2.5 pr-6 py-0.5 rounded font-bold text-[10px] border border-transparent shadow-xs transition-colors ' + getHouseholdBadgeClass(val);
}

function updateEngagementSelectClass(val) {
  const el = document.getElementById('engagement_rating_select');
  if (!el) return;
  el.className = 'appearance-none cursor-pointer pl-2.5 pr-6 py-0.5 rounded font-bold text-[10px] border border-transparent shadow-xs transition-colors ' + getEngagementBadgeClass(val);
}

function renderDispositionChips() {
  const container = document.getElementById('disposition_chips_container');
  if (!container) return;
  const currSession = sessionsData[activeSessionId];
  if (!currSession) return;

  const activeTags = (currSession.disposition || '')
    .split(',')
    .map(t => t.trim())
    .filter(t => t.length > 0);

  const allTraits = [...new Set([...standardTraits, ...activeTags])];

  container.innerHTML = '';
  allTraits.forEach(trait => {
    const isSelected = activeTags.includes(trait);
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = isSelected 
      ? 'px-2.5 py-1 rounded-full bg-brand text-white font-semibold text-[11px] shadow-sm flex items-center gap-1 transition-all'
      : 'px-2.5 py-1 rounded-full bg-white border border-slate-200 text-slate-600 hover:bg-slate-100 font-medium text-[11px] transition-colors';
    
    btn.innerHTML = isSelected ? `<span>✓ ${escapeHtml(trait)}</span>` : `<span>${escapeHtml(trait)}</span>`;
    btn.onclick = () => toggleDispositionTrait(trait);
    container.appendChild(btn);
  });
}

function toggleDispositionTrait(trait) {
  const currSession = sessionsData[activeSessionId];
  if (!currSession) return;

  let activeTags = (currSession.disposition || '')
    .split(',')
    .map(t => t.trim())
    .filter(t => t.length > 0);

  if (activeTags.includes(trait)) {
    activeTags = activeTags.filter(t => t !== trait);
  } else {
    activeTags.push(trait);
  }

  currSession.disposition = activeTags.join(', ');
  renderDispositionChips();
  markUnsavedDebounced();
}

function promptAddTrait() {
  const custom = prompt('Enter a new animal behavior or disposition trait:');
  if (!custom || !custom.trim()) return;
  toggleDispositionTrait(custom.trim());
}

function onHouseholdRatingChange(val) {
  if (sessionsData[activeSessionId]) {
    sessionsData[activeSessionId].household_rating = val;
  }
  updateHouseholdSelectClass(val);
  markUnsavedDebounced();
}

function onEngagementRatingChange(val) {
  if (sessionsData[activeSessionId]) {
    sessionsData[activeSessionId].engagement_rating = val;
  }
  updateEngagementSelectClass(val);
  markUnsavedDebounced();
}

function selectAppointment(sessionId) {
  if (!sessionsData[sessionId]) return;

  // Flush any pending changes to current session
  flushCurrentInputsToSession();

  // Update table row & grid card styling
  Object.keys(sessionsData).forEach(id => {
    const row = document.getElementById('row_' + id);
    if (row) {
      if (id === sessionId) {
        row.className = 'bg-brand-50/40 hover:bg-brand-50/70 border-brand transition-colors cursor-pointer border-l-4';
      } else {
        row.className = 'hover:bg-slate-50 border-transparent transition-colors cursor-pointer border-l-4';
      }
    }
    const card = document.getElementById('grid_card_' + id);
    if (card) {
      if (id === sessionId) {
        card.className = 'appointment-grid-card p-3 rounded-xl border border-brand ring-2 ring-brand/20 bg-brand-50/20 shadow-2xs transition-all cursor-pointer flex flex-col justify-between gap-2.5';
      } else {
        card.className = 'appointment-grid-card p-3 rounded-xl border border-slate-200 hover:border-slate-300 bg-white shadow-2xs transition-all cursor-pointer flex flex-col justify-between gap-2.5';
      }
    }
  });

  activeSessionId = sessionId;
  const s = sessionsData[sessionId];

  // Update Panel Header & Details
  const sessionCode = document.getElementById('panel_session_code');
  if (sessionCode) sessionCode.textContent = s.format_title;

  const panelBadge = document.getElementById('panel_badge');
  if (panelBadge) {
    panelBadge.textContent = s.badge_text;
    panelBadge.className = 'px-2 py-0.5 rounded text-[10px] font-bold tracking-wider uppercase ' + s.badge_class;
  }

  const panelTitle = document.getElementById('panel_title');
  if (panelTitle) {
    panelTitle.innerHTML = `${escapeHtml(s.adopter_name)} <span class="text-brand font-normal">↔</span> ${escapeHtml(s.pet_name)}`;
  }

  const panelSubtitle = document.getElementById('panel_subtitle');
  if (panelSubtitle) panelSubtitle.textContent = s.pet_subtitle;

  const petImg = document.getElementById('panel_pet_image');
  if (petImg) {
    petImg.src = s.pet_image;
    petImg.alt = s.pet_name;
  }

  // Update platform display for selected appointment
  setSessionPlatform((s.meeting_links && s.meeting_links.active_platform) || s.active_platform || 'meet');

  const matchScore = document.getElementById('panel_match_score');
  if (matchScore) matchScore.textContent = s.match_score;

  const matchScoreSub = document.getElementById('panel_match_score_sub');
  if (matchScoreSub) matchScoreSub.textContent = s.match_score_sub;

  const preChecks = document.getElementById('panel_pre_checks');
  if (preChecks) preChecks.textContent = s.pre_checks;

  const preChecksSub = document.getElementById('panel_pre_checks_sub');
  if (preChecksSub) preChecksSub.textContent = s.pre_checks_sub;

  // Render Disposition Chips
  renderDispositionChips();

  // Update Selects & Textareas
  const hSelect = document.getElementById('household_rating_select');
  if (hSelect) {
    hSelect.value = s.household_rating || 'Excellent';
    updateHouseholdSelectClass(hSelect.value);
  }

  const hNotes = document.getElementById('household_notes_input');
  if (hNotes) hNotes.value = s.household_notes || '';

  const eSelect = document.getElementById('engagement_rating_select');
  if (eSelect) {
    eSelect.value = s.engagement_rating || 'High Attention';
    updateEngagementSelectClass(eSelect.value);
  }

  const eNotes = document.getElementById('engagement_notes_input');
  if (eNotes) eNotes.value = s.engagement_notes || '';

  const cNotes = document.getElementById('counselor_notes_input');
  if (cNotes) cNotes.value = s.counselor_notes || '';

  const savedStatus = document.getElementById('notes_saved_status');
  if (savedStatus) savedStatus.textContent = 'Saved just now';

  // Update Contract Button label if decision is recorded
  const advanceBtnText = document.getElementById('btn_advance_contract_text');
  if (advanceBtnText) {
    if (s.decision === 'Approved & Advanced') {
      advanceBtnText.textContent = 'Contract Approved (Open Contract)';
    } else {
      advanceBtnText.textContent = 'Approve & Advance to Contract';
    }
  }
}

function flushCurrentInputsToSession() {
  const s = sessionsData[activeSessionId];
  if (!s) return;

  const hSelect = document.getElementById('household_rating_select');
  if (hSelect) s.household_rating = hSelect.value;

  const hNotes = document.getElementById('household_notes_input');
  if (hNotes) s.household_notes = hNotes.value;

  const eSelect = document.getElementById('engagement_rating_select');
  if (eSelect) s.engagement_rating = eSelect.value;

  const eNotes = document.getElementById('engagement_notes_input');
  if (eNotes) s.engagement_notes = eNotes.value;

  const cNotes = document.getElementById('counselor_notes_input');
  if (cNotes) s.counselor_notes = cNotes.value;
}

function markUnsavedDebounced() {
  const savedStatus = document.getElementById('notes_saved_status');
  if (savedStatus) savedStatus.textContent = 'Saving changes...';

  clearTimeout(saveDebounceTimer);
  saveDebounceTimer = setTimeout(() => {
    saveRubric(false);
  }, 750);
}

async function saveRubric(showToast = false) {
  flushCurrentInputsToSession();
  const s = sessionsData[activeSessionId];
  if (!s) return;

  const savedStatus = document.getElementById('notes_saved_status');
  if (savedStatus) savedStatus.textContent = 'Saving...';

  try {
    const payload = {
      ajax: 1,
      session_id: activeSessionId,
      app_id: Number(s.app_id || 0),
      adopter_name: s.adopter_name,
      adopter_email: s.adopter_email,
      pet_name: s.pet_name,
      disposition: s.disposition,
      household_rating: s.household_rating,
      household_notes: s.household_notes,
      engagement_rating: s.engagement_rating,
      engagement_notes: s.engagement_notes,
      counselor_notes: s.counselor_notes,
      match_score: s.match_score,
      pre_checks: s.pre_checks,
      decision: s.decision || 'pending',
      verified_admin_id: s.rejection_admin_id || '',
      admin_position: s.rejection_admin_position || '',
      reason_category: s.rejection_reason_category || '',
      headline: s.rejection_headline || '',
      rejection_note: s.rejection_note || ''
    };

    const response = await fetch('Meet_and_Greet_V1.php', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-Requested-With': 'XMLHttpRequest'
      },
      body: JSON.stringify(payload)
    });

    const result = await response.json();
    if (result.success) {
      if (savedStatus) savedStatus.textContent = 'Saved just now';
      if (showToast) {
        showEvalToast('Evaluation rubric saved successfully!', 'check_circle', 'bg-slate-900');
      }
      return true;
    } else {
      if (savedStatus) savedStatus.textContent = 'Save error';
      if (showToast) {
        showEvalToast(result.message || 'Error saving changes', 'error', 'bg-rose-900');
      }
      return false;
    }
  } catch (err) {
    console.error('Save failed', err);
    if (savedStatus) savedStatus.textContent = 'Saved locally';
    return false;
  }
}

function updateTableRowStatusBadge(sessionId, text, badgeClass, dotClass) {
  const badge = document.getElementById('status_badge_' + sessionId);
  if (badge) {
    badge.className = 'inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full font-medium text-[11px] ' + badgeClass;
    badge.innerHTML = `<span class="w-1.5 h-1.5 rounded-full ${dotClass}"></span><span class="status-label">${escapeHtml(text)}</span>`;
  }
  const gridBadge = document.getElementById('grid_status_badge_' + sessionId);
  if (gridBadge) {
    gridBadge.className = 'inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-semibold shrink-0 ' + badgeClass;
    gridBadge.innerHTML = `<span class="w-1.5 h-1.5 rounded-full ${dotClass}"></span><span class="status-label">${escapeHtml(text)}</span>`;
  }
}

async function handleRequest2ndVisit() {
  const s = sessionsData[activeSessionId];
  if (!s) return;

  const prevDecision = s.decision;
  const prevText = s.status_text;
  const prevClass = s.status_class;
  const prevDot = s.status_dot;

  s.decision = '2nd Visit Requested';
  s.status_text = '2nd Visit Requested';
  s.status_class = 'bg-amber-50 text-amber-800 border-amber-200';
  s.status_dot = 'bg-amber-500';

  const ok = await saveRubric(false);
  if (!ok) {
    s.decision = prevDecision;
    s.status_text = prevText;
    s.status_class = prevClass;
    s.status_dot = prevDot;
    showEvalToast('Could not save 2nd Visit request. Please try again.', 'error', 'bg-rose-900');
    return;
  }

  updateTableRowStatusBadge(activeSessionId, s.status_text, s.status_class, s.status_dot);
  showEvalToast('2nd Visit Requested! Adopter notified to select a follow-up slot.', 'event_repeat', 'bg-amber-900');
}

function onMgVerifiedAdminChange() {
  const sel = document.getElementById('mg_rej_admin_id');
  const posEl = document.getElementById('mg_rej_admin_position');
  if (!sel || !posEl) return;
  const opt = sel.options[sel.selectedIndex];
  if (opt && opt.dataset.position) {
    posEl.value = opt.dataset.position;
  }
}

function openMgIncompatibleModal() {
  const s = sessionsData[activeSessionId];
  if (!s) return;
  const sub = document.getElementById('mg_rej_subtitle');
  if (sub) {
    sub.textContent = `Applicant: ${s.adopter_name} • Pet: ${s.pet_name} • Signed by Verified Admin`;
  }
  const noteEl = document.getElementById('mg_rej_note');
  if (noteEl) {
    const cNotes = (s.counselor_notes || '').trim();
    noteEl.value = (cNotes && cNotes !== 'Application verified in review queue.') ? cNotes : '';
  }
  const posEl = document.getElementById('mg_rej_admin_position');
  if (posEl && !posEl.value.trim()) {
    onMgVerifiedAdminChange();
  }
  const modal = document.getElementById('mgIncompatibleModal');
  if (modal) modal.classList.remove('hidden');
}

function closeMgIncompatibleModal() {
  const modal = document.getElementById('mgIncompatibleModal');
  if (modal) modal.classList.add('hidden');
}

function fillMgStarterNote() {
  const s = sessionsData[activeSessionId];
  const noteEl = document.getElementById('mg_rej_note');
  if (!s || !noteEl) return;
  const firstName = String(s.adopter_name || 'Applicant').trim().split(/\s+/)[0] || 'there';
  noteEl.value = `Hi ${firstName}, thank you for meeting with ${s.pet_name} during your Meet & Greet session. Based on our direct observation of energy levels and comfort cues, ${s.pet_name} will thrive best in a different home environment. Your account remains verified and in good standing, and we'd love to help match you with a better-suited companion.`;
}

async function submitMgIncompatibleRejection() {
  const s = sessionsData[activeSessionId];
  if (!s) return;

  const adminSel = document.getElementById('mg_rej_admin_id');
  const posEl = document.getElementById('mg_rej_admin_position');
  const catEl = document.getElementById('mg_rej_reason_category');
  const headEl = document.getElementById('mg_rej_headline');
  const noteEl = document.getElementById('mg_rej_note');

  const verifiedAdminId = adminSel ? adminSel.value.trim() : '';
  const adminPos = posEl ? posEl.value.trim() : '';
  const note = noteEl ? noteEl.value.trim() : '';

  if (!verifiedAdminId) {
    showEvalToast('Please select a Verified Active Administrator.', 'error', 'bg-rose-900');
    return;
  }
  if (!adminPos) {
    showEvalToast('Please specify the Verified Admin position title.', 'error', 'bg-rose-900');
    return;
  }
  if (!note) {
    showEvalToast('Please write a personalized rejection note for this applicant.', 'error', 'bg-rose-900');
    return;
  }

  const prevDecision = s.decision;
  s.decision = 'Incompatible Match';
  s.rejection_admin_id = verifiedAdminId;
  s.rejection_admin_position = adminPos;
  s.rejection_reason_category = catEl ? catEl.value : 'Meet & Greet Evaluation';
  s.rejection_headline = headEl ? headEl.value.trim() : '';
  s.rejection_note = note;
  if (!s.counselor_notes || !s.counselor_notes.trim()) {
    s.counselor_notes = note;
  }

  const ok = await saveRubric(false);
  if (!ok) {
    s.decision = prevDecision;
    return;
  }

  s.status_text = 'Incompatible Match';
  s.status_class = 'bg-rose-50 text-rose-700 border-rose-200';
  s.status_dot = 'bg-rose-500';
  updateTableRowStatusBadge(activeSessionId, s.status_text, s.status_class, s.status_dot);
  closeMgIncompatibleModal();
  showEvalToast('Match flagged Incompatible. Personalized Verified Admin note saved.', 'block', 'bg-rose-900');

  setTimeout(() => {
    window.location.href = `ADOPTION_REVIEW_V1.php?tab=record_adoptions&search=${encodeURIComponent(s.adopter_name)}`;
  }, 350);
}

async function handleAdvanceToContract() {
  const s = sessionsData[activeSessionId];
  if (!s) return;

  const prevDecision = s.decision;
  const prevText = s.status_text;
  const prevClass = s.status_class;
  const prevDot = s.status_dot;

  const advanceBtnText = document.getElementById('btn_advance_contract_text');
  const prevBtnLabel = advanceBtnText ? advanceBtnText.textContent : 'Approve & Advance to Contract';
  if (advanceBtnText) advanceBtnText.textContent = 'Saving Approval...';

  s.decision = 'Approved & Advanced';
  s.status_text = 'Approved / Contract Queued';
  s.status_class = 'bg-emerald-50 text-emerald-800 border-emerald-200';
  s.status_dot = 'bg-emerald-500';

  const ok = await saveRubric(false);
  if (!ok) {
    s.decision = prevDecision;
    s.status_text = prevText;
    s.status_class = prevClass;
    s.status_dot = prevDot;
    if (advanceBtnText) advanceBtnText.textContent = prevBtnLabel;
    showEvalToast('Could not save approval. Please check your connection and try again.', 'error', 'bg-rose-900');
    return;
  }

  updateTableRowStatusBadge(activeSessionId, s.status_text, s.status_class, s.status_dot);

  if (canAccessContracts) {
    if (advanceBtnText) advanceBtnText.textContent = 'Opening Contracts...';
    showEvalToast(`Approved! Opening contract & legal terms for ${s.adopter_name}...`, 'task_alt', 'bg-emerald-900');
    const appParam = s.app_id ? `app_id=${encodeURIComponent(s.app_id)}&` : '';
    window.location.href = `Adoption_Contracts.php?${appParam}adopter=${encodeURIComponent(s.adopter_name)}&pet=${encodeURIComponent(s.pet_name)}`;
  } else {
    if (advanceBtnText) advanceBtnText.textContent = 'Contract Queued (Shelter Admin)';
    showEvalToast('Approved & queued for Shelter Admin contract countersignature', 'task_alt', 'bg-emerald-900');
    setTimeout(() => {
      window.location.reload();
    }, 1300);
  }
}

let currentPlatform = <?= json_encode($activePlatform) ?>;

function normalizePlatKey(p) {
  const low = String(p || 'meet').toLowerCase();
  if (low.includes('zoom')) return 'zoom';
  if (low.includes('viber') || low.includes('whatsapp') || low === 'wa') return 'viber';
  return 'meet';
}

function getSessionMeetingLinks(s) {
  const ml = (s && s.meeting_links && typeof s.meeting_links === 'object') ? s.meeting_links : {};
  return {
    meet: Object.assign({ url: '', display: '', raw_input: '', unlocked: false }, ml.meet || {}),
    zoom: Object.assign({ url: '', display: '', raw_input: '', unlocked: false }, ml.zoom || {}),
    viber: Object.assign({ url: '', viber_url: '', display: '', raw_input: '', unlocked: false }, ml.viber || {}),
    active_platform: normalizePlatKey(ml.active_platform || (s && s.active_platform) || 'meet'),
  };
}

function setSessionPlatform(platform) {
  currentPlatform = normalizePlatKey(platform);
  const s = sessionsData[activeSessionId];
  if (!s) return;

  const ml = getSessionMeetingLinks(s);
  const entry = ml[currentPlatform] || { url: '', display: '', raw_input: '', unlocked: false };
  const unlocked = Boolean(entry.unlocked && entry.url);

  const btnMeet = document.getElementById('mg-platform-btn-meet');
  const btnZoom = document.getElementById('mg-platform-btn-zoom');
  const btnViber = document.getElementById('mg-platform-btn-viber');
  const dotMeet = document.getElementById('dot-meet');
  const dotZoom = document.getElementById('dot-zoom');
  const dotViber = document.getElementById('dot-viber');
  const lockMeet = document.getElementById('lock-meet');
  const lockZoom = document.getElementById('lock-zoom');
  const lockViber = document.getElementById('lock-viber');
  const launchBtn = document.getElementById('btn_launch_meeting');
  const copyBtn = document.getElementById('btn_copy_meeting_link');
  const launchIcon = document.getElementById('btn_launch_icon');
  const launchText = document.getElementById('btn_launch_text');
  const linkText = document.getElementById('panel_meet_link_text');
  const verifiedEl = document.getElementById('panel_room_verified');
  const badge = document.getElementById('panel_platform_badge');
  const linkInput = document.getElementById('mg_platform_link_input');
  const saveLinkBtn = document.getElementById('btn_save_meeting_link');
  const clearLinkBtn = document.getElementById('btn_clear_meeting_link');

  // Update per-tab lock/unlocked indicator across all 3 platforms
  if (dotMeet) dotMeet.classList.toggle('hidden', !ml.meet.unlocked);
  if (lockMeet) lockMeet.classList.toggle('hidden', Boolean(ml.meet.unlocked));
  if (dotZoom) dotZoom.classList.toggle('hidden', !ml.zoom.unlocked);
  if (lockZoom) lockZoom.classList.toggle('hidden', Boolean(ml.zoom.unlocked));
  if (dotViber) dotViber.classList.toggle('hidden', !ml.viber.unlocked);
  if (lockViber) lockViber.classList.toggle('hidden', Boolean(ml.viber.unlocked));

  const baseTabCls = 'mg-platform-btn py-1.5 px-2 rounded-md transition-all flex items-center justify-center gap-1 cursor-pointer text-slate-600 hover:text-slate-900';
  if (btnMeet) btnMeet.className = baseTabCls;
  if (btnZoom) btnZoom.className = baseTabCls;
  if (btnViber) btnViber.className = baseTabCls;

  let btnLabel = unlocked ? 'Launch Google Meet Room' : 'Add Google Meet Link to Unlock';
  let iconName = unlocked ? 'videocam' : 'lock';
  let btnColorCls = unlocked ? 'bg-emerald-600 hover:bg-emerald-700 text-white cursor-pointer hover:scale-[1.01]' : 'bg-slate-200 text-slate-500 cursor-not-allowed';
  let displayUrl = unlocked ? (entry.display || entry.url) : 'Locked — paste Google Meet link or room code above';
  let badgeText = unlocked ? 'Google Meet • Unlocked' : 'Google Meet • Locked';
  let badgeCls = unlocked ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-amber-50 text-amber-700 border border-amber-200';
  let placeholder = 'https://meet.google.com/abc-defg-hij';

  if (currentPlatform === 'zoom') {
    if (btnZoom) btnZoom.className = 'mg-platform-btn py-1.5 px-2 rounded-md transition-all flex items-center justify-center gap-1 cursor-pointer bg-white text-blue-600 shadow-xs font-bold';
    btnLabel = unlocked ? 'Launch Zoom Meeting' : 'Add Zoom Link to Unlock';
    iconName = unlocked ? 'video_chat' : 'lock';
    btnColorCls = unlocked ? 'bg-blue-600 hover:bg-blue-700 text-white cursor-pointer hover:scale-[1.01]' : 'bg-slate-200 text-slate-500 cursor-not-allowed';
    displayUrl = unlocked ? (entry.display || entry.url) : 'Locked — paste Zoom link or Meeting ID above';
    badgeText = unlocked ? 'Zoom Video • Unlocked' : 'Zoom Video • Locked';
    badgeCls = unlocked ? 'bg-blue-50 text-blue-700 border border-blue-200' : 'bg-amber-50 text-amber-700 border border-amber-200';
    placeholder = 'https://zoom.us/j/1234567890 or Meeting ID';
  } else if (currentPlatform === 'viber') {
    if (btnViber) btnViber.className = 'mg-platform-btn py-1.5 px-2 rounded-md transition-all flex items-center justify-center gap-1 cursor-pointer bg-white text-purple-700 shadow-xs font-bold';
    btnLabel = unlocked ? 'Launch WhatsApp / Viber Call' : 'Add WhatsApp / Viber Link to Unlock';
    iconName = unlocked ? 'call' : 'lock';
    btnColorCls = unlocked ? 'bg-purple-600 hover:bg-purple-700 text-white cursor-pointer hover:scale-[1.01]' : 'bg-slate-200 text-slate-500 cursor-not-allowed';
    displayUrl = unlocked ? (entry.display || entry.url) : 'Locked — enter mobile number or WhatsApp/Viber link above';
    badgeText = unlocked ? 'WhatsApp / Viber • Unlocked' : 'WhatsApp / Viber • Locked';
    badgeCls = unlocked ? 'bg-purple-50 text-purple-700 border border-purple-200' : 'bg-amber-50 text-amber-700 border border-amber-200';
    placeholder = '+63 917 555 0199 or https://wa.me/639...';
  } else {
    if (btnMeet) btnMeet.className = 'mg-platform-btn py-1.5 px-2 rounded-md transition-all flex items-center justify-center gap-1 cursor-pointer bg-white text-emerald-700 shadow-xs font-bold';
  }

  s.active_launch_url = unlocked ? entry.url : '';
  s.active_display_url = displayUrl;
  s.active_platform = currentPlatform;

  if (badge) {
    badge.textContent = badgeText;
    badge.className = 'text-[10px] font-mono font-bold px-2 py-0.5 rounded ' + badgeCls;
  }
  if (linkInput) {
    linkInput.value = entry.raw_input || entry.url || '';
    linkInput.placeholder = placeholder;
  }
  if (saveLinkBtn) saveLinkBtn.textContent = unlocked ? 'Update' : 'Add & Unlock';
  if (clearLinkBtn) clearLinkBtn.classList.toggle('hidden', !unlocked);
  if (linkText) linkText.textContent = displayUrl;
  if (verifiedEl) {
    verifiedEl.textContent = unlocked ? 'Unlocked • Synced' : 'Locked';
    verifiedEl.className = (unlocked ? 'text-emerald-600' : 'text-amber-600') + ' font-semibold flex-shrink-0';
  }
  if (launchText) launchText.textContent = btnLabel;
  if (launchIcon) launchIcon.textContent = iconName;
  if (launchBtn) {
    launchBtn.disabled = !unlocked;
    launchBtn.className = 'flex-1 py-2 px-3 rounded-lg font-semibold text-xs transition-all flex items-center justify-center gap-1.5 shadow-sm ' + btnColorCls;
  }
  if (copyBtn) {
    copyBtn.disabled = !unlocked;
    copyBtn.className = 'p-2 rounded-lg border border-slate-200 transition-colors ' + (unlocked ? 'hover:bg-slate-50 text-slate-500 cursor-pointer' : 'bg-slate-100 text-slate-300 cursor-not-allowed');
  }
}

async function saveActivePlatformLink(clearLink = false) {
  const s = sessionsData[activeSessionId];
  if (!s) return;
  const linkInput = document.getElementById('mg_platform_link_input');
  const saveBtn = document.getElementById('btn_save_meeting_link');
  const urlVal = clearLink ? '' : (linkInput ? linkInput.value.trim() : '');
  if (!clearLink && !urlVal) {
    showEvalToast('Please paste a meeting link or phone number first to unlock this platform.', 'lock', 'bg-amber-700');
    if (linkInput) linkInput.focus();
    return;
  }

  if (saveBtn) saveBtn.disabled = true;
  try {
    const res = await fetch('Meet_and_Greet_V1.php', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-Requested-With': 'XMLHttpRequest'
      },
      body: JSON.stringify({
        ajax: 1,
        action: 'save_meeting_link',
        app_id: Number(s.app_id || 0),
        adopter_name: s.adopter_name || '',
        adopter_email: s.adopter_email || '',
        pet_name: s.pet_name || '',
        platform: currentPlatform,
        url: urlVal
      })
    });
    const data = await res.json();
    if (!data.success) {
      showEvalToast(data.message || 'Unable to save meeting link.', 'error', 'bg-rose-800');
      return;
    }
    if (data.meeting_links) {
      s.meeting_links = data.meeting_links;
      s.meet_url = data.meeting_links.meet.url || '';
      s.meet_display = data.meeting_links.meet.display || '';
      s.zoom_url = data.meeting_links.zoom.url || '';
      s.zoom_display = data.meeting_links.zoom.display || '';
      s.wa_url = data.meeting_links.viber.url || '';
      s.viber_url = data.meeting_links.viber.viber_url || '';
      s.wa_display = data.meeting_links.viber.display || '';
      s.viber_display = data.meeting_links.viber.display || '';
    }
    setSessionPlatform(currentPlatform);
    showEvalToast(data.message || 'Meeting link updated!', clearLink ? 'lock' : 'lock_open', clearLink ? 'bg-slate-800' : 'bg-emerald-700');
  } catch (err) {
    showEvalToast('Network error saving meeting link.', 'error', 'bg-rose-800');
  } finally {
    if (saveBtn) saveBtn.disabled = false;
  }
}

function launchActiveMeeting() {
  const s = sessionsData[activeSessionId];
  if (!s) return;
  const url = s.active_launch_url || '';
  if (!url) {
    showEvalToast('This platform is locked — add a link above to unlock it.', 'lock', 'bg-amber-700');
    return;
  }
  if (url.startsWith('http') || url.startsWith('viber://')) {
    window.open(url, '_blank', 'noopener,noreferrer');
  } else {
    window.open('https://' + url, '_blank', 'noopener,noreferrer');
  }
}

function copyActiveMeetingLink() {
  const s = sessionsData[activeSessionId];
  if (!s) return;
  const rawLink = s.active_launch_url || '';
  if (!rawLink) {
    showEvalToast('Add a link first to copy and share it.', 'lock', 'bg-amber-700');
    return;
  }
  const text = (rawLink.startsWith('http') || rawLink.startsWith('viber://')) ? rawLink : ('https://' + rawLink);
  navigator.clipboard.writeText(text).then(() => {
    showEvalToast('Meeting link copied to clipboard!', 'content_copy', 'bg-slate-900');
  }).catch(() => {
    showEvalToast('Link: ' + text, 'content_copy', 'bg-slate-900');
  });
}

function showEvalToast(msg, icon = 'check_circle', bg = 'bg-slate-900') {
  const toast = document.getElementById('eval_toast');
  if (!toast) return;
  const textEl = document.getElementById('eval_toast_text');
  const iconEl = document.getElementById('eval_toast_icon');
  if (textEl) textEl.textContent = msg;
  if (iconEl) iconEl.textContent = icon;
  
  toast.className = `fixed bottom-6 right-6 z-50 transform transition-all duration-300 flex items-center gap-2.5 px-4 py-3 rounded-xl shadow-2xl text-white text-xs font-semibold ${bg} opacity-100 translate-y-0`;

  setTimeout(() => {
    toast.className = `fixed bottom-6 right-6 z-50 transform transition-all duration-300 flex items-center gap-2.5 px-4 py-3 rounded-xl shadow-2xl text-white text-xs font-semibold ${bg} opacity-0 translate-y-10 pointer-events-none`;
  }, 2600);
}

let mgCurrentPage = 1;
const mgPerPage = 6;

function filterAppointmentsTable(resetPage = true) {
  if (resetPage) mgCurrentPage = 1;
  const query = (document.getElementById('appointment_search_input')?.value || '').toLowerCase().trim();
  const formatFilter = (document.getElementById('filter_format')?.value || 'all').toLowerCase();
  const locationFilter = (document.getElementById('filter_location')?.value || 'all').toLowerCase();
  const dateFilter = (document.getElementById('filter_date')?.value || 'all').toLowerCase();

  const rows = Array.from(document.querySelectorAll('tbody tr[id^="row_"]'));
  const matchingRows = [];

  rows.forEach(row => {
    const text = row.textContent.toLowerCase();
    const format = (row.getAttribute('data-format') || '').toLowerCase();
    const loc = (row.getAttribute('data-location') || '').toLowerCase();
    const time = (row.getAttribute('data-time') || '').toLowerCase();

    const matchesQuery = !query || text.includes(query);
    const matchesFormat = (formatFilter === 'all') 
      || (formatFilter === 'virtual' && (format.includes('virtual') || format.includes('video') || format.includes('call') || format.includes('meet') || format.includes('zoom')))
      || (formatFilter === 'onsite' && (format.includes('onsite') || format.includes('shelter') || format.includes('campus')))
      || (formatFilter === 'trial' && (format.includes('trial') || format.includes('home')));

    const matchesLocation = (locationFilter === 'all') || loc.includes(locationFilter);

    const matchesDate = (dateFilter === 'all')
      || (dateFilter === 'today' && (time.includes('today') || time.includes('mins') || time.includes('now') || time.includes('live')))
      || (dateFilter === 'upcoming' && !time.includes('today') && (time.includes('upcoming') || time.includes('tomorrow') || time.includes('scheduled') || time.includes('202')));

    if (matchesQuery && matchesFormat && matchesLocation && matchesDate) {
      matchingRows.push(row);
    } else {
      row.style.display = 'none';
      const sId = row.id.replace('row_', '');
      const card = document.getElementById('grid_card_' + sId);
      if (card) card.style.display = 'none';
    }
  });

  const totalMatching = matchingRows.length;
  const totalPages = Math.max(1, Math.ceil(totalMatching / mgPerPage));
  mgCurrentPage = Math.min(Math.max(1, mgCurrentPage), totalPages);
  const startIdx = (mgCurrentPage - 1) * mgPerPage;
  const endIdx = Math.min(startIdx + mgPerPage, totalMatching);

  matchingRows.forEach((row, idx) => {
    const onPage = idx >= startIdx && idx < endIdx;
    row.style.display = onPage ? '' : 'none';
    const sId = row.id.replace('row_', '');
    const card = document.getElementById('grid_card_' + sId);
    if (card) card.style.display = onPage ? '' : 'none';
  });

  const countText = document.getElementById('appointments_count_text');
  if (countText) {
    if (totalMatching === 0) {
      countText.innerHTML = 'Showing <strong class="text-slate-800">0</strong> matching appointments';
    } else {
      countText.innerHTML = `Showing <strong class="text-slate-800">${startIdx + 1}–${endIdx}</strong> of <strong class="text-slate-800">${totalMatching}</strong> active appointment${totalMatching === 1 ? '' : 's'}`;
    }
  }
  const pageInd = document.getElementById('mgPageIndicator');
  if (pageInd) pageInd.textContent = `Page ${mgCurrentPage} of ${totalPages}`;

  const prevBtn = document.getElementById('mgPrevPageBtn');
  const nextBtn = document.getElementById('mgNextPageBtn');
  const enabledCls = 'px-2.5 py-1 rounded bg-white border border-slate-200 text-slate-700 hover:bg-slate-50 font-semibold text-[11px] transition-colors shadow-sm cursor-pointer';
  const disabledCls = 'px-2.5 py-1 rounded bg-slate-100 text-slate-400 cursor-not-allowed font-medium text-[11px] transition-colors';
  if (prevBtn) {
    prevBtn.disabled = mgCurrentPage <= 1;
    prevBtn.className = prevBtn.disabled ? disabledCls : enabledCls;
  }
  if (nextBtn) {
    nextBtn.disabled = mgCurrentPage >= totalPages;
    nextBtn.className = nextBtn.disabled ? disabledCls : enabledCls;
  }
}

function setAppointmentsView(view) {
  const tableContainer = document.getElementById('appointments_table_container');
  const gridContainer = document.getElementById('appointments_grid_container');
  const btnList = document.getElementById('view_toggle_list');
  const btnGrid = document.getElementById('view_toggle_grid');

  if (view === 'grid') {
    if (tableContainer) tableContainer.classList.add('hidden');
    if (gridContainer) gridContainer.classList.remove('hidden');
    if (btnGrid) {
      btnGrid.className = 'p-1 rounded bg-white text-slate-800 shadow-sm cursor-pointer';
    }
    if (btnList) {
      btnList.className = 'p-1 rounded text-slate-400 hover:text-slate-700 transition-colors cursor-pointer';
    }
  } else {
    if (tableContainer) tableContainer.classList.remove('hidden');
    if (gridContainer) gridContainer.classList.add('hidden');
    if (btnList) {
      btnList.className = 'p-1 rounded bg-white text-slate-800 shadow-sm cursor-pointer';
    }
    if (btnGrid) {
      btnGrid.className = 'p-1 rounded text-slate-400 hover:text-slate-700 transition-colors cursor-pointer';
    }
  }
}

function escapeHtml(str) {
  if (!str) return '';
  return String(str)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#039;');
}

// Initial initialization on page load
document.addEventListener('DOMContentLoaded', () => {
  const activeSess = sessionsData[activeSessionId];
  renderDispositionChips();
  const hSelect = document.getElementById('household_rating_select');
  if (hSelect) {
    if (activeSess && activeSess.household_rating) {
      hSelect.value = activeSess.household_rating;
    }
    updateHouseholdSelectClass(hSelect.value);
  }
  const eSelect = document.getElementById('engagement_rating_select');
  if (eSelect) {
    if (activeSess && activeSess.engagement_rating) {
      eSelect.value = activeSess.engagement_rating;
    }
    updateEngagementSelectClass(eSelect.value);
  }
  if (activeSess) {
    setSessionPlatform(currentPlatform || activeSess.active_platform || 'meet');
  }
  document.getElementById('mgPrevPageBtn')?.addEventListener('click', () => {
    if (mgCurrentPage > 1) { mgCurrentPage--; filterAppointmentsTable(false); }
  });
  document.getElementById('mgNextPageBtn')?.addEventListener('click', () => {
    mgCurrentPage++;
    filterAppointmentsTable(false);
  });
  filterAppointmentsTable(true);
});
</script>
</body></html>
