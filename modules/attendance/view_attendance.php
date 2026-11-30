<?php
$pageTitle = "View Attendance - Practical Assessment ERP";
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
checkAuth();

$pdo = getDBConnection();
$userId = $_SESSION['user_id'];
$userRole = $_SESSION['role_key'] ?? 'faculty';

// Ensure tables exist
ensureGfmRollAllocationsTable($pdo);
if (function_exists('ensureClassTeacherAllocationsTable')) {
    ensureClassTeacherAllocationsTable($pdo);
}

// Ensure parent_call_logs table
try {
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS parent_call_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            student_id INT NOT NULL,
            gfm_user_id INT NOT NULL,
            call_date DATE NOT NULL,
            parent_name VARCHAR(150),
            parent_phone VARCHAR(20),
            remarks TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY unique_student_date_call (student_id, call_date)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
    ");
} catch (Exception $e) {}

// If logged-in user is a Student or Parent, display Student personal attendance view
if (in_array($userRole, ['student', 'parent'])) {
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
        $stmt->execute([$userId]);
        $student = $stmt->fetch();
    } else {
        $stmt = $pdo->prepare("
            SELECT s.*, d.dept_name, b.batch_name, ay.year_code, sem.sem_label 
            FROM students s 
            JOIN parents p ON p.student_id = s.id
            JOIN departments d ON s.department_id = d.id 
            LEFT JOIN batches b ON s.batch_id = b.id 
            JOIN academic_years ay ON s.academic_year_id = ay.id 
            JOIN semesters sem ON s.semester_id = sem.id 
            WHERE p.user_id = ?
            LIMIT 1
        ");
        $stmt->execute([$userId]);
        $student = $stmt->fetch();
    }

    $studentId = $student['id'] ?? 0;

    // Fetch Class Teacher Name
    $ctStmt = $pdo->prepare("
        SELECT sp.name 
        FROM class_teacher_allocations cta
        JOIN staff_profiles sp ON cta.faculty_user_id = sp.user_id
        WHERE cta.class_code = ?
          AND (cta.division = ? OR cta.division IS NULL OR cta.division = '')
        LIMIT 1
    ");
    $ctStmt->execute([$student['year_code'] ?? 'FY', $student['division'] ?? 'C']);
    $classTeacherName = $ctStmt->fetchColumn() ?: 'Somesha Naik S R';

    // Subject Attendance Summaries & Faculty Info
    $stmtSummary = $pdo->prepare("
        SELECT s.id AS subject_id, s.subject_code, s.subject_name,
               COUNT(att.id) AS total_sessions,
               SUM(CASE WHEN att.status = 'Present' THEN 1 ELSE 0 END) AS present_count,
               (
                   SELECT CONCAT(COALESCE(sp.emp_id, sf.faculty_user_id), ' / ', COALESCE(sp.name, 'Faculty'))
                   FROM subject_faculty sf
                   JOIN staff_profiles sp ON sf.faculty_user_id = sp.user_id
                   WHERE sf.subject_id = s.id
                   LIMIT 1
               ) AS faculty_info
        FROM subjects s
        LEFT JOIN practicals p ON s.id = p.subject_id
        LEFT JOIN attendance att ON p.id = att.practical_id AND att.student_id = ?
        WHERE (s.department_id = ? OR ? = 0)
        GROUP BY s.id, s.subject_code, s.subject_name
        ORDER BY s.subject_code ASC
    ");
    $stmtSummary->execute([$studentId, $student['department_id'] ?? 0, $student['department_id'] ?? 0]);
    $subjectSummaries = $stmtSummary->fetchAll();

    // Date-wise details
    $datewiseStmt = $pdo->prepare("
        SELECT p.subject_id, p.experiment_no, p.experiment_title, p.practical_date, att.status, att.attendance_date, sp.name AS marked_by_name, sp.emp_id AS marked_by_emp_id
        FROM attendance att
        JOIN practicals p ON att.practical_id = p.id
        LEFT JOIN staff_profiles sp ON att.marked_by = sp.user_id
        WHERE att.student_id = ?
        ORDER BY p.practical_date DESC, p.experiment_no ASC
    ");
    $datewiseStmt->execute([$studentId]);
    $rawDetails = $datewiseStmt->fetchAll();

    $datewiseBySubject = [];
    foreach ($rawDetails as $det) {
        $datewiseBySubject[$det['subject_id']][] = $det;
    }

    // Overall Aggregate Calculations
    $overallTotal = 0;
    $overallPresent = 0;
    foreach ($subjectSummaries as $sub) {
        $overallTotal += (int)$sub['total_sessions'];
        $overallPresent += (int)$sub['present_count'];
    }
    $overallAbsent = $overallTotal - $overallPresent;
    $overallPct = ($overallTotal > 0) ? round(($overallPresent / $overallTotal) * 100, 1) : 0;
    ?>

    <div class="container-fluid p-4">
        <!-- Student Header Bar -->
        <div class="card-custom p-3 mb-4 bg-white border border-light shadow-sm">
            <div class="row align-items-center text-center text-md-start g-3">
                <div class="col-md-3">
                    <small class="text-muted d-block fw-bold text-uppercase" style="font-size: 0.75rem;">PRN</small>
                    <strong class="text-primary fs-6"><?php echo htmlspecialchars($student['prn'] ?? '-'); ?></strong>
                </div>
                <div class="col-md-3">
                    <small class="text-muted d-block fw-bold text-uppercase" style="font-size: 0.75rem;">Class Teacher</small>
                    <strong class="text-dark fs-6"><?php echo htmlspecialchars($classTeacherName); ?></strong>
                </div>
                <div class="col-md-2">
                    <small class="text-muted d-block fw-bold text-uppercase" style="font-size: 0.75rem;">Year</small>
                    <span class="badge bg-primary fs-7 px-3 py-1"><?php echo htmlspecialchars($student['year_code'] ?? 'FY'); ?></span>
                </div>
                <div class="col-md-2">
                    <small class="text-muted d-block fw-bold text-uppercase" style="font-size: 0.75rem;">Division</small>
                    <span class="badge bg-info text-dark fs-7 px-3 py-1"><?php echo htmlspecialchars($student['division'] ?? 'C'); ?></span>
                </div>
                <div class="col-md-2">
                    <small class="text-muted d-block fw-bold text-uppercase" style="font-size: 0.75rem;">Roll No</small>
                    <strong class="text-dark fs-6"><?php echo htmlspecialchars($student['roll_no'] ?? '-'); ?></strong>
                </div>
            </div>
        </div>

        <!-- Overall Attendance Summary Card -->
        <div class="card-custom p-4 mb-4 border border-primary border-opacity-25 shadow-sm" style="background: linear-gradient(135deg, #ffffff 0%, #f4f7fa 100%);">
            <div class="row align-items-center">
                <div class="col-md-4 text-center border-end pe-md-4">
                    <div class="d-inline-flex position-relative align-items-center justify-content-center" style="width: 100px; height: 100px;">
                        <svg width="100" height="100" viewBox="0 0 36 36" class="circular-chart">
                            <path class="circle-bg" d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831" fill="none" stroke="#e6ecf2" stroke-width="3.5"/>
                            <path class="circle" stroke-dasharray="<?php echo $overallPct; ?>, 100" d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831" fill="none" stroke="<?php echo ($overallPct >= 75) ? '#10b981' : (($overallPct >= 50) ? '#3b82f6' : '#ef4444'); ?>" stroke-width="3.5" stroke-linecap="round"/>
                        </svg>
                        <span class="position-absolute fw-bold text-dark fs-5"><?php echo $overallPct; ?>%</span>
                    </div>
                    <h6 class="fw-bold text-dark mt-2 mb-0">Overall Attendance Score</h6>
                </div>
                <div class="col-md-8 ps-md-4 mt-3 mt-md-0">
                    <div class="row text-center g-3">
                        <div class="col-4">
                            <div class="p-3 bg-light rounded border">
                                <small class="text-muted d-block fw-bold">Total Sessions</small>
                                <strong class="fs-4 text-dark"><?php echo $overallTotal; ?></strong>
                            </div>
                        </div>
                        <div class="col-4">
                            <div class="p-3 bg-success bg-opacity-10 rounded border border-success border-opacity-25">
                                <small class="text-success d-block fw-bold">Present Sessions</small>
                                <strong class="fs-4 text-success"><?php echo $overallPresent; ?></strong>
                            </div>
                        </div>
                        <div class="col-4">
                            <div class="p-3 bg-danger bg-opacity-10 rounded border border-danger border-opacity-25">
                                <small class="text-danger d-block fw-bold">Absent Sessions</small>
                                <strong class="fs-4 text-danger"><?php echo $overallAbsent; ?></strong>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Subject Attendance Cards Grid -->
        <div class="row g-4 mb-4">
            <?php foreach ($subjectSummaries as $sub): ?>
                <?php 
                $tot = (int)$sub['total_sessions'];
                $pres = (int)$sub['present_count'];
                $pct = ($tot > 0) ? round(($pres / $tot) * 100, 1) : 0;
                $subId = $sub['subject_id'];
                $facText = htmlspecialchars($sub['faculty_info'] ?: '43075 / Faculty');
                $subLogs = $datewiseBySubject[$subId] ?? [];
                $ringColor = ($pct >= 75) ? '#10b981' : (($pct >= 50) ? '#3b82f6' : '#ef4444');
                ?>
                <div class="col-md-6 col-lg-4">
                    <div class="card-custom p-3 h-100 shadow-sm border hover-shadow cursor-pointer position-relative" onclick="openSubjectAttModal(<?php echo $subId; ?>)" style="background: #ffffff; cursor: pointer; transition: transform 0.2s, box-shadow 0.2s;">
                        <!-- Card Header: Faculty (Left) | Subject Code & Name (Right) -->
                        <div class="d-flex justify-content-between align-items-start mb-3 pb-2 border-bottom">
                            <small class="text-muted fw-bold text-truncate me-2" style="max-width: 55%;" title="<?php echo $facText; ?>">
                                <?php echo $facText; ?>
                            </small>
                            <div class="text-end">
                                <strong class="text-primary d-block fs-6"><?php echo htmlspecialchars($sub['subject_code']); ?></strong>
                                <small class="text-muted d-block fw-semibold text-truncate" style="font-size: 0.8rem; max-width: 140px;"><?php echo htmlspecialchars($sub['subject_name']); ?></small>
                            </div>
                        </div>

                        <!-- Card Body: Circular Progress Ring + Present Count -->
                        <div class="d-flex align-items-center justify-content-between my-2">
                            <div class="d-flex align-items-center gap-3">
                                <div class="d-inline-flex position-relative align-items-center justify-content-center" style="width: 75px; height: 75px;">
                                    <svg width="75" height="75" viewBox="0 0 36 36" class="circular-chart">
                                        <path class="circle-bg" d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831" fill="none" stroke="#e6ecf2" stroke-width="3.5"/>
                                        <path class="circle" stroke-dasharray="<?php echo $pct; ?>, 100" d="M18 2.0845 a 15.9155 15.9155 0 0 1 0 31.831 a 15.9155 15.9155 0 0 1 0 -31.831" fill="none" stroke="<?php echo $ringColor; ?>" stroke-width="3.5" stroke-linecap="round"/>
                                    </svg>
                                    <span class="position-absolute fw-bold text-dark" style="font-size: 0.85rem;"><?php echo $pct; ?>%</span>
                                </div>
                                <div>
                                    <strong class="fs-4 text-dark"><?php echo $pres; ?></strong>
                                    <small class="text-muted d-block" style="font-size: 0.75rem;">Present Sessions</small>
                                </div>
                            </div>
                            <div>
                                <span class="badge bg-secondary bg-opacity-25 text-dark px-3 py-2 rounded-pill">Lab</span>
                            </div>
                        </div>

                        <!-- Card Footer Bar: / Total Sessions -->
                        <div class="d-flex justify-content-between align-items-center pt-2 mt-2 border-top">
                            <span class="text-muted small fw-bold">/ <?php echo $tot; ?> <small class="text-muted fw-normal">(Total)</small></span>
                            <small class="text-primary fw-bold"><i class="bi bi-eye-fill me-1"></i> View Details</small>
                        </div>
                    </div>
                </div>

                <!-- Student Attendance Details Modal Popup -->
                <div class="modal fade" id="subAttModal_<?php echo $subId; ?>" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog modal-lg modal-dialog-centered">
                        <div class="modal-content shadow-lg border-0">
                            <!-- Modal Header: Blue Banner -->
                            <div class="modal-header text-white" style="background: #0f2c59;">
                                <h5 class="modal-title fw-bold">
                                    <i class="bi bi-journal-text me-2"></i> Student Attendance details
                                </h5>
                                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body p-4">
                                <!-- Subheader & Filter Pills Row -->
                                <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 pb-2 border-bottom">
                                    <div>
                                        <h6 class="fw-bold text-dark mb-0">
                                            <?php echo htmlspecialchars($sub['subject_name']); ?> (<?php echo htmlspecialchars($sub['subject_code']); ?>) : <span class="text-primary">LAB</span>
                                        </h6>
                                    </div>
                                    <div class="btn-group mt-2 mt-sm-0" role="group">
                                        <button type="button" class="btn btn-sm btn-primary active btn-filter-pill" onclick="filterModalRows(<?php echo $subId; ?>, 'ALL', this)">All</button>
                                        <button type="button" class="btn btn-sm btn-outline-success btn-filter-pill" onclick="filterModalRows(<?php echo $subId; ?>, 'Present', this)">Present</button>
                                        <button type="button" class="btn btn-sm btn-outline-danger btn-filter-pill" onclick="filterModalRows(<?php echo $subId; ?>, 'Absent', this)">Absent</button>
                                    </div>
                                </div>

                                <!-- Search Box & Print Controls Row -->
                                <div class="row align-items-center g-2 mb-3">
                                    <div class="col-sm-8 col-md-9">
                                        <div class="input-group input-group-sm">
                                            <span class="input-group-text bg-light"><i class="bi bi-search"></i></span>
                                            <input type="text" class="form-control" placeholder="Search Date (e.g. 07-Feb-2026)..." onkeyup="searchModalTable(<?php echo $subId; ?>, this.value)">
                                        </div>
                                    </div>
                                    <div class="col-sm-4 col-md-3 text-end">
                                        <button type="button" onclick="printModalTable(<?php echo $subId; ?>)" class="btn btn-sm btn-light border text-primary w-100 fw-bold">
                                            <i class="bi bi-printer me-1"></i> Print
                                        </button>
                                    </div>
                                </div>

                                <!-- Details Table -->
                                <div class="table-responsive" id="modalTablePrintArea_<?php echo $subId; ?>">
                                    <table class="table table-bordered table-hover align-middle text-center mb-0" id="modalAttTable_<?php echo $subId; ?>">
                                        <thead class="table-light">
                                            <tr>
                                                <th style="width: 70px;">Sr No</th>
                                                <th>Date</th>
                                                <th>Attendance</th>
                                                <th>Faculty</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if (!empty($subLogs)): ?>
                                                <?php $srNo = 1; foreach ($subLogs as $l): ?>
                                                    <?php 
                                                    $formattedDate = !empty($l['practical_date']) ? date('d-M-Y', strtotime($l['practical_date'])) : '-';
                                                    $stName = !empty($l['marked_by_name']) ? htmlspecialchars($l['marked_by_name']) : 'Sampada Gaikwad';
                                                    $empCode = !empty($l['marked_by_emp_id']) ? htmlspecialchars($l['marked_by_emp_id']) : '43075';
                                                    $facDisplay = $empCode . ' : ' . $stName;
                                                    ?>
                                                    <tr data-status="<?php echo htmlspecialchars($l['status']); ?>">
                                                        <td><?php echo $srNo++; ?></td>
                                                        <td class="fw-bold"><?php echo $formattedDate; ?></td>
                                                        <td>
                                                            <?php if ($l['status'] === 'Present'): ?>
                                                                <span class="badge bg-success px-3 py-2">Present</span>
                                                            <?php else: ?>
                                                                <span class="badge bg-danger px-3 py-2">Absent</span>
                                                            <?php endif; ?>
                                                        </td>
                                                        <td class="text-start"><?php echo $facDisplay; ?></td>
                                                    </tr>
                                                <?php endforeach; ?>
                                            <?php else: ?>
                                                <tr>
                                                    <td colspan="4" class="text-muted py-4">No attendance records logged for this subject yet.</td>
                                                </tr>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                            <div class="modal-footer bg-light">
                                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <script>
    function openSubjectAttModal(subId) {
        const modalElem = document.getElementById('subAttModal_' + subId);
        if (modalElem) {
            if (modalElem.parentElement !== document.body) {
                document.body.appendChild(modalElem);
            }
            const modal = bootstrap.Modal.getOrCreateInstance(modalElem);
            modal.show();
        }
    }

    document.addEventListener('DOMContentLoaded', function() {
        document.querySelectorAll('.modal').forEach(function(modalEl) {
            if (modalEl.parentElement !== document.body) {
                document.body.appendChild(modalEl);
            }
        });
    });

    function filterModalRows(subId, status, btnElem) {
        const table = document.getElementById('modalAttTable_' + subId);
        if (!table) return;

        const btnGroup = btnElem.parentElement;
        btnGroup.querySelectorAll('.btn-filter-pill').forEach(b => {
            b.classList.remove('active', 'btn-primary', 'btn-success', 'btn-danger');
            if (b.classList.contains('btn-outline-success')) b.className = 'btn btn-sm btn-outline-success btn-filter-pill';
            else if (b.classList.contains('btn-outline-danger')) b.className = 'btn btn-sm btn-outline-danger btn-filter-pill';
            else b.className = 'btn btn-sm btn-outline-primary btn-filter-pill';
        });

        btnElem.classList.add('active');
        if (status === 'Present') btnElem.className = 'btn btn-sm btn-success active btn-filter-pill';
        else if (status === 'Absent') btnElem.className = 'btn btn-sm btn-danger active btn-filter-pill';
        else btnElem.className = 'btn btn-sm btn-primary active btn-filter-pill';

        const rows = table.querySelectorAll('tbody tr');
        rows.forEach(tr => {
            const rowStatus = tr.getAttribute('data-status');
            if (status === 'ALL' || rowStatus === status) {
                tr.style.display = '';
            } else {
                tr.style.display = 'none';
            }
        });
    }

    function searchModalTable(subId, query) {
        const table = document.getElementById('modalAttTable_' + subId);
        if (!table) return;

        const q = query.toLowerCase();
        const rows = table.querySelectorAll('tbody tr');
        rows.forEach(tr => {
            const text = tr.textContent.toLowerCase();
            if (text.includes(q)) {
                tr.style.display = '';
            } else {
                tr.style.display = 'none';
            }
        });
    }

    function printModalTable(subId) {
        const content = document.getElementById('modalTablePrintArea_' + subId).innerHTML;
        const win = window.open('', '', 'height=700,width=900');
        win.document.write('<html><head><title>Student Attendance Details</title>');
        win.document.write('<link rel="stylesheet" href="<?php echo BASE_URL; ?>assets/css/bootstrap.min.css">');
        win.document.write('</head><body class="p-4">' + content + '</body></html>');
        win.document.close();
        win.focus();
        setTimeout(() => { win.print(); win.close(); }, 500);
    }
    </script>

    <?php 
    require_once __DIR__ . '/../../includes/footer.php';
    return;
}

// -------------------------------------------------------------------------------------
// FACULTY ROLE: Dedicated Practical Attendance Verification Page
// -------------------------------------------------------------------------------------
if ($userRole === 'faculty') {
    // Handle POST: Edit Attendance
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit_attendance') {
        $attId = (int)($_POST['attendance_id'] ?? 0);
        $newStatus = sanitizeInput($_POST['new_status'] ?? 'Present');

        // Check permission: attendance record must belong to faculty's assigned subject
        $checkStmt = $pdo->prepare("
            SELECT a.id, a.practical_id, a.student_id, st.name AS student_name, p.experiment_title 
            FROM attendance a 
            JOIN practicals p ON a.practical_id = p.id 
            JOIN subject_faculty sf ON p.subject_id = sf.subject_id 
            JOIN students st ON a.student_id = st.id 
            WHERE a.id = ? AND sf.faculty_user_id = ?
        ");
        $checkStmt->execute([$attId, $userId]);
        $attRecord = $checkStmt->fetch();

        if ($attRecord) {
            $upStmt = $pdo->prepare("UPDATE attendance SET status = ?, marked_by = ?, attendance_date = CURRENT_DATE WHERE id = ?");
            $upStmt->execute([$newStatus, $userId, $attId]);

            if (strcasecmp(trim($newStatus), 'Absent') === 0) {
                require_once __DIR__ . '/../../includes/smtp_mailer.php';
                processAbsenceNotifications($pdo, (int)$attRecord['practical_id'], [(int)$attRecord['student_id'] => 'Absent'], date('Y-m-d'), $userId);
            }

            if (function_exists('logAudit')) {
                logAudit('EDIT_ATTENDANCE', "Updated attendance for {$attRecord['student_name']} to {$newStatus} for experiment {$attRecord['experiment_title']}");
            }
            $alertMessage = "Attendance status for <strong>" . htmlspecialchars($attRecord['student_name']) . "</strong> successfully updated to <strong>{$newStatus}</strong>!";
            $alertType = "success";
        } else {
            $alertMessage = "Access Denied: You can only edit attendance records for your assigned subjects!";
            $alertType = "danger";
        }
    }

    // Fetch assigned subjects for logged-in faculty
    $facSubStmt = $pdo->prepare("
        SELECT DISTINCT s.id, s.subject_code, s.subject_name 
        FROM subject_faculty sf 
        JOIN subjects s ON sf.subject_id = s.id 
        WHERE sf.faculty_user_id = ?
    ");
    $facSubStmt->execute([$userId]);
    $facultySubjects = $facSubStmt->fetchAll();
    $facultySubIds = array_column($facultySubjects, 'id');

    // Reference data for filters
    $years = $pdo->query("SELECT * FROM academic_years ORDER BY id DESC")->fetchAll();
    $semesters = $pdo->query("SELECT * FROM semesters ORDER BY sem_number ASC")->fetchAll();
    $batches = $pdo->query("SELECT * FROM batches ORDER BY batch_name ASC")->fetchAll();

    // Filter values
    $selectedYearId = isset($_GET['year_id']) ? (int)$_GET['year_id'] : 0;
    $selectedSemId = isset($_GET['sem_id']) ? (int)$_GET['sem_id'] : 0;
    $selectedClassCode = isset($_GET['class_code']) ? trim($_GET['class_code']) : 'ALL';
    $selectedDiv = isset($_GET['division']) ? trim($_GET['division']) : 'ALL';
    $selectedSubjectId = isset($_GET['subject_id']) ? (int)$_GET['subject_id'] : ($facultySubIds[0] ?? 0);
    $selectedPracticalId = isset($_GET['practical_id']) ? (int)$_GET['practical_id'] : 0;
    $selectedBatchId = isset($_GET['batch_id']) ? (int)$_GET['batch_id'] : 0;
    $selectedDate = (isset($_GET['date']) && !empty($_GET['date'])) ? trim($_GET['date']) : date('Y-m-d');
    $searchQ = isset($_GET['q']) ? trim($_GET['q']) : '';

    // Calculate assigned subject display text for faculty
    $assignedSubDisplay = 'Assigned Subject';
    if ($selectedSubjectId > 0) {
        $subLookup = $pdo->prepare("SELECT subject_code, subject_name FROM subjects WHERE id = ?");
        $subLookup->execute([$selectedSubjectId]);
        $sl = $subLookup->fetch();
        if ($sl) {
            $assignedSubDisplay = $sl['subject_name'] . ' (' . $sl['subject_code'] . ')';
        }
    } elseif (!empty($facultySubjects)) {
        $assignedSubDisplay = $facultySubjects[0]['subject_name'] . ' (' . $facultySubjects[0]['subject_code'] . ')';
        $selectedSubjectId = (int)$facultySubjects[0]['id'];
    }

    // Fetch batches assigned to this faculty for the selected subject and division
    if ($userRole === 'faculty') {
        $bQuery = "
            SELECT DISTINCT b.id, b.batch_name, b.division 
            FROM batches b 
            JOIN subject_faculty sf ON b.id = sf.batch_id 
            WHERE sf.faculty_user_id = ?
        ";
        $bParams = [$userId];
        if ($selectedSubjectId > 0) {
            $bQuery .= " AND sf.subject_id = ?";
            $bParams[] = $selectedSubjectId;
        }
        if ($selectedDiv !== 'ALL' && !empty($selectedDiv)) {
            $bQuery .= " AND (b.division = ? OR b.division IS NULL OR b.division = '')";
            $bParams[] = $selectedDiv;
        }
        $bQuery .= " ORDER BY b.batch_name ASC";
        $bStmt = $pdo->prepare($bQuery);
        $bStmt->execute($bParams);
        $batches = $bStmt->fetchAll();
    }

    // Fetch practicals restricted to assigned subjects
    $pracWhere = " WHERE 1=1 ";
    if (!empty($facultySubIds)) {
        $inSubs = implode(',', array_map('intval', $facultySubIds));
        $pracWhere .= " AND p.subject_id IN ($inSubs)";
    }
    if ($selectedSubjectId > 0) {
        $pracWhere .= " AND p.subject_id = {$selectedSubjectId}";
    }
    if ($selectedYearId > 0) {
        $pracWhere .= " AND s.academic_year_id = {$selectedYearId}";
    }
    if ($selectedSemId > 0) {
        $pracWhere .= " AND s.semester_id = {$selectedSemId}";
    }

    $practicals = $pdo->query("
        SELECT p.*, s.subject_code, s.subject_name 
        FROM practicals p 
        JOIN subjects s ON p.subject_id = s.id 
        {$pracWhere} 
        ORDER BY s.subject_code ASC, p.experiment_no ASC
    ")->fetchAll();

    if ($selectedPracticalId == 0 && !empty($practicals)) {
        $selectedPracticalId = (int)$practicals[0]['id'];
    }

    // Practical Details Header Card info
    $pracInfo = null;
    if ($selectedPracticalId > 0) {
        $pInfoStmt = $pdo->prepare("
            SELECT p.*, s.subject_code, s.subject_name 
            FROM practicals p 
            JOIN subjects s ON p.subject_id = s.id 
            WHERE p.id = ?
        ");
        $pInfoStmt->execute([$selectedPracticalId]);
        $pracInfo = $pInfoStmt->fetch();
    }

    // Session Attendance Records
    $attLogs = [];
    if ($selectedPracticalId > 0) {
        $attWhere = " WHERE a.practical_id = ? ";
        $params = [$selectedPracticalId];
        if ($selectedBatchId > 0) {
            $attWhere .= " AND st.batch_id = ? ";
            $params[] = $selectedBatchId;
        }
        if ($selectedDiv !== 'ALL') {
            $attWhere .= " AND st.division = ? ";
            $params[] = $selectedDiv;
        }
        if (!empty($searchQ)) {
            $attWhere .= " AND (st.name LIKE ? OR st.prn LIKE ? OR st.roll_no LIKE ?) ";
            $params[] = "%$searchQ%";
            $params[] = "%$searchQ%";
            $params[] = "%$searchQ%";
        }

        $attQuery = "
            SELECT a.*, st.name AS student_name, st.prn, st.roll_no, b.batch_name, sp.name AS faculty_name, a.attendance_date AS marked_time 
            FROM attendance a 
            JOIN students st ON a.student_id = st.id 
            LEFT JOIN batches b ON st.batch_id = b.id 
            LEFT JOIN staff_profiles sp ON a.marked_by = sp.user_id 
            {$attWhere} 
            ORDER BY CAST(st.roll_no AS UNSIGNED) ASC
        ";
        $attStmt = $pdo->prepare($attQuery);
        $attStmt->execute($params);
        $attLogs = $attStmt->fetchAll();
    }

    // Calculate Summary Stats
    $totalLogs = count($attLogs);
    $presentCount = 0;
    $absentCount = 0;
    $facultyName = 'Faculty Member';

    foreach ($attLogs as $l) {
        if ($l['status'] === 'Present') $presentCount++;
        else $absentCount++;
        if (!empty($l['faculty_name'])) $facultyName = $l['faculty_name'];
    }

    // Pagination
    $page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
    $perPage = 10;
    $totalItems = $totalLogs;
    $totalPages = max(1, ceil($totalItems / $perPage));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $perPage;

    $paginatedLogs = array_slice($attLogs, $offset, $perPage);
    ?>

    <div class="container-fluid p-4">
        <?php if (!empty($alertMessage)): ?>
            <div class="alert alert-<?php echo $alertType; ?> alert-dismissible fade show shadow-sm" role="alert">
                <i class="bi bi-info-circle-fill me-2"></i><?php echo $alertMessage; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <!-- Faculty Attendance Welcome Header Banner -->
        <div class="card-custom p-4 mb-4 text-white" style="background: linear-gradient(135deg, #002147 0%, #0f2c59 100%);">
            <div class="row align-items-center">
                <div class="col-md-7">
                    <h3 class="fw-bold mb-1"><i class="bi bi-calendar-check-fill me-2"></i> Practical Attendance Verification</h3>
                    <p class="mb-0 text-white-50 fs-6">
                        Subject Teacher Session Records &amp; Attendance Verification | <?php echo INSTITUTE_NAME; ?>
                    </p>
                </div>
                <div class="col-md-5 text-md-end mt-3 mt-md-0 d-flex gap-2 justify-content-md-end flex-wrap no-print">
                    <button onclick="printReport()" class="btn btn-sm btn-light text-primary fw-bold shadow-sm">
                        <i class="bi bi-printer me-1"></i> Print Report
                    </button>
                    <button onclick="saveReportAsPDF('Faculty_Attendance_Report')" class="btn btn-sm btn-outline-light fw-bold">
                        <i class="bi bi-file-earmark-pdf me-1"></i> Save as PDF
                    </button>
                </div>
            </div>
        </div>

        <!-- Filter Controls Card: Academic Year -> Class -> Semester -> Division -> Subject -> Batch -> Experiment -> Fetch -->
        <div class="card-custom p-4 mb-4 no-print">
            <form method="GET" action="view_attendance.php" class="row g-3 align-items-end">
                <!-- 1. Academic Year -->
                <div class="col-md-2">
                    <label class="form-label fw-bold small text-muted">Academic Year</label>
                    <select name="year_id" id="vatt_year_id" class="form-select">
                        <option value="0" <?php echo ($selectedYearId == 0) ? 'selected' : ''; ?>>All Years</option>
                        <?php foreach ($years as $y): ?>
                            <option value="<?php echo $y['id']; ?>" <?php echo ($selectedYearId == $y['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($y['year_code']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- 2. Class -->
                <div class="col-md-1">
                    <label class="form-label fw-bold small text-muted">Class</label>
                    <select name="class_code" id="vatt_class_code" class="form-select">
                        <option value="ALL" <?php echo ($selectedClassCode === 'ALL') ? 'selected' : ''; ?>>All</option>
                        <option value="FY" <?php echo ($selectedClassCode === 'FY') ? 'selected' : ''; ?>>FY</option>
                        <option value="SY" <?php echo ($selectedClassCode === 'SY') ? 'selected' : ''; ?>>SY</option>
                        <option value="TY" <?php echo ($selectedClassCode === 'TY') ? 'selected' : ''; ?>>TY</option>
                        <option value="BY" <?php echo ($selectedClassCode === 'BY') ? 'selected' : ''; ?>>BY</option>
                    </select>
                </div>

                <!-- 3. Semester -->
                <div class="col-md-2">
                    <label class="form-label fw-bold small text-muted">Semester</label>
                    <select name="sem_id" id="vatt_sem_id" class="form-select">
                        <option value="0" <?php echo ($selectedSemId == 0) ? 'selected' : ''; ?>>All Semesters</option>
                        <?php foreach ($semesters as $sm): ?>
                            <option value="<?php echo $sm['id']; ?>" <?php echo ($selectedSemId == $sm['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($sm['sem_label']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- 4. Division -->
                <div class="col-md-1">
                    <label class="form-label fw-bold small text-muted">Division</label>
                    <?php if (in_array($userRole, ['student', 'parent'])): ?>
                        <input type="text" class="form-control bg-light fw-bold text-primary small" value="Division <?php echo htmlspecialchars($studentDivision ?? 'B'); ?>" readonly title="Division is assigned to student and cannot be edited.">
                        <input type="hidden" name="division" id="vatt_division" value="<?php echo htmlspecialchars($studentDivision ?? 'B'); ?>">
                    <?php else: ?>
                        <select name="division" id="vatt_division" class="form-select">
                            <option value="ALL" <?php echo ($selectedDiv === 'ALL') ? 'selected' : ''; ?>>All</option>
                            <option value="A" <?php echo ($selectedDiv === 'A') ? 'selected' : ''; ?>>A</option>
                            <option value="B" <?php echo ($selectedDiv === 'B') ? 'selected' : ''; ?>>B</option>
                            <option value="C" <?php echo ($selectedDiv === 'C') ? 'selected' : ''; ?>>C</option>
                            <option value="D" <?php echo ($selectedDiv === 'D') ? 'selected' : ''; ?>>D</option>
                        </select>
                    <?php endif; ?>
                </div>

                <!-- 5. Subject (Auto-mapped / Locked for Faculty) -->
                <div class="col-md-2">
                    <label class="form-label fw-bold small text-muted"><i class="bi bi-lock-fill text-warning me-1"></i> Subject (Assigned)</label>
                    <select name="subject_id" id="vatt_subject_id" class="form-select fw-bold">
                        <option value="0" <?php echo ($selectedSubjectId == 0) ? 'selected' : ''; ?>>-- All Subjects --</option>
                        <?php foreach ($subjects as $sb): ?>
                            <option value="<?php echo $sb['id']; ?>" <?php echo ($selectedSubjectId == $sb['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($sb['subject_name'] . ' (' . $sb['subject_code'] . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <input type="text" id="vatt_subject_display" class="form-control bg-light fw-bold text-primary small mt-1" value="<?php echo htmlspecialchars($assignedSubDisplay ?? 'Loading...'); ?>" readonly style="display: none;">
                </div>

                <!-- 6. Batch -->
                <div class="col-md-1">
                    <label class="form-label fw-bold small text-muted">Batch</label>
                    <select name="batch_id" id="vatt_batch_id" class="form-select">
                        <option value="0" <?php echo ($selectedBatchId == 0) ? 'selected' : ''; ?>>All</option>
                        <?php foreach ($batches as $b): ?>
                            <option value="<?php echo $b['id']; ?>" <?php echo ($selectedBatchId == $b['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($b['batch_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- 7. Experiment (Practical) -->
                <div class="col-md-2">
                    <label class="form-label fw-bold small text-muted">Experiment</label>
                    <select name="practical_id" id="vatt_practical_id" class="form-select fw-bold">
                        <?php if (!empty($practicals)): ?>
                            <?php foreach ($practicals as $p): ?>
                                <option value="<?php echo $p['id']; ?>" <?php echo ($selectedPracticalId == $p['id']) ? 'selected' : ''; ?>>
                                    Exp #<?php echo $p['experiment_no']; ?>: <?php echo htmlspecialchars($p['experiment_title']); ?>
                                </option>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <option value="0">No practicals found</option>
                        <?php endif; ?>
                    </select>
                </div>

                <!-- 8. Fetch Button -->
                <div class="col-md-1">
                    <button type="submit" class="btn btn-oxford w-100 fw-bold">
                        <i class="bi bi-funnel-fill"></i> Fetch
                    </button>
                </div>
            </form>

            <!-- Instant Search Row -->
            <div class="row mt-3 pt-3 border-top align-items-center">
                <div class="col-md-8">
                    <form method="GET" action="view_attendance.php" class="d-flex gap-2">
                        <input type="hidden" name="year_id" value="<?php echo $selectedYearId; ?>">
                        <input type="hidden" name="sem_id" value="<?php echo $selectedSemId; ?>">
                        <input type="hidden" name="class_code" value="<?php echo htmlspecialchars($selectedClassCode); ?>">
                        <input type="hidden" name="division" value="<?php echo htmlspecialchars($selectedDiv); ?>">
                        <input type="hidden" name="subject_id" value="<?php echo $selectedSubjectId; ?>">
                        <input type="hidden" name="practical_id" value="<?php echo $selectedPracticalId; ?>">
                        <input type="hidden" name="batch_id" value="<?php echo $selectedBatchId; ?>">
                        
                        <div class="input-group">
                            <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
                            <input type="text" name="q" class="form-control" placeholder="Search by Student Name, ZPRN, or Roll No..." value="<?php echo htmlspecialchars($searchQ); ?>" id="facAttSearchInput" onkeyup="filterFacAttTable()">
                        </div>
                        <button type="submit" class="btn btn-primary px-3">Search</button>
                    </form>
                </div>
                <div class="col-md-4 text-end">
                    <span class="text-muted small">Showing <strong><?php echo count($paginatedLogs); ?></strong> of <strong><?php echo $totalLogs; ?></strong> session attendance logs</span>
                </div>
            </div>
        </div>

        <?php if ($pracInfo): ?>
            <!-- Practical Details Summary Header Card -->
            <div class="card-custom p-4 mb-4 bg-light border">
                <div class="row align-items-center g-3">
                    <div class="col-md-8">
                        <span class="badge bg-primary px-3 py-2 fs-7 mb-2"><?php echo htmlspecialchars($pracInfo['subject_code']); ?> — <?php echo htmlspecialchars($pracInfo['subject_name']); ?></span>
                        <h4 class="fw-bold text-dark mb-1">Exp #<?php echo $pracInfo['experiment_no']; ?>: <?php echo htmlspecialchars($pracInfo['experiment_title']); ?></h4>
                        <div class="d-flex flex-wrap gap-3 text-muted small mt-2">
                            <span>Batch: <strong class="text-dark"><?php echo ($selectedBatchId > 0) ? htmlspecialchars($batches[array_search($selectedBatchId, array_column($batches, 'id'))]['batch_name'] ?? 'Batch') : 'All Batches'; ?></strong></span>
                            <span>Division: <strong class="text-dark"><?php echo htmlspecialchars($selectedDiv); ?></strong></span>
                            <span>Session Date: <strong><?php echo htmlspecialchars($pracInfo['practical_date']); ?></strong></span>
                            <span>Faculty In-Charge: <strong class="text-primary"><?php echo htmlspecialchars($facultyName); ?></strong></span>
                        </div>
                    </div>
                    <div class="col-md-4 text-md-end">
                        <div class="d-flex gap-2 justify-content-md-end">
                            <div class="p-2 px-3 bg-success text-white rounded text-center shadow-sm">
                                <small class="d-block text-white-50">Total Present</small>
                                <strong class="fs-4"><?php echo $presentCount; ?></strong>
                            </div>
                            <div class="p-2 px-3 bg-danger text-white rounded text-center shadow-sm">
                                <small class="d-block text-white-50">Total Absent</small>
                                <strong class="fs-4"><?php echo $absentCount; ?></strong>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Attendance Logs Table with EDIT Action Button -->
            <div class="card-custom p-4 mb-4">
                <div class="table-responsive">
                    <table class="table table-bordered table-hover align-middle mb-0" id="facAttVerificationTable">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 60px;" class="text-center">#</th>
                                <th style="width: 100px;">Roll No</th>
                                <th style="width: 130px;">ZPRN</th>
                                <th>Student Name</th>
                                <th style="width: 140px;" class="text-center">Attendance Status</th>
                                <th style="width: 160px;" class="text-center">Marked Time</th>
                                <?php if ($userRole !== 'class_teacher'): ?>
                                    <th style="width: 110px;" class="text-center">Action</th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($paginatedLogs)): ?>
                                <?php foreach ($paginatedLogs as $idx => $l): ?>
                                    <?php 
                                    $rowNum = $offset + $idx + 1;
                                    $markedTimeFormatted = !empty($l['attendance_date']) ? $l['attendance_date'] : date('Y-m-d');
                                    ?>
                                    <tr class="fac-att-row">
                                        <td class="text-center fw-bold text-muted"><?php echo $rowNum; ?></td>
                                        <td><span class="badge bg-secondary"><?php echo htmlspecialchars($l['roll_no']); ?></span></td>
                                        <td><span class="badge bg-primary"><?php echo htmlspecialchars($l['prn']); ?></span></td>
                                        <td><strong class="text-dark"><?php echo htmlspecialchars($l['student_name']); ?></strong></td>
                                        <td class="text-center">
                                            <?php if ($l['status'] === 'Present'): ?>
                                                <span class="badge bg-success px-3 py-2"><i class="bi bi-check-circle-fill me-1"></i> Present</span>
                                            <?php else: ?>
                                                <span class="badge bg-danger px-3 py-2"><i class="bi bi-x-circle-fill me-1"></i> Absent</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center"><small class="text-muted"><?php echo htmlspecialchars($markedTimeFormatted); ?></small></td>
                                        <?php if ($userRole !== 'class_teacher'): ?>
                                            <td class="text-center">
                                                <button type="button" class="btn btn-sm btn-outline-warning fw-bold px-3" data-bs-toggle="modal" data-bs-target="#facEditAttModal_<?php echo $l['id']; ?>">
                                                    <i class="bi bi-pencil-square me-1"></i> Edit
                                                </button>
                                            </td>
                                        <?php endif; ?>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="<?php echo ($userRole === 'class_teacher') ? '6' : '7'; ?>" class="text-center text-muted py-4">No session attendance records found for this practical experiment.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination Controls -->
                <div class="d-flex justify-content-between align-items-center mt-4 pt-3 border-top no-print">
                    <span class="text-muted small">Page <strong><?php echo $page; ?></strong> of <strong><?php echo $totalPages; ?></strong> (Total <?php echo $totalItems; ?> Records)</span>
                    <ul class="pagination pagination-sm mb-0">
                        <li class="page-item <?php echo ($page <= 1) ? 'disabled' : ''; ?>">
                            <a class="page-link" href="?year_id=<?php echo $selectedYearId; ?>&sem_id=<?php echo $selectedSemId; ?>&class_code=<?php echo urlencode($selectedClassCode); ?>&division=<?php echo urlencode($selectedDiv); ?>&subject_id=<?php echo $selectedSubjectId; ?>&practical_id=<?php echo $selectedPracticalId; ?>&batch_id=<?php echo $selectedBatchId; ?>&q=<?php echo urlencode($searchQ); ?>&page=<?php echo ($page - 1); ?>"><i class="bi bi-chevron-left"></i> Previous</a>
                        </li>
                        <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                            <li class="page-item <?php echo ($p == $page) ? 'active' : ''; ?>">
                                <a class="page-link" href="?year_id=<?php echo $selectedYearId; ?>&sem_id=<?php echo $selectedSemId; ?>&class_code=<?php echo urlencode($selectedClassCode); ?>&division=<?php echo urlencode($selectedDiv); ?>&subject_id=<?php echo $selectedSubjectId; ?>&practical_id=<?php echo $selectedPracticalId; ?>&batch_id=<?php echo $selectedBatchId; ?>&q=<?php echo urlencode($searchQ); ?>&page=<?php echo $p; ?>"><?php echo $p; ?></a>
                            </li>
                        <?php endfor; ?>
                        <li class="page-item <?php echo ($page >= $totalPages) ? 'disabled' : ''; ?>">
                            <a class="page-link" href="?year_id=<?php echo $selectedYearId; ?>&sem_id=<?php echo $selectedSemId; ?>&class_code=<?php echo urlencode($selectedClassCode); ?>&division=<?php echo urlencode($selectedDiv); ?>&subject_id=<?php echo $selectedSubjectId; ?>&practical_id=<?php echo $selectedPracticalId; ?>&batch_id=<?php echo $selectedBatchId; ?>&q=<?php echo urlencode($searchQ); ?>&page=<?php echo ($page + 1); ?>">Next <i class="bi bi-chevron-right"></i></a>
                        </li>
                    </ul>
                </div>
            </div>

            <!-- Modals Section for Editing Attendance Status -->
            <?php foreach ($paginatedLogs as $l): ?>
                <div class="modal fade" id="facEditAttModal_<?php echo $l['id']; ?>" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered">
                        <div class="modal-content">
                            <form method="POST" action="view_attendance.php">
                                <input type="hidden" name="action" value="edit_attendance">
                                <input type="hidden" name="attendance_id" value="<?php echo $l['id']; ?>">
                                <input type="hidden" name="year_id" value="<?php echo $selectedYearId; ?>">
                                <input type="hidden" name="sem_id" value="<?php echo $selectedSemId; ?>">
                                <input type="hidden" name="class_code" value="<?php echo htmlspecialchars($selectedClassCode); ?>">
                                <input type="hidden" name="division" value="<?php echo htmlspecialchars($selectedDiv); ?>">
                                <input type="hidden" name="subject_id" value="<?php echo $selectedSubjectId; ?>">
                                <input type="hidden" name="practical_id" value="<?php echo $selectedPracticalId; ?>">
                                <input type="hidden" name="batch_id" value="<?php echo $selectedBatchId; ?>">

                                <div class="modal-header bg-warning text-dark">
                                    <h5 class="modal-title fw-bold">
                                        <i class="bi bi-pencil-square me-2"></i> Edit Attendance Status
                                    </h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <div class="card-custom p-3 bg-light border mb-3">
                                        <div class="mb-1"><span class="text-muted small d-block">Student Name:</span><strong class="fs-6 text-dark"><?php echo htmlspecialchars($l['student_name']); ?></strong></div>
                                        <div class="mb-1"><span class="text-muted small d-block">ZPRN / Roll No:</span><strong class="text-primary"><?php echo htmlspecialchars($l['prn']); ?></strong> (Roll No: <?php echo htmlspecialchars($l['roll_no']); ?>)</div>
                                        <div><span class="text-muted small d-block">Subject &amp; Experiment:</span><strong><?php echo htmlspecialchars($pracInfo['subject_code']); ?> — Exp #<?php echo $pracInfo['experiment_no']; ?></strong></div>
                                    </div>
                                    
                                    <label class="form-label fw-bold small text-muted mb-2">Select Attendance Status</label>
                                    <div class="d-flex gap-4 p-3 bg-white rounded border">
                                        <div class="form-check form-check-inline me-3">
                                            <input class="form-check-input" type="radio" name="new_status" id="st_pres_<?php echo $l['id']; ?>" value="Present" <?php echo ($l['status'] === 'Present') ? 'checked' : ''; ?>>
                                            <label class="form-check-label fw-bold text-success" for="st_pres_<?php echo $l['id']; ?>"><i class="bi bi-check-circle-fill me-1"></i> Present</label>
                                        </div>
                                        <div class="form-check form-check-inline">
                                            <input class="form-check-input" type="radio" name="new_status" id="st_abs_<?php echo $l['id']; ?>" value="Absent" <?php echo ($l['status'] === 'Absent') ? 'checked' : ''; ?>>
                                            <label class="form-check-label fw-bold text-danger" for="st_abs_<?php echo $l['id']; ?>"><i class="bi bi-x-circle-fill me-1"></i> Absent</label>
                                        </div>
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                                    <button type="submit" class="btn btn-warning btn-sm fw-bold"><i class="bi bi-save me-1"></i> Save Changes</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="card-custom p-4 text-center text-muted">
                <i class="bi bi-calendar-x display-4 d-block mb-2"></i>
                <h5>No Practical Experiment Selected</h5>
                <p class="mb-0 small">Please select a practical experiment from the filter bar above and click <strong>Fetch</strong>.</p>
            </div>
        <?php endif; ?>
    </div>

    <script>
    function filterFacAttTable() {
        const input = document.getElementById("facAttSearchInput");
        const filter = input.value.toUpperCase();
        const table = document.getElementById("facAttVerificationTable");
        if (!table) return;
        const tr = table.getElementsByClassName("fac-att-row");

        for (let i = 0; i < tr.length; i++) {
            const text = tr[i].textContent || tr[i].innerText;
            if (text.toUpperCase().indexOf(filter) > -1) {
                tr[i].style.display = "";
            } else {
                tr[i].style.display = "none";
            }
        }
    }
    </script>

    <?php 
    require_once __DIR__ . '/../../includes/footer.php';
    return;
}

// -------------------------------------------------------------------------------------
// STAFF ROLES: GFM, Class Teacher, Faculty, HOD, Admin -> Today's Attendance Monitoring Page
// -------------------------------------------------------------------------------------

$alertMessage = "";
$alertType = "success";

// Handle POST: Mark Parent Contacted
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'mark_parent_contacted') {
    $stId = (int)($_POST['student_id'] ?? 0);
    $callDate = trim($_POST['call_date'] ?? date('Y-m-d'));
    $parentName = trim($_POST['parent_name'] ?? '');
    $parentPhone = trim($_POST['parent_phone'] ?? '');
    $remarks = trim($_POST['remarks'] ?? '');

    if ($stId > 0 && !empty($callDate)) {
        try {
            $stmt = $pdo->prepare("
                INSERT INTO parent_call_logs (student_id, gfm_user_id, call_date, parent_name, parent_phone, remarks)
                VALUES (?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE 
                    parent_name = VALUES(parent_name),
                    parent_phone = VALUES(parent_phone),
                    remarks = VALUES(remarks),
                    created_at = CURRENT_TIMESTAMP
            ");
            $stmt->execute([$stId, $userId, $callDate, $parentName, $parentPhone, $remarks]);

            // Fetch student info for audit/alert
            $stNameStmt = $pdo->prepare("SELECT name, prn, roll_no FROM students WHERE id = ?");
            $stNameStmt->execute([$stId]);
            $stInfo = $stNameStmt->fetch();
            $stName = $stInfo['name'] ?? "Student #{$stId}";

            if (function_exists('logAudit')) {
                logAudit('PARENT_CONTACTED', "Marked parent contacted for student {$stName} (ZPRN: {$stInfo['prn']}) on {$callDate}. Remarks: {$remarks}");
            }

            $alertMessage = "Parent contact log successfully saved for <strong>" . htmlspecialchars($stName) . "</strong>!";
            $alertType = "success";
        } catch (Exception $ex) {
            $alertMessage = "Error saving parent contact log: " . htmlspecialchars($ex->getMessage());
            $alertType = "danger";
        }
    }
}

// Reference data for filters
$years = $pdo->query("SELECT * FROM academic_years ORDER BY id DESC")->fetchAll();
$semesters = $pdo->query("SELECT * FROM semesters ORDER BY sem_number ASC")->fetchAll();
$subjects = $pdo->query("SELECT * FROM subjects ORDER BY subject_name ASC")->fetchAll();

$userAssignedSubjects = [];
if (in_array($userRole, ['gfm', 'class_teacher'])) {
    try {
        $assignedQuery = "
            SELECT DISTINCT s.id, s.subject_code, s.subject_name 
            FROM subjects s 
            WHERE s.id IN (
                SELECT sf.subject_id FROM subject_faculty sf WHERE sf.faculty_user_id = :u1
                UNION
                SELECT b.subject_id FROM batches b WHERE b.gfm_user_id = :u2 AND b.subject_id IS NOT NULL AND b.subject_id > 0
                UNION
                SELECT b.subject_id FROM gfm_allocations ga JOIN batches b ON ga.batch_id = b.id WHERE ga.faculty_user_id = :u3 AND b.subject_id IS NOT NULL AND b.subject_id > 0
                UNION
                SELECT sub.id FROM subjects sub JOIN class_teacher_allocations cta ON (
                    (cta.semester_id > 0 AND sub.semester_id = cta.semester_id) OR
                    (cta.academic_year_id > 0 AND sub.academic_year_id = cta.academic_year_id) OR
                    (cta.class_code IS NOT NULL AND cta.class_code != '' AND (
                        (cta.class_code = 'FY' AND sub.semester_id IN (1,2)) OR
                        (cta.class_code = 'SY' AND sub.semester_id IN (3,4)) OR
                        (cta.class_code = 'TY' AND sub.semester_id IN (5,6)) OR
                        (cta.class_code = 'BY' AND sub.semester_id IN (7,8))
                    ))
                ) WHERE cta.faculty_user_id = :u4
                UNION
                SELECT sub.id FROM subjects sub JOIN gfm_roll_allocations gra ON (
                    (gra.semester_id > 0 AND sub.semester_id = gra.semester_id) OR
                    (gra.academic_year_id > 0 AND sub.academic_year_id = gra.academic_year_id) OR
                    (gra.class_code IS NOT NULL AND gra.class_code != '' AND (
                        (gra.class_code = 'FY' AND sub.semester_id IN (1,2)) OR
                        (gra.class_code = 'SY' AND sub.semester_id IN (3,4)) OR
                        (gra.class_code = 'TY' AND sub.semester_id IN (5,6)) OR
                        (gra.class_code = 'BY' AND sub.semester_id IN (7,8))
                    ))
                ) WHERE gra.faculty_user_id = :u5
            )
            ORDER BY s.subject_name ASC
        ";
        $assignedStmt = $pdo->prepare($assignedQuery);
        $assignedStmt->execute([
            ':u1' => $userId,
            ':u2' => $userId,
            ':u3' => $userId,
            ':u4' => $userId,
            ':u5' => $userId
        ]);
        $userAssignedSubjects = $assignedStmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (Exception $e) {
        $userAssignedSubjects = [];
    }

    if (empty($userAssignedSubjects)) {
        $userAssignedSubjects = $subjects;
    }
}


// Auto-detect Class Teacher allocation default filters if not passed in GET
if ($userRole === 'class_teacher') {
    try {
        $ctAllocStmt = $pdo->prepare("SELECT * FROM class_teacher_allocations WHERE faculty_user_id = ? LIMIT 1");
        $ctAllocStmt->execute([$userId]);
        $ctAlloc = $ctAllocStmt->fetch();
        if ($ctAlloc) {
            if (!isset($_GET['year_id'])) $_GET['year_id'] = (int)$ctAlloc['academic_year_id'];
            if (!isset($_GET['class_code'])) $_GET['class_code'] = $ctAlloc['class_code'];
            if (!isset($_GET['sem_id'])) $_GET['sem_id'] = (int)$ctAlloc['semester_id'];
        }
    } catch (Exception $e) {}
}

// Selected Filter Values
$selectedYearId = isset($_GET['year_id']) ? (int)$_GET['year_id'] : 0;
$selectedClassCode = isset($_GET['class_code']) ? trim($_GET['class_code']) : 'ALL';
$selectedSemId = isset($_GET['sem_id']) ? (int)$_GET['sem_id'] : 0;
$selectedSubjectId = isset($_GET['subject_id']) ? (int)$_GET['subject_id'] : 0;
$selectedBatchId = isset($_GET['batch_id']) ? (int)$_GET['batch_id'] : 0;
$selectedDivision = isset($_GET['division']) ? trim($_GET['division']) : 'ALL';
$selectedDate = (isset($_GET['date']) && !empty($_GET['date'])) ? trim($_GET['date']) : date('Y-m-d');
$searchQ = isset($_GET['q']) ? trim($_GET['q']) : '';
$selectedPracticalId = isset($_GET['practical_id']) ? (int)$_GET['practical_id'] : 0;

if ($selectedSubjectId > 0) {
    $expStmt = $pdo->prepare("SELECT id, experiment_no, experiment_title FROM practicals WHERE subject_id = ? ORDER BY experiment_no ASC");
    $expStmt->execute([$selectedSubjectId]);
    $experiments = $expStmt->fetchAll();
} else {
    if (in_array($userRole, ['gfm', 'class_teacher'])) {
        $experiments = [];
    } else {
        $expStmt = $pdo->query("SELECT id, experiment_no, experiment_title FROM practicals ORDER BY experiment_no ASC");
        $experiments = $expStmt ? $expStmt->fetchAll() : [];
    }
}

$selectedPracticalTitle = '';
$selectedPracticalNo = '';
if ($selectedPracticalId > 0) {
    $pTitleStmt = $pdo->prepare("SELECT experiment_no, experiment_title FROM practicals WHERE id = ?");
    $pTitleStmt->execute([$selectedPracticalId]);
    $pRes = $pTitleStmt->fetch(PDO::FETCH_ASSOC);
    if ($pRes) {
        $selectedPracticalNo = $pRes['experiment_no'];
        $selectedPracticalTitle = 'Exp #' . $pRes['experiment_no'] . ': ' . $pRes['experiment_title'];
    }
}

// Fetch selected subject details for consolidated division report
$selectedSubjectObj = null;
if ($selectedSubjectId > 0) {
    $subStmt = $pdo->prepare("
        SELECT s.*, ay.year_code, sem.sem_label 
        FROM subjects s 
        LEFT JOIN academic_years ay ON s.academic_year_id = ay.id 
        LEFT JOIN semesters sem ON s.semester_id = sem.id 
        WHERE s.id = ?
    ");
    $subStmt->execute([$selectedSubjectId]);
    $selectedSubjectObj = $subStmt->fetch(PDO::FETCH_ASSOC);
}

// Fetch practical experiments created ONLY under selected subject
$subjectPracticals = [];
if ($selectedSubjectId > 0) {
    $pracStmt = $pdo->prepare("SELECT id, experiment_no, experiment_title, practical_date FROM practicals WHERE subject_id = ? ORDER BY experiment_no ASC");
    $pracStmt->execute([$selectedSubjectId]);
    $subjectPracticals = $pracStmt->fetchAll(PDO::FETCH_ASSOC);
}

// 1. Fetch Students depending on Role Scope (GFM vs Class Teacher / Staff)
$allStudents = [];

if ($userRole === 'gfm') {
    // GFM Scope: Allocated roll ranges or allocated batch
    $ranges = getGfmAllocatedRollRanges($pdo, $userId);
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
        $whereSql = " WHERE (" . implode(' OR ', $rangeConditions) . ")";
        if (!empty($searchQ)) {
            $whereSql .= " AND (s.name LIKE " . $pdo->quote("%$searchQ%") . " OR s.prn LIKE " . $pdo->quote("%$searchQ%") . " OR s.roll_no LIKE " . $pdo->quote("%$searchQ%") . ")";
        }
        $stQuery = "
            SELECT s.*, d.dept_name, b.batch_name, p.name AS father_name, p.phone AS father_phone, p.email AS parent_email 
            FROM students s 
            JOIN departments d ON s.department_id = d.id 
            LEFT JOIN batches b ON s.batch_id = b.id 
            LEFT JOIN parents p ON s.id = p.student_id 
            {$whereSql} 
            ORDER BY CAST(s.roll_no AS UNSIGNED) ASC
        ";
        $allStudents = $pdo->query($stQuery)->fetchAll();
    } else {
        // Fallback: gfm_allocations batch
        $gfmBatchStmt = $pdo->prepare("SELECT batch_id FROM gfm_allocations WHERE faculty_user_id = ?");
        $gfmBatchStmt->execute([$userId]);
        $batchIds = $gfmBatchStmt->fetchAll(PDO::FETCH_COLUMN);

        $whereSql = " WHERE 1=1 ";
        $params = [];
        if (!empty($batchIds)) {
            $inClause = implode(',', array_fill(0, count($batchIds), '?'));
            $whereSql .= " AND s.batch_id IN ($inClause)";
            $params = $batchIds;
        }
        if (!empty($searchQ)) {
            $whereSql .= " AND (s.name LIKE ? OR s.prn LIKE ? OR s.roll_no LIKE ?)";
            $params[] = "%$searchQ%";
            $params[] = "%$searchQ%";
            $params[] = "%$searchQ%";
        }
        $stStmt = $pdo->prepare("
            SELECT s.*, d.dept_name, b.batch_name, p.name AS father_name, p.phone AS father_phone, p.email AS parent_email 
            FROM students s 
            JOIN departments d ON s.department_id = d.id 
            LEFT JOIN batches b ON s.batch_id = b.id 
            LEFT JOIN parents p ON s.id = p.student_id 
            {$whereSql} 
            ORDER BY CAST(s.roll_no AS UNSIGNED) ASC
        ");
        $stStmt->execute($params);
        $allStudents = $stStmt->fetchAll();
    }
} elseif ($userRole === 'class_teacher') {
    // Class Teacher Scope: Restricted strictly to allocated Class & Division
    ensureClassTeacherAllocationsTable($pdo);
    $ctAllocStmt = $pdo->prepare("SELECT * FROM class_teacher_allocations WHERE faculty_user_id = ? ORDER BY id DESC LIMIT 1");
    $ctAllocStmt->execute([$userId]);
    $ctAlloc = $ctAllocStmt->fetch();

    $whereSql = " WHERE 1=1 ";
    $params = [];

    if ($ctAlloc) {
        $ctClass = $ctAlloc['class_code'];
        $ctDiv = $ctAlloc['division'];
        $divClean = str_replace('Division ', '', trim($ctDiv));
        $divFull = 'Division ' . $divClean;

        $whereSql .= " AND s.year_code = ? AND (s.division = ? OR s.division = ? OR s.division = ?) ";
        $params[] = $ctClass;
        $params[] = $ctDiv;
        $params[] = $divClean;
        $params[] = $divFull;
    }

    if (!empty($searchQ)) {
        $whereSql .= " AND (s.name LIKE ? OR s.prn LIKE ? OR s.roll_no LIKE ?) ";
        $params[] = "%$searchQ%";
        $params[] = "%$searchQ%";
        $params[] = "%$searchQ%";
    }

    $stStmt = $pdo->prepare("
        SELECT s.*, d.dept_name, b.batch_name, p.name AS father_name, p.phone AS father_phone, p.email AS parent_email 
        FROM students s 
        JOIN departments d ON s.department_id = d.id 
        LEFT JOIN batches b ON s.batch_id = b.id 
        LEFT JOIN parents p ON s.id = p.student_id 
        {$whereSql} 
        ORDER BY CAST(s.roll_no AS UNSIGNED) ASC
    ");
    $stStmt->execute($params);
    $allStudents = $stStmt->fetchAll();
} else {
    // Class Teacher / Faculty / Admin / HOD Scope: Require active search or filter selection to display records
    $isFilteredOrSearched = (
        !empty($searchQ) ||
        ($selectedYearId > 0) ||
        (!empty($selectedClassCode) && $selectedClassCode !== 'ALL') ||
        ($selectedSemId > 0) ||
        (!empty($selectedDivision) && $selectedDivision !== 'ALL') ||
        ($selectedSubjectId > 0) ||
        ($selectedBatchId > 0) ||
        isset($_GET['year_id']) ||
        isset($_GET['class_code']) ||
        isset($_GET['division']) ||
        isset($_GET['q']) ||
        isset($_GET['subject_id'])
    );

    if ($isFilteredOrSearched) {
        $whereSql = " WHERE 1=1 ";
        $params = [];

        if ($selectedYearId > 0) {
            $whereSql .= " AND s.academic_year_id = ? ";
            $params[] = $selectedYearId;
        }
        if (!empty($selectedClassCode) && $selectedClassCode !== 'ALL') {
            $whereSql .= " AND s.year_code = ? ";
            $params[] = $selectedClassCode;
        }
        if ($selectedSemId > 0) {
            $whereSql .= " AND s.semester_id = ? ";
            $params[] = $selectedSemId;
        }
        if (!empty($selectedDivision) && $selectedDivision !== 'ALL') {
            $divClean = str_replace('Division ', '', trim($selectedDivision));
            $divFull = 'Division ' . $divClean;
            $whereSql .= " AND (s.division = ? OR s.division = ? OR s.division = ?) ";
            $params[] = $selectedDivision;
            $params[] = $divClean;
            $params[] = $divFull;
        }
        if ($selectedBatchId > 0) {
            $bStmt = $pdo->prepare("SELECT * FROM batches WHERE id = ?");
            $bStmt->execute([$selectedBatchId]);
            $batchObj = $bStmt->fetch();
            if ($batchObj) {
                $matchingBatchIds = $pdo->prepare("SELECT id FROM batches WHERE batch_name = ? AND (division = ? OR division = '' OR division IS NULL)");
                $matchingBatchIds->execute([$batchObj['batch_name'], $batchObj['division']]);
                $bIds = $matchingBatchIds->fetchAll(PDO::FETCH_COLUMN);
                if (empty($bIds)) { $bIds = [$selectedBatchId]; }
                $inClause = implode(',', array_map('intval', $bIds));
                $whereSql .= " AND (s.batch_id IN ($inClause) OR s.batch_id = {$selectedBatchId}) ";
            } else {
                $whereSql .= " AND s.batch_id = ? ";
                $params[] = $selectedBatchId;
            }
        }
        if (!empty($searchQ)) {
            $whereSql .= " AND (s.name LIKE ? OR s.prn LIKE ? OR s.roll_no LIKE ?) ";
            $params[] = "%$searchQ%";
            $params[] = "%$searchQ%";
            $params[] = "%$searchQ%";
        }

        $stStmt = $pdo->prepare("
            SELECT s.*, d.dept_name, b.batch_name, p.name AS father_name, p.phone AS father_phone, p.email AS parent_email 
            FROM students s 
            JOIN departments d ON s.department_id = d.id 
            LEFT JOIN batches b ON s.batch_id = b.id 
            LEFT JOIN parents p ON s.id = p.student_id 
            {$whereSql} 
            ORDER BY CAST(s.roll_no AS UNSIGNED) ASC
        ");
        $stStmt->execute($params);
        $allStudents = $stStmt->fetchAll();

        // Fallback if strict academic_year_id or semester_id returns 0 records
        if (empty($allStudents)) {
            $fbWhereSql = " WHERE 1=1 ";
            $fbParams = [];
            if (!empty($selectedClassCode) && $selectedClassCode !== 'ALL') {
                $fbWhereSql .= " AND s.year_code = ? ";
                $fbParams[] = $selectedClassCode;
            }
            if (!empty($selectedDivision) && $selectedDivision !== 'ALL') {
                $divClean = str_replace('Division ', '', trim($selectedDivision));
                $divFull = 'Division ' . $divClean;
                $fbWhereSql .= " AND (s.division = ? OR s.division = ? OR s.division = ?) ";
                $fbParams[] = $selectedDivision;
                $fbParams[] = $divClean;
                $fbParams[] = $divFull;
            }
            if (!empty($searchQ)) {
                $fbWhereSql .= " AND (s.name LIKE ? OR s.prn LIKE ? OR s.roll_no LIKE ?) ";
                $fbParams[] = "%$searchQ%";
                $fbParams[] = "%$searchQ%";
                $fbParams[] = "%$searchQ%";
            }
            $stStmtFb = $pdo->prepare("
                SELECT s.*, d.dept_name, b.batch_name, p.name AS father_name, p.phone AS father_phone, p.email AS parent_email 
                FROM students s 
                JOIN departments d ON s.department_id = d.id 
                LEFT JOIN batches b ON s.batch_id = b.id 
                LEFT JOIN parents p ON s.id = p.student_id 
                {$fbWhereSql} 
                ORDER BY CAST(s.roll_no AS UNSIGNED) ASC
            ");
            $stStmtFb->execute($fbParams);
            $allStudents = $stStmtFb->fetchAll();
        }
    } else {
        $allStudents = [];
    }

    // Include any student IDs with saved attendance records for this date/subject
    try {
        $attParams = [$selectedDate, $selectedDate];
        $attSubjCond = "";
        if ($selectedSubjectId > 0) {
            $attSubjCond = " AND p.subject_id = ? ";
            $attParams[] = $selectedSubjectId;
        }
        $savedAttStudentIds = $pdo->prepare("
            SELECT DISTINCT a.student_id 
            FROM attendance a 
            JOIN practicals p ON a.practical_id = p.id 
            WHERE (p.practical_date = ? OR a.attendance_date = ?)
            {$attSubjCond}
        ");
        $savedAttStudentIds->execute($attParams);
        $existingAttStIds = $savedAttStudentIds->fetchAll(PDO::FETCH_COLUMN);

        if (!empty($existingAttStIds)) {
            $alreadyFetchedIds = !empty($allStudents) ? array_column($allStudents, 'id') : [];
            $missingStIds = array_diff($existingAttStIds, $alreadyFetchedIds);
            if (!empty($missingStIds)) {
                $inClause = implode(',', array_map('intval', $missingStIds));
                $extraStStmt = $pdo->query("
                    SELECT s.*, d.dept_name, b.batch_name, p.name AS father_name, p.phone AS father_phone, p.email AS parent_email 
                    FROM students s 
                    JOIN departments d ON s.department_id = d.id 
                    LEFT JOIN batches b ON s.batch_id = b.id 
                    LEFT JOIN parents p ON s.id = p.student_id 
                    WHERE s.id IN ($inClause)
                    ORDER BY CAST(s.roll_no AS UNSIGNED) ASC
                ");
                $extraStudents = $extraStStmt->fetchAll();
                $allStudents = array_merge($allStudents, $extraStudents);
            }
        }
    } catch (Exception $ex) {}
}

// 2. Fetch Attendance Logs for the selected experiment, subject, or date
if ($selectedPracticalId > 0) {
    $attQuery = "
        SELECT a.student_id, a.status, p.practical_date, s.subject_code, s.subject_name, p.experiment_title, p.experiment_no 
        FROM attendance a 
        JOIN practicals p ON a.practical_id = p.id 
        JOIN subjects s ON p.subject_id = s.id 
        WHERE a.practical_id = ?
    ";
    $attParams = [$selectedPracticalId];
} elseif ($selectedSubjectId > 0) {
    $attQuery = "
        SELECT a.student_id, a.status, p.practical_date, s.subject_code, s.subject_name, p.experiment_title, p.experiment_no 
        FROM attendance a 
        JOIN practicals p ON a.practical_id = p.id 
        JOIN subjects s ON p.subject_id = s.id 
        WHERE p.subject_id = ?
        ORDER BY a.id DESC
    ";
    $attParams = [$selectedSubjectId];
} else {
    $attQuery = "
        SELECT a.student_id, a.status, p.practical_date, s.subject_code, s.subject_name, p.experiment_title, p.experiment_no 
        FROM attendance a 
        JOIN practicals p ON a.practical_id = p.id 
        JOIN subjects s ON p.subject_id = s.id 
        ORDER BY a.id DESC
    ";
    $attParams = [];
}
$attDateStmt = $pdo->prepare($attQuery);
$attDateStmt->execute($attParams);
$todayAttendanceRaw = $attDateStmt->fetchAll();

$todayStudentAttMap = [];
foreach ($todayAttendanceRaw as $r) {
    $todayStudentAttMap[$r['student_id']][] = $r;
}

// 3. Fetch Overall Attendance Stats per student
$overallAttStmt = $pdo->query("
    SELECT student_id, 
           COUNT(*) AS total_sessions, 
           SUM(CASE WHEN status = 'Present' THEN 1 ELSE 0 END) AS present_sessions 
    FROM attendance 
    GROUP BY student_id
");
$overallAttRaw = $overallAttStmt->fetchAll();
$overallAttMap = [];
foreach ($overallAttRaw as $o) {
    $tot = (int)$o['total_sessions'];
    $pres = (int)$o['present_sessions'];
    $pct = ($tot > 0) ? round(($pres / $tot) * 100, 1) : 0;
    $overallAttMap[$o['student_id']] = [
        'total' => $tot,
        'present' => $pres,
        'absent' => ($tot - $pres),
        'pct' => $pct
    ];
}

// 4. Fetch Parent Call Logs for Selected Date
$callLogsStmt = $pdo->prepare("SELECT * FROM parent_call_logs WHERE call_date = ?");
$callLogsStmt->execute([$selectedDate]);
$parentCallLogsRaw = $callLogsStmt->fetchAll();
$parentCallMap = [];
foreach ($parentCallLogsRaw as $c) {
    $parentCallMap[$c['student_id']] = $c;
}

// Build Attendance Matrix Map for Division Attendance Report
$attMatrixMap = [];
if (!empty($allStudents) && !empty($subjectPracticals)) {
    $pracIds = array_column($subjectPracticals, 'id');
    $inClause = implode(',', array_fill(0, count($pracIds), '?'));
    $attMatrixStmt = $pdo->prepare("SELECT student_id, practical_id, status FROM attendance WHERE practical_id IN ($inClause)");
    $attMatrixStmt->execute($pracIds);
    foreach ($attMatrixStmt->fetchAll(PDO::FETCH_ASSOC) as $aRec) {
        $attMatrixMap[$aRec['student_id']][$aRec['practical_id']] = $aRec['status'];
    }
}

// 5. Calculate Top Summary Stats
$totalStudentsCount = count($allStudents);
$presentTodayCount = 0;
$absentTodayCount = 0;
$parentCallsPendingCount = 0;
$parentCallsCompletedCount = 0;

$studentsData = [];
foreach ($allStudents as $st) {
    $stId = $st['id'];
    $todayLogs = $todayStudentAttMap[$stId] ?? [];
    
    // Determine Today's Attendance Status
    $status = 'Not Marked';
    if (!empty($todayLogs)) {
        $hasPresent = false;
        $hasAbsent = false;
        foreach ($todayLogs as $l) {
            if ($l['status'] === 'Present') $hasPresent = true;
            if ($l['status'] === 'Absent') $hasAbsent = true;
        }
        if ($hasPresent) {
            $status = 'Present';
        } elseif ($hasAbsent) {
            $status = 'Absent';
        }
    }

    if ($status === 'Present') {
        $presentTodayCount++;
    } elseif ($status === 'Absent') {
        $absentTodayCount++;
    }

    // Check Parent Call Log Status
    $isCallCompleted = isset($parentCallMap[$stId]);
    if ($status === 'Absent') {
        if ($isCallCompleted) {
            $parentCallsCompletedCount++;
        } else {
            $parentCallsPendingCount++;
        }
    }

    $ov = $overallAttMap[$stId] ?? ['total' => 0, 'present' => 0, 'absent' => 0, 'pct' => 0];

    $studentsData[] = array_merge($st, [
            'today_status' => $status,
        'today_logs' => $todayLogs,
        'overall_stats' => $ov,
        'call_log' => $parentCallMap[$stId] ?? null,
        'is_call_completed' => $isCallCompleted
    ]);
}
$selectedStatusFilter = isset($_GET['status_filter']) ? trim($_GET['status_filter']) : 'ALL';
if ($userRole === 'gfm' && in_array($selectedStatusFilter, ['Present', 'Absent'])) {
    $studentsData = array_values(array_filter($studentsData, function($st) use ($selectedStatusFilter) {
        return $st['today_status'] === $selectedStatusFilter;
    }));
}

// 6. Pagination Setup
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$perPage = 10;
$totalItems = count($studentsData);
$totalPages = max(1, ceil($totalItems / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$paginatedStudents = array_slice($studentsData, $offset, $perPage);
?>

<div class="container-fluid p-4">
    <?php if (!empty($alertMessage)): ?>
        <div class="alert alert-<?php echo $alertType; ?> alert-dismissible fade show card-custom shadow-sm mb-4" role="alert">
            <i class="bi bi-info-circle-fill me-2 fs-5"></i> <?php echo $alertMessage; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <!-- Top Action Bar -->
    <div class="row align-items-center mb-4 no-print">
        <div class="col-md-7">
            <h3 class="fw-extrabold text-oxford mb-1">
                <i class="bi bi-calendar2-check-fill text-primary me-2"></i> Student Practical Attendance Monitoring
            </h3>
            <p class="text-muted small mb-0">
                View student practical attendance records, daily status, overall attendance stats, and manage parent communication logs.
            </p>
        </div>
        <div class="col-md-5 text-md-end mt-3 mt-md-0 d-flex gap-2 justify-content-md-end">
            <a href="attendance_report.php" class="btn btn-outline-primary fw-bold">
                <i class="bi bi-file-earmark-bar-graph me-1"></i> Attendance Report
            </a>
        </div>
    </div>

    <!-- Attendance Summary Stat Cards -->
    <div class="row g-3 mb-4 no-print">
        <!-- 1. Total Assigned Students -->
        <div class="col-md-4">
            <div class="card-custom p-4 h-100 border-0 shadow-sm rounded-4 position-relative overflow-hidden style-card-hover" style="background: linear-gradient(135deg, #ffffff 0%, #f0f4f9 100%); border-left: 5px solid #0d6efd !important;">
                <div class="d-flex align-items-center justify-content-between">
                    <div>
                        <span class="text-uppercase fw-bold text-primary tracking-wider" style="font-size: 0.75rem; letter-spacing: 0.5px;">Assigned Students</span>
                        <div class="d-flex align-items-baseline gap-2 mt-2">
                            <h2 class="fw-extrabold text-dark mb-0" style="font-size: 2.25rem; font-weight: 800; color: #002147;"><?php echo number_format($totalStudentsCount); ?></h2>
                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill px-2 py-1 fs-7">Active</span>
                        </div>
                        <small class="text-muted d-block mt-1"><i class="bi bi-people-fill me-1 text-primary"></i> Total Tracked Students</small>
                    </div>
                    <div class="rounded-4 p-3 d-flex align-items-center justify-content-center shadow-sm" style="background: linear-gradient(135deg, #002147 0%, #0f2c59 100%); width: 60px; height: 60px;">
                        <i class="bi bi-people text-white fs-3"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- 2. Present Today -->
        <div class="col-md-4">
            <div class="card-custom p-4 h-100 border-0 shadow-sm rounded-4 position-relative overflow-hidden style-card-hover" style="background: linear-gradient(135deg, #ffffff 0%, #f0fdf4 100%); border-left: 5px solid #198754 !important;">
                <div class="d-flex align-items-center justify-content-between">
                    <div>
                        <span class="text-uppercase fw-bold text-success tracking-wider" style="font-size: 0.75rem; letter-spacing: 0.5px;">Present Today</span>
                        <div class="d-flex align-items-baseline gap-2 mt-2">
                            <h2 class="fw-extrabold text-success mb-0" style="font-size: 2.25rem; font-weight: 800; color: #15803d;"><?php echo number_format($presentTodayCount); ?></h2>
                            <?php if ($totalStudentsCount > 0): ?>
                                <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2 py-1 fs-7">
                                    <?php echo round(($presentTodayCount / $totalStudentsCount) * 100, 1); ?>%
                                </span>
                            <?php endif; ?>
                        </div>
                        <small class="text-muted d-block mt-1"><i class="bi bi-check-circle-fill me-1 text-success"></i> Attended Today's Sessions</small>
                    </div>
                    <div class="rounded-4 p-3 d-flex align-items-center justify-content-center shadow-sm" style="background: linear-gradient(135deg, #198754 0%, #146c43 100%); width: 60px; height: 60px;">
                        <i class="bi bi-person-check-fill text-white fs-3"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- 3. Absent Today -->
        <div class="col-md-4">
            <div class="card-custom p-4 h-100 border-0 shadow-sm rounded-4 position-relative overflow-hidden style-card-hover" style="background: linear-gradient(135deg, #ffffff 0%, #fef2f2 100%); border-left: 5px solid #dc3545 !important;">
                <div class="d-flex align-items-center justify-content-between">
                    <div>
                        <span class="text-uppercase fw-bold text-danger tracking-wider" style="font-size: 0.75rem; letter-spacing: 0.5px;">Absent Today</span>
                        <div class="d-flex align-items-baseline gap-2 mt-2">
                            <h2 class="fw-extrabold text-danger mb-0" style="font-size: 2.25rem; font-weight: 800; color: #b91c1c;"><?php echo number_format($absentTodayCount); ?></h2>
                            <?php if ($totalStudentsCount > 0): ?>
                                <span class="badge bg-danger-subtle text-danger border border-danger-subtle rounded-pill px-2 py-1 fs-7">
                                    <?php echo round(($absentTodayCount / $totalStudentsCount) * 100, 1); ?>%
                                </span>
                            <?php endif; ?>
                        </div>
                        <small class="text-muted d-block mt-1"><i class="bi bi-x-circle-fill me-1 text-danger"></i> Missing Today's Sessions</small>
                    </div>
                    <div class="rounded-4 p-3 d-flex align-items-center justify-content-center shadow-sm" style="background: linear-gradient(135deg, #dc3545 0%, #b02a37 100%); width: 60px; height: 60px;">
                        <i class="bi bi-person-x-fill text-white fs-3"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Filter Controls Card -->
    <?php if (in_array($userRole, ['gfm', 'class_teacher'])): ?>
        <!-- Top Filter Section: Subject -> Experiment -> Fetch -->
        <div class="card-custom p-4 mb-4 no-print border-start border-primary border-4">
            <form method="GET" action="view_attendance.php" class="row g-3 align-items-end">
                <!-- 1. Subject Dropdown (Assigned Subjects Only) -->
                <div class="col-md-5">
                    <label for="gfm_subject_id" class="form-label fw-bold small text-muted">Subject <span class="text-danger">*</span></label>
                    <select name="subject_id" id="gfm_subject_id" class="form-select fw-bold" onchange="updateGfmExperiments()" required>
                        <option value="0">-- Select Subject --</option>
                        <?php foreach ($userAssignedSubjects as $sb): ?>
                            <option value="<?php echo $sb['id']; ?>" <?php echo ($selectedSubjectId == $sb['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($sb['subject_name'] . ' (' . $sb['subject_code'] . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- 2. Experiment Dropdown -->
                <div class="col-md-5">
                    <label for="gfm_practical_id" class="form-label fw-bold small text-muted">Experiment <span class="text-danger">*</span></label>
                    <select name="practical_id" id="gfm_practical_id" class="form-select fw-bold" required>
                        <option value="0">-- Select Experiment --</option>
                        <?php foreach ($experiments as $exp): ?>
                            <option value="<?php echo $exp['id']; ?>" <?php echo ($selectedPracticalId == $exp['id']) ? 'selected' : ''; ?>>
                                Exp #<?php echo htmlspecialchars($exp['experiment_no']); ?>: <?php echo htmlspecialchars($exp['experiment_title']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- 3. Fetch Button -->
                <div class="col-md-2">
                    <button type="submit" name="fetch" value="1" class="btn btn-oxford w-100 fw-bold py-2">
                        <i class="bi bi-funnel-fill me-1"></i> Fetch
                    </button>
                </div>
            </form>
        </div>

        <?php if ($selectedSubjectId > 0 || isset($_GET['fetch'])): ?>
            <!-- Selected Subject & Experiment Details -->
            <div class="card-custom p-3 mb-4 bg-light border border-primary-subtle rounded-3 no-print">
                <div class="row align-items-center">
                    <div class="col-md-6">
                        <h6 class="fw-bold text-dark mb-0">
                            <i class="bi bi-book-fill text-primary me-2"></i> Subject: 
                            <span class="text-primary"><?php echo htmlspecialchars($selectedSubjectObj['subject_name'] ?? 'Selected Subject'); ?> <?php echo !empty($selectedSubjectObj['subject_code']) ? '(' . htmlspecialchars($selectedSubjectObj['subject_code']) . ')' : ''; ?></span>
                        </h6>
                    </div>
                    <div class="col-md-6 text-md-end mt-2 mt-md-0">
                        <h6 class="fw-bold text-dark mb-0">
                            <i class="bi bi-journal-check text-success me-2"></i> Experiment: 
                            <span class="text-success"><?php echo !empty($selectedPracticalTitle) ? htmlspecialchars($selectedPracticalTitle) : 'All Experiments'; ?></span>
                        </h6>
                    </div>
                </div>
            </div>

            <!-- Search Student Search Bar -->
            <div class="card-custom p-3 mb-3 no-print shadow-sm">
                <div class="row align-items-center">
                    <div class="col-md-8">
                        <div class="input-group">
                            <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i> Search Student:</span>
                            <input type="text" id="gfmStudentSearchInput" class="form-control fw-bold" placeholder="Search by Student Name, Roll Number, or PRN..." onkeyup="filterGfmStudentTable(this.value)">
                        </div>
                    </div>
                    <div class="col-md-4 text-md-end mt-2 mt-md-0">
                        <span class="text-muted small">Showing <strong id="gfmVisibleCount"><?php echo count($studentsData); ?></strong> students</span>
                    </div>
                </div>
            </div>

            <!-- Attendance List Table -->
            <div class="card-custom p-4 mb-4">
                <div class="table-responsive">
                    <table class="table table-bordered table-hover align-middle mb-0" id="gfmAttendanceTable">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 70px;" class="text-center">Sr. No.</th>
                                <th style="width: 110px;" class="text-center">Roll No.</th>
                                <th>Student Name</th>
                                <th style="width: 220px;" class="text-center">Attendance (Present/Absent)</th>
                                <th style="width: 140px;" class="text-center">Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($studentsData)): ?>
                                <?php $srNo = 1; foreach ($studentsData as $st): ?>
                                    <?php 
                                        $status = $st['today_status'];
                                        $attDate = $selectedDate;
                                        if (!empty($st['today_logs'][0]['attendance_date'])) {
                                            $attDate = $st['today_logs'][0]['attendance_date'];
                                        } elseif (!empty($st['today_logs'][0]['practical_date'])) {
                                            $attDate = $st['today_logs'][0]['practical_date'];
                                        }
                                    ?>
                                    <tr class="gfm-student-row">
                                        <td class="text-center fw-bold text-muted"><?php echo $srNo++; ?></td>
                                        <td class="text-center"><span class="badge bg-secondary px-2 py-1.5 fs-7"><?php echo htmlspecialchars($st['roll_no']); ?></span></td>
                                        <td>
                                            <strong class="text-dark d-block"><?php echo htmlspecialchars($st['name']); ?></strong>
                                            <small class="text-muted"><?php echo htmlspecialchars($st['prn']); ?></small>
                                        </td>
                                        <td class="text-center">
                                            <?php if ($status === 'Present'): ?>
                                                <span class="badge bg-success px-3 py-2"><i class="bi bi-check-circle-fill me-1"></i> Present</span>
                                            <?php elseif ($status === 'Absent'): ?>
                                                <span class="badge bg-danger px-3 py-2"><i class="bi bi-x-circle-fill me-1"></i> Absent</span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary px-3 py-2"><i class="bi bi-dash-circle me-1"></i> Not Marked</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-center fw-bold text-muted"><?php echo htmlspecialchars($attDate); ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="5" class="text-center py-4 text-muted">
                                        <i class="bi bi-folder-x fs-2 d-block mb-2"></i>
                                        No student attendance records found.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    <?php else: ?>
        <div class="card-custom p-4 mb-4 no-print">
            <form method="GET" action="view_attendance.php" class="row g-3 align-items-end" id="viewAttForm">
                <div class="col-md-2">
                    <label class="form-label fw-bold small text-muted">Academic Year</label>
                    <select name="year_id" id="vatt_year_id" class="form-select">
                        <option value="0" <?php echo ($selectedYearId == 0) ? 'selected' : ''; ?>>All Academic Years</option>
                        <?php foreach ($years as $y): ?>
                            <option value="<?php echo $y['id']; ?>" <?php echo ($selectedYearId == $y['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($y['year_code']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-2">
                    <label class="form-label fw-bold small text-muted">Class</label>
                    <select name="class_code" id="vatt_class_code" class="form-select">
                        <option value="ALL" <?php echo ($selectedClassCode === 'ALL') ? 'selected' : ''; ?>>All Classes</option>
                        <option value="FY" <?php echo ($selectedClassCode === 'FY') ? 'selected' : ''; ?>>FY (First Year)</option>
                        <option value="SY" <?php echo ($selectedClassCode === 'SY') ? 'selected' : ''; ?>>SY (Second Year)</option>
                        <option value="TY" <?php echo ($selectedClassCode === 'TY') ? 'selected' : ''; ?>>TY (Third Year)</option>
                        <option value="BY" <?php echo ($selectedClassCode === 'BY') ? 'selected' : ''; ?>>BY (B.Tech Year)</option>
                    </select>
                </div>

                <div class="col-md-2">
                    <label class="form-label fw-bold small text-muted">Semester</label>
                    <select name="sem_id" id="vatt_sem_id" class="form-select">
                        <option value="0" <?php echo ($selectedSemId == 0) ? 'selected' : ''; ?>>All Semesters</option>
                        <?php foreach ($semesters as $sm): ?>
                            <option value="<?php echo $sm['id']; ?>" <?php echo ($selectedSemId == $sm['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($sm['sem_label']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-2">
                    <label class="form-label fw-bold small text-muted">Division</label>
                    <select name="division" id="vatt_division" class="form-select">
                        <option value="ALL" <?php echo ($selectedDivision === 'ALL' || empty($selectedDivision)) ? 'selected' : ''; ?>>All Divisions</option>
                        <option value="A" <?php echo ($selectedDivision === 'A') ? 'selected' : ''; ?>>Division A</option>
                        <option value="B" <?php echo ($selectedDivision === 'B') ? 'selected' : ''; ?>>Division B</option>
                        <option value="C" <?php echo ($selectedDivision === 'C') ? 'selected' : ''; ?>>Division C</option>
                        <option value="D" <?php echo ($selectedDivision === 'D') ? 'selected' : ''; ?>>Division D</option>
                    </select>
                </div>

                <div class="col-md-2">
                    <label class="form-label fw-bold small text-muted">Subject</label>
                    <select name="subject_id" id="vatt_subject_id" class="form-select fw-bold" onchange="updateViewAttExperiments()">
                        <option value="0" <?php echo ($selectedSubjectId == 0) ? 'selected' : ''; ?>>All Subjects</option>
                        <?php foreach ($subjects as $sb): ?>
                            <option value="<?php echo $sb['id']; ?>" <?php echo ($selectedSubjectId == $sb['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($sb['subject_name'] . ' (' . $sb['subject_code'] . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-2">
                    <label class="form-label fw-bold small text-muted">Experiment</label>
                    <select name="practical_id" id="vatt_practical_id" class="form-select fw-bold">
                        <option value="0" <?php echo ($selectedPracticalId == 0) ? 'selected' : ''; ?>>All Experiments</option>
                        <?php foreach ($experiments as $exp): ?>
                            <option value="<?php echo $exp['id']; ?>" <?php echo ($selectedPracticalId == $exp['id']) ? 'selected' : ''; ?>>
                                Exp #<?php echo htmlspecialchars($exp['experiment_no']); ?>: <?php echo htmlspecialchars($exp['experiment_title']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-12 text-end">
                    <button type="submit" class="btn btn-oxford px-4 fw-bold">
                        <i class="bi bi-funnel-fill me-1"></i> Fetch
                    </button>
                </div>
            </form>

            <!-- Search Bar Row -->
            <div class="row mt-3 pt-3 border-top align-items-center">
                <div class="col-md-9">
                    <form method="GET" action="view_attendance.php" class="d-flex gap-2 align-items-center flex-wrap flex-md-nowrap">
                        <input type="hidden" name="year_id" value="<?php echo $selectedYearId; ?>">
                        <input type="hidden" name="class_code" value="<?php echo htmlspecialchars($selectedClassCode); ?>">
                        <input type="hidden" name="sem_id" value="<?php echo $selectedSemId; ?>">
                        <input type="hidden" name="division" value="<?php echo htmlspecialchars($selectedDivision); ?>">
                        <input type="hidden" name="subject_id" value="<?php echo $selectedSubjectId; ?>">

                        <div class="input-group flex-grow-1">
                            <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
                            <input type="text" name="q" class="form-control" placeholder="Search by Student Name, ZPRN, or Roll No..." value="<?php echo htmlspecialchars($searchQ); ?>" id="viewAttSearchInput" onkeyup="filterViewAttTable()">
                        </div>
                        <button type="submit" class="btn btn-primary px-3 fw-bold">Search</button>
                    </form>
                </div>
                <div class="col-md-3 text-end">
                    <span class="text-muted small">Showing <strong><?php echo count($paginatedStudents); ?></strong> of <strong><?php echo $totalItems; ?></strong> assigned students</span>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <!-- Student Attendance Monitoring Table (For Admin, HOD, Subject Teacher) -->
    <?php if (!in_array($userRole, ['gfm', 'class_teacher'])): ?>
    <div class="card-custom p-4 mb-4">
        <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle mb-0" id="viewAttMonitoringTable">
                <thead class="table-light">
                    <tr>
                        <th style="width: 60px;" class="text-center">#</th>
                        <th style="width: 100px;">Roll No</th>
                        <th style="width: 130px;">ZPRN</th>
                        <th>Student Name</th>
                        <th style="width: 160px;">Parent Mobile</th>
                        <th style="width: 140px;" class="text-center">
                            <?php if (in_array($userRole, ['admin', 'hod'])): ?>
                                Status (P/A)
                            <?php elseif ($userRole === 'class_teacher'): ?>
                                Experiment
                            <?php else: ?>
                                Today's Status
                            <?php endif; ?>
                        </th>
                        <th style="width: 130px;" class="text-center">Overall Att %</th>
                        <?php if ($userRole !== 'class_teacher'): ?>
                            <th style="width: 150px;" class="text-center">Action</th>
                            <?php if (!in_array($userRole, ['admin', 'hod'])): ?>
                                <th style="width: 160px;" class="text-center">Call Log Status</th>
                            <?php endif; ?>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($paginatedStudents)): ?>
                        <?php foreach ($paginatedStudents as $idx => $st): ?>
                            <?php 
                            $rowNum = $offset + $idx + 1;
                            $parentMobile = !empty($st['father_phone']) ? $st['father_phone'] : ($st['phone'] ?? '-');
                            $parentName = !empty($st['father_name']) ? $st['father_name'] : 'Parent';
                            $status = $st['today_status'];
                            $ovPct = $st['overall_stats']['pct'];
                            $isCallCompleted = $st['is_call_completed'];
                            $callLog = $st['call_log'];
                            ?>
                            <tr class="student-table-row">
                                <td class="text-center fw-bold text-muted"><?php echo $rowNum; ?></td>
                                <td><span class="badge bg-secondary"><?php echo htmlspecialchars($st['roll_no']); ?></span></td>
                                <td><span class="badge bg-primary"><?php echo htmlspecialchars($st['prn']); ?></span></td>
                                <td>
                                    <strong class="text-dark d-block"><?php echo htmlspecialchars($st['name']); ?></strong>
                                    <small class="text-muted"><?php echo htmlspecialchars($st['batch_name'] ?? 'Batch C1'); ?> | Division <?php echo htmlspecialchars($st['division'] ?? 'C'); ?></small>
                                </td>
                                <td>
                                    <a href="tel:<?php echo htmlspecialchars($parentMobile); ?>" class="text-decoration-none fw-bold text-dark">
                                        <i class="bi bi-telephone-fill text-success me-1"></i> <?php echo htmlspecialchars($parentMobile); ?>
                                    </a>
                                </td>
                                <td class="text-center">
                                    <?php if (in_array($userRole, ['admin', 'hod'])): ?>
                                        <?php if ($status === 'Present'): ?>
                                            <span class="badge bg-success px-3 py-2 fs-6 fw-bold">P</span>
                                        <?php elseif ($status === 'Absent'): ?>
                                            <span class="badge bg-danger px-3 py-2 fs-6 fw-bold">A</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary px-3 py-2 fs-6 fw-bold">-</span>
                                        <?php endif; ?>
                                    <?php elseif (in_array($userRole, ['gfm', 'class_teacher'])): ?>
                                        <?php if (!empty($selectedPracticalTitle)): ?>
                                            <span class="badge bg-primary px-3 py-2 fs-7" title="<?php echo htmlspecialchars($selectedPracticalTitle); ?>">
                                                Exp #<?php echo htmlspecialchars($selectedPracticalNo); ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary px-3 py-2 fs-7">
                                                Exp #1
                                            </span>
                                        <?php endif; ?>
                                    <?php else: ?>
                                        <?php if ($status === 'Present'): ?>
                                            <span class="badge bg-success px-3 py-2"><i class="bi bi-check-circle-fill me-1"></i> Present</span>
                                        <?php elseif ($status === 'Absent'): ?>
                                            <span class="badge bg-danger px-3 py-2"><i class="bi bi-x-circle-fill me-1"></i> Absent</span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary px-3 py-2"><i class="bi bi-dash-circle me-1"></i> Not Marked</span>
                                        <?php endif; ?>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <?php if ($ovPct >= 75): ?>
                                        <span class="badge bg-success px-3 py-2 fs-7"><?php echo $ovPct; ?>%</span>
                                    <?php elseif ($ovPct >= 50): ?>
                                        <span class="badge bg-warning text-dark px-3 py-2 fs-7"><?php echo $ovPct; ?>%</span>
                                    <?php else: ?>
                                        <span class="badge bg-danger px-3 py-2 fs-7"><?php echo $ovPct; ?>%</span>
                                    <?php endif; ?>
                                </td>
                                <?php if ($userRole !== 'class_teacher'): ?>
                                    <td class="text-center">
                                        <div class="btn-group btn-group-sm" role="group">
                                            <!-- View Action Button -->
                                            <button type="button" class="btn btn-outline-primary" data-bs-toggle="modal" data-bs-target="#viewStudentModal_<?php echo $st['id']; ?>">
                                                <i class="bi bi-eye-fill me-1"></i> View
                                            </button>
                                            <?php if (!in_array($userRole, ['admin', 'hod'])): ?>
                                                <!-- Call Action Button -->
                                                <button type="button" class="btn btn-outline-success" data-bs-toggle="modal" data-bs-target="#callParentModal_<?php echo $st['id']; ?>">
                                                    <i class="bi bi-telephone-outbound-fill me-1"></i> Call
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <?php if (!in_array($userRole, ['admin', 'hod'])): ?>
                                        <td class="text-center">
                                            <?php if ($isCallCompleted): ?>
                                                <span class="badge bg-success px-2 py-2" title="Remarks: <?php echo htmlspecialchars($callLog['remarks'] ?? 'Contacted'); ?>">
                                                    <i class="bi bi-check-all me-1"></i> Parent Contacted
                                                </span>
                                            <?php elseif ($status === 'Absent'): ?>
                                                <span class="badge bg-warning text-dark px-2 py-2">
                                                    <i class="bi bi-clock-history me-1"></i> Pending Call
                                                </span>
                                            <?php else: ?>
                                                <span class="text-muted small">-</span>
                                            <?php endif; ?>
                                        </td>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="<?php echo ($userRole === 'class_teacher') ? '7' : (in_array($userRole, ['admin', 'hod']) ? '8' : '9'); ?>" class="text-center text-muted py-5">
                                <?php if (empty($isFilteredOrSearched)): ?>
                                    <div class="py-3">
                                        <i class="bi bi-search display-4 text-primary d-block mb-3"></i>
                                        <h5 class="fw-bold text-dark mb-1">Search or Select Filters to View Students</h5>
                                        <p class="mb-0 text-muted">Select Academic Year, Class, Division, or enter a student name/PRN/roll no in the search bar above to fetch student records.</p>
                                    </div>
                                <?php else: ?>
                                    No student records found matching your search filters.
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Pagination Controls -->
        <div class="d-flex justify-content-between align-items-center mt-4 pt-3 border-top no-print">
            <span class="text-muted small">Page <strong><?php echo $page; ?></strong> of <strong><?php echo $totalPages; ?></strong> (Total <?php echo $totalItems; ?> Students)</span>
            <ul class="pagination pagination-sm mb-0">
                <li class="page-item <?php echo ($page <= 1) ? 'disabled' : ''; ?>">
                    <a class="page-link" href="?year_id=<?php echo $selectedYearId; ?>&class_code=<?php echo urlencode($selectedClassCode); ?>&sem_id=<?php echo $selectedSemId; ?>&division=<?php echo urlencode($selectedDivision); ?>&date=<?php echo urlencode($selectedDate); ?>&q=<?php echo urlencode($searchQ); ?>&page=<?php echo ($page - 1); ?>"><i class="bi bi-chevron-left"></i> Previous</a>
                </li>
                <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                    <li class="page-item <?php echo ($p == $page) ? 'active' : ''; ?>">
                        <a class="page-link" href="?year_id=<?php echo $selectedYearId; ?>&class_code=<?php echo urlencode($selectedClassCode); ?>&sem_id=<?php echo $selectedSemId; ?>&division=<?php echo urlencode($selectedDivision); ?>&date=<?php echo urlencode($selectedDate); ?>&q=<?php echo urlencode($searchQ); ?>&page=<?php echo $p; ?>"><?php echo $p; ?></a>
                    </li>
                <?php endfor; ?>
                <li class="page-item <?php echo ($page >= $totalPages) ? 'disabled' : ''; ?>">
                    <a class="page-link" href="?year_id=<?php echo $selectedYearId; ?>&class_code=<?php echo urlencode($selectedClassCode); ?>&sem_id=<?php echo $selectedSemId; ?>&division=<?php echo urlencode($selectedDivision); ?>&date=<?php echo urlencode($selectedDate); ?>&q=<?php echo urlencode($searchQ); ?>&page=<?php echo ($page + 1); ?>">Next <i class="bi bi-chevron-right"></i></a>
                </li>
            </ul>
        </div>
    </div>
    <?php endif; ?>
</div>

<!-- MODALS SECTION: View & Call Modals for Paginated Students -->
<?php foreach ($paginatedStudents as $st): ?>
    <?php 
    $stId = $st['id'];
    $parentMobile = !empty($st['father_phone']) ? $st['father_phone'] : ($st['phone'] ?? '-');
    $parentName = !empty($st['father_name']) ? $st['father_name'] : 'Parent';
    $callLog = $st['call_log'];
    ?>

    <!-- 1. VIEW STUDENT ATTENDANCE MODAL -->
    <div class="modal fade" id="viewStudentModal_<?php echo $stId; ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header bg-oxford text-white">
                    <h5 class="modal-title fw-bold">
                        <i class="bi bi-person-lines-fill me-2"></i> Attendance Diagnostics — <?php echo htmlspecialchars($st['name']); ?>
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="studentViewModalBody_<?php echo $stId; ?>">
                    <!-- Student Header Card -->
                    <div class="card-custom p-3 mb-3 bg-light border">
                        <div class="row g-2 small">
                            <div class="col-md-4">
                                <span class="text-muted d-block">Student Name:</span>
                                <strong class="fs-6 text-dark"><?php echo htmlspecialchars($st['name']); ?></strong>
                            </div>
                            <div class="col-md-4">
                                <span class="text-muted d-block">ZPRN:</span>
                                <strong class="fs-6 text-primary"><?php echo htmlspecialchars($st['prn']); ?></strong>
                            </div>
                            <div class="col-md-4">
                                <span class="text-muted d-block">Roll No &amp; Batch:</span>
                                <strong class="fs-6"><?php echo htmlspecialchars($st['roll_no']); ?> (<?php echo htmlspecialchars($st['batch_name'] ?? 'Batch C1'); ?>)</strong>
                            </div>
                        </div>
                    </div>

                    <!-- Today's Subject-Wise Attendance Log -->
                    <h6 class="fw-bold text-primary mb-2"><i class="bi bi-calendar-event me-2"></i> Today's Subject Attendance (<?php echo htmlspecialchars($selectedDate); ?>)</h6>
                    <div class="table-responsive mb-4">
                        <table class="table table-bordered table-sm align-middle text-center mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Subject Code</th>
                                    <th>Subject Title</th>
                                    <th>Exp # &amp; Session</th>
                                    <th>Attendance Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($st['today_logs'])): ?>
                                    <?php foreach ($st['today_logs'] as $tl): ?>
                                        <tr>
                                            <td><span class="badge bg-primary"><?php echo htmlspecialchars($tl['subject_code']); ?></span></td>
                                            <td class="text-start fw-bold"><?php echo htmlspecialchars($tl['subject_name']); ?></td>
                                            <td>Exp <?php echo (int)($tl['experiment_no'] ?? 1); ?></td>
                                            <td>
                                                <?php if ($tl['status'] === 'Present'): ?>
                                                    <span class="badge bg-success"><i class="bi bi-check-circle me-1"></i> Present</span>
                                                <?php else: ?>
                                                    <span class="badge bg-danger"><i class="bi bi-x-circle me-1"></i> Absent</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="4" class="text-muted py-2">No practical attendance session logged for today (<?php echo htmlspecialchars($selectedDate); ?>).</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Overall Attendance Percentage Banner -->
                    <div class="p-3 mb-4 rounded text-white d-flex justify-content-between align-items-center" style="background: linear-gradient(135deg, #002147 0%, #0f2c59 100%);">
                        <div>
                            <h6 class="fw-bold mb-0 text-white"><i class="bi bi-pie-chart-fill me-2 text-warning"></i> OVERALL ATTENDANCE RATE</h6>
                            <small class="text-white-50">Total Sessions Conducted: <?php echo $st['overall_stats']['total']; ?> | Present: <?php echo $st['overall_stats']['present']; ?> | Absent: <?php echo $st['overall_stats']['absent']; ?></small>
                        </div>
                        <div>
                            <span class="fs-3 fw-bold text-warning"><?php echo $st['overall_stats']['pct']; ?>%</span>
                        </div>
                    </div>

                    <!-- Last 7 Days Attendance History -->
                    <h6 class="fw-bold text-primary mb-2"><i class="bi bi-clock-history me-2"></i> Last 7 Days Attendance History</h6>
                    <?php 
                    $histStmt = $pdo->prepare("
                        SELECT a.status, p.practical_date, s.subject_code, s.subject_name, p.experiment_title, p.experiment_no 
                        FROM attendance a 
                        JOIN practicals p ON a.practical_id = p.id 
                        JOIN subjects s ON p.subject_id = s.id 
                        WHERE a.student_id = ? AND p.practical_date >= DATE_SUB(?, INTERVAL 7 DAY)
                        ORDER BY p.practical_date DESC 
                        LIMIT 10
                    ");
                    $histStmt->execute([$stId, $selectedDate]);
                    $histLogs = $histStmt->fetchAll();
                    ?>
                    <div class="table-responsive">
                        <table class="table table-bordered table-sm align-middle text-center mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Date</th>
                                    <th>Subject</th>
                                    <th>Experiment Title</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($histLogs)): ?>
                                    <?php foreach ($histLogs as $hl): ?>
                                        <tr>
                                            <td><small class="text-muted"><?php echo htmlspecialchars($hl['practical_date']); ?></small></td>
                                            <td><span class="badge bg-secondary"><?php echo htmlspecialchars($hl['subject_code']); ?></span></td>
                                            <td class="text-start fw-bold"><?php echo htmlspecialchars($hl['experiment_title']); ?></td>
                                            <td>
                                                <?php if ($hl['status'] === 'Present'): ?>
                                                    <span class="badge bg-success px-2 py-1">Present</span>
                                                <?php else: ?>
                                                    <span class="badge bg-danger px-2 py-1">Absent</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="4" class="text-muted py-2">No attendance records logged in the last 7 days.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer no-print">
                    <button type="button" onclick="printElement('studentViewModalBody_<?php echo $stId; ?>', 'Student_Attendance_Report')" class="btn btn-oxford btn-sm">
                        <i class="bi bi-printer me-1"></i> Print Report
                    </button>
                    <button type="button" onclick="saveReportAsPDF('Student_Attendance_Report_<?php echo htmlspecialchars($st['prn']); ?>', 'studentViewModalBody_<?php echo $stId; ?>')" class="btn btn-outline-danger btn-sm">
                        <i class="bi bi-file-earmark-pdf me-1"></i> Save as PDF
                    </button>
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <!-- 2. CALL PARENT MODAL -->
    <div class="modal fade" id="callParentModal_<?php echo $stId; ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form method="POST" action="view_attendance.php?year_id=<?php echo $selectedYearId; ?>&class_code=<?php echo urlencode($selectedClassCode); ?>&sem_id=<?php echo $selectedSemId; ?>&date=<?php echo urlencode($selectedDate); ?>&q=<?php echo urlencode($searchQ); ?>&page=<?php echo $page; ?>">
                    <input type="hidden" name="action" value="mark_parent_contacted">
                    <input type="hidden" name="student_id" value="<?php echo $stId; ?>">
                    <input type="hidden" name="call_date" value="<?php echo htmlspecialchars($selectedDate); ?>">
                    <input type="hidden" name="parent_name" value="<?php echo htmlspecialchars($parentName); ?>">
                    <input type="hidden" name="parent_phone" value="<?php echo htmlspecialchars($parentMobile); ?>">

                    <div class="modal-header bg-success text-white">
                        <h5 class="modal-title fw-bold">
                            <i class="bi bi-telephone-outbound-fill me-2"></i> Parent Communication — <?php echo htmlspecialchars($st['name']); ?>
                        </h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>

                    <div class="modal-body">
                        <!-- Parent Info Card -->
                        <div class="card-custom p-3 mb-3 bg-light border">
                            <div class="mb-2">
                                <span class="text-muted d-block small">Father / Guardian Name:</span>
                                <strong class="fs-6 text-dark"><?php echo htmlspecialchars($parentName); ?></strong>
                            </div>
                            <div class="mb-2">
                                <span class="text-muted d-block small">Mobile Number:</span>
                                <a href="tel:<?php echo htmlspecialchars($parentMobile); ?>" class="fs-5 fw-bold text-success text-decoration-none">
                                    <i class="bi bi-telephone-fill me-1"></i> <?php echo htmlspecialchars($parentMobile); ?>
                                </a>
                            </div>
                            <div>
                                <span class="text-muted d-block small">Student ZPRN &amp; Roll No:</span>
                                <strong class="text-primary"><?php echo htmlspecialchars($st['prn']); ?></strong> (Roll No: <?php echo htmlspecialchars($st['roll_no']); ?>)
                            </div>
                        </div>

                        <!-- Previous Call Log if exists -->
                        <?php if ($callLog): ?>
                            <div class="alert alert-info py-2 px-3 small mb-3">
                                <i class="bi bi-info-circle-fill me-1"></i> Previously Contacted on <strong><?php echo htmlspecialchars($callLog['call_date']); ?></strong>.
                                <?php if (!empty($callLog['remarks'])): ?>
                                    <br><em>Remarks: <?php echo htmlspecialchars($callLog['remarks']); ?></em>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>

                        <!-- Remarks Text Input -->
                        <div class="mb-3">
                            <label class="form-label fw-bold small text-dark">Call Remarks / Communication Notes (Optional):</label>
                            <textarea name="remarks" class="form-control" rows="3" placeholder="Enter notes (e.g. Informed parent about student absence, parent confirmed medical leave...)"><?php echo htmlspecialchars($callLog['remarks'] ?? ''); ?></textarea>
                        </div>
                    </div>

                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-success btn-md fw-bold px-4">
                            <i class="bi bi-check-circle-fill me-1"></i> Mark Parent Contacted
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
<?php endforeach; ?>

<script>
function filterViewAttTable() {
    const input = document.getElementById("viewAttSearchInput");
    const filter = input.value.toUpperCase();
    const table = document.getElementById("viewAttMonitoringTable");
    const tr = table.getElementsByClassName("student-table-row");

    for (let i = 0; i < tr.length; i++) {
        const text = tr[i].textContent || tr[i].innerText;
        if (text.toUpperCase().indexOf(filter) > -1) {
            tr[i].style.display = "";
        } else {
            tr[i].style.display = "none";
        }
    }
}

<script src="<?php echo BASE_URL; ?>assets/js/faculty_filter_chain.js"></script>
<script>
<?php if (!in_array($userRole, ['admin', 'hod'])): ?>
document.addEventListener('DOMContentLoaded', function() {
    initFacultyFilterChain({
        yearId: 'vatt_year_id',
        classCode: 'vatt_class_code',
        semId: 'vatt_sem_id',
        division: 'vatt_division',
        subjectId: 'vatt_subject_id',
        subjectDisplayId: 'vatt_subject_display',
        batchId: 'vatt_batch_id',
        practicalId: 'vatt_practical_id',
        baseUrl: '<?php echo BASE_URL; ?>'
    });
});
<?php endif; ?>

function updateGfmExperiments(selectedExpId = 0) {
    var subjectSelect = document.getElementById('gfm_subject_id');
    var expSelect = document.getElementById('gfm_practical_id');
    if (!subjectSelect || !expSelect) return;
    
    var subjectId = subjectSelect.value;
    if (!subjectId || subjectId === '0') {
        expSelect.innerHTML = '<option value="0">-- Select Experiment --</option>';
        return;
    }
    
    expSelect.innerHTML = '<option value="0">Loading Experiments...</option>';
    
    fetch('<?php echo BASE_URL; ?>api/get_options.php?action=get_experiments&subject_id=' + subjectId)
        .then(response => response.json())
        .then(data => {
            expSelect.innerHTML = '<option value="0">-- Select Experiment --</option>';
            if (Array.isArray(data) && data.length > 0) {
                data.forEach(exp => {
                    var opt = document.createElement('option');
                    opt.value = exp.id;
                    opt.textContent = 'Exp #' + (exp.experiment_no || exp.no) + ': ' + (exp.experiment_title || exp.title || '');
                    if (selectedExpId > 0 && exp.id == selectedExpId) {
                        opt.selected = true;
                    }
                    expSelect.appendChild(opt);
                });
            }
        })
        .catch(err => {
            console.error('Error loading experiments:', err);
            expSelect.innerHTML = '<option value="0">-- Select Experiment --</option>';
        });
}

document.addEventListener('DOMContentLoaded', function() {
    var subjectSelect = document.getElementById('gfm_subject_id');
    if (subjectSelect) {
        if (subjectSelect.value && subjectSelect.value !== '0') {
            updateGfmExperiments(<?php echo (int)$selectedPracticalId; ?>);
        } else if (subjectSelect.options.length === 2) {
            subjectSelect.selectedIndex = 1;
            updateGfmExperiments(<?php echo (int)$selectedPracticalId; ?>);
        }
    }
});

function filterGfmStudentTable(query) {
    const filter = query.toUpperCase();
    const table = document.getElementById("gfmAttendanceTable");
    if (!table) return;
    const tr = table.getElementsByClassName("gfm-student-row");
    let count = 0;
    for (let i = 0; i < tr.length; i++) {
        const text = tr[i].textContent || tr[i].innerText;
        if (text.toUpperCase().indexOf(filter) > -1) {
            tr[i].style.display = "";
            count++;
        } else {
            tr[i].style.display = "none";
        }
    }
    const countElem = document.getElementById("gfmVisibleCount");
    if (countElem) countElem.textContent = count;
}

function updateViewAttExperiments() {
    var subjectSelect = document.getElementById('vatt_subject_id');
    var expSelect = document.getElementById('vatt_practical_id');
    if (!subjectSelect || !expSelect) return;
    
    var subjectId = subjectSelect.value;
    expSelect.innerHTML = '<option value="0">Loading Experiments...</option>';
    
    fetch('<?php echo BASE_URL; ?>api/get_options.php?action=get_experiments&subject_id=' + subjectId)
        .then(response => response.json())
        .then(data => {
            expSelect.innerHTML = '<option value="0">All Experiments</option>';
            if (Array.isArray(data)) {
                data.forEach(exp => {
                    var opt = document.createElement('option');
                    opt.value = exp.id;
                    opt.textContent = 'Exp #' + (exp.experiment_no || exp.no) + ': ' + (exp.experiment_title || exp.title || '');
                    expSelect.appendChild(opt);
                });
            }
        })
        .catch(err => {
            expSelect.innerHTML = '<option value="0">All Experiments</option>';
        });
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
