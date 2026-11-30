<?php
$pageTitle = "GFM Batch Management - Practical Assessment ERP";
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
checkRole(['gfm', 'faculty', 'class_teacher', 'hod', 'admin']);

$pdo = getDBConnection();
$userId = $_SESSION['user_id'];
$userRole = $_SESSION['role_key'];
$search = sanitizeInput($_GET['search'] ?? '');

$where = [];
$params = [];
$gfmAllocSummaries = [];

if ($userRole === 'gfm') {
    ensureGfmRollAllocationsTable($pdo);
    $ranges = getGfmAllocatedRollRanges($pdo, $userId);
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
                (s.division = " . $pdo->quote($div) . " OR s.division IS NULL OR s.division = '') 
                AND (
                    CAST(s.roll_no AS UNSIGNED) BETWEEN {$rFrom} AND {$rTo} 
                    OR CAST(s.roll_no AS UNSIGNED) BETWEEN {$fullFrom} AND {$fullTo}
                )
            )";
            
            // Get Academic Year
            $ayStmt = $pdo->prepare("SELECT year_code FROM academic_years WHERE id = ?");
            $ayStmt->execute([$r['academic_year_id']]);
            $ayCode = $ayStmt->fetchColumn() ?: '2025-26';

            // Get Semester
            $semStmt = $pdo->prepare("SELECT sem_label FROM semesters WHERE id = ?");
            $semStmt->execute([$r['semester_id']]);
            $semLabel = $semStmt->fetchColumn() ?: '';

            $gfmAllocSummaries[] = [
                'class_code' => $r['class_code'],
                'division' => 'Division ' . $div,
                'roll_range' => "Roll Call No. {$r['roll_from']} to {$r['roll_to']}",
                'ay_code' => $ayCode,
                'sem_label' => $semLabel
            ];
        }
        $where[] = "(" . implode(' OR ', $rangeConditions) . ")";
    } else {
        // Fallback: Filter to GFM's assigned batch
        $gfmBatchStmt = $pdo->prepare("SELECT id FROM batches WHERE gfm_user_id = ?");
        $gfmBatchStmt->execute([$userId]);
        $bIds = $gfmBatchStmt->fetchAll(PDO::FETCH_COLUMN);
        if (!empty($bIds)) {
            $inB = implode(',', array_fill(0, count($bIds), '?'));
            $where[] = "s.batch_id IN ($inB)";
            $params = array_merge($params, $bIds);
        }
    }
}

if (!empty($search)) {
    $where[] = "(s.name LIKE ? OR s.prn LIKE ? OR s.roll_no LIKE ? OR s.email LIKE ?)";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
}

$whereClause = !empty($where) ? " WHERE " . implode(' AND ', $where) : "";

$query = "
    SELECT s.*, b.batch_name, ay.year_code AS ay_code 
    FROM students s 
    LEFT JOIN batches b ON s.batch_id = b.id 
    LEFT JOIN academic_years ay ON s.academic_year_id = ay.id
    {$whereClause}
    ORDER BY CAST(s.roll_no AS UNSIGNED) ASC, s.id ASC LIMIT 100
";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$gfmStudents = $stmt->fetchAll();
?>

<div class="container-fluid p-4">
    <!-- Banner -->
    <div class="card-custom p-4 mb-4 bg-primary text-white" style="background: linear-gradient(135deg, #002147 0%, #0f2c59 100%);">
        <h4 class="fw-bold mb-1"><i class="bi bi-person-workspace me-2"></i> GFM Student Batch List</h4>
        <p class="mb-0 text-white-50 fs-6">Assigned Guardian Faculty Member (GFM) Students &amp; Performance Monitoring</p>
    </div>

    <!-- UPPER SIDE: GFM ASSIGNED BATCH DETAILS -->
    <div class="card-custom p-4 mb-4 border-start border-4 border-primary shadow-sm bg-white">
        <h5 class="fw-bold text-primary mb-3">
            <i class="bi bi-award-fill me-2"></i> GFM Allocation &amp; Batch Details
        </h5>
        <?php if (!empty($gfmAllocSummaries)): ?>
            <div class="row g-3">
                <?php foreach ($gfmAllocSummaries as $alloc): ?>
                    <div class="col-md-6 col-lg-4">
                        <div class="p-3 rounded border bg-light shadow-2xs">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <span class="badge bg-primary fs-7 px-3 py-1"><?php echo htmlspecialchars($alloc['class_code']); ?> Class</span>
                                <span class="badge bg-success fs-7 px-3 py-1"><?php echo htmlspecialchars($alloc['division']); ?></span>
                            </div>
                            <h6 class="fw-bold text-dark mb-1">
                                <i class="bi bi-card-checklist me-1 text-primary"></i> <?php echo htmlspecialchars($alloc['roll_range']); ?>
                            </h6>
                            <small class="text-muted">
                                Academic Session: <?php echo htmlspecialchars($alloc['ay_code']); ?> <?php echo htmlspecialchars($alloc['sem_label'] ? '(' . $alloc['sem_label'] . ')' : ''); ?>
                            </small>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <div class="p-3 bg-light rounded text-muted">
                <i class="bi bi-info-circle me-1"></i> No specific GFM roll call allocation configured. Viewing all batch students.
            </div>
        <?php endif; ?>
    </div>

    <!-- Search Column Card -->
    <div class="card-custom p-3 mb-4">
        <form method="GET" action="" class="row g-2 align-items-center">
            <div class="col-md-9">
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-search text-primary"></i></span>
                    <input type="text" name="search" class="form-control table-search-input" data-table="gfmTable" placeholder="Search Batch Students by Roll No, ZPRN, Name, or Email..." value="<?php echo htmlspecialchars($search); ?>">
                </div>
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-oxford w-100 fw-bold">Search Students</button>
                <a href="gfm.php" class="btn btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>

    <!-- Students Table Card -->
    <div class="card-custom p-4">
        <h5 class="fw-bold text-primary mb-3"><i class="bi bi-people-fill me-2"></i> GFM Batch Student List</h5>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" id="gfmTable">
                <thead class="table-light">
                    <tr>
                        <th>Roll No</th>
                        <th>ZPRN</th>
                        <th>Student Name</th>
                        <th>Class &amp; Division</th>
                        <th>Email</th>
                        <th>Phone</th>
                        <th>Batch</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($gfmStudents)): ?>
                        <?php foreach ($gfmStudents as $st): ?>
                            <tr>
                                <td><span class="badge bg-secondary">Roll #<?php echo htmlspecialchars($st['roll_no']); ?></span></td>
                                <td class="fw-bold text-primary"><?php echo htmlspecialchars($st['prn']); ?></td>
                                <td class="fw-bold text-dark"><?php echo htmlspecialchars($st['name']); ?></td>
                                <td>
                                    <span class="badge bg-outline-primary text-dark border">
                                        <?php echo htmlspecialchars($st['year_code']); ?>-EC-<?php echo htmlspecialchars($st['division']); ?>
                                    </span>
                                </td>
                                <td><?php echo htmlspecialchars($st['email']); ?></td>
                                <td><?php echo htmlspecialchars($st['phone'] ?? '-'); ?></td>
                                <td><span class="badge bg-info text-dark"><?php echo htmlspecialchars($st['batch_name'] ?? 'Batch C1'); ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7" class="text-center text-muted py-3">No students found for assigned batch.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
