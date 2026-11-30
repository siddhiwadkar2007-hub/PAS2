<?php
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/auth.php';

if (isset($_SESSION['user_id']) && isset($_SESSION['role_key'])) {
    redirectUserToDashboard($_SESSION['role_key']);
} else {
    header("Location: " . BASE_URL . "login.php");
    exit();
}
