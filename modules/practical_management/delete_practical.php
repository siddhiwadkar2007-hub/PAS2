<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth.php';
require_once __DIR__ . '/../../includes/functions.php';

checkRole(['faculty', 'gfm', 'hod', 'admin']);

$pId = (int)($_GET['id'] ?? 0);
if ($pId > 0) {
    $pdo = getDBConnection();
    $stmt = $pdo->prepare("DELETE FROM practicals WHERE id = ?");
    $stmt->execute([$pId]);
    logAudit('DELETE_PRACTICAL', "Deleted Practical ID #{$pId}");
}

header("Location: " . BASE_URL . "modules/practical_management/create_practical.php");
exit();
