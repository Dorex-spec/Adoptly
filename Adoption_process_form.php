<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/database/db.php';
if (empty($_SESSION['loggedInUser']) && function_exists('db_try_auto_login_remembered_user')) {
    db_try_auto_login_remembered_user();
}

// -------------------------------------------------------------
// STRICT ADOPTION AUTHENTICATION GUARD
// Users cannot adopt unless they are logged in or signed in first.
// -------------------------------------------------------------
$loggedInUser = trim((string)($_SESSION['loggedInUser'] ?? ''));
if ($loggedInUser === '') {
    $reqPet = trim((string)($_GET['pet'] ?? ''));
    if ($reqPet !== '') {
        $_SESSION['target_pet'] = $reqPet;
    } else {
        unset($_SESSION['target_pet']);
    }
    $redirectTarget = 'Adoption_process_form.php' . ($reqPet !== '' ? '?pet=' . rawurlencode($reqPet) : '?new=1');
    $_SESSION['after_login_redirect'] = $redirectTarget;
    $_SESSION['login_required_notice'] = 'Please log in or sign in to your Adoptly account first before starting the adoption process.';
    header('Location: php/log_in.php?msg=login_required' . ($reqPet !== '' ? '&pet=' . rawurlencode($reqPet) : ''));
    exit;
}

if (!defined('ADOPTLY_PET_DATA_ONLY')) {
    define('ADOPTLY_PET_DATA_ONLY', true);
}
require_once __DIR__ . '/php/Browse_page.php';
require_once __DIR__ . '/adoption_flow.php';
require_once __DIR__ . '/database/db.php';
db_enforce_active_user_session('php/log_in.php');

$petIntentForType = static function (?string $type): string {
    $t = strtolower(trim((string)$type));
    if (in_array($t, ['dog', 'dogs', 'puppy', 'puppies', 'canine'], true)) return 'dog';
    if (in_array($t, ['cat', 'cats', 'kitten', 'kittens', 'feline'], true)) return 'cat';
    return 'other';
};

$resolvePetImgForForm = static function (string $name, ?string $rawImg = null, ?string $breed = null, ?string $type = null): string {
    if (function_exists('browse_normalize_asset_path')) {
        return browse_normalize_asset_path($rawImg, $name, $breed, $type, '');
    }
    $clean = preg_replace('/^(?:\.\.\/)+/', '', str_replace('\\', '/', ltrim((string)$rawImg, '/')));
    if ($clean !== '') {
        if (str_starts_with($clean, 'uploads/')) {
            $uParts = array_values(array_filter(explode('/', $clean), static fn($p) => $p !== '' && $p !== '..'));
            if (!empty($uParts) && is_file(__DIR__ . DIRECTORY_SEPARATOR . implode(DIRECTORY_SEPARATOR, $uParts))) {
                return implode('/', array_map('rawurlencode', $uParts));
            }
        }
        $cleanPhoto = preg_replace('/^photos\//', '', $clean);
        $parts = array_values(array_filter(explode('/', $cleanPhoto), static fn($p) => $p !== '' && $p !== '..'));
        if (!empty($parts)) {
            $fs = __DIR__ . DIRECTORY_SEPARATOR . 'photos' . DIRECTORY_SEPARATOR . implode(DIRECTORY_SEPARATOR, $parts);
            if (is_file($fs)) {
                return 'photos/' . implode('/', array_map('rawurlencode', $parts));
            }
        }
    }
    $resolved = function_exists('db_resolve_pet_photo') ? db_resolve_pet_photo($name, false, $breed, $type) : '';
    $rParts = array_values(array_filter(explode('/', ltrim($resolved, '/')), static fn($p) => $p !== '' && $p !== '..'));
    return !empty($rParts)
        ? implode('/', array_map('rawurlencode', $rParts))
        : 'photos/images/Cats/Puspin/Bella/091ec49b-fc17-4f62-895e-5259b873fce0.jpg';
};

// Build full pet lookup + adoptable pet catalog from the unified Browse/DB source of truth
$allPetsRaw = function_exists('browse_get_merged_pets_catalog')
    ? browse_get_merged_pets_catalog([
        'include_drafts' => true,
        'resolve_paths' => false,
    ])
    : ($morePets ?? []);

$allPetsByName = [];
$adoptableCatalog = [];
foreach ($allPetsRaw as $item) {
    $pName = trim((string)($item['name'] ?? ''));
    if ($pName === '') continue;
    $pKey = strtolower($pName);
    if (isset($allPetsByName[$pKey])) continue;

    $pType = trim((string)($item['type'] ?? 'Dog'));
    $pBreed = trim((string)($item['breed'] ?? 'Mixed Breed'));
    $pStatus = strtolower(trim((string)($item['status'] ?? 'available'))) ?: 'available';
    $isAdopted = ($pStatus === 'adopted');
    $isDraft = ($pStatus === 'draft');

    $normalized = [
        'name' => $pName,
        'type' => $pType,
        'intent' => $petIntentForType($pType),
        'breed' => $pBreed,
        'location' => trim((string)($item['location'] ?? 'Quezon City, Metro Manila')),
        'img' => $resolvePetImgForForm($pName, (string)($item['img'] ?? ''), $pBreed, $pType),
        'status' => $pStatus,
        'adopted' => $isAdopted,
        'draft' => $isDraft,
    ];
    $allPetsByName[$pKey] = $normalized;
    if (!$isAdopted && !$isDraft) {
        $adoptableCatalog[] = $normalized;
    }
}

$blockingActiveApp = adoption_get_blocking_active_application($loggedInUser);
$isPrgRedirect = !empty($_SESSION['adoptly_prg_redirect']);
unset($_SESSION['adoptly_prg_redirect']);

$isJustSubmittedReceipt = (
    $_SERVER['REQUEST_METHOD'] === 'GET'
    && !empty($_SESSION['adoptly_just_submitted'])
    && empty($_GET['pet'])
    && !isset($_GET['new'])
);

$activeAdoptionBlock = null;
if ($isJustSubmittedReceipt) {
    unset($_SESSION['adoptly_just_submitted']);
} elseif ($blockingActiveApp !== null) {
    $activeAdoptionBlock = $blockingActiveApp;
}

// 1. Hydrate adopter profile for phone/address pre-fill and generate collision-free reference IDs
$adopterProfile = is_array($_SESSION['adopter_profile'] ?? null) ? $_SESSION['adopter_profile'] : [];
if ($adopterProfile === [] && $loggedInUser !== '' && function_exists('db_get_user_profile_data')) {
    $dbProfData = db_get_user_profile_data($loggedInUser);
    if (is_array($dbProfData) && $dbProfData !== []) {
        $adopterProfile = $dbProfData;
        $_SESSION['adopter_profile'] = $adopterProfile;
    }
}
$profilePhone = trim((string)($adopterProfile['phone'] ?? ''));
$profileAddress = implode(', ', array_values(array_filter([
    trim((string)($adopterProfile['address'] ?? '')),
    trim((string)($adopterProfile['city'] ?? '')),
    trim((string)($adopterProfile['state'] ?? '')),
    trim((string)($adopterProfile['zip'] ?? '')),
], static fn(string $part): bool => $part !== '')));

$generateAppRef = static function (): string {
    try {
        return '#APP-' . strtoupper(bin2hex(random_bytes(4)));
    } catch (Throwable $_) {
        return '#APP-' . strtoupper(substr(md5(uniqid('', true) . microtime(true)), 0, 8));
    }
};

$petUnavailableNotice = '';
$existingDraft = is_array($_SESSION['adoptly'] ?? null) ? $_SESSION['adoptly'] : null;
$existingAnswers = is_array($existingDraft['answers'] ?? null) ? $existingDraft['answers'] : [];
$existingTargetPet = trim((string)($existingAnswers['target_pet'] ?? ''));
$nonEmptyAnswerCount = 0;
foreach ($existingAnswers as $ek => $ev) {
    if (in_array($ek, ['full_name', 'email', 'phone', 'address'], true)) {
        continue;
    }
    if (is_array($ev) ? $ev !== [] : trim((string)$ev) !== '') {
        $nonEmptyAnswerCount++;
    }
}
$hasInProgressDraft = (
    $existingDraft !== null
    && empty($existingDraft['submitted'])
    && (
        (int)($existingDraft['page'] ?? 0) > 0
        || $nonEmptyAnswerCount > 0
        || !empty($existingDraft['files'])
    )
);

$refererUrl = (string)($_SERVER['HTTP_REFERER'] ?? '');
$refererPath = $refererUrl !== '' ? (string)(parse_url($refererUrl, PHP_URL_PATH) ?? $refererUrl) : '';
$cameFromExternalPage = (
    $refererPath !== ''
    && stripos($refererPath, 'Adoption_process_form.php') === false
    && stripos($refererPath, 'Adoption_application_form.php') === false
    && stripos($refererPath, 'log_in.php') === false
    && stripos($refererPath, 'sign_in.php') === false
);

$petParam = trim((string)($_GET['pet'] ?? ''));
$matchedPetObj = ($petParam !== '') ? ($allPetsByName[strtolower($petParam)] ?? null) : null;
$isAdoptableMatch = ($matchedPetObj !== null && empty($matchedPetObj['adopted']) && empty($matchedPetObj['draft']));
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $petParam !== '' && !$isAdoptableMatch && $activeAdoptionBlock === null) {
    $petUnavailableNotice = 'Sorry, "' . $petParam . '" is currently unavailable for adoption. Please select another available companion below.';
}

$petExplicitlyChanged = (
    $petParam !== ''
    && $isAdoptableMatch
    && ($existingTargetPet === '' || strcasecmp($existingTargetPet, (string)$matchedPetObj['name']) !== 0)
);

$shouldResetDraft = (
    $activeAdoptionBlock === null
    && $_SERVER['REQUEST_METHOD'] === 'GET'
    && !$isJustSubmittedReceipt
    && !$isPrgRedirect
    && (
        isset($_GET['new'])
        || $petExplicitlyChanged
        || !empty($existingDraft['submitted'])
        || ($petParam !== '' && !$hasInProgressDraft)
        || (!$hasInProgressDraft && ($cameFromExternalPage || ((int)($existingDraft['page'] ?? 0) === 0 && !empty($existingDraft['picked_via_adopt_me']))))
    )
);

if ($shouldResetDraft) {
    $resolvedPetName = $isAdoptableMatch ? (string)$matchedPetObj['name'] : '';
    $resolvedIntent = $isAdoptableMatch ? (string)$matchedPetObj['intent'] : '';

    if ($resolvedPetName !== '') {
        $_SESSION['target_pet'] = $resolvedPetName;
    } else {
        unset($_SESSION['target_pet']);
    }

    // Preserve account personal details while resetting form to Page 0
    $fullName = trim((string)($_SESSION['full_name'] ?? ($existingAnswers['full_name'] ?? '')));
    $email = trim((string)($_SESSION['loggedInUser'] ?? ($existingAnswers['email'] ?? '')));
    $phone = trim((string)($existingAnswers['phone'] ?? '')) ?: $profilePhone;
    $address = trim((string)($existingAnswers['address'] ?? '')) ?: $profileAddress;

    $_SESSION['adoptly'] = [
        'page' => 0,
        'submitted' => false,
        'picked_via_adopt_me' => ($resolvedPetName !== ''),
        'answers' => [
            'intent' => $resolvedIntent,
            'target_pet' => $resolvedPetName,
            'full_name' => $fullName,
            'email' => $email,
            'phone' => $phone,
            'address' => $address,
        ],
        'files' => [],
        'uploaded_files' => [],
    ];
    $_SESSION['adoption_submitted'] = false;
    $_SESSION['current_app_ref'] = $generateAppRef();
} elseif (!isset($_SESSION['adoptly']) || !is_array($_SESSION['adoptly'])) {
    $_SESSION['adoptly'] = [
        'page' => 0,
        'submitted' => false,
        'picked_via_adopt_me' => false,
        'answers' => [
            'intent' => '',
            'target_pet' => '',
            'full_name' => trim((string)($_SESSION['full_name'] ?? '')),
            'email' => trim((string)($_SESSION['loggedInUser'] ?? '')),
            'phone' => $profilePhone,
            'address' => $profileAddress,
        ],
        'files' => [],
        'uploaded_files' => [],
    ];
    if (empty($_SESSION['current_app_ref'])) {
        $_SESSION['current_app_ref'] = $generateAppRef();
    }
} else {
    // Ensure existing draft pre-fills empty phone & address from adopter profile
    if (empty($_SESSION['adoptly']['answers']['phone']) && $profilePhone !== '') {
        $_SESSION['adoptly']['answers']['phone'] = $profilePhone;
    }
    if (empty($_SESSION['adoptly']['answers']['address']) && $profileAddress !== '') {
        $_SESSION['adoptly']['answers']['address'] = $profileAddress;
    }
}

