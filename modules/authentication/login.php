<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: " . BASE_URL . "login.php");
    exit();
}

$inputRole = sanitizeInput($_POST['role_key'] ?? '');
$inputUsername = sanitizeInput($_POST['username'] ?? '');
$inputPassword = $_POST['password'] ?? '';

if (empty($inputRole) || empty($inputUsername) || empty($inputPassword)) {
    header("Location: " . BASE_URL . "login.php?error=invalid_credentials");
    exit();
}

$pdo = getDBConnection();

$user = false;

// If input role is parent, attempt Parent User account lookup via Student ZPRN / Student Username / Parent Username / Email
if ($inputRole === 'parent') {
    $query = "
        SELECT u.id, u.username, u.password, u.email, u.role_key, u.status 
        FROM users u 
        LEFT JOIN parents p ON u.id = p.user_id 
        LEFT JOIN students s ON p.student_id = s.id 
        LEFT JOIN users u_student ON s.user_id = u_student.id 
        WHERE u.role_key = 'parent' 
          AND (u.username = ? OR u.email = ? OR s.prn = ? OR s.roll_no = ? OR u_student.username = ?)
        LIMIT 1
    ";
    $stmt = $pdo->prepare($query);
    $stmt->execute([$inputUsername, $inputUsername, $inputUsername, $inputUsername, $inputUsername]);
    $user = $stmt->fetch();
}

// Fallback to standard User lookup by username, email, PRN, Roll No, or Emp ID
if (!$user) {
    $query = "
        SELECT u.id, u.username, u.password, u.email, u.role_key, u.status 
        FROM users u 
        LEFT JOIN students s ON u.id = s.user_id 
        LEFT JOIN staff_profiles sp ON u.id = sp.user_id 
        WHERE (u.username = ? OR u.email = ? OR s.prn = ? OR s.roll_no = ? OR sp.emp_id = ?)
        LIMIT 1
    ";
    $stmt = $pdo->prepare($query);
    $stmt->execute([$inputUsername, $inputUsername, $inputUsername, $inputUsername, $inputUsername]);
    $user = $stmt->fetch();
}

$isPasswordValid = false;
if ($user) {
    if (password_verify($inputPassword, $user['password'])) {
        $isPasswordValid = true;
    } elseif ($user['role_key'] === 'student') {
        // Fallback check for standard student default credentials (password123, Student@123, 123456)
        if (in_array($inputPassword, ['password123', 'Student@123', '123456']) &&
            (password_verify('password123', $user['password']) || password_verify('Student@123', $user['password']))) {
            $isPasswordValid = true;
        }
    }
}

if (!$user || !$isPasswordValid) {
    logAudit('LOGIN_FAILED', "Failed login attempt for username: {$inputUsername}");
    header("Location: " . BASE_URL . "login.php?error=invalid_credentials");
    exit();
}

if ($user['status'] !== 'active') {
    header("Location: " . BASE_URL . "login.php?error=invalid_credentials");
    exit();
}

/**
 * Multi-Role Authorization Check for Faculty and Staff
 */
function isUserAuthorizedForRole($user, $inputRole, $pdo) {
    $userId = (int)$user['id'];
    $dbRole = $user['role_key'];

    // Direct match with primary database role
    if ($dbRole === $inputRole) {
        return true;
    }

    // Admin has access to all staff roles
    if ($dbRole === 'admin') {
        return in_array($inputRole, ['admin', 'hod', 'gfm', 'class_teacher', 'faculty']);
    }

    // HOD has access to HOD, GFM, Class Teacher, Subject Teacher roles
    if ($dbRole === 'hod') {
        return in_array($inputRole, ['hod', 'gfm', 'class_teacher', 'faculty']);
    }

    // Check if user belongs to staff
    $isStaffUser = in_array($dbRole, ['faculty', 'gfm', 'class_teacher', 'hod', 'admin']);
    if (!$isStaffUser) {
        $spStmt = $pdo->prepare("SELECT id FROM staff_profiles WHERE user_id = ?");
        $spStmt->execute([$userId]);
        if ($spStmt->fetch()) {
            $isStaffUser = true;
        }
    }

    if (!$isStaffUser) {
        return false;
    }

    // Faculty (Subject Teacher) Login
    if ($inputRole === 'faculty') {
        return true;
    }

    // GFM Login
    if ($inputRole === 'gfm') {
        if ($dbRole === 'gfm') return true;
        try {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM gfm_allocations WHERE faculty_user_id = ?");
            $stmt->execute([$userId]);
            if ((int)$stmt->fetchColumn() > 0) return true;
        } catch (Exception $e) {}

        try {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM batches WHERE gfm_user_id = ?");
            $stmt->execute([$userId]);
            if ((int)$stmt->fetchColumn() > 0) return true;
        } catch (Exception $e) {}

        return false;
    }

    // Class Teacher Login
    if ($inputRole === 'class_teacher') {
        if ($dbRole === 'class_teacher') return true;
        try {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM class_teacher_allocations WHERE faculty_user_id = ?");
            $stmt->execute([$userId]);
            if ((int)$stmt->fetchColumn() > 0) return true;
        } catch (Exception $e) {}

        try {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM batches WHERE class_teacher_user_id = ?");
            $stmt->execute([$userId]);
            if ((int)$stmt->fetchColumn() > 0) return true;
        } catch (Exception $e) {}

        return false;
    }

    return false;
}

if (!isUserAuthorizedForRole($user, $inputRole, $pdo)) {
    logAudit('LOGIN_ROLE_DENIED', "User {$inputUsername} attempted login as {$inputRole} but is not assigned to this role.");
    header("Location: " . BASE_URL . "login.php?error=role_not_assigned&role=" . urlencode($inputRole));
    exit();
}

// Handle Remember Me option
$rememberMe = isset($_POST['remember_me']) && $_POST['remember_me'] == '1';
if ($rememberMe) {
    setcookie('remember_username', $inputUsername, time() + (30 * 86400), '/');
    setcookie('remember_role', $inputRole, time() + (30 * 86400), '/');
} else {
    setcookie('remember_username', '', time() - 3600, '/');
    setcookie('remember_role', '', time() - 3600, '/');
}

// Success! Set session variables using the selected inputRole
$_SESSION['user_id'] = $user['id'];
$_SESSION['username'] = $user['username'];
$_SESSION['email'] = $user['email'];
$_SESSION['role_key'] = $inputRole;

logAudit('LOGIN_SUCCESS', "User {$user['username']} logged in successfully as {$inputRole}");

redirectUserToDashboard($inputRole);
