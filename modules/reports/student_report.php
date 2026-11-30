<?php
$pageTitle = "Student Performance Report - Practical Assessment ERP";
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
checkAuth();

$pdo = getDBConnection();
$userRole = $_SESSION['role_key'];
$userId = $_SESSION['user_id'];

if (in_array($userRole, ['student', 'parent']) && !isAssessmentVisibilityEnabled()) {
    echo '<div class="container-fluid p-4"><div class="alert alert-warning p-4 shadow-sm text-center card-custom"><i class="bi bi-lock-fill fs-1 text-warning d-block mb-2"></i><h4 class="fw-bold">Assessment &amp; Marksheet Access Disabled</h4><p class="mb-0 text-dark">Assessment and Marksheet access has not been enabled by the Admin/HOD.</p></div></div>';
    require_once __DIR__ . '/../../includes/footer.php';
    exit();
}

$targetStudentId = 0;

if ($userRole === 'student') {
    $stStmt = $pdo->prepare("SELECT id FROM students WHERE user_id = ?");
    $stStmt->execute([$userId]);
    $targetStudentId = (int)$stStmt->fetchColumn();
} elseif ($userRole === 'parent') {
    $pStmt = $pdo->prepare("SELECT student_id FROM parents WHERE user_id = ?");
    $pStmt->execute([$userId]);
    $targetStudentId = (int)$pStmt->fetchColumn();
} else {
    // Faculty/Admin/HOD/GFM search
    $searchQuery = sanitizeInput($_GET['search_term'] ?? '');
    if (!empty($searchQuery)) {
        $stStmt = $pdo->prepare("SELECT id FROM students WHERE prn = ? OR name LIKE ? OR roll_no = ? ORDER BY CAST(roll_no AS UNSIGNED) ASC, id ASC");
        $stStmt->execute([$searchQuery, "%{$searchQuery}%", $searchQuery]);
        $cands = $stStmt->fetchAll(PDO::FETCH_COLUMN);
        if (!empty($cands)) {
            if ($userRole === 'gfm') {
                foreach ($cands as $candId) {
                    if (isStudentInGfmScope($pdo, $userId, (int)$candId)) {
                        $targetStudentId = (int)$candId;
                        break;
                    }
                }
                if ($targetStudentId == 0) {
                    $targetStudentId = (int)$cands[0];
                }
            } else {
                $targetStudentId = (int)$cands[0];
            }
        }
    }
    if ($targetStudentId == 0) {
        if ($userRole === 'gfm') {
            $allSts = $pdo->query("SELECT id FROM students ORDER BY CAST(roll_no AS UNSIGNED) ASC, id ASC")->fetchAll(PDO::FETCH_COLUMN);
            foreach ($allSts as $sId) {
                if (isStudentInGfmScope($pdo, $userId, (int)$sId)) {
                    $targetStudentId = (int)$sId;
                    break;
                }
            }
        }
        if ($targetStudentId == 0) {
            $targetStudentId = (int)($pdo->query("SELECT id FROM students ORDER BY CAST(roll_no AS UNSIGNED) ASC LIMIT 1")->fetchColumn());
        }
    }
}

