<?php
$pageTitle = "Class Students - Practical Assessment ERP";
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
checkRole(['class_teacher', 'faculty', 'gfm', 'hod', 'admin']);

$pdo = getDBConnection();
$userId = $_SESSION['user_id'];

// 1. Fetch Class Teacher Allocation for logged-in user
$allocStmt = $pdo->prepare("
    SELECT ct.*, ay.year_code AS ay_name, sem.sem_label 
    FROM class_teacher_allocations ct
    LEFT JOIN academic_years ay ON ct.academic_year_id = ay.id
    LEFT JOIN semesters sem ON ct.semester_id = sem.id
    WHERE ct.faculty_user_id = ?
    ORDER BY ct.id DESC
    LIMIT 1
");
$allocStmt->execute([$userId]);
$allocation = $allocStmt->fetch(PDO::FETCH_ASSOC);

if ($allocation) {
    $academicYearId = (int)$allocation['academic_year_id'];
    $academicYearName = $allocation['ay_name'] ?: '2025-26';
    $classCode = $allocation['class_code'] ?: 'FY';
    $division = $allocation['division'] ?: 'C';
    $semesterId = (int)$allocation['semester_id'];
    $semesterLabel = $allocation['sem_label'] ?: 'Semester 2';
} else {
    // Fallback default allocation
    $currentAy = $pdo->query("SELECT * FROM academic_years WHERE is_current = 1 LIMIT 1")->fetch();
    $academicYearId = $currentAy ? (int)$currentAy['id'] : 1;
    $academicYearName = $currentAy ? $currentAy['year_code'] : '2025-26';
    $classCode = 'FY';
    $division = 'C';
    $currentSem = $pdo->query("SELECT * FROM semesters WHERE academic_year_id = {$academicYearId} LIMIT 1")->fetch();
    $semesterId = $currentSem ? (int)$currentSem['id'] : 2;
    $semesterLabel = $currentSem ? $currentSem['sem_label'] : 'Semester 2';
}

// 2. Handle Search Query (by Name, ZPRN/PRN, or Roll Number)
$searchQuery = isset($_GET['q']) ? sanitizeInput($_GET['q']) : '';

// 3. Query Students for the Assigned Class & Division
$studentSql = "
    SELECT s.*, d.dept_name, b.batch_name, ay.year_code AS ay_code, sem.sem_label 
    FROM students s 
    LEFT JOIN departments d ON s.department_id = d.id 
    LEFT JOIN batches b ON s.batch_id = b.id 
    LEFT JOIN academic_years ay ON s.academic_year_id = ay.id 
    LEFT JOIN semesters sem ON s.semester_id = sem.id 
    WHERE (s.year_code = ? OR ? = '' OR ? = 'ALL')
      AND (s.division = ? OR ? = '' OR ? = 'ALL')
";
$params = [$classCode, $classCode, $classCode, $division, $division, $division];

if (!empty($searchQuery)) {
    $studentSql .= " AND (s.name LIKE ? OR s.prn LIKE ? OR s.roll_no LIKE ?)";
    $term = "%{$searchQuery}%";
    $params[] = $term;
    $params[] = $term;
    $params[] = $term;
}

$studentSql .= " ORDER BY CAST(s.roll_no AS UNSIGNED) ASC, s.name ASC";

$stmt = $pdo->prepare($studentSql);
$stmt->execute($params);
$students = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Fallback: If 0 students matched, query by class code
if (empty($students)) {
    $fbSql = "
        SELECT s.*, d.dept_name, b.batch_name, ay.year_code AS ay_code, sem.sem_label 
        FROM students s 
        LEFT JOIN departments d ON s.department_id = d.id 
        LEFT JOIN batches b ON s.batch_id = b.id 
        LEFT JOIN academic_years ay ON s.academic_year_id = ay.id 
        LEFT JOIN semesters sem ON s.semester_id = sem.id 
        WHERE (s.year_code = ? OR ? = '')
    ";
    $fbParams = [$classCode, $classCode];
    if (!empty($searchQuery)) {
        $fbSql .= " AND (s.name LIKE ? OR s.prn LIKE ? OR s.roll_no LIKE ?)";
        $term = "%{$searchQuery}%";
        $fbParams[] = $term;
        $fbParams[] = $term;
        $fbParams[] = $term;
    }
    $fbSql .= " ORDER BY CAST(s.roll_no AS UNSIGNED) ASC, s.name ASC";
    $fbStmt = $pdo->prepare($fbSql);
    $fbStmt->execute($fbParams);
    $students = $fbStmt->fetchAll(PDO::FETCH_ASSOC);
}

$totalStudents = count($students);
?>

<div class="container-fluid p-4">
    <!-- Professional Header Card displaying Academic Year, Class, Division, and Semester -->
    <div class="card-custom p-4 mb-4" style="background: linear-gradient(135deg, #002147 0%, #0f2c59 100%); color: #ffffff;">
        <div class="row align-items-center">
            <div class="col-md-7">
                <div class="d-flex align-items-center gap-2 mb-2">
                    <span class="badge bg-primary text-white text-uppercase px-3 py-1 fw-bold fs-7">Assigned Class Details</span>
                    <span class="badge bg-success text-white px-3 py-1 fw-bold fs-7"><i class="bi bi-person-check-fill me-1"></i> Class Teacher</span>
                </div>
                <h3 class="fw-bold mb-2">
                    <i class="bi bi-people-fill me-2"></i> Class Students Directory
                </h3>
                <p class="mb-0 text-white-50 fs-6">
                    Manage and view all students enrolled under your assigned class division.
                </p>
            </div>
            <div class="col-md-5 text-md-end mt-3 mt-md-0">
                <a href="<?php echo BASE_URL; ?>modules/dashboard/class_teacher_dashboard.php" class="btn btn-outline-light fw-bold shadow-sm">
                    <i class="bi bi-arrow-left me-1"></i> Back to Dashboard
                </a>
            </div>
        </div>

        <!-- Class Parameters Pills Header -->
        <div class="row g-2 mt-3 pt-3 border-top border-white-10">
            <div class="col-6 col-md-3">
                <div class="p-2.5 rounded bg-white bg-opacity-10 border border-white-10 text-center">
                    <small class="text-white-50 text-uppercase d-block fw-semibold fs-8">Academic Year</small>
                    <span class="fw-bold fs-6 text-white"><i class="bi bi-calendar-event me-1 text-info"></i> <?php echo htmlspecialchars($academicYearName); ?></span>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="p-2.5 rounded bg-white bg-opacity-10 border border-white-10 text-center">
                    <small class="text-white-50 text-uppercase d-block fw-semibold fs-8">Class</small>
                    <span class="fw-bold fs-6 text-white"><i class="bi bi-mortarboard me-1 text-warning"></i> <?php echo htmlspecialchars($classCode); ?></span>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="p-2.5 rounded bg-white bg-opacity-10 border border-white-10 text-center">
                    <small class="text-white-50 text-uppercase d-block fw-semibold fs-8">Division</small>
                    <span class="fw-bold fs-6 text-white"><i class="bi bi-grid-3x3-gap me-1 text-success"></i> Division <?php echo htmlspecialchars($division); ?></span>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="p-2.5 rounded bg-white bg-opacity-10 border border-white-10 text-center">
                    <small class="text-white-50 text-uppercase d-block fw-semibold fs-8">Semester</small>
                    <span class="fw-bold fs-6 text-white"><i class="bi bi-book-half me-1 text-primary"></i> <?php echo htmlspecialchars($semesterLabel); ?></span>
                </div>
            </div>
        </div>
    </div>

    <!-- Search Bar Card -->
    <div class="card-custom p-4 mb-4">
        <form method="GET" action="" class="row g-3 align-items-center">
            <div class="col-md-9 col-sm-12">
                <label class="form-label fw-bold text-dark fs-7 mb-1">
                    <i class="bi bi-search me-1 text-primary"></i> Search Class Students
                </label>
                <div class="input-group">
                    <span class="input-group-text bg-light text-muted border-end-0">
                        <i class="bi bi-search"></i>
                    </span>
                    <input type="text" 
                           name="q" 
                           class="form-control border-start-0 table-search-input" 
                           data-table="classStudentsTable" 
                           placeholder="Type Student Name, ZPRN / PRN, or Roll Number..." 
                           value="<?php echo htmlspecialchars($searchQuery); ?>">
                </div>
            </div>
            <div class="col-md-3 col-sm-12 d-flex gap-2 align-self-end">
                <button type="submit" class="btn btn-oxford fw-bold flex-grow-1">
                    <i class="bi bi-filter me-1"></i> Filter
                </button>
                <?php if (!empty($searchQuery)): ?>
                    <a href="<?php echo BASE_URL; ?>modules/dashboard/class_teacher_students.php" class="btn btn-outline-secondary fw-bold" title="Reset Search">
                        <i class="bi bi-arrow-counterclockwise"></i>
                    </a>
                <?php endif; ?>
            </div>
        </form>
    </div>

    <!-- Students Table List -->
    <div class="card-custom">
        <div class="card-header bg-white py-3 d-flex justify-content-between align-items-center border-bottom">
            <h5 class="fw-bold mb-0 text-primary">
                <i class="bi bi-list-columns-reverse me-2"></i> Students List (<?php echo $totalStudents; ?> Enrolled)
            </h5>
            <span class="badge bg-primary rounded-pill px-3 py-2 fs-7">
                Class: <?php echo htmlspecialchars($classCode); ?> - Div <?php echo htmlspecialchars($division); ?>
            </span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" id="classStudentsTable">
                <thead class="table-light">
                    <tr>
                        <th style="width: 60px;">#</th>
                        <th style="width: 100px;">Roll No</th>
                        <th style="width: 140px;">ZPRN</th>
                        <th>Student Name</th>
                        <th>Email &amp; Contact</th>
                        <th>Batch</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($students)): ?>
                        <?php foreach ($students as $index => $st): ?>
                            <tr>
                                <td class="fw-semibold text-muted"><?php echo $index + 1; ?></td>
                                <td>
                                    <span class="badge bg-secondary font-monospace"><?php echo htmlspecialchars($st['roll_no']); ?></span>
                                </td>
                                <td>
                                    <span class="badge bg-oxford font-monospace"><?php echo htmlspecialchars($st['prn']); ?></span>
                                </td>
                                <td>
                                    <div class="fw-bold text-dark"><?php echo htmlspecialchars($st['name']); ?></div>
                                    <small class="text-muted fs-8">Division: <?php echo htmlspecialchars($st['division']); ?></small>
                                </td>
                                <td>
                                    <div class="fs-7"><i class="bi bi-envelope text-primary me-1"></i> <?php echo htmlspecialchars($st['email']); ?></div>
                                    <div class="fs-8 text-muted"><i class="bi bi-telephone text-success me-1"></i> <?php echo htmlspecialchars($st['phone'] ?: 'N/A'); ?></div>
                                </td>
                                <td>
                                    <span class="badge bg-info text-dark">
                                        <?php echo htmlspecialchars($st['batch_name'] ?: 'Batch C1'); ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" class="text-center py-5 text-muted">
                                <i class="bi bi-search fs-1 d-block mb-2 text-secondary opacity-50"></i>
                                <h5>No Students Found</h5>
                                <p class="mb-0 fs-7">
                                    <?php echo !empty($searchQuery) ? 'No students matched your search query "' . htmlspecialchars($searchQuery) . '" in this class.' : 'No students enrolled under assigned class ' . htmlspecialchars($classCode) . ' Division ' . htmlspecialchars($division) . '.'; ?>
                                </p>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
