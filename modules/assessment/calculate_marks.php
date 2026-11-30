<?php
require_once __DIR__ . '/../../config/config.php';
require_once __DIR__ . '/../../includes/functions.php';

if (isset($_POST['reg'], $_POST['cond'], $_POST['out'], $_POST['viva'])) {
    $tot = calculateAssessmentTotal($_POST['reg'], $_POST['cond'], $_POST['out'], $_POST['viva']);
    echo json_encode(['total' => $tot, 'max' => 25]);
    exit();
}
header("Location: " . BASE_URL . "modules/assessment/regularity.php");
exit();
