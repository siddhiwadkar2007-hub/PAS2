<?php
$pageTitle = "Mark Attendance - Practical Assessment ERP";
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
checkRole(['faculty', 'gfm', 'class_teacher']);

$pdo = getDBConnection();
$userId = $_SESSION['user_id'];
$userRole = $_SESSION['role_key'] ?? '';
$message = '';
$messageType = '';

$yearId = (int)($_GET['year_id'] ?? $_POST['year_id'] ?? 0);
$semId = (int)($_GET['sem_id'] ?? $_POST['sem_id'] ?? 0);
$subjectId = (int)($_GET['subject_id'] ?? $_POST['subject_id'] ?? 0);
$practicalId = (int)($_GET['practical_id'] ?? $_POST['practical_id'] ?? 0);
$batchId = (int)($_GET['batch_id'] ?? $_POST['batch_id'] ?? 0);

// Fetch faculty assigned batches
$facultyUserBatches = [];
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
$fbStmt->execute([$userId]);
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

// Handle Save Attendance POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_attendance'])) {
    $pId = (int)$_POST['practical_id'];
    $bId = (int)$_POST['batch_id'];
    $attData = $_POST['attendance'] ?? [];
    $attDate = $_POST['attendance_date'] ?? date('Y-m-d');

    if ($pId > 0 && !empty($attData)) {
        try {
            $stmt = $pdo->prepare("
                INSERT INTO attendance (practical_id, student_id, status, attendance_date, marked_by) 
                VALUES (?, ?, ?, ?, ?) 
                ON DUPLICATE KEY UPDATE status = VALUES(status), attendance_date = VALUES(attendance_date), marked_by = VALUES(marked_by)
            ");

            $assStmt = $pdo->prepare("
                INSERT INTO assessments (practical_id, student_id, regularity_marks, conduction_marks, output_marks, viva_marks, total_marks, remarks, assessed_by) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?) 
                ON DUPLICATE KEY UPDATE 
                    regularity_marks = VALUES(regularity_marks),
                    total_marks = VALUES(regularity_marks) + conduction_marks + output_marks + viva_marks,
                    assessed_by = VALUES(assessed_by)
            ");

            foreach ($attData as $sId => $status) {
                $stmt->execute([$pId, $sId, $status, $attDate, $userId]);

                $regMarks = ($status === 'Present') ? 5 : 0;
                $defaultCond = ($status === 'Present') ? 10 : 0;
                $defaultOut = ($status === 'Present') ? 5 : 0;
                $defaultViva = ($status === 'Present') ? 5 : 0;
                $defaultTotal = $regMarks + $defaultCond + $defaultOut + $defaultViva;
                $defaultRemarks = ($status === 'Present') ? 'Good Performance' : 'Absent';

                $assStmt->execute([$pId, $sId, $regMarks, $defaultCond, $defaultOut, $defaultViva, $defaultTotal, $defaultRemarks, $userId]);
            }

            // Automatically notify parents of absent students via Google SMTP and Dashboard Notifications
            require_once __DIR__ . '/../../includes/smtp_mailer.php';
            processAbsenceNotifications($pdo, $pId, $attData, $attDate, $userId);

            logAudit('MARK_ATTENDANCE', "Saved attendance for Practical ID #{$pId}, Batch ID #{$bId}");
            $message = "Attendance recorded successfully for " . count($attData) . " students!";
            $messageType = "success";
        } catch (PDOException $e) {
            $message = "Error saving attendance: " . $e->getMessage();
            $messageType = "danger";
        }
    } else {
        $message = "Please select students to save attendance.";
        $messageType = "warning";
    }
}

// Fetch practicals if subject_id is set
$practicals = [];
if ($subjectId > 0) {
    $pracStmt = $pdo->prepare("SELECT * FROM practicals WHERE subject_id = ? ORDER BY experiment_no ASC");
    $pracStmt->execute([$subjectId]);
    $practicals = $pracStmt->fetchAll();
}

if ($batchId > 0 && $practicalId <= 0 && !empty($practicals)) {
    $practicalId = (int)$practicals[0]['id'];
}

$studentsList = [];
$attendanceMap = [];
$currentPractical = null;
$currentBatch = null;

if ($practicalId > 0) {
    $pDetails = $pdo->prepare("SELECT p.*, s.subject_name, s.subject_code FROM practicals p JOIN subjects s ON p.subject_id = s.id WHERE p.id = ?");
    $pDetails->execute([$practicalId]);
    $currentPractical = $pDetails->fetch();
}

