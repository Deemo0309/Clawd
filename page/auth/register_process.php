<?php
// Process member registration

require_once '../../lib/base.php';

// if the form was submitted via POST; otherwise, go back to the registration page.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: register.php');
    exit;
}

$errors = [];

// --- Google reCAPTCHA Verification ---
$recaptcha_secret = '6Lf5k8IsAAAAAPRmVIesLDR82FSRxAxdDZ7-QhV6';
$recaptcha_response = $_POST['g-recaptcha-response'] ?? '';

if (empty($recaptcha_response)) {
    $errors[] = 'Please complete the CAPTCHA.';
} else {
    $verify_response = file_get_contents('https://www.google.com/recaptcha/api/siteverify?secret=' . $recaptcha_secret . '&response=' . $recaptcha_response);
    $response_data = json_decode($verify_response);
    if (!$response_data->success) {
        $errors[] = 'CAPTCHA verification failed. Please try again.';
    }
}
// -------------------------------------

// Take the form inputs, clean them to remove unwanted characters, and store them in variables.
$first_name = sanitize_input($_POST['first_name'] ?? '');
$last_name = sanitize_input($_POST['last_name'] ?? '');
$email = sanitize_input($_POST['email'] ?? '') ?: null; // Set to null if empty
$contact_number = sanitize_input($_POST['contact_number'] ?? '');
$password = $_POST['password'] ?? '';
$confirm_password = $_POST['confirm_password'] ?? '';

// Check that all fields are filled and the email is in the correct format
$errors[] = validate_required($first_name, 'First name');
if (strlen($first_name) > 50) {
    $errors[] = 'First name cannot exceed 50 characters.';
}
$errors[] = validate_required($last_name, 'Last name');
if (strlen($last_name) > 50) {
    $errors[] = 'Last name cannot exceed 50 characters.';
}
$errors[] = validate_required($contact_number, 'Phone number');
if (!empty($contact_number)) {
    $errors[] = validate_phone_number($contact_number, 'Phone number');
}
if ($email !== null) {
    $errors[] = validate_email($email);
}
$errors[] = validate_required($password, 'Password');
if (strlen($password) < 8 || strlen($password) > 30 || !preg_match('/[A-Z]/', $password) || !preg_match('/[0-9]/', $password)) {
    $errors[] = 'Password must be between 8 and 30 characters long, contain at least one uppercase letter and one number.';
}
if ($password !== $confirm_password) {
    $errors[] = 'Passwords do not match.';
}

$errors = array_filter($errors); // Remove empty

// If there are errors, save them to the session and send the user back to the registration page.
if (!empty($errors)) {
    $_SESSION['error'] = implode('<br>', $errors);
    header('Location: register.php');
    exit;
}

// See if the email is already in the database; if yes, show an error and stop registration.
if ($email !== null) {
    $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
    $stmt->execute([$email]);
    if ($stmt->fetch()) {
        $_SESSION['error'] = 'Email already registered.';
        header('Location: register.php');
        exit;
    }
}

// Generate a 6-digit OTP for SMS verification
$sms_otp = rand(100000, 999999);

//$password = password_hash($password, PASSWORD_DEFAULT);
$password = sha1($password);

// Save registration data temporarily in session
$_SESSION['pending_registration'] = [
    'first_name' => $first_name,
    'last_name' => $last_name,
    'contact_number' => $contact_number,
    'email' => $email,
    'password' => $password,
    'otp' => $sms_otp
];

// --- SMS API Integration (Using Infobip) ---
$infobip_base_url = INFOBIP_BASE_URL;
$infobip_api_key = INFOBIP_API_KEY;
$from_sms = 'FurniHome';

// Format the phone number (Infobip prefers numbers without '+' but supports it. Best practice is international format like '60142461428')
$formatted_number = '60' . ltrim(str_replace('-', '', $contact_number), '0');
$message_body = "FurniHome OTP Code is $sms_otp";

$curl = curl_init();
curl_setopt_array($curl, [
    CURLOPT_URL => $infobip_base_url . '/sms/2/text/advanced',
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_ENCODING => '',
    CURLOPT_MAXREDIRS => 10,
    CURLOPT_TIMEOUT => 30,
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
    CURLOPT_CUSTOMREQUEST => 'POST',
    CURLOPT_POSTFIELDS => json_encode([
        "messages" => [
            [
                "destinations" => [ ["to" => $formatted_number] ],
                "from" => $from_sms,
                "text" => $message_body
            ]
        ]
    ]),
    CURLOPT_HTTPHEADER => [
        'Authorization: App ' . $infobip_api_key,
        'Content-Type: application/json',
        'Accept: application/json'
    ],
    CURLOPT_SSL_VERIFYPEER => false // Added to bypass SSL issues on local dev
]);

$response = curl_exec($curl);
$err = curl_error($curl);
$httpcode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
curl_close($curl);

if ($err) {
    $_SESSION['error'] = "SMS Error: " . $err;
    header('Location: register.php');
    exit;
} elseif ($httpcode < 200 || $httpcode >= 300) {
    $error_details = json_decode($response, true);
    $error_msg = $error_details['requestError']['serviceException']['text'] ?? 'Unknown Error';
    $_SESSION['error'] = "SMS Error: " . $error_msg;
    header('Location: register.php');
    exit;
}
// --------------------------------------------------------

$_SESSION['success'] = 'An OTP has been sent to your SMS. Please verify your account.';

header('Location: verify_sms.php');
exit;
?>