// Fetch Student Info
$stInfoStmt = $pdo->prepare("
    SELECT s.*, d.dept_name, b.batch_name, ay.year_code, sem.sem_label 
    FROM students s 
    JOIN departments d ON s.department_id = d.id 
    LEFT JOIN batches b ON s.batch_id = b.id 
    JOIN academic_years ay ON s.academic_year_id = ay.id 
    JOIN semesters sem ON s.semester_id = sem.id 
    WHERE s.id = ?
");
$stInfoStmt->execute([$targetStudentId]);
$student = $stInfoStmt->fetch();

if ($student && in_array($userRole, ['gfm', 'faculty', 'class_teacher'])) {
    if (!isStudentInScope($pdo, $userId, $userRole, $targetStudentId)) {
        $student = null;
        $scopeError = true;
    }
}

// Fetch Experiment-wise Attendance and Marks
$reportStmt = $pdo->prepare("
    SELECT p.experiment_no, p.experiment_title, p.practical_date, s.subject_code, s.subject_name,
           att.status AS attendance_status,
           ass.regularity_marks, ass.conduction_marks, ass.output_marks, ass.viva_marks, ass.total_marks, ass.remarks
    FROM practicals p
    JOIN subjects s ON p.subject_id = s.id
    LEFT JOIN attendance att ON p.id = att.practical_id AND att.student_id = ?
    LEFT JOIN assessments ass ON p.id = ass.practical_id AND ass.student_id = ?
    ORDER BY s.subject_code ASC, p.experiment_no ASC
");
$reportStmt->execute([$targetStudentId, $targetStudentId]);
$records = $reportStmt->fetchAll();

// Overall Stats
$totalExp = count($records);
$presentCount = 0;
$totalMarksSum = 0;
foreach ($records as $r) {
    if (($r['attendance_status'] ?? '') === 'Present') $presentCount++;
    $totalMarksSum += (int)($r['total_marks'] ?? 0);
}
$attPercentage = ($totalExp > 0) ? round(($presentCount / $totalExp) * 100, 1) : 0;
$avgScore = ($totalExp > 0) ? round($totalMarksSum / $totalExp, 1) : 0;
?>

<div class="container-fluid p-4">
    <!-- Staff Search Control -->
    <?php if (in_array($userRole, ['faculty', 'gfm', 'hod', 'admin'])): ?>
        <div class="card-custom p-3 mb-4 no-print">
            <form method="GET" action="" class="row g-2 align-items-center">
                <div class="col-md-9">
                    <input type="text" name="search_term" class="form-control" placeholder="Search Student by Name, ZPRN, or Roll Number..." value="<?php echo htmlspecialchars($_GET['search_term'] ?? ''); ?>">
                </div>
                <div class="col-md-3">
                    <button type="submit" class="btn btn-oxford w-100"><i class="bi bi-search me-1"></i> Search Student</button>
                </div>
            </form>
        </div>
    <?php endif; ?>

    <?php if (!empty($scopeError) || !empty($gfmScopeError)): ?>
        <div class="alert alert-danger p-4 text-center card-custom shadow-sm border-start border-danger border-4">
            <i class="bi bi-person-x-fill fs-2 text-danger d-block mb-2"></i>
            <h5 class="fw-bold text-danger">User not found</h5>
            <p class="mb-0 text-dark">User not found or student is not assigned to your batch / scope.</p>
        </div>
    <?php elseif ($student): ?>
        <div class="d-flex justify-content-between align-items-start border-bottom pb-3 mb-3">
            <div>
                <h4 class="fw-bold text-primary mb-1"><?php echo INSTITUTE_NAME; ?></h4>
                <p class="text-muted small mb-0"><?php echo DEPARTMENT_NAME; ?> | Practical Assessment Marksheet</p>
            </div>
            <div class="text-end no-print d-flex gap-2 justify-content-end flex-wrap">
                <button onclick="printReport()" class="btn btn-sm btn-oxford">
                    <i class="bi bi-printer me-1"></i> Print Report
                </button>
                <button onclick="saveReportAsPDF('Student_Report_<?php echo htmlspecialchars($student['prn'] ?? ''); ?>')" class="btn btn-sm btn-outline-danger">
                    <i class="bi bi-file-earmark-pdf me-1"></i> Save as PDF
                </button>
                <?php if (in_array($_SESSION['role_key'] ?? '', ['admin', 'hod', 'gfm', 'class_teacher', 'faculty'])): ?>
                    <button onclick="exportTableToExcel('studentReportTable', 'Student_Report_<?php echo htmlspecialchars($student['prn'] ?? ''); ?>')" class="btn btn-sm btn-outline-success">
                        <i class="bi bi-file-earmark-excel me-1"></i> Save as Excel
                    </button>
                <?php endif; ?>
            </div>
        </div>

        <div class="row g-3">
            <div class="col-md-4">
                <span class="text-muted d-block small">Student Name</span>
                <strong class="fs-6"><?php echo htmlspecialchars($student['name'] ?? '-'); ?></strong>
            </div>
            <div class="col-md-4">
                <span class="text-muted d-block small">ZPRN Number</span>
                <strong class="fs-6 text-primary"><?php echo htmlspecialchars($student['prn'] ?? '-'); ?></strong>
            </div>
            <div class="col-md-4">
                <span class="text-muted d-block small">Roll No &amp; Batch</span>
                <strong class="fs-6"><?php echo htmlspecialchars($student['roll_no'] ?? '-'); ?> (<?php echo htmlspecialchars($student['batch_name'] ?? 'Batch C1'); ?>)</strong>
            </div>
            <div class="col-md-4">
                <span class="text-muted d-block small">Academic Session</span>
                <strong><?php echo htmlspecialchars($student['year_code'] ?? '2025-26'); ?> (<?php echo htmlspecialchars($student['sem_label'] ?? 'Sem 2'); ?>)</strong>
            </div>
            <div class="col-md-4">
                <span class="text-muted d-block small">Overall Attendance</span>
                <strong class="text-success"><?php echo $attPercentage; ?>% (<?php echo $presentCount; ?> / <?php echo $totalExp; ?> Sessions)</strong>
            </div>
            <div class="col-md-4">
                <span class="text-muted d-block small">Average Performance</span>
                <strong class="text-primary"><?php echo $avgScore; ?> / 25 Marks</strong>
            </div>
        </div>
    </div>

    <!-- Experiment Records Table -->
    <div class="card-custom p-4">
        <h5 class="fw-bold text-primary mb-3"><i class="bi bi-journal-check me-2"></i> Experiment-wise Practical Evaluation Breakdown</h5>
        <div class="table-responsive">
            <table class="table table-bordered align-middle mb-0 report-table" id="studentReportTable">
                <thead class="table-light">
                    <tr>
                        <th style="width: 60px;">Exp #</th>
                        <th>Subject</th>
                        <th>Experiment Title</th>
                        <th>Date</th>
                        <th>Attendance</th>
                        <th>Reg (5)</th>
                        <th>Cond (10)</th>
                        <th>Out (5)</th>
                        <th>Viva (5)</th>
                        <th>Total (/25)</th>
                        <th>Remarks</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($records)): ?>
                        <?php foreach ($records as $r): ?>
                            <tr>
                                <td><span class="badge bg-secondary">Exp <?php echo $r['experiment_no']; ?></span></td>
                                <td><small class="fw-bold"><?php echo htmlspecialchars($r['subject_code']); ?></small></td>
                                <td class="fw-bold"><?php echo htmlspecialchars($r['experiment_title']); ?></td>
                                <td><small><?php echo htmlspecialchars($r['practical_date']); ?></small></td>
                                <td>
                                    <?php if (($r['attendance_status'] ?? '') === 'Present'): ?>
                                        <span class="badge bg-success">Present</span>
                                    <?php else: ?>
                                        <span class="badge bg-danger">Absent</span>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo (int)($r['regularity_marks'] ?? 0); ?></td>
                                <td><?php echo (int)($r['conduction_marks'] ?? 0); ?></td>
                                <td><?php echo (int)($r['output_marks'] ?? 0); ?></td>
                                <td><?php echo (int)($r['viva_marks'] ?? 0); ?></td>
                                <td class="fw-bold text-primary"><?php echo (int)($r['total_marks'] ?? 0); ?> / 25</td>
                                <td><small class="text-muted"><?php echo htmlspecialchars($r['remarks'] ?? '-'); ?></small></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="11" class="text-center text-muted py-3">No evaluation records found for this student.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
