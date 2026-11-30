<?php
$pageTitle = "Mark Assessment - Practical Assessment ERP";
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

// Handle Save Assessment POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_assessments'])) {
    $pId = (int)$_POST['practical_id'];
    $bId = (int)$_POST['batch_id'];
    $assessments = $_POST['assessments'] ?? [];

    if ($pId > 0 && !empty($assessments)) {
        try {
            // Fetch attendance status map for backend safety check
            $attCheckStmt = $pdo->prepare("SELECT student_id, status FROM attendance WHERE practical_id = ?");
            $attCheckStmt->execute([$pId]);
            $attCheckMap = $attCheckStmt->fetchAll(PDO::FETCH_KEY_PAIR);

            $stmt = $pdo->prepare("
                INSERT INTO assessments (practical_id, student_id, regularity_marks, conduction_marks, output_marks, viva_marks, total_marks, remarks, assessed_by) 
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?) 
                ON DUPLICATE KEY UPDATE 
                    regularity_marks = VALUES(regularity_marks), 
                    conduction_marks = VALUES(conduction_marks), 
                    output_marks = VALUES(output_marks), 
                    viva_marks = VALUES(viva_marks), 
                    total_marks = VALUES(total_marks), 
                    remarks = VALUES(remarks), 
                    assessed_by = VALUES(assessed_by)
            ");

            foreach ($assessments as $sId => $item) {
                $stAttStatus = $attCheckMap[$sId] ?? 'Present';
                $isAbsent = ($stAttStatus === 'Absent');

                // Absent students automatically receive 0 for regularity, present students receive 5 automatically
                $reg = $isAbsent ? 0 : 5;
                $cond = (int)($item['conduction'] ?? 0);
                $out = (int)($item['output'] ?? 0);
                $viva = (int)($item['viva'] ?? 0);
                $rem = sanitizeInput($item['remarks'] ?? ($isAbsent ? 'Absent' : 'Evaluated'));

                $tot = $reg + $cond + $out + $viva;
                $stmt->execute([$pId, $sId, $reg, $cond, $out, $viva, $tot, $rem, $userId]);
            }

            logAudit('MARK_ASSESSMENT', "Saved assessment marks for Practical ID #{$pId}, Batch ID #{$bId}");
            $message = "Practical assessment scores saved successfully! The report below has been generated and synchronized with the Assessment Report module.";
            $messageType = "success";
        } catch (PDOException $e) {
            $message = "Error saving assessments: " . $e->getMessage();
            $messageType = "danger";
        }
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
$assessmentMap = [];
$attendanceMap = [];
$currentPractical = null;
$currentBatch = null;

if ($practicalId > 0) {
    $pDetails = $pdo->prepare("
        SELECT p.*, s.subject_name, s.subject_code, ay.year_code, sem.sem_label 
        FROM practicals p 
        JOIN subjects s ON p.subject_id = s.id 
        LEFT JOIN academic_years ay ON s.academic_year_id = ay.id 
        LEFT JOIN semesters sem ON s.semester_id = sem.id 
        WHERE p.id = ?
    ");
    $pDetails->execute([$practicalId]);
    $currentPractical = $pDetails->fetch();
}

if ($batchId > 0) {
    $bDetails = $pdo->prepare("SELECT b.*, ay.year_code, sem.sem_label FROM batches b LEFT JOIN academic_years ay ON b.academic_year_id = ay.id LEFT JOIN semesters sem ON b.semester_id = sem.id WHERE b.id = ?");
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
    // Fetch Saved Assessments
    $attStmt = $pdo->prepare("SELECT student_id, regularity_marks, conduction_marks, output_marks, viva_marks, total_marks, remarks FROM assessments WHERE practical_id = ?");
    $attStmt->execute([$practicalId]);
    $rawAss = $attStmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rawAss as $ra) {
        $assessmentMap[$ra['student_id']] = $ra;
    }

    // Fetch Attendance Status for Auto-Regularity Sync
    $attStatusStmt = $pdo->prepare("SELECT student_id, status, attendance_date FROM attendance WHERE practical_id = ?");
    $attStatusStmt->execute([$practicalId]);
    $rawAtt = $attStatusStmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rawAtt as $ra) {
        $attendanceMap[$ra['student_id']] = $ra;
    }
}
?>