if ($batchId > 0) {
    $bDetails = $pdo->prepare("SELECT * FROM batches WHERE id = ?");
    $bDetails->execute([$batchId]);
    $currentBatch = $bDetails->fetch();

    if ($currentBatch) {
        $bName = $currentBatch['batch_name'];
        $bDiv = $currentBatch['division'];
        $bClass = $currentBatch['class_code'];

        $matchingBatchIds = $pdo->prepare("SELECT id FROM batches WHERE batch_name = ? AND (division = ? OR division = '' OR division IS NULL)");
        $matchingBatchIds->execute([$bName, $bDiv]);
        $bIds = $matchingBatchIds->fetchAll(PDO::FETCH_COLUMN);
        if (empty($bIds)) {
            $bIds = [$batchId];
        }
        $inClause = implode(',', array_map('intval', $bIds));

        $stSql = "SELECT s.* FROM students s WHERE (s.batch_id IN ($inClause) OR s.batch_id = ?)";
        $params = [$batchId];

        if (!empty($bDiv) && $bDiv !== 'ALL') {
            $stSql .= " AND (s.division = ? OR s.division IS NULL OR s.division = '')";
            $params[] = $bDiv;
        }
        if (!empty($bClass) && $bClass !== 'ALL') {
            $stSql .= " AND (s.year_code = ? OR s.year_code IS NULL OR s.year_code = '')";
            $params[] = $bClass;
        }
        $stSql .= " ORDER BY CAST(s.roll_no AS UNSIGNED) ASC, s.roll_no ASC";

        $stStmt = $pdo->prepare($stSql);
        $stStmt->execute($params);
        $studentsList = $stStmt->fetchAll();
    }
}

if ($practicalId > 0) {
    $attStmt = $pdo->prepare("SELECT student_id, status FROM attendance WHERE practical_id = ?");
    $attStmt->execute([$practicalId]);
    $attendanceMap = $attStmt->fetchAll(PDO::FETCH_KEY_PAIR);
}
?>

