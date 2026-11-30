<?php
$pageTitle = "Student Dashboard - Practical Assessment ERP";
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
checkRole(['student']);

$pdo = getDBConnection();
$userId = $_SESSION['user_id'];

// 1. Fetch Student profile details
$stmt = $pdo->prepare("
    SELECT s.*, d.dept_name, b.batch_name, ay.year_code, sem.sem_label 
    FROM students s 
    JOIN departments d ON s.department_id = d.id 
    LEFT JOIN batches b ON s.batch_id = b.id 
    JOIN academic_years ay ON s.academic_year_id = ay.id 
    JOIN semesters sem ON s.semester_id = sem.id 
    WHERE s.user_id = ?
");
$stmt->execute([$userId]);
$student = $stmt->fetch();
$studentId = $student['id'] ?? 0;

// 2. Fetch overall Attendance Stats
$attStmt = $pdo->prepare("
    SELECT COUNT(*) AS total_sessions, 
           SUM(CASE WHEN status = 'Present' THEN 1 ELSE 0 END) AS present_sessions 
    FROM attendance 
    WHERE student_id = ?
");
$attStmt->execute([$studentId]);
$attStats = $attStmt->fetch();

$totalSessions = (int)($attStats['total_sessions'] ?? 0);
$presentSessions = (int)($attStats['present_sessions'] ?? 0);
$absentSessions = $totalSessions - $presentSessions;
$attendancePercentage = ($totalSessions > 0) ? round(($presentSessions / $totalSessions) * 100, 1) : 0;

// 3. Fetch overall Assessment Stats
$assessmentVisibility = isAssessmentVisibilityEnabled();
$assStmt = $pdo->prepare("
    SELECT COUNT(*) AS total_assessed, 
           AVG(total_marks) AS avg_score 
    FROM assessments 
    WHERE student_id = ?
");
$assStmt->execute([$studentId]);
$assStats = $assStmt->fetch();

$totalAssessed = (int)($assStats['total_assessed'] ?? 0);
$avgMarks = round((float)($assStats['avg_score'] ?? 0), 1);
$avgPercentage = round(($avgMarks / 25) * 100, 1);
?>

<style>
/* Inline styling overrides to guarantee clean cards & zero blue underlines */
.erp-card-link {
    display: flex !important;
    flex-direction: column !important;
    justify-content: space-between !important;
    height: 100% !important;
    background: var(--card-bg, #ffffff) !important;
    border: 1px solid var(--border-color, #e2e8f0) !important;
    border-radius: 14px !important;
    padding: 1.5rem !important;
    text-decoration: none !important;
    color: var(--text-primary, #1e293b) !important;
    box-shadow: 0 2px 6px rgba(0, 0, 0, 0.04) !important;
    transition: transform 0.25s ease, box-shadow 0.25s ease, border-color 0.25s ease !important;
}
.erp-card-link:hover {
    transform: translateY(-4px) !important;
    box-shadow: 0 8px 18px rgba(0, 33, 71, 0.1) !important;
    border-color: #3b82f6 !important;
    text-decoration: none !important;
    color: var(--text-primary, #1e293b) !important;
}
.erp-card-link * {
    text-decoration: none !important;
}
.erp-icon-box {
    width: 52px;
    height: 52px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 1.5rem;
    margin-bottom: 1rem;
}
.erp-icon-box.blue { background: rgba(59, 130, 246, 0.12); color: #3b82f6; }
.erp-icon-box.green { background: rgba(16, 185, 129, 0.12); color: #10b981; }
.erp-icon-box.cyan { background: rgba(6, 182, 212, 0.12); color: #06b6d4; }
.erp-icon-box.amber { background: rgba(245, 158, 11, 0.12); color: #f59e0b; }
</style>

<div class="container-fluid p-4">
    <!-- Welcome Header Banner -->
    <div class="card-custom p-4 mb-4 text-white" style="background: linear-gradient(135deg, #002147 0%, #0f2c59 100%);">
        <div class="row align-items-center">
            <div class="col-md-7">
                <h3 class="fw-bold mb-1"><i class="bi bi-person-workspace me-2"></i> Welcome back, <?php echo htmlspecialchars($student['name'] ?? 'Student'); ?>!</h3>
                <p class="mb-0 text-white-50 fs-6">
                    <?php echo htmlspecialchars($student['dept_name'] ?? 'ECE Department'); ?> | Roll No: <strong><?php echo htmlspecialchars($student['roll_no'] ?? '-'); ?></strong> | Batch: <strong><?php echo htmlspecialchars($student['batch_name'] ?? 'Batch C1'); ?></strong>
                </p>
            </div>
            <div class="col-md-5 text-md-end mt-3 mt-md-0 d-flex justify-content-md-end align-items-center">
                <span class="badge bg-light text-primary px-3 py-2 fs-7 shadow-sm">ZPRN: <?php echo htmlspecialchars($student['prn'] ?? '-'); ?></span>
            </div>
        </div>
    </div>

    <?php if (!$assessmentVisibility): ?>
        <div class="alert alert-warning p-3 shadow-sm d-flex align-items-center mb-4 card-custom border-warning">
            <i class="bi bi-lock-fill fs-3 text-warning me-3"></i>
            <div>
                <strong class="d-block text-dark fw-bold">Assessment &amp; Marksheet Access Disabled</strong>
                <span class="text-dark small">Assessment and Marksheet access has not been enabled by the Admin/HOD.</span>
            </div>
        </div>
    <?php endif; ?>

    <!-- Overall Quick Stats Cards Row -->
    <div class="row g-3 mb-4">
        <!-- Attendance Rate Card -->
        <div class="col-md-6 col-xl-3">
            <div class="stat-card">
                <div class="icon-box blue">
                    <i class="bi bi-calendar-check"></i>
                </div>
                <div class="stat-info">
                    <h3 class="<?php echo ($attendancePercentage >= 75) ? 'text-success' : 'text-danger'; ?>"><?php echo $attendancePercentage; ?>%</h3>
                    <p>Overall Attendance Rate</p>
                </div>
            </div>
        </div>

        <!-- Assessment Avg Card -->
        <div class="col-md-6 col-xl-3">
            <div class="stat-card">
                <div class="icon-box green">
                    <i class="bi bi-award"></i>
                </div>
                <div class="stat-info">
                    <?php if ($assessmentVisibility): ?>
                        <h3 class="text-primary"><?php echo $avgMarks; ?> <small class="fs-6 text-muted">/ 25</small></h3>
                    <?php else: ?>
                        <h3><span class="badge bg-warning text-dark fs-6"><i class="bi bi-lock-fill me-1"></i> Locked</span></h3>
                    <?php endif; ?>
                    <p>Avg Assessment Marks</p>
                </div>
            </div>
        </div>

        <!-- Conducted Sessions Card -->
        <div class="col-md-6 col-xl-3">
            <div class="stat-card">
                <div class="icon-box purple">
                    <i class="bi bi-journal-text"></i>
                </div>
                <div class="stat-info">
                    <h3><?php echo $totalSessions; ?></h3>
                    <p>Total Sessions Conducted</p>
                </div>
            </div>
        </div>

        <!-- Performance Score Card -->
        <div class="col-md-6 col-xl-3">
            <div class="stat-card">
                <div class="icon-box amber">
                    <i class="bi bi-graph-up-arrow"></i>
                </div>
                <div class="stat-info">
                    <?php if ($assessmentVisibility): ?>
                        <h3 class="text-oxford"><?php echo $avgPercentage; ?>%</h3>
                    <?php else: ?>
                        <h3><span class="badge bg-warning text-dark fs-6"><i class="bi bi-lock-fill me-1"></i> Locked</span></h3>
                    <?php endif; ?>
                    <p>Overall Performance Score</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Academic Reports Section (4 Distinct Styled ERP Cards) -->
    <div class="card-custom p-4 mb-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="fw-bold text-primary mb-0"><i class="bi bi-file-earmark-bar-graph me-2"></i> Academic &amp; Assessment Reports</h5>
            <span class="text-muted small">Click any report card below to open its report in a dedicated page</span>
        </div>

        <!-- 4 Styled ERP Report Cards Grid -->
        <div class="row g-3">
            <!-- Card 1: Subject-wise Attendance Report -->
            <div class="col-md-6 col-lg-3">
                <a href="<?php echo BASE_URL; ?>modules/attendance/subject_attendance_report.php" class="erp-card-link">
                    <div>
                        <div class="erp-icon-box blue">
                            <i class="bi bi-calendar-check-fill"></i>
                        </div>
                        <h6 class="fw-bold text-dark mb-1">Subject-wise Attendance</h6>
                        <p class="text-muted small mb-3">Academic Year → Semester → Subject session logs &amp; attendance status</p>
                    </div>
                    <div class="d-flex justify-content-between align-items-center pt-2 border-top">
                        <span class="fw-bold text-primary small">Open Report</span>
                        <i class="bi bi-arrow-right-circle-fill text-primary fs-5"></i>
                    </div>
                </a>
            </div>

            <!-- Card 2: Subject-wise Assessment Report -->
            <div class="col-md-6 col-lg-3">
                <a href="<?php echo BASE_URL; ?>modules/reports/subject_assessment_report.php" class="erp-card-link">
                    <div>
                        <div class="erp-icon-box green">
                            <i class="bi bi-pencil-square"></i>
                        </div>
                        <h6 class="fw-bold text-dark mb-1">Subject-wise Assessment</h6>
                        <p class="text-muted small mb-3">Rubric score breakdown (Regularity, Conduction, Output &amp; Viva)</p>
                    </div>
                    <div class="d-flex justify-content-between align-items-center pt-2 border-top">
                        <span class="fw-bold text-success small">Open Report</span>
                        <i class="bi bi-arrow-right-circle-fill text-success fs-5"></i>
                    </div>
                </a>
            </div>

            <!-- Card 3: Overall Attendance Report -->
            <div class="col-md-6 col-lg-3">
                <a href="<?php echo BASE_URL; ?>modules/attendance/all_attendance_reports.php" class="erp-card-link">
                    <div>
                        <div class="erp-icon-box cyan">
                            <i class="bi bi-clipboard-data-fill"></i>
                        </div>
                        <h6 class="fw-bold text-dark mb-1">Overall Attendance</h6>
                        <p class="text-muted small mb-3">Academic Year wise attendance summary &amp; modal breakdown</p>
                    </div>
                    <div class="d-flex justify-content-between align-items-center pt-2 border-top">
                        <span class="fw-bold text-info small">Open Report</span>
                        <i class="bi bi-arrow-right-circle-fill text-info fs-5"></i>
                    </div>
                </a>
            </div>

            <!-- Card 4: Overall Assessment Report -->
            <div class="col-md-6 col-lg-3">
                <a href="<?php echo BASE_URL; ?>modules/reports/all_assessment_reports.php" class="erp-card-link">
                    <div>
                        <div class="erp-icon-box amber">
                            <i class="bi bi-award-fill"></i>
                        </div>
                        <h6 class="fw-bold text-dark mb-1">Overall Assessment</h6>
                        <p class="text-muted small mb-3">Consolidated marksheet, grades &amp; performance summary</p>
                    </div>
                    <div class="d-flex justify-content-between align-items-center pt-2 border-top">
                        <span class="fw-bold text-warning small">Open Report</span>
                        <i class="bi bi-arrow-right-circle-fill text-warning fs-5"></i>
                    </div>
                </a>
            </div>
        </div>
    </div>

    <!-- Student Details Summary Card -->
    <div class="card-custom p-4">
        <h5 class="fw-bold mb-3 text-primary"><i class="bi bi-person-badge me-2"></i> Student Details Profile</h5>
        <div class="row g-3 small">
            <div class="col-md-3"><span class="text-muted">Student Name:</span> <strong class="d-block text-body"><?php echo htmlspecialchars($student['name'] ?? '-'); ?></strong></div>
            <div class="col-md-3"><span class="text-muted">ZPRN:</span> <strong class="d-block text-body"><?php echo htmlspecialchars($student['prn'] ?? '-'); ?></strong></div>
            <div class="col-md-3"><span class="text-muted">Roll Number:</span> <strong class="d-block text-body"><?php echo htmlspecialchars($student['roll_no'] ?? '-'); ?></strong></div>
            <div class="col-md-3"><span class="text-muted">Batch:</span> <strong class="d-block text-body"><?php echo htmlspecialchars($student['batch_name'] ?? 'Batch C1'); ?></strong></div>
            <div class="col-md-6"><span class="text-muted">Department:</span> <strong class="d-block text-body"><?php echo htmlspecialchars($student['dept_name'] ?? 'ECE'); ?> (Division <?php echo htmlspecialchars($student['division'] ?? 'C'); ?>)</strong></div>
            <div class="col-md-6"><span class="text-muted">Academic Status:</span> <strong class="d-block text-body"><?php echo htmlspecialchars($student['year_code'] ?? 'Year 1'); ?> — <?php echo htmlspecialchars($student['sem_label'] ?? 'Sem 1'); ?></strong></div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
