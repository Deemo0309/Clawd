<?php
// Member registration page

require_once '../../lib/base.php';

$page_title = 'Register';

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title><?= htmlspecialchars($page_title) ?> | FurniHome</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
    <script src="https://www.google.com/recaptcha/api.js" async defer></script>
    <style>
        * { box-sizing: border-box; font-family: "Segoe UI", sans-serif; }
        body { margin: 0; padding: 0; }
        @media (max-width: 850px) {
            #auth-grid { grid-template-columns: 1fr !important; }
        }
    </style>
</head>
<body>

<main style="min-height: 100vh; background: linear-gradient(135deg, #fcfaf8 0%, #f5ede6 100%); padding: 20px; display: flex; justify-content: center; align-items: center;">
    <div id="auth-grid" style="width: 100%; max-width: 1000px; display: grid; grid-template-columns: 1fr 1fr; background: #fff; border-radius: 28px; overflow: hidden; box-shadow: 0 18px 50px rgba(107,44,0,0.12); border: 1px solid #eee3d8;">

        <!-- LEFT PANEL -->
        <div style="background: linear-gradient(160deg, #4a2a18 0%, #6b2c00 100%); color: #fff; padding: 40px 30px; display: flex; flex-direction: column; justify-content: center;">
            <div style="display: flex; align-items: center; gap: 14px; margin-bottom: 20px;">
                <div style="width: 56px; height: 56px; border-radius: 16px; background: rgba(255, 255, 255, 0.14); display: flex; align-items: center; justify-content: center; font-size: 24px; color: #ffd8b2;">
                    <i class="fas fa-couch"></i>
                </div>
                <div>
                    <div style="font-size: 28px; font-weight: 800; line-height: 1.1;">Join FurniHome</div>
                    <div style="font-size: 14px; color: #f5d2b1; margin-top: 6px;">Create your member account</div>
                </div>
            </div>

            <p style="font-size: 14px; line-height: 1.6; color: rgba(255,255,255,0.88); margin: 0 0 20px 0;">
                Register to enjoy a smoother shopping experience, track orders, manage your wishlist, and unlock rewards made for FurniHome members.
            </p>

            <div style="display: grid; gap: 14px;">
                <div style="display: flex; align-items: center; gap: 12px; background: rgba(255,255,255,0.08); border: 1px solid rgba(255,255,255,0.08); padding: 14px 16px; border-radius: 14px;">
                    <i class="fas fa-circle-check" style="color: #ffd8b2;"></i>
                    <span style="font-size: 14px;">Track your orders anytime</span>
                </div>
                <div style="display: flex; align-items: center; gap: 12px; background: rgba(255,255,255,0.08); border: 1px solid rgba(255,255,255,0.08); padding: 14px 16px; border-radius: 14px;">
                    <i class="fas fa-circle-check" style="color: #ffd8b2;"></i>
                    <span style="font-size: 14px;">Save items to your wishlist</span>
                </div>
                <div style="display: flex; align-items: center; gap: 12px; background: rgba(255,255,255,0.08); border: 1px solid rgba(255,255,255,0.08); padding: 14px 16px; border-radius: 14px;">
                    <i class="fas fa-circle-check" style="color: #ffd8b2;"></i>
                    <span style="font-size: 14px;">Access member rewards and vouchers</span>
                </div>
            </div>

            <div style="margin-top: 20px; font-size: 14px; color: #f5d2b1;">
                Already have an account?
                <a href="/security/login.php" style="color: #fff; font-weight: 700; text-decoration: none;">Sign in here</a>
            </div>
        </div>

        <!-- RIGHT PANEL -->
        <div style="padding: 30px 30px;">
            <div style="margin-bottom: 20px;">
                <h2 style="margin: 0; font-size: 28px; font-weight: 800; color: #111;">Create Account</h2>
                <p style="margin: 8px 0 0 0; color: #7a6a5d; font-size: 14px;">
                    Fill in your details to become a FurniHome member.
                </p>
            </div>

            <?php if (isset($_SESSION['error'])): ?>
                <div style="margin-bottom: 18px;">
                    <?php echo error_message($_SESSION['error']); unset($_SESSION['error']); ?>
                </div>
            <?php endif; ?>

            <?php if (isset($_SESSION['success'])): ?>
                <div style="margin-bottom: 18px;">
                    <?php echo success_message($_SESSION['success']); unset($_SESSION['success']); ?>
                </div>
            <?php endif; ?>

            <form id="registration-form" action="register_process.php" method="post">
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 14px;">
                    <div>
                        <label for="first_name" style="display:block; margin-bottom:8px; font-size:13px; font-weight:700; color:#5f4634;">First Name</label>
                        <?php echo input_field('text', 'first_name', '', [
                            'required' => 'required',
                            'maxlength' => '50',
                            'style' => 'width:100%; padding:12px 14px; border:1px solid #e6d3c2; border-radius:12px; background:#faf7f4; font-size:14px; outline:none;'
                        ]); ?>
                    </div>

                    <div>
                        <label for="last_name" style="display:block; margin-bottom:8px; font-size:13px; font-weight:700; color:#5f4634;">Last Name</label>
                        <?php echo input_field('text', 'last_name', '', [
                            'required' => 'required',
                            'maxlength' => '50',
                            'style' => 'width:100%; padding:12px 14px; border:1px solid #e6d3c2; border-radius:12px; background:#faf7f4; font-size:14px; outline:none;'
                        ]); ?>
                    </div>
                </div>

                <div style="margin-bottom: 14px;">
                    <label for="contact_number" style="display:block; margin-bottom:8px; font-size:13px; font-weight:700; color:#5f4634;">Phone Number</label>
                    <div style="display:flex; align-items:center; border:1px solid #e6d3c2; border-radius:12px; background:#faf7f4; overflow:hidden;">
                        <?php
                        $rawPhone = '';
                        $selectedCode = '+60';
                        $displayPhone = $rawPhone;
                        if (str_starts_with($rawPhone, '065-') || str_starts_with($rawPhone, '+65')) {
                            $selectedCode = '+65';
                            $displayPhone = preg_replace('/^(065-|\+65)/', '', $rawPhone);
                        } elseif (str_starts_with($rawPhone, '062-') || str_starts_with($rawPhone, '+62')) {
                            $selectedCode = '+62';
                            $displayPhone = preg_replace('/^(062-|\+62)/', '', $rawPhone);
                        } else {
                            $displayPhone = preg_replace('/^0/', '', preg_replace('/\D/', '', $rawPhone));
                        }
                        ?>
                        <select id="country_code" style="width: 100px; flex-shrink: 0; padding: 12px 10px; border: none; border-right: 1px solid #e6d3c2; background: transparent; font-size: 14px; outline: none; cursor: pointer; color: #333;">
                            <option value="+60" <?= $selectedCode === '+60' ? 'selected' : '' ?>>🇲🇾 +60</option>
                            <option value="+65" <?= $selectedCode === '+65' ? 'selected' : '' ?>>🇸🇬 +65</option>
                            <option value="+62" <?= $selectedCode === '+62' ? 'selected' : '' ?>>🇮🇩 +62</option>
                        </select>
                        <input type="tel" id="phone_display" placeholder="123456789" value="<?= htmlspecialchars($displayPhone) ?>" required style="flex: 1; min-width: 0; padding: 12px 14px; border: none; background: transparent; font-size: 14px; outline: none; color: #333;">
                        <input type="hidden" name="contact_number" id="real_phone" value="<?= htmlspecialchars($rawPhone) ?>">
                    </div>
                </div>

                <div style="margin-bottom: 14px;">
                    <label for="email" style="display:block; margin-bottom:8px; font-size:13px; font-weight:700; color:#5f4634;">Email <span style="color:#9b8a7b; font-weight:500;">(Optional)</span></label>
                    <?php echo input_field('email', 'email', '', [
                        'style' => 'width:100%; padding:12px 14px; border:1px solid #e6d3c2; border-radius:12px; background:#faf7f4; font-size:14px; outline:none;'
                    ]); ?>
                </div>

                <div style="margin-bottom: 14px;">
                    <label for="password" style="display:block; margin-bottom:8px; font-size:13px; font-weight:700; color:#5f4634;">Password <span style="font-weight:normal; color:#888; font-size:11px;">(8-30 chars, 1 uppercase, 1 number)</span></label>
                    <div style="position: relative;">
                        <?php echo input_field('password', 'password', '', [
                            'id' => 'password',
                            'required' => 'required',
                            'maxlength' => '30',
                            'style' => 'width:100%; padding:12px 45px 12px 14px; border:1px solid #e6d3c2; border-radius:12px; background:#faf7f4; font-size:14px; outline:none;'
                        ]); ?>
                        <i class="fas fa-eye-slash toggle-password" data-target="password" style="position:absolute; right:15px; top:50%; transform:translateY(-50%); cursor:pointer; color:#8a7768;"></i>
                    </div>
                    <div id="strengthBar" style="height: 4px; width: 0%; background: red; transition: 0.3s; margin-top: 6px; border-radius: 3px;"></div>
                </div>

                <div style="margin-bottom: 20px;">
                    <label for="confirm_password" style="display:block; margin-bottom:8px; font-size:13px; font-weight:700; color:#5f4634;">Confirm Password</label>
                    <div style="position: relative;">
                        <?php echo input_field('password', 'confirm_password', '', [
                            'id' => 'confirm_password',
                            'required' => 'required',
                            'maxlength' => '30',
                            'style' => 'width:100%; padding:12px 45px 12px 14px; border:1px solid #e6d3c2; border-radius:12px; background:#faf7f4; font-size:14px; outline:none;'
                        ]); ?>
                        <i class="fas fa-eye-slash toggle-password" data-target="confirm_password" style="position:absolute; right:15px; top:50%; transform:translateY(-50%); cursor:pointer; color:#8a7768;"></i>
                    </div>
                </div>

            <div style="margin-bottom: 20px;">
                <div class="g-recaptcha" data-sitekey="6Lf5k8IsAAAAAEV6s0iOgurKucEHvLgxiS3hbM61"></div>
            </div>

                <div style="display:flex; gap:10px; flex-wrap:wrap; margin-top: 6px;">
                    <button type="submit" class="btn btn-success" style="padding:12px 20px; border-radius:12px; font-weight:700; font-size:15px; background:#6b2c00; border:none; color:#fff; flex:1;">
                        <i class="fas fa-user-plus"></i> Register
                    </button>

                    <button type="button" onclick="history.back()" class="btn btn-secondary" style="padding:12px 20px; border-radius:12px; font-weight:700; font-size:15px; flex:1;">
                        <i class="fas fa-arrow-left"></i> Back
                    </button>
                </div>
            </form>
        </div>
    </div>
