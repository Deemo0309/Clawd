<?php

require 'init.php';   // session + helper functions
require '../dbconnect.php'; // database only
$max_attempts = 3;
$lockout_minutes = 3;

// 1. Fetch flash messages from session
$error = temp('login_error') ?? $_SESSION['login_error'] ?? null;
$success = temp('success') ?? $_SESSION['success'] ?? null;
$lockout_remaining_seconds = $_SESSION['lockout_time'] ?? 0;
$saved_login = $_SESSION['saved_login'] ?? '';

// 2. Clear session variables immediately so they only show once
unset($_SESSION['login_error']);
unset($_SESSION['success']);
unset($_SESSION['lockout_time']);
unset($_SESSION['saved_login']);

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['guest_login'])) {
    $_SESSION['user_id'] = -1; // -1 represents a Guest user
    $_SESSION['role'] = 'Guest';
    $_SESSION['name'] = 'Guest';
    $_SESSION['first_name'] = 'Guest';
    $_SESSION['last_name'] = '';
    $_SESSION['email'] = 'guest@furnihome.local';
    $_SESSION['user'] = 'Guest'; // Maintain compatibility with product category pages
    
    redirect('/main.php');
} elseif ($_SERVER["REQUEST_METHOD"] == "POST") {
    $login_id = trim($_POST['login_id'] ?? '');
    $password = $_POST['password'];
    $selectedRole = 'Member';
    
    // Save login id to repopulate the input field
    $_SESSION['saved_login'] = $login_id;

    // Validate if the input is a valid phone number or email format
    if (strpos($login_id, '@') === false) {
        if (!preg_match('/^[0-9]{3}-[0-9]{7,8}$/', $login_id)) {
            $_SESSION['login_error'] = "Phone number must be in the format XXX-XXXXXXX (e.g., 014-2461428).";
            redirect($_SERVER['PHP_SELF']);
        }
    } elseif (!filter_var($login_id, FILTER_VALIDATE_EMAIL)) {
        $_SESSION['login_error'] = "Invalid email format.";
        redirect($_SERVER['PHP_SELF']);
    }

    $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ? OR contact_number = ?");
    $stmt->execute([$login_id, $login_id]);
    $user = $stmt->fetch(PDO::FETCH_OBJ);

if ($user) {

    // CHECK ROLE FIRST
    if ($user->role !== $selectedRole) {
        $_SESSION['login_error'] = "Invalid credentials.";
        redirect($_SERVER['PHP_SELF']);
    }

    if ($user->status === 'inactive' || $user->status === 'blocked') {
        $_SESSION['login_error'] = "Account is inactive or blocked.";
        redirect($_SERVER['PHP_SELF']);
    }

    $now = time();
    $is_locked_out = false;
    
    $display_id = htmlspecialchars($user->email ?? $user->contact_number);

    if (!empty($user->lockout_until)) {
        $lockout_time = strtotime($user->lockout_until);

        if ($now < $lockout_time) {
            $is_locked_out = true;
            $_SESSION['lockout_time'] = $lockout_time - $now;
            $_SESSION['login_error'] = "Account ($display_id) locked. Please wait <span id='countdown'></span>.";
        } else {
            $stmt = $pdo->prepare("UPDATE users SET login_attempts = 0, lockout_until = NULL WHERE id = ?");
            $stmt->execute([$user->id]);
            $user->login_attempts = 0;
        }
    }

    if (!$is_locked_out) {
        if (sha1($password) === $user->password) {
            $stmt = $pdo->prepare("UPDATE users SET login_attempts = 0, lockout_until = NULL WHERE id = ?");
            $stmt->execute([$user->id]);

            $is_known_device = isset($_COOKIE['known_device_' . $user->id]);

            if (isset($_POST['remember'])) {
                $token = bin2hex(random_bytes(16));
                setcookie('remember_token', $token, time() + (86400 * 30), "/");
                setcookie('known_device_' . $user->id, '1', time() + (86400 * 365), "/"); // Trust device for 1 year
                $stmt = $pdo->prepare("UPDATE users SET remember_token = ? WHERE id = ?");
                $stmt->execute([$token, $user->id]);
            }

            // Send New Login Detected email if email is verified and device is not known
            if (!empty($user->email) && $user->email_verified == 1 && !$is_known_device) {
                require_once '../lib/config.php';
                require_once '../lib/mailer.php';
                
                // Reuse the 'remember me' token if set, otherwise generate a new emergency one
                $emergency_token = isset($token) ? $token : bin2hex(random_bytes(32));
                
                if (!isset($token)) {
                    $stmt = $pdo->prepare("UPDATE users SET remember_token = ? WHERE id = ?");
                    $stmt->execute([$emergency_token, $user->id]);
                }
                
                $reset_link = BASE_URL . '/security/emergencyPassword.php?token=' . $emergency_token;
                $subject = "Security Alert: New Login Detected";
                $message = "
                <div style='font-family: Arial, sans-serif; max-width: 600px; margin: 0 auto; padding: 20px; border: 1px solid #ddd; border-radius: 8px;'>
                    <h2 style='color: #f97316;'>New Login Detected</h2>
                    <p>We detected a new login to your FurniHome account.</p>
                    <p>If you just logged in, you can safely ignore this email.</p>
                    <p><strong>Not you?</strong> If you didn't log in, please secure your account immediately.</p>
                    <a href='{$reset_link}' style='display: inline-block; margin-top: 15px; padding: 10px 20px; background: #dc2626; color: white; text-decoration: none; border-radius: 4px; font-weight: bold;'>Not you? Secure Account</a>
                </div>
                ";
                $altMessage = "A new login was detected. If this wasn't you, secure your account immediately at {$reset_link}";
                
                send_email($user->email, $subject, $message, $altMessage);
            }

            $_SESSION['user_id'] = $user->id;
            $_SESSION['role'] = $user->role;
            $_SESSION['name'] = $user->first_name;
            $_SESSION['first_name'] = $user->first_name;
            $_SESSION['last_name'] = $user->last_name;
            $_SESSION['photo'] = $user->photo;

            redirect('/main.php');

        } else {
            $attempts = $user->login_attempts + 1;

            if ($attempts >= $max_attempts) {
                $lockout_seconds = $lockout_minutes * 60;
                $lockout_date = date('Y-m-d H:i:s', time() + $lockout_seconds);

                $stmt = $pdo->prepare("UPDATE users SET login_attempts = ?, lockout_until = ? WHERE id = ?");
                $stmt->execute([$attempts, $lockout_date, $user->id]);

                $_SESSION['lockout_time'] = $lockout_seconds;
                $_SESSION['login_error'] = "3 failed attempts. Account ($display_id) locked for <span id='countdown'></span>.";
            } else {
                $stmt = $pdo->prepare("UPDATE users SET login_attempts = ? WHERE id = ?");
                $stmt->execute([$attempts, $user->id]);
                $remaining = $max_attempts - $attempts;
                $_SESSION['login_error'] = "Invalid password. You have $remaining attempt(s) left.";
            }
        }
    }

} else {
    $_SESSION['login_error'] = "Invalid email/phone or password.";
}

redirect($_SERVER['PHP_SELF']);
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <title>Login | FurniHome</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <link rel="stylesheet" href="security.css">
</head>

<body>
    <div class="auth-shell">
        <div class="auth-hero">
            <div class="hero-top">
                <i class="fa-solid fa-couch"></i>
                <span>FurniHome</span>
            </div>

            <div class="hero-content">
                <div class="hero-badge">
                    <i class="fa-solid fa-shield-heart"></i>
                    <span>Secure access to your furniture account</span>
                </div>
                <h1>Welcome back to your home style space.</h1>
                <p>
                    Sign in to manage your account, track orders, save favorites,
                    and continue building your ideal FurniHome experience.
                </p>
            </div>

            <div class="hero-footer">
                <div class="hero-chip">Premium furniture</div>
                <div class="hero-chip">Wishlist & rewards</div>
                <div class="hero-chip">Fast secure login</div>
            </div>
        </div>

        <div class="login-panel">
            <div class="panel-head">
                <h2>Login</h2>
                <p>Use your email or phone number to continue.</p>
            </div>

            <?php if ($error): ?>
                <div class="error-msg" id="errorBox"><?php echo $error; ?></div>
            <?php endif; ?>

            <?php if ($success): ?>
                <div class="success-msg"><?php echo htmlspecialchars($success); ?></div>
            <?php endif; ?>

            <form method="POST" id="loginForm">
                <div class="form-group">
                    <label class="form-label" for="loginIdInput">Email or Phone Number</label>
                    <div class="input-shell">
                        <i class="fa-solid fa-user input-icon"></i>
                        <input
                            class="auth-input"
                            type="text"
                            name="login_id"
                            id="loginIdInput"
                            placeholder="Enter your email or phone"
                            required
                            value="<?php echo htmlspecialchars($saved_login); ?>">
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label" for="loginPass">Password</label>
                    <div class="password-container">
                        <i class="fa-solid fa-lock input-icon"></i>
                        <input
                            class="auth-input"
                            type="password"
                            name="password"
                            id="loginPass"
                            placeholder="Enter your password"
                            required>
                        <i class="fa-solid fa-eye-slash" id="toggleLoginPass"></i>
                    </div>
                </div>



                <div class="utility-row">
                    <label class="remember-wrap">
                        <input type="checkbox" name="remember">
                        <span>Remember me</span>
                    </label>

                    <a href="_forgot_password.php" class="forgot-link">Forgot Password?</a>
                </div>

                <button type="submit" id="submitBtn" class="login-btn">Login</button>
                <button type="submit" name="guest_login" value="1" class="login-btn" style="background: #e5e7eb; color: #374151; margin-top: 12px; box-shadow: none;" formnovalidate>Continue as Guest</button>
            </form>

            <div class="panel-bottom">
                <div class="sub-links">
                    <a href="../page/auth/register.php">Create account</a>
                    <a href="../main.php?guest=1">Back to shop</a>
                </div>
            </div>
        </div>
    </div>

    <script>
        $(document).ready(function() {
            $('#toggleLoginPass').on('click', function() {
                const password = $('#loginPass');
                const type = password.attr('type') === 'password' ? 'text' : 'password';
                password.attr('type', type);
                $(this).toggleClass('fa-eye-slash fa-eye');
            });

            let remainingSeconds = <?php echo (int)$lockout_remaining_seconds; ?>;

            if (remainingSeconds > 0) {
                const countdownElement = $('#countdown');
                const errorBox = $('#errorBox');

                const timer = setInterval(() => {
                    let minutes = Math.floor(remainingSeconds / 60);
                    let seconds = remainingSeconds % 60;

                    seconds = seconds < 10 ? '0' + seconds : seconds;

                    if (countdownElement.length) {
                        countdownElement.text(minutes + ":" + seconds);
                    }

                    remainingSeconds--;

                    if (remainingSeconds < 0) {
                        clearInterval(timer);
                        if (errorBox.length) {
                            errorBox.hide();
                        }
                    }
                }, 1000);
            }
        });
    </script>
</body>
</html>