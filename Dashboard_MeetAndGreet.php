<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/adoption_flow.php';
require_once __DIR__ . '/database/db.php';

// Restore user data from database if logged in (or via Remember Me cookie)
if (empty($_SESSION['loggedInUser']) && function_exists('db_try_auto_login_remembered_user')) {
    db_try_auto_login_remembered_user();
}
$loggedInUser = trim((string)($_SESSION['loggedInUser'] ?? ''));
if ($loggedInUser === '') {
    $qs = !empty($_SERVER['QUERY_STRING']) ? ('?' . $_SERVER['QUERY_STRING']) : '';
    $_SESSION['after_login_redirect'] = 'Dashboard_MeetAndGreet.php' . $qs;
    $_SESSION['login_required_notice'] = 'Please log in or sign in to your Adoptly account to view your Meet & Greet schedule.';
    header('Location: php/log_in.php?msg=login_required');
    exit;
}
db_enforce_active_user_session('php/log_in.php');
db_restore_user_session($loggedInUser);

$userApps = db_get_user_applications($loggedInUser, false);
$requestedRef = trim((string)($_POST['app_ref'] ?? ($_GET['app'] ?? ($_SESSION['selected_app_ref'] ?? ''))));
$userApp = null;
if ($requestedRef !== '' && !empty($userApps)) {
    foreach ($userApps as $candApp) {
        if (strcasecmp((string)($candApp['reference_id'] ?? ''), $requestedRef) === 0
            || (string)($candApp['id'] ?? '') === $requestedRef) {
            $userApp = $candApp;
            break;
        }
    }
}
if (!$userApp && !empty($userApps)) {
    // On POST with explicit unrecognized ref, reject instead of modifying another application
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && !empty($_POST['app_ref'])) {
        $_SESSION['mg_flash'] = ['type' => 'error', 'text' => 'Selected application could not be verified. Please refresh and try again.'];
        header('Location: Dashboard_userProfile.php');
        exit;
    }
    $userApp = $userApps[0];
}

if (!$userApp) {
    header('Location: Dashboard_userProfile.php');
    exit;
}

$mapped = db_map_application_to_user_milestone($userApp);
$stage = (int)($mapped['stage'] ?? 0);
$decision = (string)($mapped['decision'] ?? 'pending');
$appRef = (string)($userApp['reference_id'] ?? '');
$appStatusLow = strtolower(trim((string)($userApp['status'] ?? '')));
$isFinalized = in_array($appStatusLow, ['finalized', 'adopted', 'completed'], true);

$_SESSION['selected_app_ref'] = $appRef;
$_SESSION['current_app_ref'] = $appRef;

if ($decision === 'rejected') {
    header('Location: Dashboard_Rejected.php?app=' . rawurlencode($appRef));
    exit;
}
if ($stage < 2) {
    header('Location: Dashboard_userProfile.php?app=' . rawurlencode($appRef));
    exit;
}

$viewMeetHistory = isset($_GET['view']) && strtolower(trim((string)$_GET['view'])) === 'history';
$activeSignoffReq = function_exists('db_get_signoff_request') ? db_get_signoff_request($userApp) : ['active' => false];
if (
    $stage >= 3
    && $decision === 'approved'
    && !$viewMeetHistory
    && (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET')
    && empty($_GET['download_ics'])
) {
    $destUrl = 'Dashboard_successfulApplication.php?app=' . rawurlencode($appRef);
    if (!empty($activeSignoffReq['active'])) {
        $destUrl .= '&signoff=1';
    }
    header('Location: ' . $destUrl);
    exit;
}

// Decode form_data JSON safely
$formData = [];
if (!empty($userApp['form_data'])) {
    $dec = json_decode((string)$userApp['form_data'], true);
    if (is_array($dec)) {
        $formData = $dec;
    }
}

// Handle Meet & Greet POST actions (Reschedule Slot & Preparation Checklist Persistence)
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $postAction = trim((string)($_POST['action'] ?? ''));
    $pdo = db_get_connection();

    if ($postAction === 'reschedule_slot') {
        if ($isFinalized) {
            $_SESSION['mg_flash'] = ['type' => 'error', 'text' => 'This adoption is already finalized and the Meet & Greet schedule is locked.'];
            header('Location: Dashboard_MeetAndGreet.php?app=' . rawurlencode($appRef) . '#shelter-windows');
            exit;
        }
        $chosenSlot = trim((string)($_POST['selected_slot'] ?? ''));
        if ($chosenSlot === '' || mb_strlen($chosenSlot) > 140) {
            $_SESSION['mg_flash'] = ['type' => 'error', 'text' => 'Please select a valid available date and time slot before confirming.'];
            header('Location: Dashboard_MeetAndGreet.php?app=' . rawurlencode($appRef) . '#shelter-windows');
            exit;
        }
        $formData['meet_greet_slot'] = $chosenSlot;
        $formData['meet_greet_rescheduled_at'] = date('Y-m-d H:i:s');
        $stmtUpd = $pdo->prepare("UPDATE adoption_applications SET interview_slot = :slot, form_data = :fd, updated_at = CURRENT_TIMESTAMP WHERE id = :id");
        $ok = $stmtUpd->execute([
            ':slot' => $chosenSlot,
            ':fd' => json_encode($formData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            ':id' => (int)$userApp['id'],
        ]);
        $_SESSION['mg_flash'] = $ok
            ? ['type' => 'success', 'text' => 'Meet & Greet session rescheduled to ' . $chosenSlot . '.']
            : ['type' => 'error', 'text' => 'Unable to save your new time slot right now. Please try again.'];
        header('Location: Dashboard_MeetAndGreet.php?app=' . rawurlencode($appRef) . '#shelter-windows');
        exit;
    }

    if ($postAction === 'save_checklist') {
        $checklistData = [
            'tech_check' => !empty($_POST['check_tech']),
            'quiet_room' => !empty($_POST['check_room']),
            'resident_pets' => !empty($_POST['check_pets']),
            'updated_at' => date('Y-m-d H:i:s'),
        ];
        $formData['meet_greet_checklist'] = $checklistData;
        $stmtUpd = $pdo->prepare("UPDATE adoption_applications SET form_data = :fd, updated_at = CURRENT_TIMESTAMP WHERE id = :id");
        $ok = $stmtUpd->execute([
            ':fd' => json_encode($formData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            ':id' => (int)$userApp['id'],
        ]);
        $doneCnt = (int)$checklistData['tech_check'] + (int)$checklistData['quiet_room'] + (int)$checklistData['resident_pets'];
        $_SESSION['mg_flash'] = $ok
            ? ['type' => 'success', 'text' => 'Preparation checklist updated (' . $doneCnt . ' of 3 completed).']
            : ['type' => 'error', 'text' => 'Unable to save checklist progress right now.'];
        header('Location: Dashboard_MeetAndGreet.php?app=' . rawurlencode($appRef) . '#prep-checklist');
        exit;
    }

    if ($postAction === 'log_video_checkin') {
        $deviceStatus = trim((string)($_POST['device_status'] ?? 'Camera & Audio Ready'));
        $roomCodePost = trim((string)($_POST['room_code'] ?? ''));
        $formData['meet_greet_checkin'] = [
            'checked_in_at' => date('Y-m-d H:i:s'),
            'room_code' => $roomCodePost !== '' ? $roomCodePost : ('MGT-' . strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $appRef), -4) ?: '9034')),
            'device_status' => mb_substr($deviceStatus, 0, 120),
        ];
        $stmtUpd = $pdo->prepare("UPDATE adoption_applications SET form_data = :fd, updated_at = CURRENT_TIMESTAMP WHERE id = :id");
        $ok = $stmtUpd->execute([
            ':fd' => json_encode($formData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            ':id' => (int)$userApp['id'],
        ]);
        $_SESSION['mg_flash'] = $ok
            ? ['type' => 'success', 'text' => 'Video room check-in confirmed at ' . date('g:i A') . ' PHT! Your counselor has been notified that you are ready in the lobby.']
            : ['type' => 'error', 'text' => 'Could not record video room check-in. Please try again.'];
        header('Location: Dashboard_MeetAndGreet.php?app=' . rawurlencode($appRef));
        exit;
    }

    if ($postAction === 'request_callback') {
        $cbPhone = trim((string)($_POST['callback_phone'] ?? ''));
        $cbWindow = trim((string)($_POST['callback_window'] ?? 'Afternoon (1:00 PM – 4:00 PM PHT)'));
        $cbNote = trim((string)($_POST['callback_note'] ?? ''));
        if ($cbPhone === '') {
            $_SESSION['mg_flash'] = ['type' => 'error', 'text' => 'Please enter a reachable phone number for your counselor callback.'];
            header('Location: Dashboard_MeetAndGreet.php?app=' . rawurlencode($appRef) . '#callback-desk');
            exit;
        }
        $cbList = is_array($formData['callback_requests'] ?? null) ? $formData['callback_requests'] : [];
        $ticketCode = 'CB-' . strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $appRef), -4) ?: '1001') . '-' . (count($cbList) + 1);
        $cbList[] = [
            'ticket' => $ticketCode,
            'stage' => 'Meet & Greet',
            'phone' => mb_substr($cbPhone, 0, 40),
            'window' => mb_substr($cbWindow, 0, 80),
            'note' => mb_substr($cbNote, 0, 400),
            'status' => 'Requested',
            'created_at' => date('Y-m-d H:i:s'),
        ];
        $formData['callback_requests'] = $cbList;
        $stmtUpd = $pdo->prepare("UPDATE adoption_applications SET form_data = :fd, updated_at = CURRENT_TIMESTAMP WHERE id = :id");
        $ok = $stmtUpd->execute([
            ':fd' => json_encode($formData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            ':id' => (int)$userApp['id'],
        ]);
        $_SESSION['mg_flash'] = $ok
            ? ['type' => 'success', 'text' => 'Counselor callback request (' . $ticketCode . ') logged for ' . $cbPhone . ' (' . $cbWindow . ').']
            : ['type' => 'error', 'text' => 'Unable to submit callback request right now. Please try again.'];
        header('Location: Dashboard_MeetAndGreet.php?app=' . rawurlencode($appRef) . '#callback-desk');
        exit;
    }
}

$mgFlash = $_SESSION['mg_flash'] ?? null;
unset($_SESSION['mg_flash']);

$adopter = $_SESSION['adopter_profile'] ?? ($_SESSION['adopter_profile_draft'] ?? []);
$ans = $_SESSION['adoptly']['answers'] ?? [];

$petTarget = trim((string)($userApp['pet_name'] ?? ($ans['target_pet'] ?? ($_SESSION['target_pet'] ?? 'Companion Pet')))) ?: 'Companion Pet';
$_SESSION['target_pet'] = $petTarget;

$applicantName = trim((string)($_SESSION['full_name'] ?? ($userApp['applicant_name'] ?? ($ans['full_name'] ?? ''))));
if ($applicantName === '') {
    $applicantName = trim(($adopter['first_name'] ?? '') . ' ' . ($adopter['last_name'] ?? ''));
}
if ($applicantName === '') {
    $applicantName = $loggedInUser ?: 'Adoptly Adopter';
}

// Verified staff metadata
$reviewerRaw = trim((string)($userApp['reviewer'] ?? ''));
$verifiedReviewerMeta = function_exists('db_resolve_verified_staff_meta')
    ? db_resolve_verified_staff_meta($reviewerRaw)
    : ['name' => 'Marco Reyes', 'position' => 'Adoption Coordinator', 'hub' => 'Quezon City Shelter Hub'];
$reviewerName = (string)($verifiedReviewerMeta['name'] ?? 'Marco Reyes');
$reviewerPosition = (string)($verifiedReviewerMeta['position'] ?? 'Adoption Coordinator');
$reviewerHub = (string)($verifiedReviewerMeta['hub'] ?? 'Quezon City Shelter Hub');

// Shelter & Pet Listing details
$petListing = db_get_pet_listing($petTarget);
$shelterRaw = trim((string)($userApp['shelter_location'] ?? ($petListing['location'] ?? '')));
$shelterLocationDisplay = function_exists('db_normalize_ph_location')
    ? db_normalize_ph_location($shelterRaw ?: 'Quezon City Animal Shelter')
    : (($shelterRaw === '' || stripos($shelterRaw, 'austin') !== false) ? 'Quezon City Animal Shelter' : $shelterRaw);