<div class="container-fluid p-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold text-primary mb-1"><i class="bi bi-pencil-square me-2"></i> Continuous Assessment</h4>
            <p class="text-muted small mb-0">Select an assigned batch to evaluate student practical experiments</p>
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
                            <a href="mark_assessment.php?batch_id=<?php echo $batch['batch_id']; ?>&subject_id=<?php echo $batch['subject_id']; ?>&year_id=<?php echo $batch['academic_year_id']; ?>&sem_id=<?php echo $batch['semester_id']; ?>" class="text-decoration-none">
                                <div class="stat-card" style="border-left: 4px solid #2563eb;">
                                    <div class="icon-box blue flex-shrink-0">
                                        <i class="bi bi-pencil-square"></i>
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
        <!-- Selected Batch Header & Assessment Workspace -->
        <div class="card-custom p-3 mb-4 bg-light border d-flex justify-content-between align-items-center flex-wrap gap-3">
            <div class="d-flex align-items-center gap-3">
                <a href="mark_assessment.php" class="btn btn-sm btn-outline-primary fw-bold">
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
                <form method="GET" action="mark_assessment.php" class="d-flex gap-2 align-items-center">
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
            <!-- Evaluation Entry Form -->
            <form method="POST" action="mark_assessment.php">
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
                        <div>
                            <input type="text" class="form-control form-control-sm table-search-input" data-table="assessmentTable" placeholder="Search student...">
                        </div>
                    </div>

                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0" id="assessmentTable">
                            <thead class="table-light">
                                <tr>
                                    <th style="width: 70px;">Roll</th>
                                    <th>Student Name</th>
                                    <th>Regularity (5)</th>
                                    <th>Conduction (10)</th>
                                    <th>Output (5)</th>
                                    <th>Understanding (5)</th>
                                    <th>Total (/25)</th>
                                    <th>Remarks</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($studentsList as $st): ?>
                                    <?php 
                                        $stId = $st['id'];
                                        $attRecord = $attendanceMap[$stId] ?? [];
                                        $attStatus = $attRecord['status'] ?? 'Present';
                                        $isAbsent = ($attStatus === 'Absent');
                                        
                                        $rec = $assessmentMap[$stId] ?? [];
                                        // Regularity mark is automatically allocated based on attendance status: 5 if Present, 0 if Absent
                                        $regVal = $isAbsent ? 0 : 5;
                                        $condVal = isset($rec['conduction_marks']) ? (int)$rec['conduction_marks'] : ($isAbsent ? 0 : 10);
                                        $outVal = isset($rec['output_marks']) ? (int)$rec['output_marks'] : ($isAbsent ? 0 : 5);
                                        $vivaVal = isset($rec['viva_marks']) ? (int)$rec['viva_marks'] : ($isAbsent ? 0 : 5);
                                        $totVal = isset($rec['total_marks']) ? (int)$rec['total_marks'] : ($regVal + $condVal + $outVal + $vivaVal);
                                        $remVal = $rec['remarks'] ?? ($isAbsent ? 'Absent' : 'Good Performance');
                                    ?>
                                    <tr class="ass-row <?php echo $isAbsent ? 'table-light' : ''; ?>">
                                        <td><span class="badge bg-secondary"><?php echo htmlspecialchars($st['roll_no']); ?></span></td>
                                        <td>
                                            <strong class="d-block text-dark"><?php echo htmlspecialchars($st['name']); ?></strong>
                                            <small class="text-muted"><?php echo htmlspecialchars($st['prn']); ?></small>
                                        </td>
                                        <td>
                                            <input type="text" class="form-control form-control-sm text-center fw-bold reg-score text-dark bg-white" name="assessments[<?php echo $stId; ?>][regularity]" value="<?php echo $regVal; ?>" readonly style="cursor: default;">
                                        </td>
                                        <td>
                                            <select name="assessments[<?php echo $stId; ?>][conduction]" class="form-select form-select-sm score-input cond-score">
                                                <option value="10" <?php echo ($condVal == 10) ? 'selected' : ''; ?>>Present &amp; Performed (10)</option>
                                                <option value="7" <?php echo ($condVal == 7) ? 'selected' : ''; ?>>Present but Not Performed (7)</option>
                                                <option value="5" <?php echo ($condVal == 5) ? 'selected' : ''; ?>>Absent but Performed Later (5)</option>
                                                <option value="0" <?php echo ($condVal == 0) ? 'selected' : ''; ?>>Absent &amp; Not Performed (0)</option>
                                            </select>
                                        </td>
                                        <td>
                                            <select name="assessments[<?php echo $stId; ?>][output]" class="form-select form-select-sm score-input out-score">
                                                <option value="5" <?php echo ($outVal == 5) ? 'selected' : ''; ?>>Present &amp; Output Obtained (5)</option>
                                                <option value="3" <?php echo ($outVal == 3) ? 'selected' : ''; ?>>Present but Output Not Obtained (3)</option>
                                                <option value="2" <?php echo ($outVal == 2) ? 'selected' : ''; ?>>Absent but Performed Later (2)</option>
                                                <option value="0" <?php echo ($outVal == 0) ? 'selected' : ''; ?>>Absent &amp; Not Performed (0)</option>
                                            </select>
                                        </td>
                                        <td>
                                            <select name="assessments[<?php echo $stId; ?>][viva]" class="form-select form-select-sm score-input viva-score">
                                                <option value="5" <?php echo ($vivaVal == 5) ? 'selected' : ''; ?>>Checked on Same Day (5)</option>
                                                <option value="4" <?php echo ($vivaVal == 4) ? 'selected' : ''; ?>>Checked Within 7 Days (4)</option>
                                                <option value="3" <?php echo ($vivaVal == 3) ? 'selected' : ''; ?>>Checked After 7 Days (3)</option>
                                                <option value="0" <?php echo ($vivaVal == 0) ? 'selected' : ''; ?>>Not Checked / Absent (0)</option>
                                            </select>
                                        </td>
                                        <td>
                                            <span class="fw-bold text-primary total-score-display"><?php echo $totVal; ?> / 25</span>
                                        </td>
                                        <td>
                                            <input type="text" name="assessments[<?php echo $stId; ?>][remarks]" class="form-control form-control-sm" value="<?php echo htmlspecialchars($remVal); ?>" placeholder="Remarks...">
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <div class="mt-4 text-end">
                        <button type="submit" name="save_assessments" value="1" class="btn btn-oxford btn-lg px-4 shadow-sm">
                            <i class="bi bi-save me-1"></i> Save Practical Assessment
                        </button>
                    </div>
                </div>
            </form>

            <!-- Automatically Generated Experiment Assessment Report Card -->
            <div class="card-custom p-4 mb-4 no-print-container">
                <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2 no-print">
                    <h5 class="fw-bold text-primary mb-0">
                        <i class="bi bi-file-earmark-text-fill me-2"></i> Experiment Continuous Assessment Report
                    </h5>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-sm btn-oxford" onclick="printElement('expReportPrintArea', 'Continuous Assessment Report')">
                            <i class="bi bi-printer me-1"></i> Print Report
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-danger" onclick="saveReportAsPDF('Continuous_Assessment_Exp_<?php echo $currentPractical['experiment_no']; ?>')">
                            <i class="bi bi-file-earmark-pdf me-1"></i> Save as PDF
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-success" onclick="exportTableToExcel('expReportTable', 'Continuous_Assessment_Exp_<?php echo $currentPractical['experiment_no']; ?>')">
                            <i class="bi bi-file-earmark-excel me-1"></i> Save as Excel
                        </button>
                    </div>
                </div>

                <!-- Printable Report Header & Layout -->
                <div id="expReportPrintArea" class="bg-white p-4 border rounded">
                    <!-- Institutional Header -->
                    <div class="text-center mb-3 pb-3 border-bottom">
                        <h5 class="fw-bold text-dark mb-1" style="letter-spacing: 0.5px;">ZEAL EDUCATION SOCIETY'S</h5>
                        <h4 class="fw-bold text-primary mb-1">ZEAL COLLEGE OF ENGINEERING AND RESEARCH</h4>
                        <p class="small text-muted mb-2">NARHE | PUNE - 41 | INDIA</p>
                        <div class="d-flex justify-content-between align-items-center text-muted small px-3 py-1 bg-light rounded border">
                            <span><strong>Record No.:</strong> ZCOER-ACAD/R/19A</span>
                            <span><strong>Revision:</strong> 00</span>
                            <span><strong>Date:</strong> 01/04/2021</span>
                        </div>
                    </div>

                    <div class="text-center py-2 mb-3 bg-oxford text-white fw-bold rounded">
                        CONTINUOUS ASSESSMENT REPORT
                    </div>

                    <!-- Metadata Grid -->
                    <div class="row g-2 mb-3 small p-3 bg-light rounded border">
                        <div class="col-md-6"><strong>Department:</strong> Electronics &amp; Computer Engineering</div>
                        <div class="col-md-3"><strong>Semester:</strong> <?php echo htmlspecialchars($currentBatch['sem_label'] ?? 'Sem'); ?></div>
                        <div class="col-md-3"><strong>Academic Year:</strong> <?php echo htmlspecialchars($currentBatch['year_code'] ?? '2026-27'); ?></div>
                        <div class="col-md-4"><strong>Class:</strong> <?php echo htmlspecialchars($currentBatch['class_code'] ?? 'SY BTech'); ?></div>
                        <div class="col-md-2"><strong>Div:</strong> <?php echo htmlspecialchars($currentBatch['division'] ?? 'B'); ?></div>
                        <div class="col-md-6"><strong>Batch:</strong> <?php echo htmlspecialchars($currentBatch['batch_name'] ?? ''); ?></div>
                        <div class="col-md-6"><strong>Course:</strong> <?php echo htmlspecialchars($currentPractical['subject_name'] ?? ''); ?> (<?php echo htmlspecialchars($currentPractical['subject_code'] ?? ''); ?>)</div>
                        <div class="col-md-6"><strong>Experiment:</strong> Exp #<?php echo htmlspecialchars($currentPractical['experiment_no'] ?? ''); ?>: <?php echo htmlspecialchars($currentPractical['experiment_title'] ?? ''); ?></div>
                    </div>

                    <!-- Continuous Assessment Table Format -->
                    <div class="table-responsive">
                        <table class="table table-bordered align-middle text-center mb-0" id="expReportTable">
                            <thead class="table-dark" style="font-size: 0.85rem;">
                                <tr>
                                    <th style="width: 55px;">Sr No</th>
                                    <th style="width: 100px;">Roll No.</th>
                                    <th class="text-start">Name of Student</th>
                                    <th style="width: 65px;">P/A</th>
                                    <th style="width: 105px;">D.C.</th>
                                    <th style="width: 80px;">M.R. (5)</th>
                                    <th style="width: 85px;">M.P. (10)</th>
                                    <th style="width: 90px;">OUTPUT (5)</th>
                                    <th style="width: 75px;">Viva (5)</th>
                                    <th style="width: 75px;">T (25)</th>
                                </tr>
                            </thead>
                            <tbody style="font-size: 0.88rem;">
                                <?php $sr = 1; ?>
                                <?php foreach ($studentsList as $st): ?>
                                    <?php 
                                        $stId = $st['id'];
                                        $attRecord = $attendanceMap[$stId] ?? [];
                                        $attStatus = $attRecord['status'] ?? 'Present';
                                        $attDate = $attRecord['attendance_date'] ?? ($currentPractical['practical_date'] ?? date('Y-m-d'));

                                        $rec = $assessmentMap[$stId] ?? [];
                                        $mr = isset($rec['regularity_marks']) ? (int)$rec['regularity_marks'] : (($attStatus === 'Present') ? 5 : 0);
                                        $mp = isset($rec['conduction_marks']) ? (int)$rec['conduction_marks'] : (($attStatus === 'Present') ? 10 : 0);
                                        $out = isset($rec['output_marks']) ? (int)$rec['output_marks'] : (($attStatus === 'Present') ? 5 : 0);
                                        $viva = isset($rec['viva_marks']) ? (int)$rec['viva_marks'] : (($attStatus === 'Present') ? 5 : 0);
                                        $tot = isset($rec['total_marks']) ? (int)$rec['total_marks'] : ($mr + $mp + $out + $viva);
                                    ?>
                                    <tr>
                                        <td><?php echo $sr++; ?></td>
                                        <td class="fw-bold"><?php echo htmlspecialchars($st['roll_no']); ?></td>
                                        <td class="text-start fw-bold"><?php echo htmlspecialchars($st['name']); ?></td>
                                        <td>
                                            <?php if ($attStatus === 'Present'): ?>
                                                <span class="badge bg-success">P</span>
                                            <?php else: ?>
                                                <span class="badge bg-danger">A</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><small><?php echo htmlspecialchars($attDate); ?></small></td>
                                        <td><?php echo $mr; ?></td>
                                        <td><?php echo $mp; ?></td>
                                        <td><?php echo $out; ?></td>
                                        <td><?php echo $viva; ?></td>
                                        <td class="fw-bold text-primary"><?php echo $tot; ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        <?php else: ?>
            <div class="alert alert-warning p-4 text-center card-custom">
                <i class="bi bi-exclamation-circle fs-3 text-warning mb-2 d-block"></i>
                No students or experiments found for the selected batch.
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<script>
document.querySelectorAll('.ass-row').forEach(row => {
    row.querySelectorAll('select.score-input').forEach(sel => {
        sel.addEventListener('change', () => {
            let reg = parseInt(row.querySelector('.reg-score').value) || 0;
            let cond = parseInt(row.querySelector('.cond-score').value) || 0;
            let out = parseInt(row.querySelector('.out-score').value) || 0;
            let viva = parseInt(row.querySelector('.viva-score').value) || 0;
            let total = reg + cond + out + viva;
            row.querySelector('.total-score-display').textContent = total + ' / 25';
        });
    });
});

function printElement(elemId, title) {
    let content = document.getElementById(elemId).innerHTML;
    let printWin = window.open('', '', 'width=950,height=750');
    printWin.document.write(`
        <html>
        <head>
            <title>${title}</title>
            <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
            <style>body { font-family: sans-serif; padding: 20px; }</style>
        </head>
        <body>
            ${content}
        </body>
        </html>
    `);
    printWin.document.close();
    printWin.focus();
    setTimeout(() => { printWin.print(); printWin.close(); }, 500);
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
