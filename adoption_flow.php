<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function adoption_flow_percent(string $step): int
{
    if ($step === 'security') {
        return max(0, min(100, (int)($_SESSION['account_password_strength'] ?? 0)));
    }

    $data = match ($step) {
        'profile' => $_SESSION['adopter_profile_draft'] ?? ($_SESSION['adopter_profile'] ?? []),
        'adoption' => $_SESSION['adoption_information'] ?? [],
        'household' => $_SESSION['household_information'] ?? [],
        'requirements' => $_SESSION['adoption_documents'] ?? [],
        default => [],
    };
    if (!is_array($data)) {
        $data = [];
    }

    $required = match ($step) {
        'profile' => ['first_name', 'last_name', 'email', 'phone', 'address', 'city', 'state', 'zip'],
        'adoption' => [
            'shelter_location', 'pet_name', 'occupants_count',
            'occupants_details', 'experience_level', 'financial_responsibility', 'adoption_reason',
        ],
        'household' => [
            'residence_type', 'residence_ownership', 'residents', 'household_agreement', 'allergies',
        ],
        'requirements' => ['government_id', 'income_proof', 'home_photos'],
        default => [],
    };

    if ($required === []) {
        return 0;
    }

    if ($step === 'household') {
        $data['residents'] = (int)($data['adults'] ?? 0)
            + (int)($data['children'] ?? 0)
            + (int)($data['seniors'] ?? 0);
    }

    $completed = 0;
    foreach ($required as $key) {
        $value = $data[$key] ?? null;
        if ($step === 'requirements') {
            $isComplete = (is_string($value) && $value !== '')
                || (is_array($value) && $value !== []);
        } elseif ($step === 'household' && $key === 'residents') {
            $isComplete = (int)$value > 0;
        } elseif ($step === 'profile' && $key === 'email') {
            $isComplete = filter_var(trim((string)$value), FILTER_VALIDATE_EMAIL) !== false;
        } elseif ($step === 'profile' && $key === 'phone') {
            $isComplete = preg_match_all('/\d/', (string)$value) >= 7;
        } else {
            $isComplete = trim((string)$value) !== '';
        }
        if ($isComplete) {
            $completed++;
        }
    }

    return (int)round($completed / count($required) * 100);
}

function adoption_flow_password_strength(string $password): int
{
    $checks = [
        strlen($password) >= 8,
        preg_match('/[A-Z]/', $password) === 1 && preg_match('/[a-z]/', $password) === 1,
        preg_match('/[0-9]/', $password) === 1,
        preg_match('/[^A-Za-z0-9]/', $password) === 1,
    ];

    return (int)round(count(array_filter($checks)) / count($checks) * 100);
}

function adoption_flow_overall_percent(): int
{
    $steps = ['profile', 'adoption', 'household', 'security', 'requirements'];
    $percentages = array_map('adoption_flow_percent', $steps);

    return (int)round(array_sum($percentages) / count($percentages));
}

function adoption_flow_guard(string $step): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if (empty($_SESSION['loggedInUser'])) {
        $prefix = (str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/php/') ? '' : 'php/');
        $_SESSION['login_required_notice'] = 'Please log in or sign in first before proceeding with the adoption process.';
        header('Location: ' . $prefix . 'log_in.php?msg=login_required');
        exit;
    }

    require_once __DIR__ . '/database/db.php';
    $loginPrefix = (str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/php/') ? '' : 'php/');
    db_enforce_active_user_session($loginPrefix . 'log_in.php');

    $previous = [
        'adoption' => ['profile', '../Resume_profile.php'],
        'household' => ['adoption', 'php/Adoption_information.php'],
        'security' => ['household', 'Household.php'],
        'requirements' => ['household', '../Household.php'],
    ][$step] ?? null;

    if ($previous !== null && !adoption_flow_is_complete($previous[0])) {
        header('Location: ' . $previous[1] . '?blocked=1');
        exit;
    }
}

function adoption_flow_is_complete(string $step): bool
{
    if ($step === 'profile') {
        return adoption_flow_percent('profile') === 100;
    }
    return adoption_flow_percent($step) === 100;
}

/**
 * Returns current adoption milestone state for Dashboard_userProfile.php and stage pages.
 *
 * Stage progression:
 * 0: Locked / Not submitted
 * 1: Application Sent & Review (Dashboard_applicationReview.php)
 * 2: Virtual Meet & Greet (Dashboard_Meet&Greet.php)
 * 3: Home Match & Handover (Dashboard_successfulApplication.php if approved, Dashboard_Rejected.php if rejected)
 */
function get_adoption_milestone_state(): array
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    $isSubmitted = !empty($_SESSION['adoption_submitted'])
        || !empty($_SESSION['adoptly']['submitted'])
        || (!empty($_SESSION['adoptly']['page']) && (int)$_SESSION['adoptly']['page'] >= 12);

    // If logged in and not yet marked submitted in session, check database
    if (!$isSubmitted && !empty($_SESSION['loggedInUser'])) {
        require_once __DIR__ . '/database/db.php';
        db_restore_user_session((string)$_SESSION['loggedInUser']);
        $isSubmitted = !empty($_SESSION['adoption_submitted'])
            || !empty($_SESSION['adoptly']['submitted'])
            || (!empty($_SESSION['adoptly']['page']) && (int)$_SESSION['adoptly']['page'] >= 12);
    }

    $stage = 0;
    if ($isSubmitted) {
        $stage = max(1, (int)($_SESSION['adoption_milestone_stage'] ?? 1));
    }

    $decision = $_SESSION['adoption_decision'] ?? 'pending';

    return [
        'is_submitted' => $isSubmitted,
        'stage' => $stage, // 0 = locked/not applied, 1 = review, 2 = meet & greet, 3 = home match / handover
        'decision' => $decision, // 'pending', 'approved', or 'rejected'
        'stage1_unlocked' => $isSubmitted && $stage >= 1,
        'stage2_unlocked' => $isSubmitted && $stage >= 2,
        'stage3_unlocked' => $isSubmitted && $stage >= 3 && in_array($decision, ['approved', 'rejected'], true),
        'stage3_url' => ($decision === 'rejected') ? 'Dashboard_Rejected.php' : 'Dashboard_successfulApplication.php',
    ];
}

