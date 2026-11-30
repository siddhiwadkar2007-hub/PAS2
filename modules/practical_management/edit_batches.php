<?php
$pageTitle = "Edit & Search Batches - Practical Assessment ERP";
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
checkRole(['admin', 'hod']);

$pdo = getDBConnection();
$message = '';
$messageType = '';

// Handle Delete Batch Action
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    $deleteBatchId = (int)($_POST['delete_batch_id'] ?? 0);
    if ($deleteBatchId > 0) {
        try {
            $pdo->prepare("UPDATE students SET batch_id = NULL WHERE batch_id = ?")->execute([$deleteBatchId]);
            $pdo->prepare("DELETE FROM batches WHERE id = ?")->execute([$deleteBatchId]);
            
            logAudit('DELETE_BATCH', "Deleted Batch ID #{$deleteBatchId}");
            $message = "Batch deleted successfully!";
            $messageType = "success";
        } catch (PDOException $e) {
            $message = "Error deleting batch: " . $e->getMessage();
            $messageType = "danger";
        }
    }
}

// Get Search & Filter Parameters
$yearId = (int)($_GET['year_id'] ?? 0);
$classCode = sanitizeInput($_GET['class_code'] ?? '');
$division = sanitizeInput($_GET['division'] ?? '');
$subjectId = (int)($_GET['subject_id'] ?? 0);
$search = sanitizeInput($_GET['search'] ?? '');

// Fetch reference dropdown options
$years = $pdo->query("SELECT * FROM academic_years ORDER BY id ASC")->fetchAll();
$subjects = $pdo->query("SELECT * FROM subjects ORDER BY subject_name ASC")->fetchAll();

// Build Dynamic SQL Query
$whereClause = "WHERE 1=1";
$params = [];

if ($yearId > 0) {
    $whereClause .= " AND b.academic_year_id = ?";
    $params[] = $yearId;
}
if (!empty($classCode)) {
    $whereClause .= " AND b.class_code = ?";
    $params[] = $classCode;
}
if (!empty($division)) {
    $whereClause .= " AND b.division = ?";
    $params[] = $division;
}
if ($subjectId > 0) {
    $whereClause .= " AND b.subject_id = ?";
    $params[] = $subjectId;
}
if (!empty($search)) {
    $whereClause .= " AND (b.batch_name LIKE ? OR s.subject_name LIKE ?)";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
}

// Fetch Matching Batches with Student Count
$dataQuery = "
    SELECT b.*, ay.year_code, sem.sem_label, s.subject_name, s.subject_code,
           COUNT(st.id) AS student_count 
    FROM batches b 
    LEFT JOIN academic_years ay ON b.academic_year_id = ay.id 
    LEFT JOIN semesters sem ON b.semester_id = sem.id 
    LEFT JOIN subjects s ON b.subject_id = s.id 
    LEFT JOIN students st ON st.batch_id = b.id 
    {$whereClause} 
    GROUP BY b.id 
    ORDER BY b.id DESC
";
$stmt = $pdo->prepare($dataQuery);
$stmt->execute($params);
$batchesList = $stmt->fetchAll();
?>