</main>

<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
$(document).ready(function() {
    $('.toggle-password').on('click', function() {
        const targetId = $(this).data('target');
        const input = $('#' + targetId).length ? $('#' + targetId) : $('input[name="' + targetId + '"]');

        if (input.length && input.attr('type') === 'password') {
            input.attr('type', 'text');
            $(this).removeClass('fa-eye-slash').addClass('fa-eye');
        } else if (input.length) {
            input.attr('type', 'password');
            $(this).removeClass('fa-eye').addClass('fa-eye-slash');
        }
    });

    const phoneDisplay = document.getElementById('phone_display');
    const countryCode = document.getElementById('country_code');
    const realPhone = document.getElementById('real_phone');
    
    function updateRealPhone() {
        if (!phoneDisplay || !countryCode || !realPhone) return;
        
        let digits = phoneDisplay.value.replace(/\D/g, '');
        let code = countryCode.value;
        
        if (code === '+60') {
            if (digits.length > 2) {
                realPhone.value = '0' + digits.substring(0, 2) + '-' + digits.substring(2);
            } else if (digits.length > 0) {
                realPhone.value = '0' + digits;
            } else {
                realPhone.value = '';
            }
        } else {
            let paddedCode = code.replace('+', '0');
            realPhone.value = digits.length > 0 ? paddedCode + '-' + digits : '';
        }
        phoneDisplay.value = digits; 
    }

    if (phoneDisplay) phoneDisplay.addEventListener('input', updateRealPhone);
    if (countryCode) countryCode.addEventListener('change', updateRealPhone);
    
    updateRealPhone();

    // Password match validation
    $('#registration-form').on('submit', function(e) {
        $('.pwd-error').remove();
        const pwd = $('#password').val();
        const confirmPwd = $('#confirm_password').val();
        
        if (pwd.length < 8 || pwd.length > 30 || !/[A-Z]/.test(pwd) || !/[0-9]/.test(pwd)) {
            e.preventDefault();
            Swal.fire({
                icon: 'warning',
                title: 'Invalid Password',
                text: 'Password must be between 8 and 30 characters long, contain at least one uppercase letter and one number.',
                confirmButtonColor: '#6b2c00'
            });
            return;
        }

        if (pwd !== confirmPwd) {
            e.preventDefault();
            $('#confirm_password').parent().after('<div class="pwd-error" style="color: #dc3545; font-size: 13px; margin-top: 5px; font-weight: 600;">Passwords do not match!</div>');
        }
    });

    // Clear error message dynamically when typing again
    $('#password, #confirm_password').on('input', function() {
        $('.pwd-error').remove();
    });

    // Password strength meter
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
});
</script>
</body>
</html>