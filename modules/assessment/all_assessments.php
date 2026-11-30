<?php
$pageTitle = "All Assessment Evaluations - Practical Assessment ERP";
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
require_once __DIR__ . '/../../includes/pagination.php';
checkRole(['admin', 'faculty', 'hod', 'gfm']);

$pdo = getDBConnection();

$subjectId = (int)($_GET['subject_id'] ?? 0);
$batchId = (int)($_GET['batch_id'] ?? 0);
$search = sanitizeInput($_GET['search'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$limit = 10;
$offset = ($page - 1) * $limit;

// Filter reference data
$subjects = $pdo->query("SELECT * FROM subjects ORDER BY subject_name ASC")->fetchAll();
$batches = $pdo->query("SELECT * FROM batches ORDER BY batch_name ASC")->fetchAll();

// Build Query
$whereClause = "WHERE 1=1";
$params = [];

if ($subjectId > 0) {
    $whereClause .= " AND p.subject_id = ?";
    $params[] = $subjectId;
}
if ($batchId > 0) {
    $whereClause .= " AND s.batch_id = ?";
    $params[] = $batchId;
}
if (!empty($search)) {
    $whereClause .= " AND (s.name LIKE ? OR s.roll_no LIKE ? OR s.prn LIKE ? OR p.experiment_title LIKE ?)";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
}

// Count total
$countQuery = "
    SELECT COUNT(*) 
    FROM assessments ass 
    JOIN students s ON ass.student_id = s.id 
    JOIN practicals p ON ass.practical_id = p.id 
    JOIN subjects sub ON p.subject_id = sub.id 
    LEFT JOIN batches b ON s.batch_id = b.id 
    {$whereClause}
";
$countStmt = $pdo->prepare($countQuery);
$countStmt->execute($params);
$totalRecords = (int)$countStmt->fetchColumn();
$totalPages = ceil($totalRecords / $limit);

// Fetch Paginated
$dataQuery = "
    SELECT ass.*, s.roll_no, s.prn, s.name AS student_name, b.batch_name, p.experiment_no, p.experiment_title, sub.subject_name 
    FROM assessments ass 
    JOIN students s ON ass.student_id = s.id 
    JOIN practicals p ON ass.practical_id = p.id 
    JOIN subjects sub ON p.subject_id = sub.id 
    LEFT JOIN batches b ON s.batch_id = b.id 
    {$whereClause} 
    ORDER BY ass.id DESC 
    LIMIT {$limit} OFFSET {$offset}
";
$dataStmt = $pdo->prepare($dataQuery);
$dataStmt->execute($params);
$evaluations = $dataStmt->fetchAll();
?>

<div class="container-fluid p-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold text-primary mb-1"><i class="bi bi-award-fill me-2"></i> All Assessment Evaluations</h4>
            <p class="text-muted small mb-0">Master log of student practical rubric evaluations (Regularity, Conduction, Output, Viva)</p>
        </div>
        <a href="<?php echo BASE_URL; ?>modules/assessment/mark_assessment.php" class="btn btn-oxford">
            <i class="bi bi-pencil-square me-1"></i> Mark Assessment
        </a>
    </div>

    <!-- Search & Filter Card -->
    <div class="card-custom p-4 mb-4">
        <form method="GET" action="all_assessments.php" class="row g-3 align-items-end">
            <div class="col-md-4">
                <label class="form-label font-weight-bold">Search Evaluation</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-search text-primary"></i></span>
                    <input type="text" name="search" class="form-control" placeholder="Search student name, roll, or exp title..." value="<?php echo htmlspecialchars($search); ?>">
                </div>
            </div>
            <div class="col-md-3">
                <label class="form-label font-weight-bold">Subject</label>
                <select name="subject_id" class="form-select">
                    <option value="">-- All Subjects --</option>
                    <?php foreach ($subjects as $sb): ?>
                        <option value="<?php echo $sb['id']; ?>" <?php echo ($subjectId == $sb['id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($sb['subject_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label font-weight-bold">Batch</label>
                <select name="batch_id" class="form-select">
                    <option value="">-- All Batches --</option>
                    <?php foreach ($batches as $bt): ?>
                        <option value="<?php echo $bt['id']; ?>" <?php echo ($batchId == $bt['id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($bt['batch_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-oxford w-100"><i class="bi bi-filter me-1"></i> Filter</button>
                <a href="all_assessments.php" class="btn btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>

    <!-- Evaluation Table Card -->
    <div class="card-custom p-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <div class="text-muted small">
                Showing <strong><?php echo min($offset + 1, $totalRecords); ?></strong> to <strong><?php echo min($offset + $limit, $totalRecords); ?></strong> of <strong><?php echo $totalRecords; ?></strong> evaluations
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th style="width: 70px;">Roll</th>
                        <th>Student Name</th>
                        <th>Experiment</th>
                        <th>Subject</th>
                        <th class="text-center">Reg (5)</th>
                        <th class="text-center">Cond (10)</th>
                        <th class="text-center">Out (5)</th>
                        <th class="text-center">Viva (5)</th>
                        <th class="text-center">Total (/25)</th>
                        <th class="text-center">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($evaluations)): ?>
                        <?php foreach ($evaluations as $ev): ?>
                            <tr>
                                <td><span class="badge bg-secondary"><?php echo htmlspecialchars($ev['roll_no']); ?></span></td>
                                <td class="fw-bold"><?php echo htmlspecialchars($ev['student_name']); ?></td>
                                <td><span class="badge bg-primary">Exp <?php echo $ev['experiment_no']; ?></span> <small><?php echo htmlspecialchars($ev['experiment_title']); ?></small></td>
                                <td><span class="fw-bold text-oxford"><?php echo htmlspecialchars($ev['subject_name']); ?></span></td>
                                <td class="text-center"><?php echo $ev['regularity_marks']; ?></td>
                                <td class="text-center"><?php echo $ev['conduction_marks']; ?></td>
                                <td class="text-center"><?php echo $ev['output_marks']; ?></td>
                                <td class="text-center"><?php echo $ev['viva_marks']; ?></td>
                                <td class="text-center fw-bold text-primary"><?php echo $ev['total_marks']; ?>/25</td>
                                <td class="text-center">
                                    <a href="<?php echo BASE_URL; ?>modules/assessment/edit_assessment.php?practical_id=<?php echo $ev['practical_id']; ?>&batch_id=<?php echo $ev['batch_id'] ?? 1; ?>&fetch_students=1" class="btn btn-sm btn-outline-primary" title="Edit Assessment">
                                        <i class="bi bi-pencil me-1"></i> Edit
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="10" class="text-center text-muted py-4">No evaluation records found matching your search.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <?php renderPagination($page, $totalPages, 'all_assessments.php', $_GET); ?>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