<div class="container-fluid p-4">
    <!-- Header Title Area -->
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold text-primary mb-1">
                <i class="bi bi-pencil-square me-2"></i> Edit &amp; Manage Batches
            </h4>
            <p class="text-muted small mb-0">Search and filter batches by Academic Year, Class, Division, and Subject to edit or remove batch assignments</p>
        </div>
        <div>
            <a href="<?php echo BASE_URL; ?>modules/practical_management/manage_batches.php" class="btn btn-oxford">
                <i class="bi bi-plus-circle me-1"></i> Create New Batch
            </a>
        </div>
    </div>

    <!-- Alert Messages -->
    <?php if (!empty($message)): ?>
        <div class="alert alert-<?php echo $messageType; ?> alert-dismissible fade show" role="alert">
            <i class="bi bi-info-circle-fill me-2"></i> <?php echo htmlspecialchars($message); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <!-- Search & Filter Card -->
    <div class="card-custom p-4 mb-4 shadow-sm border">
        <h6 class="fw-bold text-primary mb-3">
            <i class="bi bi-funnel me-1"></i> Filter Batches
        </h6>
        <form method="GET" action="edit_batches.php" class="row g-3 align-items-end">
            <!-- 1. Academic Year -->
            <div class="col-md-3">
                <label class="form-label font-weight-bold">Academic Year</label>
                <select name="year_id" class="form-select">
                    <option value="">-- All Academic Years --</option>
                    <?php foreach ($years as $y): ?>
                        <option value="<?php echo $y['id']; ?>" <?php echo ($yearId == $y['id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($y['year_code']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- 2. Class -->
            <div class="col-md-2">
                <label class="form-label font-weight-bold">Class</label>
                <select name="class_code" class="form-select">
                    <option value="">-- All Classes --</option>
                    <option value="FY" <?php echo ($classCode === 'FY') ? 'selected' : ''; ?>>FY (First Year)</option>
                    <option value="SY" <?php echo ($classCode === 'SY') ? 'selected' : ''; ?>>SY (Second Year)</option>
                    <option value="TY" <?php echo ($classCode === 'TY') ? 'selected' : ''; ?>>TY (Third Year)</option>
                    <option value="BTech" <?php echo ($classCode === 'BTech') ? 'selected' : ''; ?>>Final Year (B.Tech)</option>
                </select>
            </div>

            <!-- 3. Division -->
            <div class="col-md-2">
                <label class="form-label font-weight-bold">Division</label>
                <select name="division" class="form-select">
                    <option value="">-- All Divisions --</option>
                    <option value="A" <?php echo ($division === 'A') ? 'selected' : ''; ?>>Div A</option>
                    <option value="B" <?php echo ($division === 'B') ? 'selected' : ''; ?>>Div B</option>
                    <option value="C" <?php echo ($division === 'C') ? 'selected' : ''; ?>>Div C</option>
                    <option value="D" <?php echo ($division === 'D') ? 'selected' : ''; ?>>Div D</option>
                </select>
            </div>

            <!-- 4. Subject -->
            <div class="col-md-3">
                <label class="form-label font-weight-bold">Subject</label>
                <select name="subject_id" class="form-select">
                    <option value="">-- All Subjects --</option>
                    <?php foreach ($subjects as $sub): ?>
                        <option value="<?php echo $sub['id']; ?>" <?php echo ($subjectId == $sub['id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($sub['subject_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- 5. Search Button & Reset -->
            <div class="col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-oxford w-100 fw-bold">
                    <i class="bi bi-search me-1"></i> Search
                </button>
                <a href="edit_batches.php" class="btn btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>

    <!-- Batches List Table Card -->
    <div class="card-custom p-4 shadow-sm border">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h6 class="fw-bold text-primary mb-0">
                <i class="bi bi-table me-1"></i> Matching Batches (<?php echo count($batchesList); ?>)
            </h6>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Batch Name</th>
                        <th>Academic Year &amp; Sem</th>
                        <th>Class &amp; Division</th>
                        <th>Subject</th>
                        <th>Students Enrolled</th>
                        <th class="text-center">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($batchesList)): ?>
                        <?php foreach ($batchesList as $b): ?>
                            <tr>
                                <td class="fw-bold text-primary">
                                    <i class="bi bi-diagram-3 me-1 text-secondary"></i>
                                    <?php echo htmlspecialchars($b['batch_name']); ?>
                                </td>
                                <td>
                                    <small class="fw-semibold"><?php echo htmlspecialchars($b['year_code'] ?? 'N/A'); ?></small>
                                    <br>
                                    <small class="text-muted"><?php echo htmlspecialchars($b['sem_label'] ?? 'N/A'); ?></small>
                                </td>
                                <td>
                                    <span class="badge bg-primary me-1"><?php echo htmlspecialchars($b['class_code'] ?? 'N/A'); ?></span>
                                    <span class="badge bg-secondary">Div <?php echo htmlspecialchars($b['division']); ?></span>
                                </td>
                                <td>
                                    <span class="fw-bold text-oxford">
                                        <?php echo htmlspecialchars($b['subject_name'] ?? 'N/A'); ?>
                                        <?php if (!empty($b['subject_code'])): ?>
                                            (<?php echo htmlspecialchars($b['subject_code']); ?>)
                                        <?php endif; ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="badge bg-info text-dark">
                                        <i class="bi bi-people me-1"></i><?php echo $b['student_count']; ?> Students
                                    </span>
                                </td>
                                <td class="text-center">
                                    <!-- Edit Action -->
                                    <a href="<?php echo BASE_URL; ?>modules/practical_management/manage_batches.php?edit=<?php echo $b['id']; ?>" class="btn btn-sm btn-outline-primary me-1 fw-semibold" title="Edit Batch Details">
                                        <i class="bi bi-pencil me-1"></i> Edit
                                    </a>

                                    <!-- Delete Action with Confirmation -->
                                    <form action="edit_batches.php" method="POST" class="d-inline-block" onsubmit="return confirm('Are you sure you want to delete batch \'<?php echo htmlspecialchars($b['batch_name']); ?>\'? This action cannot be undone.');">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="delete_batch_id" value="<?php echo $b['id']; ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger fw-semibold" title="Delete Batch">
                                            <i class="bi bi-trash me-1"></i> Delete
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" class="text-center text-muted py-4">
                                <i class="bi bi-exclamation-circle me-1"></i> No batches found matching your search filters.
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
