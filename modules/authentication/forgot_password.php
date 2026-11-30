<?php
$pageTitle = "Forgot Password - Practical Assessment ERP";
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../includes/functions.php';
require_once __DIR__ . '/../../includes/smtp_mailer.php';

$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = sanitizeInput($_POST['email'] ?? '');
    if (!empty($email) && filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $pdo = getDBConnection();
        $stmt = $pdo->prepare("SELECT id, username, email FROM users WHERE email = ? LIMIT 1");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user) {
            // Generate 6-digit numeric OTP
            $otpCode = sprintf('%06d', mt_rand(100000, 999999));

            // Clear old reset tokens for this email
            $delStmt = $pdo->prepare("DELETE FROM password_resets WHERE email = ?");
            $delStmt->execute([$user['email']]);

            // Save new 6-digit OTP in database with 15 minutes expiration
            $insStmt = $pdo->prepare("INSERT INTO password_resets (email, token, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 15 MINUTE))");
            $insStmt->execute([$user['email'], $otpCode]);

            // Dispatch OTP Email via SMTP
            sendOTPEmail($user['email'], $user['username'], $otpCode);
            logAudit('FORGOT_PASSWORD_OTP_SENT', "Password reset OTP sent to: {$email}");
        }

        // Store email in session for OTP verification
        $_SESSION['reset_otp_email'] = $email;

        // Redirect to OTP Verification & Password Reset Page
        header("Location: " . BASE_URL . "modules/authentication/reset_password.php?email=" . urlencode($email) . "&sent=1");
        exit;
    } else {
        $message = "Please enter a valid registered email address.";
        $messageType = "warning";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password - Practical Assessment ERP</title>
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
        <div class="login-wrapper-inner">
            <div class="login-form-card">
                <div class="login-card-title-area text-center mb-3">
                    <div class="logo-badge mb-2" style="width: 56px; height: 56px; font-size: 1.4rem; margin: 0 auto 0.5rem auto;">
                        <i class="bi bi-shield-lock-fill"></i>
                    </div>
                    <h3>OTP Password Reset</h3>
                    <p>Enter registered email address to receive 6-digit OTP code</p>
                </div>

                <?php if (!empty($message)): ?>
                    <div class="alert alert-<?php echo $messageType; ?> mb-3 text-start small" role="alert">
                        <i class="bi bi-info-circle-fill me-2"></i> <?php echo $message; ?>
                    </div>
                <?php endif; ?>

                <form action="<?php echo BASE_URL; ?>modules/authentication/forgot_password.php" method="POST">
                    <div class="form-group-custom mb-3">
                        <label class="field-label">Registered Email Address</label>
                        <div class="field-input-wrap">
                            <i class="bi bi-envelope field-icon"></i>
                            <input type="email" name="email" class="field-input" placeholder="user@zeal.edu.in" required>
                        </div>
                    </div>

                    <button type="submit" class="submit-login-btn mb-3">
                        <i class="bi bi-send me-1"></i> Send OTP Code &rarr;
                    </button>
                    <div class="text-center">
                        <a href="<?php echo BASE_URL; ?>login.php" class="forgot-pwd-link">&larr; Back to Login</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

</body>
</html>
