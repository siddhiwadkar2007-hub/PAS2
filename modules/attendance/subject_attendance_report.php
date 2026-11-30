<?php
$pageTitle = "Subject-wise Attendance Report - Practical Assessment ERP";
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
checkAuth();

$pdo = getDBConnection();
$userRole = $_SESSION['role_key'] ?? '';
$currentUserId = $_SESSION['user_id'] ?? 0;

// Fetch Student Profile if student
$studentId = 0;
$student = null;
if ($userRole === 'student') {
    $stmt = $pdo->prepare("
        SELECT s.*, d.dept_name, b.batch_name, ay.year_code, sem.sem_label 
        FROM students s 
        JOIN departments d ON s.department_id = d.id 
        LEFT JOIN batches b ON s.batch_id = b.id 
        JOIN academic_years ay ON s.academic_year_id = ay.id 
        JOIN semesters sem ON s.semester_id = sem.id 
        WHERE s.user_id = ?
    ");
    $stmt->execute([$currentUserId]);
    $student = $stmt->fetch();
    $studentId = $student['id'] ?? 0;
} elseif ($userRole === 'parent') {
    $stmt = $pdo->prepare("
        SELECT s.*, d.dept_name, b.batch_name, ay.year_code, sem.sem_label 
        FROM parents p 
        JOIN students s ON p.student_id = s.id 
        JOIN departments d ON s.department_id = d.id 
        LEFT JOIN batches b ON s.batch_id = b.id 
        JOIN academic_years ay ON s.academic_year_id = ay.id 
        JOIN semesters sem ON s.semester_id = sem.id 
        WHERE p.user_id = ?
    ");
    $stmt->execute([$currentUserId]);
    $student = $stmt->fetch();
    $studentId = $student['id'] ?? 0;
} else {
    // Default to first student if staff/admin viewing
    $student = $pdo->query("SELECT * FROM students ORDER BY id ASC LIMIT 1")->fetch();
    $studentId = $student['id'] ?? 0;
}

if (in_array($userRole, ['student', 'parent'])) {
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

// Fetch reference data for filters
$years = $pdo->query("SELECT * FROM academic_years ORDER BY id ASC")->fetchAll();
$semesters = $pdo->query("SELECT * FROM semesters ORDER BY sem_number ASC")->fetchAll();
$allSubsRaw = $pdo->query("SELECT id, subject_code, subject_name, academic_year_id, semester_id FROM subjects ORDER BY subject_name ASC")->fetchAll();

$subjectsByYearSem = [];
foreach ($allSubsRaw as $subItem) {
    $k = $subItem['academic_year_id'] . '_' . $subItem['semester_id'];
    $subjectsByYearSem[$k][] = $subItem;
    $subjectsByYearSem['all'][] = $subItem;
}

// Selected Filter parameters
$selectedYearId = (int)($_GET['year_id'] ?? $student['academic_year_id'] ?? ($years[0]['id'] ?? 1));
$selectedSemId = (int)($_GET['sem_id'] ?? $student['semester_id'] ?? ($semesters[0]['id'] ?? 1));

// Available subjects for selected Academic Year & Semester
$subFetchStmt = $pdo->prepare("SELECT * FROM subjects WHERE academic_year_id = ? AND semester_id = ? ORDER BY subject_name ASC");
$subFetchStmt->execute([$selectedYearId, $selectedSemId]);
$availableSubjects = $subFetchStmt->fetchAll();
if (empty($availableSubjects)) {
    $availableSubjects = $allSubsRaw;
}

$defaultSubId = !empty($availableSubjects) ? $availableSubjects[0]['id'] : 0;
$selectedSubjectId = (int)($_GET['subject_id'] ?? $defaultSubId);

$validSubIds = array_column($availableSubjects, 'id');
if (!in_array($selectedSubjectId, $validSubIds) && !empty($validSubIds)) {
    $selectedSubjectId = $validSubIds[0];
}

// Fetch Attendance Data for the selected subject
$subAttSummary = null;
$subAttDetails = [];

if ($selectedSubjectId > 0 && $studentId > 0) {
    $subAttSumStmt = $pdo->prepare("
        SELECT s.id AS subject_id, s.subject_code, s.subject_name,
               COUNT(p.id) AS total_sessions,
               COUNT(CASE WHEN att.status = 'Present' THEN 1 END) AS present_count,
               COUNT(CASE WHEN att.status = 'Absent' THEN 1 END) AS absent_count
        FROM subjects s
        LEFT JOIN practicals p ON p.subject_id = s.id
        LEFT JOIN attendance att ON att.practical_id = p.id AND att.student_id = ?
        WHERE s.id = ?
        GROUP BY s.id
    ");
    $subAttSumStmt->execute([$studentId, $selectedSubjectId]);
    $subAttSummary = $subAttSumStmt->fetch();

    $subAttDetStmt = $pdo->prepare("
        SELECT p.experiment_no, p.experiment_title, p.practical_date, att.status, att.attendance_date, sp.name AS marked_by_name
        FROM practicals p
        LEFT JOIN attendance att ON att.practical_id = p.id AND att.student_id = ?
        LEFT JOIN subject_faculty sf ON sf.subject_id = p.subject_id
        LEFT JOIN staff_profiles sp ON sf.faculty_user_id = sp.user_id
        WHERE p.subject_id = ?
        ORDER BY p.experiment_no ASC
    ");
    $subAttDetStmt->execute([$studentId, $selectedSubjectId]);
    $subAttDetails = $subAttDetStmt->fetchAll();
}
?>

<div class="container-fluid p-4">
    <!-- Header Title Banner -->
    <div class="d-flex justify-content-between align-items-center mb-4 no-print">
        <div>
            <h4 class="fw-bold text-primary mb-1"><i class="bi bi-calendar-check me-2"></i> Subject-wise Attendance Report</h4>
            <p class="text-muted small mb-0">Academic Year, Semester &amp; Subject Date-Wise Session Attendance Log</p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <button onclick="printReport()" class="btn btn-oxford"><i class="bi bi-printer me-1"></i> Print Report</button>
            <button onclick="saveReportAsPDF('Subject_Attendance_Report')" class="btn btn-outline-danger"><i class="bi bi-file-earmark-pdf me-1"></i> Save as PDF</button>
            <button onclick="exportTableToExcel('subjectAttendanceTable', 'Subject_Attendance_Report')" class="btn btn-outline-success"><i class="bi bi-file-earmark-excel me-1"></i> Save as Excel</button>
        </div>
    </div>

    <!-- Filter Controls Card: Academic Year -> Class -> Semester -> Division -> Subject -> Batch -> Experiment -> Fetch -->
    <div class="card-custom p-4 mb-4 no-print">
        <form method="GET" action="subject_attendance_report.php" class="row g-3 align-items-end">
            <!-- 1. Academic Year -->
            <div class="col-md-2">
                <label class="form-label fw-bold small text-muted">Academic Year</label>
                <select name="year_id" id="att_year_id" class="form-select">
                    <?php foreach ($years as $y): ?>
                        <option value="<?php echo $y['id']; ?>" <?php echo ($selectedYearId == $y['id']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($y['year_code']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- 2. Class -->
            <div class="col-md-1">
                <label class="form-label fw-bold small text-muted">Class</label>
                <select name="class_code" id="att_class_code" class="form-select">
                    <option value="FY" <?php echo (($_GET['class_code'] ?? 'FY') === 'FY') ? 'selected' : ''; ?>>FY</option>
                    <option value="SY" <?php echo (($_GET['class_code'] ?? '') === 'SY') ? 'selected' : ''; ?>>SY</option>
                    <option value="TY" <?php echo (($_GET['class_code'] ?? '') === 'TY') ? 'selected' : ''; ?>>TY</option>
                    <option value="BY" <?php echo (($_GET['class_code'] ?? '') === 'BY') ? 'selected' : ''; ?>>BY</option>
                </select>
            </div>

            <!-- 3. Semester -->
            <div class="col-md-2">
                <label class="form-label fw-bold small text-muted">Semester</label>
                <select name="sem_id" id="att_sem_id" class="form-select">
                    <?php foreach ($semesters as $sm): ?>
                        <option value="<?php echo $sm['id']; ?>" <?php echo ($selectedSemId == $sm['id']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($sm['sem_label']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- 4. Division -->
            <div class="col-md-1">
                <label class="form-label fw-bold small text-muted">Division</label>
                <select name="division" id="att_division" class="form-select">
                    <option value="ALL" <?php echo (($_GET['division'] ?? '') === 'ALL') ? 'selected' : ''; ?>>All Divs</option>
                    <option value="A" <?php echo (($_GET['division'] ?? '') === 'A') ? 'selected' : ''; ?>>A</option>
                    <option value="B" <?php echo (($_GET['division'] ?? 'B') === 'B') ? 'selected' : ''; ?>>B</option>
                    <option value="C" <?php echo (($_GET['division'] ?? '') === 'C') ? 'selected' : ''; ?>>C</option>
                    <option value="D" <?php echo (($_GET['division'] ?? '') === 'D') ? 'selected' : ''; ?>>D</option>
                </select>
            </div>

            <!-- 5. Subject (Assigned for Faculty) -->
            <div class="col-md-2">
                <label class="form-label fw-bold small text-muted"><i class="bi bi-lock-fill text-warning me-1"></i> Subject (Assigned)</label>
                <select name="subject_id" id="att_subject_id" class="form-select fw-bold">
                    <option value="">-- Select Subject --</option>
                    <?php foreach ($availableSubjects as $sub): ?>
                        <option value="<?php echo $sub['id']; ?>" <?php echo ($selectedSubjectId == $sub['id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($sub['subject_name'] . ' (' . $sub['subject_code'] . ')'); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <input type="text" id="att_subject_display" class="form-control bg-light fw-bold text-primary small mt-1" value="Loading..." readonly style="display: none;">
            </div>

            <!-- 6. Batch -->
            <div class="col-md-1">
                <label class="form-label fw-bold small text-muted">Batch</label>
                <select name="batch_id" id="att_batch_id" class="form-select">
                    <option value="0">All</option>
                </select>
            </div>

            <!-- 7. Experiment -->
            <div class="col-md-2">
                <label class="form-label fw-bold small text-muted">Experiment</label>
                <select name="practical_id" id="att_practical_id" class="form-select fw-bold">
                    <option value="0">All Experiments</option>
                </select>
            </div>

            <!-- 8. Fetch Button -->
            <div class="col-md-1">
                <button type="submit" name="fetch_students" value="1" class="btn btn-oxford w-100 fw-bold">
                    <i class="bi bi-funnel-fill"></i> Fetch
                </button>
            </div>
        </form>
    </div>

    <!-- Attendance Summary KPI Stats Row -->
    <?php if ($subAttSummary): 
        $subTot = count($subAttDetails);
        $subPres = (int)($subAttSummary['present_count'] ?? 0);
        $subAbs = (int)($subAttSummary['absent_count'] ?? 0);
        $subPending = max(0, $subTot - ($subPres + $subAbs));
        $subRate = ($subTot > 0 && ($subPres + $subAbs) > 0) ? round(($subPres / ($subPres + $subAbs)) * 100, 1) : 0;
    ?>
        <div class="row g-3 mb-4">
            <div class="col-md-3">
                <div class="card-custom p-3 text-center">
                    <small class="text-muted d-block">Subject</small>
                    <span class="fw-bold text-primary fs-6"><?php echo htmlspecialchars($subAttSummary['subject_name']); ?></span>
                    <small class="d-block text-muted">(<?php echo htmlspecialchars($subAttSummary['subject_code']); ?>)</small>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card-custom p-3 text-center">
                    <small class="text-muted d-block">Total Practical Sessions</small>
                    <span class="fw-bold fs-4"><?php echo $subTot; ?></span>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card-custom p-3 text-center">
                    <small class="text-muted d-block">Attendance Breakdown</small>
                    <span class="fw-bold fs-6 text-success"><?php echo $subPres; ?> Present</span> / 
                    <span class="fw-bold fs-6 text-danger"><?php echo $subAbs; ?> Absent</span>
                    <?php if ($subPending > 0): ?>
                        <small class="d-block text-muted">(<?php echo $subPending; ?> Pending)</small>
                    <?php endif; ?>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card-custom p-3 text-center">
                    <small class="text-muted d-block">Attendance Rate</small>
                    <span class="fw-bold fs-4 <?php echo ($subRate >= 75) ? 'text-success' : 'text-danger'; ?>"><?php echo $subRate; ?>%</span>
                </div>
            </div>
        </div>

        <!-- Date-Wise Session Table Card -->
        <div class="card-custom p-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="fw-bold text-primary mb-0"><i class="bi bi-journal-check me-2"></i> Date-Wise Session Attendance Log</h5>
                <span class="badge bg-secondary"><?php echo htmlspecialchars($student['name'] ?? 'Student'); ?> (Roll: <?php echo htmlspecialchars($student['roll_no'] ?? '-'); ?>)</span>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 90px;">Exp No.</th>
                            <th>Experiment Title</th>
                            <th>Conduction Date</th>
                            <th>Attendance Marked Date</th>
                            <th>Instructor</th>
                            <th class="text-center" style="width: 140px;">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($subAttDetails)): ?>
                            <?php foreach ($subAttDetails as $exp): ?>
                                <tr>
                                    <td><span class="badge bg-primary">Exp #<?php echo htmlspecialchars($exp['experiment_no']); ?></span></td>
                                    <td class="fw-bold"><?php echo htmlspecialchars($exp['experiment_title']); ?></td>
                                    <td><small class="text-muted"><?php echo htmlspecialchars($exp['practical_date']); ?></small></td>
                                    <td><small class="text-muted"><?php echo htmlspecialchars($exp['attendance_date'] ?? '-'); ?></small></td>
                                    <td><small><?php echo htmlspecialchars($exp['marked_by_name'] ?? 'Faculty'); ?></small></td>
                                    <td class="text-center">
                                        <?php if ($exp['status'] === 'Present'): ?>
                                            <span class="badge bg-success px-3 py-2"><i class="bi bi-check-circle me-1"></i> Present</span>
                                        <?php elseif ($exp['status'] === 'Absent'): ?>
                                            <span class="badge bg-danger px-3 py-2"><i class="bi bi-x-circle me-1"></i> Absent</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary px-3 py-2">Not Marked</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="6" class="text-center text-muted py-4">No experiment attendance logs found for this subject.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php else: ?>
        <div class="card-custom p-5 text-center text-muted">
            <i class="bi bi-info-circle fs-2 d-block mb-2 text-primary"></i>
            Select Academic Year, Semester, and Subject above, then click <strong>Fetch Report</strong> to view date-wise attendance records.
        </div>
    <?php endif; ?>
</div>

<script>
const subjectsMap = <?php echo json_encode($subjectsByYearSem); ?>;

function onYearSemChange(yearIdElId, semIdElId, subSelectElId, currentSelectedId) {
    const yearVal = document.getElementById(yearIdElId)?.value;
    const semVal = document.getElementById(semIdElId)?.value;
    const subSel = document.getElementById(subSelectElId);
    if (!subSel) return;
    
    subSel.innerHTML = '';
    const key = yearVal + '_' + semVal;
    const subs = subjectsMap[key] || subjectsMap['all'] || [];
    
    if (subs.length === 0) {
        const opt = document.createElement('option');
        opt.value = '';
        opt.textContent = '-- No Subjects Found --';
        subSel.appendChild(opt);
    } else {
        subs.forEach(s => {
            const opt = document.createElement('option');
            opt.value = s.id;
            opt.textContent = s.subject_name + ' (' + s.subject_code + ')';
            if (s.id == currentSelectedId) {
                opt.selected = true;
            }
            subSel.appendChild(opt);
        });
    }
}
<script src="<?php echo BASE_URL; ?>assets/js/faculty_filter_chain.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    initFacultyFilterChain({
        yearId: 'att_year_id',
        classCode: 'att_class_code',
        semId: 'att_sem_id',
        division: 'att_division',
        subjectId: 'att_subject_id',
        subjectDisplayId: 'att_subject_display',
        batchId: 'att_batch_id',
        practicalId: 'att_practical_id',
        baseUrl: '<?php echo BASE_URL; ?>'
    });
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