$petType = trim((string)($petListing['type'] ?? ($userApp['pet_type'] ?? 'Companion')));
$petTypeBadge = strtoupper($petType !== '' ? $petType : 'PET');
$petBreed = trim((string)($petListing['breed'] ?? ($userApp['pet_breed'] ?? 'Shelter Rescue')));
$petGender = trim((string)($petListing['gender'] ?? 'Verified'));
$petSpayedRaw = trim((string)($petListing['spayed'] ?? ''));
$isFixed = $petSpayedRaw !== '' && !preg_match('/^(no|none|pending|0|intact)/i', $petSpayedRaw);
$petGenderBadge = strtoupper($petTarget . ' • ' . $petGender . ($isFixed ? ' (FIXED)' : ''));
$petAge = trim((string)(!empty($petListing['age_details']) ? $petListing['age_details'] : ($petListing['age'] ?? 'Adult')));
$petSize = trim((string)($petListing['size'] ?? 'Standard Size'));
$petAgeSize = trim($petAge . ' • ' . $petSize, ' •');

$petCode = trim((string)($userApp['pet_id'] ?? ''));
if ($petCode === '' && !empty($petListing['id'])) {
    $petCode = '#PET-' . str_pad((string)$petListing['id'], 4, '0', STR_PAD_LEFT);
} elseif ($petCode === '') {
    $petCode = $appRef;
}

// Resolve pet photo locally and URL-encode path segments
$rawPetPhoto = db_resolve_pet_photo($petTarget, false, $petBreed, $petType);
$rawPetPhoto = preg_replace('/^(?:\.\.\/)+/', '', ltrim(str_replace('\\', '/', (string)$rawPetPhoto), '/'));
$photoSegments = array_values(array_filter(explode('/', $rawPetPhoto), static fn($s) => $s !== '' && $s !== '..'));
$petPhotoUrl = !empty($photoSegments)
    ? implode('/', array_map(static fn(string $seg): string => rawurlencode(rawurldecode($seg)), $photoSegments))
    : 'photos/images/Cats/Puspin/Bella/091ec49b-fc17-4f62-895e-5259b873fce0.jpg';
$fallbackPetPhoto = 'photos/images/Cats/Puspin/Bella/091ec49b-fc17-4f62-895e-5259b873fce0.jpg';

$petBehaviorNote = trim((string)($petListing['tagline'] ?? ''));
if ($petBehaviorNote === '' && !empty($petListing['traits'])) {
    $petBehaviorNote = $petTarget . ' is described by our shelter staff as ' . trim((string)$petListing['traits']) . '. Ready for a calm, guided introduction with your household.';
} elseif ($petBehaviorNote === '') {
    $petBehaviorNote = $petTarget . ' has completed initial shelter intake screening and is ready for a guided behavioral introduction with your household.';
}

$sessionObjective = match (true) {
    stripos($petType, 'cat') !== false => 'Feline Habituation Review',
    stripos($petType, 'dog') !== false => 'Canine Temperament & Bonding Review',
    default => 'Companion Habituation Review',
};

// Deterministic virtual room code from application reference
$roomSuffix = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $appRef), -4) ?: '9034');
$roomRefCode = 'MGT-' . $roomSuffix;
$roomLinkSlug = 'meet.adoptly.ph/r/mgt-' . strtolower($roomSuffix);

// Build 2 dynamic 3-day upcoming shelter schedule windows (6 upcoming days starting tomorrow)
$scheduleWindows = [];
$slotTimesByOffset = [
    1 => ['2:30 PM', '4:00 PM'],
    2 => ['10:30 AM', '1:00 PM', '3:30 PM'],
    3 => ['11:00 AM', '2:00 PM'],
    4 => ['10:00 AM', '1:30 PM'],
    5 => ['11:30 AM', '3:00 PM', '4:30 PM'],
    6 => ['10:30 AM', '2:30 PM'],
];
$allUpcomingDays = [];
for ($offset = 1; $offset <= 6; $offset++) {
    $ts = strtotime('+' . $offset . ' days');
    $daySlots = [];
    foreach ($slotTimesByOffset[$offset] as $tStr) {
        $daySlots[] = [
            'time' => $tStr,
            'full' => date('D, M j, Y', $ts) . ', ' . $tStr . ' PHT',
        ];
    }
    $allUpcomingDays[] = [
        'dow' => strtoupper(date('D', $ts)),
        'short_date' => date('M j', $ts),
        'month_label' => strtoupper(date('F Y', $ts)),
        'slots' => $daySlots,
    ];
}
$scheduleWindows = [
    array_slice($allUpcomingDays, 0, 3),
    array_slice($allUpcomingDays, 3, 3),
];

// Active interview slot
$slotRaw = trim((string)($userApp['interview_slot'] ?? ($formData['meet_greet_slot'] ?? '')));
if ($slotRaw === '' || strcasecmp($slotRaw, 'Not Scheduled') === 0 || strcasecmp($slotRaw, 'Pending') === 0) {
    $slotRaw = $allUpcomingDays[0]['slots'][0]['full'];
}
$interviewSlotDisplay = str_ireplace(['CST', 'EST'], 'PHT', $slotRaw);

// Hydrate real admin-configured conferencing links (locked until Admin adds a link for Google Meet / Zoom / WhatsApp-Viber)
$adopterMeetingLinks = function_exists('db_get_application_meeting_links')
    ? db_get_application_meeting_links($userApp)
    : [
        'meet' => ['url' => '', 'display' => '', 'unlocked' => false],
        'zoom' => ['url' => '', 'display' => '', 'passcode' => '', 'unlocked' => false],
        'viber' => ['url' => '', 'viber_url' => '', 'display' => '', 'unlocked' => false],
        'active_platform' => 'meet',
        'any_unlocked' => false,
        'unlocked_count' => 0,
        'unlocked_platforms' => [],
    ];
$anyMeetingUnlocked = !empty($adopterMeetingLinks['any_unlocked']);
$activeMeetPlat = (string)($adopterMeetingLinks['active_platform'] ?? 'meet');
$activeMeetEntry = is_array($adopterMeetingLinks[$activeMeetPlat] ?? null)
    ? $adopterMeetingLinks[$activeMeetPlat]
    : ['url' => '', 'display' => '', 'unlocked' => false];
$platLabelMap = ['meet' => 'Google Meet', 'zoom' => 'Zoom Video', 'viber' => 'WhatsApp / Viber'];
$activePlatformLabel = $platLabelMap[$activeMeetPlat] ?? 'Video Call';
$activeRoomUrl = !empty($activeMeetEntry['unlocked']) ? (string)$activeMeetEntry['url'] : '';
$activeRoomDisplay = !empty($activeMeetEntry['unlocked']) ? (string)$activeMeetEntry['display'] : 'Locked — awaiting shelter coordinator link';

// Downloadable RFC 5545 .ics calendar invite (works 100% offline)
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' && isset($_GET['download_ics']) && (string)$_GET['download_ics'] === '1') {
    $cleanSlotForParse = preg_replace('/\s*(?:PHT|PST|CST|EST|UTC|GMT)\b/i', '', $interviewSlotDisplay) ?? $interviewSlotDisplay;
    $cleanSlotForParse = str_replace(',', '', $cleanSlotForParse);
    $startTs = strtotime($cleanSlotForParse);
    if ($startTs === false || $startTs < time() - 86400 * 365) {
        $startTs = strtotime('+1 day 14:30:00');
    }
    $endTs = $startTs + (45 * 60);

    $icsEsc = static function (string $s): string {
        $s = str_replace(['\\', "\r\n", "\r", "\n", ';', ','], ['\\\\', '\\n', '\\n', '\\n', '\;', '\,'], $s);
        return $s;
    };
    $dtStampUtc = gmdate('Ymd\THis\Z');
    $dtStartUtc = gmdate('Ymd\THis\Z', $startTs);
    $dtEndUtc = gmdate('Ymd\THis\Z', $endTs);
    $uid = strtolower(preg_replace('/[^A-Za-z0-9]/', '', $appRef) ?: 'adoptly') . '-' . $startTs . '@adoptly.ph';
    $safePetSlug = preg_replace('/[^A-Za-z0-9_-]+/', '-', $petTarget) ?: 'Pet';

    $summary = 'Adoptly Meet & Greet — ' . $petTarget;
    $location = $anyMeetingUnlocked
        ? ($activePlatformLabel . ' (' . $activeRoomUrl . ')')
        : 'Adoptly Video Meet & Greet (Awaiting Shelter Link)';
    $description = "Virtual Meet & Greet Session with {$petTarget} ({$petBreed})\n"
        . "Application Ref: {$appRef}\n"
        . "Session Ref: {$roomRefCode}\n"
        . "Assigned Counselor: {$reviewerName} ({$reviewerPosition}, {$reviewerHub})\n"
        . "Scheduled Window: {$interviewSlotDisplay}\n"
        . "Conferencing Platform: {$activePlatformLabel}\n"
        . "Meeting Link: " . ($anyMeetingUnlocked ? $activeRoomUrl : 'Pending shelter coordinator link') . "\n"
        . "Direct Shelter Hotline: +63 (2) 8912-4567";

    $icsLines = [
        'BEGIN:VCALENDAR',
        'VERSION:2.0',
        'PRODID:-//Adoptly Philippines//Meet and Greet Scheduler//EN',
        'CALSCALE:GREGORIAN',
        'METHOD:PUBLISH',
        'BEGIN:VEVENT',
        'UID:' . $uid,
        'DTSTAMP:' . $dtStampUtc,
        'DTSTART:' . $dtStartUtc,
        'DTEND:' . $dtEndUtc,
        'SUMMARY:' . $icsEsc($summary),
        'DESCRIPTION:' . $icsEsc($description),
        'LOCATION:' . $icsEsc($location),
        'STATUS:CONFIRMED',
        'END:VEVENT',
        'END:VCALENDAR',
    ];
    header('Content-Type: text/calendar; charset=utf-8');
    header('Content-Disposition: attachment; filename="Adoptly-Meet-And-Greet-' . $safePetSlug . '.ics"');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    echo implode("\r\n", $icsLines) . "\r\n";
    exit;
}

$savedCheckin = is_array($formData['meet_greet_checkin'] ?? null) ? $formData['meet_greet_checkin'] : null;
$savedCallbacks = is_array($formData['callback_requests'] ?? null) ? array_reverse($formData['callback_requests']) : [];
$adopterPhoneDefault = trim((string)($userApp['phone'] ?? ($adopter['phone'] ?? ($ans['phone'] ?? ''))));

// Timestamps
$createdTs = !empty($userApp['created_at']) ? (strtotime((string)$userApp['created_at']) ?: time()) : time();
$updatedTs = !empty($userApp['updated_at']) ? (strtotime((string)$userApp['updated_at']) ?: $createdTs) : $createdTs;
$submittedDateLabel = date('M j, Y', $createdTs);
$syncStatusLabel = 'Updated ' . date('M j, Y, g:i A', $updatedTs) . ' PHT';
$estReleaseLabel = date('M j, Y', strtotime('+4 days', $updatedTs));

// Preparation checklist state from DB form_data
$savedChecklist = is_array($formData['meet_greet_checklist'] ?? null) ? $formData['meet_greet_checklist'] : [];
$checkTech = !empty($savedChecklist['tech_check']);
$checkRoom = !empty($savedChecklist['quiet_room']);
$checkPets = !empty($savedChecklist['resident_pets']);
$checklistCompletedCount = (int)$checkTech + (int)$checkRoom + (int)$checkPets;

// Stage 3 unlock status
$stage3Unlocked = ($stage >= 3 && $decision === 'approved');
$stagePadded = str_pad((string)$stage, 2, '0', STR_PAD_LEFT);
$appQuery = '?app=' . rawurlencode($appRef);

// Sidebar navigation & live unread notifications count
$profileData = db_get_user_profile_data($loggedInUser);
$notifReadAt = strtotime((string)($profileData['notification_read_at'] ?? '')) ?: 0;
$unreadNotifCount = 0;
foreach ($userApps as $uApp) {
    $uTs = strtotime((string)($uApp['updated_at'] ?? ($uApp['created_at'] ?? ''))) ?: 0;
    if ($uTs > $notifReadAt) {
        $unreadNotifCount++;
    }
}
$notifBadgeCount = $unreadNotifCount > 0 ? $unreadNotifCount : count($userApps);

$stepProfileDone = adoption_flow_is_complete('profile');
$stepAdoptionDone = adoption_flow_is_complete('adoption');
$stepHouseholdDone = adoption_flow_is_complete('household');
$stepSecurityDone = adoption_flow_is_complete('security');
$stepRequirementsDone = adoption_flow_is_complete('requirements');
?>
<!DOCTYPE html>