function set_adoption_milestone_stage(int $stage, ?string $decision = null): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    if ($stage > 0) {
        $_SESSION['adoption_submitted'] = true;
        $_SESSION['adoption_milestone_stage'] = $stage;
    } else {
        $_SESSION['adoption_submitted'] = false;
        $_SESSION['adoption_milestone_stage'] = 0;
    }
    if ($decision !== null) {
        $_SESSION['adoption_decision'] = $decision;
    }

    // Automatically sync updated milestone state into database
    $email = trim((string)($_SESSION['loggedInUser'] ?? ''));
    if ($email !== '') {
        require_once __DIR__ . '/database/db.php';
        db_sync_current_session_to_database();
    }
}

if (!function_exists('adoption_get_blocking_active_application')) {
    /**
     * Returns the user's latest adoption application if they already submitted one
     * that is still active/pending (neither accepted nor rejected yet).
     */
    function adoption_get_blocking_active_application(?string $email = null): ?array
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        $userEmail = strtolower(trim((string)($email ?? ($_SESSION['loggedInUser'] ?? ''))));
        if ($userEmail === '') {
            return null;
        }
        require_once __DIR__ . '/database/db.php';
        $app = db_get_user_application($userEmail);
        if (!$app) {
            return null;
        }
        $status = strtolower(trim((string)($app['status'] ?? '')));
        if (in_array($status, ['approved', 'finalized', 'adopted', 'rejected'], true)) {
            return null;
        }
        return $app;
    }
}

if (!function_exists('compute_user_initials')) {
    /**
     * Compute default profile photo initials according to Adoptly rules:
     * - First 2 letters in the first and second name (e.g. "Mariel Jasmine" -> "MJ", "Mariel Jasmine Santos" -> "MJ")
     * - If they don't have a second name, use the last name (e.g. "Sean Matienzo" -> "SM")
     * - If single name, use the first 2 letters (e.g. "Cher" -> "CH")
     */
    function compute_user_initials(?string $firstName = '', ?string $lastName = '', ?string $fullName = ''): string
    {
        $firstName = trim((string)$firstName);
        $lastName = trim((string)$lastName);
        $fullName = trim((string)$fullName);

        $firstTokens = preg_split('/\s+/', $firstName, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $lastTokens = preg_split('/\s+/', $lastName, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        // If first_name has 2 or more words (e.g. "Mariel Jasmine"):
        // First 2 letters in the first and second name
        if (count($firstTokens) >= 2) {
            return strtoupper(mb_substr($firstTokens[0], 0, 1) . mb_substr($firstTokens[1], 0, 1));
        }

        // If first_name has 1 word:
        if (count($firstTokens) === 1) {
            // If they don't have a second name, use the last name
            if (!empty($lastTokens)) {
                return strtoupper(mb_substr($firstTokens[0], 0, 1) . mb_substr($lastTokens[0], 0, 1));
            }
            // If no last name either, first 2 letters of first name
            return strtoupper(mb_substr($firstTokens[0], 0, min(2, mb_strlen($firstTokens[0]))));
        }

        // If only fullName or lastName was provided:
        $tokens = !empty($lastTokens) ? $lastTokens : (preg_split('/\s+/', $fullName, -1, PREG_SPLIT_NO_EMPTY) ?: []);
        if (count($tokens) >= 2) {
            return strtoupper(mb_substr($tokens[0], 0, 1) . mb_substr($tokens[1], 0, 1));
        }
        if (count($tokens) === 1) {
            return strtoupper(mb_substr($tokens[0], 0, min(2, mb_strlen($tokens[0]))));
        }

        return 'NA';
    }
}

if (!function_exists('adoption_get_preferred_category')) {
    /**
     * Resolve logged-in adopter's optional Target Adoption Category ('dog', 'cat', 'other', or '').
     */
    function adoption_get_preferred_category(): string
    {
        if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
            session_start();
        }
        $email = strtolower(trim((string)($_SESSION['loggedInUser'] ?? '')));
        if ($email === '') {
            return '';
        }
        $cat = strtolower(trim((string)($_SESSION['adoption_information']['adoption_category'] ?? '')));
        if (!in_array($cat, ['dog', 'cat', 'other'], true) && function_exists('db_get_user_profile_data')) {
            $prof = db_get_user_profile_data($email);
            if (!empty($prof['adoption_information']) && is_array($prof['adoption_information'])) {
                $_SESSION['adoption_information'] = $prof['adoption_information'];
                $cat = strtolower(trim((string)($prof['adoption_information']['adoption_category'] ?? '')));
            }
        }
        return in_array($cat, ['dog', 'cat', 'other'], true) ? $cat : '';
    }
}

