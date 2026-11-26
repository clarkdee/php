<?php
/**
 * validation.php
 * Regular-expression rules for the Member Registration activity.
 *
 * Each rule has:
 *   label   - human-friendly field name
 *   pattern - the regular expression the input must match   <-- YOU WRITE THESE
 *   hint    - the format shown to the user when the input is wrong
 *
 * Tip: test each pattern at https://regex101.com (choose the PCRE2 / PHP flavor)
 *      before pasting it here.
 */

const RULES = [
    'member_id' => [
        'label'   => 'Member ID',
        'pattern' => '/^[1-9]\d{0,17}\z/',
        'hint'    => 'Digits only, no leading zero, up to 18 digits. e.g. 1001',
    ],
    'first_name' => [
        'label'   => 'First Name',
        'pattern' => '/^\p{L}[\p{L} .\'\-]{1,49}\z/u',
        'hint'    => 'Letters only (spaces, periods, apostrophes and hyphens allowed), 2-50 characters. e.g. Juan, Ma. Clara, Dela Cruz',
    ],
    'last_name' => [
        'label'   => 'Last Name',
        'pattern' => '/^\p{L}[\p{L} .\'\-]{1,49}\z/u',
        'hint'    => 'Letters only (spaces, periods, apostrophes and hyphens allowed), 2-50 characters. e.g. Dela Cruz, O\'Neil',
    ],
    'email' => [
        'label'   => 'Email Address',
        'pattern' => '/^[A-Za-z0-9._%+\-]+@(?:[A-Za-z0-9\-]+\.)+[A-Za-z]{2,}\z/',
        'hint'    => 'A valid email address. e.g. juan.delacruz@usjr.edu.ph',
    ],
    'mobile' => [
        'label'   => 'Mobile Number',
        'pattern' => '/^(?:09|\+639)\d{9}\z/',
        'hint'    => 'Philippine mobile number: 09XXXXXXXXX or +639XXXXXXXXX. e.g. 09171234567',
    ],
    'birthdate' => [
        'label'   => 'Birthdate',
        'pattern' => '/^(?:19|20)\d{2}-(?:0[1-9]|1[0-2])-(?:0[1-9]|[12]\d|3[01])\z/',
        'hint'    => 'Format YYYY-MM-DD. e.g. 2006-12-26',
    ],
    'zip_code' => [
        'label'   => 'ZIP Code',
        'pattern' => '/^\d{4}\z/',
        'hint'    => 'Exactly 4 digits. e.g. 6000',
    ],
    'username' => [
        'label'   => 'Username',
        'pattern' => '/^[A-Za-z][A-Za-z0-9_]{5,14}\z/',
        'hint'    => '6-15 characters, must start with a letter; letters, digits and underscore only. e.g. juan_dc2004',
    ],
    'password' => [
        'label'   => 'Password',
        'pattern' => '/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[^A-Za-z0-9])\S{8,}\z/',
        'hint'    => 'At least 8 characters with an uppercase letter, a lowercase letter, a digit and a special character; no spaces.',
    ],
];

/** Photo upload rules */
const PHOTO_MAX_BYTES  = 2 * 1024 * 1024;   // 2 MB
const PHOTO_NAME_PATTERN = '/^[A-Za-z0-9_. \-]+\.(?:jpe?g|png)\z/i';
const PHOTO_MIME_TYPES   = ['image/jpeg' => 'jpg', 'image/png' => 'png'];

/**
 * Validates the text fields against RULES.
 * Returns an array of error messages keyed by field name (empty = all valid).
 */
function validate_fields(array $input): array
{
    $errors = [];

    foreach (RULES as $field => $rule) {
        $value = $input[$field] ?? '';

        if ($value === '') {
            $errors[$field] = "{$rule['label']} is required.";
        } elseif (!preg_match($rule['pattern'], $value)) {
            $errors[$field] = "Invalid {$rule['label']}. {$rule['hint']}";
        }

    }

    // Regex checks the SHAPE of the date; checkdate() checks it actually exists (rejects 2025-02-30).
    $parts = explode('-', $input['birthdate'] ?? '');
    if (!isset($errors['birthdate']) && count($parts) === 3) {
        [$y, $m, $d] = array_map('intval', $parts);
        if (!checkdate($m, $d, $y)) {
            $errors['birthdate'] = 'Birthdate is not a real calendar date.';
        } elseif (new DateTime($input['birthdate']) > new DateTime('today')) {
            $errors['birthdate'] = 'Birthdate cannot be in the future.';
        }
    }

    if (($input['confirm_password'] ?? '') !== ($input['password'] ?? '')) {
        $errors['confirm_password'] = 'Passwords do not match.';
    }


    return $errors;
}

/**
 * Validates the uploaded photo ($_FILES['photo']).
 * Returns an error message, or null if the upload is acceptable.
 */
function validate_photo(?array $file): ?string
{
    if (!$file || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return 'A membership photo is required.';
    }
    if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) {
        return 'Photo is too large. Maximum size is 2 MB.';
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return 'The photo could not be uploaded. Please try again.';
    }

    if ($file['size'] > PHOTO_MAX_BYTES) {
        return 'Photo is too large. Maximum size is 2 MB.';
    }


    if (!preg_match(PHOTO_NAME_PATTERN, $file['name'])) {
        return 'Photo must be a .jpg, .jpeg or .png file (file name: letters, digits, spaces, - _ . only).';
    }


    // Never trust the extension alone - check the real content type.
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    if (!array_key_exists($mime, PHOTO_MIME_TYPES) || getimagesize($file['tmp_name']) === false) {
        return 'The uploaded file is not a valid JPG or PNG image.';
    }
    return null;
}
