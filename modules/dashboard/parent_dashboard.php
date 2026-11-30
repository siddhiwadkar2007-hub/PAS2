<?php
$pageTitle = "Parent Dashboard - Practical Assessment ERP";
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
checkRole(['parent']);

$pdo = getDBConnection();
$userId = $_SESSION['user_id'];

// 1. Fetch Student profile details for the Parent's ward
$stmt = $pdo->prepare("
    SELECT s.*, d.dept_name, b.batch_name, ay.year_code, sem.sem_label, p.name AS parent_name 
    FROM parents p
    JOIN students s ON p.student_id = s.id 
    JOIN departments d ON s.department_id = d.id 
    LEFT JOIN batches b ON s.batch_id = b.id 
    JOIN academic_years ay ON s.academic_year_id = ay.id 
    JOIN semesters sem ON s.semester_id = sem.id 
    WHERE p.user_id = ?
");
$stmt->execute([$userId]);
$student = $stmt->fetch();
$studentId = $student['id'] ?? 0;

// 2. Fetch overall Attendance Stats for ward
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

// 3. Fetch overall Assessment Stats for ward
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

// Handle Mark as Read POST
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['mark_notification_read'])) {
        $notifId = (int)($_POST['notification_id'] ?? 0);
        if ($notifId > 0 && $studentId > 0) {
            $markStmt = $pdo->prepare("UPDATE parent_notifications SET is_read = 1 WHERE id = ? AND student_id = ?");
            $markStmt->execute([$notifId, $studentId]);
        }
    } elseif (isset($_POST['mark_all_read'])) {
        if ($studentId > 0) {
            $markAllStmt = $pdo->prepare("UPDATE parent_notifications SET is_read = 1 WHERE student_id = ?");
            $markAllStmt->execute([$studentId]);
        }
    }
}

// 4. Fetch Notifications for Parent's ward
$notifList = [];
$unreadNotifCount = 0;
if ($studentId > 0) {
    $notifStmt = $pdo->prepare("
        SELECT * FROM parent_notifications 
        WHERE student_id = ? 
        ORDER BY created_at DESC, id DESC
    ");
    $notifStmt->execute([$studentId]);
    $notifList = $notifStmt->fetchAll();

    foreach ($notifList as $n) {
        if ($n['is_read'] == 0) {
            $unreadNotifCount++;
        }
    }
}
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
    <!-- Welcome Header Banner for Parent -->
    <div class="card-custom p-4 mb-4 text-white" style="background: linear-gradient(135deg, #002147 0%, #0f2c59 100%);">
        <div class="row align-items-center">
            <div class="col-md-7">
                <h3 class="fw-bold mb-1"><i class="bi bi-people-fill me-2"></i> Welcome, <?php echo htmlspecialchars($student['parent_name'] ?? 'Parent'); ?>!</h3>
                <p class="mb-0 text-white-50 fs-6">
                    Ward: <strong><?php echo htmlspecialchars($student['name'] ?? '-'); ?></strong> | <?php echo htmlspecialchars($student['dept_name'] ?? 'ECE Department'); ?> | Roll No: <strong><?php echo htmlspecialchars($student['roll_no'] ?? '-'); ?></strong> | Batch: <strong><?php echo htmlspecialchars($student['batch_name'] ?? 'Batch C1'); ?></strong>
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
                    <p>Ward Overall Attendance</p>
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
            <h5 class="fw-bold text-primary mb-0"><i class="bi bi-file-earmark-bar-graph me-2"></i> Child Academic &amp; Assessment Reports</h5>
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
                <a href="<?php echo BASE_URL; ?>modules/reports/final_marksheet.php" class="erp-card-link">
                    <div>
                        <div class="erp-icon-box amber">
                            <i class="bi bi-award-fill"></i>
                        </div>
                        <h6 class="fw-bold text-dark mb-1">Final Marksheet</h6>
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

    <!-- Attendance Absence Notifications Section for Parent -->
    <div class="card-custom p-4 mb-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="fw-bold text-primary mb-0">
                <i class="bi bi-bell-fill text-danger me-2"></i> Attendance Absence Notifications
                <?php if ($unreadNotifCount > 0): ?>
                    <span class="badge bg-danger ms-2" style="font-size: 0.75rem; border-radius: 12px;"><?php echo $unreadNotifCount; ?> Unread</span>
                <?php endif; ?>
            </h5>
            <?php if ($unreadNotifCount > 0): ?>
                <form method="POST" action="parent_dashboard.php" class="m-0">
                    <button type="submit" name="mark_all_read" class="btn btn-sm btn-outline-primary">
                        <i class="bi bi-check2-all me-1"></i> Mark All as Read
                    </button>
                </form>
            <?php endif; ?>
        </div>

        <?php if (!empty($notifList)): ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" id="parentNotifTable">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 120px;">Date</th>
                            <th>Subject</th>
                            <th>Experiment / Practical Name</th>
                            <th>Faculty Name</th>
                            <th class="text-center" style="width: 130px;">Attendance Status</th>
                            <th style="width: 170px;">Timestamp</th>
                            <th class="text-center" style="width: 130px;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($notifList as $n): ?>
                            <tr class="<?php echo ($n['is_read'] == 0) ? 'table-warning fw-semibold' : ''; ?>">
                                <td>
                                    <i class="bi bi-calendar-event me-1 text-muted"></i>
                                    <?php echo htmlspecialchars(date('d M Y', strtotime($n['attendance_date']))); ?>
                                </td>
                                <td>
                                    <span class="fw-bold text-dark"><?php echo htmlspecialchars($n['subject_name']); ?></span>
                                </td>
                                <td>
                                    <span class="text-secondary"><?php echo htmlspecialchars($n['experiment_title']); ?></span>
                                </td>
                                <td>
                                    <i class="bi bi-person-badge me-1 text-primary"></i>
                                    <?php echo htmlspecialchars($n['faculty_name']); ?>
                                </td>
                                <td class="text-center">
                                    <span class="badge bg-danger px-3 py-1 fs-7">
                                        <i class="bi bi-x-circle-fill me-1"></i> <?php echo htmlspecialchars($n['attendance_status']); ?>
                                    </span>
                                </td>
                                <td class="small text-muted">
                                    <i class="bi bi-clock me-1"></i>
                                    <?php echo htmlspecialchars(date('d M Y, h:i A', strtotime($n['created_at']))); ?>
                                </td>
                                <td class="text-center">
                                    <?php if ($n['is_read'] == 0): ?>
                                        <form method="POST" action="parent_dashboard.php" class="d-inline">
                                            <input type="hidden" name="notification_id" value="<?php echo $n['id']; ?>">
                                            <button type="submit" name="mark_notification_read" class="btn btn-sm btn-outline-success py-1 px-2" style="font-size: 0.78rem;" title="Mark notification as read">
                                                <i class="bi bi-check2 me-1"></i> Mark Read
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <span class="badge bg-light text-secondary border px-2 py-1" style="font-size: 0.75rem;">
                                            <i class="bi bi-check2-all text-success me-1"></i> Read
                                        </span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else: ?>
            <div class="text-center text-muted py-4">
                <i class="bi bi-bell-slash fs-2 d-block mb-2 text-secondary opacity-50"></i>
                <p class="mb-0">No absence notifications logged for your ward. Attendance record is clear!</p>
            </div>
        <?php endif; ?>
    </div>

    <!-- Student Details Profile Card for Parent -->
    <div class="card-custom p-4">
        <h5 class="fw-bold mb-3 text-primary"><i class="bi bi-person-badge me-2"></i> Child Student Profile Details</h5>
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