<html lang="en"><head>
<meta charset="utf-8"/>
<meta content="width=device-width, initial-scale=1.0" name="viewport"/>
<title>Adoptly - Adoption Progress Tracker — Meet &amp; Greet Hub</title>
<!-- Google Font: Poppins -->
<link href="assets/vendor/fonts/fonts.css" rel="stylesheet"/>
<!-- Tailwind CSS v3 with Plugins -->
<script src="assets/vendor/tailwindcss.js"></script>
<script data-purpose="tailwind-config">
    tailwind.config = {
      theme: {
        extend: {
          fontFamily: {
            sans: ['Poppins', 'sans-serif'],
          },
          colors: {
            brand: {
              mainBg: '#F2F2F2',
              coral: '#E05A4F',
              coralHover: '#cd4f45',
              dark: '#1F1F1F',
              softCoral: '#FFE1DD',
              warmBeige: '#F7E9D7',
              success: '#4CAF50',
            }
          }
        }
      }
    };
  </script>
<style data-purpose="global-resets">
    body {
      font-family: 'Poppins', sans-serif;
      background-color: #F2F2F2;
      color: #1F1F1F;
      -webkit-font-smoothing: antialiased;
    }
    .custom-scroll::-webkit-scrollbar {
      width: 6px;
    }
    .custom-scroll::-webkit-scrollbar-thumb {
      background-color: #e5e7eb;
      border-radius: 9999px;
    }
  </style>
</head>
<body class="min-h-screen flex flex-col bg-[#F2F2F2] text-[#1F1F1F]">
<div id="navbar-placeholder"></div>
<!-- BEGIN: MainContent -->
<main class="flex-grow max-w-[1440px] mx-auto w-full px-6 py-6 space-y-6">
<!-- Breadcrumbs Navigation -->
<nav aria-label="Breadcrumb" class="flex items-center text-xs text-gray-500 font-medium space-x-2">
<a class="hover:text-gray-900" href="Welcome_page.php">Home</a>
<span>/</span>
<a class="hover:text-gray-900" href="Dashboard_userProfile.php<?= htmlspecialchars($appQuery) ?>">Dashboard</a>
<span>/</span>
<span class="text-gray-900 font-bold">Meet &amp; Greet Hub</span>
</nav>

<?php if (is_array($mgFlash) && !empty($mgFlash['text'])): ?>
<?php
  $flashCls = ($mgFlash['type'] ?? 'info') === 'error'
      ? 'border-red-200 bg-red-50 text-red-800'
      : 'border-emerald-200 bg-emerald-50 text-emerald-900';
?>
<div class="rounded-xl border px-4 py-3 text-xs font-semibold flex items-center justify-between gap-3 shadow-sm <?= $flashCls ?>" role="status">
  <span><?= htmlspecialchars((string)$mgFlash['text']) ?></span>
  <button type="button" onclick="this.parentElement.remove()" class="text-gray-400 hover:text-gray-700" aria-label="Dismiss notification">✕</button>
</div>
<?php endif; ?>

