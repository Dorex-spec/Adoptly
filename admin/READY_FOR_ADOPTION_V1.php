<?php 
if (!headers_sent()) { header('Content-Type: text/html; charset=UTF-8'); } 
require_once __DIR__ . '/admin_helpers.php';
require_once __DIR__ . '/../database/db.php';
admin_require_login();
admin_require_permission('final_contract', 'Ready for Adoption & Custody Handover');

$flashMessage = null;
if (isset($_GET['approved_ready'])) {
    $flashMessage = [
        'type' => 'success',
        'text' => 'Application approved for Ready for Adoption. User dashboard Stage 03 is now unlocked for contract & fee handover.'
    ];
} elseif (isset($_GET['rescheduled'])) {
    $flashMessage = [
        'type' => 'success',
        'text' => 'Pickup schedule updated and saved to the handover dossier.'
    ];
} elseif (isset($_GET['no_show_logged'])) {
    $flashMessage = [
        'type' => 'warning',
        'text' => 'No-show flag and timestamped follow-up note recorded in the handover dossier.'
    ];
} elseif (isset($_GET['payment_verified'])) {
    $flashMessage = [
        'type' => 'success',
        'text' => 'Adoption fee receipt verified and approved! Adopter\'s Pickup QR Boarding Pass & Welcome Home Digital Kit are now unlocked.'
    ];
} elseif (isset($_GET['payment_rejected'])) {
    $flashMessage = [
        'type' => 'warning',
        'text' => 'Payment receipt flagged for correction. Adopter has been notified to upload a valid receipt.'
    ];
} elseif (!empty($_GET['err'])) {
    $errCode = (string)$_GET['err'];
    $errAppId = (int)($_GET['app_id'] ?? 0);
    $flashMessage = match ($errCode) {
        'invalid_date' => ['type' => 'error', 'text' => 'Invalid pickup date provided. Please pick a valid calendar date before saving.'],
        'pet_already_approved' => ['type' => 'error', 'text' => 'Approval blocked: Another applicant is already approved or finalized for this pet.'],
        'not_approved' => ['type' => 'error', 'text' => 'Handover blocked: Application must be in "Approved / Ready for Adoption" status before completing physical custody transfer.'],
        'already_finalized' => ['type' => 'warning', 'text' => 'Custody handover for this application has already been finalized.'],
        'unsigned_contract' => ['type' => 'warning', 'text' => 'Handover paused: Adopter has not signed the legal adoption contract yet. Complete signature in Adoption Contracts before finalizing custody.', 'link_href' => 'Adoption_Contracts.php?app_id=' . $errAppId, 'link_label' => 'Open Adoption Contracts →'],
        default => ['type' => 'error', 'text' => 'Could not complete the requested handover action. Please verify application state and retry.'],
    };
}

