<?php
$pageTitle = "Attendance Reports - Practical Assessment ERP";
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
checkAuth();

$pdo = getDBConnection();

$yearId = (int)($_GET['year_id'] ?? 0);
$semId = (int)($_GET['sem_id'] ?? 0);
$subjectId = (int)($_GET['subject_id'] ?? 0);
$batchId = (int)($_GET['batch_id'] ?? 0);

$userRole = $_SESSION['role_key'] ?? '';
$currentUserId = $_SESSION['user_id'] ?? 0;

// Fetch faculty assigned batches
$facultyUserBatches = [];
if (in_array($userRole, ['faculty', 'gfm', 'class_teacher', 'hod', 'admin'])) {
    $fbStmt = $pdo->prepare("
        SELECT 
            sf.id AS sf_id,
            b.id AS batch_id,
            b.batch_name,
            b.division,
            COALESCE(NULLIF(b.class_code, ''), 'FY') AS class_code,
            ay.id AS academic_year_id,
            ay.year_code,
            sem.id AS semester_id,
            sem.sem_label,
            s.id AS subject_id,
            s.subject_name,
            s.subject_code,
            (
                SELECT COUNT(DISTINCT st.id) 
                FROM students st 
                WHERE st.batch_id = b.id OR (
                    st.batch_id IN (
                        SELECT b2.id FROM batches b2 
                        WHERE b2.batch_name = b.batch_name 
                          AND (b2.division = b.division OR b2.division IS NULL OR b2.division = '')
                    )
                )
            ) AS total_students
        FROM subject_faculty sf 
        JOIN batches b ON sf.batch_id = b.id 
        JOIN subjects s ON sf.subject_id = s.id 
        JOIN academic_years ay ON b.academic_year_id = ay.id 
        JOIN semesters sem ON b.semester_id = sem.id 
        WHERE sf.faculty_user_id = ?
        ORDER BY ay.year_code DESC, s.subject_code ASC, b.batch_name ASC
    ");
    $fbStmt->execute([$currentUserId]);
    $facultyUserBatches = $fbStmt->fetchAll();

    if (empty($facultyUserBatches)) {
        $fbStmt = $pdo->query("
            SELECT 
                b.id AS batch_id,
                b.batch_name,
                b.division,
                COALESCE(NULLIF(b.class_code, ''), 'FY') AS class_code,
                ay.id AS academic_year_id,
                ay.year_code,
                sem.id AS semester_id,
                sem.sem_label,
                s.id AS subject_id,
                s.subject_name,
                s.subject_code,
                (SELECT COUNT(DISTINCT st.id) FROM students st WHERE st.batch_id = b.id) AS total_students
            FROM batches b
            JOIN subjects s ON b.subject_id = s.id 
            JOIN academic_years ay ON b.academic_year_id = ay.id 
            JOIN semesters sem ON b.semester_id = sem.id 
            ORDER BY ay.year_code DESC, s.subject_code ASC, b.batch_name ASC
        ");
        $facultyUserBatches = $fbStmt->fetchAll();
    }
}

$currentBatch = null;
if ($batchId > 0) {
    $bDetails = $pdo->prepare("SELECT b.*, s.subject_name, s.subject_code FROM batches b JOIN subjects s ON b.subject_id = s.id WHERE b.id = ?");
    $bDetails->execute([$batchId]);
    $currentBatch = $bDetails->fetch();
}

$joinClause = ($subjectId > 0)
    ? "JOIN attendance a ON s.id = a.student_id JOIN practicals p ON a.practical_id = p.id"
    : "LEFT JOIN attendance a ON s.id = a.student_id LEFT JOIN practicals p ON a.practical_id = p.id";

$query = "
    SELECT s.id AS student_id, s.roll_no, s.prn, s.name, b.batch_name,
           COUNT(a.id) AS total_sessions,
           SUM(CASE WHEN a.status = 'Present' THEN 1 ELSE 0 END) AS present_count,
           SUM(CASE WHEN a.status = 'Absent' THEN 1 ELSE 0 END) AS absent_count
    FROM students s
    LEFT JOIN batches b ON s.batch_id = b.id
    {$joinClause}
    WHERE 1=1
";

$params = [];

if ($subjectId > 0) {
    $query .= " AND p.subject_id = ?";
    $params[] = $subjectId;
}

if ($userRole === 'student') {
    $query .= " AND s.user_id = ?";
    $params[] = $currentUserId;
}

if ($yearId > 0) {
    $query .= " AND s.academic_year_id = ?";
    $params[] = $yearId;
}
if ($semId > 0) {
    $query .= " AND s.semester_id = ?";
    $params[] = $semId;
}
if ($batchId > 0) {
    $query .= " AND (s.batch_id = ? OR s.batch_id IN (SELECT id FROM batches WHERE batch_name = (SELECT batch_name FROM batches WHERE id = ?)))";
    $params[] = $batchId;
    $params[] = $batchId;
}

$query .= " GROUP BY s.id ORDER BY CAST(s.roll_no AS UNSIGNED) ASC, s.roll_no ASC";

$stmt = $pdo->prepare($query);
$stmt->execute($params);
$attSummary = $stmt->fetchAll();

// Fetch detailed attendance per student for modal view
$detailedQuery = "
    SELECT a.student_id, p.experiment_no, p.experiment_title, p.practical_date, s.subject_name, a.status
    FROM attendance a
    JOIN practicals p ON a.practical_id = p.id
    JOIN subjects s ON p.subject_id = s.id
    WHERE 1=1
";
if ($userRole === 'student') {
    $detailedQuery .= " AND a.student_id = (SELECT id FROM students WHERE user_id = " . (int)$currentUserId . ")";
}
if ($subjectId > 0) {
    $detailedQuery .= " AND p.subject_id = " . (int)$subjectId;
}
$detailedQuery .= " ORDER BY p.experiment_no ASC";

$studentDetailsRaw = $pdo->query($detailedQuery)->fetchAll();
$studentDetailsMap = [];
foreach ($studentDetailsRaw as $d) {
    $studentDetailsMap[$d['student_id']][] = $d;
}
// Admin / HOD / Staff Filter Data Initialization
$classCode = sanitizeInput($_GET['class_code'] ?? 'FY');
$division = sanitizeInput($_GET['division'] ?? 'C');
$adminYears = $pdo->query("SELECT * FROM academic_years ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
$adminSemesters = $pdo->query("SELECT * FROM semesters ORDER BY sem_number ASC")->fetchAll(PDO::FETCH_ASSOC);
$adminSubjects = $pdo->query("SELECT * FROM subjects ORDER BY subject_name ASC")->fetchAll(PDO::FETCH_ASSOC);

// Selected Subject & Practicals for Division Attendance Matrix Report
$selectedSubjectObj = null;
if ($subjectId > 0) {
    $subStmt = $pdo->prepare("
        SELECT s.*, ay.year_code, sem.sem_label 
        FROM subjects s 
        LEFT JOIN academic_years ay ON s.academic_year_id = ay.id 
        LEFT JOIN semesters sem ON s.semester_id = sem.id 
        WHERE s.id = ?
    ");
    $subStmt->execute([$subjectId]);
    $selectedSubjectObj = $subStmt->fetch(PDO::FETCH_ASSOC);
}

// Fetch practical experiments created ONLY under selected subject
$subjectPracticals = [];
if ($subjectId > 0) {
    $pracStmt = $pdo->prepare("SELECT id, experiment_no, experiment_title, practical_date FROM practicals WHERE subject_id = ? ORDER BY experiment_no ASC");
    $pracStmt->execute([$subjectId]);
    $subjectPracticals = $pracStmt->fetchAll(PDO::FETCH_ASSOC);
}

// Fetch division students
$adminDivisionStudents = [];
if ($batchId > 0) {
    $stSql = "SELECT s.id AS student_id, s.roll_no, s.prn, s.name, s.division, b.batch_name FROM students s LEFT JOIN batches b ON s.batch_id = b.id WHERE (s.batch_id = ? OR s.batch_id IN (SELECT id FROM batches WHERE batch_name = (SELECT batch_name FROM batches WHERE id = ?))) ORDER BY CAST(s.roll_no AS UNSIGNED) ASC, s.roll_no ASC";
    $stStmt = $pdo->prepare($stSql);
    $stStmt->execute([$batchId, $batchId]);
    $adminDivisionStudents = $stStmt->fetchAll(PDO::FETCH_ASSOC);
} elseif (in_array($userRole, ['gfm', 'class_teacher'])) {
    if ($userRole === 'gfm') {
        $ranges = getGfmAllocatedRollRanges($pdo, $currentUserId);
        if (!empty($ranges)) {
            $rangeConditions = [];
            foreach ($ranges as $r) {
                $rFrom = (int)$r['roll_from'];
                $rTo = (int)$r['roll_to'];
                if ($rTo <= 100) {
                    $fullFrom = 1300 + $rFrom;
                    $fullTo = 1300 + $rTo;
                    $rangeConditions[] = "(s.academic_year_id = {$r['academic_year_id']} AND s.year_code = " . $pdo->quote($r['class_code']) . " AND (CAST(s.roll_no AS UNSIGNED) BETWEEN {$rFrom} AND {$rTo} OR CAST(s.roll_no AS UNSIGNED) BETWEEN {$fullFrom} AND {$fullTo}))";
                } else {
                    $rangeConditions[] = "(s.academic_year_id = {$r['academic_year_id']} AND s.year_code = " . $pdo->quote($r['class_code']) . " AND CAST(s.roll_no AS UNSIGNED) BETWEEN {$rFrom} AND {$rTo})";
                }
            }
            $stSql = "SELECT s.id AS student_id, s.roll_no, s.prn, s.name, s.division, b.batch_name FROM students s LEFT JOIN batches b ON s.batch_id = b.id WHERE (" . implode(' OR ', $rangeConditions) . ") ORDER BY CAST(s.roll_no AS UNSIGNED) ASC, s.roll_no ASC";
            $adminDivisionStudents = $pdo->query($stSql)->fetchAll(PDO::FETCH_ASSOC);
        } else {
            $gfmBatchStmt = $pdo->prepare("SELECT id FROM batches WHERE gfm_user_id = ? UNION SELECT batch_id FROM gfm_allocations WHERE faculty_user_id = ?");
            $gfmBatchStmt->execute([$currentUserId, $currentUserId]);
            $batchIds = array_filter($gfmBatchStmt->fetchAll(PDO::FETCH_COLUMN));
            if (!empty($batchIds)) {
                $inClause = implode(',', array_fill(0, count($batchIds), '?'));
                $stStmt = $pdo->prepare("SELECT s.id AS student_id, s.roll_no, s.prn, s.name, s.division, b.batch_name FROM students s LEFT JOIN batches b ON s.batch_id = b.id WHERE s.batch_id IN ($inClause) ORDER BY CAST(s.roll_no AS UNSIGNED) ASC, s.roll_no ASC");
                $stStmt->execute($batchIds);
                $adminDivisionStudents = $stStmt->fetchAll(PDO::FETCH_ASSOC);
            }
        }
    } elseif ($userRole === 'class_teacher') {
        ensureClassTeacherAllocationsTable($pdo);
        $ctAllocStmt = $pdo->prepare("SELECT * FROM class_teacher_allocations WHERE faculty_user_id = ? ORDER BY id DESC LIMIT 1");
        $ctAllocStmt->execute([$currentUserId]);
        $ctAlloc = $ctAllocStmt->fetch();
        if ($ctAlloc) {
            $ctClass = $ctAlloc['class_code'];
            $ctDiv = $ctAlloc['division'];
            $divClean = str_replace('Division ', '', trim($ctDiv));
            $divFull = 'Division ' . $divClean;
            $stStmt = $pdo->prepare("SELECT s.id AS student_id, s.roll_no, s.prn, s.name, s.division, b.batch_name FROM students s LEFT JOIN batches b ON s.batch_id = b.id WHERE s.year_code = ? AND (s.division = ? OR s.division = ? OR s.division = ?) ORDER BY CAST(s.roll_no AS UNSIGNED) ASC, s.roll_no ASC");
            $stStmt->execute([$ctClass, $ctDiv, $divClean, $divFull]);
            $adminDivisionStudents = $stStmt->fetchAll(PDO::FETCH_ASSOC);
        }
    }
} elseif ($subjectId > 0 || isset($_GET['fetch_report'])) {
    $divClean = str_replace('Division ', '', trim($division));
    $divFull = 'Division ' . $divClean;
    
    $stSql = "SELECT s.id AS student_id, s.roll_no, s.prn, s.name, s.division, b.batch_name FROM students s LEFT JOIN batches b ON s.batch_id = b.id WHERE (s.division = ? OR s.division = ? OR s.division = ? OR s.division IS NULL OR s.division = '')";
    $stParams = [$division, $divClean, $divFull];
    if ($yearId > 0) {
        $stSql .= " AND (s.academic_year_id = ? OR s.academic_year_id IS NULL OR s.academic_year_id = 0)";
        $stParams[] = $yearId;
    }
    $stSql .= " ORDER BY CAST(s.roll_no AS UNSIGNED) ASC, s.roll_no ASC";
    $stStmt = $pdo->prepare($stSql);
    $stStmt->execute($stParams);
    $adminDivisionStudents = $stStmt->fetchAll(PDO::FETCH_ASSOC);
}

// Build Attendance Matrix Map (student_id -> practical_id -> status)
$attMatrixMap = [];
if (!empty($adminDivisionStudents) && !empty($subjectPracticals)) {
    $pracIds = array_column($subjectPracticals, 'id');
    $inClause = implode(',', array_fill(0, count($pracIds), '?'));
    $attMatrixStmt = $pdo->prepare("SELECT student_id, practical_id, status FROM attendance WHERE practical_id IN ($inClause)");
    $attMatrixStmt->execute($pracIds);
    foreach ($attMatrixStmt->fetchAll(PDO::FETCH_ASSOC) as $aRec) {
        $attMatrixMap[$aRec['student_id']][$aRec['practical_id']] = $aRec['status'];
    }
}
?>

<?php if (in_array($userRole, ['student', 'parent'])): 
    $student = null;
    $studentId = 0;
    if ($userRole === 'student') {
        $stStmt = $pdo->prepare("
            SELECT s.*, d.dept_name, b.batch_name, ay.year_code, sem.sem_label 
            FROM students s 
            JOIN departments d ON s.department_id = d.id 
            LEFT JOIN batches b ON s.batch_id = b.id 
            JOIN academic_years ay ON s.academic_year_id = ay.id 
            JOIN semesters sem ON s.semester_id = sem.id 
            WHERE s.user_id = ?
        ");
        $stStmt->execute([$currentUserId]);
        $student = $stStmt->fetch();
        $studentId = (int)($student['id'] ?? 0);
    } else {
        $stStmt = $pdo->prepare("
            SELECT s.*, d.dept_name, b.batch_name, ay.year_code, sem.sem_label, p.name AS parent_name 
            FROM parents p 
            JOIN students s ON p.student_id = s.id 
            JOIN departments d ON s.department_id = d.id 
            LEFT JOIN batches b ON s.batch_id = b.id 
            JOIN academic_years ay ON s.academic_year_id = ay.id 
            JOIN semesters sem ON s.semester_id = sem.id 
            WHERE p.user_id = ?
        ");
        $stStmt->execute([$currentUserId]);
        $student = $stStmt->fetch();
        $studentId = (int)($student['id'] ?? 0);
    }

    // Fetch subjects assigned to the student's Academic Year and Semester
    $studentYearId = (int)($student['academic_year_id'] ?? 1);
    $studentSemId = (int)($student['semester_id'] ?? 1);

    $subStmt = $pdo->prepare("
        SELECT id, subject_code, subject_name 
        FROM subjects 
        WHERE academic_year_id = ? AND semester_id = ? 
        ORDER BY subject_name ASC
    ");
    $subStmt->execute([$studentYearId, $studentSemId]);
    $studentSubjects = $subStmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($studentSubjects)) {
        $studentSubjects = $pdo->query("SELECT id, subject_code, subject_name FROM subjects ORDER BY subject_name ASC")->fetchAll(PDO::FETCH_ASSOC);
    }

    $defaultSubId = !empty($studentSubjects) ? (int)$studentSubjects[0]['id'] : 0;
    $selectedSubjectId = (int)($_GET['subject_id'] ?? $defaultSubId);

    $expRecords = [];
    if ($studentId > 0) {
        if ($selectedSubjectId > 0) {
            $attStmt = $pdo->prepare("
                SELECT 
                    p.id AS practical_id,
                    p.experiment_no,
                    p.experiment_title,
                    COALESCE(att.attendance_date, p.practical_date) AS exp_date,
                    s.subject_code,
                    s.subject_name,
                    att.status AS attendance_status
                FROM practicals p
                JOIN subjects s ON p.subject_id = s.id
                LEFT JOIN attendance att ON p.id = att.practical_id AND att.student_id = ?
                WHERE p.subject_id = ?
                ORDER BY p.experiment_no ASC, p.practical_date DESC
            ");
            $attStmt->execute([$studentId, $selectedSubjectId]);
        } else {
            $attStmt = $pdo->prepare("
                SELECT 
                    p.id AS practical_id,
                    p.experiment_no,
                    p.experiment_title,
                    COALESCE(att.attendance_date, p.practical_date) AS exp_date,
                    s.subject_code,
                    s.subject_name,
                    att.status AS attendance_status
                FROM practicals p
                JOIN subjects s ON p.subject_id = s.id
                LEFT JOIN attendance att ON p.id = att.practical_id AND att.student_id = ?
                ORDER BY s.subject_code ASC, p.experiment_no ASC
            ");
            $attStmt->execute([$studentId]);
        }
        $expRecords = $attStmt->fetchAll(PDO::FETCH_ASSOC);
    }

    $totalExp = count($expRecords);
    $totalPresent = 0;
    $totalAbsent = 0;

    foreach ($expRecords as $rec) {
        $st = $rec['attendance_status'] ?? 'Absent';
        if ($st === 'Present') {
            $totalPresent++;
        } else {
            $totalAbsent++;
        }
    }

    $attPercentage = ($totalExp > 0) ? round(($totalPresent / $totalExp) * 100, 1) : 0;
?>

<div class="container-fluid p-4">
    <!-- Header Banner -->
    <div class="card-custom p-4 mb-4 text-white" style="background: linear-gradient(135deg, #002147 0%, #0f2c59 100%);">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
            <div>
                <h3 class="fw-bold mb-1"><i class="bi bi-clipboard-data me-2"></i> Attendance Report</h3>
                <p class="mb-0 text-white-50 fs-6">
                    Student: <strong><?php echo htmlspecialchars($student['name'] ?? '-'); ?></strong> | ZPRN: <strong><?php echo htmlspecialchars($student['prn'] ?? '-'); ?></strong> | Roll No: <strong><?php echo htmlspecialchars($student['roll_no'] ?? '-'); ?></strong> | Batch: <strong><?php echo htmlspecialchars($student['batch_name'] ?? '-'); ?></strong>
                </p>
            </div>
            <?php if (!empty($expRecords)): ?>
                <div class="d-flex gap-2 no-print">
                    <button type="button" onclick="window.print()" class="btn btn-light text-primary fw-bold shadow-sm">
                        <i class="bi bi-printer me-1"></i> Print Report
                    </button>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Subject Selection Filter Card -->
    <div class="card-custom p-4 mb-4 shadow-sm border-start border-primary border-4 no-print">
        <form method="GET" action="" class="row g-3 align-items-end">
            <div class="col-md-8 col-lg-6">
                <label for="student_subject_id" class="form-label fw-bold text-dark mb-1">
                    <i class="bi bi-journal-bookmark me-1 text-primary"></i> Select Subject
                </label>
                <select name="subject_id" id="student_subject_id" class="form-select form-select-md shadow-sm border-primary" required>
                    <option value="0">-- All Enrolled Subjects --</option>
                    <?php foreach ($studentSubjects as $sub): ?>
                        <option value="<?php echo $sub['id']; ?>" <?php echo ($selectedSubjectId == $sub['id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($sub['subject_code'] . ' - ' . $sub['subject_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4 col-lg-3">
                <button type="submit" class="btn btn-primary btn-md w-100 fw-bold shadow-sm">
                    <i class="bi bi-search me-1"></i> Fetch
                </button>
            </div>
        </form>
    </div>

    <!-- Attendance Table -->
    <div class="card-custom p-4 mb-4 shadow-sm">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="fw-bold text-primary mb-0"><i class="bi bi-journal-check me-2"></i> Practical Experiment Attendance Logs</h5>
            <div class="d-flex align-items-center gap-2">
                <span class="badge bg-primary rounded-pill px-3 py-1.5 fs-8"><?php echo $totalExp; ?> Experiments</span>
                <?php if (!empty($expRecords)): ?>
                    <button type="button" onclick="window.print()" class="btn btn-outline-primary btn-sm fw-bold no-print shadow-sm">
                        <i class="bi bi-printer me-1"></i> Print Report
                    </button>
                <?php endif; ?>
            </div>
        </div>
        <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle mb-0" id="studentAttReportTable">
                <thead class="table-light text-uppercase fw-bold" style="font-size: 0.85rem;">
                    <tr>
                        <th class="text-center" style="width: 70px;">Sr. No.</th>
                        <th class="text-start">Experiment Name</th>
                        <th class="text-center" style="width: 180px;">Date of Experiment</th>
                        <th class="text-center" style="width: 140px;">Attendance</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($expRecords)): ?>
                        <?php $srNo = 1; foreach ($expRecords as $row): 
                            $expTitle = htmlspecialchars($row['subject_name']) . " (" . htmlspecialchars($row['subject_code']) . ") - Exp #" . htmlspecialchars($row['experiment_no']) . ": " . htmlspecialchars($row['experiment_title']);
                            $expDate = !empty($row['exp_date']) ? date('d-m-Y', strtotime($row['exp_date'])) : '-';
                            $isPresent = (($row['attendance_status'] ?? '') === 'Present');
                        ?>
                            <tr>
                                <td class="text-center font-monospace fw-bold"><?php echo $srNo++; ?></td>
                                <td class="text-start fw-bold text-dark"><?php echo $expTitle; ?></td>
                                <td class="text-center"><?php echo $expDate; ?></td>
                                <td class="text-center">
                                    <?php if ($isPresent): ?>
                                        <span class="badge bg-success px-3 py-1.5 fs-8 fw-bold rounded-pill">
                                            <i class="bi bi-check-circle-fill me-1"></i> Present
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-danger px-3 py-1.5 fs-8 fw-bold rounded-pill">
                                            <i class="bi bi-x-circle-fill me-1"></i> Absent
                                        </span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="4" class="text-center text-muted py-4">No practical experiment attendance records found for this subject.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Summary Below Table -->
    <div class="row g-3">
        <div class="col-6 col-md-3">
            <div class="card-custom p-3 text-center shadow-sm border-start border-primary border-4">
                <small class="text-muted d-block uppercase fw-bold fs-8">Total Experiments</small>
                <span class="fw-bold fs-4 text-dark"><?php echo $totalExp; ?></span>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card-custom p-3 text-center shadow-sm border-start border-success border-4">
                <small class="text-muted d-block uppercase fw-bold fs-8">Total Present</small>
                <span class="fw-bold fs-4 text-success"><?php echo $totalPresent; ?></span>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card-custom p-3 text-center shadow-sm border-start border-danger border-4">
                <small class="text-muted d-block uppercase fw-bold fs-8">Total Absent</small>
                <span class="fw-bold fs-4 text-danger"><?php echo $totalAbsent; ?></span>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card-custom p-3 text-center shadow-sm border-start border-info border-4">
                <small class="text-muted d-block uppercase fw-bold fs-8">Attendance Percentage</small>
                <span class="fw-bold fs-4 <?php echo ($attPercentage >= 75) ? 'text-success' : 'text-danger'; ?>">
                    <?php echo $attPercentage; ?>%
                </span>
            </div>
        </div>
    </div>
</div>

<?php 
require_once __DIR__ . '/../../includes/footer.php';
return;
endif;
?>

<div class="container-fluid p-4">
    <div class="d-flex justify-content-between align-items-center mb-4 no-print">
        <div>
            <h4 class="fw-bold text-primary mb-1"><i class="bi bi-clipboard-data me-2"></i> Division Attendance Report</h4>
            <p class="text-muted small mb-0">Consolidated division-wise practical attendance matrix report</p>
        </div>
    </div>

    <!-- Attendance Search & Filter Bar / Cards Grid -->
    <?php if ($userRole === 'faculty'): ?>
        <?php if ($batchId <= 0): ?>
            <!-- Subject Teacher Assigned Batches Cards Grid (Photo 1 Style) -->
            <div class="card-custom p-4 mb-4 shadow-sm border-start border-primary border-4 no-print">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="fw-bold text-primary mb-0">
                        <i class="bi bi-layers-fill me-2"></i> Select Assigned Batch for Attendance Report
                    </h5>
                    <span class="badge bg-primary rounded-pill px-3 py-1.5 fs-7">
                        <?php echo count($facultyUserBatches); ?> Active Batches
                    </span>
                </div>

                <?php if (!empty($facultyUserBatches)): ?>
                    <div class="row g-3">
                        <?php foreach ($facultyUserBatches as $fb): ?>
                            <div class="col-md-6 col-lg-4 col-xl-4">
                                <a href="attendance_report.php?batch_id=<?php echo $fb['batch_id']; ?>&subject_id=<?php echo $fb['subject_id']; ?>&year_id=<?php echo $fb['academic_year_id']; ?>&sem_id=<?php echo $fb['semester_id']; ?>&division=<?php echo urlencode($fb['division']); ?>" 
                                   class="text-decoration-none">
                                    <div class="p-3.5 rounded-4 shadow-sm style-card-hover transition-all border" style="border: 2px solid #2563eb !important; background: #ffffff;">
                                        <div class="d-flex align-items-center gap-3">
                                            <div class="flex-shrink-0 d-flex align-items-center justify-content-center shadow-sm" style="width: 52px; height: 52px; background-color: #dbeafe; color: #2563eb; border-radius: 50%;">
                                                <i class="bi bi-file-earmark-bar-graph-fill fs-4"></i>
                                            </div>
                                            <div class="flex-grow-1 min-w-0">
                                                <div class="d-flex justify-content-between align-items-center mb-1">
                                                    <h4 class="fw-bold text-dark mb-0 fs-5">
                                                        <?php echo htmlspecialchars($fb['batch_name']); ?>
                                                    </h4>
                                                    <span class="badge rounded-pill border border-primary-subtle text-primary bg-primary-subtle px-2.5 py-1 fw-bold fs-8">
                                                        <?php echo htmlspecialchars($fb['year_code']); ?>
                                                    </span>
                                                </div>
                                                <p class="text-secondary small fw-bold mb-1 text-truncate" style="font-size: 0.82rem; text-transform: uppercase;" title="<?php echo htmlspecialchars($fb['subject_name']); ?>">
                                                    <i class="bi bi-journal-text me-1"></i><?php echo htmlspecialchars($fb['subject_name']); ?>
                                                </p>
                                                <div class="d-flex align-items-center gap-3 text-secondary small fw-semibold mb-2" style="font-size: 0.88rem;">
                                                    <span><strong>Sem:</strong> <?php echo htmlspecialchars($fb['sem_label']); ?></span>
                                                    <span><strong>Div:</strong> <?php echo htmlspecialchars($fb['division']); ?></span>
                                                </div>
                                                <div class="pt-2 border-top d-flex justify-content-between align-items-center" style="font-size: 0.85rem;">
                                                    <span class="text-secondary fw-semibold">Total Students</span>
                                                    <span class="badge bg-primary text-white rounded-pill px-3 py-1.5 fw-bold fs-8">
                                                        <i class="bi bi-people-fill me-1"></i><?php echo (int)$fb['total_students']; ?> Students
                                                    </span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </a>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <div class="p-3 text-center text-muted bg-light rounded">
                        <i class="bi bi-info-circle me-1"></i> No assigned batches currently allocated to your account.
                    </div>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <!-- Selected Batch Header Card (Photo 2 Style) -->
            <div class="card-custom p-3 mb-4 bg-light border d-flex justify-content-between align-items-center flex-wrap gap-3 no-print" style="border-radius: 14px; border: 1px solid #cbd5e1 !important;">
                <div class="d-flex align-items-center gap-3">
                    <a href="attendance_report.php" class="btn btn-sm btn-outline-primary fw-bold px-3 py-1.5 shadow-sm">
                        <i class="bi bi-arrow-left me-1"></i> Change Batch
                    </a>
                    <div>
                        <h6 class="fw-bold text-dark mb-0 fs-6">
                            Selected Batch: <span class="text-primary fw-bold"><?php echo htmlspecialchars($currentBatch['batch_name'] ?? ''); ?></span>
                            <span class="badge bg-secondary rounded-pill ms-2 px-2.5 py-1 fs-8"><?php echo htmlspecialchars($currentBatch['division'] ?? ''); ?></span>
                        </h6>
                        <small class="text-muted">
                            Subject: <strong><?php echo htmlspecialchars($currentBatch['subject_name'] ?? ''); ?></strong>
                            <?php if (!empty($currentBatch['subject_code'])): ?>
                                (<?php echo htmlspecialchars($currentBatch['subject_code']); ?>)
                            <?php endif; ?>
                        </small>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    <?php elseif (in_array($userRole, ['gfm', 'class_teacher'])): ?>
        <form action="attendance_report.php" method="GET" class="card-custom p-4 mb-4 shadow-sm no-print border-start border-primary border-4">
            <h5 class="fw-bold text-primary mb-3"><i class="bi bi-funnel-fill me-2"></i> Attendance Report Search &amp; Filter</h5>
            <div class="row g-3 align-items-end">
                <div class="col-md-9">
                    <label for="subject_id" class="form-label fw-bold small text-muted">Subject <span class="text-danger">*</span></label>
                    <select name="subject_id" id="subject_id" class="form-select fw-bold" required>
                        <option value="0">-- Select Subject --</option>
                        <?php foreach ($adminSubjects as $sub): ?>
                            <option value="<?php echo $sub['id']; ?>" <?php echo ($subjectId == $sub['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($sub['subject_name']); ?> (<?php echo htmlspecialchars($sub['subject_code']); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <button type="submit" name="fetch_report" value="1" class="btn btn-oxford w-100 fw-bold py-2">
                        <i class="bi bi-funnel-fill me-1"></i> Fetch Report
                    </button>
                </div>
            </div>
        </form>
    <?php else: ?>
        <form action="attendance_report.php" method="GET" class="card-custom p-4 mb-4 shadow-sm no-print">
            <h5 class="fw-bold text-primary mb-3"><i class="bi bi-funnel-fill me-2"></i> Attendance Report Search &amp; Filter</h5>
            <div class="row g-3 align-items-end">
                <div class="col-md-2">
                    <label for="academic_year_id" class="form-label fw-bold small text-muted">Academic Year <span class="text-danger">*</span></label>
                    <select name="year_id" id="academic_year_id" class="form-select" required>
                        <option value="0">All Academic Years</option>
                        <?php foreach ($adminYears as $y): ?>
                            <option value="<?php echo $y['id']; ?>" <?php echo ($yearId == $y['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($y['year_code']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-2">
                    <label for="class_code" class="form-label fw-bold small text-muted">Class <span class="text-danger">*</span></label>
                    <select name="class_code" id="class_code" class="form-select" onchange="filterAdminSemesters()" required>
                        <option value="FY" <?php echo ($classCode === 'FY') ? 'selected' : ''; ?>>FY (First Year)</option>
                        <option value="SY" <?php echo ($classCode === 'SY') ? 'selected' : ''; ?>>SY (Second Year)</option>
                        <option value="TY" <?php echo ($classCode === 'TY') ? 'selected' : ''; ?>>TY (Third Year)</option>
                        <option value="BY" <?php echo ($classCode === 'BY') ? 'selected' : ''; ?>>BY (Final Year)</option>
                    </select>
                </div>

                <div class="col-md-2">
                    <label for="semester_id" class="form-label fw-bold small text-muted">Semester <span class="text-danger">*</span></label>
                    <select name="sem_id" id="semester_id" class="form-select" required>
                        <option value="0">All Semesters</option>
                        <?php foreach ($adminSemesters as $sm): ?>
                            <option value="<?php echo $sm['id']; ?>" data-sem-num="<?php echo $sm['sem_number']; ?>" <?php echo ($semId == $sm['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($sm['sem_label']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-2">
                    <label for="division" class="form-label fw-bold small text-muted">Division <span class="text-danger">*</span></label>
                    <select name="division" id="division" class="form-select fw-bold" required>
                        <option value="A" <?php echo ($division === 'A') ? 'selected' : ''; ?>>Division A</option>
                        <option value="B" <?php echo ($division === 'B') ? 'selected' : ''; ?>>Division B</option>
                        <option value="C" <?php echo ($division === 'C') ? 'selected' : ''; ?>>Division C</option>
                        <option value="D" <?php echo ($division === 'D') ? 'selected' : ''; ?>>Division D</option>
                    </select>
                </div>

                <div class="col-md-3">
                    <label for="subject_id" class="form-label fw-bold small text-muted">Subject <span class="text-danger">*</span></label>
                    <select name="subject_id" id="subject_id" class="form-select fw-bold" required>
                        <option value="0">-- Select Subject --</option>
                        <?php foreach ($adminSubjects as $sub): ?>
                            <option value="<?php echo $sub['id']; ?>" <?php echo ($subjectId == $sub['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($sub['subject_name']); ?> (<?php echo htmlspecialchars($sub['subject_code']); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-1">
                    <button type="submit" name="fetch_report" value="1" class="btn btn-oxford w-100 fw-bold py-2">
                        <i class="bi bi-funnel-fill me-1"></i> Fetch Report
                    </button>
                </div>
            </div>
        </form>
    <?php endif; ?>

    <script>
    function filterAdminSemesters() {
        let classVal = document.getElementById('class_code').value;
        let semSelect = document.getElementById('semester_id');
        let options = semSelect.querySelectorAll('option');

        let semMap = {
            'FY': [1, 2],
            'SY': [3, 4],
            'TY': [5, 6],
            'BY': [7, 8]
        };

        options.forEach(opt => {
            if (!opt.value || opt.value == "0") return;
            let semNum = parseInt(opt.dataset.semNum || opt.textContent.replace(/\D/g, ''));
            if (semMap[classVal] && semMap[classVal].includes(semNum)) {
                opt.hidden = false;
                opt.disabled = false;
            } else {
                opt.hidden = true;
                opt.disabled = true;
            }
        });
    }
    document.addEventListener('DOMContentLoaded', filterAdminSemesters);
    </script>

    <?php if ($subjectId > 0 || isset($_GET['fetch_report'])): ?>
        <!-- Action Bar (Print, PDF, Excel Export & Search Input) -->
        <div class="card-custom p-3 mb-4 shadow-sm no-print">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
                <div class="d-flex gap-2 flex-wrap">
                    <button type="button" onclick="printDivisionAttendanceReport()" class="btn btn-oxford px-3 fw-bold shadow-sm">
                        <i class="bi bi-printer me-1"></i> Print Report
                    </button>
                    <button type="button" onclick="saveAttendancePDF()" class="btn btn-outline-danger px-3 fw-bold shadow-sm">
                        <i class="bi bi-file-earmark-pdf me-1"></i> Save as PDF
                    </button>
                    <button type="button" onclick="exportAttendanceExcel()" class="btn btn-outline-success px-3 fw-bold shadow-sm">
                        <i class="bi bi-file-earmark-excel me-1"></i> Export to Excel
                    </button>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <label for="attMatrixSearchInput" class="form-label small mb-0 fw-bold text-muted">Search Students:</label>
                    <input type="text" id="attMatrixSearchInput" class="form-control form-control-sm" placeholder="Roll No, ZPRN, or Name..." style="width: 230px;" onkeyup="filterAttMatrixTable(this.value)">
                </div>
            </div>
        </div>

        <!-- Official Zeal College Form Header Card (On-Screen & Printable View) -->
        <div class="card-custom p-0 mb-4 shadow-sm" id="printableAttendanceReport" style="background-color: #ffffff; border: 2px solid #0f172a; font-family: 'Times New Roman', Times, serif; color: #000;">
            <table style="width: 100%; border-collapse: collapse; text-align: center;">
                <tr>
                    <td style="width: 110px; border-right: 2px solid #000; padding: 4px; vertical-align: middle; text-align: center;">
                        <img src="<?php echo BASE_URL; ?>assets/images/zeal_logo.png" style="height: 75px; width: auto; max-width: 100px; display: block; margin: 0 auto; object-fit: contain;" alt="Zeal Logo">
                    </td>
                    <td style="padding: 6px 12px; border-right: 2px solid #000; vertical-align: middle; text-align: center;">
                        <h4 style="margin: 0; font-weight: bold; font-size: 16px; font-family: 'Times New Roman', Times, serif; color: #000; letter-spacing: 0.5px; text-transform: uppercase;">ZEAL EDUCATION SOCIETY'S</h4>
                        <h2 style="margin: 3px 0; font-weight: bold; font-size: 20px; font-family: 'Times New Roman', Times, serif; color: #000; text-transform: uppercase;">ZEAL COLLEGE OF ENGINEERING AND RESEARCH</h2>
                        <h5 style="margin: 0; font-weight: bold; font-size: 14px; font-family: 'Times New Roman', Times, serif; color: #000; text-transform: uppercase;">NARHE | PUNE -41 | INDIA</h5>
                    </td>
                    <td style="width: 110px; padding: 4px; vertical-align: middle; text-align: center;">
                        <img src="<?php echo BASE_URL; ?>assets/images/zeal_25_logo.png" style="height: 75px; width: auto; max-width: 100px; display: block; margin: 0 auto; object-fit: contain;" alt="25th Anniversary Logo">
                    </td>
                </tr>
            </table>

            <table style="width: 100%; border-collapse: collapse; border-top: 2px solid #000; font-size: 12px; font-weight: bold; font-family: 'Times New Roman', Times, serif;">
                <tr>
                    <td style="width: 50%; border-right: 2px solid #000; padding: 4px 10px; text-align: left; color: #000;">
                        Record No.: ZCOER-ACAD/R/19A
                    </td>
                    <td style="width: 50%; padding: 4px 10px; text-align: left; color: #000;">
                        Revision: 00
                    </td>
                </tr>
            </table>

            <div style="border-top: 2px solid #000; border-bottom: 2px solid #000; background-color: #fef08a; font-weight: bold; font-size: 14px; font-family: 'Times New Roman', Times, serif; text-align: center; padding: 5px; color: #000;">
                Continuous Attendance Matrix Report
            </div>

            <table style="width: 100%; border-collapse: collapse; font-size: 12px; font-weight: bold; font-family: 'Times New Roman', Times, serif; color: #000; border-bottom: 2px solid #000;">
                <tr>
                    <td style="width: 38%; padding: 4px 10px;"><strong>Department:</strong> Electronics and Computer</td>
                    <td style="width: 27%; padding: 4px 10px;"><strong>Semester:</strong> <?php echo htmlspecialchars($selectedSubjectObj['sem_label'] ?? ('Semester ' . ($semId ?: 2))); ?></td>
                    <td style="width: 35%; padding: 4px 10px;"><strong>Academic Year:</strong> <?php echo htmlspecialchars($selectedSubjectObj['year_code'] ?? '2025-26'); ?></td>
                </tr>
                <tr>
                    <td style="padding: 4px 10px;"><strong>Class:</strong> <?php echo htmlspecialchars(($classCode && $classCode !== 'ALL') ? $classCode : 'FY'); ?> BTech</td>
                    <td style="padding: 4px 10px;"><strong>Div:</strong> <?php echo htmlspecialchars(($division && $division !== 'ALL') ? $division : 'C'); ?></td>
                    <td style="padding: 4px 10px;"><strong>Division:</strong> Division <?php echo htmlspecialchars(($division && $division !== 'ALL') ? $division : 'C'); ?></td>
                </tr>
                <tr>
                    <td colspan="3" style="padding: 4px 10px;"><strong>Course / Subject:</strong> <?php echo htmlspecialchars($selectedSubjectObj['subject_name'] ?? 'Selected Subject'); ?> <?php echo !empty($selectedSubjectObj['subject_code']) ? '(' . htmlspecialchars($selectedSubjectObj['subject_code']) . ')' : ''; ?></td>
                </tr>
            </table>

            <!-- Attendance Matrix Table -->
            <div class="table-responsive">
                <table class="table table-bordered align-middle mb-0" id="attMatrixTable" style="border-collapse: collapse; font-family: 'Times New Roman', Times, serif; width: 100%;">
                    <thead style="background-color: #f8fafc; color: #000; font-size: 11px; font-weight: bold;">
                        <tr>
                            <th class="align-middle text-center" style="width: 45px; border: 1px solid #000;">Sr. No.</th>
                            <th class="align-middle text-center" style="width: 75px; border: 1px solid #000;">Roll No.</th>
                            <th class="align-middle text-start" style="width: 230px; min-width: 210px; border: 1px solid #000; padding-left: 8px;">Student Name</th>
                            <?php if (!empty($subjectPracticals)): ?>
                                <?php foreach ($subjectPracticals as $exp): ?>
                                    <th class="text-center align-middle" style="border: 1px solid #000;" title="<?php echo htmlspecialchars($exp['experiment_title']); ?>">
                                        Exp #<?php echo $exp['experiment_no']; ?>
                                    </th>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <th class="text-center align-middle" style="border: 1px solid #000;">Experiment Status</th>
                            <?php endif; ?>
                            <th class="align-middle text-center" style="width: 90px; border: 1px solid #000;">Total Present</th>
                            <th class="align-middle text-center" style="width: 100px; border: 1px solid #000;">Attendance %</th>
                        </tr>
                    </thead>
                    <tbody style="font-size: 11px; color: #000;">
                        <?php if (!empty($adminDivisionStudents)): ?>
                            <?php $srNo = 1; foreach ($adminDivisionStudents as $st): ?>
                                <?php 
                                    $stId = $st['student_id'];
                                    $presentCount = 0;
                                    $totalExps = count($subjectPracticals);
                                ?>
                                <tr class="att-row-item" data-search="<?php echo htmlspecialchars(strtolower($st['roll_no'] . ' ' . ($st['prn'] ?? '') . ' ' . $st['name'])); ?>">
                                    <td class="text-center" style="border: 1px solid #000; padding: 4px;"><?php echo $srNo++; ?></td>
                                    <td class="text-center fw-bold" style="border: 1px solid #000; padding: 4px; font-family: monospace;"><?php echo htmlspecialchars($st['roll_no']); ?></td>
                                    <td class="fw-bold text-start" style="border: 1px solid #000; padding: 4px 8px; width: 230px; min-width: 210px;"><?php echo htmlspecialchars($st['name']); ?></td>
                                    <?php if (!empty($subjectPracticals)): ?>
                                        <?php foreach ($subjectPracticals as $exp): ?>
                                            <?php 
                                                $pId = $exp['id'];
                                                $stStatus = $attMatrixMap[$stId][$pId] ?? 'Absent';
                                                if ($stStatus === 'Present') {
                                                    $presentCount++;
                                                }
                                            ?>
                                            <td class="text-center" style="border: 1px solid #000; padding: 4px;">
                                                <?php if ($stStatus === 'Present'): ?>
                                                    <span class="badge bg-success px-2 py-1">P</span>
                                                <?php else: ?>
                                                    <span class="badge bg-danger px-2 py-1">A</span>
                                                <?php endif; ?>
                                            </td>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <td class="text-center text-muted" style="border: 1px solid #000; padding: 4px;">-</td>
                                    <?php endif; ?>
                                    <?php 
                                        $attPct = ($totalExps > 0) ? round(($presentCount / $totalExps) * 100, 1) : 0;
                                    ?>
                                    <td class="text-center fw-bold text-primary" style="border: 1px solid #000; padding: 4px;"><?php echo $presentCount; ?> / <?php echo $totalExps; ?></td>
                                    <td class="text-center fw-bold" style="border: 1px solid #000; padding: 4px;">
                                        <span class="badge <?php echo ($attPct >= 75) ? 'bg-success' : 'bg-danger'; ?> px-2 py-1 fs-7"><?php echo $attPct; ?>%</span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="<?php echo 5 + max(1, count($subjectPracticals)); ?>" class="text-center text-muted py-5">
                                    <i class="bi bi-search display-4 text-primary d-block mb-3"></i>
                                    <h5 class="fw-bold text-dark mb-1">Search or Select Filters to View Division Attendance Report</h5>
                                    <p class="mb-0 text-muted">Select Academic Year, Class, Semester, Division, and Subject above then click <strong>Fetch Report</strong>.</p>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Printable Footer Signatures -->
            <div style="padding: 24px; display: flex; justify-content: space-between; text-align: center; font-size: 11px; font-weight: bold; font-family: 'Times New Roman', Times, serif; background-color: #fff;">
                <div style="width: 40%; border-top: 1px dashed #000; padding-top: 6px;">
                    <p style="margin: 2px 0 0 0;">Subject Teacher Signature</p>
                    <p style="margin: 0; color: #475569; font-size: 10px; font-weight: normal;">Faculty Member</p>
                </div>
                <div style="width: 40%; border-top: 1px dashed #000; padding-top: 6px;">
                    <p style="margin: 2px 0 0 0;">Head of Department (HoD)</p>
                    <p style="margin: 0; color: #475569; font-size: 10px; font-weight: normal;">Department of Electronics &amp; Computer Engineering</p>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>

<script>
function printDivisionAttendanceReport() {
    let printContents = document.getElementById('printableAttendanceReport').outerHTML;
    let printWin = window.open('', '', 'width=1100,height=800');
    printWin.document.write(`
        <!DOCTYPE html>
        <html>
        <head>
            <title>Division Attendance Report</title>
            <link rel="stylesheet" href="<?php echo BASE_URL; ?>assets/css/bootstrap.min.css">
            <style>
                @page { size: landscape; margin: 10mm; }
                body { font-family: 'Times New Roman', Times, serif; color: #000; background: #fff; padding: 10px; }
                .badge { border: 1px solid #000; font-weight: bold; padding: 2px 5px; }
                .bg-success { background-color: #198754 !important; color: #fff !important; }
                .bg-danger { background-color: #dc3545 !important; color: #fff !important; }
            </style>
        </head>
        <body onload="window.print(); window.close();">
            ${printContents}
        </body>
        </html>
    `);
    printWin.document.close();
}

function filterAttMatrixTable(query) {
    let filter = query.toLowerCase().trim();
    let rows = document.querySelectorAll('.att-row-item');
    rows.forEach(r => {
        let text = r.getAttribute('data-search') || '';
        if (text.includes(filter)) {
            r.style.display = '';
        } else {
            r.style.display = 'none';
        }
    });
}

function exportAttendanceExcel() {
    let table = document.getElementById('attMatrixTable');
    if (!table) return;
    let html = table.outerHTML;
    let url = 'data:application/vnd.ms-excel,' + encodeURIComponent(html);
    let downloadLink = document.createElement("a");
    document.body.appendChild(downloadLink);
    downloadLink.href = url;
    downloadLink.download = 'Division_Attendance_Report.xls';
    downloadLink.click();
    document.body.removeChild(downloadLink);
}

function saveAttendancePDF() {
    window.print();
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
