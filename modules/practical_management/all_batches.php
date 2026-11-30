<?php
$pageTitle = "All Batches - Practical Assessment ERP";
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
require_once __DIR__ . '/../../includes/pagination.php';
checkRole(['admin', 'hod', 'faculty', 'gfm']);

$pdo = getDBConnection();

$subjectId = (int)($_GET['subject_id'] ?? 0);
$yearId = (int)($_GET['year_id'] ?? 0);
$semId = (int)($_GET['sem_id'] ?? 0);
$division = sanitizeInput($_GET['division'] ?? '');
$search = sanitizeInput($_GET['search'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$limit = 10;
$offset = ($page - 1) * $limit;

// Fetch reference data for filters
$years = $pdo->query("SELECT * FROM academic_years ORDER BY id ASC")->fetchAll();
$semesters = $pdo->query("SELECT * FROM semesters ORDER BY sem_number ASC")->fetchAll();
$subjects = $pdo->query("SELECT * FROM subjects ORDER BY subject_name ASC")->fetchAll();

// Build Query
$whereClause = "WHERE 1=1";
$params = [];

if ($subjectId > 0) {
    $whereClause .= " AND b.subject_id = ?";
    $params[] = $subjectId;
}
if ($yearId > 0) {
    $whereClause .= " AND b.academic_year_id = ?";
    $params[] = $yearId;
}
if ($semId > 0) {
    $whereClause .= " AND b.semester_id = ?";
    $params[] = $semId;
}
if (!empty($division)) {
    $whereClause .= " AND b.division = ?";
    $params[] = $division;
}
if (!empty($search)) {
    $whereClause .= " AND (b.batch_name LIKE ? OR s.subject_name LIKE ? OR b.division LIKE ?)";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
}

// Count Total Batches
$countQuery = "
    SELECT COUNT(DISTINCT b.id) 
    FROM batches b 
    JOIN subjects s ON b.subject_id = s.id 
    {$whereClause}
";
$countStmt = $pdo->prepare($countQuery);
$countStmt->execute($params);
$totalRecords = (int)$countStmt->fetchColumn();
$totalPages = ceil($totalRecords / $limit);

// Fetch Paginated Batches with Student Count
$dataQuery = "
    SELECT b.*, ay.year_code, sem.sem_label, s.subject_name, s.subject_code,
           COUNT(DISTINCT st.id) AS student_count 
    FROM batches b 
    JOIN academic_years ay ON b.academic_year_id = ay.id 
    JOIN semesters sem ON b.semester_id = sem.id 
    JOIN subjects s ON b.subject_id = s.id 
    LEFT JOIN batches b2 ON b2.batch_name = b.batch_name 
                        AND (b2.division = b.division OR b2.division = '' OR b2.division IS NULL) 
                        AND (b2.class_code = b.class_code OR b2.class_code = '' OR b2.class_code IS NULL)
    LEFT JOIN students st ON (st.batch_id = b.id OR st.batch_id = b2.id)
    {$whereClause} 
    GROUP BY b.id 
    ORDER BY b.id DESC 
    LIMIT {$limit} OFFSET {$offset}
";
$dataStmt = $pdo->prepare($dataQuery);
$dataStmt->execute($params);
$batchesList = $dataStmt->fetchAll();
?>

<div class="container-fluid p-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold text-primary mb-1"><i class="bi bi-diagram-3 me-2"></i> All Allocated Batches</h4>
            <p class="text-muted small mb-0">Complete list of practical laboratory batches, student counts, and subject assignments</p>
        </div>
        <?php if ($_SESSION['role_key'] === 'admin'): ?>
            <a href="<?php echo BASE_URL; ?>modules/practical_management/manage_batches.php" class="btn btn-oxford">
                <i class="bi bi-plus-circle me-1"></i> Create Batch
            </a>
        <?php endif; ?>
    </div>

    <!-- Search & Filter Card -->
    <div class="card-custom p-4 mb-4">
        <form method="GET" action="all_batches.php" class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label font-weight-bold">Search</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-search text-primary"></i></span>
                    <input type="text" name="search" class="form-control" placeholder="Search batch name or subject..." value="<?php echo htmlspecialchars($search); ?>">
                </div>
            </div>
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
            <div class="col-md-2">
                <label class="form-label font-weight-bold">Academic Year</label>
                <select name="year_id" class="form-select">
                    <option value="">-- All Years --</option>
                    <?php foreach ($years as $y): ?>
                        <option value="<?php echo $y['id']; ?>" <?php echo ($yearId == $y['id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($y['year_code']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label font-weight-bold">Semester</label>
                <select name="sem_id" class="form-select">
                    <option value="">-- All Sems --</option>
                    <?php foreach ($semesters as $sm): ?>
                        <option value="<?php echo $sm['id']; ?>" <?php echo ($semId == $sm['id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($sm['sem_label']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-oxford w-100"><i class="bi bi-filter me-1"></i> Filter</button>
                <a href="all_batches.php" class="btn btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>

    <!-- Batches Table Card -->
    <div class="card-custom p-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <div class="text-muted small">
                Showing <strong><?php echo min($offset + 1, $totalRecords); ?></strong> to <strong><?php echo min($offset + $limit, $totalRecords); ?></strong> of <strong><?php echo $totalRecords; ?></strong> batches
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Batch Name</th>
                        <th>Academic Year & Sem</th>
                        <th>Division</th>
                        <th>Subject</th>
                        <th>Student Count</th>
                        <th class="text-center">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($batchesList)): ?>
                        <?php foreach ($batchesList as $b): ?>
                            <tr>
                                <td class="fw-bold text-primary"><?php echo htmlspecialchars($b['batch_name']); ?></td>
                                <td><small><?php echo htmlspecialchars($b['year_code']); ?> | <?php echo htmlspecialchars($b['sem_label']); ?></small></td>
                                <td><span class="badge bg-secondary"><?php echo htmlspecialchars($b['division']); ?></span></td>
                                <td><span class="fw-bold text-oxford"><?php echo htmlspecialchars($b['subject_name']); ?> (<?php echo htmlspecialchars($b['subject_code']); ?>)</span></td>
                                <td><span class="badge bg-info text-dark"><i class="bi bi-people me-1"></i><?php echo $b['student_count']; ?> Enrolled</span></td>
                                <td class="text-center">
                                    <?php if ($_SESSION['role_key'] === 'admin'): ?>
                                        <a href="manage_batches.php?edit=<?php echo $b['id']; ?>" class="btn btn-sm btn-outline-primary me-1" title="Edit Batch">
                                            <i class="bi bi-pencil me-1"></i> Edit
                                        </a>
                                        <form action="manage_batches.php" method="POST" class="d-inline-block" onsubmit="return confirm('Are you sure you want to delete this batch?');">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="delete_batch_id" value="<?php echo $b['id']; ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-danger" title="Delete Batch">
                                                <i class="bi bi-trash me-1"></i> Delete
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <a href="<?php echo BASE_URL; ?>modules/user_management/all_students.php?batch_id=<?php echo $b['id']; ?>" class="btn btn-sm btn-outline-secondary">
                                            <i class="bi bi-eye me-1"></i> View Students
                                        </a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" class="text-center text-muted py-4">No batches found matching your search criteria.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <?php renderPagination($page, $totalPages, 'all_batches.php', $_GET); ?>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
