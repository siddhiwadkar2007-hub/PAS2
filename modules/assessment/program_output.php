<?php
require_once __DIR__ . '/../../config/config.php';
$pId = (int)($_GET['practical_id'] ?? 0);
header("Location: " . BASE_URL . "modules/assessment/regularity.php?practical_id=" . $pId);
exit();
