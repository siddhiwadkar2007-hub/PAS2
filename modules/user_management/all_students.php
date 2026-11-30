<?php
$pageTitle = "All Students Directory - Practical Assessment ERP";
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
require_once __DIR__ . '/../../includes/pagination.php';
checkAuth();

$pdo = getDBConnection();

$batchId = (int)($_GET['batch_id'] ?? 0);
$deptId = (int)($_GET['dept_id'] ?? 0);
$search = sanitizeInput($_GET['search'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$limit = 10;
$offset = ($page - 1) * $limit;

// Fetch reference filter data
$batches = $pdo->query("SELECT * FROM batches ORDER BY batch_name ASC")->fetchAll();
$departments = $pdo->query("SELECT * FROM departments ORDER BY dept_name ASC")->fetchAll();

// Build Query
$whereClause = "WHERE 1=1";
$params = [];

$division = sanitizeInput($_GET['division'] ?? '');

if (!empty($division) && $division !== 'ALL') {
    $whereClause .= " AND s.division = ?";
    $params[] = $division;
}
if ($batchId > 0) {
    $whereClause .= " AND s.batch_id = ?";
    $params[] = $batchId;
}
if ($deptId > 0) {
    $whereClause .= " AND s.department_id = ?";
    $params[] = $deptId;
}
if (!empty($search)) {
    $whereClause .= " AND (s.name LIKE ? OR s.prn LIKE ? OR s.roll_no LIKE ? OR s.email LIKE ?)";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
}

// Role-based Access Control Scope Filtering
$userRoleKey = $_SESSION['role_key'] ?? '';
$currentUserId = $_SESSION['user_id'] ?? 0;

if ($userRoleKey === 'faculty') {
    $sfStmt = $pdo->prepare("SELECT sf.batch_id FROM subject_faculty sf WHERE sf.faculty_user_id = ?");
    $sfStmt->execute([$currentUserId]);
    $bIds = array_filter($sfStmt->fetchAll(PDO::FETCH_COLUMN));
    if (!empty($bIds)) {
        $whereClause .= " AND s.batch_id IN (" . implode(',', array_fill(0, count($bIds), '?')) . ")";
        $params = array_merge($params, $bIds);
    } else {
        $whereClause .= " AND 1=0";
    }
} elseif ($userRoleKey === 'class_teacher') {
    ensureClassTeacherAllocationsTable($pdo);
    $ctStmt = $pdo->prepare("SELECT * FROM class_teacher_allocations WHERE faculty_user_id = ?");
    $ctStmt->execute([$currentUserId]);
    $ctAlloc = $ctStmt->fetchAll(PDO::FETCH_ASSOC);
    if (!empty($ctAlloc)) {
        $ctOrs = [];
        foreach ($ctAlloc as $ct) {
            $ctOrs[] = "(s.academic_year_id = {$ct['academic_year_id']} AND s.year_code = " . $pdo->quote($ct['class_code']) . " AND s.semester_id = {$ct['semester_id']} AND s.division = " . $pdo->quote($ct['division']) . ")";
        }
        $whereClause .= " AND (" . implode(" OR ", $ctOrs) . ")";
    } else {
        $whereClause .= " AND 1=0";
    }
} elseif ($userRoleKey === 'gfm') {
    ensureGfmRollAllocationsTable($pdo);
    $gfmAlloc = getGfmAllocatedRollRanges($pdo, $currentUserId);
    if (!empty($gfmAlloc)) {
        $gfmOrs = [];
        foreach ($gfmAlloc as $r) {
            $rFrom = (int)$r['roll_from'];
            $rTo = (int)$r['roll_to'];
            $gfmOrs[] = "(s.academic_year_id = {$r['academic_year_id']} AND s.year_code = " . $pdo->quote($r['class_code']) . " AND s.division = " . $pdo->quote($r['division']) . " AND CAST(s.roll_no AS UNSIGNED) BETWEEN {$rFrom} AND {$rTo})";
        }
        $whereClause .= " AND (" . implode(" OR ", $gfmOrs) . ")";
    } else {
        $whereClause .= " AND 1=0";
    }
}

// Count total
$countQuery = "
    SELECT COUNT(*) 
    FROM students s 
    JOIN departments d ON s.department_id = d.id 
    LEFT JOIN batches b ON s.batch_id = b.id 
    JOIN users u ON s.user_id = u.id 
    {$whereClause}
";
$countStmt = $pdo->prepare($countQuery);
$countStmt->execute($params);
$totalRecords = (int)$countStmt->fetchColumn();
$totalPages = ceil($totalRecords / $limit);

// Fetch Paginated
$dataQuery = "
    SELECT s.*, d.dept_name, b.batch_name, u.status 
    FROM students s 
    JOIN departments d ON s.department_id = d.id 
    LEFT JOIN batches b ON s.batch_id = b.id 
    JOIN users u ON s.user_id = u.id 
    {$whereClause} 
    ORDER BY s.roll_no ASC 
    LIMIT {$limit} OFFSET {$offset}
";
$dataStmt = $pdo->prepare($dataQuery);
$dataStmt->execute($params);
$students = $dataStmt->fetchAll();
?>

<div class="container-fluid p-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold text-primary mb-1"><i class="bi bi-people-fill me-2"></i> All Students Directory</h4>
            <p class="text-muted small mb-0">Enrolled student master database with instant search, batch filters, and pagination</p>
        </div>
        <?php if ($_SESSION['role_key'] === 'admin'): ?>
            <a href="<?php echo BASE_URL; ?>modules/admin/add_user.php?role=student" class="btn btn-oxford">
                <i class="bi bi-person-plus me-1"></i> Add Student
            </a>
        <?php endif; ?>
    </div>

    <!-- Search & Filter Card -->
    <div class="card-custom p-4 mb-4">
        <form method="GET" action="all_students.php" class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label font-weight-bold">Search Students</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-search text-primary"></i></span>
                    <input type="text" name="search" class="form-control" placeholder="Search name, ZPRN, email, or roll no..." value="<?php echo htmlspecialchars($search); ?>">
                </div>
            </div>
            <div class="col-md-2">
                <label class="form-label font-weight-bold">Division</label>
                <select name="division" class="form-select">
                    <option value="">-- All Divs --</option>
                    <option value="A" <?php echo ($division === 'A') ? 'selected' : ''; ?>>Division A</option>
                    <option value="B" <?php echo ($division === 'B') ? 'selected' : ''; ?>>Division B</option>
                    <option value="C" <?php echo ($division === 'C') ? 'selected' : ''; ?>>Division C</option>
                    <option value="D" <?php echo ($division === 'D') ? 'selected' : ''; ?>>Division D</option>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label font-weight-bold">Filter by Batch</label>
                <select name="batch_id" class="form-select">
                    <option value="">-- All Batches --</option>
                    <?php foreach ($batches as $bt): ?>
                        <option value="<?php echo $bt['id']; ?>" <?php echo ($batchId == $bt['id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($bt['batch_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label font-weight-bold">Department</label>
                <select name="dept_id" class="form-select">
                    <option value="">-- All Departments --</option>
                    <?php foreach ($departments as $dept): ?>
                        <option value="<?php echo $dept['id']; ?>" <?php echo ($deptId == $dept['id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($dept['dept_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-oxford w-100"><i class="bi bi-filter me-1"></i> Filter</button>
                <a href="all_students.php" class="btn btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>

    <!-- Students Table Card -->
    <div class="card-custom p-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <div class="text-muted small">
                Showing <strong><?php echo min($offset + 1, $totalRecords); ?></strong> to <strong><?php echo min($offset + $limit, $totalRecords); ?></strong> of <strong><?php echo $totalRecords; ?></strong> students
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Roll No</th>
                        <th>ZPRN</th>
                        <th>Student Name</th>
                        <th>Email Address</th>
                        <th>Mobile Number</th>
                        <th>Batch</th>
                        <th>Department</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($students)): ?>
                        <?php foreach ($students as $st): ?>
                            <tr>
                                <td><span class="badge bg-secondary"><?php echo htmlspecialchars($st['roll_no']); ?></span></td>
                                <td class="fw-bold text-primary"><?php echo htmlspecialchars($st['prn']); ?></td>
                                <td class="fw-bold"><?php echo htmlspecialchars($st['name']); ?></td>
                                <td><?php echo htmlspecialchars($st['email']); ?></td>
                                <td><?php echo htmlspecialchars($st['phone']); ?></td>
                                <td><span class="badge bg-info text-dark"><?php echo htmlspecialchars($st['batch_name'] ?? 'Batch C1'); ?></span></td>
                                <td><small class="text-muted"><?php echo htmlspecialchars($st['dept_name']); ?></small></td>
                                <td><span class="badge bg-success">Active</span></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="8" class="text-center text-danger py-4 fw-bold"><i class="bi bi-person-x-fill me-2 fs-5"></i> User not found. No student records found in your assigned batch / scope.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <?php renderPagination($page, $totalPages, 'all_students.php', $_GET); ?>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
