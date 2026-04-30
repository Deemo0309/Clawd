<?php
// verify_sms.php
require_once '../../lib/base.php';

if (!isset($_SESSION['pending_registration'])) {
    header('Location: register.php');
    exit;
}

$pending = $_SESSION['pending_registration'];
$contact_number = $pending['contact_number'] ?? '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Handle the Resend OTP request
    if (isset($_POST['action']) && $_POST['action'] === 'resend') {
        $new_otp = rand(100000, 999999);
        $_SESSION['pending_registration']['otp'] = $new_otp;

        // Infobip Credentials
        $infobip_base_url = INFOBIP_BASE_URL;
        $infobip_api_key = INFOBIP_API_KEY;
        $from_sms = 'FurniHome';

        $formatted_number = '60' . ltrim(str_replace('-', '', $contact_number), '0');
        $message_body = "FurniHome OTP Code is $new_otp";

        // Send via SMS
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
            CURLOPT_SSL_VERIFYPEER => false
        ]);

        $response = curl_exec($curl);
        $err = curl_error($curl);
        $httpcode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);

        if ($err) {
            $_SESSION['error'] = "SMS Error: " . $err;
        } elseif ($httpcode < 200 || $httpcode >= 300) {
            $error_details = json_decode($response, true);
            $error_msg = $error_details['requestError']['serviceException']['text'] ?? 'Unknown Error';
            $_SESSION['error'] = "SMS Error: " . $error_msg;
        } else {
            $_SESSION['success'] = 'A new OTP has been sent to your SMS.';
        }
        
        header('Location: verify_sms.php');
        exit;
    }

    $otp = $_POST['otp'] ?? '';
    
    if ((string)$otp === (string)$pending['otp']) {
        
        // Final check to make sure someone else didn't take the email while they were waiting
        if ($pending['email'] !== null) {
            $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
            $stmt->execute([$pending['email']]);
            if ($stmt->fetch()) {
                unset($_SESSION['pending_registration']);
                $_SESSION['error'] = 'Email was registered by another user during verification. Please register again.';
                header('Location: register.php');
                exit;
            }
        }

        // Insert the verified user directly into the database
        $stmt = $pdo->prepare("
            INSERT INTO users (first_name, last_name, contact_number, email, password, status)
            VALUES (?, ?, ?, ?, ?, 'active')
        ");
        $stmt->execute([$pending['first_name'], $pending['last_name'], $pending['contact_number'], $pending['email'], $pending['password']]);
        
        unset($_SESSION['pending_registration']);
        
        $_SESSION['success'] = 'Account verified successfully. You may now log in.';
        
        // Redirect to login page upon success
        header('Location: /security/login.php');
        exit;
    } else {
        $error = 'Invalid OTP. Please try again.';
    }
}

$page_title = 'Verify OTP';
include '../_head.php';
?>

<main>
    <h2>Verify Your Phone Number</h2>
    
    <?php if (isset($_SESSION['success'])): ?>
        <?php echo success_message($_SESSION['success']);
        unset($_SESSION['success']); ?>
    <?php endif; ?>
    
    <?php if ($error): ?>
        <?php echo error_message($error); ?>
    <?php endif; ?>

    <p style="margin-bottom: 20px;">We have sent a 6-digit OTP to your SMS number: <strong><?php echo htmlspecialchars($contact_number); ?></strong>.</p>

    <form action="verify_sms.php" method="post">
        <div style="margin-bottom: 24px;">
            <label for="otp">Enter OTP:</label>
            <?php echo input_field('text', 'otp', '', ['required' => 'required', 'pattern' => '[0-9]{6}', 'title' => '6-digit OTP', 'placeholder' => '123456']); ?>
        </div>

        <button type="submit" class="btn btn-success"><i class="fas fa-check"></i> Verify Account</button>
    </form>

    <form action="verify_sms.php" method="post" style="margin-top: 20px;">
        <input type="hidden" name="action" value="resend">
        <p>Didn't receive the code? 
            <button type="submit" id="resend-btn" style="background:none; border:none; color:#007bff; text-decoration:underline; cursor:pointer;" disabled>
                Resend OTP (<span id="timer">60</span>s)
            </button>
        </p>
    </form>
</main>

<script>
    let timeLeft = 60;
    const timerSpan = document.getElementById('timer');
    const resendBtn = document.getElementById('resend-btn');
    const countdown = setInterval(() => {
        timeLeft--;
        if (timeLeft <= 0) {
            clearInterval(countdown);
            resendBtn.innerHTML = 'Resend OTP';
            resendBtn.removeAttribute('disabled');
        } else {
            timerSpan.innerText = timeLeft;
        }
    }, 1000);
</script>

<?php
include '../_foot.php';
?>