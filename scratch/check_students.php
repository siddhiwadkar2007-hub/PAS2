<?php
require_once __DIR__ . '/../includes/functions.php';
$pdo = getDBConnection();
echo "--- SUBJECTS ---\n";
$subjects = $pdo->query("SELECT id, subject_name, subject_code FROM subjects")->fetchAll(PDO::FETCH_ASSOC);
print_r($subjects);

echo "--- PRACTICALS ---\n";
$practicals = $pdo->query("SELECT p.id, p.experiment_no, p.experiment_title, p.subject_id, s.subject_name FROM practicals p LEFT JOIN subjects s ON p.subject_id = s.id")->fetchAll(PDO::FETCH_ASSOC);
print_r($practicals);
