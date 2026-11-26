<?php
/**
 * register.php
 * Processes the registration form:
 *   1. Validates every text field with a regular expression
 *   2. Validates and saves the uploaded photo
 *   3. On error  -> sends the user back to index.php with messages
 *      On success -> saves the member in the database, stores it in the session
 *                    and redirects to profile.php
 *
 * The redirect after a successful POST (Post/Redirect/Get) prevents the
 * form from being re-submitted when the user refreshes the profile page.
 */
session_start();
date_default_timezone_set('Asia/Manila');
require_once __DIR__ . '/includes/validation.php';
require_once __DIR__ . '/db/db.php';

// Only accept form submissions.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

// Collect and trim the text inputs. Passwords are NOT trimmed.
$fields = ['member_id', 'first_name', 'last_name', 'email', 'mobile', 'birthdate', 'zip_code', 'username'];
$input  = [];
foreach ($fields as $field) {
    $input[$field] = trim($_POST[$field] ?? '');
}
$input['password']         = $_POST['password'] ?? '';
$input['confirm_password'] = $_POST['confirm_password'] ?? '';

/** Sends the user back to the form with the given errors (never the passwords). */
function back_to_form(array $errors, array $input, array $fields): void
{
    $_SESSION['errors'] = $errors;
    $_SESSION['old']    = array_intersect_key($input, array_flip($fields));
    header('Location: index.php');
    exit;
}

// Step 1 + 2: validate.
$errors     = validate_fields($input);
$photoError = validate_photo($_FILES['photo'] ?? null);
if ($photoError !== null) {
    $errors['photo'] = $photoError;
}

// The Member ID and the username must not exist yet in the database.
if ($db === null) {
    $errors['member_id'] = 'Cannot reach the database right now. Please try again later.';
} else {
    try {
        if (!isset($errors['member_id'])) {
            $check = $db->prepare('SELECT 1 FROM members WHERE memberid = ?');
            $check->execute([$input['member_id']]);
            if ($check->fetchColumn()) {
                $errors['member_id'] = 'The id you entered already exist';
            }
        }
        if (!isset($errors['username'])) {
            $check = $db->prepare('SELECT 1 FROM accounts WHERE accountusername = ?');
            $check->execute([$input['username']]);
            if ($check->fetchColumn()) {
                $errors['username'] = 'That username is already taken. Please choose another one.';
            }
        }
    } catch (PDOException $e) {
        error_log('DB error: ' . $e->getMessage());
        $errors['member_id'] = 'Cannot reach the database right now. Please try again later.';
    }
}

// Step 3a: errors -> back to the form (without the passwords).
if (!empty($errors)) {
    back_to_form($errors, $input, $fields);
}

// Save the photo with a NEW, unique name so users cannot overwrite each
// other's files or upload something like "../index.php".
$uploadDir = __DIR__ . '/uploads/';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}
$mime      = (new finfo(FILEINFO_MIME_TYPE))->file($_FILES['photo']['tmp_name']);
$extension = PHOTO_MIME_TYPES[$mime];

$photoName = 'member_' . bin2hex(random_bytes(8)) . '.' . $extension;

if (!move_uploaded_file($_FILES['photo']['tmp_name'], $uploadDir . $photoName)) {
    back_to_form(['photo' => 'The photo could not be saved on the server.'], $input, $fields);
}

// Save everything in the database: members + accounts + uploads.
// One transaction = either all three rows are saved, or none of them.
try {
    $db->beginTransaction();

    // Columns of the members table (memberemail / membermobile are optional, see membership_add_contact.sql).
    $memberColumns = $db->query('SHOW COLUMNS FROM members')->fetchAll(PDO::FETCH_COLUMN);

    $cols = ['memberid', 'memberlastname', 'memberfirstname', 'memberbday', 'memberzipcode'];
    $vals = [(int) $input['member_id'], $input['last_name'], $input['first_name'], $input['birthdate'], (int) $input['zip_code']];
    if (in_array('memberemail', $memberColumns, true)) {
        $cols[] = 'memberemail';
        $vals[] = $input['email'];
    }
    if (in_array('membermobile', $memberColumns, true)) {
        $cols[] = 'membermobile';
        $vals[] = $input['mobile'];
    }
    $db->prepare('INSERT INTO members (' . implode(', ', $cols) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ')')
       ->execute($vals);

    $db->prepare('INSERT INTO accounts (accountmemberid, accountusername, accountpassword) VALUES (?, ?, ?)')
       ->execute([(int) $input['member_id'], $input['username'], password_hash($input['password'], PASSWORD_DEFAULT)]);

    $db->prepare('INSERT INTO uploads (uploadpath, uploadfilename, uploadfilemimetype, uploaddate, uploadtime, uploadmemberid)
                  VALUES (?, ?, ?, ?, ?, ?)')
       ->execute(['uploads/' . $photoName, $_FILES['photo']['name'], $mime, date('Y-m-d'), date('H:i:s'), (int) $input['member_id']]);

    $db->commit();
} catch (PDOException $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    error_log('DB error: ' . $e->getMessage());
    @unlink($uploadDir . $photoName);   // don't keep a photo that has no database record

    if (($e->errorInfo[1] ?? 0) === 1062) {   // duplicate key: someone just took this id/username
        back_to_form(['member_id' => 'The id entered already exist on file'], $input, $fields);
    }
    back_to_form(['member_id' => 'Member Info was not added'], $input, $fields);
}

// Step 3b: success. Keep only what the profile page needs (NEVER the password).
$_SESSION['member'] = [
    'member_no'     => $input['member_id'],
    'first_name'    => $input['first_name'],
    'last_name'     => $input['last_name'],
    'email'         => $input['email'],
    'mobile'        => $input['mobile'],
    'birthdate'     => $input['birthdate'],
    'zip_code'      => $input['zip_code'],
    'username'      => $input['username'],
    'photo'         => 'uploads/' . $photoName,
    'registered_at' => date('F j, Y g:i A'),
];

header('Location: profile.php');
exit;