$sections = [
  [
    'title' => 'Adoption Information',
    'code' => '#ADP-SPEC',
    'description' => 'Tell us which type of companion you’re hoping to welcome home.',
    'fields' => [
      [
        'intent',
        'Which of the following best describes why you’re filling out the form?',
        'cards',
        [
          ['dog', 'I’m applying to adopt a dog from the shelter', 'Companion dogs, puppies, and senior canines'],
          ['cat', 'I’m applying to adopt a cat from the shelter', 'Indoor companions, kittens, and bonded pairs'],
          ['other', 'I’m applying for another pet', 'Rabbits, birds, small animals, or foster consultations'],
        ]
      ],
    ],
  ],
  [
    'title' => 'Applicant’s Personal Information',
    'code' => '#APP-PERS',
    'description' => 'Please provide your current contact details and identification information.',
    'fields' => [
      ['full_name', 'Full Name', 'text', null, 'Enter your full legal name'],
      ['email', 'Email', 'email', null, 'you@example.com'],
      ['address', 'Home Address', 'textarea', null, 'House/unit, street, barangay, city'],
      ['phone', 'Contact Number', 'tel', null, '+63 900 000 0000'],
      ['dob', 'Date of Birth (Must be 18+)', 'date'],
      [
        'income_source',
        'Source of Income',
        'checks',
        [
          ['employed', 'Employed (Full-time)'],
          ['freelance', 'Freelance / Remote Contractor'],
          ['allowance', 'Allowance / Student Support'],
          ['retired', 'Retired / Pensioner'],
          ['other', 'Other Income Source'],
        ]
      ],
      ['income_source_other', 'Specify Source of Income / Job', 'text', null, 'Type the Source of income here...', true],
      [
        'income',
        'Monthly Income / Allowance Range',
        'select',
        [
          ['below20k', 'Below ₱20k'],
          ['20k-50k', '₱20k – ₱50k'],
          ['50k-100k', '₱50k – ₱100k'],
          ['above100k', '₱100k+'],
        ]
      ],
      ['facebook', 'Facebook Link (or preferred social profile)', 'text', null, 'https://facebook.com/your-profile', true],
      [
        'contact_preference',
        'How do you prefer to be contacted?',
        'cards',
        [
          ['call', 'Phone Call'],
          ['email', 'Email'],
          ['sms', 'SMS / Viber'],
        ]
      ],
      ['valid_id', 'Upload Valid ID', 'file'],
    ],
  ],
  [
    'title' => 'Adoption Information',
    'code' => '#ADP-INF',
    'description' => 'Share your preferred rescue, household composition, and motivation for adopting.',
    'fields' => [
      [
        'shelter',
        'Shelter Location',
        'select',
        [
          ['quezon_city', 'Quezon City Shelter Hub (Metro Manila)'],
          ['makati', 'Makati Care Hub (Metro Manila)'],
          ['manila', 'Manila Animal Sanctuary (Metro Manila)'],
          ['bgc', 'BGC Intake Center (Taguig, Metro Manila)'],
          ['bulacan', 'Bulacan Rescue Haven'],
          ['bacolod', 'Bacolod Sanctuary'],
        ]
      ],
      ['target_pet', 'Pet you want to adopt', 'pet_picker', null, 'Choose a pet to adopt'],
      [
        'alternative',
        'If the animal is already adopted, are you willing to adopt another pet?',
        'cards',
        [
          ['open', 'Yes, open to other compatible rescues'],
          ['specific', 'No, specifically interested in this pet'],
          ['recommendation', 'I need a recommendation from an adoption counselor'],
        ]
      ],
      [
        'household_count',
        'How many are you in the house?',
        'cards',
        [
          ['1', '1 person (solo)'],
          ['2-3', '2–3 people'],
          ['4-5', '4–5 people'],
          ['6+', '6+ people'],
        ]
      ],
      ['household_people', 'How old are they and who do they live with?', 'textarea', null, 'List household members, ages, and relationships'],
      [
        'prior_experience',
        'Does the applicant have prior experience with animal guardianship?',
        'cards',
        [
          ['experienced', 'Experienced guardian', 'Currently has pets or previously owned cats or dogs independently'],
          ['first', 'First-time pet parent', 'Eager to learn and follow shelter guidance'],
          ['family', 'Occasional pet sitter / family pet experience'],
        ]
      ],
      [
        'financial_payer',
        'Who will be financially responsible for the rescue’s needs?',
        'cards',
        [
          ['primary', 'Primary Applicant'],
          ['shared', 'Shared Household'],
          ['sponsor', 'Co-sign / Sponsor'],
        ]
      ],
      ['reason', 'Reason for Adopting', 'textarea', null, 'Tell us why you want to adopt'],
    ],
  ],
  [
    'title' => 'Household Information',
    'code' => '#APP-HOUSE',
    'description' => 'Help us understand your residence and ensure everyone at home is ready.',
    'fields' => [
      [
        'residence_type',
        'Type of Residence',
        'cards',
        [
          ['house', 'Single Family House (with yard)'],
          ['townhouse', 'Townhouse / Duplex'],
          ['condo', 'Apartment / Condominium'],
          ['gated', 'Gated Community Compound'],
          ['rural', 'Rural / Farm property'],
          ['other', 'Other residence type'],
        ]
      ],
      [
        'residence',
        'Residence Ownership',
        'select',
        [
          ['owned', 'Owned (Sole Owner / Family)'],
          ['rented', 'Rented (Pet-friendly approved)'],
          ['family', 'Living with Parents / Relatives'],
          ['employer', 'Employer-Provided Housing'],
        ]
      ],
      [
        'household_members',
        'Number of household members (including yourself)',
        'cards',
        [
          ['1', '1 person'],
          ['2-3', '2–3 people'],
          ['4-5', '4–5 people'],
          ['6+', '6+ people'],
        ]
      ],
      [
        'agreement',
        'Are all members of your household on board with the adoption?',
        'cards',
        [
          ['yes', 'Yes, everyone is enthusiastic and fully supportive'],
          ['mostly', 'Mostly on board — some members have questions'],
          ['surprise', 'Surprise gift / not everyone is aware yet'],
        ]
      ],
      ['household_notes', 'Notes on household agreement or allergy considerations', 'textarea', null, 'Children, allergies, other pets, or anything we should know', true],
    ],
  ],
  [
    'title' => 'Animal Care / Experience',
    'code' => '#APP-CARE',
    'description' => 'Tell us about your history with companion animals and veterinary care readiness.',
    'fields' => [
      [
        'care_experience',
        'Which best describes your experience as an animal guardian?',
        'cards',
        [
          ['current', 'Currently have companion pets'],
          ['lifelong', 'Lifelong pet owner'],
          ['rescue', 'Previous rescue pet guardian'],
          ['special', 'Experienced with senior or special-needs pets'],
          ['first', 'First-time primary caregiver'],
        ]
      ],
      [
        'current_animals',
        'Are there companion animals currently living in your household?',
        'checks',
        [
          ['dogs', 'Dogs'],
          ['cats', 'Cats'],
          ['other', 'Small mammals / Birds / Other'],
          ['none', 'None currently'],
        ]
      ],
      [
        'past_rescue',
        'Have you ever given a home to a rescue before?',
        'cards',
        [
          ['shelter', 'Yes, from a registered shelter or rescue foundation'],
          ['street', 'Yes, rescued an abandoned or stray animal directly'],
          ['no', 'No, this will be my first rescue adoption'],
        ]
      ],
      [
        'disease_knowledge',
        'How familiar are you with common animal diseases or viruses?',
        'cards',
        [
          ['very', 'Very familiar & vigilant'],
          ['moderate', 'Moderately familiar'],
          ['novice', 'Novice / Learning'],
        ]
      ],
      ['clinic', 'Veterinary Clinic Name', 'text', null, 'Clinic name'],
      ['clinic_location', 'Clinic Location', 'text', null, 'Clinic address or city'],
      [
        'emergency',
        'Is this clinic open 24/7 for emergencies?',
        'select',
        [
          ['yes', 'Yes, 24/7 emergency facility'],
          ['partner', 'Standard hours with emergency partner'],
          ['no', 'Standard clinic hours only'],
          ['unsure', 'Unsure / Need shelter recommendation'],
        ]
      ],
      [
        'breeding_history',
        'Have you ever bred or sold companion animals?',
        'cards',
        [
          ['never', 'No, never and never will'],
          ['no', 'No, never engaged in breeding or resale'],
          ['yes', 'Yes — subject to committee evaluation'],
        ]
      ],
    ],
  ],
  [
    'title' => 'Home Environment',
    'code' => '#APP-ENV',
    'description' => 'Help us verify that your physical living space is safe and secure for a rescue.',
    'fields' => [
      [
        'outdoor_space',
        'Do you have a yard or outdoor space accessible to the rescue?',
        'checks',
        [
          ['fenced', 'Fully fenced private yard (height: 5ft+)'],
          ['unfenced', 'Unfenced private yard / open lawn'],
          ['balcony', 'Balcony / Terrace with secure pet railing or netting'],
          ['park', 'Common apartment park / community dog run'],
          ['indoor', 'No outdoor yard / Indoor-only home'],
        ]
      ],
      [
        'pet_stay',
        'Where will the rescue primarily stay?',
        'checks',
        [
          ['inside', 'Inside main home with family'],
          ['room', 'Designated indoor pet room'],
          ['mixed', 'Indoors at night, secure yard during day'],
          ['crate', 'Crated / Penned when away'],
          ['porch', 'Enclosed porch / climate-controlled terrace'],
        ]
      ],
      [
        'move_plans',
        'Are you planning to move in the future?',
        'select',
        [
          ['none', 'No immediate plans (Permanent residence)'],
          ['6-12', 'Yes, within 6–12 months'],
          ['1-3', 'Yes, within 1–3 years'],
          ['possible', 'Possible relocation / Lease dependent'],
        ]
      ],
      [
        'move_commitment',
        'If you move, will the rescue move with you?',
        'select',
        [
          ['yes', 'Yes, 100% committed'],
          ['housing', 'Yes, will ensure pet-friendly housing'],
          ['conditional', 'Conditional / Family guardianship transfer'],
        ]
      ],
      ['home_photos', 'Current Home Environment Photos', 'file'],
    ],
  ],
  [
    'title' => 'Health and Vaccination',
    'code' => '#APP-HLTH',
    'description' => 'Share the current health and preventive care status of companion animals in your home.',
    'fields' => [
      [
        'vaccination',
        'Are your companion animals’ vaccinations up to date?',
        'cards',
        [
          ['current', 'Yes, fully up to date'],
          ['partial', 'Partially up to date'],
          ['none', 'No current companion animals'],
          ['overdue', 'No, overdue or not vaccinated'],
        ]
      ],
      [
        'parasites',
        'Have your dogs ever been diagnosed with heartworm or blood parasite disease?',
        'cards',
        [
          ['no', 'No, routinely tested negative & on preventive care'],
          ['cleared', 'Yes, treated and fully cleared'],
          ['treatment', 'Currently undergoing treatment'],
          ['na', 'Not applicable'],
        ]
      ],
      [
        'altered',
        'Are your companion animals spayed/neutered?',
        'cards',
        [
          ['all', 'Yes, all altered'],
          ['some', 'Some altered'],
          ['none', 'No, not yet'],
          ['na', 'Not applicable'],
        ]
      ],
      ['not_altered_reason', 'If not yet spayed/neutered, please share the reason', 'textarea', null, 'Provide details if applicable', true],
      [
        'recent_illness',
        'In the past 6–12 months, has a companion animal experienced serious illness or passed away?',
        'cards',
        [
          ['no', 'No — all animals have remained in stable health'],
          ['illness', 'Yes, an animal experienced serious illness'],
          ['passed', 'Yes, an animal passed away'],
        ]
      ],
      ['illness_details', 'Please share what happened (diagnosis, cause, or reason)', 'textarea', null, 'Provide details if applicable', true],
    ],
  ],
  [
    'title' => 'Adoption Commitment and Readiness',
    'code' => '#APP-READY',
    'description' => 'Confirm your long-term care plan and commitment to responsible rescue guardianship.',
    'fields' => [
      [
        'readiness',
        'How would you rate yourself in the following areas when it comes to adopting and caring for a rescue?',
        'rating',
        [
          ['patience', 'Patience & Positive Reinforcement Training', 'Helping a rescue adjust using kind, consistent training'],
          ['financial', 'Ongoing Financial Readiness', 'Food, veterinary care, grooming, and emergency funds'],
          ['medical', 'Emergency Medical Preparedness', 'Ability to handle unexpected treatment or hospitalization'],
          ['time', 'Daily Time Commitment & Stimulation', 'Exercise, enrichment, companionship, and training'],
          ['decompression', 'Rescue Decompression & 3-3-3 Rule', 'Patience during transition and settling into a new home'],
        ]
      ],
      [
        'daily_care',
        'Who will be responsible for the daily care of the rescue?',
        'cards',
        [
          ['primary', 'Primary Applicant'],
          ['partner', 'Shared with Partner / Spouse'],
          ['family', 'Designated Family Member'],
          ['caretaker', 'Assisted by Household Caretaker'],
        ]
      ],
      ['care_plan', 'Primary caregiver name(s) and daytime supervision plan', 'textarea', null, 'Describe feeding, exercise, and supervision arrangements'],
      [
        'life_commitment',
        'If your circumstances change, are you committed to keeping the rescue?',
        'cards',
        [
          ['yes', 'Yes, 100% committed — the rescue is immediate family'],
          ['housing', 'Yes, I will filter for pet-friendly housing'],
          ['contact', 'I will contact Adoptly before any major decision'],
        ]
      ],
      [
        'kapon',
        'Are you willing to have the rescue spayed or neutered (kapon)?',
        'cards',
        [
          ['agree', 'Yes, fully agree and will strictly comply'],
          ['already', 'The rescue is already spayed/neutered'],
          ['consult', 'I request additional consultation'],
        ]
      ],
      [
        'breeding_pledge',
        'Zero Commercial Breeding Pledge',
        'cards',
        [
          ['pledge', 'I affirm this rescue will remain a companion and never be used for breeding'],
        ]
      ],
    ],
  ],
  [
    'title' => 'Virtual Interview Schedule',
    'code' => '#APP-SLOTS',
    'description' => 'Provide your preferred one-hour interview slot in Asia/Manila time.',
    'fields' => [
      ['timezone', 'Standard Timezone', 'select', [['manila', 'Asia/Manila (PHT)'], ['other', 'Another timezone']]],
      ['date', 'Option 1 — Primary Preferred Date', 'date'],
      ['time', 'Option 1 — 1-Hour Time Window', 'time'],
      ['date2', 'Option 2 — Alternative Date', 'date'],
      ['time2', 'Option 2 — 1-Hour Time Window', 'time'],
      ['date3', 'Option 3 — Alternative Date', 'date'],
      ['time3', 'Option 3 — 1-Hour Time Window', 'time'],
      [
        'platform',
        'Preferred Video Conferencing Platform',
        'cards',
        [
          ['meet', 'Google Meet', 'Calendar invite link sent by email'],
          ['zoom', 'Zoom Video', 'Meeting ID and passcode sent by SMS or email'],
          ['viber', 'WhatsApp / Viber', 'Direct video call to your mobile number'],
        ]
      ],
      ['interview_notes', 'Special Notes or Household Availability', 'textarea', null, 'Optional scheduling notes', true],
    ],
  ],
];

$exclusiveCheckOptions = [
  'income_source' => ['other'],
  'current_animals' => ['none'],
  'outdoor_space' => ['indoor'],
];

if (!isset($_SESSION['adoptly'])) {
  $_SESSION['adoptly'] = ['page' => 0, 'answers' => [], 'files' => [], 'uploaded_files' => []];
}

// Build strict allowlists of form fields from $sections so stray/nested inputs never cause PHP 8 TypeError
$allowedScalarKeys = ['declaration' => true];
$allowedArrayKeys = [];
foreach ($sections as $secDef) {
  foreach ($secDef['fields'] as $fDef) {
    $fKey = $fDef[0];
    $fType = $fDef[2] ?? 'text';
    if ($fType === 'file') {
      continue;
    } elseif ($fType === 'checks') {
      $allowedArrayKeys[$fKey] = true;
    } elseif ($fType === 'rating' && is_array($fDef[3] ?? null)) {
      foreach ($fDef[3] as $rOpt) {
        $allowedScalarKeys[$fKey . '-' . $rOpt[0]] = true;
      }
    } else {
      $allowedScalarKeys[$fKey] = true;
    }
  }
}
$allowedFileKeys = ['valid_id', 'home_photos'];
$allowedFileExts = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'pdf'];
$allowedFileMimes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif', 'application/pdf'];
$maxDob = date('Y-m-d', strtotime('-18 years'));

$validateDobAdult = static function (string $dobRaw): bool {
  if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dobRaw)) {
    return false;
  }
  $dobObj = DateTimeImmutable::createFromFormat('!Y-m-d', $dobRaw);
  if (!$dobObj || $dobObj->format('Y-m-d') !== $dobRaw) {
    return false;
  }
  $cutoff = new DateTimeImmutable('today -18 years');
  return $dobObj <= $cutoff && $dobObj >= new DateTimeImmutable('1900-01-01');
};