<!-- Page Header & Top Pet Summary Card -->
<section class="flex flex-col md:flex-row md:items-center justify-between gap-4">
<div class="space-y-1.5">
<div class="flex items-center gap-2 flex-wrap">
<span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold bg-[#1F1F1F] text-white uppercase tracking-wider">
            • ADOPTER PROFILE CENTER • STAGE <?= htmlspecialchars($stagePadded) ?>
          </span>
<span class="text-xs font-semibold text-gray-500">REF: <?= htmlspecialchars($appRef) ?></span>
</div>
<h1 class="text-2xl lg:text-3xl font-extrabold text-[#1F1F1F] tracking-tight">
          Adoption Progress Tracker — Meet &amp; Greet Hub
        </h1>
<p class="text-xs md:text-sm text-gray-600 max-w-3xl">
          Manage your upcoming virtual consultation with <?= htmlspecialchars($shelterLocationDisplay) ?>, select authorized shelter interview slots, and review the mandatory preparation checklist.
        </p>
</div>
<!-- Top Right Pet Summary Box -->
<div class="bg-white border border-gray-200 rounded-xl p-3 flex items-center space-x-3 shadow-sm min-w-[270px] self-start md:self-auto">
<div class="relative w-12 h-12 rounded-lg overflow-hidden bg-gray-100 flex-shrink-0">
<img alt="<?= htmlspecialchars($petTarget) ?> preview" class="w-full h-full object-cover object-top" loading="lazy" decoding="async" src="<?= htmlspecialchars($petPhotoUrl) ?>" onerror="this.onerror=null;this.src='<?= htmlspecialchars($fallbackPetPhoto) ?>';"/>
<span class="absolute bottom-0 right-0 bg-[#1F1F1F] text-white text-[9px] font-bold px-1 rounded-tl"><?= htmlspecialchars($petTypeBadge) ?></span>
</div>
<div class="text-xs">
<div class="flex items-center space-x-1.5">
<span class="font-bold text-gray-900"><?= htmlspecialchars($petTarget) ?> (<?= htmlspecialchars($petCode) ?>)</span>
<span class="text-[10px] font-semibold text-gray-500 bg-gray-100 px-1 rounded">STAGE <?= htmlspecialchars($stagePadded) ?></span>
</div>
<div class="text-gray-600 font-medium text-[11px] mt-0.5"><?= $stage3Unlocked ? 'Meet &amp; Greet Completed' : 'Meet &amp; Greet Scheduled' ?></div>
<div class="text-[11px] text-[#E05A4F] font-semibold flex items-center gap-1 mt-0.5">
<svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" viewbox="0 0 24 24">
<path d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
            <?= htmlspecialchars($interviewSlotDisplay) ?>
          </div>
</div>
</div>
</section>
<!-- Confirmed Notification Banner (Dark Surface Card) -->
<section class="bg-[#1F1F1F] text-white rounded-xl p-6 shadow-md" data-purpose="notification-banner">
<div class="flex flex-col md:flex-row items-start md:items-center justify-between pb-3 border-b border-gray-800 text-xs">
<div class="flex items-center gap-2">
<span class="w-2.5 h-2.5 rounded-full bg-[#4CAF50] inline-block animate-pulse"></span>
<span class="font-bold tracking-wider uppercase text-gray-300 text-[11px]"><?= $stage3Unlocked ? 'MEET &amp; GREET APPROVED • READY FOR ADOPTION' : 'APPLICATION SCREENED • MEET &amp; GREET SCHEDULED' ?></span>
</div>
<div class="text-gray-400 text-[11px] mt-2 md:mt-0 font-medium">
          Sync Status: <?= htmlspecialchars($syncStatusLabel) ?>
        </div>
</div>
<div class="mt-4 flex flex-col lg:flex-row items-start lg:items-center justify-between gap-5">
<div class="space-y-1.5 max-w-3xl">
<h2 class="text-base md:text-lg font-bold text-white">
            <?php if ($stage3Unlocked): ?>
              Completed: Your Meet &amp; Greet for <?= htmlspecialchars($petTarget) ?> has been approved — proceed to Stage 03 contract signing &amp; fee settlement.
            <?php else: ?>
              Confirmed: Virtual Video Meet &amp; Greet with <?= htmlspecialchars($petTarget) ?> is scheduled for <?= htmlspecialchars($interviewSlotDisplay) ?>.
            <?php endif; ?>
          </h2>
<p class="text-xs md:text-sm text-gray-300">
            Need to adjust? You can reschedule or shift time slots up to 24 hours in advance without losing your adoption queue priority.
          </p>
</div>
<div class="flex flex-wrap items-center gap-3 w-full lg:w-auto">
<button id="modifyScheduleBtn" class="flex-1 lg:flex-none px-4 py-2.5 rounded-lg border border-gray-700 bg-transparent hover:bg-gray-800 text-white text-xs font-semibold transition-colors cursor-pointer" type="button">
            Modify Schedule
          </button>
<?php if ($anyMeetingUnlocked): ?>
<button id="joinVideoCallBtn" class="flex-1 lg:flex-none px-5 py-2.5 rounded-lg bg-[#E05A4F] hover:bg-[#cd4f45] text-white text-xs font-bold flex items-center justify-center gap-2 shadow-sm transition-colors cursor-pointer" type="button">
<svg class="w-4 h-4" fill="none" stroke="currentColor" viewbox="0 0 24 24" aria-hidden="true">
<path d="M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
            <?= $savedCheckin ? ('Rejoin ' . htmlspecialchars($activePlatformLabel)) : ('Join ' . htmlspecialchars($activePlatformLabel)) ?>
          </button>
<?php else: ?>
<button id="joinVideoCallBtn" disabled title="Locked until your shelter coordinator posts a Google Meet, Zoom, or WhatsApp / Viber link" class="flex-1 lg:flex-none px-5 py-2.5 rounded-lg bg-gray-800 border border-gray-700 text-gray-400 text-xs font-bold flex items-center justify-center gap-2 cursor-not-allowed" type="button">
<svg class="w-4 h-4" fill="none" stroke="currentColor" viewbox="0 0 24 24" aria-hidden="true">
<path d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
            Video Call Locked (Awaiting Link)
          </button>
<?php endif; ?>
</div>
<?php if (!$anyMeetingUnlocked): ?>
<div class="w-full mt-2 pt-2 border-t border-gray-800 text-[11px] text-amber-300 flex items-center justify-between gap-2 flex-wrap">
  <span>🔒 Awaiting shelter coordinator to add your Google Meet, Zoom, or WhatsApp / Viber link — this unlocks automatically once added.</span>
  <span class="font-mono text-gray-400">Ref <?= htmlspecialchars($roomRefCode) ?></span>
</div>
<?php elseif ($savedCheckin && !empty($savedCheckin['checked_in_at'])): ?>
<div class="w-full mt-2 pt-2 border-t border-gray-800 flex items-center justify-between text-[11px] text-emerald-300">
  <span>✓ Lobby check-in logged at <?= htmlspecialchars(date('M j, g:i A', strtotime((string)$savedCheckin['checked_in_at']))) ?> PHT (<?= htmlspecialchars((string)($savedCheckin['device_status'] ?? 'Ready')) ?>)</span>
  <span class="font-mono text-gray-400">Room <?= htmlspecialchars((string)($savedCheckin['room_code'] ?? $roomRefCode)) ?></span>
</div>
<?php endif; ?>
</div>
</section>
<!-- Sequential Pipeline Workflow Steps -->
<section class="bg-white border border-gray-200 rounded-xl p-5 shadow-sm" data-purpose="pipeline-workflow">
<div class="flex flex-col sm:flex-row sm:items-center justify-between border-b border-gray-100 pb-3 mb-4 gap-2">
<div class="flex items-center gap-2">
<span class="text-xs font-extrabold tracking-wider uppercase text-gray-900">SEQUENTIAL PIPELINE WORKFLOW</span>
<span class="text-[11px] font-semibold text-gray-500 bg-gray-100 px-2 py-0.5 rounded">Phase <?= (int)$stage ?> of 3</span>
</div>
<div class="text-xs font-semibold text-gray-500">
          Estimated Release: <?= htmlspecialchars($estReleaseLabel) ?>
        </div>
</div>
<div class="grid grid-cols-1 md:grid-cols-3 gap-4">
<!-- Step 1: Application Submitted (Completed) -->
<div class="border border-gray-200 rounded-lg p-4 bg-gray-50 flex flex-col justify-between">
<div>
<div class="flex items-center justify-between mb-2">
<span class="text-[11px] font-bold text-gray-500">STEP 01</span>
<span class="text-[10px] font-bold text-emerald-700 bg-emerald-100 px-2 py-0.5 rounded flex items-center gap-1">
<svg class="w-3 h-3 stroke-current" fill="none" stroke-width="3" viewbox="0 0 24 24">
<path d="M5 13l4 4L19 7" stroke-linecap="round" stroke-linejoin="round"></path>
</svg>
                COMPLETED
              </span>
</div>
<h3 class="text-sm font-bold text-gray-900">1. Application Submitted</h3>
<p class="text-xs text-gray-600 mt-1">Submitted <?= htmlspecialchars($submittedDateLabel) ?> • Screening &amp; residential dossier approved.</p>
</div>
<div class="flex items-center justify-between mt-4 pt-3 border-t border-gray-200 text-xs">
<span class="font-semibold text-gray-700">Ref: <strong class="text-gray-900"><?= htmlspecialchars($appRef) ?></strong></span>
<a class="font-bold text-[#E05A4F] hover:underline flex items-center gap-1" href="Dashboard_applicationReview.php<?= htmlspecialchars($appQuery) ?>">
              Review Dossier →
            </a>
</div>
</div>
<!-- Step 2: Meet & Greet Session (Active or Completed) -->
<?php if ($stage3Unlocked): ?>
<div class="border border-emerald-200 rounded-lg p-4 bg-emerald-50/30 flex flex-col justify-between">
<div>
<div class="flex items-center justify-between mb-2">
<span class="text-[11px] font-bold text-emerald-700">STEP 02</span>
<span class="text-[10px] font-bold text-emerald-700 bg-emerald-100 px-2 py-0.5 rounded flex items-center gap-1">
<svg class="w-3 h-3 stroke-current" fill="none" stroke-width="3" viewbox="0 0 24 24">
<path d="M5 13l4 4L19 7" stroke-linecap="round" stroke-linejoin="round"></path>
</svg>
                COMPLETED
              </span>
</div>
<h3 class="text-sm font-bold text-gray-900">2. Meet &amp; Greet Session</h3>
<p class="text-xs text-gray-600 mt-1">Consultation with <?= htmlspecialchars($shelterLocationDisplay) ?> counselor completed and approved.</p>
</div>
<div class="flex items-center justify-between mt-4 pt-3 border-t border-emerald-100 text-xs gap-2">
<span class="font-semibold text-emerald-700 truncate"><?= htmlspecialchars($interviewSlotDisplay) ?></span>
<span class="text-[11px] font-semibold text-gray-600 bg-white border border-emerald-200 px-2 py-0.5 rounded shrink-0">Room #<?= htmlspecialchars($roomRefCode) ?></span>
</div>
</div>
<?php else: ?>
<div class="border-2 border-[#E05A4F] rounded-lg p-4 bg-white relative shadow-sm flex flex-col justify-between">
<div class="absolute -top-3 right-4 bg-[#E05A4F] text-white text-[9px] font-bold tracking-wider px-2 py-0.5 rounded uppercase">
            CURRENT STAGE
          </div>
<div>
<div class="flex items-center justify-between mb-2">
<span class="text-[11px] font-bold text-[#E05A4F]">STEP 02</span>
<span class="text-[10px] font-bold text-[#E05A4F] bg-[#FFE1DD] px-2 py-0.5 rounded flex items-center gap-1">
<span class="w-1.5 h-1.5 rounded-full bg-[#E05A4F]"></span> ACTIVE
              </span>
</div>
<h3 class="text-sm font-bold text-gray-900">2. Meet &amp; Greet Session</h3>
<p class="text-xs text-gray-600 mt-1">Video consultation with <?= htmlspecialchars($shelterLocationDisplay) ?> counselor for <?= htmlspecialchars($petTarget) ?>.</p>
</div>
<div class="flex items-center justify-between mt-4 pt-3 border-t border-gray-100 text-xs gap-2">
<span class="font-bold text-[#E05A4F] truncate"><?= htmlspecialchars($interviewSlotDisplay) ?></span>
<span class="text-[11px] font-semibold text-gray-600 bg-gray-100 px-2 py-0.5 rounded shrink-0">Room #<?= htmlspecialchars($roomRefCode) ?></span>
</div>
</div>
<?php endif; ?>
<!-- Step 3: Ready for Adoption (Locked or Unlocked) -->
<?php if ($stage3Unlocked): ?>
<a href="Dashboard_successfulApplication.php<?= htmlspecialchars($appQuery) ?>" class="border-2 border-emerald-500 bg-emerald-50/50 hover:bg-emerald-50 rounded-lg p-4 flex flex-col justify-between transition group shadow-xs">
<div>
<div class="flex items-center justify-between mb-2">
<span class="text-[11px] font-bold text-emerald-700">STEP 03</span>
<span class="text-[10px] font-bold text-emerald-700 bg-emerald-100 px-2 py-0.5 rounded flex items-center gap-1">
<?= $isFinalized ? 'FINALIZED' : 'APPROVED' ?>
</span>
</div>
<h3 class="text-sm font-bold text-gray-900">3. <?= $isFinalized ? 'Adoption Finalized' : 'Ready for Adoption' ?></h3>
<p class="text-xs text-gray-600 mt-1">Review digital contract signing, fee settlement, medical handover, and custody release.</p>
</div>
<div class="flex items-center justify-between mt-4 pt-3 border-t border-emerald-200 text-xs font-bold text-emerald-700">
<span><?= $isFinalized ? 'View Final Certificate →' : 'Sign Contract &amp; Settle Fee →' ?></span>
</div>
</a>
<?php else: ?>
<div class="border border-dashed border-gray-300 rounded-lg p-4 bg-gray-50/70 flex flex-col justify-between opacity-80">
<div>
<div class="flex items-center justify-between mb-2">
<span class="text-[11px] font-bold text-gray-400">STEP 03</span>
<span class="text-[10px] font-bold text-gray-500 bg-gray-200 px-2 py-0.5 rounded flex items-center gap-1">
<svg class="w-3 h-3" fill="none" stroke="currentColor" viewbox="0 0 24 24">
<path d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
                LOCKED
              </span>
</div>
<h3 class="text-sm font-bold text-gray-500">3. Ready for Adoption</h3>
<p class="text-xs text-gray-500 mt-1">Final step: Contract signing, adoption fee settlement, and shelter pickup release.</p>
</div>
<div class="flex items-center justify-between mt-4 pt-3 border-t border-gray-200 text-xs text-gray-500 font-medium">
<span>Prereq: Stage 02 Sign-off</span>
<span>Pending</span>
</div>
</div>
<?php endif; ?>
</div>
<!-- Operational Stage Advance Action Box -->
<div class="mt-4 p-4 bg-white rounded-xl border border-gray-200 shadow-xs flex flex-col sm:flex-row items-center justify-between gap-4">
<div class="text-xs text-gray-700">
<strong class="font-bold text-gray-900">Virtual Meet &amp; Greet Progression:</strong>
<?php if (!$stage3Unlocked): ?>
Once your virtual consultation with counselor <?= htmlspecialchars($reviewerName) ?> is completed, the shelter screener will unlock Stage 03 (Ready for Adoption &amp; Handover).
<?php else: ?>
Meet &amp; Greet approved! Stage 03 (Contract &amp; Fee Settlement) is unlocked for <?= htmlspecialchars($petTarget) ?>.
<?php endif; ?>
</div>
<?php if (!$stage3Unlocked): ?>
<a href="Dashboard_userProfile.php<?= htmlspecialchars($appQuery) ?>" class="px-5 py-2.5 bg-slate-800 hover:bg-slate-900 text-white font-bold text-xs rounded-lg shadow-sm transition flex items-center gap-1.5 flex-shrink-0">
<span>Awaiting Counselor Evaluation</span>
<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path></svg>
</a>
<?php else: ?>
<a href="Dashboard_successfulApplication.php<?= htmlspecialchars($appQuery) ?>" class="px-5 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs rounded-lg shadow-sm transition flex items-center gap-1.5 flex-shrink-0">
<span><?= $isFinalized ? 'View Final Adoption Certificate' : 'Proceed to Stage 03 Handover' ?></span>
<svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path d="M9 5l7 7-7 7" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path></svg>
</a>
<?php endif; ?>
</div>
</section>
<!-- Main Grid: Left Sidebar + Center Columns -->
<div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
<!-- Left Sidebar: Account Navigation -->
<aside class="lg:col-span-3 space-y-5" data-purpose="account-sidebar">
<div class="bg-white border border-gray-200 rounded-xl p-4 shadow-sm">
<div class="text-[11px] font-bold uppercase tracking-wider text-gray-400 px-3 pb-2 border-b border-gray-100">
            NAVIGATION MENU
          </div>
<nav class="mt-3 space-y-1">
<a class="flex items-center justify-between px-3 py-2.5 text-xs font-semibold text-gray-700 hover:bg-gray-50 rounded-lg group transition-colors" href="Resume_profile.php">
<div class="flex items-center gap-2.5">
<svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewbox="0 0 24 24">
<path d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
<span>Personal Information</span>
</div>
<?php if ($stepProfileDone): ?>
<span class="w-4 h-4 rounded-full bg-emerald-100 text-emerald-600 flex items-center justify-center text-[10px]" title="Completed">✓</span>
<?php else: ?>
<svg class="w-3.5 h-3.5 text-gray-400" fill="none" stroke="currentColor" viewbox="0 0 24 24"><path d="M9 5l7 7-7 7" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path></svg>
<?php endif; ?>
</a>
<a class="flex items-center justify-between px-3 py-2.5 text-xs font-semibold text-gray-700 hover:bg-gray-50 rounded-lg group transition-colors" href="php/Adoption_information.php">
<div class="flex items-center gap-2.5">
<svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewbox="0 0 24 24">
<path d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
<span>Adoption Information</span>
</div>
<?php if ($stepAdoptionDone): ?>
<span class="w-4 h-4 rounded-full bg-emerald-100 text-emerald-600 flex items-center justify-center text-[10px]" title="Completed">✓</span>
<?php else: ?>
<svg class="w-3.5 h-3.5 text-gray-400" fill="none" stroke="currentColor" viewbox="0 0 24 24"><path d="M9 5l7 7-7 7" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path></svg>
<?php endif; ?>
</a>
<a class="flex items-center justify-between px-3 py-2.5 text-xs font-semibold text-gray-700 hover:bg-gray-50 rounded-lg group transition-colors" href="Household.php">
<div class="flex items-center gap-2.5">
<svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewbox="0 0 24 24">
<path d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
<span>Household Information</span>
</div>
<?php if ($stepHouseholdDone): ?>
<span class="w-4 h-4 rounded-full bg-emerald-100 text-emerald-600 flex items-center justify-center text-[10px]" title="Completed">✓</span>
<?php else: ?>
<svg class="w-3.5 h-3.5 text-gray-400" fill="none" stroke="currentColor" viewbox="0 0 24 24"><path d="M9 5l7 7-7 7" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path></svg>
<?php endif; ?>
</a>
<a class="flex items-center justify-between px-3 py-2.5 text-xs font-semibold text-gray-700 hover:bg-gray-50 rounded-lg group transition-colors" href="Security.php">
<div class="flex items-center gap-2.5">
<svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewbox="0 0 24 24">
<path d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
<span>Security</span>
</div>
<?php if ($stepSecurityDone): ?>
<span class="w-4 h-4 rounded-full bg-emerald-100 text-emerald-600 flex items-center justify-center text-[10px]" title="Completed">✓</span>
<?php else: ?>
<svg class="w-3.5 h-3.5 text-gray-400" fill="none" stroke="currentColor" viewbox="0 0 24 24"><path d="M9 5l7 7-7 7" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path></svg>
<?php endif; ?>
</a>
<a class="flex items-center justify-between px-3 py-2.5 text-xs font-semibold text-gray-700 hover:bg-gray-50 rounded-lg group transition-colors" href="php/requirements.php">
<div class="flex items-center gap-2.5">
<svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewbox="0 0 24 24">
<path d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
<span>Requirements &amp; Eligibility</span>
</div>
<?php if ($stepRequirementsDone): ?>
<span class="w-4 h-4 rounded-full bg-emerald-100 text-emerald-600 flex items-center justify-center text-[10px]" title="Completed">✓</span>
<?php else: ?>
<svg class="w-3.5 h-3.5 text-gray-400" fill="none" stroke="currentColor" viewbox="0 0 24 24"><path d="M9 5l7 7-7 7" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path></svg>
<?php endif; ?>
</a>
<!-- Active Dashboard Pill -->
<a class="flex items-center justify-between px-3 py-2.5 text-xs font-bold bg-[#E05A4F] text-white rounded-lg shadow-sm" href="Dashboard_userProfile.php<?= htmlspecialchars($appQuery) ?>">
<div class="flex items-center gap-2.5">
<svg class="w-4 h-4 text-white" fill="none" stroke="currentColor" viewbox="0 0 24 24">
<path d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
<span>Dashboard</span>
</div>
<span class="w-2 h-2 rounded-full bg-white"></span>
</a>
<a class="flex items-center justify-between px-3 py-2.5 text-xs font-semibold text-gray-700 hover:bg-gray-50 rounded-lg group transition-colors" href="Dashboard_userProfile.php<?= htmlspecialchars($appQuery) ?>#notifications">
<div class="flex items-center gap-2.5">
<svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewbox="0 0 24 24">
<path d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
<span>Notifications</span>
</div>
<span class="<?= $unreadNotifCount > 0 ? 'bg-slate-900 text-white' : 'bg-gray-200 text-gray-700' ?> text-[10px] font-bold px-1.5 py-0.5 rounded-full"><?= (int)$notifBadgeCount ?></span>
</a>
<div class="pt-2 border-t border-gray-100">
<a class="flex items-center gap-2.5 px-3 py-2.5 text-xs font-semibold text-gray-600 hover:text-red-600 rounded-lg transition-colors" href="php/sign_out.php">
<svg class="w-4 h-4" fill="none" stroke="currentColor" viewbox="0 0 24 24">
<path d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
<span>Sign Out</span>
</a>
</div>
</nav>
</div>
<!-- Info Card: Why Shelters Ask This -->
<div class="bg-white border border-gray-200 rounded-xl p-4 shadow-sm" data-purpose="shelter-info-box">
<div class="flex items-start space-x-2.5">
<svg class="w-4 h-4 text-gray-500 mt-0.5 flex-shrink-0" fill="none" stroke="currentColor" viewbox="0 0 24 24">
<path d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
<div>
<h4 class="text-xs font-bold text-gray-900">Why Shelters Ask This</h4>
<p class="text-[11px] text-gray-600 leading-relaxed mt-1">
                Shelters verify lease compliance and living spaces prior to meet-and-greets to prevent adoption returns and ensure safety compliance across certified rescue networks.
              </p>
</div>
</div>
</div>
</aside>
<!-- Center & Right Split Column: 9 Cols total in lg -->
<div class="lg:col-span-9 grid grid-cols-1 md:grid-cols-12 gap-6 items-start">
<!-- Left/Center Inner Column: Dossier & Shelter Windows (6 cols) -->
<div class="md:col-span-6 space-y-6">
<!-- Card A: Confirmed Appointment Dossier -->
<section class="bg-white border border-gray-200 rounded-xl p-5 shadow-sm" data-purpose="confirmed-dossier-card">
<div class="flex items-center justify-between pb-3 border-b border-gray-100">
<div class="flex items-center space-x-2">
<svg class="w-4 h-4 text-gray-700" fill="none" stroke="currentColor" viewbox="0 0 24 24">
<path d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
<h3 class="text-xs font-bold text-gray-900 tracking-wide uppercase">CONFIRMED APPOINTMENT DOSSIER</h3>
</div>
<span class="text-[11px] font-semibold text-gray-500">Ref #<?= htmlspecialchars($roomRefCode) ?></span>
</div>
<!-- 2x2 Details Grid -->
<div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5 my-4">
<div class="bg-gray-50 rounded-lg p-3 border border-gray-100">
<span class="text-[10px] font-bold text-gray-400 uppercase tracking-wider block">DATE &amp; TIME WINDOW</span>
<span class="text-xs font-bold text-gray-900 block mt-0.5"><?= htmlspecialchars($interviewSlotDisplay) ?></span>
<span class="text-[11px] text-gray-600 block">45-minute virtual consultation</span>
</div>
<div class="bg-gray-50 rounded-lg p-3 border border-gray-100 space-y-2">
<div class="flex items-center justify-between gap-2">
  <span class="text-[10px] font-bold text-gray-400 uppercase tracking-wider">CONFERENCING PLATFORMS</span>
  <span class="text-[10px] font-bold px-2 py-0.5 rounded-full <?= $anyMeetingUnlocked ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' ?>">
    <?= $anyMeetingUnlocked ? ((int)$adopterMeetingLinks['unlocked_count'] . ' Unlocked') : 'Locked' ?>
  </span>
</div>
<div class="flex flex-wrap gap-1.5">
  <?php
    $adopterPlats = [
      'meet' => ['label' => 'Google Meet', 'unlockedCls' => 'bg-emerald-50 border-emerald-200 text-emerald-800 hover:bg-emerald-100'],
      'zoom' => ['label' => 'Zoom Video', 'unlockedCls' => 'bg-blue-50 border-blue-200 text-blue-800 hover:bg-blue-100'],
      'viber' => ['label' => 'WhatsApp / Viber', 'unlockedCls' => 'bg-purple-50 border-purple-200 text-purple-800 hover:bg-purple-100'],
    ];
    foreach ($adopterPlats as $pKey => $pMeta):
      $pRow = $adopterMeetingLinks[$pKey] ?? ['unlocked' => false, 'url' => '', 'display' => ''];
      $pUnlocked = !empty($pRow['unlocked']);
  ?>
    <?php if ($pUnlocked): ?>
      <button type="button" data-adopter-platform="<?= $pKey ?>" class="adopter-plat-pill px-2 py-1 rounded-md border text-[10px] font-bold inline-flex items-center gap-1 transition-colors cursor-pointer <?= $pMeta['unlockedCls'] ?>">
        <span class="w-1.5 h-1.5 rounded-full bg-current"></span>
        <span><?= htmlspecialchars($pMeta['label']) ?></span>
      </button>
    <?php else: ?>
      <span class="px-2 py-1 rounded-md border border-gray-200 bg-white text-gray-400 text-[10px] font-semibold inline-flex items-center gap-1" title="Locked until shelter coordinator adds link">
        <span>🔒</span>
        <span><?= htmlspecialchars($pMeta['label']) ?></span>
      </span>
    <?php endif; ?>
  <?php endforeach; ?>
</div>
<?php if ($anyMeetingUnlocked): ?>
<div class="flex items-center justify-between gap-2 pt-0.5">
  <button type="button" id="openVideoRoomCardBtn" class="text-[11px] font-mono font-bold text-[#E05A4F] hover:underline truncate text-left cursor-pointer" title="Open Video Lobby"><?= htmlspecialchars($activeRoomDisplay) ?></button>
  <button type="button" id="copyRoomLinkBtn" data-copy-room="<?= htmlspecialchars($activeRoomUrl) ?>" class="text-[10px] font-bold px-2 py-0.5 rounded border border-gray-200 bg-white hover:border-[#E05A4F] hover:text-[#E05A4F] text-gray-600 transition-colors shrink-0 cursor-pointer">Copy</button>
</div>
<?php else: ?>
<span class="text-[11px] text-amber-700 block">Awaiting coordinator link to unlock room access.</span>
<?php endif; ?>
</div>
<div class="bg-gray-50 rounded-lg p-3 border border-gray-100">
<span class="text-[10px] font-bold text-gray-400 uppercase tracking-wider block">ASSIGNED COUNSELOR</span>
<span class="text-xs font-bold text-gray-900 block mt-0.5"><?= htmlspecialchars($reviewerName) ?></span>
<span class="text-[11px] text-gray-600 block"><?= htmlspecialchars($reviewerPosition) ?>, <?= htmlspecialchars($reviewerHub) ?></span>
</div>
<div class="bg-gray-50 rounded-lg p-3 border border-gray-100">
<span class="text-[10px] font-bold text-gray-400 uppercase tracking-wider block">SESSION OBJECTIVE</span>
<span class="text-xs font-bold text-gray-900 block mt-0.5"><?= htmlspecialchars($sessionObjective) ?></span>
<span class="text-[11px] text-gray-600 block">Behavioral Match &amp; Home Compatibility</span>
</div>
</div>
<!-- Action Buttons -->
<div class="space-y-2 pt-2">
<div class="flex flex-col sm:flex-row gap-2">
<a href="Dashboard_MeetAndGreet.php<?= htmlspecialchars($appQuery) ?>&amp;download_ics=1" class="flex-1 py-2 px-3 border border-gray-300 rounded-lg text-xs font-bold text-gray-800 hover:bg-gray-50 hover:border-gray-900 flex items-center justify-center gap-1.5 transition-colors">
<svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewbox="0 0 24 24" aria-hidden="true">
<path d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
                  Add to Calendar (.ics)
                </a>
<button id="rescheduleSessionBtn" class="flex-1 py-2 px-3 border border-gray-300 rounded-lg text-xs font-bold text-gray-800 hover:bg-gray-50 flex items-center justify-center gap-1.5 transition-colors cursor-pointer" type="button">
<svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewbox="0 0 24 24">
<path d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
                  Reschedule Session
                </button>
</div>
<?php if (!$isFinalized): ?>
<div class="text-center pt-1">
<a class="text-[11px] font-semibold text-gray-500 hover:text-red-600 transition-colors" href="Dashboard_userProfile.php<?= htmlspecialchars($appQuery) ?>#withdraw">
                  Cancel Appointment / Withdraw
                </a>
</div>
<?php endif; ?>
</div>
</section>
<!-- Card B: Authorized Shelter Windows -->
<section id="shelter-windows" class="bg-white border border-gray-200 rounded-xl p-5 shadow-sm" data-purpose="shelter-windows-card">
<div class="flex items-center justify-between pb-3 border-b border-gray-100">
<div class="flex items-center space-x-2">
<svg class="w-4 h-4 text-gray-700" fill="none" stroke="currentColor" viewbox="0 0 24 24">
<path d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
<h3 class="text-xs font-bold text-gray-900 tracking-wide uppercase">AUTHORIZED SHELTER WINDOWS</h3>
</div>
<span class="text-[10px] font-bold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded">Direct Shelter Sync</span>
</div>
<!-- Month / Range Selector -->
<div class="flex items-center justify-between my-3 px-2 py-1.5 bg-gray-50 rounded-lg border border-gray-200">
<button id="prevWindowBtn" aria-label="Previous schedule window" class="text-gray-500 hover:text-gray-900 disabled:opacity-30 p-1" type="button">
<svg class="w-4 h-4" fill="none" stroke="currentColor" viewbox="0 0 24 24">
<path d="M15 19l-7-7 7-7" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
</button>
<span id="windowMonthHeader" class="text-xs font-bold text-gray-800 tracking-wider">
                <?= htmlspecialchars($scheduleWindows[0][0]['month_label']) ?> — SHELTER AVAILABILITIES
              </span>
<button id="nextWindowBtn" aria-label="Next schedule window" class="text-gray-500 hover:text-gray-900 disabled:opacity-30 p-1" type="button">
<svg class="w-4 h-4" fill="none" stroke="currentColor" viewbox="0 0 24 24">
<path d="M9 5l7 7-7 7" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
</button>
</div>
<form id="rescheduleSlotForm" method="POST" action="Dashboard_MeetAndGreet.php<?= htmlspecialchars($appQuery) ?>">
<input type="hidden" name="action" value="reschedule_slot"/>
<input type="hidden" name="app_ref" value="<?= htmlspecialchars($appRef) ?>"/>
<input type="hidden" name="selected_slot" id="selectedSlotInput" value="<?= htmlspecialchars($interviewSlotDisplay) ?>"/>

<?php foreach ($scheduleWindows as $winIdx => $days): ?>
<!-- 3 Day Columns Grid (Window <?= $winIdx + 1 ?>) -->
<div class="schedule-window-grid grid grid-cols-3 gap-2 text-center my-3 <?= $winIdx > 0 ? 'hidden' : '' ?>" data-window-index="<?= $winIdx ?>" data-month-label="<?= htmlspecialchars($days[0]['month_label']) ?>">
<?php foreach ($days as $day): ?>
<div class="border border-gray-200 rounded-lg p-2 bg-gray-50/50">
<div class="text-[10px] font-bold text-gray-400 uppercase"><?= htmlspecialchars($day['dow']) ?></div>
<div class="text-xs font-extrabold text-gray-900 mb-2"><?= htmlspecialchars($day['short_date']) ?></div>
<div class="space-y-1.5">
<?php foreach ($day['slots'] as $slot): ?>
<?php $isCurrentSlot = strcasecmp($slot['full'], $interviewSlotDisplay) === 0; ?>
<button type="button"
        data-slot="<?= htmlspecialchars($slot['full']) ?>"
        data-time-label="<?= htmlspecialchars($slot['time']) ?>"
        <?= $isFinalized ? 'disabled' : '' ?>
        class="slot-choice-btn w-full py-1.5 px-1 text-[11px] rounded transition-colors flex items-center justify-center gap-1 <?= $isCurrentSlot ? 'bg-[#E05A4F] text-white font-bold shadow-xs' : 'bg-white border border-gray-200 text-gray-700 hover:border-gray-400 font-medium' ?>">
  <span><?= htmlspecialchars($slot['time']) ?></span>
  <?php if ($isCurrentSlot): ?>
    <span class="slot-active-tag text-[9px] bg-white/20 px-1 rounded uppercase">ACTIVE</span>
  <?php endif; ?>
</button>
<?php endforeach; ?>
</div>
</div>
<?php endforeach; ?>
</div>
<?php endforeach; ?>

<!-- Footer note & Confirm button -->
<div class="pt-3 border-t border-gray-100 flex flex-col sm:flex-row items-center justify-between gap-3">
<span id="selectedSlotHint" class="text-[11px] text-gray-500 text-center sm:text-left">
                Free rescheduling up to 24 hours before your session.
              </span>
<button id="confirmSlotBtn"
        class="w-full sm:w-auto px-4 py-2 border border-gray-800 text-gray-900 hover:bg-gray-900 hover:text-white disabled:opacity-40 disabled:cursor-not-allowed rounded-lg text-xs font-bold transition-all"
        type="submit"
        disabled>
                Confirm New Time Slot
              </button>
</div>
</form>
</section>
</div>
<!-- Right Inner Column: Pet Snapshot & Checklist (6 cols) -->
<div class="md:col-span-6 space-y-6">
<!-- Card C: Pet Snapshot Dossier -->
<section class="bg-white border border-gray-200 rounded-xl p-5 shadow-sm" data-purpose="pet-snapshot-card">
<div class="flex items-center justify-between pb-3 border-b border-gray-100">
<div class="flex items-center space-x-2">
<svg class="w-4 h-4 text-gray-700" fill="none" stroke="currentColor" viewbox="0 0 24 24">
<path d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
<h3 class="text-xs font-bold text-gray-900 tracking-wide uppercase">PET SNAPSHOT DOSSIER</h3>
</div>
<span class="text-[11px] font-semibold text-gray-500">Animal-ID <?= htmlspecialchars($petCode) ?></span>
</div>
<!-- Pet Photo Showcase -->
<div class="relative rounded-lg overflow-hidden my-3 border border-gray-200 bg-gray-100">
<img alt="<?= htmlspecialchars($petTarget) ?>" class="w-full h-48 object-cover object-center" loading="lazy" decoding="async" src="<?= htmlspecialchars($petPhotoUrl) ?>" onerror="this.onerror=null;this.src='<?= htmlspecialchars($fallbackPetPhoto) ?>';"/>
<div class="absolute bottom-2 left-2 bg-[#1F1F1F]/90 text-white text-[10px] font-bold px-2 py-0.5 rounded tracking-wide backdrop-blur-xs">
                <?= htmlspecialchars($petGenderBadge) ?>
              </div>
</div>
<!-- Stats 2-column Pills -->
<div class="grid grid-cols-2 gap-3 mb-3">
<div class="bg-gray-50 border border-gray-100 p-2.5 rounded-lg">
<span class="text-[10px] font-bold text-gray-400 uppercase tracking-wider block">BREED PROFILE</span>
<span class="text-xs font-bold text-gray-900 block mt-0.5"><?= htmlspecialchars($petBreed) ?></span>
</div>
<div class="bg-gray-50 border border-gray-100 p-2.5 rounded-lg">
<span class="text-[10px] font-bold text-gray-400 uppercase tracking-wider block">AGE / SIZE</span>
<span class="text-xs font-bold text-gray-900 block mt-0.5"><?= htmlspecialchars($petAgeSize) ?></span>
</div>
</div>
<!-- Behavior & Disposition Note -->
<div class="bg-gray-50 rounded-lg p-3 border border-gray-100 mb-4 text-xs">
<span class="font-bold text-gray-900 block mb-1">Behavior &amp; Disposition Note:</span>
<p class="text-gray-600 leading-relaxed text-[11px]">
                <?= htmlspecialchars($petBehaviorNote) ?>
              </p>
</div>
<!-- 45-Minute Session Agenda -->
<div>
<span class="text-[10px] font-bold text-gray-400 uppercase tracking-wider block mb-2">45-MINUTE SESSION AGENDA</span>
<ol class="space-y-2 text-xs">
<li class="flex items-start gap-2.5">
<span class="w-5 h-5 rounded-full bg-gray-200 text-gray-700 text-[10px] font-bold flex items-center justify-center flex-shrink-0 mt-0.5">1</span>
<p class="text-gray-700">
<strong class="text-gray-900 font-semibold">10 min:</strong> Identity &amp; living environment verification
                  </p>
</li>
<li class="flex items-start gap-2.5">
<span class="w-5 h-5 rounded-full bg-gray-200 text-gray-700 text-[10px] font-bold flex items-center justify-center flex-shrink-0 mt-0.5">2</span>
<p class="text-gray-700">
<strong class="text-gray-900 font-semibold">20 min:</strong> Live camera introduction with <?= htmlspecialchars($petTarget) ?> &amp; interaction test
                  </p>
</li>
<li class="flex items-start gap-2.5">
<span class="w-5 h-5 rounded-full bg-gray-200 text-gray-700 text-[10px] font-bold flex items-center justify-center flex-shrink-0 mt-0.5">3</span>
<p class="text-gray-700">
<strong class="text-gray-900 font-semibold">15 min:</strong> Q&amp;A regarding diet, vaccination schedule, and transition
                  </p>
</li>
</ol>
</div>
</section>
<!-- Card D: Preparation Checklist -->
<section id="prep-checklist" class="bg-white border border-gray-200 rounded-xl p-5 shadow-sm" data-purpose="preparation-checklist-card">
<div class="flex items-center justify-between pb-3 border-b border-gray-100">
<div class="flex items-center space-x-2">
<svg class="w-4 h-4 text-gray-700" fill="none" stroke="currentColor" viewbox="0 0 24 24">
<path d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" stroke-linecap="round" stroke-linejoin="round" stroke-width="2"></path>
</svg>
<h3 class="text-xs font-bold text-gray-900 tracking-wide uppercase">PREPARATION CHECKLIST</h3>
</div>
<span id="checklistCountBadge" class="text-[10px] font-bold <?= $checklistCompletedCount === 3 ? 'text-emerald-700 bg-emerald-100' : 'text-gray-600 bg-gray-100' ?> px-2 py-0.5 rounded"><?= $checklistCompletedCount ?> of 3 Completed</span>
</div>
<!-- Checklist Form -->
<form method="POST" action="Dashboard_MeetAndGreet.php<?= htmlspecialchars($appQuery) ?>" id="prepChecklistForm">
<input type="hidden" name="action" value="save_checklist"/>
<input type="hidden" name="app_ref" value="<?= htmlspecialchars($appRef) ?>"/>
<div class="space-y-3 my-4">
<!-- Item 1 -->
<label class="prep-check-row p-3 rounded-lg <?= $checkTech ? 'border border-emerald-200 bg-emerald-50/30' : 'border border-gray-200 bg-white' ?> flex items-start gap-3 cursor-pointer transition-colors">
<input name="check_tech" value="1" <?= $checkTech ? 'checked' : '' ?> class="prep-check-input mt-0.5 rounded text-[#E05A4F] focus:ring-[#E05A4F] w-4 h-4 cursor-pointer" type="checkbox"/>
<div>
<h4 class="text-xs font-bold text-gray-900 leading-tight">High-speed internet &amp; working camera tested</h4>
<p class="text-[11px] text-gray-600 mt-0.5">Audio/video hardware benchmarked via browser check.</p>
</div>
</label>
<!-- Item 2 -->
<label class="prep-check-row p-3 rounded-lg <?= $checkRoom ? 'border border-emerald-200 bg-emerald-50/30' : 'border border-gray-200 bg-white' ?> flex items-start gap-3 cursor-pointer transition-colors">
<input name="check_room" value="1" <?= $checkRoom ? 'checked' : '' ?> class="prep-check-input mt-0.5 rounded text-[#E05A4F] focus:ring-[#E05A4F] w-4 h-4 cursor-pointer" type="checkbox"/>
<div>
<h4 class="text-xs font-bold text-gray-900 leading-tight">Quiet, well-lit room selected for video call</h4>
<p class="text-[11px] text-gray-600 mt-0.5">Ensure good lighting so the animal's behavior is clear.</p>
</div>
</label>
<!-- Item 3 -->
<label class="prep-check-row p-3 rounded-lg <?= $checkPets ? 'border border-emerald-200 bg-emerald-50/30' : 'border-2 border-gray-800 bg-white' ?> flex items-start gap-3 cursor-pointer transition-colors">
<input name="check_pets" value="1" <?= $checkPets ? 'checked' : '' ?> class="prep-check-input mt-0.5 rounded text-[#E05A4F] focus:ring-[#E05A4F] w-4 h-4 cursor-pointer" type="checkbox"/>
<div>
<h4 class="text-xs font-bold text-gray-900 leading-tight">Resident Pets Introduction setup ready</h4>
<p class="text-[11px] text-gray-600 mt-0.5">Have your resident pets nearby for a brief video greeting if comfortable.</p>
</div>
</label>
</div>
<div class="mb-4 flex justify-end">
<button type="submit" class="px-4 py-2 bg-[#1F1F1F] hover:bg-black text-white text-xs font-bold rounded-lg transition-colors">
  Save Checklist Progress
</button>
</div>
</form>
<!-- Coordinator Direct Hotline Footer -->
<div class="pt-3 border-t border-gray-100 flex items-center justify-between">
<div>
<span class="text-[10px] font-bold text-gray-400 uppercase tracking-wider block">COORDINATOR DIRECT HOTLINE</span>
<span class="text-xs font-bold text-gray-900 block mt-0.5">+63 (2) 8912-4567</span>
</div>
<a href="tel:+63289124567" class="px-3 py-1.5 border border-gray-300 hover:border-gray-900 text-xs font-bold text-gray-800 rounded-lg transition-colors inline-flex items-center">
                Call Shelter
              </a>
</div>
</section>
<!-- Need to adjust plans footer box -->
<div id="callback-desk" class="bg-white border border-gray-200 rounded-xl p-4 shadow-sm text-xs space-y-3">
<div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-2">
<div>
<span class="text-[10px] font-bold text-gray-400 uppercase tracking-wider block">NEED TO ADJUST YOUR PLANS?</span>
<button id="openMgCallbackBtn" type="button" class="font-bold text-[#E05A4F] hover:underline transition-colors mt-0.5 inline-flex items-center gap-1 cursor-pointer">
                Request Counselor Callback →
              </button>
</div>
<?php if (!$isFinalized): ?>
<a class="text-[11px] font-semibold text-gray-500 hover:text-red-600 transition-colors" href="Dashboard_userProfile.php<?= htmlspecialchars($appQuery) ?>#withdraw">
              Withdraw Application <?= htmlspecialchars($appRef) ?>
            </a>
<?php else: ?>
<span class="text-[11px] font-semibold text-emerald-700">Adoption Finalized</span>
<?php endif; ?>
</div>
<?php if (!empty($savedCallbacks)): ?>
<div class="pt-3 border-t border-gray-100 space-y-2">
  <span class="text-[10px] font-bold text-gray-400 uppercase tracking-wider block">LOGGED CALLBACK REQUESTS (<?= count($savedCallbacks) ?>)</span>
  <?php foreach (array_slice($savedCallbacks, 0, 3) as $cbItem): ?>
  <div class="bg-gray-50 border border-gray-200/80 rounded-lg px-3 py-2 flex flex-wrap items-center justify-between gap-2">
    <div>
      <span class="font-bold text-gray-900 font-mono"><?= htmlspecialchars((string)($cbItem['ticket'] ?? 'CB')) ?></span>
      <span class="text-gray-600">• <?= htmlspecialchars((string)($cbItem['phone'] ?? '')) ?> (<?= htmlspecialchars((string)($cbItem['window'] ?? '')) ?>)</span>
      <?php if (!empty($cbItem['note'])): ?>
        <p class="text-[11px] text-gray-500 mt-0.5">"<?= htmlspecialchars((string)$cbItem['note']) ?>"</p>
      <?php endif; ?>
    </div>
    <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 uppercase"><?= htmlspecialchars((string)($cbItem['status'] ?? 'Requested')) ?></span>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>
</div>
</div>
</div>
</div>

<!-- Native Video Meet & Greet Room Dialog (100% Offline-Safe Lobby + Live Local Webcam Preview) -->
<dialog id="videoCallRoomDialog" closedby="any" aria-labelledby="videoCallTitle" class="p-0 rounded-2xl border border-gray-800 shadow-2xl w-[94vw] max-w-3xl bg-[#16171A] text-white m-auto overflow-hidden">
  <div class="px-5 py-4 bg-[#1F2126] border-b border-gray-800 flex items-center justify-between gap-3">
    <div>
      <div class="flex items-center gap-2">
        <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
        <span class="text-[10px] font-bold uppercase tracking-wider text-emerald-300">ADOPTLY SECURE VIDEO LOBBY • <?= htmlspecialchars($roomRefCode) ?></span>
      </div>
      <h1 id="videoCallTitle" class="text-base font-bold text-white mt-0.5">Virtual Meet &amp; Greet with <?= htmlspecialchars($petTarget) ?></h1>
    </div>
    <form method="dialog" class="m-0">
      <button type="submit" aria-label="Leave video room" class="w-8 h-8 rounded-lg bg-white/10 hover:bg-white/20 text-white font-bold flex items-center justify-center cursor-pointer">✕</button>
    </form>
  </div>
  <div class="p-5 space-y-4">
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
      <!-- Adopter Local Camera Tile -->
      <div class="relative rounded-xl overflow-hidden bg-[#0E0F12] border border-gray-800 aspect-video flex items-center justify-center">
        <video id="mgLocalVideo" autoplay playsinline muted class="hidden w-full h-full object-cover"></video>
        <div id="mgCameraPlaceholder" class="text-center px-4 space-y-2">
          <div class="w-12 h-12 rounded-full bg-[#E05A4F]/20 text-[#E05A4F] mx-auto flex items-center justify-center font-bold text-lg">🎥</div>
          <p class="text-xs font-bold text-white"><?= htmlspecialchars($applicantName) ?> (You)</p>
          <p id="mgCameraStatusText" class="text-[11px] text-gray-400">Camera standby — click "Enable Camera Preview" to test your webcam locally.</p>
        </div>
        <span id="mgMicBadge" class="absolute bottom-2.5 left-2.5 px-2.5 py-1 rounded-full bg-black/70 text-[10px] font-semibold text-emerald-300 border border-white/10">Mic Active</span>
      </div>
      <!-- Shelter Counselor & Pet Tile -->
      <div class="relative rounded-xl overflow-hidden bg-[#1F2126] border border-gray-800 aspect-video flex flex-col justify-between p-4">
        <div class="flex items-center gap-3">
          <img src="<?= htmlspecialchars($petPhotoUrl) ?>" onerror="this.onerror=null;this.src='<?= htmlspecialchars($fallbackPetPhoto) ?>';" alt="<?= htmlspecialchars($petTarget) ?>" class="w-14 h-14 rounded-xl object-cover border border-white/15 shrink-0">
          <div class="min-w-0">
            <span class="text-[10px] font-bold uppercase tracking-wider text-[#FFE1DD] block">SHELTER HOST</span>
            <p class="text-sm font-bold text-white truncate"><?= htmlspecialchars($reviewerName) ?></p>
            <p class="text-[11px] text-gray-400 truncate"><?= htmlspecialchars($reviewerPosition) ?> • <?= htmlspecialchars($petTarget) ?></p>
          </div>
        </div>
        <div class="bg-black/35 rounded-lg p-3 border border-white/10 text-[11px] space-y-1">
          <div class="flex justify-between gap-2"><span class="text-gray-400">Scheduled Slot:</span><span class="font-semibold text-white text-right"><?= htmlspecialchars($interviewSlotDisplay) ?></span></div>
          <div class="flex justify-between gap-2"><span class="text-gray-400">Active Platform:</span><span id="mgModalPlatformLabel" class="font-bold text-emerald-300"><?= htmlspecialchars($activePlatformLabel) ?></span></div>
          <div class="flex justify-between gap-2"><span class="text-gray-400">Meeting Link:</span><span id="mgModalRoomDisplay" class="font-mono text-[#FFE1DD] truncate"><?= htmlspecialchars($activeRoomDisplay) ?></span></div>
          <div class="flex justify-between gap-2"><span class="text-gray-400">Session Status:</span><span class="font-bold text-emerald-300"><?= $savedCheckin ? 'Adopter Checked In' : 'Unlocked • Ready to Join' ?></span></div>
        </div>
      </div>
    </div>

    <?php if ($anyMeetingUnlocked): ?>
    <!-- Direct Launch Links for Every Admin-Unlocked Platform -->
    <div class="bg-white/5 border border-white/10 rounded-xl p-3 flex flex-wrap items-center justify-between gap-2">
      <span class="text-[11px] font-semibold text-gray-300">Unlocked Meeting Channels:</span>
      <div class="flex flex-wrap items-center gap-2">
        <?php if (!empty($adopterMeetingLinks['meet']['unlocked'])): ?>
          <a href="<?= htmlspecialchars((string)$adopterMeetingLinks['meet']['url']) ?>" target="_blank" rel="noopener noreferrer" class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold inline-flex items-center gap-1.5 transition">Open Google Meet ↗</a>
        <?php endif; ?>
        <?php if (!empty($adopterMeetingLinks['zoom']['unlocked'])): ?>
          <a href="<?= htmlspecialchars((string)$adopterMeetingLinks['zoom']['url']) ?>" target="_blank" rel="noopener noreferrer" class="px-3 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-500 text-white text-xs font-bold inline-flex items-center gap-1.5 transition">Open Zoom Video ↗</a>
        <?php endif; ?>
        <?php if (!empty($adopterMeetingLinks['viber']['unlocked'])): ?>
          <a href="<?= htmlspecialchars((string)$adopterMeetingLinks['viber']['url']) ?>" target="_blank" rel="noopener noreferrer" class="px-3 py-1.5 rounded-lg bg-purple-600 hover:bg-purple-500 text-white text-xs font-bold inline-flex items-center gap-1.5 transition">Open WhatsApp / Viber ↗</a>
        <?php endif; ?>
      </div>
    </div>
    <?php endif; ?>

    <!-- Video Controls Bar -->
    <div class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-gray-800">
      <div class="flex flex-wrap items-center gap-2">
        <button type="button" id="mgToggleCamBtn" class="px-3.5 py-2 rounded-lg bg-white/10 hover:bg-white/20 text-xs font-semibold text-white transition cursor-pointer">Enable Camera Preview</button>
        <button type="button" id="mgToggleMicBtn" class="px-3.5 py-2 rounded-lg bg-white/10 hover:bg-white/20 text-xs font-semibold text-white transition cursor-pointer">Mute Mic</button>
        <button type="button" id="mgCopyRoomModalBtn" data-copy-room="<?= htmlspecialchars($activeRoomUrl) ?>" class="px-3.5 py-2 rounded-lg bg-white/10 hover:bg-white/20 text-xs font-semibold text-white transition cursor-pointer">Copy Meeting Link</button>
      </div>
      <form method="POST" action="Dashboard_MeetAndGreet.php<?= htmlspecialchars($appQuery) ?>" class="flex items-center gap-2 m-0">
        <input type="hidden" name="action" value="log_video_checkin">
        <input type="hidden" name="app_ref" value="<?= htmlspecialchars($appRef) ?>">
        <input type="hidden" name="room_code" value="<?= htmlspecialchars($roomRefCode) ?>">
        <input type="hidden" id="mgDeviceStatusInput" name="device_status" value="Lobby Ready (Audio Active)">
        <button type="submit" autofocus class="px-4 py-2 rounded-lg bg-[#E05A4F] hover:bg-[#cd4f45] text-xs font-bold text-white shadow-sm transition cursor-pointer">
          <?= $savedCheckin ? 'Update Lobby Check-In' : 'Check In & Notify Counselor' ?>
        </button>
      </form>
    </div>
  </div>
</dialog>

<!-- Native Request Counselor Callback Dialog -->
<dialog id="mgCallbackDialog" closedby="any" aria-labelledby="mgCallbackTitle" class="p-0 rounded-2xl border border-gray-200 shadow-2xl w-[94vw] max-w-lg bg-white text-gray-900 m-auto overflow-hidden">
  <div class="px-6 py-4 bg-[#1F1F1F] text-white flex items-center justify-between gap-3">
    <div>
      <span class="text-[10px] font-bold uppercase tracking-wider text-gray-400 block">MEET &amp; GREET COORDINATION DESK</span>
      <h1 id="mgCallbackTitle" class="text-base font-bold text-white mt-0.5">Request Counselor Callback</h1>
    </div>
    <form method="dialog" class="m-0">
      <button type="submit" aria-label="Close callback request dialog" class="w-8 h-8 rounded-lg bg-white/10 hover:bg-white/20 text-white font-bold flex items-center justify-center cursor-pointer">✕</button>
    </form>
  </div>
  <form method="POST" action="Dashboard_MeetAndGreet.php<?= htmlspecialchars($appQuery) ?>" class="p-6 space-y-4 text-xs">
    <input type="hidden" name="action" value="request_callback">
    <input type="hidden" name="app_ref" value="<?= htmlspecialchars($appRef) ?>">
    <p class="text-gray-600 leading-relaxed">
      Need to adjust your video Meet &amp; Greet for <strong><?= htmlspecialchars($petTarget) ?></strong> or ask <strong><?= htmlspecialchars($reviewerName) ?></strong> a question before your call? Leave your number below.
    </p>
    <div>
      <label for="mgCallbackPhone" class="block text-[11px] font-bold uppercase tracking-wider text-gray-600 mb-1">Reachable Phone Number *</label>
      <input id="mgCallbackPhone" name="callback_phone" type="tel" required autofocus value="<?= htmlspecialchars($adopterPhoneDefault) ?>" placeholder="+63 917 555 0199" class="w-full px-3.5 py-2.5 rounded-lg border border-gray-300 text-xs focus:outline-none focus:ring-2 focus:ring-[#E05A4F]/30 focus:border-[#E05A4F]">
    </div>
    <div>
      <label for="mgCallbackWindow" class="block text-[11px] font-bold uppercase tracking-wider text-gray-600 mb-1">Preferred Callback Window</label>
      <select id="mgCallbackWindow" name="callback_window" class="w-full px-3.5 py-2.5 rounded-lg border border-gray-300 text-xs bg-white focus:outline-none focus:ring-2 focus:ring-[#E05A4F]/30 focus:border-[#E05A4F]">
        <option value="Morning (9:00 AM – 12:00 PM PHT)">Morning (9:00 AM – 12:00 PM PHT)</option>
        <option value="Afternoon (1:00 PM – 4:00 PM PHT)" selected>Afternoon (1:00 PM – 4:00 PM PHT)</option>
        <option value="Late Afternoon (4:00 PM – 6:00 PM PHT)">Late Afternoon (4:00 PM – 6:00 PM PHT)</option>
      </select>
    </div>
    <div>
      <label for="mgCallbackNote" class="block text-[11px] font-bold uppercase tracking-wider text-gray-600 mb-1">Brief Note / Question (Optional)</label>
      <textarea id="mgCallbackNote" name="callback_note" rows="3" placeholder="e.g. Would like to include our family member or ask about pet temperament..." class="w-full px-3.5 py-2.5 rounded-lg border border-gray-300 text-xs focus:outline-none focus:ring-2 focus:ring-[#E05A4F]/30 focus:border-[#E05A4F] resize-y"></textarea>
    </div>
    <div class="flex items-center justify-end gap-2 pt-2 border-t border-gray-100">
      <button type="button" id="cancelMgCallbackBtn" class="px-4 py-2 rounded-lg border border-gray-200 bg-white hover:bg-gray-50 text-xs font-semibold text-gray-700 cursor-pointer">Cancel</button>
      <button type="submit" class="px-4 py-2 rounded-lg bg-[#E05A4F] hover:bg-[#cd4f45] text-xs font-bold text-white shadow-sm cursor-pointer">Submit Callback Request</button>
    </div>
  </form>
</dialog>

<style>
  #videoCallRoomDialog:modal,
  #mgCallbackDialog:modal {
    overscroll-behavior: contain;
  }
  #videoCallRoomDialog::backdrop,
  #mgCallbackDialog::backdrop {
    overflow: hidden;
    overscroll-behavior: contain;
    background: rgba(17, 24, 39, 0.62);
    backdrop-filter: blur(4px);
  }
