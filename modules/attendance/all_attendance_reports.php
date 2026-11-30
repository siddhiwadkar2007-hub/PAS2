<?php
$pageTitle = "All Attendance Reports - Practical Assessment ERP";
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
require_once __DIR__ . '/../../includes/pagination.php';
checkAuth();

$pdo = getDBConnection();

$subjectId = (int)($_GET['subject_id'] ?? 0);
$yearId = (int)($_GET['year_id'] ?? 0);
$semId = (int)($_GET['sem_id'] ?? 0);
$batchId = (int)($_GET['batch_id'] ?? 0);
$search = sanitizeInput($_GET['search'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));
$limit = 10;
$offset = ($page - 1) * $limit;

// Filter reference data
$years = $pdo->query("SELECT * FROM academic_years ORDER BY id ASC")->fetchAll();
$semesters = $pdo->query("SELECT * FROM semesters ORDER BY sem_number ASC")->fetchAll();
$subjects = $pdo->query("SELECT * FROM subjects ORDER BY subject_name ASC")->fetchAll();
$batches = $pdo->query("SELECT * FROM batches ORDER BY batch_name ASC")->fetchAll();

$userRole = $_SESSION['role_key'] ?? '';
$currentUserId = $_SESSION['user_id'] ?? 0;

if (in_array($userRole, ['student', 'parent'])) {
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
}

// Build Query
$whereClause = "WHERE 1=1";
$params = [];

if ($userRole === 'student') {
    $whereClause .= " AND s.user_id = ?";
    $params[] = $currentUserId;
} elseif ($userRole === 'parent') {
    $whereClause .= " AND s.id IN (SELECT student_id FROM parents WHERE user_id = ?)";
    $params[] = $currentUserId;
}
if ($subjectId > 0) {
    $whereClause .= " AND p.subject_id = ?";
    $params[] = $subjectId;
}
if ($batchId > 0) {
    $whereClause .= " AND s.batch_id = ?";
    $params[] = $batchId;
}
if ($yearId > 0) {
    $whereClause .= " AND s.academic_year_id = ?";
    $params[] = $yearId;
}
if ($semId > 0) {
    $whereClause .= " AND s.semester_id = ?";
    $params[] = $semId;
}
if (!empty($search)) {
    $whereClause .= " AND (s.name LIKE ? OR s.roll_no LIKE ? OR s.prn LIKE ?)";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
    $params[] = "%{$search}%";
}

$joinClause = ($subjectId > 0)
    ? "JOIN attendance a ON s.id = a.student_id JOIN practicals p ON a.practical_id = p.id"
    : "LEFT JOIN attendance a ON s.id = a.student_id LEFT JOIN practicals p ON a.practical_id = p.id";

// Count total
$countQuery = "
    SELECT COUNT(DISTINCT s.id) 
    FROM students s 
    LEFT JOIN batches b ON s.batch_id = b.id 
    {$joinClause}
    {$whereClause}
";
$countStmt = $pdo->prepare($countQuery);
$countStmt->execute($params);
$totalRecords = (int)$countStmt->fetchColumn();
$totalPages = ceil($totalRecords / $limit);

// Main Paginated Query
$query = "
    SELECT s.id AS student_id, s.roll_no, s.prn, s.name, b.batch_name,
           COUNT(a.id) AS total_sessions,
           SUM(CASE WHEN a.status = 'Present' THEN 1 ELSE 0 END) AS present_count,
           SUM(CASE WHEN a.status = 'Absent' THEN 1 ELSE 0 END) AS absent_count
    FROM students s
    LEFT JOIN batches b ON s.batch_id = b.id
    {$joinClause}
    {$whereClause}
    GROUP BY s.id 
    ORDER BY s.roll_no ASC 
    LIMIT {$limit} OFFSET {$offset}
";
$stmt = $pdo->prepare($query);
$stmt->execute($params);
$attSummary = $stmt->fetchAll();

// Detailed attendance breakdown for modal view
$detailedQuery = "
    SELECT a.student_id, p.experiment_no, p.experiment_title, p.practical_date, s.subject_name, a.status
    FROM attendance a
    JOIN practicals p ON a.practical_id = p.id
    JOIN subjects s ON p.subject_id = s.id
";
if ($subjectId > 0) {
    $detailedQuery .= " WHERE p.subject_id = " . (int)$subjectId;
}
$detailedQuery .= " ORDER BY p.experiment_no ASC";

$studentDetailsRaw = $pdo->query($detailedQuery)->fetchAll();
$studentDetailsMap = [];
foreach ($studentDetailsRaw as $d) {
    $studentDetailsMap[$d['student_id']][] = $d;
}
?>

