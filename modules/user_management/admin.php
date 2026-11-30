<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/auth.php';
checkRole(['admin', 'hod']);

// Direct header redirect before any HTML output
header("Location: " . BASE_URL . "modules/admin/add_user.php");
exit();
