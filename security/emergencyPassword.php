<?php
require '../dbconnect.php';
require './_base.php';

$token = $_GET['token'] ?? '';
if (empty($token)) {
    temp('login_error', 'Invalid or missing reset token.');
    redirect('login.php');
}

// Find the user with this token
$stmt = $pdo->prepare("SELECT id, email, contact_number FROM users WHERE remember_token = ?");
$stmt->execute([$token]);
$user = $stmt->fetch();

if (!$user) {
    temp('login_error', 'Invalid or expired reset token.');
    redirect('login.php');
}

if (is_post()) {
    $password = post('password');
    $confirm_password = post('confirm_password');

    if (strlen($password) < 8 || !preg_match('/[A-Z]/', $password) || !preg_match('/[0-9]/', $password)) {
        $error = "Password must be at least 8 characters, contain 1 uppercase letter and 1 number.";
    } elseif ($password !== $confirm_password) {
        $error = "Passwords do not match.";
    } else {
        $hashed_password = sha1($password);
        
        // Update password and invalidate the emergency token so it can't be reused
        $stmt = $pdo->prepare("UPDATE users SET password = ?, remember_token = NULL WHERE id = ?");
        $stmt->execute([$hashed_password, $user['id']]);

        temp('success', 'Your password has been secured and changed successfully. Please login.');
        redirect('login.php');
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Emergency Password Reset | FurniHome</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <link rel="stylesheet" href="security.css">
</head>
<body>
    <div class="card">
        <h2 style="color: #dc2626;">Secure Your Account</h2>
        <p style="font-size: 14px; color: #666;">Set a new password immediately for <strong><?= htmlspecialchars($user['email'] ?? $user['contact_number']) ?></strong> to lock out unauthorized users.</p>

        <?php if (isset($error)): ?><div class="error-msg"><?= htmlspecialchars($error) ?></div><?php endif; ?>
        <p style="font-size: 12px; color: #888; text-align: left; margin-bottom: 5px; margin-top: 0;">Min 8 chars, 1 uppercase, 1 number</p>

        <form method="POST" id="reset-form">
            <div class="password-container">
                <input type="password" name="password" id="password" placeholder="New Password" required>
                <i class="fa-solid fa-eye-slash toggle-password" data-target="password"></i>
            </div>
            <div id="strengthBar"></div>
            <div class="password-container">
                <input type="password" name="confirm_password" id="confirm_password" placeholder="Confirm New Password" required>
                <i class="fa-solid fa-eye-slash toggle-password" data-target="confirm_password"></i>
            </div>
            <button type="submit">Change Password</button>
        </form>
    </div>
    <script>
        $(document).ready(function() {
            $('#password').on('input', function() {
                let val = $(this).val();
                let strength = 0;
                if (val.length >= 8) strength += 25;
                if (val.match(/[a-z]+/)) strength += 25;
                if (val.match(/[A-Z]+/)) strength += 25;
                if (val.match(/[0-9]+/)) strength += 25;
                
                let bar = $('#strengthBar');
                bar.css('width', strength + '%');
                if (strength <= 25) bar.css('background', '#dc2626');
                else if (strength <= 50) bar.css('background', '#f59e0b');
                else if (strength <= 75) bar.css('background', '#eab308');
                else bar.css('background', '#16a34a');
            });

            $('.toggle-password').on('click', function() {
                const targetId = $(this).data('target');
                const input = $('#' + targetId);
                
                if (input.attr('type') === 'password') {
                    input.attr('type', 'text');
                    $(this).removeClass('fa-eye-slash').addClass('fa-eye');
                } else {
                    input.attr('type', 'password');
                    $(this).removeClass('fa-eye').addClass('fa-eye-slash');
                }
            });

            $('#reset-form').on('submit', function(e) {
                const pwd = $('#password').val();
                
                if (pwd.length < 8 || !/[A-Z]/.test(pwd) || !/[0-9]/.test(pwd)) {
                    e.preventDefault();
                    Swal.fire({
                        icon: 'warning',
                        title: 'Weak Password',
                        text: 'Password must be at least 8 characters long, contain at least one uppercase letter and one number.',
                        confirmButtonColor: '#dc2626'
                    });
                    return;
                }
            });
        });
    </script>
</body>
</html>