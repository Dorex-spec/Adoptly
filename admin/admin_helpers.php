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
