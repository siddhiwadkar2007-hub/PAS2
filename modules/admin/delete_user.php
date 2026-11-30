<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

checkRole(['admin']);

$uId = (int)($_GET['id'] ?? 0);
if ($uId > 0 && $uId != $_SESSION['user_id']) {
    $pdo = getDBConnection();
    $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
    $stmt->execute([$uId]);
    logAudit('DELETE_USER', "Deleted User ID #{$uId}");
}

// Redirect back to referring page or default to add_user.php
$redirectUrl = $_SERVER['HTTP_REFERER'] ?? (BASE_URL . "modules/admin/add_user.php");
if (empty($redirectUrl) || strpos($redirectUrl, BASE_URL) === false) {
    $redirectUrl = BASE_URL . "modules/admin/add_user.php";
}

header("Location: " . $redirectUrl);
exit();
