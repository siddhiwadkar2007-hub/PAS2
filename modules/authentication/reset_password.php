<?php
$pageTitle = "Verify OTP & Reset Password - Practical Assessment ERP";
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';

$pdo = getDBConnection();
$message = '';
$messageType = '';
$email = sanitizeInput($_GET['email'] ?? $_POST['email'] ?? $_SESSION['reset_otp_email'] ?? '');
$token = sanitizeInput($_GET['token'] ?? $_POST['otp_code'] ?? '');
$sent = isset($_GET['sent']) && $_GET['sent'] == 1;

if ($sent && empty($message)) {
    $message = "If an account with that email exists, a 6-digit OTP code has been sent to <strong>" . htmlspecialchars($email) . "</strong>. Please verify your OTP below to enter a new password.";
    $messageType = "info";
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Handle AJAX request for OTP Verification
    if (isset($_POST['action']) && $_POST['action'] === 'verify_otp') {
        header('Content-Type: application/json');
        $email = sanitizeInput($_POST['email'] ?? '');
        $otpCode = sanitizeInput($_POST['otp_code'] ?? '');

        if (empty($email)) {
            echo json_encode(['success' => false, 'message' => 'Please enter your registered email address.']);
            exit;
        }
        if (empty($otpCode) || strlen($otpCode) !== 6) {
            echo json_encode(['success' => false, 'message' => 'Please enter a valid 6-digit OTP code.']);
            exit;
        }

        $chkStmt = $pdo->prepare("SELECT id FROM password_resets WHERE email = ? AND token = ? AND expires_at >= NOW() LIMIT 1");
        $chkStmt->execute([$email, $otpCode]);
        $validOtp = $chkStmt->fetch();

        if ($validOtp) {
            echo json_encode(['success' => true, 'message' => 'OTP verified successfully! You can now enter your new password.']);
        } else {
            echo json_encode(['success' => false, 'message' => 'Invalid or expired 6-digit OTP code. Please check your inbox or request a new OTP.']);
        }
        exit;
    }

    $email = sanitizeInput($_POST['email'] ?? '');
    $otpCode = sanitizeInput($_POST['otp_code'] ?? '');
    $newPassword = $_POST['new_password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    // Server-side strong password policy validations
    if (empty($email)) {
        $message = "Please enter your registered email address.";
        $messageType = "danger";
    } elseif (empty($otpCode)) {
        $message = "Please enter a valid 6-digit OTP code or reset token.";
        $messageType = "warning";
    } elseif (strlen($newPassword) < 8) {
        $message = "Password must be at least 8 characters long.";
        $messageType = "danger";
    } elseif (!preg_match('/[A-Z]/', $newPassword)) {
        $message = "Password must contain at least one uppercase letter (A-Z).";
        $messageType = "danger";
    } elseif (!preg_match('/[a-z]/', $newPassword)) {
        $message = "Password must contain at least one lowercase letter (a-z).";
        $messageType = "danger";
    } elseif (!preg_match('/[0-9]/', $newPassword)) {
        $message = "Password must contain at least one number (0-9).";
        $messageType = "danger";
    } elseif (!preg_match('/[@#$%^&*!_?~-]/', $newPassword) && !preg_match('/[^A-Za-z0-9]/', $newPassword)) {
        $message = "Password must contain at least one special character (@, #, $, %, &, *, !, ?, _).";
        $messageType = "danger";
    } elseif (preg_match('/\s/', $newPassword)) {
        $message = "Password cannot contain spaces.";
        $messageType = "danger";
    } elseif ($newPassword !== $confirmPassword) {
        $message = "New Password and Confirm Password do not match.";
        $messageType = "danger";
    } else {
        // Fetch user record to verify previous password difference
        $userStmt = $pdo->prepare("SELECT id, username, password FROM users WHERE email = ? LIMIT 1");
        $userStmt->execute([$email]);
        $userObj = $userStmt->fetch();

        if ($userObj && password_verify($newPassword, $userObj['password'])) {
            $message = "Your new password must be different from your previous password.";
            $messageType = "danger";
        } else {
            // Validate OTP and Expiration in database
            $chkStmt = $pdo->prepare("SELECT id FROM password_resets WHERE email = ? AND token = ? AND expires_at >= NOW() LIMIT 1");
            $chkStmt->execute([$email, $otpCode]);
            $validOtp = $chkStmt->fetch();

            if ($validOtp) {
                // Hash and update password in users database table
                $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
                $stmt = $pdo->prepare("UPDATE users SET password = ? WHERE email = ?");
                $stmt->execute([$hashedPassword, $email]);

                // Clean up consumed OTP token
                $delToken = $pdo->prepare("DELETE FROM password_resets WHERE email = ?");
                $delToken->execute([$email]);

                unset($_SESSION['reset_otp_email']);

                logAudit('RESET_PASSWORD_OTP_SUCCESS', "Password reset via OTP successfully for: {$email}");
                $message = "Your password has been reset successfully! You can now log in using your new password.";
                $messageType = "success";
            } else {
                $message = "Invalid or expired 6-digit OTP code. Please check your email inbox or request a new OTP.";
                $messageType = "danger";
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verify OTP &amp; Reset Password - Practical Assessment ERP</title>
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Bootstrap Icons -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css" rel="stylesheet">
    <!-- Custom Login CSS -->
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>assets/css/style.css">
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>assets/css/login.css">
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>assets/css/responsive.css">
</head>
<body class="split-login-body">

<div class="split-login-wrapper">
    <!-- LEFT BLUE PANEL (50% WIDTH) -->
    <div class="left-blue-panel">
        <div class="blue-panel-inner text-center">
            <!-- CIRCULAR LOGO BADGE -->
            <div class="college-logo-container mb-2">
                <img src="<?php echo BASE_URL; ?>assets/images/zeal_logo.png" alt="Zeal Education Society" class="college-logo-img">
            </div>

            <!-- COLLEGE NAME & DETAILS -->
            <h1 class="college-name-heading">ZEAL COLLEGE OF ENGINEERING &amp; RESEARCH, PUNE - 41</h1>
            <p class="college-sub-text">(An Autonomous Institute Affiliated to Savitribai Phule Pune University)</p>

            <div class="accreditation-line mb-2">
                <strong>NAAC Accredited with A+ Grade</strong> &nbsp;|&nbsp; ISO 21001:2018
            </div>

            <!-- DEPARTMENT BADGE -->
            <div class="dept-badge-pill mb-2">
                <i class="bi bi-cpu-fill me-2"></i> Department of Electronics &amp; Computer Engineering
            </div>

            <div class="custom-divider my-2">
                <span class="divider-icon-box"><i class="bi bi-flask-fill"></i></span>
            </div>

            <!-- SYSTEM TITLE & TAGLINE -->
            <h2 class="system-title-heading">Practical Assessment &amp; Laboratory Performance Management System</h2>
            <p class="system-tagline">Smart. Transparent. Accurate.</p>
        </div>

        <!-- REVERSED SVG CURVE -->
        <svg class="panel-curve-svg-reversed" viewBox="0 0 100 100" preserveAspectRatio="none">
            <path d="M 100,0 Q 20,50 100,100 L 100,0 Z" fill="#f1f5f9" />
        </svg>
    </div>

    <!-- RIGHT LIGHT PANEL -->
    <div class="right-light-panel">
        <div class="login-wrapper-inner" style="max-width: 440px;">
            <div class="login-form-card" style="padding: 1.1rem 1.4rem;">
                <div class="login-card-title-area text-center mb-2">
                    <div class="logo-badge mb-2" style="width: 46px; height: 46px; font-size: 1.2rem; margin: 0 auto 0.3rem auto;">
                        <i class="bi bi-shield-check"></i>
                    </div>
                    <h3 style="font-size: 1.15rem; margin-bottom: 2px;">Verify OTP &amp; Set Password</h3>
                    <p style="font-size: 0.74rem; margin: 0;">Enter 6-digit OTP code, verify OTP, and create a new password</p>
                </div>

                <?php if (!empty($message)): ?>
                    <div class="alert alert-<?php echo $messageType; ?> mb-2 p-2 text-start small" role="alert" style="font-size: 0.75rem;">
                        <div><i class="bi bi-info-circle-fill me-1"></i> <?php echo $message; ?></div>
                        <?php if ($messageType === 'success'): ?>
                            <div class="mt-2 pt-2 border-top">
                                <a href="<?php echo BASE_URL; ?>login.php" class="submit-login-btn text-center d-block text-white text-decoration-none fw-bold">
                                    <i class="bi bi-box-arrow-in-right me-1"></i> Proceed to Login &rarr;
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <?php if ($messageType !== 'success'): ?>
                    <form action="<?php echo BASE_URL; ?>modules/authentication/reset_password.php" method="POST" id="resetPasswordForm">
                        <div class="form-group-custom mb-1">
                            <label class="field-label" style="font-size: 0.7rem;">Registered Email Address</label>
                            <div class="field-input-wrap">
                                <i class="bi bi-envelope field-icon"></i>
                                <input type="email" name="email" id="email" class="field-input" value="<?php echo htmlspecialchars($email); ?>" placeholder="user@zeal.edu.in" required style="padding-top: 0.35rem; padding-bottom: 0.35rem;">
                            </div>
                        </div>

                        <div class="form-group-custom mb-1">
                            <label class="field-label" style="font-size: 0.7rem;">6-Digit OTP Code <span class="text-danger">*</span></label>
                            <div class="field-input-wrap">
                                <i class="bi bi-key-fill field-icon"></i>
                                <input type="text" name="otp_code" id="otp_code" class="field-input fw-bold" value="<?php echo htmlspecialchars($token); ?>" placeholder="e.g. 482915" maxlength="6" pattern="[0-9]{6}" required autocomplete="off" style="letter-spacing: 4px; font-size: 0.95rem; padding-top: 0.35rem; padding-bottom: 0.35rem;">
                            </div>
                        </div>

                        <!-- VERIFY OTP BUTTON ABOVE ENTER PASSWORD -->
                        <div class="mb-2">
                            <button type="button" id="verify_otp_btn" class="btn btn-outline-primary btn-sm w-100 fw-bold py-1" style="border-radius: 6px; font-size: 0.82rem;">
                                <i class="bi bi-shield-check me-1"></i> Verify OTP
                            </button>
                            <div id="otp_status_msg" class="mt-1"></div>
                        </div>

                        <div class="form-group-custom mb-1">
                            <label for="new_password" class="field-label" style="font-size: 0.7rem;">New Password <span class="text-danger">*</span></label>
                            <div class="field-input-wrap">
                                <i class="bi bi-lock field-icon"></i>
                                <input type="password" name="new_password" id="new_password" class="field-input" placeholder="Enter New Password" required minlength="8" disabled style="padding-top: 0.35rem; padding-bottom: 0.35rem; background-color: #f8f9fa;">
                                <button type="button" class="password-toggle-btn" onclick="togglePassword('new_password', 'icon1')">
                                    <i class="bi bi-eye-slash" id="icon1"></i>
                                </button>
                            </div>
                        </div>

                        <div class="form-group-custom mb-1">
                            <label for="confirm_password" class="field-label" style="font-size: 0.7rem;">Confirm New Password <span class="text-danger">*</span></label>
                            <div class="field-input-wrap">
                                <i class="bi bi-check2-circle field-icon"></i>
                                <input type="password" name="confirm_password" id="confirm_password" class="field-input" placeholder="Re-enter New Password" required minlength="8" disabled style="padding-top: 0.35rem; padding-bottom: 0.35rem; background-color: #f8f9fa;">
                                <button type="button" class="password-toggle-btn" onclick="togglePassword('confirm_password', 'icon2')">
                                    <i class="bi bi-eye-slash" id="icon2"></i>
                                </button>
                            </div>
                        </div>

                        <!-- Password Security Requirement Note (Single Sentence) -->
                        <div class="mb-2 text-start">
                            <small class="text-muted d-block" style="font-size: 0.72rem; line-height: 1.25;">
                                <i class="bi bi-shield-check text-primary me-1"></i>
                                <strong>Password Requirement:</strong> Min 8 chars with uppercase (A-Z), lowercase (a-z), number (0-9), special char (@,#,$,%), no spaces, and match confirm password.
                            </small>
                        </div>

                        <button type="submit" id="reset_submit_btn" class="btn btn-secondary mb-2 fw-bold w-100 py-2" disabled style="border-radius: 8px; font-size: 0.88rem;">
                            <i class="bi bi-key-fill me-1"></i> Change Password
                        </button>
                    </form>
                <?php endif; ?>

                <div class="d-flex justify-content-between align-items-center mt-2 pt-2 border-top">
                    <a href="<?php echo BASE_URL; ?>modules/authentication/forgot_password.php" class="forgot-pwd-link">
                        <i class="bi bi-arrow-repeat me-1"></i> Resend OTP
                    </a>
                    <a href="<?php echo BASE_URL; ?>login.php" class="forgot-pwd-link">&larr; Back to Login</a>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
let isOtpVerified = false;

function togglePassword(inputId, iconId) {
    let input = document.getElementById(inputId);
    let icon = document.getElementById(iconId);
    if (input.type === 'password') {
        input.type = 'text';
        icon.classList.remove('bi-eye-slash');
        icon.classList.add('bi-eye');
    } else {
        input.type = 'password';
        icon.classList.remove('bi-eye');
        icon.classList.add('bi-eye-slash');
    }
}

function validatePasswordForm() {
    const newPass = document.getElementById('new_password') ? document.getElementById('new_password').value : '';
    const confirmPass = document.getElementById('confirm_password') ? document.getElementById('confirm_password').value : '';
    const resetBtn = document.getElementById('reset_submit_btn');

    const isLengthValid = newPass.length >= 8;
    const isUpperValid = /[A-Z]/.test(newPass);
    const isLowerValid = /[a-z]/.test(newPass);
    const isNumberValid = /[0-9]/.test(newPass);
    const isSpecialValid = /[@#$%^&*!_?~-]/.test(newPass) || /[^A-Za-z0-9\s]/.test(newPass);
    const isNoSpaceValid = !/\s/.test(newPass) && newPass.length > 0;
    const isMatchValid = newPass.length > 0 && confirmPass.length > 0 && newPass === confirmPass;

    const allValid = isOtpVerified && isLengthValid && isUpperValid && isLowerValid && isNumberValid && isSpecialValid && isNoSpaceValid && isMatchValid;

    if (resetBtn) {
        resetBtn.disabled = !allValid;
        if (allValid) {
            resetBtn.className = 'submit-login-btn mb-2 fw-bold w-100 py-2';
        } else {
            resetBtn.className = 'btn btn-secondary mb-2 fw-bold w-100 py-2';
        }
    }
}

function verifyOTP() {
    const emailInput = document.getElementById('email');
    const otpInput = document.getElementById('otp_code');
    const verifyBtn = document.getElementById('verify_otp_btn');
    const statusMsg = document.getElementById('otp_status_msg');
    const newPassInput = document.getElementById('new_password');
    const confirmPassInput = document.getElementById('confirm_password');

    const email = emailInput ? emailInput.value.trim() : '';
    const otpCode = otpInput ? otpInput.value.trim() : '';

    if (!email) {
        statusMsg.innerHTML = '<div class="alert alert-danger p-1 px-2 small mb-0" style="font-size:0.75rem;"><i class="bi bi-exclamation-triangle-fill me-1"></i> Please enter your email address.</div>';
        return;
    }
    if (!otpCode || otpCode.length !== 6 || !/^\d{6}$/.test(otpCode)) {
        statusMsg.innerHTML = '<div class="alert alert-danger p-1 px-2 small mb-0" style="font-size:0.75rem;"><i class="bi bi-exclamation-triangle-fill me-1"></i> Please enter a valid 6-digit OTP code.</div>';
        return;
    }

    verifyBtn.disabled = true;
    verifyBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Verifying...';
    statusMsg.innerHTML = '';

    const formData = new FormData();
    formData.append('action', 'verify_otp');
    formData.append('email', email);
    formData.append('otp_code', otpCode);

    fetch('<?php echo BASE_URL; ?>modules/authentication/reset_password.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            isOtpVerified = true;
            statusMsg.innerHTML = '<div class="alert alert-success p-1 px-2 small mb-0" style="font-size:0.75rem;"><i class="bi bi-check-circle-fill me-1"></i> ' + data.message + '</div>';
            
            verifyBtn.className = 'btn btn-success btn-sm w-100 fw-bold py-1';
            verifyBtn.innerHTML = '<i class="bi bi-check-circle-fill me-1"></i> OTP Verified';
            verifyBtn.disabled = true;

            if (otpInput) otpInput.readOnly = true;
            if (emailInput) emailInput.readOnly = true;

            if (newPassInput) {
                newPassInput.disabled = false;
                newPassInput.style.backgroundColor = '#ffffff';
            }
            if (confirmPassInput) {
                confirmPassInput.disabled = false;
                confirmPassInput.style.backgroundColor = '#ffffff';
            }
            if (newPassInput) newPassInput.focus();
            validatePasswordForm();
        } else {
            isOtpVerified = false;
            statusMsg.innerHTML = '<div class="alert alert-danger p-1 px-2 small mb-0" style="font-size:0.75rem;"><i class="bi bi-exclamation-triangle-fill me-1"></i> ' + data.message + '</div>';
            verifyBtn.disabled = false;
            verifyBtn.innerHTML = '<i class="bi bi-shield-check me-1"></i> Verify OTP';
            validatePasswordForm();
        }
    })
    .catch(err => {
        isOtpVerified = false;
        statusMsg.innerHTML = '<div class="alert alert-danger p-1 px-2 small mb-0" style="font-size:0.75rem;"><i class="bi bi-exclamation-triangle-fill me-1"></i> Error verifying OTP. Please try again.</div>';
        verifyBtn.disabled = false;
        verifyBtn.innerHTML = '<i class="bi bi-shield-check me-1"></i> Verify OTP';
        validatePasswordForm();
    });
}

document.addEventListener('DOMContentLoaded', function() {
    const newPassInput = document.getElementById('new_password');
    const confirmPassInput = document.getElementById('confirm_password');
    const verifyBtn = document.getElementById('verify_otp_btn');
    const otpInput = document.getElementById('otp_code');

    if (newPassInput) newPassInput.addEventListener('input', validatePasswordForm);
    if (confirmPassInput) confirmPassInput.addEventListener('input', validatePasswordForm);
    if (verifyBtn) verifyBtn.addEventListener('click', verifyOTP);

    if (otpInput) {
        otpInput.addEventListener('keypress', function(e) {
            if (e.key === 'Enter') {
                e.preventDefault();
                if (!isOtpVerified) {
                    verifyOTP();
                }
            }
        });
    }

    validatePasswordForm();
});
</script>
</body>
</html>