</style>
</main>
<!-- END: MainContent -->
<div id="footer-placeholder"></div>
<script src="Js/Components.js"></script>
<script>
(function () {
  // Smooth scroll triggers for Modify Schedule / Reschedule Session
  function scrollToScheduler() {
    const el = document.getElementById('shelter-windows');
    if (el) {
      el.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
  }
  const modifyBtn = document.getElementById('modifyScheduleBtn');
  const reschedBtn = document.getElementById('rescheduleSessionBtn');
  if (modifyBtn) modifyBtn.addEventListener('click', scrollToScheduler);
  if (reschedBtn) reschedBtn.addEventListener('click', scrollToScheduler);

  // Schedule window paging (Prev / Next)
  const grids = Array.from(document.querySelectorAll('.schedule-window-grid'));
  const prevBtn = document.getElementById('prevWindowBtn');
  const nextBtn = document.getElementById('nextWindowBtn');
  const monthHeader = document.getElementById('windowMonthHeader');
  let activeWinIdx = 0;

  function updateWindowView() {
    grids.forEach(function (g, i) {
      g.classList.toggle('hidden', i !== activeWinIdx);
    });
    if (monthHeader && grids[activeWinIdx]) {
      monthHeader.textContent = (grids[activeWinIdx].getAttribute('data-month-label') || '') + ' — SHELTER AVAILABILITIES';
    }
    if (prevBtn) prevBtn.disabled = activeWinIdx <= 0;
    if (nextBtn) nextBtn.disabled = activeWinIdx >= grids.length - 1;
  }
  if (prevBtn) {
    prevBtn.addEventListener('click', function () {
      if (activeWinIdx > 0) {
        activeWinIdx--;
        updateWindowView();
      }
    });
  }
  if (nextBtn) {
    nextBtn.addEventListener('click', function () {
      if (activeWinIdx < grids.length - 1) {
        activeWinIdx++;
        updateWindowView();
      }
    });
  }
  if (grids.length) updateWindowView();

  // Calendar slot selection & Confirm New Time Slot activation
  const slotBtns = Array.from(document.querySelectorAll('.slot-choice-btn'));
  const slotInput = document.getElementById('selectedSlotInput');
  const confirmBtn = document.getElementById('confirmSlotBtn');
  const slotHint = document.getElementById('selectedSlotHint');
  const initialSlot = slotInput ? slotInput.value : '';

  slotBtns.forEach(function (btn) {
    btn.addEventListener('click', function () {
      if (btn.disabled) return;
      const chosen = btn.getAttribute('data-slot') || '';
      if (!chosen) return;

      slotBtns.forEach(function (b) {
        b.className = 'slot-choice-btn w-full py-1.5 px-1 text-[11px] rounded transition-colors flex items-center justify-center gap-1 bg-white border border-gray-200 text-gray-700 hover:border-gray-400 font-medium';
        const tag = b.querySelector('.slot-active-tag');
        if (tag) tag.remove();
      });

      btn.className = 'slot-choice-btn w-full py-1.5 px-1 text-[11px] rounded transition-colors flex items-center justify-center gap-1 bg-[#E05A4F] text-white font-bold shadow-xs';
      const badge = document.createElement('span');
      badge.className = 'slot-active-tag text-[9px] bg-white/20 px-1 rounded uppercase';
      badge.textContent = chosen === initialSlot ? 'ACTIVE' : 'SELECTED';
      btn.appendChild(badge);

      if (slotInput) slotInput.value = chosen;
      if (confirmBtn) {
        confirmBtn.disabled = false;
      }
      if (slotHint) {
        slotHint.textContent = 'Selected slot: ' + chosen;
      }
    });
  });

  // Live Preparation Checklist counter & row styling
  const checkInputs = Array.from(document.querySelectorAll('.prep-check-input'));
  const countBadge = document.getElementById('checklistCountBadge');
  function updateChecklistCounter() {
    let checked = 0;
    checkInputs.forEach(function (inp) {
      if (inp.checked) checked++;
      const row = inp.closest('.prep-check-row');
      if (row) {
        row.className = 'prep-check-row p-3 rounded-lg flex items-start gap-3 cursor-pointer transition-colors ' +
          (inp.checked ? 'border border-emerald-200 bg-emerald-50/30' : 'border border-gray-200 bg-white');
      }
    });
    if (countBadge) {
      countBadge.textContent = checked + ' of ' + checkInputs.length + ' Completed';
      countBadge.className = 'text-[10px] font-bold px-2 py-0.5 rounded ' +
        (checked === checkInputs.length ? 'text-emerald-700 bg-emerald-100' : 'text-gray-600 bg-gray-100');
    }
  }
  checkInputs.forEach(function (inp) {
    inp.addEventListener('change', updateChecklistCounter);
  });

  // Helper for closedby="any" fallback on older browsers
  function attachOutsideClose(dlg, onCloseExtra) {
    if (!dlg) return;
    dlg.addEventListener('close', function () {
      dlg.returnValue = '';
      if (typeof onCloseExtra === 'function') onCloseExtra();
    });
    if (!('closedBy' in HTMLDialogElement.prototype)) {
      const outside = function (e) {
        const r = dlg.getBoundingClientRect();
        return e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom;
      };
      let downOut = false;
      dlg.addEventListener('pointerdown', function (e) { downOut = outside(e); });
      dlg.addEventListener('pointerup', function (e) { if (downOut && outside(e)) dlg.close(); });
    }
  }

  // Copy Room Link controls
  function copyText(text, btn) {
    const done = function (ok) {
      const orig = btn.textContent;
      btn.textContent = ok ? 'Copied!' : text;
      setTimeout(function () { btn.textContent = orig; }, 1700);
    };
    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(text).then(function () { done(true); }).catch(function () { done(false); });
      return;
    }
    try {
      const ta = document.createElement('textarea');
      ta.value = text;
      ta.style.cssText = 'position:fixed;left:-9999px;top:0;opacity:0;';
      document.body.appendChild(ta);
      ta.select();
      const ok = document.execCommand('copy');
      ta.remove();
      done(ok);
    } catch (err) {
      done(false);
    }
  }
  document.querySelectorAll('[data-copy-room]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      copyText(btn.getAttribute('data-copy-room') || '', btn);
    });
  });

  // Video Meet & Greet Lobby Modal + Local Camera Preview
  const videoDlg = document.getElementById('videoCallRoomDialog');
  const joinBtn = document.getElementById('joinVideoCallBtn');
  const openRoomCardBtn = document.getElementById('openVideoRoomCardBtn');
  const toggleCamBtn = document.getElementById('mgToggleCamBtn');
  const toggleMicBtn = document.getElementById('mgToggleMicBtn');
  const localVideo = document.getElementById('mgLocalVideo');
  const camPlaceholder = document.getElementById('mgCameraPlaceholder');
  const camStatusText = document.getElementById('mgCameraStatusText');
  const micBadge = document.getElementById('mgMicBadge');
  const deviceStatusInput = document.getElementById('mgDeviceStatusInput');
  let localStream = null;
  let micMuted = false;

  function updateDeviceStatusField() {
    if (!deviceStatusInput) return;
    const camState = localStream ? 'Camera Live' : 'Camera Standby';
    const micState = micMuted ? 'Mic Muted' : 'Audio Active';
    deviceStatusInput.value = camState + ' • ' + micState;
  }

  function stopLocalCamera() {
    if (localStream) {
      localStream.getTracks().forEach(function (t) { t.stop(); });
      localStream = null;
    }
    if (localVideo) {
      localVideo.srcObject = null;
      localVideo.classList.add('hidden');
    }
    if (camPlaceholder) camPlaceholder.classList.remove('hidden');
    if (toggleCamBtn) toggleCamBtn.textContent = 'Enable Camera Preview';
    updateDeviceStatusField();
  }

  async function toggleLocalCamera() {
    if (localStream) {
      stopLocalCamera();
      if (camStatusText) camStatusText.textContent = 'Camera turned off. Click "Enable Camera Preview" to turn back on.';
      return;
    }
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
      if (camStatusText) camStatusText.textContent = 'Local camera preview unavailable in this browser — you can still check in to the lobby.';
      return;
    }
    try {
      localStream = await navigator.mediaDevices.getUserMedia({ video: true, audio: false });
      if (localVideo) {
        localVideo.srcObject = localStream;
        localVideo.classList.remove('hidden');
      }
      if (camPlaceholder) camPlaceholder.classList.add('hidden');
      if (toggleCamBtn) toggleCamBtn.textContent = 'Stop Camera';
      updateDeviceStatusField();
    } catch (err) {
      if (camStatusText) camStatusText.textContent = 'No webcam detected or camera access declined — audio-only check-in is ready.';
    }
  }

  function openVideoRoom(preferredPlat) {
    const unlockedLinks = <?= json_encode($adopterMeetingLinks, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
    if (!unlockedLinks || !unlockedLinks.any_unlocked) return;
    if (preferredPlat && unlockedLinks[preferredPlat] && unlockedLinks[preferredPlat].unlocked) {
      const lblMap = { meet: 'Google Meet', zoom: 'Zoom Video', viber: 'WhatsApp / Viber' };
      const modalPlatEl = document.getElementById('mgModalPlatformLabel');
      const modalDispEl = document.getElementById('mgModalRoomDisplay');
      const modalCopyEl = document.getElementById('mgCopyRoomModalBtn');
      const cardLinkEl = document.getElementById('openVideoRoomCardBtn');
      const cardCopyEl = document.getElementById('copyRoomLinkBtn');
      if (modalPlatEl) modalPlatEl.textContent = lblMap[preferredPlat] || 'Video Call';
      if (modalDispEl) modalDispEl.textContent = unlockedLinks[preferredPlat].display || unlockedLinks[preferredPlat].url;
      if (modalCopyEl) modalCopyEl.setAttribute('data-copy-room', unlockedLinks[preferredPlat].url);
      if (cardLinkEl) cardLinkEl.textContent = unlockedLinks[preferredPlat].display || unlockedLinks[preferredPlat].url;
      if (cardCopyEl) cardCopyEl.setAttribute('data-copy-room', unlockedLinks[preferredPlat].url);
    }
    if (videoDlg && !videoDlg.open) videoDlg.showModal();
  }
  if (joinBtn && !joinBtn.disabled) joinBtn.addEventListener('click', function () { openVideoRoom(); });
  if (openRoomCardBtn) openRoomCardBtn.addEventListener('click', function () { openVideoRoom(); });
  document.querySelectorAll('.adopter-plat-pill').forEach(function (pill) {
    pill.addEventListener('click', function () {
      openVideoRoom(pill.getAttribute('data-adopter-platform') || '');
    });
  });
  if (toggleCamBtn) toggleCamBtn.addEventListener('click', toggleLocalCamera);
  if (toggleMicBtn) {
    toggleMicBtn.addEventListener('click', function () {
      micMuted = !micMuted;
      toggleMicBtn.textContent = micMuted ? 'Unmute Mic' : 'Mute Mic';
      if (micBadge) {
        micBadge.textContent = micMuted ? 'Mic Muted' : 'Mic Active';
        micBadge.className = 'absolute bottom-2.5 left-2.5 px-2.5 py-1 rounded-full bg-black/70 text-[10px] font-semibold border border-white/10 ' + (micMuted ? 'text-rose-300' : 'text-emerald-300');
      }
      updateDeviceStatusField();
    });
  }
  attachOutsideClose(videoDlg, stopLocalCamera);

  // Request Counselor Callback Dialog
  const cbDlg = document.getElementById('mgCallbackDialog');
  const openCbBtn = document.getElementById('openMgCallbackBtn');
  const cancelCbBtn = document.getElementById('cancelMgCallbackBtn');
  if (openCbBtn && cbDlg) {
    openCbBtn.addEventListener('click', function () {
      if (!cbDlg.open) cbDlg.showModal();
    });
  }
  if (cancelCbBtn && cbDlg) {
    cancelCbBtn.addEventListener('click', function () { cbDlg.close(); });
  }
  attachOutsideClose(cbDlg);

  // Live poll: auto-advance adopter into Step 3 as soon as Admin finishes Meet & Greet or clicks Tablet Sign-off
  const pollAppRef = <?= json_encode($appRef) ?>;
  const viewingHistory = <?= $viewMeetHistory ? 'true' : 'false' ?>;
  let stageAdvanceTriggered = false;
  if (pollAppRef) {
    async function pollMeetAndGreetProgression() {
      if (stageAdvanceTriggered || document.hidden) return;
      try {
        const res = await fetch('php/contract_signoff_sync.php?role=adopter&app=' + encodeURIComponent(pollAppRef), { cache: 'no-store' });
        if (!res.ok) return;
        const data = await res.json();
        if (!data || !data.ok || !data.has_app) return;
        const signoffActive = Boolean(data.signoff_request && data.signoff_request.active && !data.is_contract_signed);
        if (signoffActive || (!viewingHistory && data.stage3_unlocked)) {
          stageAdvanceTriggered = true;
          const dest = (data.step3_url || ('Dashboard_successfulApplication.php?app=' + encodeURIComponent(pollAppRef)))
            + (signoffActive ? '&signoff=1' : '');
          const banner = document.createElement('div');
          banner.className = 'fixed bottom-5 right-5 z-50 max-w-sm rounded-xl bg-emerald-600 text-white px-4 py-3 shadow-2xl border border-emerald-400 text-xs font-semibold flex items-center gap-2.5';
          banner.innerHTML = '<span class="w-2.5 h-2.5 rounded-full bg-white animate-ping shrink-0"></span><span>'
            + (signoffActive ? 'Live contract sign-off requested by shelter! Opening Step 3 sign-off popup...' : 'Meet & Greet completed! Advancing you to Step 3: Adoption Contract...')
            + '</span>';
          document.body.appendChild(banner);
          setTimeout(function () { window.location.href = dest; }, 650);
        }
      } catch (e) {}
    }
    setInterval(pollMeetAndGreetProgression, 2500);
  }
})();
</script>
</body></html>