$validateSection = static function (int $secIndex, array $ansMap, array $filesMap) use ($sections, $allPetsByName, $validateDobAdult): array {
  $errs = [];
  if (!isset($sections[$secIndex])) {
    return $errs;
  }
  foreach ($sections[$secIndex]['fields'] as $fDef) {
    $fKey = $fDef[0];
    $fLabel = $fDef[1];
    $fType = $fDef[2] ?? 'text';
    $fOpts = $fDef[3] ?? null;
    $fOptional = (bool)($fDef[5] ?? false);

    if ($fType === 'rating') {
      $missingRating = false;
      foreach ((array)$fOpts as $rOpt) {
        $rk = $fKey . '-' . $rOpt[0];
        $rv = trim((string)($ansMap[$rk] ?? ''));
        if (!in_array($rv, ['1', '2', '3', '4', '5'], true)) {
          $missingRating = true;
          break;
        }
      }
      if ($missingRating) {
        $errs[] = 'Please complete all self-assessment ratings in "' . $sections[$secIndex]['title'] . '".';
      }
      continue;
    }

    if ($fType === 'checks') {
      if (!$fOptional) {
        $val = $ansMap[$fKey] ?? [];
        if (!is_array($val) || count($val) === 0) {
          $errs[] = 'Please select at least one option for "' . $fLabel . '".';
        }
      }
      if ($fKey === 'income_source') {
        $incVals = is_array($ansMap['income_source'] ?? null) ? $ansMap['income_source'] : [];
        if (in_array('other', $incVals, true) && trim((string)($ansMap['income_source_other'] ?? '')) === '') {
          $errs[] = 'Please specify your Source of Income / Job.';
        }
      }
      continue;
    }

    if ($fType === 'file') {
      if (!$fOptional) {
        $fVal = $filesMap[$fKey] ?? null;
        $hasFile = is_array($fVal) ? (count($fVal) > 0) : (trim((string)$fVal) !== '');
        if (!$hasFile) {
          $errs[] = 'Please upload a file for "' . $fLabel . '".';
        }
      }
      continue;
    }

    if ($fKey === 'income_source_other') {
      continue;
    }

    if ($fType === 'pet_picker') {
      $petVal = trim((string)($ansMap[$fKey] ?? ''));
      if ($petVal === '') {
        $errs[] = 'Please select the pet you want to adopt.';
      } else {
        $matched = $allPetsByName[strtolower($petVal)] ?? null;
        if ($matched === null || !empty($matched['adopted']) || !empty($matched['draft'])) {
          $errs[] = 'The selected pet ("' . $petVal . '") is currently unavailable for adoption. Please select an available pet.';
        }
      }
      continue;
    }

    if (!$fOptional) {
      $val = trim((string)($ansMap[$fKey] ?? ''));
      if ($val === '') {
        $errs[] = 'Please complete "' . $fLabel . '".';
      } elseif ($fType === 'email' && !filter_var($val, FILTER_VALIDATE_EMAIL)) {
        $errs[] = 'Please enter a valid email address.';
      } elseif ($fKey === 'dob' && !$validateDobAdult($val)) {
        $errs[] = 'Applicants must be at least 18 years old. Please enter a valid Date of Birth.';
      }
    }
  }
  return $errs;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  if ($activeAdoptionBlock !== null) {
    header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));
    exit;
  }
  $action = is_scalar($_POST['action'] ?? null) ? (string)$_POST['action'] : 'next';
  $currentSessionPage = (int)($_SESSION['adoptly']['page'] ?? 0);
  $postedPage = (int)($_POST['page'] ?? $currentSessionPage);
  $page = max(0, min(12, $postedPage));

  if ($action === 'restart') {
    $_SESSION['adoptly'] = ['page' => 0, 'submitted' => false, 'picked_via_adopt_me' => false, 'answers' => [], 'files' => [], 'uploaded_files' => []];
    $_SESSION['adoption_submitted'] = false;
    $_SESSION['adoption_milestone_stage'] = 0;
    unset($_SESSION['current_app_ref'], $_SESSION['target_pet'], $_SESSION['adoptly_just_submitted'], $_SESSION['adoptly_form_errors']);
  } else {
    $postErrors = [];
    // Preserve edits on both Next and Back. Clear checkbox groups first so
    // unchecking every option is also saved correctly.
    if ($page >= 2 && $page <= 10 && isset($sections[$page - 2])) {
      foreach ($sections[$page - 2]['fields'] as $field) {
        if (($field[2] ?? '') === 'checks') {
          $_SESSION['adoptly']['answers'][$field[0]] = [];
        }
      }
    }
    foreach ($_POST as $key => $value) {
      if (!is_string($key) || in_array($key, ['action', 'page', 'target'], true)) {
        continue;
      }
      if (isset($allowedArrayKeys[$key])) {
        $cleanList = [];
        if (is_array($value)) {
          foreach ($value as $item) {
            if (is_scalar($item)) {
              $cleanItem = trim(strip_tags((string)$item));
              if ($cleanItem !== '') {
                $cleanList[] = $cleanItem;
              }
            }
          }
        } elseif (is_scalar($value)) {
          $cleanItem = trim(strip_tags((string)$value));
          if ($cleanItem !== '') {
            $cleanList[] = $cleanItem;
          }
        }
        $_SESSION['adoptly']['answers'][$key] = array_values(array_unique($cleanList));
      } elseif (isset($allowedScalarKeys[$key])) {
        if (is_scalar($value)) {
          $_SESSION['adoptly']['answers'][$key] = trim(strip_tags((string)$value));
        }
      }
    }
    if (isset($_POST['target_pet']) && is_scalar($_POST['target_pet'])) {
      $postedPet = trim(strip_tags((string)$_POST['target_pet']));
      $matchedPostedPet = ($postedPet !== '') ? ($allPetsByName[strtolower($postedPet)] ?? null) : null;
      if ($matchedPostedPet !== null && empty($matchedPostedPet['adopted']) && empty($matchedPostedPet['draft'])) {
        $_SESSION['adoptly']['answers']['target_pet'] = (string)$matchedPostedPet['name'];
        $_SESSION['target_pet'] = (string)$matchedPostedPet['name'];
      } else {
        $_SESSION['adoptly']['answers']['target_pet'] = $postedPet;
        unset($_SESSION['target_pet']);
      }
    }
    // If Step 1 intent changed and the currently saved pet belongs to another species group, clear it
    if ($page === 2 && isset($_POST['intent']) && is_scalar($_POST['intent'])) {
      $newIntent = strtolower(trim((string)$_POST['intent']));
      $curTargetPet = trim((string)($_SESSION['adoptly']['answers']['target_pet'] ?? ''));
      if ($curTargetPet !== '' && isset($allPetsByName[strtolower($curTargetPet)])) {
        if ($allPetsByName[strtolower($curTargetPet)]['intent'] !== $newIntent) {
          $_SESSION['adoptly']['answers']['target_pet'] = '';
          unset($_SESSION['target_pet']);
        }
      }
    }
    // Enforce mutually exclusive checkbox choices (e.g. Other Income Source, None currently, Indoor-only)
    foreach ($exclusiveCheckOptions as $exKey => $exValues) {
      if (isset($_SESSION['adoptly']['answers'][$exKey]) && is_array($_SESSION['adoptly']['answers'][$exKey])) {
        foreach ($exValues as $exVal) {
          if (in_array($exVal, $_SESSION['adoptly']['answers'][$exKey], true)) {
            $_SESSION['adoptly']['answers'][$exKey] = [$exVal];
            break;
          }
        }
      }
    }
    if ($page >= 2 && $page <= 10 && isset($sections[$page - 2])) {
      $stepFieldKeys = array_column($sections[$page - 2]['fields'], 0);
      if (in_array('income_source', $stepFieldKeys, true)) {
        $incSrcAns = $_SESSION['adoptly']['answers']['income_source'] ?? [];
        $otherSelected = is_array($incSrcAns)
          ? in_array('other', $incSrcAns, true)
          : ($incSrcAns === 'other');
        if (!$otherSelected) {
          $_SESSION['adoptly']['answers']['income_source_other'] = '';
        }
      }
    }

    // Process allowlisted uploaded files only when NOT going back
    if ($action !== 'back' && !empty($_FILES)) {
      $uploadDir = __DIR__ . '/uploads/application-photos';
      if (!is_dir($uploadDir)) {
        @mkdir($uploadDir, 0755, true);
      }
      if (!isset($_SESSION['adoptly']['uploaded_files']) || !is_array($_SESSION['adoptly']['uploaded_files'])) {
        $_SESSION['adoptly']['uploaded_files'] = [];
      }
      if (!isset($_SESSION['adoptly']['files']) || !is_array($_SESSION['adoptly']['files'])) {
        $_SESSION['adoptly']['files'] = [];
      }

      foreach ($_FILES as $key => $fileData) {
        if (!in_array($key, $allowedFileKeys, true) || !is_array($fileData)) {
          continue;
        }
        $isMulti = is_array($fileData['name'] ?? null);
        if ($isMulti) {
          $count = count($fileData['name']);
          for ($i = 0; $i < $count; $i++) {
            $errCode = (int)($fileData['error'][$i] ?? UPLOAD_ERR_NO_FILE);
            if ($errCode === UPLOAD_ERR_NO_FILE) {
              continue;
            }
            $tmpName = is_string($fileData['tmp_name'][$i] ?? null) ? $fileData['tmp_name'][$i] : '';
            $fSize = (int)($fileData['size'][$i] ?? 0);
            if ($errCode !== UPLOAD_ERR_OK || $tmpName === '' || !is_uploaded_file($tmpName) || $fSize <= 0 || $fSize > 25 * 1024 * 1024) {
              $postErrors[] = 'One of the uploaded files failed or exceeded the 25 MB limit.';
              continue;
            }
            $origName = basename((string)($fileData['name'][$i] ?? 'upload'));
            $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
            if (!in_array($ext, $allowedFileExts, true)) {
              $postErrors[] = 'Unsupported file type for "' . $origName . '". Allowed formats: JPG, PNG, WEBP, GIF, or PDF.';
              continue;
            }
            if (class_exists('finfo')) {
              $detectedMime = (new finfo(FILEINFO_MIME_TYPE))->file($tmpName);
              if (!is_string($detectedMime) || !in_array($detectedMime, $allowedFileMimes, true)) {
                $postErrors[] = 'Invalid file content for "' . $origName . '". Please upload a real image or PDF file.';
                continue;
              }
            }
            $safeName = $key . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            $dest = $uploadDir . '/' . $safeName;
            if (move_uploaded_file($tmpName, $dest)) {
              $relPath = 'uploads/application-photos/' . $safeName;
              if (!isset($_SESSION['adoptly']['uploaded_files'][$key]) || !is_array($_SESSION['adoptly']['uploaded_files'][$key])) {
                $_SESSION['adoptly']['uploaded_files'][$key] = [];
              }
              $_SESSION['adoptly']['uploaded_files'][$key][] = [
                'name' => $origName,
                'path' => $relPath,
                'url' => $relPath,
                'size' => $fSize,
                'uploaded_at' => date('Y-m-d H:i:s'),
              ];
              if (!isset($_SESSION['adoptly']['files'][$key]) || !is_array($_SESSION['adoptly']['files'][$key])) {
                $_SESSION['adoptly']['files'][$key] = !empty($_SESSION['adoptly']['files'][$key])
                  ? [(string)$_SESSION['adoptly']['files'][$key]]
                  : [];
              }
              $_SESSION['adoptly']['files'][$key][] = $origName;
            }
          }
        } else {
          $errCode = (int)($fileData['error'] ?? UPLOAD_ERR_NO_FILE);
          if ($errCode === UPLOAD_ERR_NO_FILE) {
            continue;
          }
          $tmpName = is_string($fileData['tmp_name'] ?? null) ? $fileData['tmp_name'] : '';
          $fSize = (int)($fileData['size'] ?? 0);
          if ($errCode !== UPLOAD_ERR_OK || $tmpName === '' || !is_uploaded_file($tmpName) || $fSize <= 0 || $fSize > 25 * 1024 * 1024) {
            $postErrors[] = 'The uploaded file failed or exceeded the 25 MB limit.';
            continue;
          }
          $origName = basename((string)($fileData['name'] ?? 'upload'));
          $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
          if (!in_array($ext, $allowedFileExts, true)) {
            $postErrors[] = 'Unsupported file type for "' . $origName . '". Allowed formats: JPG, PNG, WEBP, GIF, or PDF.';
            continue;
          }
          if (class_exists('finfo')) {
            $detectedMime = (new finfo(FILEINFO_MIME_TYPE))->file($tmpName);
            if (!is_string($detectedMime) || !in_array($detectedMime, $allowedFileMimes, true)) {
              $postErrors[] = 'Invalid file content for "' . $origName . '". Please upload a real image or PDF file.';
              continue;
            }
          }
          $safeName = $key . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
          $dest = $uploadDir . '/' . $safeName;
          if (move_uploaded_file($tmpName, $dest)) {
            $relPath = 'uploads/application-photos/' . $safeName;
            if ($key === 'home_photos') {
              if (!isset($_SESSION['adoptly']['uploaded_files'][$key]) || !is_array($_SESSION['adoptly']['uploaded_files'][$key])) {
                $_SESSION['adoptly']['uploaded_files'][$key] = [];
              }
              $_SESSION['adoptly']['uploaded_files'][$key][] = [
                'name' => $origName,
                'path' => $relPath,
                'url' => $relPath,
                'size' => $fSize,
                'uploaded_at' => date('Y-m-d H:i:s'),
              ];
              if (!isset($_SESSION['adoptly']['files'][$key]) || !is_array($_SESSION['adoptly']['files'][$key])) {
                $_SESSION['adoptly']['files'][$key] = !empty($_SESSION['adoptly']['files'][$key])
                  ? [(string)$_SESSION['adoptly']['files'][$key]]
                  : [];
              }
              $_SESSION['adoptly']['files'][$key][] = $origName;
            } else {
              $_SESSION['adoptly']['uploaded_files'][$key] = [
                'name' => $origName,
                'path' => $relPath,
                'url' => $relPath,
                'size' => $fSize,
                'uploaded_at' => date('Y-m-d H:i:s'),
              ];
              $_SESSION['adoptly']['files'][$key] = $origName;
            }
          }
        }
      }
    }

    if ($action === 'back') {
      $_SESSION['adoptly']['page'] = max(0, $page - 1);
      unset($_SESSION['adoptly_form_errors']);
    } elseif ($action === 'goto') {
      // Never allow goto to jump straight to page 12 confirmation
      $_SESSION['adoptly']['page'] = max(0, min(11, (int)($_POST['target'] ?? 0)));
      unset($_SESSION['adoptly_form_errors']);
    } else {
      $ansNow = $_SESSION['adoptly']['answers'] ?? [];
      $filesNow = $_SESSION['adoptly']['files'] ?? [];

      if ($page >= 2 && $page <= 10) {
        $stepErrors = $validateSection($page - 2, $ansNow, $filesNow);
        $postErrors = array_merge($postErrors, $stepErrors);
      }

      $nextPage = min(12, $page + 1);
      if ($nextPage >= 12) {
        if ($page !== 11 || (string)($_POST['declaration'] ?? '') !== 'yes') {
          $postErrors[] = 'Please review your application summary and check the certification declaration before submitting.';
        }
        for ($si = 0; $si < count($sections); $si++) {
          $postErrors = array_merge($postErrors, $validateSection($si, $ansNow, $filesNow));
        }
      }

      if ($postErrors !== []) {
        $_SESSION['adoptly']['page'] = ($nextPage >= 12) ? 11 : $page;
        $_SESSION['adoptly_form_errors'] = array_values(array_unique($postErrors));
      } else {
        unset($_SESSION['adoptly_form_errors']);
        $_SESSION['adoptly']['page'] = $nextPage;
        if ($nextPage >= 12) {
          $loggedInUser = trim((string)($_SESSION['loggedInUser'] ?? ''));

          // Only process and submit if a real user is signed in / logged in
          if ($loggedInUser !== '') {
            $_SESSION['adoptly']['submitted'] = true;
            $_SESSION['adoption_submitted'] = true;
            $_SESSION['adoptly_just_submitted'] = true;
            if (empty($_SESSION['adoption_milestone_stage']) || (int)$_SESSION['adoption_milestone_stage'] < 1) {
              $_SESSION['adoption_milestone_stage'] = 1;
            }

            // Save application to database for admin ADOPTION_REVIEW_V1.php
            require_once __DIR__ . '/database/db.php';
            $ans = $_SESSION['adoptly']['answers'] ?? [];
            $typedApplicant = trim((string)($ans['full_name'] ?? ''));
            $appApplicant = $typedApplicant !== ''
              ? $typedApplicant
              : (trim((string)($_SESSION['full_name'] ?? '')) ?: $loggedInUser);
            $appPet = trim((string)($ans['target_pet'] ?? ($_SESSION['target_pet'] ?? '')));
            $matchedSubmitPet = ($appPet !== '') ? ($allPetsByName[strtolower($appPet)] ?? null) : null;
            if ($matchedSubmitPet !== null) {
              $appPet = (string)$matchedSubmitPet['name'];
            }
            $appEmail = $loggedInUser;
            $appPhone = trim((string)($ans['phone'] ?? ''));
            $appAddress = trim((string)($ans['address'] ?? ''));
            $appIntent = trim((string)($ans['intent'] ?? 'Cat')) ?: 'Cat';
            $resolvedPetType = $matchedSubmitPet ? $matchedSubmitPet['type'] : ucfirst($appIntent);
            $resolvedPetBreed = ($matchedSubmitPet && !empty($matchedSubmitPet['breed'])) ? $matchedSubmitPet['breed'] : 'Companion Pet';

            $appPhoto = db_resolve_pet_photo($appPet, false);
            if ($appPhoto === '' || !file_exists(__DIR__ . '/' . $appPhoto)) {
              $appPhoto = 'photos/images/Cats/Puspin/Bella/091ec49b-fc17-4f62-895e-5259b873fce0.jpg';
            }

            if (empty($_SESSION['current_app_ref'])) {
              $_SESSION['current_app_ref'] = $generateAppRef();
            }
            $appRef = $_SESSION['current_app_ref'];

            $householdParts = [];
            $resType = trim((string)($ans['residence_type'] ?? ($ans['housing_type'] ?? '')));
            $resOwn = trim((string)($ans['residence'] ?? ($ans['ownership'] ?? '')));
            $hhMembers = trim((string)($ans['household_members'] ?? ($ans['household_count'] ?? '')));
            $hhPeople = trim((string)($ans['household_people'] ?? ''));
            if ($resType !== '') $householdParts[] = 'Type: ' . $resType;
            if ($resOwn !== '') $householdParts[] = 'Ownership: ' . $resOwn;
            if ($hhMembers !== '') $householdParts[] = $hhMembers . ' Household Members';
            if ($hhPeople !== '') $householdParts[] = $hhPeople;
            $householdInfo = !empty($householdParts) ? implode(' • ', $householdParts) : ($appAddress ?: 'Residential Home');

            $shelterMap = [
              'quezon_city' => 'Quezon City Shelter Hub',
              'makati' => 'Makati Care Hub',
              'manila' => 'Manila Animal Sanctuary',
              'bgc' => 'BGC Intake Center',
              'bulacan' => 'Bulacan Rescue Haven',
              'bacolod' => 'Bacolod Sanctuary',
            ];
            $shelterRaw = strtolower(trim((string)($ans['shelter'] ?? '')));
            $shelterLabel = $shelterMap[$shelterRaw] ?? 'Quezon City Shelter Hub';

            $careParts = array_values(array_filter([
              (string)($ans['prior_experience'] ?? ''),
              (string)($ans['care_experience'] ?? ''),
            ]));
            $careSummary = !empty($careParts) ? implode(' • ', $careParts) : 'Experienced pet guardian';

            $reasonText = trim((string)($ans['reason'] ?? ($ans['adoption_reason'] ?? '')));
            $interviewPrefs = trim(implode(' ', array_filter([
              (string)($ans['date'] ?? ''),
              (string)($ans['time'] ?? ''),
              (string)($ans['platform'] ?? ''),
            ])));

            db_save_or_update_application([
              'user_email' => $loggedInUser,
              'reference_id' => $appRef,
              'applicant_name' => $appApplicant,
              'email' => $appEmail,
              'phone' => $appPhone,
              'location' => $appAddress !== '' ? $appAddress : 'Quezon City, Metro Manila',
              'pet_name' => $appPet,
              'pet_type' => $resolvedPetType,
              'pet_breed' => $resolvedPetBreed,
              'pet_id' => '#' . strtoupper(substr($resolvedPetType, 0, 3)) . '-' . rand(1000, 9999),
              'pet_photo' => $appPhoto,
              'shelter_location' => $shelterLabel,
              'tab_category' => 'review_applications',
              'stage' => 1,
              'status' => 'pending_review',
              'status_label' => 'Under Review',
              'reviewer' => 'Unassigned',
              'sla_badge' => 'Just Now',
              'sla_type' => 'normal',
              'household_info' => $householdInfo,
              'care_experience' => $careSummary,
              'income_range' => (string)($ans['income'] ?? ''),
              'documents_status' => 'Pending Initial Review',
              'interview_slot' => $interviewPrefs !== '' ? $interviewPrefs : 'Not Scheduled',
              'notes' => $reasonText !== '' ? $reasonText : 'Submitted through Adoptly process form.',
              'form_data' => json_encode(array_merge($ans, [
                'uploaded_files' => $_SESSION['adoptly']['uploaded_files'] ?? [],
                'files_summary' => $_SESSION['adoptly']['files'] ?? []
              ])),
            ]);
          } else {
            // If no user is signed in or logged in, do not advance to submitted page.
            // Require authentication first so no orphan/fake account is created in database.
            header('Location: php/log_in.php?msg=login_required');
            exit;
          }
        }
      }
    }
  }
  $_SESSION['adoptly_prg_redirect'] = true;
  header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?'));
  exit;
}