<div class="container-fluid p-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold text-primary mb-1"><i class="bi bi-calendar-check me-2"></i> Mark Attendance</h4>
            <p class="text-muted small mb-0">Select an assigned batch to record practical attendance</p>
        </div>
    </div>

    <?php if (!empty($message)): ?>
        <div class="alert alert-<?php echo $messageType; ?> alert-dismissible fade show" role="alert">
            <i class="bi bi-info-circle-fill me-2"></i> <?php echo htmlspecialchars($message); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <?php if ($batchId <= 0): ?>
        <!-- Assigned Batch Cards Grid Selection View -->
        <div class="card-custom p-4 mb-4" style="border-radius: 16px; background: var(--card-bg);">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="fw-bold text-primary mb-0">
                    <i class="bi bi-layers-fill me-2"></i> Select Assigned Batch
                </h5>
                <span class="badge bg-primary px-3 py-2 fs-7"><?php echo count($facultyUserBatches); ?> Active Batches</span>
            </div>

            <?php if (!empty($facultyUserBatches)): ?>
                <div class="row g-3">
                    <?php foreach ($facultyUserBatches as $batch): ?>
                        <div class="col-12 col-md-6 col-xl-4">
                            <a href="mark_attendance.php?batch_id=<?php echo $batch['batch_id']; ?>&subject_id=<?php echo $batch['subject_id']; ?>&year_id=<?php echo $batch['academic_year_id']; ?>&sem_id=<?php echo $batch['semester_id']; ?>" class="text-decoration-none">
                                <div class="stat-card" style="border-left: 4px solid #2563eb;">
                                    <div class="icon-box blue flex-shrink-0">
                                        <i class="bi bi-calendar-check-fill"></i>
                                    </div>
                                    <div class="stat-info w-100 min-w-0" style="display: flex; flex-direction: column;">
                                        <div class="d-flex justify-content-between align-items-center mb-1">
                                            <h3 class="fs-5 fw-bold text-dark mb-0">
                                                <?php echo htmlspecialchars($batch['batch_name']); ?>
                                            </h3>
                                            <span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-0.5 rounded-pill" style="font-size: 0.72rem;">
                                                <i class="bi bi-check-circle-fill me-1"></i>Active
                                            </span>
                                        </div>
                                        <div class="fw-semibold text-primary mb-1 text-truncate" style="font-size: 0.88rem;" title="<?php echo htmlspecialchars($batch['subject_name']); ?>">
                                            <?php echo htmlspecialchars($batch['subject_name']); ?>
                                            <span class="badge bg-secondary-subtle text-secondary font-monospace ms-1" style="font-size: 0.7rem;">
                                                <?php echo htmlspecialchars($batch['subject_code']); ?>
                                            </span>
                                        </div>
                                        <div class="d-flex flex-wrap gap-2 text-muted mb-2" style="font-size: 0.78rem;">
                                            <span><strong>AY:</strong> <?php echo htmlspecialchars($batch['year_code']); ?></span>
                                            <span>•</span>
                                            <span><strong>Class:</strong> <?php echo htmlspecialchars($batch['class_code']); ?></span>
                                            <span>•</span>
                                            <span><strong>Sem:</strong> <?php echo htmlspecialchars($batch['sem_label']); ?></span>
                                            <span>•</span>
                                            <span><strong>Div:</strong> <?php echo htmlspecialchars($batch['division']); ?></span>
                                        </div>
                                        <div class="pt-1.5 border-top d-flex justify-content-between align-items-center" style="font-size: 0.78rem;">
                                            <span class="text-secondary fw-semibold">Total Students</span>
                                            <span class="badge bg-primary text-white rounded-pill px-2.5 py-1">
                                                <i class="bi bi-people me-1"></i><?php echo (int)$batch['total_students']; ?> Students
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </a>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="text-center py-4 text-muted">
                    <i class="bi bi-folder-x fs-2 d-block mb-2"></i>
                    No assigned batches found.
                </div>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <!-- Selected Batch Header & Attendance Grid Workspace -->
        <div class="card-custom p-3 mb-4 bg-light border d-flex justify-content-between align-items-center flex-wrap gap-3">
            <div class="d-flex align-items-center gap-3">
                <a href="mark_attendance.php" class="btn btn-sm btn-outline-primary fw-bold">
                    <i class="bi bi-arrow-left me-1"></i> Change Batch
                </a>
                <div>
                    <h6 class="fw-bold text-dark mb-0">
                        Selected Batch: <span class="text-primary"><?php echo htmlspecialchars($currentBatch['batch_name'] ?? ''); ?></span>
                        <span class="badge bg-secondary ms-2"><?php echo htmlspecialchars($currentBatch['division'] ?? ''); ?></span>
                    </h6>
                    <small class="text-muted">
                        Subject: <strong><?php echo htmlspecialchars($currentPractical['subject_name'] ?? ''); ?></strong>
                    </small>
                </div>
            </div>
            <?php if (!empty($practicals)): ?>
                <form method="GET" action="mark_attendance.php" class="d-flex gap-2 align-items-center">
                    <input type="hidden" name="batch_id" value="<?php echo $batchId; ?>">
                    <input type="hidden" name="subject_id" value="<?php echo $subjectId; ?>">
                    <label for="practical_id" class="form-label mb-0 fw-bold small text-nowrap">Experiment:</label>
                    <select name="practical_id" id="practical_id" class="form-select form-select-sm" onchange="this.form.submit()">
                        <?php foreach ($practicals as $pr): ?>
                            <option value="<?php echo $pr['id']; ?>" <?php echo ($practicalId == $pr['id']) ? 'selected' : ''; ?>>
                                Exp #<?php echo $pr['experiment_no']; ?>: <?php echo htmlspecialchars($pr['experiment_title']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </form>
            <?php endif; ?>
        </div>

        <?php if ($currentPractical && $currentBatch && !empty($studentsList)): ?>
            <form method="POST" action="mark_attendance.php">
                <input type="hidden" name="subject_id" value="<?php echo $subjectId; ?>">
                <input type="hidden" name="practical_id" value="<?php echo $currentPractical['id']; ?>">
                <input type="hidden" name="batch_id" value="<?php echo $currentBatch['id']; ?>">

                <div class="card-custom p-4 mb-4">
                    <div class="d-flex justify-content-between align-items-center mb-3 pb-3 border-bottom flex-wrap gap-2">
                        <div>
                            <h5 class="fw-bold text-primary mb-1">
                                Exp #<?php echo $currentPractical['experiment_no']; ?>: <?php echo htmlspecialchars($currentPractical['experiment_title']); ?>
                            </h5>
                            <small class="text-muted">Subject: <strong><?php echo htmlspecialchars($currentPractical['subject_name']); ?></strong> | Batch: <strong><?php echo htmlspecialchars($currentBatch['batch_name']); ?></strong></small>
                        </div>
                        <div class="d-flex gap-2 align-items-center flex-wrap">
                            <button type="button" class="btn btn-sm btn-success fw-bold shadow-sm px-3" onclick="markAllPresent()">
                                <i class="bi bi-check-all me-1 fs-6"></i> Mark All Present
                            </button>
                            <div>
                                <input type="text" class="form-control form-control-sm table-search-input" data-table="attendanceGrid" placeholder="Search student..." style="width: 160px;">
                            </div>
                            <div>
                                <input type="date" name="attendance_date" class="form-control form-control-sm" value="<?php echo $currentPractical['practical_date']; ?>" required style="width: 140px;">
                            </div>
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0" id="attendanceGrid">
                            <thead class="table-light">
                                <tr>
                                    <th style="width: 90px;">Roll No</th>
                                    <th>ZPRN</th>
                                    <th>Student Name</th>
                                    <th>Batch</th>
                                    <th class="text-center" style="width: 220px;">Attendance Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($studentsList as $st): ?>
                                    <?php 
                                        $stId = $st['id'];
                                        $status = $attendanceMap[$stId] ?? 'Present';
                                    ?>
                                    <tr class="attendance-row-item" data-student-id="<?php echo $stId; ?>">
                                        <td><span class="badge bg-secondary"><?php echo htmlspecialchars($st['roll_no']); ?></span></td>
                                        <td class="fw-bold text-primary"><?php echo htmlspecialchars($st['prn']); ?></td>
                                        <td class="fw-bold"><?php echo htmlspecialchars($st['name']); ?></td>
                                        <td><span class="badge bg-info text-dark"><?php echo htmlspecialchars($currentBatch['batch_name']); ?></span></td>
                                        <td class="text-center">
                                            <div class="btn-group btn-group-sm w-100" role="group">
                                                <button type="button" 
                                                        id="btn_present_<?php echo $stId; ?>"
                                                        class="btn btn-sm <?php echo ($status === 'Present') ? 'btn-success text-white fw-bold shadow-sm' : 'btn-outline-success'; ?>" 
                                                        onclick="setStudentStatus(<?php echo $stId; ?>, 'Present')">
                                                    <i class="bi bi-check-circle-fill me-1"></i> Present
                                                </button>
                                                <button type="button" 
                                                        id="btn_absent_<?php echo $stId; ?>"
                                                        class="btn btn-sm <?php echo ($status === 'Absent') ? 'btn-danger text-white fw-bold shadow-sm' : 'btn-outline-danger'; ?>" 
                                                        onclick="setStudentStatus(<?php echo $stId; ?>, 'Absent')">
                                                    <i class="bi bi-x-circle-fill me-1"></i> Absent
                                                </button>
                                            </div>
                                            <input type="hidden" name="attendance[<?php echo $stId; ?>]" id="attendance_input_<?php echo $stId; ?>" value="<?php echo $status; ?>">
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="mt-4 text-end">
                        <button type="submit" name="save_attendance" value="1" class="btn btn-oxford btn-lg px-4">
                            <i class="bi bi-save me-1"></i> Save Session Attendance
                        </button>
                    </div>
                </div>
            </form>
        <?php else: ?>
            <div class="alert alert-warning p-4 text-center card-custom">
                <i class="bi bi-exclamation-circle fs-3 text-warning mb-2 d-block"></i>
                No students or experiments found for the selected batch.
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<script>
function setStudentStatus(stId, status) {
    let input = document.getElementById('attendance_input_' + stId);
    let btnPresent = document.getElementById('btn_present_' + stId);
    let btnAbsent = document.getElementById('btn_absent_' + stId);

    if (input) input.value = status;

    if (status === 'Present') {
        if (btnPresent) btnPresent.className = 'btn btn-sm btn-success text-white fw-bold shadow-sm';
        if (btnAbsent) btnAbsent.className = 'btn btn-sm btn-outline-danger';
    } else {
        if (btnPresent) btnPresent.className = 'btn btn-sm btn-outline-success';
        if (btnAbsent) btnAbsent.className = 'btn btn-sm btn-danger text-white fw-bold shadow-sm';
    }
}

function markAllPresent() {
    document.querySelectorAll('.attendance-row-item').forEach(row => {
        let stId = row.getAttribute('data-student-id');
        if (stId) {
            setStudentStatus(stId, 'Present');
        }
    });
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
