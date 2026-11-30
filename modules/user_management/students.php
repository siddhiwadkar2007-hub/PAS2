<?php
$pageTitle = "Student Management - Practical Assessment ERP";
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
checkAuth();

$pdo = getDBConnection();

$search = sanitizeInput($_GET['search'] ?? '');
$userRoleKey = $_SESSION['role_key'] ?? '';
$currentUserId = $_SESSION['user_id'] ?? 0;

$whereClause = "WHERE 1=1";
$queryParams = [];

if (!empty($search)) {
    $whereClause .= " AND (s.name LIKE ? OR s.prn LIKE ? OR s.roll_no LIKE ? OR s.email LIKE ?)";
    $queryParams[] = "%{$search}%";
    $queryParams[] = "%{$search}%";
    $queryParams[] = "%{$search}%";
    $queryParams[] = "%{$search}%";
}

if ($userRoleKey === 'faculty') {
    $sfStmt = $pdo->prepare("SELECT sf.batch_id FROM subject_faculty sf WHERE sf.faculty_user_id = ?");
    $sfStmt->execute([$currentUserId]);
    $bIds = array_filter($sfStmt->fetchAll(PDO::FETCH_COLUMN));
    if (!empty($bIds)) {
        $whereClause .= " AND s.batch_id IN (" . implode(',', array_fill(0, count($bIds), '?')) . ")";
        $queryParams = array_merge($queryParams, $bIds);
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

$query = "
    SELECT s.*, d.dept_name, b.batch_name, u.status 
    FROM students s 
    JOIN departments d ON s.department_id = d.id 
    LEFT JOIN batches b ON s.batch_id = b.id 
    JOIN users u ON s.user_id = u.id 
    {$whereClause} 
    ORDER BY s.id DESC LIMIT 15
";

$stmt = $pdo->prepare($query);
$stmt->execute($queryParams);
$students = $stmt->fetchAll();
?>

<div class="container-fluid p-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold text-primary mb-1"><i class="bi bi-people-fill me-2"></i> Student Directory</h4>
            <p class="text-muted small mb-0">Enrolled students for Academic Session 2025–26 (Division C)</p>
        </div>
        <?php if ($_SESSION['role_key'] === 'admin'): ?>
            <a href="<?php echo BASE_URL; ?>modules/admin/add_user.php?role=student" class="btn btn-oxford">
                <i class="bi bi-person-plus me-1"></i> Add Student
            </a>
        <?php endif; ?>
    </div>

    <!-- Search Column Card -->
    <div class="card-custom p-3 mb-4">
        <form method="GET" action="" class="row g-2 align-items-center">
            <div class="col-md-9">
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-search text-primary"></i></span>
                    <input type="text" name="search" class="form-control table-search-input" data-table="studentsTable" placeholder="Instant Search Student by Name, ZPRN, Email, or Roll Number..." value="<?php echo htmlspecialchars($search); ?>">
                </div>
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-oxford w-100">Search Students</button>
                <a href="students.php" class="btn btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>

    <!-- Students Table Card -->
    <div class="card-custom p-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="fw-bold text-primary mb-0"><i class="bi bi-people me-2"></i> Recent Student Records (Latest 5)</h5>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" id="studentsTable">
                <thead class="table-light">
                    <tr>
                        <th>Roll No</th>
                        <th>ZPRN</th>
                        <th>Student Name</th>
                        <th>Email Address</th>
                        <th>Mobile Number</th>
                        <th>Batch</th>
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
                                <td><span class="badge bg-success">Active</span></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7" class="text-center text-danger py-4 fw-bold"><i class="bi bi-person-x-fill me-2 fs-5"></i> User not found. No student records found in your assigned batch / scope.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <div class="mt-3 pt-2 border-top text-center">
            <a href="<?php echo BASE_URL; ?>modules/user_management/all_students.php" class="btn btn-outline-primary w-100 fw-bold">
                <i class="bi bi-grid-3x3-gap-fill me-1"></i> View All Students <i class="bi bi-arrow-right ms-1"></i>
            </a>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
