<?php
// Practical Assessment System - Configuration Settings

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

define('APP_NAME', 'Practical Assessment & Laboratory Performance Management System');
define('INSTITUTE_NAME', 'Zeal College of Engineering & Research, Pune');
define('DEPARTMENT_NAME', 'Department of Electronics & Computer Engineering');

$isHttps = (isset($_SERVER['HTTPS']) && ($_SERVER['HTTPS'] === 'on' || $_SERVER['HTTPS'] == 1)) ||
           (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
$protocol = $isHttps ? "https" : "http";
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';

$appRootDir = str_replace('\\', '/', realpath(__DIR__ . '/..'));
$docRoot = str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'] ?? ''));

$relativeWebDir = '';
if (!empty($docRoot) && !empty($appRootDir) && strpos($appRootDir, $docRoot) === 0) {
    $relativeWebDir = substr($appRootDir, strlen($docRoot));
}

$relativeWebDir = '/' . ltrim(str_replace('\\', '/', $relativeWebDir), '/');
if ($relativeWebDir !== '/') {
    $relativeWebDir = rtrim($relativeWebDir, '/') . '/';
}

$baseUrl = $protocol . "://" . $host . $relativeWebDir;
define('BASE_URL', $baseUrl);
define('PRIMARY_COLOR', '#002147'); // Oxford Blue
define('SECONDARY_COLOR', '#0F2C59');

// =========================================================================
// GOOGLE GMAIL SMTP CONFIGURATION WITH APP PASSWORD
// =========================================================================
// To send real OTP emails to registered Gmail addresses:
// 1. Go to your Google Account: https://myaccount.google.com/security
// 2. Ensure "2-Step Verification" is enabled.
// 3. Generate App Password at: https://myaccount.google.com/apppasswords
// 4. Copy the 16-character password and paste it in SMTP_PASS below.
// =========================================================================
define('SMTP_HOST', 'smtp.gmail.com');
define('SMTP_PORT', 587);
define('SMTP_SECURE', 'tls'); // 'tls' (Port 587) or 'ssl' (Port 465)
define('SMTP_USER', 'siddhiwadkar2007@gmail.com'); // Registered Gmail address
define('SMTP_PASS', 'mraeknrbnhlrfjae'); // Google App Password
define('MAIL_FROM_ADDRESS', 'siddhiwadkar2007@gmail.com');
define('MAIL_FROM_NAME', 'Zeal College Practical Assessment ERP');