<div class="container-fluid p-4">
    <div class="d-flex justify-content-between align-items-center mb-4 no-print">
        <div>
            <h4 class="fw-bold text-primary mb-1"><i class="bi bi-clipboard-data me-2"></i> All Student Attendance Reports</h4>
            <p class="text-muted small mb-0">Overall &amp; subject-wise session attendance report directory</p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <button onclick="printReport()" class="btn btn-oxford"><i class="bi bi-printer me-1"></i> Print Report</button>
            <button onclick="saveReportAsPDF('All_Attendance_Reports')" class="btn btn-outline-danger"><i class="bi bi-file-earmark-pdf me-1"></i> Save as PDF</button>
            <button onclick="exportTableToExcel('allAttTable', 'All_Attendance_Reports')" class="btn btn-outline-success"><i class="bi bi-file-earmark-excel me-1"></i> Save as Excel</button>
        </div>
    </div>

    <!-- Filter Bar Card -->
    <div class="card-custom p-4 mb-4 no-print">
        <form method="GET" action="all_attendance_reports.php" class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label font-weight-bold">Subject (Overall vs Subject-wise)</label>
                <select name="subject_id" class="form-select fw-bold">
                    <option value="">-- All Subjects (Overall) --</option>
                    <?php foreach ($subjects as $sub): ?>
                        <option value="<?php echo $sub['id']; ?>" <?php echo ($subjectId == $sub['id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($sub['subject_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label font-weight-bold">Search Student</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-search text-primary"></i></span>
                    <input type="text" name="search" class="form-control" placeholder="Search name, roll, or ZPRN..." value="<?php echo htmlspecialchars($search); ?>">
                </div>
            </div>
            <div class="col-md-2">
                <label class="form-label font-weight-bold">Academic Year</label>
                <select name="year_id" class="form-select">
                    <option value="">-- All Years --</option>
                    <?php foreach ($years as $y): ?>
                        <option value="<?php echo $y['id']; ?>" <?php echo ($yearId == $y['id']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($y['year_code']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label font-weight-bold">Batch</label>
                <select name="batch_id" class="form-select">
                    <option value="">-- All Batches --</option>
                    <?php foreach ($batches as $bt): ?>
                        <option value="<?php echo $bt['id']; ?>" <?php echo ($batchId == $bt['id']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($bt['batch_name']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-oxford w-100"><i class="bi bi-filter me-1"></i> Filter</button>
                <a href="all_attendance_reports.php" class="btn btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>

    <!-- Attendance Summary Table -->
    <div class="card-custom p-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <div class="text-muted small">
                Showing <strong><?php echo min($offset + 1, $totalRecords); ?></strong> to <strong><?php echo min($offset + $limit, $totalRecords); ?></strong> of <strong><?php echo $totalRecords; ?></strong> student attendance summaries
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" id="allAttTable">
                <thead class="table-light">
                    <tr>
                        <th style="width: 70px;">Roll No</th>
                        <th>ZPRN</th>
                        <th>Student Name</th>
                        <th>Batch</th>
                        <th class="text-center">Total Sessions</th>
                        <th class="text-center">Present</th>
                        <th class="text-center">Absent</th>
                        <th class="text-center" style="width: 180px;">Attendance %</th>
                        <th class="text-center" style="width: 140px;">Individual Report</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($attSummary)): ?>
                        <?php foreach ($attSummary as $row): ?>
                            <?php 
                                $sId = $row['student_id'];
                                $tot = (int)$row['total_sessions'];
                                $pres = (int)$row['present_count'];
                                $abs = (int)$row['absent_count'];
                                $pct = ($tot > 0) ? round(($pres / $tot) * 100, 1) : 0;
                                $details = $studentDetailsMap[$sId] ?? [];
                            ?>
                            <tr>
                                <td><span class="badge bg-secondary"><?php echo htmlspecialchars($row['roll_no']); ?></span></td>
                                <td class="fw-bold text-primary"><?php echo htmlspecialchars($row['prn']); ?></td>
                                <td class="fw-bold"><?php echo htmlspecialchars($row['name']); ?></td>
                                <td><span class="badge bg-info text-dark"><?php echo htmlspecialchars($row['batch_name'] ?? 'Batch C1'); ?></span></td>
                                <td class="text-center fw-bold"><?php echo $tot; ?></td>
                                <td class="text-center text-success fw-bold"><?php echo $pres; ?></td>
                                <td class="text-center text-danger fw-bold"><?php echo $abs; ?></td>
                                <td class="text-center">
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="fw-bold"><?php echo $pct; ?>%</span>
                                        <div class="progress flex-grow-1" style="height: 8px;">
                                            <div class="progress-bar <?php echo ($pct >= 75) ? 'bg-success' : 'bg-danger'; ?>" style="width: <?php echo $pct; ?>%"></div>
                                        </div>
                                    </div>
                                </td>
                                <td class="text-center">
                                    <button type="button" class="btn btn-sm btn-oxford" data-bs-toggle="modal" data-bs-target="#modal_<?php echo $sId; ?>">
                                        <i class="bi bi-file-earmark-text me-1"></i> View Report
                                    </button>

                                    <!-- Individual Student Modal -->
                                    <div class="modal fade" id="modal_<?php echo $sId; ?>" tabindex="-1" aria-hidden="true">
                                        <div class="modal-dialog modal-lg modal-dialog-centered">
                                            <div class="modal-content text-start">
                                                <div class="modal-header bg-oxford text-white">
                                                    <h5 class="modal-title text-white">
                                                        <i class="bi bi-person-badge me-2"></i> Session Attendance History: <?php echo htmlspecialchars($row['name']); ?>
                                                    </h5>
                                                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                                </div>
                                                <div class="modal-body p-4" id="printArea_<?php echo $sId; ?>">
                                                    <div class="row g-3 mb-3 p-3 bg-light rounded">
                                                        <div class="col-md-3"><strong>Roll No:</strong> <?php echo htmlspecialchars($row['roll_no']); ?></div>
                                                        <div class="col-md-4"><strong>ZPRN:</strong> <?php echo htmlspecialchars($row['prn']); ?></div>
                                                        <div class="col-md-5"><strong>Overall Attendance:</strong> <span class="badge <?php echo ($pct >= 75) ? 'bg-success' : 'bg-danger'; ?>"><?php echo $pct; ?>% (<?php echo $pres; ?>/<?php echo $tot; ?>)</span></div>
                                                    </div>

                                                    <h6 class="fw-bold text-primary mb-3"><i class="bi bi-journal-check me-1"></i> Session Breakdown</h6>
                                                    <div class="table-responsive">
                                                        <table class="table table-sm table-bordered align-middle">
                                                            <thead class="table-light">
                                                                <tr>
                                                                    <th>Exp #</th>
                                                                    <th>Subject</th>
                                                                    <th>Experiment Title</th>
                                                                    <th>Date</th>
                                                                    <th class="text-center">Status</th>
                                                                </tr>
                                                            </thead>
                                                            <tbody>
                                                                <?php if (!empty($details)): ?>
                                                                    <?php foreach ($details as $dt): ?>
                                                                        <tr>
                                                                            <td><span class="badge bg-secondary">Exp <?php echo $dt['experiment_no']; ?></span></td>
                                                                            <td><span class="fw-bold"><?php echo htmlspecialchars($dt['subject_name']); ?></span></td>
                                                                            <td><?php echo htmlspecialchars($dt['experiment_title']); ?></td>
                                                                            <td><small><?php echo htmlspecialchars($dt['practical_date']); ?></small></td>
                                                                            <td class="text-center">
                                                                                <span class="badge <?php echo ($dt['status'] === 'Present') ? 'bg-success' : 'bg-danger'; ?>">
                                                                                    <?php echo htmlspecialchars($dt['status']); ?>
                                                                                </span>
                                                                            </td>
                                                                        </tr>
                                                                    <?php endforeach; ?>
                                                                <?php else: ?>
                                                                    <tr><td colspan="5" class="text-center text-muted">No attendance records found for this student.</td></tr>
                                                                <?php endif; ?>
                                                            </tbody>
                                                        </table>
                                                    </div>
                                                </div>
                                                <div class="modal-footer">
                                                    <button type="button" class="btn btn-oxford btn-sm" onclick="printElement('printArea_<?php echo $sId; ?>', 'Attendance Report - <?php echo htmlspecialchars(addslashes($row['name'])); ?>')">
                                                        <i class="bi bi-printer me-1"></i> Print Report
                                                    </button>
                                                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr><td colspan="9" class="text-center text-muted py-4">No student attendance records found.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <?php renderPagination($page, $totalPages, 'all_attendance_reports.php', $_GET); ?>
    </div>
</div>

<script>
function printElement(elemId, title) {
    let content = document.getElementById(elemId).innerHTML;
    let printWin = window.open('', '', 'width=900,height=700');
    printWin.document.write(`
        <html>
        <head>
            <title>${title}</title>
            <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
            <style>body { font-family: sans-serif; padding: 20px; }</style>
        </head>
        <body>
            <h4 class="mb-3">${title}</h4>
            ${content}
        </body>
        </html>
    `);
    printWin.document.close();
    printWin.focus();
    setTimeout(() => { printWin.print(); printWin.close(); }, 500);
}

function exportTableToExcel(tableID, filename = ''){
    let downloadLink;
    let dataType = 'application/vnd.ms-excel';
    let tableSelect = document.getElementById(tableID);
    let tableHTML = tableSelect.outerHTML.replace(/ /g, '%20');
    
    filename = filename?filename+'.xls':'excel_data.xls';
    downloadLink = document.createElement("a");
    document.body.appendChild(downloadLink);
    
    if(navigator.msSaveOrOpenBlob){
        var blob = new Blob(['\ufeff', tableHTML], {
            type: dataType
        });
        navigator.msSaveOrOpenBlob( blob, filename);
    }else{
        downloadLink.href = 'data:' + dataType + ', ' + tableHTML;
        downloadLink.download = filename;
        downloadLink.click();
    }
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
