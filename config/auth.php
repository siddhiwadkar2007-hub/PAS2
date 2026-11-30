<?php
// Practical Assessment System - Authentication & Authorization Middleware

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/database.php';

function checkAuth() {
    if (!isset($_SESSION['user_id']) || empty($_SESSION['user_id'])) {
        header("Location: " . BASE_URL . "login.php?error=unauthorized");
        exit();
    }
}

function checkRole($allowedRoles = []) {
    checkAuth();
    if (!is_array($allowedRoles)) {
        $allowedRoles = [$allowedRoles];
    }
    
    $userRole = $_SESSION['role_key'] ?? '';
    if (!in_array($userRole, $allowedRoles)) {
        // Redirect user to their own dashboard
        redirectUserToDashboard($userRole);
        exit();
    }
}

function redirectUserToDashboard($roleKey) {
    switch ($roleKey) {
        case 'admin':
            header("Location: " . BASE_URL . "modules/dashboard/admin_dashboard.php");
            break;
        case 'hod':
            header("Location: " . BASE_URL . "modules/dashboard/hod_dashboard.php");
            break;
        case 'gfm':
            header("Location: " . BASE_URL . "modules/dashboard/gfm_dashboard.php");
            break;
        case 'class_teacher':
            header("Location: " . BASE_URL . "modules/dashboard/class_teacher_dashboard.php");
            break;
        case 'faculty':
            header("Location: " . BASE_URL . "modules/dashboard/faculty_dashboard.php");
            break;
        case 'student':
            header("Location: " . BASE_URL . "modules/dashboard/student_dashboard.php");
            break;
        case 'parent':
            header("Location: " . BASE_URL . "modules/dashboard/parent_dashboard.php");
            break;
        default:
            header("Location: " . BASE_URL . "login.php");
            break;
    }
    exit();
}
