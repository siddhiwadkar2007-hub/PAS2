<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/database.php';

if (isset($_SESSION['user_id']) && isset($_SESSION['role_key'])) {
    require_once __DIR__ . '/config/auth.php';
    redirectUserToDashboard($_SESSION['role_key']);
}

$errorMsg = '';
if (isset($_GET['error'])) {
    if ($_GET['error'] === 'invalid_credentials') {
        $errorMsg = 'Incorrect Login Details.';
    } elseif ($_GET['error'] === 'role_mismatch') {
        $errorMsg = 'Please choose the correct login role.';
    } elseif ($_GET['error'] === 'role_not_assigned') {
        $roleNameMap = [
            'class_teacher' => 'Class Teacher',
            'gfm' => 'GFM',
            'faculty' => 'Subject Teacher',
            'hod' => 'HOD',
            'admin' => 'Administrator'
        ];
        $targetRole = $_GET['role'] ?? '';
        $roleTitle = $roleNameMap[$targetRole] ?? 'the selected';
        $errorMsg = "Access Denied: You are not assigned to the {$roleTitle} role.";
    } elseif ($_GET['error'] === 'unauthorized') {
        $errorMsg = 'Please login to access the system.';
    } elseif ($_GET['error'] === 'logout') {
        $successMsg = 'You have been logged out successfully.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Practical Assessment ERP</title>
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
            <!-- ENHANCED CIRCULAR LOGO BADGE -->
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

        <!-- REVERSED SVG CURVE matching background color #f1f5f9 perfectly -->
        <svg class="panel-curve-svg-reversed" viewBox="0 0 100 100" preserveAspectRatio="none">
            <path d="M 100,0 Q 20,50 100,100 L 100,0 Z" fill="#f1f5f9" />
        </svg>
    </div>

    <!-- RIGHT LIGHT PANEL (50% WIDTH, PERFECT FIT AT 100% ZOOM) -->
    <div class="right-light-panel">
        <div class="login-wrapper-inner">
            
            <!-- ROLE SELECTION HEADING & INSTRUCTION -->
            <div class="role-selection-header text-center mb-2">
                <span class="role-select-badge">
                    <i class="bi bi-person-badge-fill me-1"></i> Select Your Role Below
                </span>
            </div>

            <!-- COMPACT ROLE SELECTOR GRID -->
            <div class="role-selector-container mb-2">
                <div class="role-grid">
                    <div class="role-box active" data-role="admin" onclick="selectRole(this, 'admin')">
                        <i class="bi bi-shield-lock-fill role-box-icon"></i>
                        <span class="role-box-title">Admin</span>
                    </div>
                    <div class="role-box" data-role="hod" onclick="selectRole(this, 'hod')">
                        <i class="bi bi-person-badge-fill role-box-icon"></i>
                        <span class="role-box-title">HOD</span>
                    </div>
                    <div class="role-box" data-role="gfm" onclick="selectRole(this, 'gfm')">
                        <i class="bi bi-person-heart role-box-icon"></i>
                        <span class="role-box-title">GFM</span>
                    </div>
                    <div class="role-box" data-role="class_teacher" onclick="selectRole(this, 'class_teacher')">
                        <i class="bi bi-easel-fill role-box-icon"></i>
                        <span class="role-box-title">Class Teacher</span>
                    </div>
                    <div class="role-box" data-role="faculty" onclick="selectRole(this, 'faculty')">
                        <i class="bi bi-book-half role-box-icon"></i>
                        <span class="role-box-title">Subject Teacher</span>
                    </div>
                    <div class="role-box" data-role="student" onclick="selectRole(this, 'student')">
                        <i class="bi bi-mortarboard-fill role-box-icon"></i>
                        <span class="role-box-title">Student</span>
                    </div>
                    <div class="role-box" data-role="parent" onclick="selectRole(this, 'parent')">
                        <i class="bi bi-people-fill role-box-icon"></i>
                        <span class="role-box-title">Parent</span>
                    </div>
                </div>
            </div>

            <!-- COMPACT PROFESSIONAL LOGIN CARD -->
            <div class="login-form-card">
                <div class="login-card-title-area">
                    <h3 id="dynamicRoleHeading">Admin Login</h3>
                    <p>Welcome Back! Please login to continue.</p>
                </div>

                <?php if (!empty($errorMsg)): ?>
                    <div class="alert alert-danger d-flex align-items-center py-1.5 px-3 mb-2" role="alert">
                        <i class="bi bi-exclamation-triangle-fill me-2 fs-6"></i>
                        <div class="small"><?php echo htmlspecialchars($errorMsg); ?></div>
                    </div>
                <?php endif; ?>

                <?php if (isset($successMsg)): ?>
                    <div class="alert alert-success d-flex align-items-center py-1.5 px-3 mb-2" role="alert">
                        <i class="bi bi-check-circle-fill me-2 fs-6"></i>
                        <div class="small"><?php echo htmlspecialchars($successMsg); ?></div>
                    </div>
                <?php endif; ?>

                <form action="<?php echo BASE_URL; ?>modules/authentication/login.php" method="POST" id="loginForm">
                    <input type="hidden" name="role_key" id="role_key" value="admin" required>

<?php
$rememberedUsername = $_COOKIE['remember_username'] ?? '';
$rememberedRole = $_COOKIE['remember_role'] ?? '';
?>

                    <div class="form-group-custom mb-2">
                        <label for="username" class="field-label" id="usernameLabel">Username / PRN / Emp ID</label>
                        <div class="field-input-wrap">
                            <i class="bi bi-person field-icon"></i>
                            <input type="text" name="username" id="username" class="field-input" placeholder="Enter Username, PRN, or Emp ID" value="<?php echo htmlspecialchars($rememberedUsername); ?>" required>
                        </div>
                    </div>

                    <div class="form-group-custom mb-2">
                        <label for="password" class="field-label">Password</label>
                        <div class="field-input-wrap">
                            <i class="bi bi-lock field-icon"></i>
                            <input type="password" name="password" id="password" class="field-input" placeholder="Enter Password" required>
                            <button type="button" class="password-toggle-btn" id="togglePasswordBtn" onclick="togglePasswordVisibility()">
                                <i class="bi bi-eye-slash" id="togglePasswordIcon"></i>
                            </button>
                        </div>
                    </div>

                    <div class="form-options-row d-flex justify-content-between align-items-center mb-3">
                        <label class="remember-checkbox-label">
                            <input type="checkbox" name="remember_me" id="remember_me" value="1" <?php echo !empty($rememberedUsername) ? 'checked' : ''; ?>>
                            <span>Remember Me</span>
                        </label>
                        <a href="<?php echo BASE_URL; ?>modules/authentication/forgot_password.php" class="forgot-pwd-link">Forgot Password?</a>
                    </div>

                    <button type="submit" class="submit-login-btn mt-3" id="submitLoginBtn">
                        Sign In as Admin
                    </button>
                </form>

                <div class="demo-creds-footer" id="demoCredsFooter">
                    Default Test Credentials (Password: <code>password123</code>)<br>
                    <strong>Admin:</strong> admin | <strong>HOD:</strong> hod | <strong>GFM:</strong> gfm | <strong>Faculty:</strong> pravin.sangle | <strong>Student / Parent:</strong> 125UEC1160
                </div>
            </div>

            <div class="copyright-footer text-center mt-2 text-muted">
                &copy; <?php echo date('Y'); ?> Zeal College of Engineering &amp; Research
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script>
const roleTitles = {
    'admin': 'Admin Login',
    'hod': 'HOD Login',
    'gfm': 'GFM Login',
    'class_teacher': 'Class Teacher Login',
    'faculty': 'Subject Teacher Login',
    'student': 'Student Login',
    'parent': 'Parent Login'
};

const roleFieldLabels = {
    'admin': 'Username / PRN / Emp ID',
    'hod': 'Username / PRN / Emp ID',
    'gfm': 'Username / PRN / Emp ID',
    'class_teacher': 'Username / PRN / Emp ID',
    'faculty': 'Username / PRN / Emp ID',
    'student': 'Student PRN / Username',
    'parent': 'Student Username (ZPRN)'
};

const roleFieldPlaceholders = {
    'admin': 'Enter Username, PRN, or Emp ID',
    'hod': 'Enter Username, PRN, or Emp ID',
    'gfm': 'Enter Username, PRN, or Emp ID',
    'class_teacher': 'Enter Username, PRN, or Emp ID',
    'faculty': 'Enter Username, PRN, or Emp ID',
    'student': 'Enter Student PRN or Username',
    'parent': 'Enter Student Username (ZPRN)'
};

function selectRole(cardElem, roleKey) {
    document.querySelectorAll('.role-box').forEach(c => c.classList.remove('active'));
    cardElem.classList.add('active');
    document.getElementById('role_key').value = roleKey;
    
    let headingElem = document.getElementById('dynamicRoleHeading');
    let btnElem = document.getElementById('submitLoginBtn');
    let labelElem = document.getElementById('usernameLabel');
    let inputElem = document.getElementById('username');

    if (headingElem && roleTitles[roleKey]) {
        headingElem.textContent = roleTitles[roleKey];
    }
    if (btnElem && roleTitles[roleKey]) {
        btnElem.textContent = roleTitles[roleKey] === 'Student Login' ? 'Student Login' : ('Sign In as ' + roleTitles[roleKey].replace(' Login', ''));
    }
    if (labelElem && roleFieldLabels[roleKey]) {
        labelElem.textContent = roleFieldLabels[roleKey];
    }
    if (inputElem && roleFieldPlaceholders[roleKey]) {
        inputElem.placeholder = roleFieldPlaceholders[roleKey];
    }
}

function togglePasswordVisibility() {
    let pwdInput = document.getElementById('password');
    let icon = document.getElementById('togglePasswordIcon');
    if (pwdInput.type === 'password') {
        pwdInput.type = 'text';
        icon.classList.remove('bi-eye-slash');
        icon.classList.add('bi-eye');
    } else {
        pwdInput.type = 'password';
        icon.classList.remove('bi-eye');
        icon.classList.add('bi-eye-slash');
    }
}

document.addEventListener('DOMContentLoaded', function() {
    let rememberedRole = "<?php echo htmlspecialchars($rememberedRole); ?>";
    if (rememberedRole) {
        let card = document.querySelector(`.role-box[data-role="${rememberedRole}"]`);
        if (card) {
            selectRole(card, rememberedRole);
        }
    }
});
</script>
</body>
</html>