$page = (int) ($_SESSION['adoptly']['page'] ?? 0);
$answers = is_array($_SESSION['adoptly']['answers'] ?? null) ? $_SESSION['adoptly']['answers'] : [];
$files = is_array($_SESSION['adoptly']['files'] ?? null) ? $_SESSION['adoptly']['files'] : [];
$formErrors = is_array($_SESSION['adoptly_form_errors'] ?? null) ? $_SESSION['adoptly_form_errors'] : [];
unset($_SESSION['adoptly_form_errors']);

if (!function_exists('e')) {
  function e($value): string
  {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
  }
}
if (!function_exists('answer')) {
  function answer(string $key, $default = '')
  {
    global $answers, $profilePhone, $profileAddress;
    if (!isset($answers[$key]) || $answers[$key] === '') {
      if ($key === 'email' && !empty($_SESSION['loggedInUser'])) {
        return (string)$_SESSION['loggedInUser'];
      }
      if ($key === 'full_name' && !empty($_SESSION['full_name'])) {
        return (string)$_SESSION['full_name'];
      }
      if ($key === 'phone' && !empty($profilePhone)) {
        return (string)$profilePhone;
      }
      if ($key === 'address' && !empty($profileAddress)) {
        return (string)$profileAddress;
      }
    }
    return $answers[$key] ?? $default;
  }
}
if (!function_exists('selected')) {
  function selected(string $key, string $value): bool
  {
    $answer = answer($key);
    return is_array($answer) ? in_array($value, $answer, true) : $answer === $value;
  }
}
if (!function_exists('labelFor')) {
  function labelFor(string $key, array $sections): string
  {
    $value = answer($key);
    foreach ($sections as $section)
      foreach ($section['fields'] as $field) {
        if ($field[0] !== $key || empty($field[3]))
          continue;
        foreach ($field[3] as $option)
          if (($option[0] ?? '') === $value)
            return $option[1] ?? $value;
      }
    return is_array($value) ? implode(', ', $value) : (string) $value;
  }
}
?>
<!doctype html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Adoptly — Adoption Application</title>
  <link href="assets/vendor/fonts/fonts.css" rel="stylesheet">
  <style>
    :root {
      --coral: #df594d;
      --coral-dark: #c94b41;
      --soft: #ffe1dd;
      --ink: #1f1f1f;
      --line: #eee2d8;
      --muted: #77706b
    }

    * {
      box-sizing: border-box
    }

    body {
      margin: 0;
      min-width: 320px;
      min-height: 100vh;
      font-family: Poppins, sans-serif;
      font-weight: 400;
      color: var(--ink);
      background: #332b27 url('https://images.unsplash.com/photo-1718885433034-908d5bca08cf?crop=entropy&cs=tinysrgb&fit=crop&fm=jpg&q=88&w=2000') center/cover fixed no-repeat
    }

    body:before {
      content: "";
      position: fixed;
      inset: 0;
      background: linear-gradient(rgba(25, 20, 18, .36), rgba(25, 20, 18, .64));
      z-index: 0
    }

    .page {
      position: relative;
      z-index: 1;
      display: flex;
      min-height: 100vh;
      flex-direction: column;
      align-items: center;
      padding: 30px 20px 20px
    }

    .top {
      display: flex;
      flex-direction: column;
      align-items: center;
      margin-bottom: 22px
    }

    .brand {
      color: var(--coral);
      filter: drop-shadow(0 2px 14px rgba(0, 0, 0, .2))
    }

    .word {
      position: relative;
      display: flex;
      align-items: center;
      font-size: 34px;
      font-weight: 700;
      letter-spacing: -2.5px;
      line-height: 1
    }

    .word svg {
      width: 32px;
      height: 32px;
      margin: 0 1px;
      fill: #fff
    }

    .word b {
      position: absolute;
      top: -8px;
      right: -13px;
      font-size: 12px
    }

    .brand small {
      display: block;
      margin-top: 6px;
      color: #fff;
      font-size: 10px;
      font-weight: 700
    }

    .brand i {
      color: var(--coral);
      font-style: normal
    }

    .status {
      display: flex;
      align-items: center;
      gap: 6px;
      margin-top: 17px;
      padding: 6px 11px;
      border-radius: 999px;
      background: rgba(255, 255, 255, .92);
      color: #3c9952;
      font-size: 9px;
      font-weight: 700
    }

    .status i {
      width: 7px;
      height: 7px;
      border-radius: 50%;
      background: #4caf50
    }

    .status span {
      padding-left: 7px;
      border-left: 1px solid #ddd;
      color: #777;
      font-weight: 400
    }

    .card {
      width: 100%;
      max-width: 700px;
      margin: auto;
      padding: 34px 38px;
      border: 1px solid rgba(255, 255, 255, .65);
      border-radius: 24px;
      background: rgba(255, 255, 255, .97);
      box-shadow: 0 24px 70px rgba(28, 19, 17, .28);
      backdrop-filter: blur(12px)
    }

    h1 {
      margin: 0;
      font-size: 25px;
      font-weight: 700;
      line-height: 1.25;
      letter-spacing: -.035em
    }

    .intro {
      text-align: center
    }

    .badge {
      display: inline-flex;
      padding: 5px 11px;
      border-radius: 999px;
      background: var(--soft);
      color: #d64f44;
      font-size: 9px;
      font-weight: 700;
      text-transform: uppercase
    }

    .intro h1 {
      margin-top: 13px
    }

    .intro-copy {
      margin: 25px 0;
      color: #65605c;
      font-size: 12px;
      line-height: 1.75;
      text-align: left
    }

    .intro-copy strong {
      display: block;
      padding-top: 4px;
      color: var(--coral);
      font-size: 14px
    }

    .heading {
      display: flex;
      align-items: flex-start;
      justify-content: space-between;
      gap: 16px;
      margin-bottom: 27px;
      padding-bottom: 17px;
      border-bottom: 1px solid var(--line)
    }

    .heading h1 {
      margin-top: 9px;
      font-weight: 700
    }

    .heading code {
      color: #aaa39c;
      font-size: 10px;
      font-weight: 700
    }

    .description {
      max-width: 480px;
      margin: 7px 0 0;
      color: var(--muted);
      font-size: 10px;
      font-weight: 700;
      line-height: 1.55
    }

    .fields {
      display: flex;
      flex-direction: column;
      gap: 20px
    }

    .field {
      display: block;
      margin: 0;
      padding: 0;
      border: 0
    }

    .field[hidden] {
      display: none !important;
    }

    .field-income_source_other:not([hidden]) {
      animation: adoptlyFieldFadeIn .22s ease-out;
    }

    @keyframes adoptlyFieldFadeIn {
      from {
        opacity: 0;
        transform: translateY(-4px);
      }
      to {
        opacity: 1;
        transform: translateY(0);
      }
    }

    .field>span,
    .field legend {
      display: block;
      margin-bottom: 8px;
      font-size: 11px;
      font-weight: 700
    }

    .field em {
      color: var(--coral);
      font-style: normal
    }

    .field input:not([type=radio]):not([type=checkbox]),
    .field select,
    .field textarea {
      width: 100%;
      outline: none;
      border: 1px solid #ddd7d1;
      border-radius: 11px;
      background: #fff;
      color: #252321;
      font-size: 12px;
      transition: .2s
    }

    .field input:not([type=radio]):not([type=checkbox]):not([type=file]),
    .field select {
      height: 44px;
      padding: 0 13px
    }

    .field textarea {
      padding: 12px 13px;
      resize: vertical
    }

    .field input[type=file] {
      padding: 11px 13px;
      border-style: dashed;
      background: #fff8f7
    }

    .field input:focus,
    .field select:focus,
    .field textarea:focus {
      border-color: var(--coral);
      box-shadow: 0 0 0 3px rgba(223, 89, 77, .1)
    }

    .pet-picker {
      position: relative;
      width: 100%;
    }

    .pet-picker-trigger {
      width: 100%;
      min-height: 52px;
      padding: 7px 14px;
      border: 1.5px solid #ddd7d1;
      border-radius: 13px;
      background: #fff;
      color: #252321;
      font-family: Poppins, sans-serif;
      font-size: 12px;
      font-weight: 400;
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
      text-align: left;
      cursor: pointer;
      transition: border-color .2s, box-shadow .2s, background-color .2s;
    }

    .pet-picker-trigger:hover {
      border-color: #c8bfb7;
    }

    .pet-picker.is-open .pet-picker-trigger,
    .pet-picker-trigger:focus-visible {
      outline: none;
      border-color: var(--coral);
      box-shadow: 0 0 0 3px rgba(223, 89, 77, .12);
    }

    .pet-picker.has-error .pet-picker-trigger {
      border-color: var(--coral);
      background: #fff8f7;
    }

    .pet-picker-selected {
      display: flex;
      align-items: center;
      gap: 11px;
      min-width: 0;
      flex: 1;
    }

    .pet-thumb-zoom-wrap {
      position: relative;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      flex-shrink: 0;
      cursor: zoom-in;
      border-radius: 9px;
    }

    .pet-thumb {
      width: 36px;
      height: 36px;
      border-radius: 9px;
      object-fit: cover;
      flex-shrink: 0;
      border: 1px solid #ece6e0;
      background: #f5f1ed;
      transition: transform .22s cubic-bezier(.2, .8, .2, 1), border-color .2s ease, box-shadow .2s ease;
    }

    .pet-thumb-zoom-wrap:hover .pet-thumb {
      transform: scale(1.09);
      border-color: var(--coral);
      box-shadow: 0 4px 12px rgba(223, 89, 77, .22);
    }

    .pet-thumb-hover-tip {
      position: absolute;
      left: calc(100% + 9px);
      top: 50%;
      transform: translateY(-50%) translateX(-6px) scale(.92);
      background: #221d1c;
      color: #fff;
      font-size: 10px;
      font-weight: 600;
      line-height: 1;
      white-space: nowrap;
      padding: 6px 9px;
      border-radius: 999px;
      box-shadow: 0 8px 18px rgba(28, 19, 17, .22);
      display: inline-flex;
      align-items: center;
      gap: 4px;
      pointer-events: none;
      opacity: 0;
      z-index: 60;
      transition: opacity .2s ease, transform .24s cubic-bezier(.2, .9, .3, 1.15);
    }

    .pet-thumb-hover-tip::before {
      content: "";
      position: absolute;
      left: -4px;
      top: 50%;
      width: 7px;
      height: 7px;
      background: #221d1c;
      transform: translateY(-50%) rotate(45deg);
    }

    .pet-thumb-zoom-wrap:hover .pet-thumb-hover-tip {
      opacity: 1;
      transform: translateY(-50%) translateX(0) scale(1);
    }

    .pet-zoom-modal {
      position: fixed;
      inset: 0;
      z-index: 9999;
      background: rgba(20, 16, 15, .74);
      backdrop-filter: blur(5px);
      display: flex;
      align-items: center;
      justify-content: center;
      padding: 20px;
      opacity: 0;
      transition: opacity .22s ease;
    }

    .pet-zoom-modal.is-open {
      opacity: 1;
    }

    .pet-zoom-modal[hidden] {
      display: none !important;
    }

    .pet-zoom-card {
      position: relative;
      width: min(92vw, 460px);
      background: #fff;
      border-radius: 22px;
      padding: 14px;
      box-shadow: 0 28px 64px rgba(15, 10, 9, .38);
      border: 1px solid #f0e8e3;
      transform: scale(.93) translateY(8px);
      transition: transform .24s cubic-bezier(.2, .85, .25, 1);
    }

    .pet-zoom-modal.is-open .pet-zoom-card {
      transform: scale(1) translateY(0);
    }

    .pet-zoom-close {
      position: absolute;
      top: 22px;
      right: 22px;
      width: 34px;
      height: 34px;
      border-radius: 999px;
      background: rgba(255, 255, 255, .94);
      color: #252321;
      font-size: 19px;
      font-weight: 700;
      line-height: 1;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      box-shadow: 0 6px 16px rgba(0, 0, 0, .18);
      cursor: pointer;
      z-index: 2;
      transition: transform .18s ease, background-color .18s ease, color .18s ease;
    }

    .pet-zoom-close:hover {
      background: var(--coral);
      color: #fff;
      transform: scale(1.06);
    }

    .pet-zoom-img {
      width: 100%;
      max-height: 62vh;
      min-height: 240px;
      object-fit: cover;
      border-radius: 15px;
      display: block;
      background: #f5f1ed;
    }

    .pet-zoom-caption {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
      padding: 12px 6px 4px;
    }

    .pet-zoom-caption-info {
      min-width: 0;
    }

    .pet-zoom-caption-info strong {
      display: block;
      font-size: 16px;
      font-weight: 700;
      color: #1f1f1f;
    }

    .pet-zoom-caption-info small {
      display: block;
      font-size: 12px;
      color: #6b645f;
      margin-top: 2px;
    }

    .pet-zoom-select-btn {
      flex-shrink: 0;
      padding: 9px 15px;
      border-radius: 999px;
      background: var(--coral);
      color: #fff;
      font-size: 12px;
      font-weight: 700;
      cursor: pointer;
      box-shadow: 0 6px 16px rgba(223, 89, 77, .26);
      transition: transform .16s ease, filter .16s ease;
    }

    .pet-zoom-select-btn:hover {
      transform: translateY(-1px);
      filter: brightness(.95);
    }

    .pet-zoom-select-btn[hidden] {
      display: none !important;
    }

    .pet-thumb-placeholder {
      width: 36px;
      height: 36px;
      border-radius: 9px;
      flex-shrink: 0;
      background: #ffe1dd;
      color: var(--coral);
      display: inline-flex;
      align-items: center;
      justify-content: center;
    }

    .pet-picker-text {
      display: flex;
      flex-direction: column;
      min-width: 0;
    }

    .pet-picker-text strong {
      font-size: 12.5px;
      font-weight: 700;
      color: #1f1f1f;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }

    .pet-picker-text small {
      font-size: 10px;
      color: #77706b;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }

    .pet-picker-placeholder {
      color: #87817c;
      font-size: 12px;
      font-weight: 400;
    }

    .pet-picker-chevron {
      flex-shrink: 0;
      color: #77706b;
      transition: transform .18s ease;
    }

    .pet-picker.is-open .pet-picker-chevron {
      transform: rotate(180deg);
      color: var(--coral);
    }

    .pet-picker-menu {
      position: absolute;
      top: calc(100% + 6px);
      left: 0;
      right: 0;
      z-index: 40;
      background: #fff;
      border: 1.5px solid #e2ddd8;
      border-radius: 14px;
      box-shadow: 0 18px 40px rgba(28, 19, 17, .16);
      overflow: hidden;
    }

    .pet-picker-search-wrap {
      padding: 9px 10px;
      border-bottom: 1px solid #f0ebe6;
      background: #fcfaf8;
    }

    .field input.pet-picker-search {
      height: 36px;
      padding: 0 11px;
      font-size: 11.5px;
      border-radius: 9px;
    }

    .pet-picker-list {
      max-height: 250px;
      overflow-y: auto;
      padding: 6px;
      display: flex;
      flex-direction: column;
      gap: 3px;
    }

    .pet-picker-item {
      width: 100%;
      padding: 7px 10px;
      border-radius: 10px;
      background: transparent;
      display: flex;
      align-items: center;
      gap: 10px;
      text-align: left;
      font-weight: 400;
      color: #1f1f1f;
      cursor: pointer;
      transition: background-color .14s ease;
    }

    .pet-picker-item:hover {
      background: #fff5f3;
    }

    .pet-picker-item.active {
      background: #ffe9e5;
    }

    .pet-picker-item-info {
      display: flex;
      flex-direction: column;
      min-width: 0;
      flex: 1;
    }

    .pet-picker-item-info strong {
      font-size: 12px;
      font-weight: 700;
      color: #1f1f1f;
    }

    .pet-picker-item-info small {
      font-size: 10px;
      color: #77706b;
      white-space: nowrap;
      overflow: hidden;
      text-overflow: ellipsis;
    }

    .pet-picker-check {
      color: var(--coral);
      font-size: 13px;
      font-weight: 700;
      opacity: 0;
      flex-shrink: 0;
    }

    .pet-picker-item.active .pet-picker-check {
      opacity: 1;
    }

    .pet-picker-empty {
      padding: 18px 12px;
      text-align: center;
      font-size: 11.5px;
      color: #87817c;
    }

    .pet-picker-error {
      display: block;
      margin-top: 6px;
      font-size: 11px;
      font-weight: 600;
      color: var(--coral);
    }

    .pet-picker-error[hidden],
    .pet-picker-menu[hidden],
    .pet-picker-empty[hidden] {
      display: none !important;
    }

    .options {
      display: grid;
      gap: 9px
    }

    .option {
      position: relative;
      display: flex;
      align-items: flex-start;
      gap: 11px;
      padding: 13px 14px;
      border: 1.5px solid #e2ddd8;
      border-radius: 13px;
      background: #fff;
      cursor: pointer
    }

    .option.active,
    .option:has(input:checked) {
      border-color: var(--coral);
      background: #fff6f4
    }

    .option.disabled,
    .option:has(input:disabled) {
      opacity: 0.45;
      background: #f5f3f1;
      border-color: #e6e2de;
      cursor: not-allowed;
      pointer-events: none;
    }

    .option input {
      position: absolute;
      opacity: 0
    }

    .mark {
      position: relative;
      flex: 0 0 16px;
      width: 16px;
      height: 16px;
      margin-top: 1px;
      border: 1.5px solid #bcb5af;
      background: #fff
    }

    .radio {
      border-radius: 50%;
      box-shadow: inset 0 0 0 4px #fff
    }

    .option.active .radio,
    .option:has(input:checked) .radio {
      border-color: var(--coral);
      background: var(--coral)
    }

    .check {
      border-radius: 4px
    }

    .option.active .check,
    .option:has(input:checked) .check {
      border-color: var(--coral);
      background: var(--coral)
    }

    .option.active .check:after,
    .option:has(input:checked) .check:after {
      content: "";
      position: absolute;
      left: 4px;
      top: 1px;
      width: 5px;
      height: 9px;
      border: solid #fff;
      border-width: 0 2px 2px 0;
      transform: rotate(45deg)
    }

    .option strong,
    .option small {
      display: block
    }

    .option strong {
      font-size: 11px
    }

    .option small {
      margin-top: 3px;
      color: #87817c;
      font-size: 9px
    }

    .actions {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
      margin-top: 28px;
      padding-top: 19px;
      border-top: 1px solid var(--line)
    }

    button {
      border: 0;
      font-family: Poppins, sans-serif;
      font-size: 10px;
      font-weight: 700;
      cursor: pointer
    }

    .primary {
      display: inline-flex;
      align-items: center;
      gap: 12px;
      min-height: 42px;
      padding: 0 20px;
      border-radius: 10px;
      background: var(--coral);
      color: #fff;
      box-shadow: 0 7px 17px rgba(197, 65, 54, .18)
    }

    .secondary {
      min-height: 40px;
      padding: 0 18px;
      border: 1px solid #d8d3ce;
      border-radius: 10px;
      background: #fff;
      color: #57514c
    }

    .text-button {
      background: none;
      color: #88817b;
      font-family: Poppins, sans-serif;
      font-size: 10px;
      font-weight: 700;
      text-decoration: none;
      cursor: pointer;
    }

    .text-button:hover {
      color: var(--coral);
    }

    .form-notice-banner {
      margin-bottom: 18px;
      padding: 12px 16px;
      border-radius: 12px;
      font-size: 11.5px;
      line-height: 1.55;
    }

    .form-notice-banner--warn {
      background: #fff7ed;
      border: 1px solid #fed7aa;
      color: #9a3412;
    }

    .form-notice-banner--error {
      background: #fef2f2;
      border: 1px solid #fecaca;
      color: #991b1b;
    }

    .form-notice-banner ul {
      margin: 4px 0 0;
      padding-left: 18px;
    }

    .field-check-error {
      display: block;
      margin-top: 6px;
      font-size: 11px;
      font-weight: 600;
      color: var(--coral);
    }

    .field-check-error[hidden] {
      display: none !important;
    }

    .process {
      display: flex;
      flex-direction: column;
      gap: 17px;
      color: #5e5955;
      font-size: 12px
    }

    .process-row {
      display: flex;
      gap: 13px
    }

    .process-row>b {
      display: grid;
      place-items: center;
      flex: 0 0 25px;
      height: 25px;
      border-radius: 50%;
      background: var(--soft);
      color: #d64f44
    }

    .process-row p {
      margin: 2px 0;
      line-height: 1.6
    }

    .process-row strong {
      display: block
    }

    .process aside {
      padding: 15px 17px;
      border-radius: 13px;
      background: #f8eee2
    }

    .summary {
      display: grid;
      gap: 10px
    }

    .summary>div {
      position: relative;
      padding: 14px 55px 14px 15px;
      border: 1px solid #ebddd1;
      border-radius: 13px;
      background: #fcf6ef
    }

    .summary small,
    .summary strong,
    .summary span {
      display: block
    }

    .summary small {
      color: #d45348;
      font-size: 8px;
      font-weight: 700;
      text-transform: uppercase
    }

    .summary strong {
      font-size: 12px
    }

    .summary span {
      margin-top: 2px;
      color: #7c756f;
      font-size: 10px
    }

    .summary form {
      position: absolute;
      top: 12px;
      right: 12px
    }

    .summary form button {
      background: none;
      color: #d45348
    }

    .declaration {
      display: flex;
      gap: 10px;
      margin-top: 18px;
      padding: 14px;
      border-radius: 12px;
      background: #f5eee6;
      color: #5c5651;
      font-size: 10px;
      line-height: 1.55
    }

    .declaration input {
      width: 15px;
      height: 15px;
      accent-color: var(--coral)
    }

    .confirmation {
      padding: 18px 0;
      text-align: center
    }

    .confirmation .tick {
      display: grid;
      place-items: center;
      width: 62px;
      height: 62px;
      margin: 0 auto 20px;
      border-radius: 50%;
      background: var(--coral);
      color: #fff;
      font-size: 30px;
      box-shadow: 0 0 0 8px var(--soft)
    }

    .confirmation p {
      color: var(--muted);
      font-size: 11px
    }

    .site-footer {
      margin-top: 22px;
      color: rgba(255, 255, 255, .92);
      font-size: 10px;
      font-style: italic;
      text-align: center
    }

    .site-footer small {
      display: block;
      margin-top: 5px;
      color: rgba(255, 255, 255, .65);
      font-style: normal
    }

    @media(max-width:600px) {
      .page {
        padding: 22px 12px
      }

      .card {
        padding: 25px 20px;
        border-radius: 20px
      }

      .word {
        font-size: 30px
      }

      .heading {
        align-items: center
      }

      .intro .actions {
        flex-direction: column-reverse;
        align-items: stretch
      }

      .intro .primary {
        justify-content: center
      }
    }
  </style>
  <style>
    .intro {
      text-align: left
    }

    .intro h1 {
      margin-top: 0;
      padding-bottom: 22px;
      border-bottom: 1px solid var(--line)
    }

    .process-row strong {
      display: inline
    }

    .process-undecided {
      padding-top: 8px
    }

    .process-undecided h2 {
      margin: 0 0 7px;
      font-size: 15px
    }

    .process-undecided p {
      margin: 0 0 8px;
      line-height: 1.65
    }

    .process-undecided a,
    .faq a {
      color: #2e2a27;
      font-weight: 700;
      text-decoration: underline;
      text-underline-offset: 3px;
      cursor: pointer;
      transition: color .18s ease
    }

    .process-undecided a:hover,
    .process-undecided a:focus-visible,
    .faq a:hover,
    .faq a:focus-visible {
      color: var(--coral)
    }

    .process aside {
      padding: 17px 0;
      border-block: 1px solid var(--line);
      border-radius: 0;
      background: transparent
    }

    .faq {
      margin: 0;
      color: var(--muted);
      font-size: 10px
    }

    .fields {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 20px 15px
    }

    .field {
      grid-column: 1/-1
    }

    .field-phone,
    .field-dob,
    .field-clinic,
    .field-clinic_location,
    .field-move_plans,
    .field-move_commitment,
    .field-date,
    .field-time,
    .field-date2,
    .field-time2,
    .field-date3,
    .field-time3 {
      grid-column: span 1
    }

    .field-income_source .options,
    .field-residence_type .options,
    .field-current_animals .options,
    .field-pet_stay .options,
    .field-outdoor_space .options,
    .field-daily_care .options {
      grid-template-columns: repeat(2, minmax(0, 1fr))
    }

    .field-household_count .options,
    .field-household_members .options,
    .field-financial_payer .options {
      grid-template-columns: repeat(4, minmax(0, 1fr))
    }

    .field-contact_preference .options,
    .field-platform .options {
      grid-template-columns: repeat(3, minmax(0, 1fr))
    }

    .field-home_photos input[type=file],
    .field-valid_id input[type=file] {
      min-height: 90px;
      padding: 32px 18px;
      text-align: center
    }

    .rating-table {
      overflow: hidden;
      border: 1px solid #e6e0da;
      border-radius: 11px
    }

    .rating-head,
    .rating-row {
      display: grid;
      grid-template-columns: minmax(250px, 1fr) repeat(5, 38px);
      align-items: center
    }

    .rating-head {
      padding: 8px 12px;
      background: #f7f3ef;
      color: var(--muted);
      font-size: 8px;
      font-weight: 700;
      text-transform: uppercase
    }

    .rating-head span:not(:first-child) {
      text-align: center
    }

    .rating-row {
      min-height: 56px;
      padding: 8px 12px;
      border-top: 1px solid #eee8e2
    }

    .rating-row>span strong,
    .rating-row>span small {
      display: block
    }

    .rating-row>span strong {
      font-size: 10px
    }

    .rating-row>span small {
      margin-top: 2px;
      color: #918a83;
      font-size: 8px
    }

    .rating-row label {
      display: grid;
      place-items: center;
      cursor: pointer
    }

    .rating-row input {
      position: absolute;
      opacity: 0
    }

    .rating-row label span {
      display: grid;
      place-items: center;
      width: 17px;
      height: 17px;
      border: 1px solid #bbb4ad;
      border-radius: 50%;
      color: transparent;
      font-size: 0
    }

    .rating-row label:has(input:checked) span {
      border-color: var(--coral);
      background: var(--coral);
      box-shadow: inset 0 0 0 4px white
    }

    .ref-id-line {
      margin: 10px 0 22px;
      color: #6b7280;
      font-size: 13px;
      font-weight: 500;
    }

    .ref-id-line strong {
      font-weight: 800;
      color: #111827;
      letter-spacing: 0.03em;
    }

    .milestones,
    .application-snapshot {
      margin-top: 18px;
      padding: 18px 22px;
      border: 1px solid #e7e1db;
      border-radius: 14px;
      background: #ffffff;
      text-align: left;
    }

    .milestones>small,
    .application-snapshot>small {
      display: block;
      margin-bottom: 14px;
      color: #9ca3af;
      font-size: 10px;
      font-weight: 700;
      letter-spacing: .08em;
      text-transform: uppercase;
    }

    .milestones {
      display: grid;
      grid-template-columns: repeat(4, 1fr);
      gap: 12px;
    }

    .milestones>small {
      grid-column: 1/-1;
    }

    .milestones .milestone-step {
      display: flex;
      flex-direction: column;
      gap: 5px;
      font-size: 11px;
    }

    .milestones .milestone-step strong {
      font-size: 11px;
      font-weight: 700;
      color: #1f2937;
      line-height: 1.3;
    }

    .milestones .milestone-step em {
      color: #9ca3af;
      font-style: normal;
      font-size: 10px;
    }

    .milestones .milestone-step>span {
      display: grid;
      place-items: center;
      width: 24px;
      height: 24px;
      margin-bottom: 4px;
      border-radius: 50%;
      background: #f3f0ec;
      color: #9ca3af;
      font-size: 11px;
      font-weight: 700;
    }

    .milestones .milestone-step>.done {
      background: var(--coral);
      color: white;
    }

    .milestones .milestone-step>.current {
      border: 1.5px solid var(--coral);
      background: white;
      color: var(--coral);
      font-size: 16px;
      line-height: 1;
    }

    .application-snapshot {
      display: flex;
      flex-wrap: wrap;
      justify-content: space-between;
      align-items: center;
      gap: 12px;
    }

    .application-snapshot>small {
      width: 100%;
      margin-bottom: 8px;
    }

    .application-snapshot .snapshot-col-pet strong {
      font-size: 16px;
      font-weight: 800;
      color: #111827;
    }

    .application-snapshot .snapshot-col-user {
      text-align: right;
    }

    .application-snapshot .snapshot-col-user strong {
      display: block;
      font-size: 13px;
      font-weight: 700;
      color: #111827;
    }

    .application-snapshot .snapshot-col-user span {
      display: block;
      margin-top: 3px;
      color: #6b7280;
      font-size: 11px;
    }

    .confirmation-notice {
      margin-top: 18px;
      padding: 14px 18px;
      border-left: 3.5px solid var(--coral);
      border-radius: 0 10px 10px 0;
      background: #fff5f4;
      color: #4b5563;
      font-size: 12px;
      line-height: 1.55;
      text-align: left;
    }

    .confirmation-actions {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
      margin-top: 24px;
      padding-top: 20px;
    }

    .confirmation-actions .primary-dashboard-btn {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 8px;
      text-decoration: none;
      background: var(--coral);
      color: #fff;
      font-weight: 700;
      font-size: 14px;
      padding: 13px 22px;
      border-radius: 12px;
      box-shadow: 0 4px 14px rgba(223, 89, 77, 0.28);
      transition: background 0.15s;
    }

    .confirmation-actions .primary-dashboard-btn:hover {
      background: var(--coral-dark);
    }

    .confirmation-actions .secondary-btn {
      background: #fff;
      color: #374151;
      border: 1px solid #d1d5db;
      font-weight: 600;
      font-size: 13px;
      padding: 12px 18px;
      border-radius: 12px;
      cursor: pointer;
      transition: all 0.15s;
    }

    .confirmation-actions .secondary-btn:hover {
      background: #f9fafb;
      border-color: #9ca3af;
      color: #111827;
    }

    @media(max-width:600px) {
      .fields {
        grid-template-columns: 1fr
      }

      .field-phone,
      .field-dob,
      .field-clinic,
      .field-clinic_location,
      .field-move_plans,
      .field-move_commitment,
      .field-date,
      .field-time,
      .field-date2,
      .field-time2,
      .field-date3,
      .field-time3 {
        grid-column: 1
      }

      .field-income_source .options,
      .field-residence_type .options,
      .field-current_animals .options,
      .field-pet_stay .options,
      .field-outdoor_space .options,
      .field-daily_care .options,
      .field-household_count .options,
      .field-household_members .options,
      .field-financial_payer .options,
      .field-contact_preference .options,
      .field-platform .options {
        grid-template-columns: 1fr
      }

      .rating-head,
      .rating-row {
        grid-template-columns: minmax(130px, 1fr) repeat(5, 28px);
        padding-inline: 8px
      }

      .milestones,
      .application-snapshot {
        grid-template-columns: 1fr 1fr
      }
    }
  </style>
</head>

<body>
  <div class="page">
    <header class="top">
      <a href="Html/index.html" class="brand-link text-button" style="text-decoration:none">
        <div class="brand">
          <div class="word"><span>AD</span><svg viewBox="0 0 40 40">
              <ellipse cx="9" cy="13" rx="4.5" ry="6.5" />
              <ellipse cx="20" cy="8" rx="4.5" ry="6.5" />
              <ellipse cx="31" cy="13" rx="4.5" ry="6.5" />
              <path d="M20 17c-7 0-12 6-12 12 0 5 4 8 8.5 6.5a11 11 0 0 1 7 0C28 37 32 34 32 29c0-6-5-12-12-12Z" />
            </svg><span>PTLY</span><b>♥</b></div><small>A home. A heart. A forever. <i>♥</i></small>
        </div>
      </a>
      <div class="status"><i></i> ONLINE <span>Asia/Manila (PHT)</span></div>
    </header>

    <main class="card">
      <?php if (!empty($activeAdoptionBlock)):
        $blockPet = trim((string)($activeAdoptionBlock['pet_name'] ?? ''));
        $blockRef = trim((string)($activeAdoptionBlock['reference_id'] ?? ''));
        $blockStatus = trim((string)($activeAdoptionBlock['status_label'] ?? 'Under Review'));
      ?>
        <div style="position:fixed;inset:0;z-index:9999;display:flex;align-items:center;justify-content:center;padding:20px;background:rgba(17,24,39,0.55);backdrop-filter:blur(4px);">
          <div style="width:100%;max-width:440px;background:#ffffff;border:1px solid #eae5e3;border-radius:24px;padding:30px 28px;box-shadow:0 24px 60px rgba(31,31,31,0.24);text-align:center;">
            <div style="width:58px;height:58px;margin:0 auto 14px;border-radius:9999px;background:#ffe1dd;color:#df594d;display:flex;align-items:center;justify-content:center;box-shadow:inset 0 2px 6px rgba(223,89,77,0.12);">
              <svg viewBox="0 0 24 24" width="28" height="28" fill="currentColor" aria-hidden="true">
                <circle cx="5.5" cy="8.5" r="2.1"></circle>
                <circle cx="18.5" cy="8.5" r="2.1"></circle>
                <circle cx="9.5" cy="4.8" r="2.1"></circle>
                <circle cx="14.5" cy="4.8" r="2.1"></circle>
                <path d="M5.8 14.2c0-3.3 2.8-5.7 6.2-5.7s6.2 2.4 6.2 5.7c0 2.4-1.9 4.3-6.2 4.3s-6.2-1.9-6.2-4.3z"></path>
              </svg>
            </div>
            <span style="display:inline-block;padding:4px 12px;border-radius:9999px;background:#fdf2f0;color:#df594d;border:1px solid #f6d2cf;font-size:10px;font-weight:700;letter-spacing:0.08em;text-transform:uppercase;margin-bottom:10px;">Active Adoption In Progress</span>
            <h1 style="margin:0 0 8px;font-size:21px;line-height:1.25;color:#1f1f1f;">You Already Made an Adoption</h1>
            <p style="margin:0 0 16px;font-size:13px;line-height:1.65;color:#4b5563;">
              <?php if ($blockPet !== ''): ?>
                You already submitted an adoption application for <strong style="color:#1f1f1f;"><?= e($blockPet) ?></strong>. While your current form is still under process, you cannot start another adoption until it has been accepted or rejected.
              <?php else: ?>
                You already have an adoption application currently under review. You cannot submit another adoption form until your current application has been accepted or rejected.
              <?php endif; ?>
            </p>
            <div style="background:#fdf6f5;border:1px solid #f6d2cf;border-radius:14px;padding:10px 14px;font-size:12px;color:#374151;line-height:1.6;margin-bottom:20px;">
              <?php if ($blockPet !== ''): ?>Pet: <strong><?= e($blockPet) ?></strong> &bull; <?php endif; ?>
              <?php if ($blockRef !== ''): ?>Ref: <strong><?= e($blockRef) ?></strong> &bull; <?php endif; ?>
              Status: <strong style="color:#df594d;"><?= e($blockStatus) ?></strong>
            </div>
            <div style="display:flex;gap:10px;justify-content:center;flex-wrap:wrap;">
              <a href="Dashboard_userProfile.php" style="flex:1;min-width:165px;display:inline-flex;align-items:center;justify-content:center;gap:6px;padding:11px 18px;border-radius:9999px;background:#df594d;color:#ffffff;font-size:13px;font-weight:700;text-decoration:none;box-shadow:0 6px 16px rgba(223,89,77,0.28);">View My Application &rarr;</a>
              <a href="Html/Browse_page.html" style="display:inline-flex;align-items:center;justify-content:center;padding:11px 20px;border-radius:9999px;background:#ffffff;color:#374151;border:1px solid #d1d5db;font-size:13px;font-weight:600;text-decoration:none;">Back to Browse Pets</a>
            </div>
          </div>
        </div>
      <?php elseif ($page === 0): ?>
        <?php if ($petUnavailableNotice !== ''): ?>
          <div class="form-notice-banner form-notice-banner--warn" role="alert"><?= e($petUnavailableNotice) ?></div>
        <?php endif; ?>
        <section class="intro">
          <h1>Bring Love Home: Adoption Application</h1>
          <div class="intro-copy">
            <p>Every rescue in our care has a story. Some were abandoned, some hurt, and many have never known what it
              feels like to be truly loved. By opening this form, you are already becoming part of their journey to
              healing.</p>
            <p>At Adoptly, we believe that you can’t buy love, but you can rescue it. Adoption is more than just giving a
              rescue a home. It’s giving them a second chance at life—the chance to sleep without fear, to eat without
              wondering where the next meal will come from, and to finally feel that they belong.</p>
            <p>Your answers here will help us make sure that each rescue finds not just any home, but the right one. One
              filled with patience, compassion, and the promise of forever.</p>
            <p>Thank you for choosing adoption and for believing that every animal deserves love.</p><strong>Ready to
              bring love home?</strong>
          </div>
          <form method="post" class="actions"><input type="hidden" name="page" value="0"><a href="Html/Browse_page.html"
              class="text-button">Cancel &amp; return to shelter catalog</a><button class="primary" name="action"
              value="next">Start Here →</button></form>
        </section>
      <?php elseif ($page === 1): ?>
        <section>
          <div class="heading">
            <h1>Adoption Process</h1>
          </div>
          <div class="process">
            <div class="process-row">
              <p><strong>Step 1: Fill out this form</strong> and wait to be contacted by our team. Please give us at least
                one week to complete the initial screening.</p>
            </div>
            <div class="process-row">
              <p><strong>Step 2: Virtual interview</strong> with one of our adoption specialists.</p>
            </div>
            <div class="process-row">
              <p><strong>Step 3: Once approved</strong>, visit our shelter, settle the adoption fee of ₱1,000 per
                rescue, and welcome love home through your chosen rescue.</p>
            </div>
            <aside><strong>Important reminders:</strong>
              <p>Our partner shelters are located across Metro Manila (Quezon City, Makati, Manila, and BGC), Bulacan,
                and Bacolod. Adopters must be willing to travel to meet and pick up their chosen rescue.</p>
              <p>In some cases, adopters may also pick up their rescue during scheduled adoption events.</p>
              <p>The ₱1,000 adoption fee supports rehabilitation and shelter upkeep while ensuring adopters are ready
                to meet their new family member’s lifelong needs.</p>
            </aside>
            <p class="faq">For more details, please check our <a href="Html/Adoption_process.html#faq">FAQs</a>.</p>
          </div>
          <form method="post" class="actions"><input type="hidden" name="page" value="1"><button class="secondary"
              name="action" value="back" formnovalidate>Back</button><button class="primary" name="action"
              value="next">Begin Application →</button></form>
        </section>
      <?php elseif ($page >= 2 && $page <= 10): $section = $sections[$page - 2]; ?>
        <?php if ($petUnavailableNotice !== ''): ?>
          <div class="form-notice-banner form-notice-banner--warn" role="alert"><?= e($petUnavailableNotice) ?></div>
        <?php endif; ?>
        <?php if ($formErrors !== []): ?>
          <div class="form-notice-banner form-notice-banner--error" role="alert">
            <strong>Please review the following before continuing:</strong>
            <ul><?php foreach ($formErrors as $fe): ?><li><?= e($fe) ?></li><?php endforeach; ?></ul>
          </div>
        <?php endif; ?>
        <form method="post" enctype="multipart/form-data">
          <input type="hidden" name="page" value="<?= $page ?>">
          <div class="heading">
            <div>
              <div class="badge">Step <?= $page - 1 ?> of <?= count($sections) ?></div>
              <h1><?= e($section['title']) ?></h1>
              <p class="description"><?= e($section['description']) ?></p>
            </div>
          </div>
          <div class="fields">
            <?php foreach ($section['fields'] as $field):
              [$key, $label, $type] = $field;
              $options = $field[3] ?? null;
              $placeholder = $field[4] ?? '';
              $optional = $field[5] ?? false; ?>
              <?php if ($type === 'rating'): ?>
                <fieldset class="field field-<?= e($key) ?> rating-field">
                  <legend><?= e($label) ?> <em>*</em></legend>
                  <div class="rating-table">
                    <div class="rating-head"><span>Capability &
                        commitment</span><?php for ($rating = 1; $rating <= 5; $rating++): ?><span><?= $rating ?></span><?php endfor; ?>
                    </div>
                    <?php foreach ($options as $option): ?>
                      <div class="rating-row">
                        <span><strong><?= e($option[1]) ?></strong><small><?= e($option[2] ?? '') ?></small></span>
                        <?php for ($rating = 1; $rating <= 5; $rating++):
                          $ratingKey = $key . '-' . $option[0]; ?><label><input
                              type="radio" name="<?= e($ratingKey) ?>" value="<?= $rating ?>"
                              <?= answer($ratingKey) === (string) $rating ? 'checked' : '' ?>
                              required><span><?= $rating ?></span></label><?php endfor; ?>
                      </div><?php endforeach; ?>
                  </div>
                </fieldset>
              <?php elseif ($type === 'cards' || $type === 'checks'):
                $exclusiveList = ($type === 'checks' && !empty($exclusiveCheckOptions[$key])) ? $exclusiveCheckOptions[$key] : [];
                $hasActiveExclusive = false;
                foreach ($exclusiveList as $exVal) {
                  if (selected($key, $exVal)) {
                    $hasActiveExclusive = true;
                    break;
                  }
                }
                ?>
                <fieldset class="field field-<?= e($key) ?>"<?= !empty($exclusiveList) ? ' data-exclusive="' . e(implode(',', $exclusiveList)) . '"' : '' ?><?= ($type === 'checks' && !$optional) ? ' data-required-checks="1"' : '' ?>>
                  <legend><?= e($label) ?>       <?php if (!$optional): ?><em>*</em><?php endif; ?></legend>
                  <div class="options">
                    <?php foreach ($options as $option):
                      $isExclusiveOpt = in_array($option[0], $exclusiveList, true);
                      $isDisabled = $hasActiveExclusive && !$isExclusiveOpt;
                      $active = selected($key, $option[0]) && !$isDisabled; ?>
                      <label class="option <?= $active ? 'active' : '' ?><?= $isDisabled ? ' disabled' : '' ?>"><input
                          type="<?= $type === 'cards' ? 'radio' : 'checkbox' ?>"
                          name="<?= e($key) ?><?= $type === 'checks' ? '[]' : '' ?>" value="<?= e($option[0]) ?>" <?= $active ? 'checked' : '' ?>         <?= $isDisabled ? 'disabled' : '' ?>         <?= !$optional && $type === 'cards' ? 'required' : '' ?>><span
                          class="mark <?= $type === 'cards' ? 'radio' : 'check' ?>"></span><span><strong><?= e($option[1]) ?></strong><?php if (!empty($option[2])): ?><small><?= e($option[2]) ?></small><?php endif; ?></span></label>
                    <?php endforeach; ?>
                  </div>
                  <?php if ($type === 'checks' && !$optional): ?>
                    <small class="field-check-error" hidden>Please select at least one option.</small>
                  <?php endif; ?>
                </fieldset>
              <?php elseif ($type === 'pet_picker'):
                $selectedIntent = strtolower(trim((string)answer('intent')));
                $selectedPetVal = trim((string)answer('target_pet'));
                $filteredPets = array_values(array_filter($adoptableCatalog, static function (array $p) use ($selectedIntent): bool {
                  return $selectedIntent === '' || $p['intent'] === $selectedIntent;
                }));
                $selectedPetObj = ($selectedPetVal !== '') ? ($allPetsByName[strtolower($selectedPetVal)] ?? null) : null;
                if ($selectedPetObj === null || !empty($selectedPetObj['adopted']) || !empty($selectedPetObj['draft'])) {
                  $selectedPetObj = null;
                  $selectedPetVal = '';
                } elseif ($selectedIntent !== '' && $selectedPetObj['intent'] !== $selectedIntent) {
                  $selectedPetObj = null;
                  $selectedPetVal = '';
                }
                $intentNoun = match ($selectedIntent) {
                  'dog' => 'dog',
                  'cat' => 'cat',
                  'other' => 'rabbit, bird, or small pet',
                  default => 'pet',
                };
              ?>
                <div class="field field-<?= e($key) ?>">
                  <span><?= e($label) ?> <?php if (!$optional): ?><em>*</em><?php endif; ?></span>
                  <div class="pet-picker" id="petPicker">
                    <input type="hidden" name="<?= e($key) ?>" id="targetPetInput" value="<?= e($selectedPetVal) ?>" data-required="<?= !$optional ? '1' : '0' ?>">
                    <button type="button" class="pet-picker-trigger" id="petPickerTrigger" aria-haspopup="listbox" aria-expanded="false">
                      <span class="pet-picker-selected" id="petPickerSelected">
                        <?php if ($selectedPetObj !== null): ?>
                          <span class="pet-thumb-zoom-wrap" title="Click to view" data-zoom-src="<?= e($selectedPetObj['img']) ?>" data-zoom-name="<?= e($selectedPetObj['name']) ?>" data-zoom-meta="<?= e($selectedPetObj['type'] . ' · ' . $selectedPetObj['breed']) ?>">
                            <img class="pet-thumb" src="<?= e($selectedPetObj['img']) ?>" alt="<?= e($selectedPetObj['name']) ?>">
                            <span class="pet-thumb-hover-tip" aria-hidden="true">Click to view</span>
                          </span>
                          <span class="pet-picker-text">
                            <strong><?= e($selectedPetObj['name']) ?></strong>
                            <small><?= e($selectedPetObj['type'] . ' · ' . $selectedPetObj['breed']) ?></small>
                          </span>
                        <?php elseif ($selectedPetVal !== ''): ?>
                          <span class="pet-thumb-placeholder" aria-hidden="true">🐾</span>
                          <span class="pet-picker-text">
                            <strong><?= e($selectedPetVal) ?></strong>
                            <small>Selected pet</small>
                          </span>
                        <?php else: ?>
                          <span class="pet-thumb-placeholder" aria-hidden="true">
                            <svg viewBox="0 0 24 24" width="17" height="17" fill="currentColor"><circle cx="5.5" cy="8.5" r="2.1"></circle><circle cx="18.5" cy="8.5" r="2.1"></circle><circle cx="9.5" cy="4.8" r="2.1"></circle><circle cx="14.5" cy="4.8" r="2.1"></circle><path d="M5.8 14.2c0-3.3 2.8-5.7 6.2-5.7s6.2 2.4 6.2 5.7c0 2.4-1.9 4.3-6.2 4.3s-6.2-1.9-6.2-4.3z"></path></svg>
                          </span>
                          <span class="pet-picker-placeholder">Choose a <?= e($intentNoun) ?> to adopt...</span>
                        <?php endif; ?>
                      </span>
                      <svg class="pet-picker-chevron" width="16" height="16" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path fill-rule="evenodd" d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z" clip-rule="evenodd" />
                      </svg>
                    </button>
                    <div class="pet-picker-menu" id="petPickerMenu" hidden>
                      <div class="pet-picker-search-wrap">
                        <input type="text" class="pet-picker-search" id="petPickerSearch" placeholder="Search <?= e($intentNoun) ?>s by name or breed..." autocomplete="off">
                      </div>
                      <div class="pet-picker-list" id="petPickerList" role="listbox">
                        <?php foreach ($filteredPets as $fp):
                          $isPetActive = ($selectedPetVal !== '' && strcasecmp($fp['name'], $selectedPetVal) === 0);
                          $fpMeta = $fp['type'] . ' · ' . $fp['breed'] . ($fp['location'] !== '' ? ' · ' . $fp['location'] : '');
                        ?>
                          <button type="button"
                            class="pet-picker-item<?= $isPetActive ? ' active' : '' ?>"
                            role="option"
                            aria-selected="<?= $isPetActive ? 'true' : 'false' ?>"
                            data-name="<?= e($fp['name']) ?>"
                            data-type="<?= e($fp['type']) ?>"
                            data-breed="<?= e($fp['breed']) ?>"
                            data-img="<?= e($fp['img']) ?>"
                            data-search="<?= e(strtolower($fp['name'] . ' ' . $fp['breed'] . ' ' . $fp['type'] . ' ' . $fp['location'])) ?>">
                            <span class="pet-thumb-zoom-wrap" title="Click to view" data-zoom-src="<?= e($fp['img']) ?>" data-zoom-name="<?= e($fp['name']) ?>" data-zoom-meta="<?= e($fp['type'] . ' · ' . $fp['breed']) ?>">
                              <img class="pet-thumb" src="<?= e($fp['img']) ?>" alt="<?= e($fp['name']) ?>" loading="lazy" decoding="async">
                              <span class="pet-thumb-hover-tip" aria-hidden="true">Click to view</span>
                            </span>
                            <span class="pet-picker-item-info">
                              <strong><?= e($fp['name']) ?></strong>
                              <small><?= e($fpMeta) ?></small>
                            </span>
                            <span class="pet-picker-check" aria-hidden="true">✓</span>
                          </button>
                        <?php endforeach; ?>
                        <div class="pet-picker-empty" id="petPickerEmpty" <?= !empty($filteredPets) ? 'hidden' : '' ?>>No matching pets available in this category.</div>
                      </div>
                    </div>
                  </div>
                  <small class="pet-picker-error" id="petPickerError" hidden>Please select the pet you want to adopt.</small>
                </div>
              <?php else:
                $isOtherIncomeField = ($key === 'income_source_other');
                $isOtherIncomeActive = $isOtherIncomeField && selected('income_source', 'other');
              ?>
                <label class="field field-<?= e($key) ?>"<?= ($isOtherIncomeField && !$isOtherIncomeActive) ? ' hidden' : '' ?>><span><?= e($label) ?>
                    <?php if (!$optional || $isOtherIncomeField): ?><em>*</em><?php endif; ?></span>
                  <?php if ($type === 'select'): ?><select name="<?= e($key) ?>" <?= !$optional ? 'required' : '' ?>>
                      <option value="" disabled <?= answer($key) === '' ? 'selected' : '' ?>>Select an option</option>
                      <?php foreach ($options as $option): ?>
                        <option value="<?= e($option[0]) ?>" <?= selected($key, $option[0]) ? 'selected' : '' ?>>
                          <?= e($option[1]) ?></option><?php endforeach; ?>
                    </select>
                  <?php elseif ($type === 'textarea'): ?><textarea name="<?= e($key) ?>" rows="3"
                      placeholder="<?= e($placeholder) ?>" <?= !$optional ? 'required' : '' ?>><?= e(answer($key)) ?></textarea>
                  <?php elseif ($type === 'file'): ?><input type="file" name="<?= ($key === 'home_photos') ? 'home_photos[]' : e($key) ?>" accept="image/*,.pdf"
                      <?= $key === 'home_photos' ? 'multiple' : '' ?> <?= empty($files[$key]) ? 'required' : '' ?>><?php if (!empty($files[$key])): ?><small>Uploaded: <?= e(is_array($files[$key]) ? implode(', ', $files[$key]) : $files[$key]) ?></small><?php endif; ?>
                  <?php else: ?><input type="<?= e($type) ?>" name="<?= e($key) ?>" value="<?= e(answer($key)) ?>"
                      placeholder="<?= e($placeholder) ?>"<?= $key === 'dob' ? ' min="1900-01-01" max="' . e($maxDob) . '"' : '' ?> <?= ($isOtherIncomeField ? ($isOtherIncomeActive ? 'required' : 'disabled') : (!$optional ? 'required' : '')) ?>><?php endif; ?>
                </label>
              <?php endif; ?>
            <?php endforeach; ?>
          </div>
          <div class="actions"><button class="secondary" name="action" value="back" formnovalidate>Back</button><button
              class="primary" name="action" value="next">Next →</button></div>
        </form>
      <?php elseif ($page === 11): ?>
        <section>
          <div class="heading">
            <div>
              <div class="badge">Final Review</div>
              <h1>Review Your Application Summary</h1>
              <p class="description">Please review all your provided details carefully before submitting. You can jump
                back to edit any section if changes are needed.</p>
            </div>
          </div>
          <?php if ($formErrors !== []): ?>
            <div class="form-notice-banner form-notice-banner--error" role="alert">
              <strong>Please complete the following required details before submitting:</strong>
              <ul><?php foreach ($formErrors as $fe): ?><li><?= e($fe) ?></li><?php endforeach; ?></ul>
            </div>
          <?php endif; ?>
          <?php if (empty($_SESSION['loggedInUser'])): ?>
            <div style="background:#fff3cd;color:#856404;padding:12px 16px;border-radius:10px;margin-bottom:16px;font-size:12px;border:1px solid #ffeeba;">
              <strong>Notice:</strong> You are not currently signed in. To submit this application and track its progress, please <a href="php/sign_in.php" style="color:#df594d;font-weight:700;text-decoration:underline;">Sign In</a> or <a href="php/log_in.php" style="color:#df594d;font-weight:700;text-decoration:underline;">Log In</a>.
            </div>
          <?php endif; ?>
          <?php
            $homePhotosDisplay = 'No files uploaded';
            if (!empty($files['home_photos'])) {
              $homePhotosDisplay = is_array($files['home_photos'])
                ? implode(', ', $files['home_photos'])
                : (string)$files['home_photos'];
            }
          ?>
          <div class="summary">
            <?php foreach ([
              ['Adoption Intent', labelFor('intent', $sections), 'Step 1 — Companion category', 2],
              ['Personal Information', answer('full_name'), answer('email') . ' · ' . answer('phone'), 3],
              ['Chosen Pet & Motivation', labelFor('target_pet', $sections), labelFor('shelter', $sections), 4],
              ['Household Information', labelFor('residence_type', $sections), labelFor('household_members', $sections), 5],
              ['Animal Care & Experience', labelFor('care_experience', $sections), answer('clinic'), 6],
              ['Home Environment & Photos', labelFor('move_plans', $sections), $homePhotosDisplay, 7],
              ['Health & Vaccination', labelFor('vaccination', $sections), labelFor('altered', $sections), 8],
              ['Adoption Commitment and Readiness', labelFor('daily_care', $sections), 'Kapon: ' . (labelFor('kapon', $sections) ?: 'Not specified'), 9],
              ['Proposed Virtual Interview', trim(answer('date') . ' ' . answer('time')), labelFor('platform', $sections), 10],
            ] as $item): ?>
              <div>
                <small><?= e($item[0]) ?></small><strong><?= e($item[1] ?: 'Not specified') ?></strong><span><?= e($item[2]) ?></span>
                <form method="post"><input type="hidden" name="page" value="11"><input type="hidden" name="target"
                    value="<?= $item[3] ?>"><button name="action" value="goto">Edit</button></form>
              </div><?php endforeach; ?>
          </div>
          <form method="post"><input type="hidden" name="page" value="11"><label class="declaration"><input
                type="checkbox" name="declaration" value="yes" required><span>I certify that all information provided is
                true, complete, and accurate. I agree to Adoptly’s screening process, welfare standards, mandatory kapon
                policy, and zero commercial breeding terms.</span></label>
            <div class="actions"><button class="secondary" name="action" value="back" formnovalidate>Back</button><button
                class="primary" name="action" value="next">Submit Application →</button></div>
          </form>
        </section>
      <?php else: ?>
        <?php
          $receiptRef = trim((string)($_SESSION['current_app_ref'] ?? ''));
          if ($receiptRef === '' && $loggedInUser !== '' && function_exists('db_get_user_application')) {
            $latestSubmittedApp = db_get_user_application($loggedInUser);
            $receiptRef = trim((string)($latestSubmittedApp['reference_id'] ?? ''));
          }
          $snapPet = trim((string)answer('target_pet'));
          if ($snapPet === '') {
            $snapPet = trim((string)($_SESSION['target_pet'] ?? ''));
          }
          if ($snapPet === '') {
            $snapPet = 'Selected Rescue Pet';
          }
          $snapName = trim((string)answer('full_name'));
          if ($snapName === '') {
            $snapName = trim((string)($_SESSION['full_name'] ?? ''));
          }
          if ($snapName === '') {
            $snapName = trim((string)($_SESSION['loggedInUser'] ?? 'Applicant'));
          }
          $snapEmail = trim((string)($_SESSION['loggedInUser'] ?? answer('email')));
        ?>
        <section class="confirmation">
          <div class="tick">✓</div>
          <h1>Thank You! Your Application Has Been Received</h1>
          <p>We’re thrilled you’ve taken the first step toward giving a rescue pet their forever home. Our adoption review
            specialists are already screening your responses.</p>
          <p class="ref-id-line">Reference ID: <strong><?= e($receiptRef !== '' ? $receiptRef : 'Pending Assignment') ?></strong></p>
          <div class="milestones">
            <small>Application milestones & timeline</small>
            <div class="milestone-step">
              <span class="done">✓</span>
              <strong>1. Submitted</strong>
              <em>Today</em>
            </div>
            <div class="milestone-step">
              <span class="current">•</span>
              <strong>2. Screening & Review</strong>
              <em>Est. 24–48 hours</em>
            </div>
            <div class="milestone-step">
              <span>3</span>
              <strong>3. Virtual Interview</strong>
              <em>Date pending</em>
            </div>
            <div class="milestone-step">
              <span>4</span>
              <strong>4. Meet & Handover</strong>
              <em>Final approval</em>
            </div>
          </div>
          <div class="application-snapshot">
            <small>Application snapshot</small>
            <div class="snapshot-col-pet">
              <strong><?= e($snapPet) ?></strong>
            </div>
            <div class="snapshot-col-user">
              <strong><?= e($snapName) ?></strong>
              <span><?= e($snapEmail) ?></span>
            </div>
          </div>
          <div class="confirmation-notice">
            <strong>Confirmation sent:</strong> A verification link, application copy, and
            initial screening checklist have been emailed to you.
          </div>
          <div class="confirmation-actions">
            <a class="primary-dashboard-btn" href="Dashboard_userProfile.php">
              <span>Go to Application Dashboard</span>
              <span>→</span>
            </a>
            <a class="secondary-btn" href="Dashboard_applicationReview.php" style="text-decoration:none;display:inline-flex;align-items:center;justify-content:center;">Review Answers</a>
            <a class="secondary-btn" href="Dashboard_userProfile.php" style="text-decoration:none;display:inline-flex;align-items:center;justify-content:center;">View Application Tracker</a>
          </div>
        </section>
      <?php endif; ?>
    </main>
    <footer class="site-footer">“A small act of love can change <strong>two</strong> lives.”<small>Adoptly • Connecting
        pets to loving homes and hearts.</small></footer>
  </div>
  <div class="pet-zoom-modal" id="petZoomModal" role="dialog" aria-modal="true" aria-labelledby="petZoomName" hidden>
    <div class="pet-zoom-card">
      <button type="button" class="pet-zoom-close" id="petZoomClose" aria-label="Close zoomed pet photo">&times;</button>
      <img class="pet-zoom-img" id="petZoomImg" src="" alt="">
      <div class="pet-zoom-caption">
        <div class="pet-zoom-caption-info">
          <strong id="petZoomName"></strong>
          <small id="petZoomMeta"></small>
        </div>
        <button type="button" class="pet-zoom-select-btn" id="petZoomSelectBtn" hidden>Select Pet</button>
      </div>
    </div>
  </div>
  <script src="Js/lazy-load.js" async></script>
  <script>
    document.addEventListener('DOMContentLoaded', function () {
      function syncExclusiveGroup(fieldset, changedInput) {
        var raw = (fieldset.getAttribute('data-exclusive') || '').trim();
        if (!raw) return;
        var exclusiveValues = raw.split(',').map(function (v) { return v.trim(); }).filter(Boolean);
        var checkboxes = Array.prototype.slice.call(fieldset.querySelectorAll('input[type="checkbox"]'));

        var activeExclusive = null;
        for (var i = 0; i < checkboxes.length; i++) {
          if (exclusiveValues.indexOf(checkboxes[i].value) !== -1 && checkboxes[i].checked) {
            activeExclusive = checkboxes[i];
            break;
          }
        }

        if (changedInput && exclusiveValues.indexOf(changedInput.value) === -1 && changedInput.checked) {
          checkboxes.forEach(function (cb) {
            if (exclusiveValues.indexOf(cb.value) !== -1) {
              cb.checked = false;
            }
          });
          activeExclusive = null;
        }

        checkboxes.forEach(function (cb) {
          var label = cb.closest('.option');
          if (activeExclusive) {
            if (cb === activeExclusive) {
              cb.disabled = false;
              if (label) {
                label.classList.add('active');
                label.classList.remove('disabled');
              }
            } else {
              cb.checked = false;
              cb.disabled = true;
              if (label) {
                label.classList.remove('active');
                label.classList.add('disabled');
              }
            }
          } else {
            cb.disabled = false;
            if (label) {
              label.classList.toggle('active', cb.checked);
              label.classList.remove('disabled');
            }
          }
        });
      }

      document.querySelectorAll('fieldset[data-exclusive]').forEach(function (fieldset) {
        syncExclusiveGroup(fieldset, null);
        fieldset.addEventListener('change', function (e) {
          if (e.target && e.target.matches('input[type="checkbox"]')) {
            syncExclusiveGroup(fieldset, e.target);
          }
        });
      });

      var incomeSourceFieldset = document.querySelector('fieldset.field-income_source');
      var otherIncomeField = document.querySelector('.field-income_source_other');
      var otherIncomeInput = otherIncomeField ? otherIncomeField.querySelector('input[name="income_source_other"]') : null;

      function syncOtherIncomeField(shouldFocus) {
        if (!incomeSourceFieldset || !otherIncomeField || !otherIncomeInput) return;
        var otherCb = incomeSourceFieldset.querySelector('input[type="checkbox"][value="other"]');
        var show = Boolean(otherCb && otherCb.checked);
        otherIncomeField.hidden = !show;
        otherIncomeInput.disabled = !show;
        otherIncomeInput.required = show;
        if (show && shouldFocus) {
          setTimeout(function () { otherIncomeInput.focus(); }, 20);
        }
      }

      if (incomeSourceFieldset && otherIncomeField && otherIncomeInput) {
        syncOtherIncomeField(false);
        incomeSourceFieldset.addEventListener('change', function (e) {
          if (e.target && e.target.matches('input[type="checkbox"]')) {
            syncOtherIncomeField(e.target.value === 'other' && e.target.checked);
          }
        });
      }

      document.querySelectorAll('fieldset.field:not([data-exclusive]) .options').forEach(function (group) {
        group.addEventListener('change', function (e) {
          if (!e.target) return;
          if (e.target.type === 'checkbox') {
            var lbl = e.target.closest('.option');
            if (lbl) lbl.classList.toggle('active', e.target.checked);
          } else if (e.target.type === 'radio') {
            group.querySelectorAll('.option').forEach(function (el) { el.classList.remove('active'); });
            var activeLbl = e.target.closest('.option');
            if (activeLbl && e.target.checked) activeLbl.classList.add('active');
          }
        });
      });

      var petPicker = document.getElementById('petPicker');
      if (petPicker) {
        var trigger = document.getElementById('petPickerTrigger');
        var menu = document.getElementById('petPickerMenu');
        var hiddenInput = document.getElementById('targetPetInput');
        var selectedBox = document.getElementById('petPickerSelected');
        var searchInput = document.getElementById('petPickerSearch');
        var emptyMsg = document.getElementById('petPickerEmpty');
        var errorMsg = document.getElementById('petPickerError');
        var items = Array.prototype.slice.call(petPicker.querySelectorAll('.pet-picker-item'));
        var formEl = petPicker.closest('form');

        function setPickerOpen(open) {
          petPicker.classList.toggle('is-open', open);
          if (menu) menu.hidden = !open;
          if (trigger) trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
          if (open && searchInput) {
            setTimeout(function () { searchInput.focus(); }, 10);
          }
        }

        function filterPickerItems() {
          if (!searchInput) return;
          var q = searchInput.value.toLowerCase().trim();
          var visible = 0;
          items.forEach(function (item) {
            var hay = item.getAttribute('data-search') || '';
            var show = !q || hay.indexOf(q) !== -1;
            item.hidden = !show;
            item.style.display = show ? 'flex' : 'none';
            if (show) visible++;
          });
          if (emptyMsg) emptyMsg.hidden = visible > 0;
        }

        function selectPetItem(item) {
          var name = item.getAttribute('data-name') || '';
          var type = item.getAttribute('data-type') || '';
          var breed = item.getAttribute('data-breed') || '';
          var imgSrc = item.getAttribute('data-img') || '';

          if (hiddenInput) hiddenInput.value = name;
          items.forEach(function (it) {
            var match = it === item;
            it.classList.toggle('active', match);
            it.setAttribute('aria-selected', match ? 'true' : 'false');
          });

          if (selectedBox) {
            selectedBox.innerHTML = '';
            var zoomWrap = document.createElement('span');
            zoomWrap.className = 'pet-thumb-zoom-wrap';
            zoomWrap.title = 'Click to view';
            zoomWrap.setAttribute('data-zoom-src', imgSrc);
            zoomWrap.setAttribute('data-zoom-name', name);
            zoomWrap.setAttribute('data-zoom-meta', [type, breed].filter(Boolean).join(' · '));

            var thumb = document.createElement('img');
            thumb.className = 'pet-thumb';
            thumb.src = imgSrc;
            thumb.alt = name;

            var hoverTip = document.createElement('span');
            hoverTip.className = 'pet-thumb-hover-tip';
            hoverTip.setAttribute('aria-hidden', 'true');
            hoverTip.textContent = 'Click to view';

            zoomWrap.appendChild(thumb);
            zoomWrap.appendChild(hoverTip);

            var textWrap = document.createElement('span');
            textWrap.className = 'pet-picker-text';
            var strong = document.createElement('strong');
            strong.textContent = name;
            var small = document.createElement('small');
            small.textContent = [type, breed].filter(Boolean).join(' · ');
            textWrap.appendChild(strong);
            textWrap.appendChild(small);

            selectedBox.appendChild(zoomWrap);
            selectedBox.appendChild(textWrap);
          }

          petPicker.classList.remove('has-error');
          if (errorMsg) errorMsg.hidden = true;
          setPickerOpen(false);
        }

        var zoomModal = document.getElementById('petZoomModal');
        var zoomImg = document.getElementById('petZoomImg');
        var zoomName = document.getElementById('petZoomName');
        var zoomMeta = document.getElementById('petZoomMeta');
        var zoomCloseBtn = document.getElementById('petZoomClose');
        var zoomSelectBtn = document.getElementById('petZoomSelectBtn');
        var activeZoomPickerItem = null;

        function openPetZoomModal(src, name, meta, sourceItem) {
          if (!zoomModal || !zoomImg) return;
          zoomImg.src = src || '';
          zoomImg.alt = name || 'Pet preview';
          if (zoomName) zoomName.textContent = name || '';
          if (zoomMeta) zoomMeta.textContent = meta || '';
          activeZoomPickerItem = sourceItem || null;
          if (zoomSelectBtn) {
            var alreadySelected = hiddenInput && name && hiddenInput.value.trim().toLowerCase() === name.trim().toLowerCase();
            zoomSelectBtn.hidden = !(activeZoomPickerItem && !alreadySelected);
          }
          zoomModal.hidden = false;
          requestAnimationFrame(function () {
            zoomModal.classList.add('is-open');
          });
          if (zoomCloseBtn) zoomCloseBtn.focus();
        }

        function closePetZoomModal() {
          if (!zoomModal || zoomModal.hidden) return;
          zoomModal.classList.remove('is-open');
          setTimeout(function () {
            if (!zoomModal.classList.contains('is-open')) {
              zoomModal.hidden = true;
            }
          }, 220);
        }

        if (zoomCloseBtn) {
          zoomCloseBtn.addEventListener('click', closePetZoomModal);
        }
        if (zoomModal) {
          zoomModal.addEventListener('click', function (e) {
            if (e.target === zoomModal) closePetZoomModal();
          });
        }
        if (zoomSelectBtn) {
          zoomSelectBtn.addEventListener('click', function () {
            if (activeZoomPickerItem) {
              selectPetItem(activeZoomPickerItem);
            }
            closePetZoomModal();
          });
        }

        petPicker.addEventListener('click', function (e) {
          var wrap = e.target.closest('.pet-thumb-zoom-wrap');
          if (!wrap) return;
          e.preventDefault();
          e.stopPropagation();
          var src = wrap.getAttribute('data-zoom-src') || '';
          var name = wrap.getAttribute('data-zoom-name') || '';
          var meta = wrap.getAttribute('data-zoom-meta') || '';
          var rowItem = wrap.closest('.pet-picker-item');
          openPetZoomModal(src, name, meta, rowItem);
        }, true);

        if (trigger) {
          trigger.addEventListener('click', function () {
            setPickerOpen(Boolean(menu && menu.hidden));
          });
        }

        if (searchInput) {
          searchInput.addEventListener('input', filterPickerItems);
          searchInput.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
              setPickerOpen(false);
              if (trigger) trigger.focus();
            }
          });
        }

        items.forEach(function (item) {
          item.addEventListener('click', function () {
            selectPetItem(item);
          });
        });

        document.addEventListener('click', function (e) {
          if (zoomModal && !zoomModal.hidden && zoomModal.contains(e.target)) {
            return;
          }
          if (!petPicker.contains(e.target)) {
            setPickerOpen(false);
          }
        });

        document.addEventListener('keydown', function (e) {
          if (e.key === 'Escape') {
            if (zoomModal && !zoomModal.hidden) {
              closePetZoomModal();
              return;
            }
            if (petPicker.classList.contains('is-open')) {
              setPickerOpen(false);
            }
          }
        });

        if (formEl && hiddenInput && hiddenInput.getAttribute('data-required') === '1') {
          formEl.addEventListener('submit', function (e) {
            var submitter = e.submitter || document.activeElement;
            if (submitter && submitter.getAttribute('value') === 'back') return;
            if (!hiddenInput.value.trim()) {
              e.preventDefault();
              petPicker.classList.add('has-error');
              if (errorMsg) errorMsg.hidden = false;
              setPickerOpen(true);
              petPicker.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
          });
        }
      }

      // Client-side validation for required checkbox groups (income_source, current_animals, outdoor_space, pet_stay)
      var stepForm = document.querySelector('form[enctype="multipart/form-data"]');
      if (stepForm) {
        var reqCheckGroups = Array.prototype.slice.call(stepForm.querySelectorAll('fieldset[data-required-checks="1"]'));
        reqCheckGroups.forEach(function (group) {
          group.addEventListener('change', function () {
            var checked = group.querySelectorAll('input[type="checkbox"]:checked').length;
            var errEl = group.querySelector('.field-check-error');
            if (errEl && checked > 0) {
              errEl.hidden = true;
            }
          });
        });

        stepForm.addEventListener('submit', function (e) {
          var submitter = e.submitter || document.activeElement;
          if (submitter && submitter.getAttribute('value') === 'back') return;
          var firstBadGroup = null;
          reqCheckGroups.forEach(function (group) {
            var checked = group.querySelectorAll('input[type="checkbox"]:checked').length;
            var errEl = group.querySelector('.field-check-error');
            if (checked === 0) {
              if (errEl) errEl.hidden = false;
              if (!firstBadGroup) firstBadGroup = group;
            } else if (errEl) {
              errEl.hidden = true;
            }
          });
          if (firstBadGroup) {
            e.preventDefault();
            firstBadGroup.scrollIntoView({ behavior: 'smooth', block: 'center' });
          }
        });
      }
    });
  </script>
</body>

</html>