// Handle POST actions (Approve Ready for Adoption, Complete handover, reschedule, report no-show)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = trim((string)($_POST['action'] ?? ''));
    $targetAppId = (int)($_POST['app_id'] ?? 0);

    if ($action === 'approve_ready' && $targetAppId > 0) {
        $targetApp = db_get_application($targetAppId);
        if ($targetApp && !empty($targetApp['reference_id'])) {
            $curSt = strtolower(trim((string)($targetApp['status'] ?? '')));
            if (in_array($curSt, ['finalized', 'adopted', 'completed', 'rejected', 'withdrawn'], true)) {
                header("Location: READY_FOR_ADOPTION_V1.php?app_id=" . $targetAppId . "&err=already_finalized&open_drawer=1");
                exit;
            }
            $approvedOk = db_update_application_stage(
                (string)$targetApp['reference_id'],
                'record_adoptions',
                4,
                'approved',
                'Ready for Adoption',
                null,
                false
            );
            if (!$approvedOk) {
                $conflict = function_exists('db_pet_has_other_approved_application')
                    ? db_pet_has_other_approved_application((string)($targetApp['pet_name'] ?? ''), (int)$targetApp['id'])
                    : null;
                $errKey = $conflict ? 'pet_already_approved' : 'handover_failed';
                header("Location: READY_FOR_ADOPTION_V1.php?app_id=" . $targetAppId . "&err=" . $errKey . "&open_drawer=1");
                exit;
            }
            header("Location: READY_FOR_ADOPTION_V1.php?app_id=" . $targetAppId . "&pet=" . urlencode((string)($targetApp['pet_name'] ?? '')) . "&approved_ready=1");
            exit;
        }
    } elseif ($action === 'complete_handover' && $targetAppId > 0) {
        $targetApp = db_get_application($targetAppId);
        if ($targetApp && !empty($targetApp['reference_id'])) {
            $curSt = strtolower(trim((string)($targetApp['status'] ?? '')));
            if (in_array($curSt, ['finalized', 'adopted', 'completed'], true)) {
                header("Location: READY_FOR_ADOPTION_V1.php?app_id=" . $targetAppId . "&err=already_finalized&open_drawer=1");
                exit;
            }
            if ($curSt !== 'approved') {
                header("Location: READY_FOR_ADOPTION_V1.php?app_id=" . $targetAppId . "&err=not_approved&open_drawer=1");
                exit;
            }
            if (!db_is_contract_signed($targetApp)) {
                header("Location: READY_FOR_ADOPTION_V1.php?app_id=" . $targetAppId . "&err=unsigned_contract&open_drawer=1");
                exit;
            }

            $now = date('Y-m-d H:i:s');
            $releaseActor = get_current_admin_name();
            $pickupIdChecked = mb_substr(trim((string)($_POST['pickup_id_checked'] ?? '')), 0, 120);
            $pickupNote = mb_substr(trim((string)($_POST['pickup_handover_note'] ?? '')), 0, 400);

            // Persist physical pickup verification details into form_data & notes before marking Adopted
            $fdFin = [];
            if (!empty($targetApp['form_data'])) {
                $decFin = is_array($targetApp['form_data']) ? $targetApp['form_data'] : json_decode((string)$targetApp['form_data'], true);
                if (is_array($decFin)) {
                    $fdFin = $decFin;
                }
            }
            $fdFin['final_handover'] = [
                'released_by' => $releaseActor,
                'released_at' => $now,
                'id_checked' => $pickupIdChecked,
                'handover_note' => $pickupNote,
                'checks' => [
                    'id_matched' => !empty($_POST['check_pickup_id']),
                    'carrier_bundle' => !empty($_POST['check_pickup_carrier']),
                    'confirm_adopted' => !empty($_POST['check_pickup_adopted']),
                ],
            ];
            $handoverLogLine = '[' . date('Y-m-d H:i') . " Final Pickup Confirmed by {$releaseActor}]"
                . ($pickupIdChecked !== '' ? " ID Verified: {$pickupIdChecked}." : '')
                . ($pickupNote !== '' ? " Note: {$pickupNote}" : ' Custody permanently transferred; pet marked Adopted.');
            $updatedNotesFin = trim(((string)($targetApp['notes'] ?? '')) . "\n" . $handoverLogLine);
            try {
                $pdoFin = db_get_connection();
                $pdoFin->prepare("UPDATE adoption_applications SET form_data = :fd, notes = :notes, updated_at = CURRENT_TIMESTAMP WHERE id = :id")
                    ->execute([
                        ':fd' => json_encode($fdFin, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                        ':notes' => $updatedNotesFin,
                        ':id' => (int)$targetApp['id'],
                    ]);
            } catch (Throwable $_) {}

            $finalOk = db_update_application_stage(
                (string)$targetApp['reference_id'],
                'record_adoptions',
                4,
                'finalized',
                'Adopted / Finalized',
                $now,
                false
            );
            if (!$finalOk) {
                header("Location: READY_FOR_ADOPTION_V1.php?app_id=" . $targetAppId . "&err=pet_already_approved&open_drawer=1");
                exit;
            }

            if (function_exists('db_log_staff_audit')) {
                db_log_staff_audit([
                    'action_type' => 'custody_finalized',
                    'target_ref' => (string)$targetApp['reference_id'],
                    'summary' => "Confirmed final physical pickup of {$targetApp['pet_name']} by {$targetApp['applicant_name']} and changed pet status to Adopted.",
                    'actor_name' => $releaseActor,
                ]);
            }

            // Redirect to PET_LISTING_V1.php with celebration notification
            header("Location: PET_LISTING_V1.php?handover_success=1&adopted_pet=" . urlencode((string)$targetApp['pet_name']) . "&adopter=" . urlencode((string)$targetApp['applicant_name']));
            exit;
        }
    } elseif ($action === 'reschedule_handover' && $targetAppId > 0) {
        $newDate = trim((string)($_POST['reschedule_date'] ?? ''));
        $newSlot = trim((string)($_POST['reschedule_slot'] ?? ''));
        $targetApp = db_get_application($targetAppId);
        $parsedTs = (preg_match('/^\d{4}-\d{2}-\d{2}$/', $newDate) === 1) ? strtotime($newDate) : false;
        if (!$targetApp || $parsedTs === false || $parsedTs <= 0) {
            header("Location: READY_FOR_ADOPTION_V1.php?app_id=" . $targetAppId . "&err=invalid_date&open_drawer=1");
            exit;
        }
        $formatted = date('l, M d, Y', $parsedTs) . ' @ ' . ($newSlot !== '' ? $newSlot : '2:00 PM');
        $fd = [];
        if (!empty($targetApp['form_data'])) {
            $dec = is_array($targetApp['form_data']) ? $targetApp['form_data'] : json_decode((string)$targetApp['form_data'], true);
            if (is_array($dec)) {
                $fd = $dec;
            }
        }
        $fd['pickup_slot'] = $formatted;
        $fd['pickup_slot_updated_at'] = date('Y-m-d H:i:s');
        $targetApp['interview_slot'] = $formatted;
        $targetApp['form_data'] = json_encode($fd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        db_save_or_update_application($targetApp);

        header("Location: READY_FOR_ADOPTION_V1.php?app_id=" . $targetAppId . "&rescheduled=1&open_drawer=1");
        exit;
    } elseif ($action === 'report_no_show' && $targetAppId > 0) {
        $reason = urldecode(trim((string)($_POST['reason'] ?? 'Adopter failed to appear at designated handover window.')));
        if ($reason === '') {
            $reason = 'Adopter failed to appear at designated handover window.';
        }
        $targetApp = db_get_application($targetAppId);
        if ($targetApp) {
            $fd = [];
            if (!empty($targetApp['form_data'])) {
                $dec = is_array($targetApp['form_data']) ? $targetApp['form_data'] : json_decode((string)$targetApp['form_data'], true);
                if (is_array($dec)) {
                    $fd = $dec;
                }
            }
            $fd['no_show_flagged'] = true;
            $fd['no_show_flagged_at'] = date('Y-m-d H:i:s');
            $fd['no_show_reason'] = $reason;
            $targetApp['form_data'] = json_encode($fd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $targetApp['notes'] = trim(($targetApp['notes'] ?? '') . "\n[" . date('Y-m-d H:i') . " Handover No-Show Flag (" . get_current_admin_name() . "): " . $reason . "]");
            db_save_or_update_application($targetApp);

            header("Location: READY_FOR_ADOPTION_V1.php?app_id=" . $targetAppId . "&no_show_logged=1&open_drawer=1");
            exit;
        }
    } elseif ($action === 'verify_payment' && $targetAppId > 0 && function_exists('db_review_payment_settlement')) {
        $payDecision = trim((string)($_POST['payment_decision'] ?? 'verify'));
        $payNote = trim((string)($_POST['payment_note'] ?? ''));
        $resPay = db_review_payment_settlement($targetAppId, $payDecision, get_current_admin_name(), $payNote);
        $isAjax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) || !empty($_POST['ajax']);
        if ($isAjax) {
            header('Content-Type: application/json; charset=UTF-8');
            echo json_encode([
                'success' => !empty($resPay['ok']),
                'decision' => $resPay['decision'] ?? '',
                'message' => (string)($resPay['message'] ?? ''),
                'payment_settlement' => $resPay['payment_settlement'] ?? null,
            ]);
            exit;
        }
        if (!empty($resPay['ok'])) {
            $flag = ($resPay['decision'] ?? '') === 'verified' ? 'payment_verified=1' : 'payment_rejected=1';
            header("Location: READY_FOR_ADOPTION_V1.php?app_id=" . $targetAppId . "&" . $flag . "&open_drawer=1");
            exit;
        }
        header("Location: READY_FOR_ADOPTION_V1.php?app_id=" . $targetAppId . "&err=payment_verify_failed&open_drawer=1");
        exit;
    }
}

// Handle GET filter parameters
$search = trim((string)($_GET['search'] ?? ''));
$speciesFilter = trim((string)($_GET['species'] ?? 'all'));
$statusFilter = trim((string)($_GET['status'] ?? 'all'));
$sort = trim((string)($_GET['sort'] ?? 'newest'));
$selectedAppId = isset($_GET['app_id']) ? (int)$_GET['app_id'] : null;
$selectedPet = trim((string)($_GET['pet'] ?? ''));

// Fetch only Ready-for-Adoption eligible applications (contract_pending, approved, finalized, adopted);
// exclude rejected and unapproved Stage 1-3 review/interview items so they never prematurely appear ready.
$rawApplications = db_get_applications('all');
$allApplications = array_values(array_filter($rawApplications, static function (array $appItem): bool {
    $st = strtolower(trim((string)($appItem['status'] ?? '')));
    if ($st === 'rejected') {
        return false;
    }
    return in_array($st, ['contract_pending', 'approved', 'finalized', 'adopted'], true);
}));

// Helper to compile payload for an application
if (!function_exists('format_hash_code')) {
function format_hash_code(string $raw, string $fallback): string {
    $cleaned = ltrim(trim($raw), '#');
    return '#' . ($cleaned !== '' ? $cleaned : ltrim($fallback, '#'));
}
}

if (!function_exists('get_ready_app_payload')) {
function get_ready_app_payload(array $app): array {
    $petName = $app['pet_name'] ?? 'Pet';
    $applicantName = $app['applicant_name'] ?? 'Applicant';
    $refId = format_hash_code((string)($app['reference_id'] ?? ''), 'APP-' . $app['id']);
    $petPhoto = get_admin_pet_image($petName);
    $petBreed = !empty($app['pet_breed']) ? $app['pet_breed'] : (($app['pet_type'] ?? 'Companion') . ' Pet');
    $petId = format_hash_code((string)($app['pet_id'] ?? ''), 'P-' . (8000 + (int)$app['id']));
    $shelter = db_normalize_ph_location(!empty($app['shelter_location']) ? $app['shelter_location'] : 'Quezon City Animal Shelter');
    $phone = !empty($app['phone']) ? $app['phone'] : '+63 917 555 0100';
    $email = !empty($app['email']) ? $app['email'] : 'adopter@adoptly.ph';
    $location = db_normalize_ph_location(!empty($app['location']) ? $app['location'] : 'Quezon City, Metro Manila');

    $formDataDecoded = [];
    if (!empty($app['form_data'])) {
        $tmp = json_decode((string)$app['form_data'], true);
        if (is_array($tmp)) {
            $formDataDecoded = $tmp;
        }
    }

    $listing = db_get_pet_listing($petName);
    $fee = db_format_peso($listing['fee'] ?? 1500);
    $hasMicrochip = is_array($listing) && trim((string)($listing['microchip_id'] ?? '')) !== '';
    $microchip = $hasMicrochip ? trim((string)$listing['microchip_id']) : 'Not Assigned';
    $notes = !empty($app['notes']) ? $app['notes'] : '';

    // 1) Adopter contract signature completion from DB
    $sigData = function_exists('db_get_adopter_signature') ? db_get_adopter_signature($app) : null;
    $isContractSigned = is_array($sigData) && !empty($sigData['signature']);
    if ($isContractSigned) {
        $sigHash = substr(hash('sha256', (string)($sigData['signature'] ?? '') . '|' . (string)($sigData['signed_at'] ?? '')), 0, 8);
        $signerName = trim((string)($sigData['name'] ?? $applicantName)) ?: $applicantName;
        $signedAt = trim((string)($sigData['signed_at'] ?? 'Verified'));
        $contractSubtext = "E-Signed by {$signerName} ({$signedAt}) • Hash #{$sigHash}";
    } else {
        $contractSubtext = 'Pending adopter digital signature & legal execution';
    }

    // 2) Fee settlement proof uploaded by adopter & admin verification state
    $payInfo = function_exists('db_get_payment_settlement') ? db_get_payment_settlement($app) : [
        'submitted' => false, 'verification_status' => 'none', 'is_verified' => false, 'is_rejected' => false, 'is_pending' => false,
        'channel' => '', 'reference_number' => '', 'amount' => '', 'proof_name' => '', 'proof_size' => '', 'proof_path' => '',
        'submitted_at' => '', 'verified_by' => '', 'verified_at' => '', 'admin_note' => '',
    ];
    $isFeeSubmitted = !empty($payInfo['submitted']);
    $isFeeVerified = !empty($payInfo['is_verified']);
    $isFeeRejected = !empty($payInfo['is_rejected']);
    $isFeePendingVerification = !empty($payInfo['is_pending']);
    $isFeeSettled = $isFeeVerified;
    $proofPath = (string)($payInfo['proof_path'] ?? '');
    $proofName = (string)($payInfo['proof_name'] ?? '');
    $paymentRef = (string)($payInfo['reference_number'] ?? '');
    $channelLabel = (string)($payInfo['channel'] ?: 'GCash');
    $feeProofUrl = ($isFeeSubmitted && $proofPath !== '') ? ('../' . ltrim($proofPath, '/')) : '';
    if ($isFeeVerified) {
        $vBy = (string)($payInfo['verified_by'] ?: 'Shelter Admin');
        $vAt = !empty($payInfo['verified_at']) ? date('M d, g:i A', strtotime((string)$payInfo['verified_at'])) : 'Verified';
        $feeSubtext = "Verified by {$vBy} ({$vAt}) • {$channelLabel} Ref #{$paymentRef}";
    } elseif ($isFeePendingVerification) {
        $feeSubtext = "Receipt uploaded ({$channelLabel} • Ref #{$paymentRef}) — Awaiting Admin Verification";
    } elseif ($isFeeRejected) {
        $feeSubtext = "Re-upload requested by " . ((string)($payInfo['verified_by'] ?: 'Admin')) . " • Ref #{$paymentRef}";
    } else {
        $feeSubtext = "{$fee} settlement & receipt upload awaiting adopter submission";
    }

    // 3) Veterinary & medical dossier preparedness from pet_listings
    $vaccRaw = is_array($listing) ? trim((string)($listing['vaccinated'] ?? '')) : '';
    $healthRaw = is_array($listing) ? trim((string)($listing['health_status'] ?? '')) : '';
    $spayedRaw = is_array($listing) ? trim((string)($listing['spayed'] ?? '')) : '';
    $isMedicalPrepared = is_array($listing)
        && $vaccRaw !== ''
        && !preg_match('/^(no|none|pending|0|incomplete|overdue)/i', $vaccRaw)
        && stripos($healthRaw, 'hold') === false
        && stripos($healthRaw, 'pending') === false;
    $isSpayedCleared = $spayedRaw !== '' && !preg_match('/^(no|none|pending|0|intact)/i', $spayedRaw);
    if ($isMedicalPrepared) {
        $healthState = $healthRaw !== '' ? $healthRaw : 'Cleared';
        $medicalSubtext = "Vaccinations verified ({$healthState})" . ($isSpayedCleared ? ' • Spay/Neuter & Rabies folder ready' : ' • Medical folder ready');
    } elseif (is_array($listing)) {
        $medicalSubtext = 'Awaiting full veterinary clearance in Intake & Health Management';
    } else {
        $medicalSubtext = "No medical listing found for {$petName} — update Intake & Health first";
    }

    $checklistCompletedCount = ($isContractSigned ? 1 : 0) + ($isFeeSettled ? 1 : 0) + ($isMedicalPrepared ? 1 : 0);
    $bundleVaccineDossier = $isMedicalPrepared;
    $bundleMicrochip = $isMedicalPrepared && $hasMicrochip;
    $bundleLegalCovenant = $isContractSigned;
    $bundleStarterPack = ($checklistCompletedCount === 3);

    $st = strtolower(trim((string)($app['status'] ?? '')));
    $isFinalized = in_array($st, ['finalized', 'adopted'], true) || (!empty($app['finalized_at']) && $st !== 'approved' && $st !== 'contract_pending');
    $isApproved = ($st === 'approved');
    $isContractPending = ($st === 'contract_pending');

    if ($isFinalized) {
        $phaseBadgeBg = 'bg-[#d1fae5]';
        $phaseBadgeText = 'text-[#065f46]';
        $phaseDotBg = 'bg-[#059669]';
        $phaseLabel = 'Custody Transferred';
        $drawerBadge = 'Custody Finalized';
    } elseif ($isApproved) {
        $phaseBadgeBg = 'bg-[#d1fae5]';
        $phaseBadgeText = 'text-[#065f46]';
        $phaseDotBg = 'bg-[#059669] animate-pulse';
        $phaseLabel = 'Awaiting Pickup';
        $drawerBadge = 'Approved & Ready';
    } else {
        $phaseBadgeBg = 'bg-[#fef3c7]';
        $phaseBadgeText = 'text-[#92400e]';
        $phaseDotBg = 'bg-[#d97706]';
        $phaseLabel = $isContractPending ? 'Prep Pending' : 'Under Review';
        $drawerBadge = $isContractPending ? 'Pending Ready Approval' : 'Under Review';
    }

    $savedPickupSlot = trim((string)($formDataDecoded['pickup_slot'] ?? ''));
    $interviewSlotRaw = trim((string)($app['interview_slot'] ?? ''));
    $finTs = !empty($app['finalized_at']) ? strtotime((string)$app['finalized_at']) : false;
    $createdTs = !empty($app['created_at']) ? strtotime((string)$app['created_at'] . ' + 3 days') : false;

    if ($savedPickupSlot !== '') {
        $pickupSlot = $savedPickupSlot;
    } elseif ($interviewSlotRaw !== '' && strcasecmp($interviewSlotRaw, 'Not Scheduled') !== 0) {
        $pickupSlot = $interviewSlotRaw;
    } elseif ($finTs !== false && $finTs > 0) {
        $pickupSlot = date('l, M d, Y @ g:i A', $finTs);
    } elseif ($createdTs !== false && $createdTs > 0) {
        $pickupSlot = date('l, M d, Y @ 2:00 PM', $createdTs);
    } else {
        $pickupSlot = 'Pending Pickup Schedule';
    }

    $noShowFlagged = !empty($formDataDecoded['no_show_flagged']);
    $noShowReason = trim((string)($formDataDecoded['no_show_reason'] ?? ''));

    if (is_array($listing) && !empty($listing['medical_notes'])) {
        $clinicalNotes = trim((string)$listing['medical_notes']) . (!empty($listing['health_status']) ? ' (Status: ' . $listing['health_status'] . ')' : '');
    } elseif ($isMedicalPrepared) {
        $clinicalNotes = 'Veterinary clearance verified (' . ($listing['health_status'] ?? 'Healthy') . ') — vaccinations up-to-date' . ($hasMicrochip ? " and microchip {$microchip} registered." : '.');
    } elseif (is_array($listing)) {
        $clinicalNotes = 'Health record on file (' . ($listing['health_status'] ?? 'Pending') . ') — vaccination or final veterinary sign-off still pending.';
    } else {
        $clinicalNotes = "Pending veterinary dossier — no active clinical record in Pet Health Management for {$petName} yet.";
    }

    return [
        'id' => (int)$app['id'],
        'petName' => $petName,
        'applicantName' => $applicantName,
        'refId' => $refId,
        'petPhoto' => $petPhoto,
        'petBreed' => $petBreed,
        'petId' => $petId,
        'shelter' => $shelter,
        'phone' => $phone,
        'email' => $email,
        'location' => $location,
        'fee' => $fee,
        'microchip' => $microchip,
        'notes' => trim((string)$notes),
        'noShowFlagged' => $noShowFlagged,
        'noShowReason' => $noShowReason,
        'phaseLabel' => $phaseLabel,
        'drawerBadge' => $drawerBadge,
        'phaseBadgeBg' => $phaseBadgeBg,
        'phaseBadgeText' => $phaseBadgeText,
        'phaseDotBg' => $phaseDotBg,
        'pickupSlot' => $pickupSlot,
        'clinicalNotes' => $clinicalNotes,
        'isFinalized' => $isFinalized,
        'isApproved' => $isApproved,
        'isContractPending' => $isContractPending,
        'isContractSigned' => $isContractSigned,
        'contractSubtext' => $contractSubtext,
        'isFeeSettled' => $isFeeSettled,
        'isFeeSubmitted' => $isFeeSubmitted,
        'isFeeVerified' => $isFeeVerified,
        'isFeeRejected' => $isFeeRejected,
        'isFeePendingVerification' => $isFeePendingVerification,
        'feeVerificationStatus' => (string)($payInfo['verification_status'] ?? 'none'),
        'feeChannel' => $channelLabel,
        'feeRef' => $paymentRef,
        'feeProofName' => $proofName,
        'feeSubmittedAt' => (string)($payInfo['submitted_at'] ?? ''),
        'feeVerifiedBy' => (string)($payInfo['verified_by'] ?? ''),
        'feeVerifiedAt' => (string)($payInfo['verified_at'] ?? ''),
        'feeAdminNote' => (string)($payInfo['admin_note'] ?? ''),
        'feeSubtext' => $feeSubtext,
        'feeProofUrl' => $feeProofUrl,
        'isMedicalPrepared' => $isMedicalPrepared,
        'medicalSubtext' => $medicalSubtext,
        'checklistCompletedCount' => $checklistCompletedCount,
        'bundleVaccineDossier' => $bundleVaccineDossier,
        'bundleMicrochip' => $bundleMicrochip,
        'bundleLegalCovenant' => $bundleLegalCovenant,
        'bundleStarterPack' => $bundleStarterPack,
    ];
}
}

// Compute live KPI counts across eligible ready-for-adoption applications
$scheduledTodayCount = 0;
$awaitingHandoverCount = 0;
$pendingSignoffsCount = 0;
$completedTransfersCount = 0;
$medicalReadyCount = 0;
$todayDateDisplay = date('M d, Y');
$todayIso = date('Y-m-d');

$queueClientData = [];
foreach ($allApplications as $app) {
    $payloadItem = get_ready_app_payload($app);
    $queueClientData[(int)$app['id']] = $payloadItem;

    if (!empty($payloadItem['isMedicalPrepared'])) {
        $medicalReadyCount++;
    }
    if (!empty($payloadItem['isFinalized'])) {
        $completedTransfersCount++;
    } elseif (!empty($payloadItem['isApproved'])) {
        $awaitingHandoverCount++;
        $slotStr = (string)($payloadItem['pickupSlot'] ?? '');
        if (stripos($slotStr, $todayDateDisplay) !== false || stripos($slotStr, $todayIso) !== false || stripos($slotStr, 'Today') !== false) {
            $scheduledTodayCount++;
        }
    } else {
        $pendingSignoffsCount++;
    }
}
$totalReadyTracked = count($allApplications);
$medicalReadyPct = $totalReadyTracked > 0 ? (int)round(($medicalReadyCount / $totalReadyTracked) * 100) : 0;

// Filter the queue based on search & filters
$queue = [];
foreach ($allApplications as $app) {
    $petName = $app['pet_name'] ?? '';
    $applicantName = $app['applicant_name'] ?? '';
    $refId = $app['reference_id'] ?? '';
    $email = $app['email'] ?? '';
    $petType = strtolower((string)($app['pet_type'] ?? ''));
    $st = strtolower(trim((string)($app['status'] ?? '')));
    $isFinalized = in_array($st, ['finalized', 'adopted'], true) || (!empty($app['finalized_at']) && $st !== 'approved' && $st !== 'contract_pending');

    // Search filter
    if ($search !== '') {
        $haystack = strtolower($applicantName . ' ' . $petName . ' ' . $refId . ' ' . $email . ' ' . ($app['shelter_location'] ?? ''));
        if (strpos($haystack, strtolower($search)) === false) {
            continue;
        }
    }

    // Species filter
    if ($speciesFilter !== 'all' && $speciesFilter !== '') {
        if ($speciesFilter === 'dog' && strpos($petType, 'dog') === false && strpos($petType, 'canine') === false) {
            continue;
        }
        if ($speciesFilter === 'cat' && strpos($petType, 'cat') === false && strpos($petType, 'feline') === false) {
            continue;
        }
        if ($speciesFilter === 'small' && (strpos($petType, 'dog') !== false || strpos($petType, 'cat') !== false)) {
            continue;
        }
    }

    // Status filter
    if ($statusFilter !== 'all' && $statusFilter !== '') {
        if ($statusFilter === 'ready' && ($isFinalized || $st !== 'approved')) {
            continue;
        }
        if ($statusFilter === 'transferred' && !$isFinalized) {
            continue;
        }
        if ($statusFilter === 'pending' && ($isFinalized || $st === 'approved')) {
            continue;
        }
    }

    $queue[] = $app;
}

// Sorting
if ($sort === 'name') {
    usort($queue, fn($a, $b) => strcasecmp($a['pet_name'] ?? '', $b['pet_name'] ?? ''));
} elseif ($sort === 'pickup') {
    usort($queue, function($a, $b) {
        $tA = !empty($a['finalized_at']) ? strtotime($a['finalized_at']) : strtotime($a['created_at'] ?? 'now');
        $tB = !empty($b['finalized_at']) ? strtotime($b['finalized_at']) : strtotime($b['created_at'] ?? 'now');
        return $tA <=> $tB;
    });
} else {
    // Newest first
    usort($queue, function($a, $b) {
        $tA = !empty($a['finalized_at']) ? strtotime($a['finalized_at']) : strtotime($a['created_at'] ?? 'now');
        $tB = !empty($b['finalized_at']) ? strtotime($b['finalized_at']) : strtotime($b['created_at'] ?? 'now');
        return $tB <=> $tA;
    });
}

// Determine initially selected application
$selectedApp = null;
if ($selectedAppId !== null) {
    foreach ($queue as $app) {
        if ((int)$app['id'] === $selectedAppId) {
            $selectedApp = $app;
            break;
        }
    }
}
if (!$selectedApp && $selectedPet !== '') {
    foreach ($queue as $app) {
        if (strcasecmp($app['pet_name'] ?? '', $selectedPet) === 0) {
            $selectedApp = $app;
            break;
        }
    }
}
if (!$selectedApp && !empty($queue)) {
    // Prefer Marley if available, else first item
    foreach ($queue as $app) {
        if (strcasecmp($app['pet_name'] ?? '', 'Marley') === 0) {
            $selectedApp = $app;
            break;
        }
    }
    if (!$selectedApp) {
        $selectedApp = $queue[0];
    }
}

// Build pre-rendered payload for the selected application (reuse precomputed client map)
$selectedPayload = $selectedApp ? ($queueClientData[(int)$selectedApp['id']] ?? get_ready_app_payload($selectedApp)) : null;
?>
<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta content="width=device-width, initial-scale=1.0" name="viewport"><link href="../assets/vendor/fonts/fonts.css" rel="stylesheet"><link href="../assets/vendor/fonts/material-symbols.css" rel="stylesheet">
<link href="../assets/vendor/fonts/material-symbols.css" rel="stylesheet"><link rel="stylesheet" href="../assets/vendor/fonts/material-symbols.css"><style>@layer base{html,body{margin:0;padding:0;}body{overscroll-behavior:none;}main>:first-child{margin-top:0!important;}main>:last-child{margin-bottom:0!important;}}::-webkit-scrollbar{display:none;}</style><script src="../assets/vendor/tailwindcss.js"></script><script id="tailwind-config">tailwind.config = {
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
          "code-num": [ "JetBrains Mono" ],
          "body-md": [ "Hanken Grotesk" ],
          "headline-lg": [ "Hanken Grotesk" ],
          "headline-md": [ "Hanken Grotesk" ],
          "body-lg": [ "Hanken Grotesk" ],
          "headline-lg-mobile": [ "Hanken Grotesk" ],
          "body-sm": [ "Hanken Grotesk" ],
          "label-sm": [ "Hanken Grotesk" ],
          "headline-xl": [ "Hanken Grotesk" ],
          "headline-sm": [ "Hanken Grotesk" ],
          "label-md": [ "Hanken Grotesk" ]
        },
        "fontSize": {
          "code-num": [ "12px", { "lineHeight": "16px", "fontWeight": "500" } ],
          "body-md": [ "14px", { "lineHeight": "20px", "fontWeight": "400" } ],
          "headline-lg": [ "24px", { "lineHeight": "32px", "letterSpacing": "-0.015em", "fontWeight": "600" } ],
          "headline-md": [ "18px", { "lineHeight": "24px", "letterSpacing": "-0.01em", "fontWeight": "600" } ],
          "body-lg": [ "16px", { "lineHeight": "24px", "fontWeight": "400" } ],
          "headline-lg-mobile": [ "20px", { "lineHeight": "28px", "letterSpacing": "-0.01em", "fontWeight": "600" } ],
          "body-sm": [ "13px", { "lineHeight": "18px", "fontWeight": "400" } ],
          "label-sm": [ "11px", { "lineHeight": "14px", "letterSpacing": "0.04em", "fontWeight": "600" } ],
          "headline-xl": [ "32px", { "lineHeight": "40px", "letterSpacing": "-0.02em", "fontWeight": "700" } ],
          "headline-sm": [ "15px", { "lineHeight": "20px", "fontWeight": "600" } ],
          "label-md": [ "12px", { "lineHeight": "16px", "letterSpacing": "0.02em", "fontWeight": "600" } ]
        }
      },
    },
  }</script><link href="../assets/vendor/fonts/fonts.css" rel="stylesheet"><style>body, input, button, select, textarea, h1, h2, h3, h4, p, label, table, td, th { font-family: 'Poppins', sans-serif; } .font-code-num, .font-mono { font-family: 'JetBrains Mono', monospace !important; } body, main { background-color: #F2F2F2 !important; } .bg-background { background-color: #F2F2F2 !important; } .bg-surface-container-lowest, .bg-surface { background-color: #FFFFFF !important; } .bg-surface-container-low { background-color: #FAF8F7 !important; } .bg-surface-container, .bg-surface-container-high, .bg-surface-container-highest { background-color: #F3EFEF !important; } #handover-drawer, aside { background-color: #FFFFFF !important; } .text-on-surface, h1, .font-headline-xl, .font-headline-lg { color: #1F1F1F !important; } .text-primary, .material-symbols-outlined.text-primary { color: #E05A4F !important; } .bg-primary { background-color: #E05A4F !important; } .hover\:bg-primary-container:hover { background-color: #c94940 !important; } .bg-primary-fixed { background-color: #FFE1DD !important; } .bg-primary-fixed\/20 { background-color: #FFF5F4 !important; } .bg-primary\/5 { background-color: #FFF5F4 !important; } .text-\[\#065f46\], .text-\[\#059669\] { color: #2E7D32 !important; } .bg-\[\#10b981\], .bg-\[\#059669\] { background-color: #4CAF50 !important; } .bg-\[\#d1fae5\] { background-color: #E8F5E9 !important; } .text-error, .text-\[\#991b1b\] { color: #E53935 !important; } .bg-error-container, .bg-\[\#fee2e2\] { background-color: #FFEBEE !important; } .bg-\[\#dc2626\] { background-color: #E53935 !important; } .border-outline-variant\/20, .border-outline-variant\/30, .border-outline-variant\/40 { border-color: #E6E6E6 !important; }</style><style id="icon-fix">
  .material-symbols-outlined,
  .material-icons,
  .material-icons-outlined,
  [class*="material-symbols"],
  [class*="material-icons"] {
    font-family: 'Material Symbols Outlined', 'Material Icons' !important;
    font-weight: normal !important;
    font-style: normal !important;
    font-size: 20px;
    display: inline-block;
    line-height: 1;
    text-transform: none !important;
    letter-spacing: normal;
    word-wrap: normal;
    white-space: nowrap;
    direction: ltr;
    -webkit-font-smoothing: antialiased;
    text-rendering: optimizeLegibility;
    -moz-osx-font-smoothing: grayscale;
    font-feature-settings: 'liga';
  }
</style></head><body class="bg-background font-body-md text-body-md text-on-surface antialiased" style="background-color: rgb(242, 242, 242); color: rgb(31, 31, 31);"><?php require __DIR__ . '/admin_sidebar.php'; ?><div class="pl-64"><header class="fixed top-0 left-64 right-0 h-14 bg-surface-container-lowest border-b border-outline-variant/30 z-40 px-gutter-desktop flex items-center justify-between" style="background-color: rgb(255, 255, 255); border-bottom: 1px solid rgb(230, 230, 230);"><div class="flex items-center gap-space-sm"><a href="v1_dashboard.php" class="font-label-sm text-label-sm text-secondary uppercase font-semibold hover:text-primary">Admin Portal</a><span class="material-symbols-outlined text-[14px] text-secondary">chevron_right</span><span class="font-label-sm text-label-sm text-on-surface font-bold">Ready for Adoption</span></div><div class="flex items-center gap-space-lg"><form action="READY_FOR_ADOPTION_V1.php" method="GET" class="relative flex items-center"><span class="material-symbols-outlined absolute left-2.5 text-[18px] text-secondary">search</span><input name="search" value="<?= htmlspecialchars($search) ?>" class="w-80 h-[34px] pl-9 pr-12 rounded bg-surface border border-outline-variant/40 font-body-sm text-body-sm text-on-surface placeholder:text-secondary focus:outline-none focus:border-primary" placeholder="Search pets, applications, users..." type="text"><div class="absolute right-2.5 px-1 py-0.2 rounded border border-outline-variant/40 bg-surface-container font-code-num text-[10px] text-secondary select-none">⌘K</div></form><div class="flex items-center gap-space-xs"><button onclick="window.location.href='alert_notif.php'" class="relative p-1.5 rounded hover:bg-surface-container-high text-on-surface-variant transition-colors" title="Notifications" type="button"><span class="material-symbols-outlined text-[20px]">notifications</span><span class="absolute top-1 right-1 w-4 h-4 bg-primary text-on-primary font-code-num text-[10px] font-bold rounded-full flex items-center justify-center leading-none"><?= get_admin_alert_badge_count() ?></span></button><button onclick="window.location.href='alert_notif.php'" class="p-1.5 rounded hover:bg-surface-container-high text-on-surface-variant transition-colors" title="Help &amp; Support" type="button"><span class="material-symbols-outlined text-[20px]">help</span></button></div><div class="h-6 w-px bg-outline-variant/30"></div><div onclick="window.location.href='STAFF_ACCESS_AND_ROLE_PERMISSION.php'" class="flex items-center gap-space-sm pl-space-xs cursor-pointer select-none" title="Staff Access Settings"><div class="w-8 h-8 rounded-full bg-primary flex items-center justify-center"><span class="material-symbols-outlined text-on-primary text-[18px]">person</span></div><div class="flex flex-col"><span class="font-label-md text-label-md text-on-surface font-semibold leading-tight"><?= htmlspecialchars(get_current_admin_name()) ?></span><span class="font-label-sm text-label-sm text-secondary leading-tight"><?= htmlspecialchars(get_current_admin_role()) ?></span></div><span class="material-symbols-outlined text-[16px] text-secondary">arrow_drop_down</span></div></div></header><main class="w-full pt-14 px-gutter-desktop pb-margin-desktop bg-background min-h-screen"><div class="flex flex-col w-full">

<?php if ($flashMessage):
  $fmType = $flashMessage['type'] ?? 'success';
  $fmClasses = match ($fmType) {
      'success' => 'bg-[#E8F5E9] text-[#2E7D32] border border-[#C8E6C9]',
      'error' => 'bg-[#FFEBEE] text-[#B71C1C] border border-[#EF9A9A]',
      default => 'bg-[#FFF3E0] text-[#E65100] border border-[#FFE0B2]',
  };
  $fmIcon = match ($fmType) {
      'success' => 'check_circle',
      'error' => 'error',
      default => 'warning',
  };
?>
  <div class="mb-4 mt-4 p-4 rounded-xl flex items-center justify-between shadow-sm <?= $fmClasses ?>">
    <div class="flex items-center gap-3">
      <span class="material-symbols-outlined text-[22px]"><?= $fmIcon ?></span>
      <span class="text-sm font-semibold">
        <?= htmlspecialchars($flashMessage['text']) ?>
        <?php if (!empty($flashMessage['link_href'])): ?>
          <a href="<?= htmlspecialchars($flashMessage['link_href']) ?>" class="underline font-bold ml-2"><?= htmlspecialchars($flashMessage['link_label'] ?? 'View →') ?></a>
        <?php endif; ?>
      </span>
    </div>
    <button onclick="this.parentElement.remove()" class="text-secondary hover:text-on-surface transition-colors" type="button">
      <span class="material-symbols-outlined text-[18px]">close</span>
    </button>
  </div>
<?php endif; ?>

<div class="flex flex-col gap-space-lg w-full">
<div class="flex flex-col md:flex-row md:items-center justify-between gap-space-md">
<div class="flex flex-col">
<div class="flex items-center gap-space-xs mb-1">
<span class="font-label-sm text-label-sm uppercase tracking-widest text-primary font-bold">Adoption Operations</span>
<span class="text-secondary">•</span>
<span class="font-label-sm text-label-sm text-secondary">Intake &amp; Dispatch Facility Bay</span>
</div>
<h1 class="font-headline-xl text-headline-xl text-on-surface font-bold tracking-tight">Ready for Adoption &amp; Final Handover</h1>
<p class="font-body-md text-body-md text-secondary mt-0.5">Coordinate confirmed pickup schedules, verify physical checklist prerequisites, and finalize custody transfers.</p>
</div>
<div class="flex items-center gap-space-sm">
<button onclick="window.location.href='STAFF_ACCESS_AND_ROLE_PERMISSION.php'" class="h-9 px-space-md rounded-lg bg-surface-container hover:bg-surface-container-high text-on-surface font-headline-sm text-headline-sm flex items-center gap-space-xs transition-colors shadow-sm" type="button">
<span class="material-symbols-outlined text-[18px]">tune</span>
<span class="">View Preferences</span>
</button>
<button onclick="window.location.href='ADOPTION_REVIEW_V1.php'" class="h-9 px-space-md rounded-lg bg-primary hover:bg-primary-container text-on-primary font-headline-sm text-headline-sm flex items-center gap-space-xs transition-colors shadow-sm" type="button">
<span class="material-symbols-outlined text-[18px]">add</span>
<span class="">Queue Transfer Walk-in</span>
</button>
</div>
</div>
<div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-space-md">
<div class="bg-surface-container-lowest rounded-xl p-space-md shadow-sm flex flex-col justify-between">
<div class="flex items-center justify-between">
<span class="font-label-sm text-label-sm uppercase tracking-wider text-secondary font-semibold">Scheduled Today</span>
<span class="p-1 rounded bg-surface-container text-secondary">
<span class="material-symbols-outlined text-[18px]">schedule</span>
</span>
</div>
<div class="my-2 flex items-baseline gap-space-xs">
<span class="font-code-num text-[28px] font-bold text-on-surface leading-none"><?= (int)$scheduledTodayCount ?></span>
<span class="font-label-sm text-label-sm text-secondary">appointment<?= $scheduledTodayCount === 1 ? '' : 's' ?></span>
</div>
<div class="flex items-center gap-1 font-label-sm text-label-sm text-[#065f46]">
<span class="material-symbols-outlined text-[14px]">check_circle</span>
<span class="font-medium"><?= (int)$awaitingHandoverCount ?> total awaiting pickup</span>
</div>
</div>
<div class="bg-surface-container-lowest rounded-xl p-space-md shadow-sm flex flex-col justify-between">
<div class="flex items-center justify-between">
<span class="font-label-sm text-label-sm uppercase tracking-wider text-secondary font-semibold">Awaiting Final Handover</span>
<span class="p-1 rounded bg-surface-container text-secondary">
<span class="material-symbols-outlined text-[18px]">assignment_turned_in</span>
</span>
</div>
<div class="my-2 flex items-baseline gap-space-xs">
<span class="font-code-num text-[28px] font-bold text-on-surface leading-none"><?= (int)$awaitingHandoverCount ?></span>
<span class="font-label-sm text-label-sm text-secondary">active dossier<?= $awaitingHandoverCount === 1 ? '' : 's' ?></span>
</div>
<div class="flex items-center gap-1 font-label-sm text-label-sm text-primary font-medium">
<span class="material-symbols-outlined text-[14px]">priority_high</span>
<span class=""><?= (int)$pendingSignoffsCount ?> pending ready approval</span>
</div>
</div>
<div class="bg-surface-container-lowest rounded-xl p-space-md shadow-sm flex flex-col justify-between">
<div class="flex items-center justify-between">
<span class="font-label-sm text-label-sm uppercase tracking-wider text-secondary font-semibold">Medical Packets Ready</span>
<span class="p-1 rounded bg-surface-container text-secondary">
<span class="material-symbols-outlined text-[18px]">health_and_safety</span>
</span>
</div>
<div class="my-2 flex items-baseline gap-space-xs">
<span class="font-code-num text-[28px] font-bold text-on-surface leading-none"><?= (int)$medicalReadyPct ?>%</span>
<span class="font-label-sm text-label-sm text-secondary"><?= (int)$medicalReadyCount ?>/<?= (int)$totalReadyTracked ?> cleared</span>
</div>
<div class="flex items-center gap-1 font-label-sm text-label-sm text-[#065f46]">
<span class="material-symbols-outlined text-[14px]">verified</span>
<span class="font-medium">Dr. Elena Santos, DVM</span>
</div>
</div>
<div class="bg-surface-container-lowest rounded-xl p-space-md shadow-sm flex flex-col justify-between">
<div class="flex items-center justify-between">
<span class="font-label-sm text-label-sm uppercase tracking-wider text-secondary font-semibold">Completed Transfers</span>
<span class="p-1 rounded bg-surface-container text-secondary">
<span class="material-symbols-outlined text-[18px]">verified</span>
</span>
</div>
<div class="my-2 flex items-baseline gap-space-xs">
<span class="font-code-num text-[28px] font-bold text-on-surface leading-none"><?= (int)$completedTransfersCount ?></span>
<span class="font-headline-sm text-headline-sm text-secondary">finalized</span>
</div>
<div class="flex items-center gap-1 font-label-sm text-label-sm text-secondary">
<span class="material-symbols-outlined text-[14px]">pets</span>
<span class="">Custody transferred to adopters</span>
</div>
</div>
</div>
<div class="bg-surface-container-lowest rounded-xl shadow-sm overflow-hidden flex flex-col">
<div class="p-space-md bg-surface-container-low flex flex-col sm:flex-row sm:items-center justify-between gap-space-sm">
<div class="flex items-center gap-space-sm">
<span class="font-headline-sm text-headline-sm text-on-surface font-semibold">Scheduled Departures Queue</span>
<span class="px-2 py-0.5 rounded bg-surface-container-highest text-on-surface font-code-num text-code-num font-semibold"><?= count($queue) ?> Active in Queue</span>
</div>
<form method="GET" action="READY_FOR_ADOPTION_V1.php" class="flex flex-wrap items-center gap-space-xs">
<div class="relative flex items-center">
<span class="material-symbols-outlined absolute left-2 text-[16px] text-secondary">filter_alt</span>
<input name="search" value="<?= htmlspecialchars($search) ?>" class="h-8 pl-8 pr-3 bg-surface-container-lowest rounded text-body-sm font-body-sm text-on-surface placeholder:text-secondary focus:outline-none focus:bg-surface-container-lowest border border-outline-variant/30" placeholder="Filter queue entries..." type="text">
</div>
<select name="species" onchange="this.form.submit()" class="h-8 px-2 rounded bg-surface-container-lowest text-secondary text-body-sm focus:outline-none border border-outline-variant/30">
<option value="all" <?= $speciesFilter === 'all' ? 'selected' : '' ?>>All Species</option>
<option value="dog" <?= $speciesFilter === 'dog' ? 'selected' : '' ?>>Dogs</option>
<option value="cat" <?= $speciesFilter === 'cat' ? 'selected' : '' ?>>Cats</option>
<option value="small" <?= $speciesFilter === 'small' ? 'selected' : '' ?>>Small Animals</option>
</select>
<select name="status" onchange="this.form.submit()" class="h-8 px-2 rounded bg-surface-container-lowest text-secondary text-body-sm focus:outline-none border border-outline-variant/30">
<option value="all" <?= $statusFilter === 'all' ? 'selected' : '' ?>>All Phases</option>
<option value="ready" <?= $statusFilter === 'ready' ? 'selected' : '' ?>>Awaiting Pickup</option>
<option value="transferred" <?= $statusFilter === 'transferred' ? 'selected' : '' ?>>Custody Transferred</option>
<option value="pending" <?= $statusFilter === 'pending' ? 'selected' : '' ?>>Prep Pending</option>
</select>
<select name="sort" onchange="this.form.submit()" class="h-8 px-2 rounded bg-surface-container-lowest text-secondary text-body-sm focus:outline-none border border-outline-variant/30">
<option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Newest First</option>
<option value="pickup" <?= $sort === 'pickup' ? 'selected' : '' ?>>Sort by Pickup</option>
<option value="name" <?= $sort === 'name' ? 'selected' : '' ?>>Sort by Name</option>
</select>
<?php if ($search !== '' || $speciesFilter !== 'all' || $statusFilter !== 'all'): ?>
<a href="READY_FOR_ADOPTION_V1.php" class="h-8 px-2.5 rounded bg-surface-container text-secondary hover:text-on-surface text-body-sm flex items-center gap-1" title="Reset Filters">
<span class="material-symbols-outlined text-[14px]">close</span>
<span>Clear</span>
</a>
<?php endif; ?>
</form>
</div>
<div class="overflow-x-auto">
<table class="w-full text-left">
<thead>
<tr class="bg-surface-container-high text-secondary uppercase font-label-sm text-label-sm tracking-wider">
<th class="py-3 px-space-md">Pet Identity</th>
<th class="py-3 px-space-md">Confirmed Adopter</th>
<th class="py-3 px-space-md">Scheduled Handover</th>
<th class="py-3 px-space-md">Readiness Phase</th>
<th class="py-3 px-space-md text-right">Actions</th>
</tr>
</thead>
<tbody class="divide-none font-body-sm text-body-sm">
<?php if (empty($queue)): ?>
<tr>
<td colspan="5" class="py-12 text-center text-secondary">
<span class="material-symbols-outlined text-[40px] text-slate-300 mb-2">inventory_2</span>
<p class="font-semibold text-slate-600 text-base">No handover dossiers match your criteria.</p>
<p class="text-[12px] text-slate-400 mt-1">Applications reaching final stage from verified users will appear in this dispatch bay.</p>
</td>
</tr>
<?php else: ?>
<?php foreach ($queue as $app): 
  $p = get_ready_app_payload($app);
  $isSelected = ($selectedPayload && $selectedPayload['id'] === $p['id']);
?>
<tr class="<?= $isSelected ? 'bg-primary-fixed/20' : 'hover:bg-surface-container' ?> transition-colors cursor-pointer border-b border-outline-variant/10" onclick="openHandoverForApp(<?= $p['id'] ?>)" data-app-id="<?= $p['id'] ?>">
<td class="py-3.5 px-space-md">
<div class="flex items-center gap-space-sm">
<div class="w-9 h-9 rounded-lg bg-surface-container-high overflow-hidden shrink-0 border border-slate-200">
<img class="w-full h-full object-cover" loading="lazy" decoding="async" alt="<?= htmlspecialchars($p['petName']) ?>" src="<?= htmlspecialchars($p['petPhoto']) ?>" onerror="this.src='../photos/images/Cats/Puspin/Bella/091ec49b-fc17-4f62-895e-5259b873fce0.jpg'">
</div>
<div class="flex flex-col">
<div class="flex items-center gap-1">
<span class="font-headline-sm text-headline-sm text-on-surface font-bold"><?= htmlspecialchars($p['petName']) ?></span>
<?php if ($isSelected): ?>
<span class="font-code-num text-[11px] text-primary bg-primary-fixed px-1 py-0.2 rounded font-semibold">ACTIVE INSPECTION</span>
<?php endif; ?>
</div>
<span class="font-label-sm text-label-sm text-secondary"><?= htmlspecialchars($p['petBreed']) ?> • ID <?= htmlspecialchars($p['petId']) ?></span>
</div>
</div>
</td>
<td class="py-3.5 px-space-md">
<div class="flex flex-col">
<div class="flex items-center gap-1.5">
<span class="font-headline-sm text-headline-sm text-on-surface font-semibold"><?= htmlspecialchars($p['applicantName']) ?></span>
<span class="bg-[#d1fae5] text-[#065f46] text-[10px] px-1.5 py-0.2 rounded font-bold uppercase">Verified</span>
</div>
<span class="font-code-num text-code-num text-secondary">Case <?= htmlspecialchars($p['refId']) ?></span>
</div>
</td>
<td class="py-3.5 px-space-md">
<div class="flex flex-col">
<span class="font-headline-sm text-headline-sm text-on-surface font-semibold flex items-center gap-1">
<span class="material-symbols-outlined text-[16px] text-primary">event</span>
<?= htmlspecialchars($p['pickupSlot']) ?>
</span>
<span class="font-label-sm text-label-sm text-secondary">Bay 2 • <?= htmlspecialchars($p['shelter']) ?></span>
</div>
</td>
<td class="py-3.5 px-space-md">
<div class="flex flex-col items-start gap-1">
<span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full <?= $p['phaseBadgeBg'] ?> <?= $p['phaseBadgeText'] ?> font-label-sm text-label-sm font-semibold">
<span class="w-1.5 h-1.5 rounded-full <?= $p['phaseDotBg'] ?>"></span>
<?= htmlspecialchars($p['phaseLabel']) ?>
</span>
<span class="font-code-num text-[11px] <?= $p['checklistCompletedCount'] === 3 ? 'text-[#065f46]' : 'text-[#92400e]' ?> font-semibold">
<?= (int)$p['checklistCompletedCount'] ?>/3 Pre-Flight Ready
</span>
<?php if (!empty($p['isFeePendingVerification'])): ?>
<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-amber-100 text-amber-800 border border-amber-300 font-code-num text-[10px] font-bold">
  <span class="w-1.5 h-1.5 rounded-full bg-amber-500 animate-pulse"></span>
  Verify Payment Receipt
</span>
<?php elseif (!empty($p['isFeeVerified'])): ?>
<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-[#d1fae5] text-[#065f46] font-code-num text-[10px] font-bold">
  ✓ Fee Approved
</span>
<?php elseif (!empty($p['isFeeRejected'])): ?>
<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-[#fee2e2] text-[#991b1b] font-code-num text-[10px] font-bold">
  Receipt Re-upload Needed
</span>
<?php endif; ?>
</div>
</td>
<td class="py-3.5 px-space-md text-right">
<button type="button" onclick="event.stopPropagation(); openHandoverForApp(<?= $p['id'] ?>);" class="h-8 px-3 rounded <?= $isSelected ? 'bg-primary text-on-primary' : 'bg-surface-container-high text-on-surface hover:bg-surface-variant' ?> font-headline-sm text-[12px] font-semibold transition-colors inline-flex items-center gap-1 shadow-sm">
<span><?= $isSelected ? 'Open Dossier' : 'Inspect' ?></span>
<span class="material-symbols-outlined text-[14px]"><?= $isSelected ? 'arrow_forward' : 'chevron_right' ?></span>
</button>
</td>
</tr>
<?php endforeach; ?>
<?php endif; ?>
</tbody>
</table>
</div>
<div class="p-space-sm bg-surface-container-low flex items-center justify-between font-label-sm text-label-sm text-secondary">
<span>Showing <?= count($queue) ?> of <?= count($allApplications) ?> verified applications in handover bay</span>
<div class="flex items-center gap-space-xs">
<span class="text-[11px] text-slate-400">Adoptly Physical Handover Protocol v2.4</span>
</div>
</div>
</div>
</div>

<!-- Handover Drawer Backdrop & Aside Panel -->
<div class="fixed inset-0 bg-on-surface/40 z-50 backdrop-blur-[2px] transition-opacity duration-200" id="drawer-backdrop" onclick="toggleDrawer(false)" style="opacity: 0; pointer-events: none;"></div>
<aside class="fixed top-0 right-0 h-screen w-full max-w-[560px] bg-surface-container-lowest z-50 shadow-2xl flex flex-col justify-between overflow-hidden transition-transform duration-200" id="handover-drawer" style="background-color: #FFFFFF; transform: translateX(100%);">
<?php if (!$selectedPayload): ?>
<div class="p-space-lg bg-surface-container-low flex items-center justify-between border-b border-outline-variant/20">
  <div class="flex items-center gap-2">
    <span class="p-1 rounded bg-primary-fixed text-primary"><span class="material-symbols-outlined text-[20px]">transfer_within_a_station</span></span>
    <span class="font-headline-lg text-headline-lg text-on-surface font-bold">Adoption Handover</span>
  </div>
  <button class="w-8 h-8 rounded-lg bg-surface-container hover:bg-surface-container-high flex items-center justify-center text-secondary hover:text-on-surface transition-colors" onclick="toggleDrawer(false)" title="Close drawer" type="button">
    <span class="material-symbols-outlined text-[20px]">close</span>
  </button>
</div>
<div class="flex-1 flex flex-col items-center justify-center p-10 text-center gap-3">
  <span class="material-symbols-outlined text-5xl text-slate-300">inventory_2</span>
  <h3 class="font-headline-md text-on-surface font-bold">No Handover Dossier Selected</h3>
  <p class="font-body-sm text-secondary max-w-xs">Once an application reaches Contract Review or Ready for Adoption, select it from the queue to manage pickup scheduling, pre-flight checklists, and custody transfer.</p>
  <a href="Adoption_Contracts.php" class="mt-2 px-4 py-2 rounded-lg bg-primary text-on-primary text-xs font-semibold hover:bg-primary-container transition-colors">Go to Adoption Contracts</a>
</div>
<?php else: ?>
<div class="p-space-lg bg-surface-container-low flex flex-col gap-space-sm shrink-0">
<div class="flex items-center justify-between">
<div class="flex items-center gap-2">
<span class="p-1 rounded bg-primary-fixed text-primary">
<span class="material-symbols-outlined text-[20px]">transfer_within_a_station</span>
</span>
<div class="flex flex-col">
<span class="font-headline-lg text-headline-lg text-on-surface font-bold">Adoption Handover</span>
<span class="font-code-num text-[11px] text-secondary">Case <span id="drawer-case-id"><?= htmlspecialchars($selectedPayload['refId']) ?></span> • <span id="drawer-shelter-top"><?= htmlspecialchars($selectedPayload['shelter']) ?></span></span>
</div>
</div>
<button class="w-8 h-8 rounded-lg bg-surface-container hover:bg-surface-container-high flex items-center justify-center text-secondary hover:text-on-surface transition-colors" onclick="toggleDrawer(false)" title="Close drawer" type="button">
<span class="material-symbols-outlined text-[20px]">close</span>
</button>
</div>
<div class="flex items-center justify-between bg-surface-container-lowest p-space-sm rounded-lg shadow-sm">
<div class="flex items-center gap-space-sm">
<div class="relative flex items-center">
<div class="w-12 h-12 rounded-lg bg-surface-container overflow-hidden border border-slate-200">
<img id="drawer-pet-image" class="w-full h-full object-cover" loading="lazy" decoding="async" alt="<?= htmlspecialchars($selectedPayload['petName']) ?>" src="<?= htmlspecialchars($selectedPayload['petPhoto']) ?>" onerror="this.src='../photos/images/Cats/Puspin/Bella/091ec49b-fc17-4f62-895e-5259b873fce0.jpg'">
</div>
<div class="w-7 h-7 rounded-full bg-surface-container-high flex items-center justify-center -ml-3 shadow-md">
<span class="material-symbols-outlined text-primary text-[15px]">favorite</span>
</div>
</div>
<div class="flex flex-col">
<span id="drawer-pet-applicant-title" class="font-headline-sm text-headline-sm text-on-surface font-bold"><?= htmlspecialchars($selectedPayload['petName']) ?>'s Adoption by <?= htmlspecialchars($selectedPayload['applicantName']) ?></span>
<span id="drawer-subtitle" class="font-label-sm text-label-sm text-secondary">Contract ID <?= htmlspecialchars($selectedPayload['refId']) ?> • Pet Catalog <?= htmlspecialchars($selectedPayload['petId']) ?></span>
</div>
</div>
<span id="drawer-status-badge" class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full <?= $selectedPayload['phaseBadgeBg'] ?> <?= $selectedPayload['phaseBadgeText'] ?> font-label-sm text-label-sm font-bold shadow-xs">
<span class="material-symbols-outlined text-[14px]">check_circle</span>
<span id="drawer-status-badge-text"><?= htmlspecialchars($selectedPayload['drawerBadge']) ?></span>
</span>
</div>
</div>
<div class="flex-1 overflow-y-auto p-space-lg flex flex-col gap-space-lg">
<div class="bg-surface-container-low rounded-xl p-space-md flex flex-col gap-space-md">
<div class="flex items-center justify-between">
<div class="flex items-center gap-1.5">
<span class="font-headline-sm text-headline-sm text-on-surface font-bold uppercase tracking-tight">Applicant &amp; Pet Summary</span>
</div>
<span class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-surface-container-highest text-secondary font-label-sm text-label-sm font-semibold">
<span class="material-symbols-outlined text-[12px]">lock</span>
<span class="">Locked • Verified Record</span>
</span>
</div>
<div class="grid grid-cols-1 sm:grid-cols-2 gap-space-sm">
<div class="bg-surface-container-lowest p-space-sm rounded-lg flex flex-col justify-between shadow-xs">
<span class="font-label-sm text-label-sm text-secondary uppercase font-semibold">Primary Contact Phone</span>
<span id="drawer-phone" class="font-code-num text-code-num text-on-surface font-bold my-1"><?= htmlspecialchars($selectedPayload['phone'] ?? '+63 917 555 0100') ?></span>
<div class="flex items-center gap-1.5 mt-1">
<a id="drawer-phone-link" class="h-6 px-2 rounded bg-surface-container hover:bg-surface-container-high text-on-surface font-label-sm text-label-sm flex items-center gap-1" href="tel:<?= htmlspecialchars($selectedPayload['phone'] ?? '+639175550100') ?>">
<span class="material-symbols-outlined text-[12px]">call</span>
<span class="">Call</span>
</a>
<a id="drawer-sms-link" class="h-6 px-2 rounded bg-surface-container hover:bg-surface-container-high text-on-surface font-label-sm text-label-sm flex items-center gap-1" href="sms:<?= htmlspecialchars($selectedPayload['phone'] ?? '+639175550100') ?>">
<span class="material-symbols-outlined text-[12px]">chat</span>
<span class="">SMS</span>
</a>
</div>
</div>
<div class="bg-surface-container-lowest p-space-sm rounded-lg flex flex-col justify-between shadow-xs">
<span class="font-label-sm text-label-sm text-secondary uppercase font-semibold">Verified Email Address</span>
<span id="drawer-email" class="font-body-sm text-body-sm text-on-surface font-semibold truncate my-1" title="<?= htmlspecialchars($selectedPayload['email'] ?? 'adopter@adoptly.ph') ?>"><?= htmlspecialchars($selectedPayload['email'] ?? 'adopter@adoptly.ph') ?></span>
<div class="flex items-center gap-1.5 mt-1">
<a id="drawer-email-link" class="h-6 px-2 rounded bg-surface-container hover:bg-surface-container-high text-on-surface font-label-sm text-label-sm flex items-center gap-1" href="mailto:<?= htmlspecialchars($selectedPayload['email'] ?? 'adopter@adoptly.ph') ?>">
<span class="material-symbols-outlined text-[12px]">mail</span>
<span class="">Email Adopter</span>
</a>
</div>
</div>
</div>
<div class="bg-surface-container-lowest p-space-sm rounded-lg flex flex-col gap-0.5 shadow-xs">
<span class="font-label-sm text-label-sm text-secondary uppercase font-semibold">Registered Domicile</span>
<span id="drawer-location" class="font-body-sm text-body-sm text-on-surface font-medium"><?= htmlspecialchars($selectedPayload['location'] ?? 'Quezon City, Metro Manila') ?></span>
<span class="font-label-sm text-label-sm text-[#065f46] flex items-center gap-1 mt-0.5">
<span class="material-symbols-outlined text-[13px]">home_work</span>
<span class="">Verified Guardian Address &amp; Housing Documentation on File</span>
</span>
</div>
<div class="bg-surface-container p-space-sm rounded-lg flex flex-col gap-1">
<div class="flex items-center gap-1 font-label-sm text-label-sm uppercase tracking-wider text-secondary font-bold">
<span class="material-symbols-outlined text-[14px] text-primary">clinical_notes</span>
<span class="">Final Clinical Sign-Off Notes</span>
</div>
<p id="drawer-clinical-notes" class="font-body-sm text-body-sm text-on-surface">
<?= htmlspecialchars($selectedPayload['clinicalNotes'] ?? 'Pending veterinary dossier review.') ?>
</p>
</div>
<?php
  $bVac = !empty($selectedPayload['bundleVaccineDossier']);
  $bPack = !empty($selectedPayload['bundleStarterPack']);
  $bChip = !empty($selectedPayload['bundleMicrochip']);
  $bLeg = !empty($selectedPayload['bundleLegalCovenant']);
?>
<div class="flex flex-col gap-1.5">
<span class="font-label-sm text-label-sm uppercase tracking-wider text-secondary font-bold">Physical Handover Bundle Checklist (Staff Verified)</span>
<div class="grid grid-cols-1 sm:grid-cols-2 gap-1.5">
<div class="flex items-center gap-2 p-2 rounded bg-surface-container-lowest font-body-sm text-body-sm shadow-xs">
<span id="drawer-bundle-vaccine-icon" class="material-symbols-outlined text-[16px] <?= $bVac ? 'text-[#059669]' : 'text-slate-400' ?>"><?= $bVac ? 'check_box' : 'check_box_outline_blank' ?></span>
<span id="drawer-bundle-vaccine-label" class="<?= $bVac ? 'text-on-surface' : 'text-secondary' ?>">Printed Vaccine Dossier<?= $bVac ? '' : ' (Pending)' ?></span>
</div>
<div class="flex items-center gap-2 p-2 rounded bg-surface-container-lowest font-body-sm text-body-sm shadow-xs">
<span id="drawer-bundle-pack-icon" class="material-symbols-outlined text-[16px] <?= $bPack ? 'text-[#059669]' : 'text-slate-400' ?>"><?= $bPack ? 'check_box' : 'check_box_outline_blank' ?></span>
<span id="drawer-bundle-pack-label" class="<?= $bPack ? 'text-on-surface' : 'text-secondary' ?>">30-Day Starter Food Pack<?= $bPack ? '' : ' (Pending)' ?></span>
</div>
<div class="flex items-center gap-2 p-2 rounded bg-surface-container-lowest font-body-sm text-body-sm shadow-xs">
<span id="drawer-bundle-chip-icon" class="material-symbols-outlined text-[16px] <?= $bChip ? 'text-[#059669]' : 'text-slate-400' ?>"><?= $bChip ? 'check_box' : 'check_box_outline_blank' ?></span>
<span id="drawer-microchip-id" class="<?= $bChip ? 'text-on-surface' : 'text-secondary' ?>">Microchip Tag (<?= htmlspecialchars($selectedPayload['microchip'] ?? 'Not Assigned') ?>)</span>
</div>
<div class="flex items-center gap-2 p-2 rounded bg-surface-container-lowest font-body-sm text-body-sm shadow-xs">
<span id="drawer-bundle-legal-icon" class="material-symbols-outlined text-[16px] <?= $bLeg ? 'text-[#059669]' : 'text-slate-400' ?>"><?= $bLeg ? 'check_box' : 'check_box_outline_blank' ?></span>
<span id="drawer-bundle-legal-label" class="<?= $bLeg ? 'text-on-surface' : 'text-secondary' ?>">Signed Legal Covenant Copy<?= $bLeg ? '' : ' (Pending)' ?></span>
</div>
</div>
</div>
</div>
<div class="bg-surface-container-lowest rounded-xl p-space-md shadow-md flex flex-col gap-space-md">
<div class="flex items-center justify-between">
<div class="flex items-center gap-1.5">
<span class="w-2 h-2 rounded-full bg-primary animate-ping"></span>
<span class="font-label-sm text-label-sm uppercase tracking-widest text-primary font-bold">Confirmed Pickup Schedule</span>
</div>
<button class="text-primary hover:text-primary-container font-label-md text-label-md font-semibold flex items-center gap-1 transition-colors" onclick="toggleReschedule()" type="button">
<span class="material-symbols-outlined text-[15px]">edit_calendar</span>
<span id="reschedule-btn-label" class="">Edit Date/Time</span>
</button>
</div>
<div class="bg-primary/5 p-space-md rounded-xl flex flex-col gap-1">
<div class="flex items-center gap-2">
<span class="material-symbols-outlined text-primary text-[24px]">event_available</span>
<span id="drawer-pickup-slot" class="font-headline-lg text-headline-lg text-on-surface font-bold"><?= htmlspecialchars($selectedPayload['pickupSlot'] ?? 'Friday, Oct 16, 2026 at 2:00 PM') ?></span>
</div>
<div class="flex items-center gap-space-sm pl-8 text-secondary font-body-sm text-body-sm">
<span class="flex items-center gap-1">
<span class="material-symbols-outlined text-[14px]">location_on</span>
<span id="drawer-shelter-bay">Main Shelter Intake &amp; Handover Bay 2</span>
</span>
<span class="">•</span>
<span class="font-code-num text-code-num text-primary font-semibold">Slot #H-04</span>
</div>
</div>
<div class="hidden flex-col gap-space-sm p-space-sm bg-surface-container-low rounded-lg transition-all" id="reschedule-panel">
<span class="font-label-sm text-label-sm uppercase font-bold text-secondary">Select New Handover Window</span>
<div class="grid grid-cols-2 gap-space-sm">
<div class="flex flex-col gap-1">
<label class="font-label-sm text-label-sm text-secondary">Calendar Date</label>
<input id="reschedule-input-date" class="h-9 px-2 rounded bg-surface-container-lowest font-body-sm text-body-sm text-on-surface focus:outline-none" type="date" value="<?= date('Y-m-d') ?>">
</div>
<div class="flex flex-col gap-1">
<label class="font-label-sm text-label-sm text-secondary">Time Slot</label>
<select id="reschedule-input-slot" class="h-9 px-2 rounded bg-surface-container-lowest font-body-sm text-body-sm text-on-surface focus:outline-none">
<option selected="">2:00 PM - 2:30 PM (Bay 2)</option>
<option>2:30 PM - 3:00 PM (Bay 2)</option>
<option>3:30 PM - 4:00 PM (Bay 1)</option>
<option>4:15 PM - 4:45 PM (Bay 3)</option>
<option>10:00 AM - 10:30 AM (Morning Bay)</option>
<option>11:30 AM - 12:00 PM (Noon Bay)</option>
</select>
</div>
</div>
<div class="flex items-center justify-between pt-1">
<span class="font-label-sm text-[11px] text-secondary italic">
Rescheduling automatically logs the appointment in the adopter dossier.
</span>
<button class="h-7 px-3 rounded bg-primary text-on-primary font-label-sm text-label-sm font-semibold" onclick="confirmReschedule()" type="button">
Save Slot
</button>
</div>
</div>
</div>
<?php
  $selCount = (int)($selectedPayload['checklistCompletedCount'] ?? 0);
  $selContractOk = !empty($selectedPayload['isContractSigned']);
  $selFeeOk = !empty($selectedPayload['isFeeSettled']);
  $selMedOk = !empty($selectedPayload['isMedicalPrepared']);
?>
<div class="flex flex-col gap-space-sm">
<div class="flex items-center justify-between">
<span class="font-headline-sm text-headline-sm text-on-surface font-bold uppercase tracking-tight">Handover Checklist (Pre-Flight Check)</span>
<span id="drawer-checklist-count" class="font-label-sm text-label-sm <?= $selCount === 3 ? 'text-[#065f46]' : 'text-[#92400e]' ?> font-bold"><?= $selCount ?> of 3 Completed</span>
</div>
<div class="flex flex-col gap-2">
<div class="bg-surface-container-lowest p-space-sm rounded-lg flex items-center justify-between shadow-xs">
<div class="flex items-center gap-space-sm">
<div id="drawer-check-contract-box" class="w-6 h-6 rounded <?= $selContractOk ? 'bg-[#d1fae5] text-[#065f46]' : 'bg-[#fef3c7] text-[#92400e]' ?> flex items-center justify-center shrink-0">
<span id="drawer-check-contract-icon" class="material-symbols-outlined text-[16px] font-bold"><?= $selContractOk ? 'check' : 'hourglass_empty' ?></span>
</div>
<div class="flex flex-col">
<span class="font-headline-sm text-headline-sm text-on-surface font-semibold">Adoption Contract Signed</span>
<span id="drawer-check-contract-sub" class="font-code-num text-[11px] <?= $selContractOk ? 'text-secondary' : 'text-[#92400e]' ?>"><?= htmlspecialchars($selectedPayload['contractSubtext'] ?? 'Pending adopter digital signature & legal execution') ?></span>
</div>
</div>
<a id="drawer-contract-link" href="Adoption_Contracts.php?app_id=<?= (int)($selectedPayload['id'] ?? 0) ?>&amp;pet=<?= urlencode($selectedPayload['petName'] ?? '') ?>" class="text-tertiary hover:text-primary transition-colors p-1" title="View Agreement Transcript">
<span class="material-symbols-outlined text-[18px]">visibility</span>
</a>
</div>
<?php
  $selFeeSubmitted = !empty($selectedPayload['isFeeSubmitted']);
  $selFeePending = !empty($selectedPayload['isFeePendingVerification']);
  $selFeeRejected = !empty($selectedPayload['isFeeRejected']);
?>
<div class="bg-surface-container-lowest p-space-sm rounded-lg flex flex-col gap-2 shadow-xs border <?= $selFeePending ? 'border-amber-300 bg-amber-50/30' : ($selFeeRejected ? 'border-red-200 bg-red-50/20' : 'border-transparent') ?>" id="drawer-fee-card">
<div class="flex items-center justify-between gap-2">
<div class="flex items-center gap-space-sm min-w-0">
<div id="drawer-check-fee-box" class="w-6 h-6 rounded <?= $selFeeOk ? 'bg-[#d1fae5] text-[#065f46]' : ($selFeeRejected ? 'bg-[#fee2e2] text-[#991b1b]' : 'bg-[#fef3c7] text-[#92400e]') ?> flex items-center justify-center shrink-0">
<span id="drawer-check-fee-icon" class="material-symbols-outlined text-[16px] font-bold"><?= $selFeeOk ? 'check' : ($selFeePending ? 'fact_check' : ($selFeeRejected ? 'error' : 'hourglass_empty')) ?></span>
</div>
<div class="flex flex-col min-w-0">
<div class="flex items-center gap-1.5 flex-wrap">
  <span class="font-headline-sm text-headline-sm text-on-surface font-semibold">Adoption Fees Settled</span>
  <span id="drawer-fee-status-pill" class="<?= $selFeeOk ? 'bg-[#d1fae5] text-[#065f46]' : ($selFeePending ? 'bg-amber-100 text-amber-800 border border-amber-300' : ($selFeeRejected ? 'bg-[#fee2e2] text-[#991b1b]' : 'bg-slate-100 text-slate-600')) ?> px-1.5 py-0.5 rounded font-code-num text-[10px] font-bold uppercase">
    <?= $selFeeOk ? 'Verified' : ($selFeePending ? 'Pending Approval' : ($selFeeRejected ? 'Re-upload Needed' : 'Unpaid')) ?>
  </span>
</div>
<span id="drawer-fee-text" class="font-code-num text-[11px] <?= $selFeeOk ? 'text-[#065f46]' : ($selFeeRejected ? 'text-[#991b1b]' : 'text-[#92400e]') ?> truncate"><?= htmlspecialchars($selectedPayload['feeSubtext'] ?? 'Settlement & receipt upload awaiting adopter submission') ?></span>
</div>
</div>
<button id="drawer-fee-proof-btn" onclick="openPaymentVerifyModal()" class="<?= $selFeeSubmitted ? 'text-primary hover:text-primary-container cursor-pointer' : 'text-slate-400 hover:text-secondary cursor-pointer' ?> transition-colors p-1 shrink-0" title="<?= $selFeeSubmitted ? 'Inspect Receipt & Verify Payment' : 'No receipt uploaded yet' ?>" type="button">
<span class="material-symbols-outlined text-[18px]">receipt_long</span>
</button>
</div>
<div id="drawer-fee-actions-bar" class="<?= $selFeeSubmitted ? 'flex' : 'hidden' ?> items-center gap-1.5 pt-1.5 border-t border-outline-variant/20 flex-wrap">
  <button type="button" onclick="openPaymentVerifyModal()" class="h-7 px-2.5 rounded bg-surface-container hover:bg-surface-container-high text-on-surface text-[11px] font-semibold inline-flex items-center gap-1 cursor-pointer">
    <span class="material-symbols-outlined text-[14px]">visibility</span>
    <span>Inspect Receipt</span>
  </button>
  <form id="quick-approve-payment-form" method="POST" action="READY_FOR_ADOPTION_V1.php" class="<?= !$selFeeOk ? 'inline-flex' : 'hidden' ?>">
    <input type="hidden" name="action" value="verify_payment">
    <input type="hidden" name="payment_decision" value="verify">
    <input type="hidden" name="app_id" id="quick-approve-payment-app-id" value="<?= (int)($selectedPayload['id'] ?? 0) ?>">
    <button type="submit" class="h-7 px-3 rounded bg-[#059669] hover:bg-[#047857] text-white text-[11px] font-bold inline-flex items-center gap-1 shadow-xs cursor-pointer">
      <span class="material-symbols-outlined text-[14px]">verified</span>
      <span>Verify &amp; Approve</span>
    </button>
  </form>
  <button id="quick-reject-payment-btn" type="button" onclick="openPaymentVerifyModal(true)" class="<?= !$selFeeRejected ? 'inline-flex' : 'hidden' ?> h-7 px-2.5 rounded bg-[#FFEBEE] hover:bg-[#FFCDD2] text-[#B71C1C] text-[11px] font-semibold items-center gap-1 cursor-pointer">
    <span class="material-symbols-outlined text-[14px]">close</span>
    <span>Reject</span>
  </button>
</div>
</div>
<div class="bg-surface-container-lowest p-space-sm rounded-lg flex items-center justify-between shadow-xs">
<div class="flex items-center gap-space-sm">
<div id="drawer-check-medical-box" class="w-6 h-6 rounded <?= $selMedOk ? 'bg-[#d1fae5] text-[#065f46]' : 'bg-[#fef3c7] text-[#92400e]' ?> flex items-center justify-center shrink-0">
<span id="drawer-check-medical-icon" class="material-symbols-outlined text-[16px] font-bold"><?= $selMedOk ? 'check' : 'hourglass_empty' ?></span>
</div>
<div class="flex flex-col">
<span class="font-headline-sm text-headline-sm text-on-surface font-semibold">Medical Records Prepared</span>
<span id="drawer-check-medical-sub" class="font-code-num text-[11px] <?= $selMedOk ? 'text-secondary' : 'text-[#92400e]' ?>"><?= htmlspecialchars($selectedPayload['medicalSubtext'] ?? 'Awaiting full veterinary clearance in Intake & Health Management') ?></span>
</div>
</div>
<a id="drawer-medical-link" href="INTAKE_AND_HEALTH_MANAGEMENT_V1.php?pet=<?= urlencode($selectedPayload['petName'] ?? '') ?>" class="text-tertiary hover:text-primary transition-colors p-1" title="Inspect Certifications">
<span class="material-symbols-outlined text-[18px]">open_in_new</span>
</a>
</div>
</div>
</div>
<!-- Handover & No-Show Notes Log -->
<div id="drawer-notes-section" class="<?= (!empty($selectedPayload['noShowFlagged']) || !empty($selectedPayload['notes'])) ? 'flex' : 'hidden' ?> flex-col gap-1.5 p-space-sm rounded-xl bg-[#FFF8F6] border border-[#F5D6D0]">
  <div class="flex items-center justify-between gap-2">
    <span class="font-label-sm text-label-sm uppercase tracking-wider text-secondary font-bold flex items-center gap-1">
      <span class="material-symbols-outlined text-[14px] text-primary">history_edu</span>
      <span>Recent Handover &amp; Follow-Up Notes</span>
    </span>
    <span id="drawer-noshow-badge" class="<?= !empty($selectedPayload['noShowFlagged']) ? 'inline-flex' : 'hidden' ?> items-center gap-1 px-2 py-0.5 rounded-full bg-[#FFEBEE] text-[#B71C1C] font-label-sm text-[10px] font-bold uppercase">
      <span class="material-symbols-outlined text-[12px]">warning</span>
      No-Show Flagged
    </span>
  </div>
  <pre id="drawer-notes-content" class="font-body-sm text-[12px] text-on-surface whitespace-pre-wrap break-words m-0 leading-relaxed"><?= htmlspecialchars($selectedPayload['notes'] ?? '') ?></pre>
</div>
</div>
<div class="p-space-lg bg-surface-container-low flex flex-col gap-space-sm shrink-0 shadow-lg">
<div class="flex items-center gap-space-sm">
<?php
  $selIsApproved = !empty($selectedPayload['isApproved']);
  $selIsFinalized = !empty($selectedPayload['isFinalized']);
?>
<form id="approve-ready-form" method="POST" action="READY_FOR_ADOPTION_V1.php" class="flex-1 <?= (!$selIsApproved && !$selIsFinalized) ? 'flex' : 'hidden' ?>" onsubmit="return confirm('Approve ' + currentDrawerPetName + ' for Ready for Adoption? This will unlock Stage 03 on the adopter dashboard.');">
<input type="hidden" name="action" value="approve_ready">
<input type="hidden" name="app_id" id="approve-ready-form-app-id" value="<?= $selectedPayload['id'] ?? 0 ?>">
<button class="w-full h-11 px-space-md rounded-lg bg-[#059669] hover:bg-[#047857] text-white font-headline-sm text-headline-sm font-bold flex items-center justify-center gap-2 shadow-md transition-all active:scale-[0.99]" type="submit">
<span class="material-symbols-outlined text-[20px]">check_circle</span>
<span>Approve Ready for Adoption</span>
</button>
</form>
<div id="complete-handover-form" class="flex-1 <?= ($selIsApproved && !$selIsFinalized) ? 'flex' : 'hidden' ?>">
<input type="hidden" id="handover-form-app-id" value="<?= $selectedPayload['id'] ?? 0 ?>">
<button onclick="openFinalPickupDialog()" class="w-full h-11 px-space-md rounded-lg bg-primary hover:bg-primary-container text-on-primary font-headline-sm text-headline-sm font-bold flex items-center justify-center gap-2 shadow-md transition-all active:scale-[0.99] cursor-pointer" type="button">
<span class="material-symbols-outlined text-[20px]">how_to_reg</span>
<span class="">Confirm Pet Picked Up</span>
</button>
</div>
<div id="handover-done-badge" class="flex-1 h-11 px-space-md rounded-lg bg-[#d1fae5] text-[#065f46] font-headline-sm text-headline-sm font-bold items-center justify-center gap-2 <?= $selIsFinalized ? 'flex' : 'hidden' ?>">
<span class="material-symbols-outlined text-[20px]">verified</span>
<span>Custody Transferred</span>
</div>
<button class="h-11 px-space-md rounded-lg bg-surface-container-lowest hover:bg-surface-container text-on-surface font-headline-sm text-headline-sm font-semibold flex items-center justify-center gap-1.5 shadow-sm transition-colors" onclick="printHandoverDocs()" type="button">
<span class="material-symbols-outlined text-[18px] text-secondary">print</span>
<span class="">Print Docs</span>
</button>
</div>
<div class="flex items-center justify-between px-1">
<span class="font-label-sm text-[11px] text-secondary">
Transfers pet to archive and releases shelter physical custody responsibility.
</span>
<button class="text-error hover:underline font-label-sm text-label-sm font-semibold flex items-center gap-1 transition-colors" onclick="reportNoShow()" type="button">
<span class="material-symbols-outlined text-[14px]">warning</span>
<span class="">Report No-Show / Cancel</span>
</button>
</div>
</div>
<?php endif; ?>
</aside>

<script>
    const applicationsMap = <?= json_encode($queueClientData, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
    let currentDrawerPetName = <?= json_encode($selectedPayload['petName'] ?? '') ?>;
    let currentDrawerApplicantName = <?= json_encode($selectedPayload['applicantName'] ?? '') ?>;
    let currentChecklistCount = <?= (int)($selectedPayload['checklistCompletedCount'] ?? 0) ?>;
    let currentFeeProofUrl = <?= json_encode($selectedPayload['feeProofUrl'] ?? '') ?>;

    function setBundleItemState(iconId, labelId, isDone, baseLabel) {
      const iconEl = document.getElementById(iconId);
      const labelEl = document.getElementById(labelId);
      if (iconEl) {
        iconEl.textContent = isDone ? 'check_box' : 'check_box_outline_blank';
        iconEl.className = 'material-symbols-outlined text-[16px] ' + (isDone ? 'text-[#059669]' : 'text-slate-400');
      }
      if (labelEl) {
        if (typeof baseLabel === 'string') {
          labelEl.textContent = isDone ? baseLabel : (baseLabel + ' (Pending)');
        }
        labelEl.className = isDone ? 'text-on-surface' : 'text-secondary';
      }
    }

    function setChecklistItemState(boxId, iconId, subId, isDone, subText) {
      const boxEl = document.getElementById(boxId);
      const iconEl = document.getElementById(iconId);
      const subEl = document.getElementById(subId);
      if (boxEl) {
        boxEl.className = 'w-6 h-6 rounded ' + (isDone ? 'bg-[#d1fae5] text-[#065f46]' : 'bg-[#fef3c7] text-[#92400e]') + ' flex items-center justify-center shrink-0';
      }
      if (iconEl) {
        iconEl.textContent = isDone ? 'check' : 'hourglass_empty';
      }
      if (subEl) {
        subEl.textContent = subText || '';
        subEl.className = 'font-code-num text-[11px] ' + (isDone ? 'text-secondary' : 'text-[#92400e]');
      }
    }

    function openPaymentReceiptProof() {
      openPaymentVerifyModal(false);
    }

    let currentDrawerAppData = <?= json_encode($selectedPayload ?: null, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;

    function openPaymentVerifyModal(focusRejectNote = false) {
      const data = currentDrawerAppData;
      if (!data || !data.isFeeSubmitted) {
        alert('Adopter has not uploaded a payment receipt screenshot yet.');
        return;
      }
      const dlg = document.getElementById('paymentVerifyDialog');
      if (!dlg) return;

      const appIdInput = document.getElementById('pvAppIdInput');
      if (appIdInput) appIdInput.value = String(data.id || 0);
      const subEl = document.getElementById('pvSubtitle');
      if (subEl) subEl.textContent = (data.applicantName || 'Adopter') + ' • ' + (data.petName || 'Pet') + ' (' + (data.refId || '') + ')';
      const chanEl = document.getElementById('pvChannel');
      if (chanEl) chanEl.textContent = data.feeChannel || 'GCash';
      const refEl = document.getElementById('pvRef');
      if (refEl) refEl.textContent = data.feeRef || '—';
      const amtEl = document.getElementById('pvAmount');
      if (amtEl) amtEl.textContent = data.fee || '₱0.00';
      const fileEl = document.getElementById('pvFileName');
      if (fileEl) fileEl.textContent = data.feeProofName || 'Uploaded Receipt';
      const fullLink = document.getElementById('pvOpenFullLink');
      if (fullLink) fullLink.href = data.feeProofUrl || '#';
      const noteEl = document.getElementById('pvAdminNote');
      if (noteEl) noteEl.value = data.feeAdminNote || '';

      const previewWrap = document.getElementById('pvReceiptPreviewWrap');
      if (previewWrap) {
        const url = String(data.feeProofUrl || '');
        const isPdf = url.toLowerCase().endsWith('.pdf');
        previewWrap.innerHTML = isPdf
          ? '<iframe src="' + url.replace(/"/g, '&quot;') + '" class="w-full h-64 rounded-lg border border-gray-200 bg-white" title="Uploaded Payment Receipt PDF"></iframe>'
          : '<img src="' + url.replace(/"/g, '&quot;') + '" alt="Uploaded Payment Receipt" class="w-full max-h-64 object-contain rounded-lg bg-white border border-gray-200 mx-auto" />';
      }

      const statusBanner = document.getElementById('pvStatusBanner');
      if (statusBanner) {
        if (data.isFeeVerified) {
          statusBanner.className = 'rounded-lg px-3 py-2 text-xs font-semibold bg-[#E8F5E9] border border-[#C8E6C9] text-[#2E7D32]';
          statusBanner.textContent = '✓ Verified & Approved by ' + (data.feeVerifiedBy || 'Shelter Admin') + (data.feeVerifiedAt ? (' (' + data.feeVerifiedAt + ')') : '');
        } else if (data.isFeeRejected) {
          statusBanner.className = 'rounded-lg px-3 py-2 text-xs font-semibold bg-[#FFEBEE] border border-[#EF9A9A] text-[#B71C1C]';
          statusBanner.textContent = '✕ Re-upload Requested by ' + (data.feeVerifiedBy || 'Admin') + (data.feeAdminNote ? (' — ' + data.feeAdminNote) : '');
        } else {
          statusBanner.className = 'rounded-lg px-3 py-2 text-xs font-semibold bg-amber-50 border border-amber-200 text-amber-800';
          statusBanner.textContent = '⏳ Submitted for Verification — Review reference number & receipt below, then approve or reject.';
        }
      }

      if (!dlg.open) dlg.showModal();
      if (focusRejectNote && noteEl) {
        setTimeout(() => noteEl.focus(), 60);
      }
    }

    function submitPaymentVerification(decision) {
      const form = document.getElementById('paymentVerifyForm');
      const decInput = document.getElementById('pvDecisionInput');
      const noteEl = document.getElementById('pvAdminNote');
      if (!form || !decInput) return;
      if (decision === 'reject' && noteEl && !noteEl.value.trim()) {
        noteEl.value = 'Reference number could not be matched — please verify and upload a clearer payment receipt screenshot.';
      }
      decInput.value = decision;
      form.submit();
    }

    function openFinalPickupDialog() {
      const data = currentDrawerAppData;
      const dlg = document.getElementById('finalPickupDialog');
      if (!data || !dlg) return;

      const appIdInput = document.getElementById('fpAppIdInput');
      if (appIdInput) appIdInput.value = String(data.id || 0);

      const petImg = document.getElementById('fpPetPhoto');
      if (petImg) {
        petImg.src = data.petPhoto || '';
        petImg.alt = data.petName || 'Companion Pet';
      }
      const petNameEl = document.getElementById('fpPetName');
      if (petNameEl) petNameEl.textContent = data.petName || 'Pet';
      const petMetaEl = document.getElementById('fpPetMeta');
      if (petMetaEl) petMetaEl.textContent = (data.petBreed || 'Companion') + ' • ' + (data.petId || '') + ' • Chip: ' + (data.microchip || 'Not Assigned');
      const adopterNameEl = document.getElementById('fpAdopterName');
      if (adopterNameEl) adopterNameEl.textContent = data.applicantName || 'Adopter';
      const adopterMetaEl = document.getElementById('fpAdopterMeta');
      if (adopterMetaEl) adopterMetaEl.textContent = 'Case ' + (data.refId || '') + ' • ' + (data.shelter || 'Adoptly Shelter');

      const confirmPetSpan = document.getElementById('fpConfirmPetName');
      if (confirmPetSpan) confirmPetSpan.textContent = data.petName || 'this pet';
      const submitPetSpan = document.getElementById('fpSubmitPetName');
      if (submitPetSpan) submitPetSpan.textContent = data.petName || 'Pet';

      // Populate live 3-item pre-flight status pills
      function paintPill(id, ok, okLabel, pendingLabel) {
        const el = document.getElementById(id);
        if (!el) return;
        el.className = 'flex items-center justify-center gap-1 px-2.5 py-1.5 rounded-lg text-[11px] font-bold border ' + (ok
          ? 'bg-[#E8F5E9] border-[#C8E6C9] text-[#2E7D32]'
          : 'bg-amber-50 border-amber-200 text-amber-800');
        el.innerHTML = '<span class="material-symbols-outlined text-[14px]">' + (ok ? 'check_circle' : 'pending') + '</span><span>' + (ok ? okLabel : pendingLabel) + '</span>';
      }
      paintPill('fpPillContract', !!data.isContractSigned, 'Contract Signed', 'Contract Unsigned');
      paintPill('fpPillFee', !!data.isFeeVerified, 'Fee Verified', data.isFeeSubmitted ? 'Fee Pending Review' : 'Fee Unpaid');
      paintPill('fpPillMedical', !!data.isMedicalPrepared, 'Medical Cleared', 'Medical Pending');

      const warnBox = document.getElementById('fpAdvisoryBanner');
      const warnText = document.getElementById('fpAdvisoryText');
      const unsignedBlocker = document.getElementById('fpUnsignedBlocker');
      const unsignedLink = document.getElementById('fpUnsignedContractLink');
      const checklistWrap = document.getElementById('fpPickupChecklistWrap');
      const submitBtn = document.getElementById('fpSubmitBtn');

      if (!data.isContractSigned) {
        if (unsignedBlocker) unsignedBlocker.classList.remove('hidden');
        if (unsignedLink) unsignedLink.href = 'Adoption_Contracts.php?app_id=' + encodeURIComponent(data.id || 0);
        if (warnBox) warnBox.classList.add('hidden');
        if (checklistWrap) checklistWrap.classList.add('opacity-50', 'pointer-events-none');
      } else {
        if (unsignedBlocker) unsignedBlocker.classList.add('hidden');
        if (checklistWrap) checklistWrap.classList.remove('opacity-50', 'pointer-events-none');
        const cnt = Number(data.checklistCompletedCount || 0);
        if (warnBox && warnText) {
          if (cnt < 3) {
            warnBox.classList.remove('hidden');
            warnText.textContent = 'Heads up: ' + cnt + ' of 3 pre-flight items are verified. Proceed only if remaining fee or medical clearance has been confirmed on-site.';
          } else {
            warnBox.classList.add('hidden');
          }
        }
      }

      // Reset checkboxes & optional notes cleanly
      ['fpChkId', 'fpChkCarrier', 'fpChkAdopted'].forEach(id => {
        const cb = document.getElementById(id);
        if (cb) cb.checked = false;
      });
      const idIn = document.getElementById('fpIdCheckedInput');
      if (idIn) idIn.value = '';
      const noteIn = document.getElementById('fpNoteInput');
      if (noteIn) noteIn.value = '';
      const errEl = document.getElementById('fpValidationMsg');
      if (errEl) errEl.classList.add('hidden');

      updateFinalPickupSubmitState();
      if (!dlg.open) dlg.showModal();
    }

    function updateFinalPickupSubmitState() {
      const data = currentDrawerAppData;
      const allChecked = ['fpChkId', 'fpChkCarrier', 'fpChkAdopted'].every(id => {
        const cb = document.getElementById(id);
        return cb && cb.checked;
      });
      const canSubmit = Boolean(data && data.isContractSigned && allChecked);
      const btn = document.getElementById('fpSubmitBtn');
      const hint = document.getElementById('fpCheckProgressLabel');
      const doneCount = ['fpChkId', 'fpChkCarrier', 'fpChkAdopted'].filter(id => document.getElementById(id)?.checked).length;
      if (hint) {
        hint.textContent = doneCount + ' of 3 confirmed';
        hint.className = 'text-[10px] font-mono font-bold px-2 py-0.5 rounded ' + (doneCount === 3 ? 'bg-[#E8F5E9] text-[#2E7D32]' : 'bg-[#FFE1DD] text-[#E05A4F]');
      }
      if (btn) {
        btn.disabled = !canSubmit;
        btn.className = canSubmit
          ? 'px-5 py-2.5 rounded-xl bg-[#E05A4F] hover:bg-[#c94940] text-white font-bold text-xs inline-flex items-center justify-center gap-1.5 shadow-md transition-all cursor-pointer'
          : 'px-5 py-2.5 rounded-xl bg-gray-200 text-gray-400 font-bold text-xs inline-flex items-center justify-center gap-1.5 cursor-not-allowed';
      }
    }

    function toggleAllFinalPickupChecks() {
      const allDone = ['fpChkId', 'fpChkCarrier', 'fpChkAdopted'].every(id => document.getElementById(id)?.checked);
      ['fpChkId', 'fpChkCarrier', 'fpChkAdopted'].forEach(id => {
        const cb = document.getElementById(id);
        if (cb) cb.checked = !allDone;
      });
      updateFinalPickupSubmitState();
    }

    function validateFinalPickupSubmit(e) {
      const data = currentDrawerAppData;
      const errEl = document.getElementById('fpValidationMsg');
      const allChecked = ['fpChkId', 'fpChkCarrier', 'fpChkAdopted'].every(id => document.getElementById(id)?.checked);
      if (!data || !data.isContractSigned) {
        e.preventDefault();
        if (errEl) {
          errEl.textContent = 'Cannot finalize yet: the adopter must sign the Adoption Contract first.';
          errEl.classList.remove('hidden');
        }
        return false;
      }
      if (!allChecked) {
        e.preventDefault();
        if (errEl) {
          errEl.textContent = 'Please check all 3 final pickup confirmations before changing status to Adopted.';
          errEl.classList.remove('hidden');
        }
        return false;
      }
      const btn = document.getElementById('fpSubmitBtn');
      if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<span class="material-symbols-outlined text-[16px] animate-spin">progress_activity</span><span>Finalizing Adoption...</span>';
      }
      return true;
    }

    function toggleDrawer(open) {
      const drawer = document.getElementById('handover-drawer');
      const backdrop = document.getElementById('drawer-backdrop');
      if (open) {
        drawer.style.transform = 'translateX(0)';
        backdrop.style.opacity = '1';
        backdrop.style.pointerEvents = 'auto';
      } else {
        drawer.style.transform = 'translateX(100%)';
        backdrop.style.opacity = '0';
        backdrop.style.pointerEvents = 'none';
      }
    }

    function openHandoverForApp(appId) {
      const data = applicationsMap[appId];
      if (!data) return;

      currentDrawerAppData = data;
      currentDrawerPetName = data.petName;
      currentDrawerApplicantName = data.applicantName;
      currentChecklistCount = Number(data.checklistCompletedCount || 0);
      currentFeeProofUrl = data.feeProofUrl || '';

      // Header
      const caseIdEl = document.getElementById('drawer-case-id');
      if (caseIdEl) caseIdEl.textContent = data.refId;
      const shelterTopEl = document.getElementById('drawer-shelter-top');
      if (shelterTopEl) shelterTopEl.textContent = data.shelter + ' Main Facility';

      // Pet Card
      const petImgEl = document.getElementById('drawer-pet-image');
      if (petImgEl) {
        petImgEl.src = data.petPhoto;
        petImgEl.alt = data.petName;
      }
      const titleEl = document.getElementById('drawer-pet-applicant-title');
      if (titleEl) titleEl.textContent = data.petName + "'s Adoption by " + data.applicantName;
      const subtitleEl = document.getElementById('drawer-subtitle');
      if (subtitleEl) subtitleEl.textContent = 'Contract ID ' + data.refId + ' • Pet Catalog ' + data.petId;

      const badgeEl = document.getElementById('drawer-status-badge');
      const badgeTextEl = document.getElementById('drawer-status-badge-text');
      if (badgeEl && badgeTextEl) {
        badgeTextEl.textContent = data.drawerBadge;
        badgeEl.className = 'inline-flex items-center gap-1.5 px-3 py-1 rounded-full ' + data.phaseBadgeBg + ' ' + data.phaseBadgeText + ' font-label-sm text-label-sm font-bold shadow-xs';
      }

      // Summary
      const phoneEl = document.getElementById('drawer-phone');
      if (phoneEl) phoneEl.textContent = data.phone;
      const phoneLink = document.getElementById('drawer-phone-link');
      if (phoneLink) phoneLink.href = 'tel:' + data.phone;
      const smsLink = document.getElementById('drawer-sms-link');
      if (smsLink) smsLink.href = 'sms:' + data.phone;

      const emailEl = document.getElementById('drawer-email');
      if (emailEl) {
        emailEl.textContent = data.email;
        emailEl.title = data.email;
      }
      const emailLink = document.getElementById('drawer-email-link');
      if (emailLink) emailLink.href = 'mailto:' + data.email;

      const locEl = document.getElementById('drawer-location');
      if (locEl) locEl.textContent = data.location;

      const clinicalEl = document.getElementById('drawer-clinical-notes');
      if (clinicalEl) clinicalEl.textContent = data.clinicalNotes;

      // Physical Handover Bundle Checklist
      setBundleItemState('drawer-bundle-vaccine-icon', 'drawer-bundle-vaccine-label', !!data.bundleVaccineDossier, 'Printed Vaccine Dossier');
      setBundleItemState('drawer-bundle-pack-icon', 'drawer-bundle-pack-label', !!data.bundleStarterPack, '30-Day Starter Food Pack');
      setBundleItemState('drawer-bundle-chip-icon', 'drawer-microchip-id', !!data.bundleMicrochip, null);
      const microchipEl = document.getElementById('drawer-microchip-id');
      if (microchipEl) microchipEl.textContent = 'Microchip Tag (' + data.microchip + ')';
      setBundleItemState('drawer-bundle-legal-icon', 'drawer-bundle-legal-label', !!data.bundleLegalCovenant, 'Signed Legal Covenant Copy');

      // Pickup Slot
      const pickupEl = document.getElementById('drawer-pickup-slot');
      if (pickupEl) pickupEl.textContent = data.pickupSlot;
      const shelterBayEl = document.getElementById('drawer-shelter-bay');
      if (shelterBayEl) shelterBayEl.textContent = 'Main Shelter Bay • ' + data.shelter;

      // Pre-flight check states & links
      const checklistCountEl = document.getElementById('drawer-checklist-count');
      if (checklistCountEl) {
        checklistCountEl.textContent = currentChecklistCount + ' of 3 Completed';
        checklistCountEl.className = 'font-label-sm text-label-sm ' + (currentChecklistCount === 3 ? 'text-[#065f46]' : 'text-[#92400e]') + ' font-bold';
      }
      setChecklistItemState('drawer-check-contract-box', 'drawer-check-contract-icon', 'drawer-check-contract-sub', !!data.isContractSigned, data.contractSubtext);
      setChecklistItemState('drawer-check-fee-box', 'drawer-check-fee-icon', 'drawer-fee-text', !!data.isFeeVerified, data.feeSubtext);
      const feeBox = document.getElementById('drawer-check-fee-box');
      const feeIcon = document.getElementById('drawer-check-fee-icon');
      const feeText = document.getElementById('drawer-fee-text');
      const feeCard = document.getElementById('drawer-fee-card');
      const feePill = document.getElementById('drawer-fee-status-pill');
      const feeActions = document.getElementById('drawer-fee-actions-bar');
      const quickApproveForm = document.getElementById('quick-approve-payment-form');
      const quickApproveAppId = document.getElementById('quick-approve-payment-app-id');
      const quickRejectBtn = document.getElementById('quick-reject-payment-btn');
      if (feeBox && feeIcon && feeText) {
        if (data.isFeeVerified) {
          feeBox.className = 'w-6 h-6 rounded bg-[#d1fae5] text-[#065f46] flex items-center justify-center shrink-0';
          feeIcon.textContent = 'check';
          feeText.className = 'font-code-num text-[11px] text-[#065f46] truncate';
        } else if (data.isFeeRejected) {
          feeBox.className = 'w-6 h-6 rounded bg-[#fee2e2] text-[#991b1b] flex items-center justify-center shrink-0';
          feeIcon.textContent = 'error';
          feeText.className = 'font-code-num text-[11px] text-[#991b1b] truncate';
        } else if (data.isFeePendingVerification) {
          feeBox.className = 'w-6 h-6 rounded bg-[#fef3c7] text-[#92400e] flex items-center justify-center shrink-0';
          feeIcon.textContent = 'fact_check';
          feeText.className = 'font-code-num text-[11px] text-[#92400e] truncate';
        }
      }
      if (feeCard) {
        feeCard.className = 'bg-surface-container-lowest p-space-sm rounded-lg flex flex-col gap-2 shadow-xs border ' + (data.isFeePendingVerification ? 'border-amber-300 bg-amber-50/30' : (data.isFeeRejected ? 'border-red-200 bg-red-50/20' : 'border-transparent'));
      }
      if (feePill) {
        feePill.textContent = data.isFeeVerified ? 'Verified' : (data.isFeePendingVerification ? 'Pending Approval' : (data.isFeeRejected ? 'Re-upload Needed' : 'Unpaid'));
        feePill.className = (data.isFeeVerified ? 'bg-[#d1fae5] text-[#065f46]' : (data.isFeePendingVerification ? 'bg-amber-100 text-amber-800 border border-amber-300' : (data.isFeeRejected ? 'bg-[#fee2e2] text-[#991b1b]' : 'bg-slate-100 text-slate-600'))) + ' px-1.5 py-0.5 rounded font-code-num text-[10px] font-bold uppercase';
      }
      if (feeActions) {
        feeActions.classList.toggle('hidden', !data.isFeeSubmitted);
        feeActions.classList.toggle('flex', !!data.isFeeSubmitted);
      }
      if (quickApproveAppId) quickApproveAppId.value = String(data.id || 0);
      if (quickApproveForm) {
        quickApproveForm.classList.toggle('hidden', !!data.isFeeVerified);
        quickApproveForm.classList.toggle('inline-flex', !data.isFeeVerified);
      }
      if (quickRejectBtn) {
        quickRejectBtn.classList.toggle('hidden', !!data.isFeeRejected);
        quickRejectBtn.classList.toggle('inline-flex', !data.isFeeRejected);
      }
      setChecklistItemState('drawer-check-medical-box', 'drawer-check-medical-icon', 'drawer-check-medical-sub', !!data.isMedicalPrepared, data.medicalSubtext);

      const proofBtn = document.getElementById('drawer-fee-proof-btn');
      if (proofBtn) {
        proofBtn.className = (data.isFeeSubmitted ? 'text-primary hover:text-primary-container cursor-pointer' : 'text-slate-400 hover:text-secondary cursor-pointer') + ' transition-colors p-1 shrink-0';
        proofBtn.title = data.isFeeSubmitted ? 'Inspect Receipt & Verify Payment' : 'No receipt uploaded yet';
      }

      const contractLink = document.getElementById('drawer-contract-link');
      if (contractLink) contractLink.href = 'Adoption_Contracts.php?app_id=' + encodeURIComponent(data.id) + '&pet=' + encodeURIComponent(data.petName);
      const medicalLink = document.getElementById('drawer-medical-link');
      if (medicalLink) medicalLink.href = 'INTAKE_AND_HEALTH_MANAGEMENT_V1.php?pet=' + encodeURIComponent(data.petName);

      // Recent Handover Notes & No-Show Flag
      const notesSection = document.getElementById('drawer-notes-section');
      const notesContent = document.getElementById('drawer-notes-content');
      const noShowBadge = document.getElementById('drawer-noshow-badge');
      const hasNotes = Boolean((data.notes || '').trim());
      if (notesSection) {
        notesSection.classList.toggle('hidden', !hasNotes && !data.noShowFlagged);
        notesSection.classList.toggle('flex', hasNotes || !!data.noShowFlagged);
      }
      if (notesContent) {
        notesContent.textContent = data.notes || (data.noShowReason ? ('No-Show Flagged: ' + data.noShowReason) : '');
      }
      if (noShowBadge) {
        noShowBadge.classList.toggle('hidden', !data.noShowFlagged);
        noShowBadge.classList.toggle('inline-flex', !!data.noShowFlagged);
      }

      // Hidden form inputs & footer button visibility
      const handoverAppId = document.getElementById('handover-form-app-id');
      if (handoverAppId) handoverAppId.value = data.id;
      const approveReadyAppId = document.getElementById('approve-ready-form-app-id');
      if (approveReadyAppId) approveReadyAppId.value = data.id;

      const approveReadyForm = document.getElementById('approve-ready-form');
      const completeHandoverForm = document.getElementById('complete-handover-form');
      const doneBadge = document.getElementById('handover-done-badge');
      if (approveReadyForm && completeHandoverForm && doneBadge) {
        approveReadyForm.classList.toggle('hidden', data.isApproved || data.isFinalized);
        approveReadyForm.classList.toggle('flex', !data.isApproved && !data.isFinalized);
        completeHandoverForm.classList.toggle('hidden', !data.isApproved || data.isFinalized);
        completeHandoverForm.classList.toggle('flex', data.isApproved && !data.isFinalized);
        doneBadge.classList.toggle('hidden', !data.isFinalized);
        doneBadge.classList.toggle('flex', !!data.isFinalized);
      }

      // Update row active state in table
      document.querySelectorAll('tr[data-app-id]').forEach(row => {
        if (row.getAttribute('data-app-id') === String(data.id)) {
          row.classList.add('bg-primary-fixed/20');
          row.classList.remove('hover:bg-surface-container');
        } else {
          row.classList.remove('bg-primary-fixed/20');
          row.classList.add('hover:bg-surface-container');
        }
      });

      toggleDrawer(true);
    }

    function toggleReschedule() {
      const panel = document.getElementById('reschedule-panel');
      const label = document.getElementById('reschedule-btn-label');
      if (panel.classList.contains('hidden')) {
        panel.classList.remove('hidden');
        panel.classList.add('flex');
        label.textContent = 'Cancel Reschedule';
      } else {
        panel.classList.add('hidden');
        panel.classList.remove('flex');
        label.textContent = 'Edit Date/Time';
      }
    }

    function confirmReschedule() {
      const dateInput = document.getElementById('reschedule-input-date');
      const slotSelect = document.getElementById('reschedule-input-slot');
      if (!dateInput || !dateInput.value) {
        alert('Please select a valid handover calendar date.');
        return;
      }
      const form = document.createElement('form');
      form.method = 'POST';
      form.action = 'READY_FOR_ADOPTION_V1.php';
      form.innerHTML = '<input type="hidden" name="action" value="reschedule_handover">' +
                       '<input type="hidden" name="app_id" value="' + (document.getElementById('handover-form-app-id')?.value || '') + '">' +
                       '<input type="hidden" name="reschedule_date" value="' + dateInput.value + '">' +
                       '<input type="hidden" name="reschedule_slot" value="' + (slotSelect ? slotSelect.value : '') + '">';
      document.body.appendChild(form);
      form.submit();
    }

    function printHandoverDocs() {
      window.print();
    }

    function reportNoShow() {
      const reason = prompt('Enter reason for pickup cancellation or no-show follow-up ticket:');
      if (reason && reason.trim()) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = 'READY_FOR_ADOPTION_V1.php';
        form.innerHTML = '<input type="hidden" name="action" value="report_no_show">' +
                         '<input type="hidden" name="app_id" value="' + (document.getElementById('handover-form-app-id')?.value || '') + '">' +
                         '<input type="hidden" name="reason" value="' + encodeURIComponent(reason.trim()) + '">';
        document.body.appendChild(form);
        form.submit();
      }
    }

    // Auto-open drawer if requested in query parameters
    document.addEventListener('DOMContentLoaded', () => {
      const pvDlg = document.getElementById('paymentVerifyDialog');
      if (pvDlg) {
        pvDlg.addEventListener('close', () => { pvDlg.returnValue = ''; });
      }
      const fpDlg = document.getElementById('finalPickupDialog');
      if (fpDlg) {
        fpDlg.addEventListener('close', () => { fpDlg.returnValue = ''; });
      }
      <?php if ($selectedPayload && (isset($_GET['pet']) || isset($_GET['app_id']) || isset($_GET['open_drawer']))): ?>
        openHandoverForApp(<?= (int)$selectedPayload['id'] ?>);
      <?php endif; ?>
    });
</script>

<!-- Native Payment Receipt Inspection & Verification Modal -->
<style>
  #paymentVerifyDialog:modal,
  #finalPickupDialog:modal { overscroll-behavior: contain; }
  #paymentVerifyDialog::backdrop,
  #finalPickupDialog::backdrop { background: rgba(15, 23, 42, 0.58); backdrop-filter: blur(2.5px); overflow: hidden; overscroll-behavior: contain; }
</style>
<dialog id="paymentVerifyDialog" closedby="any" aria-labelledby="pvDialogTitle" class="p-0 rounded-2xl border border-gray-200 shadow-2xl w-[94vw] max-w-xl bg-white text-on-surface m-auto overflow-hidden">
  <div class="bg-[#1F1F1F] text-white px-6 py-4 flex items-center justify-between gap-4">
    <div>
      <span class="text-[10px] font-bold uppercase tracking-wider text-emerald-300 block">SHELTER FINANCE VERIFICATION</span>
      <h1 id="pvDialogTitle" class="text-base font-bold leading-snug mt-0.5 m-0" style="color: #ffffff !important;">Verify Adoption Fee Payment Proof</h1>
      <p id="pvSubtitle" class="text-[11px] text-gray-300 mt-0.5 m-0"></p>
    </div>
    <form method="dialog" class="m-0 shrink-0">
      <button type="submit" aria-label="Close payment verification dialog" class="w-8 h-8 rounded-lg bg-white/10 hover:bg-white/20 text-white flex items-center justify-center text-sm font-bold cursor-pointer">✕</button>
    </form>
  </div>

  <form id="paymentVerifyForm" method="POST" action="READY_FOR_ADOPTION_V1.php" class="p-5 space-y-4 text-xs max-h-[82vh] overflow-y-auto">
    <input type="hidden" name="action" value="verify_payment">
    <input type="hidden" name="app_id" id="pvAppIdInput" value="0">
    <input type="hidden" name="payment_decision" id="pvDecisionInput" value="verify">

    <div id="pvStatusBanner" class="rounded-lg px-3 py-2 text-xs font-semibold bg-amber-50 border border-amber-200 text-amber-800"></div>

    <div class="grid grid-cols-3 gap-2.5">
      <div class="p-2.5 rounded-lg bg-[#FAF8F7] border border-gray-200">
        <span class="text-[10px] font-bold uppercase text-secondary block">Channel</span>
        <span id="pvChannel" class="font-bold text-on-surface block mt-0.5 truncate">—</span>
      </div>
      <div class="p-2.5 rounded-lg bg-[#FAF8F7] border border-gray-200">
        <span class="text-[10px] font-bold uppercase text-secondary block">Reference No.</span>
        <span id="pvRef" class="font-mono font-bold text-primary block mt-0.5 truncate">—</span>
      </div>
      <div class="p-2.5 rounded-lg bg-[#FAF8F7] border border-gray-200">
        <span class="text-[10px] font-bold uppercase text-secondary block">Amount Due</span>
        <span id="pvAmount" class="font-bold text-on-surface block mt-0.5">—</span>
      </div>
    </div>

    <div class="space-y-1.5">
      <div class="flex items-center justify-between text-[11px]">
        <span class="font-bold uppercase tracking-wider text-secondary">Uploaded Receipt: <span id="pvFileName" class="font-mono text-on-surface normal-case"></span></span>
        <a id="pvOpenFullLink" href="#" target="_blank" rel="noopener noreferrer" class="font-bold text-primary hover:underline">Open Full File ↗</a>
      </div>
      <div id="pvReceiptPreviewWrap" class="rounded-xl border border-gray-200 bg-[#F4F5F7] p-2"></div>
    </div>

    <div>
      <label for="pvAdminNote" class="block text-[11px] font-bold uppercase tracking-wider text-secondary mb-1">Admin Verification / Feedback Note (Optional)</label>
      <textarea id="pvAdminNote" name="payment_note" rows="2" placeholder="e.g. Verified GCash transfer ref #234567978654 — cleared for handover..." class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs focus:outline-none focus:border-primary"></textarea>
    </div>

    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pt-3 border-t border-gray-100">
      <button type="button" onclick="submitPaymentVerification('reject')" class="px-3.5 py-2 rounded-lg bg-[#FFEBEE] hover:bg-[#FFCDD2] text-[#B71C1C] font-bold text-xs inline-flex items-center justify-center gap-1.5 cursor-pointer">
        <span class="material-symbols-outlined text-[16px]">close</span>
        <span>Reject &amp; Request Re-upload</span>
      </button>
      <div class="flex items-center justify-end gap-2">
        <button type="button" onclick="document.getElementById('paymentVerifyDialog').close('cancel')" class="px-3.5 py-2 rounded-lg border border-gray-200 bg-white hover:bg-gray-50 text-gray-700 font-semibold text-xs cursor-pointer">Cancel</button>
        <button type="button" autofocus onclick="submitPaymentVerification('verify')" class="px-4 py-2 rounded-lg bg-[#059669] hover:bg-[#047857] text-white font-bold text-xs inline-flex items-center gap-1.5 shadow-sm cursor-pointer">
          <span class="material-symbols-outlined text-[16px]">verified</span>
          <span>Verify &amp; Approve Payment</span>
        </button>
      </div>
    </div>
  </form>
</dialog>

<!-- Native Adoptly-Themed Final Pet Pickup & Adoption Finalization Modal -->
<dialog id="finalPickupDialog" closedby="closerequest" aria-labelledby="fpDialogTitle" class="p-0 rounded-2xl border border-[#FFE1DD] shadow-2xl w-[95vw] max-w-xl bg-white text-on-surface m-auto overflow-hidden">
  <!-- Coral-Accented Dark Header -->
  <div class="bg-[#1F1F1F] text-white px-6 py-4 flex items-start justify-between gap-4 border-b-4 border-[#E05A4F]">
    <div>
      <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-[#E05A4F] text-white text-[10px] font-bold uppercase tracking-wider mb-1.5">
        <span class="material-symbols-outlined text-[13px]">pets</span>
        Final Pickup &amp; Custody Release
      </span>
      <h1 id="fpDialogTitle" class="text-base sm:text-lg font-bold leading-snug m-0" style="color: #ffffff !important;">Finalize Adoption &amp; Mark as Adopted</h1>
      <p class="text-[11px] text-gray-300 mt-0.5 m-0">Confirm physical handover at the shelter before permanently transitioning the pet's status.</p>
    </div>
    <form method="dialog" class="m-0 shrink-0">
      <button type="submit" aria-label="Close final pickup dialog" class="w-8 h-8 rounded-lg bg-white/10 hover:bg-white/20 text-white flex items-center justify-center text-sm font-bold cursor-pointer">✕</button>
    </form>
  </div>

  <form id="finalPickupForm" method="POST" action="READY_FOR_ADOPTION_V1.php" onsubmit="return validateFinalPickupSubmit(event)" class="p-5 sm:p-6 space-y-4 text-xs max-h-[82vh] overflow-y-auto">
    <input type="hidden" name="action" value="complete_handover">
    <input type="hidden" name="app_id" id="fpAppIdInput" value="0">

    <!-- Warm Coral Companion -> Adopter Summary Card -->
    <div class="rounded-xl border border-[#FFE1DD] bg-[#FFF5F4] p-3.5 space-y-3">
      <div class="flex items-center gap-3">
        <div class="relative shrink-0">
          <img id="fpPetPhoto" src="" alt="Pet" class="w-14 h-14 rounded-xl object-cover border-2 border-white shadow-sm bg-white" onerror="this.src='../photos/images/Cats/Puspin/Bella/091ec49b-fc17-4f62-895e-5259b873fce0.jpg'">
          <span class="absolute -bottom-1 -right-1 w-5 h-5 rounded-full bg-[#E05A4F] text-white flex items-center justify-center shadow-xs">
            <span class="material-symbols-outlined text-[12px]">favorite</span>
          </span>
        </div>
        <div class="min-w-0 flex-1">
          <div class="flex items-center justify-between gap-2 flex-wrap">
            <span id="fpPetName" class="text-sm font-bold text-[#1F1F1F]">Pet</span>
            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-white border border-[#FFE1DD] text-[10px] font-mono font-bold">
              <span class="text-amber-700">Ready</span>
              <span class="text-gray-400">→</span>
              <span class="text-[#2E7D32]">✓ ADOPTED</span>
            </span>
          </div>
          <div id="fpPetMeta" class="text-[11px] text-secondary truncate mt-0.5"></div>
          <div class="mt-1.5 pt-1.5 border-t border-[#FFE1DD] flex items-center justify-between gap-2 flex-wrap text-[11px]">
            <span class="text-secondary">Releasing to: <strong id="fpAdopterName" class="text-[#1F1F1F]">Adopter</strong></span>
            <span id="fpAdopterMeta" class="font-mono text-[10px] text-secondary"></span>
          </div>
        </div>
      </div>
    </div>

    <!-- Live 3-Item Pre-Flight Verification Strip -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
      <div id="fpPillContract"></div>
      <div id="fpPillFee"></div>
      <div id="fpPillMedical"></div>
    </div>

    <!-- Hard Blocker if Contract Not Yet Signed -->
    <div id="fpUnsignedBlocker" class="hidden rounded-xl border border-red-200 bg-[#FFEBEE] p-3.5 text-[#B71C1C] space-y-2">
      <div class="font-bold flex items-center gap-1.5">
        <span class="material-symbols-outlined text-[17px]">gpp_bad</span>
        <span>Cannot Finalize — Adoption Contract Not Signed</span>
      </div>
      <p class="text-[11px] m-0 leading-relaxed">The adopter must complete their legal signature before custody can be transferred and the pet marked Adopted.</p>
      <a id="fpUnsignedContractLink" href="Adoption_Contracts.php" class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-[#E05A4F] hover:bg-[#c94940] text-white font-bold text-[11px]">
        <span>Open Adoption Contracts</span>
        <span class="material-symbols-outlined text-[14px]">arrow_forward</span>
      </a>
    </div>

    <!-- Advisory Banner if Fee/Medical Pending -->
    <div id="fpAdvisoryBanner" class="hidden rounded-xl border border-amber-200 bg-amber-50 p-3 text-amber-900 flex items-start gap-2 text-[11px]">
      <span class="material-symbols-outlined text-[17px] text-amber-600 shrink-0 mt-0.5">info</span>
      <span id="fpAdvisoryText"></span>
    </div>

    <!-- Physical Pickup Finalization Checklist -->
    <div id="fpPickupChecklistWrap" class="rounded-xl border border-gray-200 bg-[#FAF8F7] p-4 space-y-2.5">
      <div class="flex items-center justify-between gap-2 pb-1 border-b border-gray-200/80">
        <span class="text-[11px] font-bold uppercase tracking-wider text-[#1F1F1F]">Final Pickup Verification</span>
        <div class="flex items-center gap-2">
          <span id="fpCheckProgressLabel" class="text-[10px] font-mono font-bold px-2 py-0.5 rounded bg-[#FFE1DD] text-[#E05A4F]">0 of 3 confirmed</span>
          <button type="button" onclick="toggleAllFinalPickupChecks()" class="text-[11px] font-bold text-[#E05A4F] hover:underline cursor-pointer">Confirm All</button>
        </div>
      </div>

      <label class="flex items-start gap-2.5 p-2 rounded-lg bg-white border border-gray-200/80 hover:border-[#E05A4F]/50 cursor-pointer transition-colors">
        <input type="checkbox" id="fpChkId" name="check_pickup_id" value="1" onchange="updateFinalPickupSubmitState()" class="mt-0.5 h-4 w-4 rounded accent-[#E05A4F] cursor-pointer">
        <span class="text-xs text-[#1F1F1F] leading-snug"><strong>Government Photo ID Verified:</strong> Adopter presented valid photo ID matching the signed contract signatory on-site.</span>
      </label>

      <label class="flex items-start gap-2.5 p-2 rounded-lg bg-white border border-gray-200/80 hover:border-[#E05A4F]/50 cursor-pointer transition-colors">
        <input type="checkbox" id="fpChkCarrier" name="check_pickup_carrier" value="1" onchange="updateFinalPickupSubmitState()" class="mt-0.5 h-4 w-4 rounded accent-[#E05A4F] cursor-pointer">
        <span class="text-xs text-[#1F1F1F] leading-snug"><strong>Safe Transport &amp; Handover Kit Released:</strong> Pet is secured in carrier/leash and vaccine dossier + starter pack were handed over.</span>
      </label>

      <label class="flex items-start gap-2.5 p-2 rounded-lg bg-white border border-gray-200/80 hover:border-[#E05A4F]/50 cursor-pointer transition-colors">
        <input type="checkbox" id="fpChkAdopted" name="check_pickup_adopted" value="1" onchange="updateFinalPickupSubmitState()" class="mt-0.5 h-4 w-4 rounded accent-[#E05A4F] cursor-pointer">
        <span class="text-xs text-[#1F1F1F] leading-snug"><strong>Permanent Status Change:</strong> Release shelter physical custody and mark <strong id="fpConfirmPetName" class="text-[#E05A4F]">this pet</strong> as <strong>Adopted</strong> across the catalog and adopter dashboard.</span>
      </label>
    </div>

    <!-- Optional Releasing Officer Metadata -->
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
      <div>
        <label class="block text-[10px] font-bold uppercase tracking-wider text-secondary mb-1">Releasing Shelter Officer</label>
        <input type="text" readonly value="<?= htmlspecialchars(get_current_admin_name()) ?>" class="w-full px-3 py-2 rounded-lg bg-[#FAF8F7] border border-gray-200 text-xs font-semibold text-[#1F1F1F] cursor-not-allowed">
      </div>
      <div>
        <label for="fpIdCheckedInput" class="block text-[10px] font-bold uppercase tracking-wider text-secondary mb-1">ID Presented On-Site (Optional)</label>
        <input id="fpIdCheckedInput" name="pickup_id_checked" type="text" placeholder="e.g. PH Passport / Driver's License" class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs focus:outline-none focus:border-[#E05A4F]">
      </div>
    </div>

    <div>
      <label for="fpNoteInput" class="block text-[10px] font-bold uppercase tracking-wider text-secondary mb-1">Final Handover Note (Optional)</label>
      <textarea id="fpNoteInput" name="pickup_handover_note" rows="2" placeholder="e.g. Picked up smoothly in travel crate; adopter briefed on 3-3-3 transition guide..." class="w-full px-3 py-2 rounded-lg border border-gray-300 text-xs focus:outline-none focus:border-[#E05A4F] resize-none"></textarea>
    </div>

    <div id="fpValidationMsg" class="hidden rounded-lg bg-[#FFEBEE] border border-red-200 px-3 py-2 text-[#B71C1C] font-semibold text-xs"></div>

    <!-- Action Footer (Safe Cancel focused first for irreversible custody finalization) -->
    <div class="flex flex-col-reverse sm:flex-row sm:items-center justify-between gap-2.5 pt-3 border-t border-gray-100">
      <span class="text-[10px] font-mono text-secondary">Updates Pet Listing → Adopted &bull; Logs Audit Trail</span>
      <div class="flex items-center justify-end gap-2">
        <button type="button" autofocus onclick="document.getElementById('finalPickupDialog').close('cancel')" class="px-4 py-2.5 rounded-xl border border-gray-200 bg-white hover:bg-gray-50 text-gray-700 font-semibold text-xs cursor-pointer">
          Cancel
        </button>
        <button type="submit" id="fpSubmitBtn" disabled class="px-5 py-2.5 rounded-xl bg-gray-200 text-gray-400 font-bold text-xs inline-flex items-center justify-center gap-1.5 cursor-not-allowed">
          <span class="material-symbols-outlined text-[16px]">verified</span>
          <span>Finalize Pickup &amp; Mark <span id="fpSubmitPetName">Pet</span> Adopted</span>
        </button>
      </div>
    </div>
  </form>
</dialog>
</div></main></div>
</body></html>
