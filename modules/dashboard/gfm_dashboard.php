<?php
$pageTitle = "GFM Dashboard - Practical Assessment ERP";
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
checkRole(['gfm', 'faculty', 'class_teacher', 'hod', 'admin']);

$pdo = getDBConnection();
$userId = $_SESSION['user_id'];

// GFM Assigned Batch Statistics
ensureGfmRollAllocationsTable($pdo);
$ranges = getGfmAllocatedRollRanges($pdo, $userId);
$gfmStudentCount = 0;

if (!empty($ranges)) {
    $rangeConditions = [];
    $divOffsetMap = ['A' => 1100, 'B' => 1200, 'C' => 1300, 'D' => 1400];
    foreach ($ranges as $r) {
        $rFrom = (int)$r['roll_from'];
        $rTo = (int)$r['roll_to'];
        $div = strtoupper(trim($r['division'] ?: 'A'));
        $offset = $divOffsetMap[$div] ?? 1100;

        $fullFrom = ($rFrom <= 100) ? ($offset + $rFrom) : $rFrom;
        $fullTo = ($rTo <= 100) ? ($offset + $rTo) : $rTo;

        $rangeConditions[] = "(
            (division = " . $pdo->quote($div) . " OR division IS NULL OR division = '') 
            AND (
                CAST(roll_no AS UNSIGNED) BETWEEN {$rFrom} AND {$rTo} 
                OR CAST(roll_no AS UNSIGNED) BETWEEN {$fullFrom} AND {$fullTo}
            )
        )";
    }
    $whereSql = " WHERE " . implode(' OR ', $rangeConditions);
    $gfmStudentCount = (int)$pdo->query("SELECT COUNT(*) FROM students {$whereSql}")->fetchColumn();
} else {
    // Fallback: GFM batch mapping or total students
    $gfmBatchStmt = $pdo->prepare("SELECT id FROM batches WHERE gfm_user_id = ?");
    $gfmBatchStmt->execute([$userId]);
    $batchIds = $gfmBatchStmt->fetchAll(PDO::FETCH_COLUMN);
    if (!empty($batchIds)) {
        $inClause = implode(',', array_fill(0, count($batchIds), '?'));
        $stCountStmt = $pdo->prepare("SELECT COUNT(*) FROM students WHERE batch_id IN ($inClause)");
        $stCountStmt->execute($batchIds);
        $gfmStudentCount = (int)$stCountStmt->fetchColumn();
    } else {
        $gfmStudentCount = (int)$pdo->query("SELECT COUNT(*) FROM students")->fetchColumn();
    }
}
?>

<div class="container-fluid p-4">
    <!-- Welcome Banner for GFM -->
    <div class="card-custom p-4 mb-4 bg-primary text-white" style="background: linear-gradient(135deg, #002147 0%, #0f2c59 100%);">
        <div class="row align-items-center">
            <div class="col-md-8">
                <h3 class="fw-bold mb-1"><i class="bi bi-person-heart me-2"></i> Welcome, <?php echo htmlspecialchars($navbarInfo['name']); ?>!</h3>
                <p class="mb-0 text-white-50 fs-6">
                    Guardian Faculty Member (GFM) Dashboard | Student Mentorship &amp; Performance Monitoring | <?php echo INSTITUTE_NAME; ?>
                </p>
            </div>
            <div class="col-md-4 text-md-end mt-3 mt-md-0">
                <a href="<?php echo BASE_URL; ?>modules/user_management/gfm.php" class="btn btn-light text-primary fw-bold shadow-sm px-4 py-2">
                    <i class="bi bi-person-badge-fill me-1.5"></i> Assigned GFM Batch
                </a>
            </div>
        </div>
    </div>

    <!-- GFM Integrated Student Report Search & Detailed View Module -->
    <?php require_once __DIR__ . '/student_report_search_module.php'; ?>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
