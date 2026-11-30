<?php
$pageTitle = "Assessment Reports - Practical Assessment ERP";
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
checkAuth();

$pdo = getDBConnection();

$yearId = (int)($_GET['year_id'] ?? 0);
$semId = (int)($_GET['sem_id'] ?? 0);
$subjectId = (int)($_GET['subject_id'] ?? 0);
$batchId = (int)($_GET['batch_id'] ?? 0);
$selectedPracId = (int)($_GET['practical_id'] ?? 0);

$userRole = $_SESSION['role_key'] ?? '';
$currentUserId = $_SESSION['user_id'] ?? 0;

if (in_array($userRole, ['student', 'parent']) && !isAssessmentVisibilityEnabled()) {
    echo '<div class="container-fluid p-4"><div class="alert alert-warning p-4 shadow-sm text-center card-custom"><i class="bi bi-lock-fill fs-1 text-warning d-block mb-2"></i><h4 class="fw-bold">Assessment &amp; Marksheet Access Disabled</h4><p class="mb-0 text-dark">Assessment and Marksheet access has not been enabled by the Admin/HOD.</p></div></div>';
    require_once __DIR__ . '/../../includes/footer.php';
    exit();
}

if (in_array($userRole, ['student', 'parent'])) {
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
        $studentId = (int)($student['id'] ?? 0);
    } else {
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
    $selectedExpId = (int)($_GET['experiment_id'] ?? 0);

    $pracStmt = $pdo->query("SELECT id, subject_id, experiment_no, experiment_title FROM practicals ORDER BY experiment_no ASC");
    $allPracticals = $pracStmt->fetchAll(PDO::FETCH_ASSOC);

    $practicalsBySubject = [];
    foreach ($allPracticals as $pr) {
        $practicalsBySubject[$pr['subject_id']][] = $pr;
    }

    $expAssRecords = [];
    if ($studentId > 0 && $selectedSubjectId > 0) {
        $assQuery = "
            SELECT 
                a.id AS assessment_id,
                a.regularity_marks,
                a.conduction_marks,
                a.output_marks,
                a.viva_marks,
                a.total_marks,
                a.remarks,
                p.id AS practical_id,
                p.experiment_no,
                p.experiment_title,
                p.practical_date,
                s.subject_code,
                s.subject_name
            FROM practicals p
            JOIN subjects s ON p.subject_id = s.id
            LEFT JOIN assessments a ON a.practical_id = p.id AND a.student_id = ?
            WHERE p.subject_id = ?
        ";
        $params = [$studentId, $selectedSubjectId];

        if ($selectedExpId > 0) {
            $assQuery .= " AND p.id = ?";
            $params[] = $selectedExpId;
        }

        $assQuery .= " ORDER BY p.experiment_no ASC";
        $assStmt = $pdo->prepare($assQuery);
        $assStmt->execute($params);
        $expAssRecords = $assStmt->fetchAll(PDO::FETCH_ASSOC);
    }
    ?>
    <div class="container-fluid p-4">
        <!-- Header Banner -->
        <div class="card-custom p-4 mb-4 text-white" style="background: linear-gradient(135deg, #002147 0%, #0f2c59 100%);">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
                <div>
                    <h3 class="fw-bold mb-1"><i class="bi bi-file-earmark-bar-graph me-2"></i> Assessment Report</h3>
                    <p class="mb-0 text-white-50 fs-6">
                        Student: <strong><?php echo htmlspecialchars($student['name'] ?? '-'); ?></strong> | ZPRN: <strong><?php echo htmlspecialchars($student['prn'] ?? '-'); ?></strong> | Roll No: <strong><?php echo htmlspecialchars($student['roll_no'] ?? '-'); ?></strong> | Batch: <strong><?php echo htmlspecialchars($student['batch_name'] ?? '-'); ?></strong>
                    </p>
                </div>
                <?php if (!empty($expAssRecords)): ?>
                    <div class="d-flex gap-2 no-print">
                        <button type="button" onclick="window.print()" class="btn btn-light text-primary fw-bold shadow-sm">
                            <i class="bi bi-printer me-1"></i> Print Report
                        </button>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Subject & Experiment Selection Filter Card -->
        <div class="card-custom p-4 mb-4 shadow-sm border-start border-primary border-4 no-print">
            <form method="GET" action="" class="row g-3 align-items-end" id="studentAssForm">
                <div class="col-md-5">
                    <label for="student_subject_id" class="form-label fw-bold text-dark mb-1">
                        <i class="bi bi-journal-bookmark me-1 text-primary"></i> Select Subject
                    </label>
                    <select name="subject_id" id="student_subject_id" class="form-select form-select-md shadow-sm border-primary" onchange="updateExpDropdown()" required>
                        <?php foreach ($studentSubjects as $sub): ?>
                            <option value="<?php echo $sub['id']; ?>" <?php echo ($selectedSubjectId == $sub['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($sub['subject_code'] . ' - ' . $sub['subject_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-5">
                    <label for="student_exp_id" class="form-label fw-bold text-dark mb-1">
                        <i class="bi bi-list-task me-1 text-primary"></i> Select Experiment
                    </label>
                    <select name="experiment_id" id="student_exp_id" class="form-select form-select-md shadow-sm border-primary">
                        <option value="0">-- All Experiments --</option>
                        <?php 
                        $currentExps = $practicalsBySubject[$selectedSubjectId] ?? [];
                        foreach ($currentExps as $eItem): ?>
                            <option value="<?php echo $eItem['id']; ?>" <?php echo ($selectedExpId == $eItem['id']) ? 'selected' : ''; ?>>
                                Exp #<?php echo $eItem['experiment_no']; ?>: <?php echo htmlspecialchars($eItem['experiment_title']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary btn-md w-100 fw-bold shadow-sm">
                        <i class="bi bi-search me-1"></i> Fetch
                    </button>
                </div>
            </form>
        </div>

        <!-- Assessment Report Table -->
        <div class="card-custom p-4 mb-4 shadow-sm">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="fw-bold text-primary mb-0"><i class="bi bi-award me-2"></i> Practical Experiment Assessment Marks</h5>
                <div class="d-flex align-items-center gap-2">
                    <span class="badge bg-primary rounded-pill px-3 py-1.5 fs-8"><?php echo count($expAssRecords); ?> Experiments</span>
                    <?php if (!empty($expAssRecords)): ?>
                        <button type="button" onclick="window.print()" class="btn btn-outline-primary btn-sm fw-bold no-print shadow-sm">
                            <i class="bi bi-printer me-1"></i> Print Report
                        </button>
                    <?php endif; ?>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-bordered table-hover align-middle text-center mb-0" id="studentAssReportTable">
                    <thead class="table-light text-uppercase fw-bold" style="font-size: 0.82rem;">
                        <tr>
                            <th style="width: 60px;">Sr. No.</th>
                            <th class="text-start">Experiment Name</th>
                            <th style="width: 140px;">Date of Experiment</th>
                            <th style="width: 100px;">Regularity</th>
                            <th style="width: 140px;">Practical Conduction</th>
                            <th style="width: 100px;">Output</th>
                            <th style="width: 100px;">Viva</th>
                            <th style="width: 120px;">Total Marks</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($expAssRecords)): ?>
                            <?php $srNo = 1; foreach ($expAssRecords as $row): 
                                $expName = "Exp #" . htmlspecialchars($row['experiment_no']) . ": " . htmlspecialchars($row['experiment_title']);
                                $expDate = !empty($row['practical_date']) ? date('d-m-Y', strtotime($row['practical_date'])) : '-';
                                $hasScore = isset($row['assessment_id']) && $row['assessment_id'] > 0;
                            ?>
                                <tr>
                                    <td class="font-monospace fw-bold"><?php echo $srNo++; ?></td>
                                    <td class="text-start fw-bold text-dark"><?php echo $expName; ?></td>
                                    <td><?php echo $expDate; ?></td>
                                    <td><?php echo $hasScore ? (int)$row['regularity_marks'] : '-'; ?></td>
                                    <td><?php echo $hasScore ? (int)$row['conduction_marks'] : '-'; ?></td>
                                    <td><?php echo $hasScore ? (int)$row['output_marks'] : '-'; ?></td>
                                    <td><?php echo $hasScore ? (int)$row['viva_marks'] : '-'; ?></td>
                                    <td>
                                        <?php if ($hasScore): ?>
                                            <strong class="text-primary fs-7"><?php echo (int)$row['total_marks']; ?> / 25</strong>
                                        <?php else: ?>
                                            <span class="badge bg-secondary-subtle text-muted border px-2 py-1">Pending</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="8" class="text-center text-muted py-4">No experiment assessment records found for the selected filter.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <script>
    const practicalsMap = <?php echo json_encode($practicalsBySubject); ?>;
    function updateExpDropdown() {
        const subId = document.getElementById('student_subject_id').value;
        const expSelect = document.getElementById('student_exp_id');
        expSelect.innerHTML = '<option value="0">-- All Experiments --</option>';
        if (practicalsMap[subId]) {
            practicalsMap[subId].forEach(function(exp) {
                const opt = document.createElement('option');
                opt.value = exp.id;
                opt.textContent = 'Exp #' + exp.experiment_no + ': ' + exp.experiment_title;
                expSelect.appendChild(opt);
            });
        }
    }
    </script>
    <?php
    require_once __DIR__ . '/../../includes/footer.php';
    return;
}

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
    $bDetails = $pdo->prepare("
        SELECT b.*, s.id AS subject_id, s.subject_name, s.subject_code, ay.year_code, sem.sem_label 
        FROM batches b 
        JOIN subjects s ON b.subject_id = s.id 
        LEFT JOIN academic_years ay ON b.academic_year_id = ay.id 
        LEFT JOIN semesters sem ON b.semester_id = sem.id 
        WHERE b.id = ?
    ");
    $bDetails->execute([$batchId]);
    $currentBatch = $bDetails->fetch();
    if ($currentBatch && $subjectId <= 0) {
        $subjectId = (int)$currentBatch['subject_id'];
    }
}

$practicalsList = [];
if ($subjectId > 0) {
    $pracStmt = $pdo->prepare("SELECT * FROM practicals WHERE subject_id = ? ORDER BY experiment_no ASC");
    $pracStmt->execute([$subjectId]);
    $practicalsList = $pracStmt->fetchAll();
    if ($selectedPracId <= 0 && !empty($practicalsList)) {
        $selectedPracId = (int)$practicalsList[0]['id'];
    }
}

$joinClause = ($subjectId > 0)
    ? "JOIN assessments ass ON s.id = ass.student_id JOIN practicals p ON ass.practical_id = p.id"
    : "LEFT JOIN assessments ass ON s.id = ass.student_id LEFT JOIN practicals p ON ass.practical_id = p.id";

$query = "
    SELECT s.id AS student_id, s.roll_no, s.prn, s.name, b.batch_name,
           COUNT(ass.id) AS total_evaluations,
           AVG(ass.total_marks) AS avg_assessment_score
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
} elseif ($userRole === 'parent') {
    $query .= " AND s.id IN (SELECT student_id FROM parents WHERE user_id = ?)";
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
$rows = $stmt->fetchAll();

// Fetch detailed experiment-wise assessment scores per student for modal view
$detailedQuery = "
    SELECT ass.student_id, p.experiment_no, p.experiment_title, p.practical_date, s.subject_name,
           ass.regularity_marks, ass.conduction_marks, ass.output_marks, ass.viva_marks, ass.total_marks, ass.remarks
    FROM assessments ass
    JOIN practicals p ON ass.practical_id = p.id
    JOIN subjects s ON p.subject_id = s.id
    WHERE 1=1
";
if ($userRole === 'student') {
    $detailedQuery .= " AND ass.student_id = (SELECT id FROM students WHERE user_id = " . (int)$currentUserId . ")";
} elseif ($userRole === 'parent') {
    $detailedQuery .= " AND ass.student_id IN (SELECT student_id FROM parents WHERE user_id = " . (int)$currentUserId . ")";
}
if ($subjectId > 0) {
    $detailedQuery .= " AND p.subject_id = " . (int)$subjectId;
}
$detailedQuery .= " ORDER BY p.experiment_no ASC";

$studentAssRaw = $pdo->query($detailedQuery)->fetchAll();
$studentAssMap = [];
foreach ($studentAssRaw as $d) {
    $studentAssMap[$d['student_id']][] = $d;
}

// Fetch Experiment Continuous Assessment details for the selected experiment
$selectedPractical = null;
$experimentStudents = [];
$expAssMap = [];
$expAttMap = [];

if ($selectedPracId > 0 && $currentBatch) {
    $pStmt = $pdo->prepare("SELECT p.*, s.subject_name, s.subject_code FROM practicals p JOIN subjects s ON p.subject_id = s.id WHERE p.id = ?");
    $pStmt->execute([$selectedPracId]);
    $selectedPractical = $pStmt->fetch();

    $bName = $currentBatch['batch_name'];
    $bDiv = $currentBatch['division'];
    $bClass = $currentBatch['class_code'];

    $stSql = "SELECT s.* FROM students s WHERE (s.batch_id = ? OR s.batch_id IN (SELECT id FROM batches WHERE batch_name = ?)) ORDER BY CAST(s.roll_no AS UNSIGNED) ASC, s.roll_no ASC";
    $stStmt = $pdo->prepare($stSql);
    $stStmt->execute([$batchId, $bName]);
    $experimentStudents = $stStmt->fetchAll();

    $eAssStmt = $pdo->prepare("SELECT * FROM assessments WHERE practical_id = ?");
    $eAssStmt->execute([$selectedPracId]);
    foreach ($eAssStmt->fetchAll() as $ea) {
        $expAssMap[$ea['student_id']] = $ea;
    }

    $eAttStmt = $pdo->prepare("SELECT * FROM attendance WHERE practical_id = ?");
    $eAttStmt->execute([$selectedPracId]);
    foreach ($eAttStmt->fetchAll() as $eat) {
        $expAttMap[$eat['student_id']] = $eat;
    }
}
// Admin specific filter data & student query
$classCode = sanitizeInput($_GET['class_code'] ?? 'FY');
$division = sanitizeInput($_GET['division'] ?? 'C');
$adminYears = [];
$adminSemesters = [];
$adminSubjects = [];

if (in_array($userRole, ['admin', 'hod', 'gfm', 'class_teacher'])) {
    $adminYears = $pdo->query("SELECT * FROM academic_years ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
    $adminSemesters = $pdo->query("SELECT * FROM semesters ORDER BY sem_number ASC")->fetchAll(PDO::FETCH_ASSOC);
    $adminSubjects = $pdo->query("SELECT * FROM subjects ORDER BY subject_name ASC")->fetchAll(PDO::FETCH_ASSOC);
    if ($subjectId > 0) {
        $prStmt = $pdo->prepare("SELECT * FROM practicals WHERE subject_id = ? ORDER BY experiment_no ASC");
        $prStmt->execute([$subjectId]);
        $adminPracticals = $prStmt->fetchAll(PDO::FETCH_ASSOC);

        if ($selectedPracId > 0) {
            $validPracIds = array_column($adminPracticals, 'id');
            if (!in_array($selectedPracId, $validPracIds)) {
                $selectedPracId = 0;
            }
        }
    } else {
        $adminPracticals = [];
    }

    if ($subjectId > 0 || in_array($userRole, ['gfm', 'class_teacher'])) {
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
                } else {
                    $adminDivisionStudents = [];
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
            } else {
                $adminDivisionStudents = [];
            }
        } else {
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

        // Fetch practicals list for subject
        if ($subjectId > 0) {
            $pStmt = $pdo->prepare("SELECT * FROM practicals WHERE subject_id = ? ORDER BY experiment_no ASC");
            $pStmt->execute([$subjectId]);
            $practicalsList = $pStmt->fetchAll(PDO::FETCH_ASSOC);
            if ($selectedPracId <= 0 && !empty($practicalsList)) {
                $selectedPracId = $practicalsList[0]['id'];
            }
        }

        foreach ($adminDivisionStudents as &$st) {
            $sId = $st['student_id'];
            $assStmt = $pdo->prepare("SELECT COUNT(*) AS total_evaluations, AVG(total_marks) AS avg_assessment_score FROM assessments WHERE student_id = ?");
            $assStmt->execute([$sId]);
            $assRes = $assStmt->fetch(PDO::FETCH_ASSOC);
            $st['total_evaluations'] = (int)($assRes['total_evaluations'] ?? 0);
            $st['avg_assessment_score'] = (float)($assRes['avg_assessment_score'] ?? 0);
        }
        unset($st);

        $rows = $adminDivisionStudents;
        $experimentStudents = $adminDivisionStudents;

        if ($selectedPracId > 0) {
            $eAssStmt = $pdo->prepare("SELECT * FROM assessments WHERE practical_id = ?");
            $eAssStmt->execute([$selectedPracId]);
            foreach ($eAssStmt->fetchAll() as $ea) {
                $expAssMap[$ea['student_id']] = $ea;
            }

            $eAttStmt = $pdo->prepare("SELECT * FROM attendance WHERE practical_id = ?");
            $eAttStmt->execute([$selectedPracId]);
            foreach ($eAttStmt->fetchAll() as $eat) {
                $expAttMap[$eat['student_id']] = $eat;
            }

            $pInfoStmt = $pdo->prepare("SELECT p.*, s.subject_name, s.subject_code FROM practicals p JOIN subjects s ON p.subject_id = s.id WHERE p.id = ?");
            $pInfoStmt->execute([$selectedPracId]);
            $selectedPractical = $pInfoStmt->fetch(PDO::FETCH_ASSOC);
        }

        // Set synthetic batch for template header
        $currentBatch = [
            'batch_name' => (!empty($adminDivisionStudents[0]['batch_name']) ? $adminDivisionStudents[0]['batch_name'] : ('All Batches (' . $division . ')')),
            'division' => $division,
            'class_code' => $classCode,
            'sem_label' => 'Semester ' . $semId,
            'year_code' => '2025-26',
            'subject_name' => $selectedPractical['subject_name'] ?? 'Subject',
            'subject_code' => $selectedPractical['subject_code'] ?? ''
        ];
    }
}
?>

<div class="container-fluid p-4">
    <div class="d-flex justify-content-between align-items-center mb-4 no-print">
        <div>
            <h4 class="fw-bold text-primary mb-1"><i class="bi bi-file-earmark-bar-graph me-2"></i> Assessment Report</h4>
            <p class="text-muted small mb-0">Practical experiment evaluation scores and student progress report</p>
        </div>
    </div>

    <?php if (in_array($userRole, ['gfm', 'class_teacher'])): ?>
        <form action="assesment_report.php" method="GET" class="card-custom p-4 mb-4 shadow-sm no-print border-start border-primary border-4">
            <h5 class="fw-bold text-primary mb-3"><i class="bi bi-funnel-fill me-2"></i> Assessment Report Search &amp; Filter</h5>
            <div class="row g-3 align-items-end">
                <!-- 1. Subject Dropdown -->
                <div class="col-md-5">
                    <label for="gfm_subject_id" class="form-label fw-bold small text-muted">Subject <span class="text-danger">*</span></label>
                    <select name="subject_id" id="gfm_subject_id" class="form-select fw-bold" onchange="updateGfmAssessmentReportExperiments()" required>
                        <option value="0">-- Select Subject --</option>
                        <?php foreach ($adminSubjects as $sub): ?>
                            <option value="<?php echo $sub['id']; ?>" <?php echo ($subjectId == $sub['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($sub['subject_name']); ?> (<?php echo htmlspecialchars($sub['subject_code']); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- 2. Experiment Dropdown -->
                <div class="col-md-5">
                    <label for="gfm_practical_id" class="form-label fw-bold small text-muted">Experiment</label>
                    <select name="practical_id" id="gfm_practical_id" class="form-select fw-bold">
                        <option value="0">All Experiments / Select Experiment</option>
                        <?php foreach ($adminPracticals as $exp): ?>
                            <option value="<?php echo $exp['id']; ?>" <?php echo ($selectedPracId == $exp['id']) ? 'selected' : ''; ?>>
                                Exp #<?php echo htmlspecialchars($exp['experiment_no']); ?>: <?php echo htmlspecialchars($exp['experiment_title']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- 3. Fetch Button -->
                <div class="col-md-2">
                    <button type="submit" name="fetch_report" value="1" class="btn btn-oxford w-100 fw-bold py-2">
                        <i class="bi bi-funnel-fill me-1"></i> Fetch Report
                    </button>
                </div>
            </div>
        </form>
    <?php elseif (in_array($userRole, ['admin', 'hod'])): ?>
        <!-- Admin Dedicated Search & Filter Bar (Academic Year -> Class -> Semester -> Subject -> Division -> Fetch) -->
        <form action="assesment_report.php" method="GET" class="card-custom p-4 mb-4 shadow-sm no-print">
            <h5 class="fw-bold text-primary mb-3"><i class="bi bi-funnel-fill me-2"></i> Assessment Report Search &amp; Filter</h5>
            <div class="row g-3 align-items-end">
                <!-- 1. Academic Year -->
                <div class="col-md-2">
                    <label for="academic_year_id" class="form-label fw-bold small">Academic Year <span class="text-danger">*</span></label>
                    <select name="year_id" id="academic_year_id" class="form-select" required>
                        <option value="">-- Select Year --</option>
                        <?php foreach ($adminYears as $y): ?>
                            <option value="<?php echo $y['id']; ?>" <?php echo ($yearId == $y['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($y['year_code']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- 2. Class -->
                <div class="col-md-2">
                    <label for="class_code" class="form-label fw-bold small">Class <span class="text-danger">*</span></label>
                    <select name="class_code" id="class_code" class="form-select" onchange="filterAdminSemesters()" required>
                        <option value="FY" <?php echo ($classCode === 'FY') ? 'selected' : ''; ?>>FY (First Year)</option>
                        <option value="SY" <?php echo ($classCode === 'SY') ? 'selected' : ''; ?>>SY (Second Year)</option>
                        <option value="TY" <?php echo ($classCode === 'TY') ? 'selected' : ''; ?>>TY (Third Year)</option>
                        <option value="BY" <?php echo ($classCode === 'BY') ? 'selected' : ''; ?>>BY (Final Year)</option>
                    </select>
                </div>

                <!-- 3. Semester (Filtered dynamically based on Class) -->
                <div class="col-md-2">
                    <label for="semester_id" class="form-label fw-bold small">Semester <span class="text-danger">*</span></label>
                    <select name="sem_id" id="semester_id" class="form-select" required>
                        <option value="">-- Select Semester --</option>
                        <?php foreach ($adminSemesters as $sm): ?>
                            <option value="<?php echo $sm['id']; ?>" data-sem-num="<?php echo $sm['sem_number']; ?>" <?php echo ($semId == $sm['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($sm['sem_label']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- 4. Subject -->
                <div class="col-md-2">
                    <label for="subject_id" class="form-label fw-bold small">Subject <span class="text-danger">*</span></label>
                    <select name="subject_id" id="subject_id" class="form-select" onchange="filterAdminExperiments(true)" required>
                        <option value="">-- Select Subject --</option>
                        <?php foreach ($adminSubjects as $sub): ?>
                            <option value="<?php echo $sub['id']; ?>" <?php echo ($subjectId == $sub['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($sub['subject_name']); ?> (<?php echo htmlspecialchars($sub['subject_code']); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- 5. Division -->
                <div class="col-md-1">
                    <label for="division" class="form-label fw-bold small">Division <span class="text-danger">*</span></label>
                    <select name="division" id="division" class="form-select" required>
                        <option value="A" <?php echo ($division === 'A') ? 'selected' : ''; ?>>Division A</option>
                        <option value="B" <?php echo ($division === 'B') ? 'selected' : ''; ?>>Division B</option>
                        <option value="C" <?php echo ($division === 'C') ? 'selected' : ''; ?>>Division C</option>
                        <option value="D" <?php echo ($division === 'D') ? 'selected' : ''; ?>>Division D</option>
                    </select>
                </div>

                <!-- 6. Experiment -->
                <div class="col-md-2">
                    <label for="practical_id" class="form-label fw-bold small">Experiment</label>
                    <select name="practical_id" id="practical_id" class="form-select">
                        <option value="0" <?php echo ($selectedPracId == 0) ? 'selected' : ''; ?>>All Experiments</option>
                        <?php foreach ($adminPracticals as $exp): ?>
                            <option value="<?php echo $exp['id']; ?>" data-subject-id="<?php echo $exp['subject_id']; ?>" <?php echo ($selectedPracId == $exp['id']) ? 'selected' : ''; ?>>
                                Exp #<?php echo htmlspecialchars($exp['experiment_no']); ?>: <?php echo htmlspecialchars($exp['experiment_title']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- 7. Fetch Button -->
                <div class="col-md-1">
                    <button type="submit" name="fetch_report" value="1" class="btn btn-oxford w-100 fw-bold py-2">
                        <i class="bi bi-search me-1"></i> Fetch
                    </button>
                </div>
            </div>
        </form>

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
                if (!opt.value) return;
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

        function filterAdminExperiments(isSubjectChange = false) {
            let subVal = document.getElementById('subject_id') ? document.getElementById('subject_id').value : '';
            let expSelect = document.getElementById('practical_id');
            if (!expSelect) return;

            if (isSubjectChange) {
                expSelect.value = '0';
            }

            if (subVal && subVal !== '0') {
                fetch(`../../api/get_options.php?action=get_experiments&subject_id=${subVal}`)
                    .then(res => res.json())
                    .then(data => {
                        let currentPrac = isSubjectChange ? '0' : expSelect.value;
                        let html = '<option value="0">All Experiments</option>';
                        if (Array.isArray(data) && data.length > 0) {
                            data.forEach(exp => {
                                let sel = (exp.id == currentPrac) ? 'selected' : '';
                                html += `<option value="${exp.id}" data-subject-id="${exp.subject_id}" ${sel}>Exp #${exp.experiment_no}: ${exp.experiment_title}</option>`;
                            });
                        }
                        expSelect.innerHTML = html;
                    })
                    .catch(err => console.error('Error loading experiments:', err));
            } else {
                expSelect.innerHTML = '<option value="0">All Experiments</option>';
            }
        }

        document.addEventListener('DOMContentLoaded', function() {
            filterAdminSemesters();
            filterAdminExperiments(false);
        });
        </script>
    <?php elseif (!in_array($userRole, ['admin', 'hod', 'gfm', 'class_teacher']) && $batchId <= 0 && $userRole !== 'student'): ?>
        <!-- Assigned Batch Cards Selection Grid -->
        <div class="card-custom p-4 mb-4" style="border-radius: 16px; background: var(--card-bg);">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="fw-bold text-primary mb-0">
                    <i class="bi bi-layers-fill me-2"></i> Select Assigned Batch for Assessment Report
                </h5>
                <span class="badge bg-primary px-3 py-2 fs-7"><?php echo count($facultyUserBatches); ?> Active Batches</span>
            </div>

            <?php if (!empty($facultyUserBatches)): ?>
                <div class="row g-3">
                    <?php foreach ($facultyUserBatches as $batch): ?>
                        <div class="col-12 col-md-6 col-xl-4">
                            <a href="assesment_report.php?batch_id=<?php echo $batch['batch_id']; ?>&subject_id=<?php echo $batch['subject_id']; ?>&year_id=<?php echo $batch['academic_year_id']; ?>&sem_id=<?php echo $batch['semester_id']; ?>" class="text-decoration-none">
                                <div class="stat-card" style="border-left: 4px solid #2563eb;">
                                    <div class="icon-box blue flex-shrink-0">
                                        <i class="bi bi-file-earmark-bar-graph-fill"></i>
                                    </div>
                                    <div class="stat-info w-100 min-w-0" style="display: flex; flex-direction: column;">
                                        <div class="d-flex justify-content-between align-items-center mb-1">
                                            <h3 class="fs-5 fw-bold text-dark mb-0">
                                                <?php echo htmlspecialchars($batch['batch_name']); ?>
                                            </h3>
                                            <span class="badge bg-light text-primary border border-primary-subtle rounded-pill px-2.5 py-1">
                                                <?php echo htmlspecialchars($batch['year_code']); ?>
                                            </span>
                                        </div>
                                        <p class="text-secondary small fw-semibold mb-1 text-truncate" title="<?php echo htmlspecialchars($batch['subject_name']); ?>">
                                            <i class="bi bi-book me-1"></i><?php echo htmlspecialchars($batch['subject_name']); ?> (<?php echo htmlspecialchars($batch['subject_code']); ?>)
                                        </p>
                                        <div class="d-flex align-items-center gap-3 text-secondary small mb-2">
                                            <span><strong>Sem:</strong> <?php echo htmlspecialchars($batch['sem_label']); ?></span>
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
    <?php endif; ?>

    <?php if ((in_array($userRole, ['admin', 'hod', 'gfm', 'class_teacher']) && $subjectId > 0) || $batchId > 0 || $userRole === 'student'): ?>
        <?php if ($userRole !== 'student' && !in_array($userRole, ['admin', 'hod', 'gfm', 'class_teacher'])): ?>
            <div class="card-custom p-3 mb-4 bg-light border d-flex justify-content-between align-items-center flex-wrap gap-3 no-print">
                <div class="d-flex align-items-center gap-3">
                    <a href="assesment_report.php" class="btn btn-sm btn-outline-primary fw-bold">
                        <i class="bi bi-arrow-left me-1"></i> Change Batch
                    </a>
                    <div>
                        <h6 class="fw-bold text-dark mb-0">
                            Selected Batch: <span class="text-primary"><?php echo htmlspecialchars($currentBatch['batch_name'] ?? ''); ?></span>
                            <span class="badge bg-secondary ms-2"><?php echo htmlspecialchars($currentBatch['division'] ?? ''); ?></span>
                        </h6>
                        <small class="text-muted">
                            Subject: <strong><?php echo htmlspecialchars($currentBatch['subject_name'] ?? ''); ?></strong>
                        </small>
                    </div>
                </div>
                <?php if (!empty($practicalsList)): ?>
                    <form method="GET" action="assesment_report.php" class="d-flex gap-2 align-items-center">
                        <input type="hidden" name="batch_id" value="<?php echo $batchId; ?>">
                        <input type="hidden" name="subject_id" value="<?php echo $subjectId; ?>">
                        <label for="practical_id" class="form-label mb-0 fw-bold small text-nowrap">Select Experiment:</label>
                        <select name="practical_id" id="practical_id" class="form-select form-select-sm" onchange="this.form.submit()">
                            <?php foreach ($practicalsList as $pr): ?>
                                <option value="<?php echo $pr['id']; ?>" <?php echo ($selectedPracId == $pr['id']) ? 'selected' : ''; ?>>
                                    Exp #<?php echo $pr['experiment_no']; ?>: <?php echo htmlspecialchars($pr['experiment_title']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </form>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <!-- Experiment Continuous Assessment Institutional Report Card -->
        <?php if ($selectedPractical && !empty($experimentStudents)): ?>
            <div class="card-custom p-4 mb-4">
                <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2 no-print">
                    <h5 class="fw-bold text-primary mb-0">
                        <i class="bi bi-file-earmark-text-fill me-2"></i> Continuous Assessment Report (Exp #<?php echo $selectedPractical['experiment_no']; ?>)
                    </h5>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-sm btn-oxford" onclick="printElement('expReportPrintArea', 'Continuous Assessment Report')">
                            <i class="bi bi-printer me-1"></i> Print Report
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-danger" onclick="saveReportAsPDF('Continuous_Assessment_Exp_<?php echo $selectedPractical['experiment_no']; ?>')">
                            <i class="bi bi-file-earmark-pdf me-1"></i> Save as PDF
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-success" onclick="exportTableToExcel('expReportTable', 'Continuous_Assessment_Exp_<?php echo $selectedPractical['experiment_no']; ?>')">
                            <i class="bi bi-file-earmark-excel me-1"></i> Save as Excel
                        </button>
                    </div>
                </div>

                <div id="expReportPrintArea" class="bg-white p-0 border rounded overflow-hidden">
                    <!-- Official Zeal College Template Header Card (Exact 3rd/4th Photo Layout) -->
                    <div style="border: 2px solid #000; border-bottom: none; background-color: #ffffff; font-family: 'Times New Roman', Times, serif; color: #000; margin-bottom: 0;">
                        <table style="width: 100%; border-collapse: collapse; text-align: center;">
                            <tr>
                                <td style="width: 110px; border-right: 2px solid #000; padding: 4px; vertical-align: middle; text-align: center;">
                                    <img src="<?php echo BASE_URL; ?>assets/images/zeal_logo.png" style="height: 75px; width: auto; max-width: 100px; display: block; margin: 0 auto; object-fit: contain;" alt="Zeal Logo">
                                </td>
                                <td style="padding: 6px 12px; border-right: 2px solid #000; vertical-align: middle; text-align: center;">
                                    <h4 style="margin: 0; font-weight: bold; font-size: 15px; font-family: 'Times New Roman', Times, serif; color: #000; letter-spacing: 0.5px; text-transform: uppercase;">ZEAL EDUCATION SOCIETY'S</h4>
                                    <h2 style="margin: 2px 0; font-weight: bold; font-size: 19px; font-family: 'Times New Roman', Times, serif; color: #000; text-transform: uppercase;">ZEAL COLLEGE OF ENGINEERING AND RESEARCH</h2>
                                    <h5 style="margin: 0; font-weight: bold; font-size: 13px; font-family: 'Times New Roman', Times, serif; color: #000; text-transform: uppercase;">NARHE | PUNE -41 | INDIA</h5>
                                </td>
                                <td style="width: 110px; padding: 4px; vertical-align: middle; text-align: center;">
                                    <img src="<?php echo BASE_URL; ?>assets/images/zeal_25_logo.png" style="height: 75px; width: auto; max-width: 100px; display: block; margin: 0 auto; object-fit: contain;" alt="25th Anniversary Logo">
                                </td>
                            </tr>
                        </table>

                        <table style="width: 100%; border-collapse: collapse; border-top: 2px solid #000; font-size: 11px; font-weight: bold; font-family: 'Times New Roman', Times, serif;">
                            <tr>
                                <td style="width: 50%; border-right: 2px solid #000; padding: 4px 8px; text-align: left; color: #000;">
                                    Record No.: ZCOER-ACAD/R/19A
                                </td>
                                <td style="width: 50%; padding: 4px 8px; text-align: left; color: #000;">
                                    Revision: 00
                                </td>
                            </tr>
                        </table>

                        <div style="border-top: 2px solid #000; border-bottom: 2px solid #000; background-color: #fef08a; font-weight: bold; font-size: 13px; font-family: 'Times New Roman', Times, serif; text-align: center; padding: 4px; color: #000;">
                            Continuous Assessment Report
                        </div>

                        <table style="width: 100%; border-collapse: collapse; font-size: 11px; font-weight: bold; font-family: 'Times New Roman', Times, serif; color: #000;">
                            <tr>
                                <td style="width: 38%; padding: 3px 8px;"><strong>Department:</strong> Electronics and Computer</td>
                                <td style="width: 27%; padding: 3px 8px;"><strong>Semester:</strong> <?php echo htmlspecialchars($currentBatch['sem_label'] ?? 'Sem'); ?></td>
                                <td style="width: 35%; padding: 3px 8px;"><strong>Academic Year:</strong> <?php echo htmlspecialchars($currentBatch['year_code'] ?? '2026-27'); ?></td>
                            </tr>
                            <tr>
                                <td style="padding: 3px 8px;"><strong>Class:</strong> <?php echo htmlspecialchars($currentBatch['class_code'] ?? 'SY BTech'); ?></td>
                                <td style="padding: 3px 8px;"><strong>Div:</strong> <?php echo htmlspecialchars($currentBatch['division'] ?? 'B'); ?></td>
                                <td style="padding: 3px 8px;"><strong>Batch:</strong> <?php echo htmlspecialchars($currentBatch['batch_name'] ?? ''); ?></td>
                            </tr>
                            <tr>
                                <td style="padding: 3px 8px;"><strong>Course:</strong> <?php echo htmlspecialchars($selectedPractical['subject_name'] ?? ''); ?> (<?php echo htmlspecialchars($selectedPractical['subject_code'] ?? ''); ?>)</td>
                                <td colspan="2" style="padding: 3px 8px;"><strong>Experiment:</strong> Exp #<?php echo htmlspecialchars($selectedPractical['experiment_no'] ?? ''); ?>: <?php echo htmlspecialchars($selectedPractical['experiment_title'] ?? ''); ?></td>
                            </tr>
                        </table>
                    </div>

                    <!-- Continuous Assessment Table -->
                    <div class="table-responsive">
                        <table class="table table-bordered align-middle text-center mb-0" id="expReportTable" style="border: 2px solid #000; border-top: none; font-family: 'Times New Roman', Times, serif; width: 100%;">
                            <thead style="background-color: #ffffff; color: #000; font-size: 11px; font-weight: bold;">
                                <tr>
                                    <th style="width: 45px; border: 1px solid #000;">Sr No</th>
                                    <th style="width: 75px; border: 1px solid #000;">Roll No.</th>
                                    <th class="text-start" style="width: 220px; border: 1px solid #000; padding-left: 8px;">Name of Student</th>
                                    <th style="width: 55px; border: 1px solid #000;">P/A</th>
                                    <th style="width: 95px; border: 1px solid #000;">D.C.</th>
                                    <th style="width: 65px; border: 1px solid #000;">M.R. (5)</th>
                                    <th style="width: 75px; border: 1px solid #000;">M.P. (10)</th>
                                    <th style="width: 75px; border: 1px solid #000;">OUTPUT (5)</th>
                                    <th style="width: 65px; border: 1px solid #000;">Viva (5)</th>
                                    <th style="width: 65px; border: 1px solid #000;">T (25)</th>
                                </tr>
                            </thead>
                            <tbody style="font-size: 11px; color: #000;">
                                <?php $sr = 1; ?>
                                <?php foreach ($experimentStudents as $st): ?>
                                    <?php 
                                        $stId = $st['id'] ?? $st['student_id'] ?? 0;
                                        $attRecord = $expAttMap[$stId] ?? [];
                                        $attStatus = $attRecord['status'] ?? 'Present';
                                        $attDate = $attRecord['attendance_date'] ?? ($selectedPractical['practical_date'] ?? date('Y-m-d'));

                                        $rec = $expAssMap[$stId] ?? [];
                                        $mr = isset($rec['regularity_marks']) ? (int)$rec['regularity_marks'] : (($attStatus === 'Present') ? 5 : 0);
                                        $mp = isset($rec['conduction_marks']) ? (int)$rec['conduction_marks'] : (($attStatus === 'Present') ? 10 : 0);
                                        $out = isset($rec['output_marks']) ? (int)$rec['output_marks'] : (($attStatus === 'Present') ? 5 : 0);
                                        $viva = isset($rec['viva_marks']) ? (int)$rec['viva_marks'] : (($attStatus === 'Present') ? 5 : 0);
                                        $tot = isset($rec['total_marks']) ? (int)$rec['total_marks'] : ($mr + $mp + $out + $viva);
                                    ?>
                                    <tr>
                                        <td style="border: 1px solid #000; padding: 4px;"><?php echo $sr++; ?></td>
                                        <td class="fw-bold" style="border: 1px solid #000; padding: 4px;"><?php echo htmlspecialchars($st['roll_no']); ?></td>
                                        <td class="text-start fw-bold" style="border: 1px solid #000; padding: 4px 8px; width: 220px;"><?php echo htmlspecialchars($st['name']); ?></td>
                                        <td style="border: 1px solid #000; padding: 4px;">
                                            <?php if ($attStatus === 'Present'): ?>
                                                <span class="badge bg-success">P</span>
                                            <?php else: ?>
                                                <span class="badge bg-danger">A</span>
                                            <?php endif; ?>
                                        </td>
                                        <td style="border: 1px solid #000; padding: 4px;"><small><?php echo htmlspecialchars($attDate); ?></small></td>
                                        <td style="border: 1px solid #000; padding: 4px;"><?php echo $mr; ?></td>
                                        <td style="border: 1px solid #000; padding: 4px;"><?php echo $mp; ?></td>
                                        <td style="border: 1px solid #000; padding: 4px;"><?php echo $out; ?></td>
                                        <td style="border: 1px solid #000; padding: 4px;"><?php echo $viva; ?></td>
                                        <td class="fw-bold text-primary" style="border: 1px solid #000; padding: 4px;"><?php echo $tot; ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Signatures Footer with HoD Signature -->
                    <div style="padding: 20px; display: flex; justify-content: space-between; text-align: center; font-size: 11px; font-weight: bold; font-family: 'Times New Roman', Times, serif;">
                        <div style="width: 40%; border-top: 1px dashed #000; padding-top: 4px;">
                            <p style="margin: 2px 0 0 0;">Subject Teacher Signature</p>
                            <p style="margin: 0; color: #475569; font-size: 10px; font-weight: normal;">Faculty Member</p>
                        </div>
                        <div style="width: 40%; border-top: 1px dashed #000; padding-top: 4px;">
                            <p style="margin: 2px 0 0 0;">Head of Department (HoD)</p>
                            <p style="margin: 0; color: #475569; font-size: 10px; font-weight: normal;">Department of Electronics &amp; Computer Engineering</p>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <?php if (!$selectedPractical): ?>
        <!-- Overall Batch Assessment Summary Table -->
        <div class="card-custom p-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="fw-bold text-primary mb-0"><i class="bi bi-journal-check me-2"></i> Overall Batch Assessment Summary</h5>
                <input type="text" class="form-control form-control-sm table-search-input w-25" data-table="assessmentReportTable" placeholder="Search student...">
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" id="assessmentReportTable">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 70px;">Roll No</th>
                            <th>ZPRN</th>
                            <th>Student Name</th>
                            <th>Batch</th>
                            <th class="text-center">Evaluations</th>
                            <th class="text-center">Average Score (/25)</th>
                            <th class="text-center">Performance Grade</th>
                            <th class="text-center" style="width: 140px;">Individual Report</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($rows)): ?>
                            <?php foreach ($rows as $r): ?>
                                <?php 
                                    $sId = $r['student_id'];
                                    $totEval = (int)$r['total_evaluations'];
                                    $avgMarks = round((float)($r['avg_assessment_score'] ?? 0), 1);
                                    $assPct = round(($avgMarks / 25) * 100, 1);
                                    $assDetails = $studentAssMap[$sId] ?? [];
                                ?>
                                <tr>
                                    <td><span class="badge bg-secondary"><?php echo htmlspecialchars($r['roll_no']); ?></span></td>
                                    <td class="fw-bold text-primary"><?php echo htmlspecialchars($r['prn']); ?></td>
                                    <td class="fw-bold"><?php echo htmlspecialchars($r['name']); ?></td>
                                    <td><span class="badge bg-info text-dark"><?php echo htmlspecialchars($r['batch_name'] ?? 'Batch'); ?></span></td>
                                    <td class="text-center fw-bold"><?php echo $totEval; ?></td>
                                    <td class="text-center fw-bold text-oxford"><?php echo $avgMarks; ?> / 25</td>
                                    <td class="text-center">
                                        <?php if ($assPct >= 80): ?>
                                            <span class="badge bg-success">Excellent (A+)</span>
                                        <?php elseif ($assPct >= 60): ?>
                                            <span class="badge bg-primary">Good (B)</span>
                                        <?php elseif ($assPct >= 40): ?>
                                            <span class="badge bg-warning text-dark">Average (C)</span>
                                        <?php else: ?>
                                            <span class="badge bg-danger">Needs Improvement</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-center">
                                        <button type="button" class="btn btn-sm btn-oxford" data-bs-toggle="modal" data-bs-target="#assReportModal_<?php echo $sId; ?>">
                                            <i class="bi bi-file-earmark-text me-1"></i> View Report
                                        </button>

                                        <!-- Individual Student Modal -->
                                        <div class="modal fade" id="assReportModal_<?php echo $sId; ?>" tabindex="-1" aria-hidden="true">
                                            <div class="modal-dialog modal-lg modal-dialog-centered">
                                                <div class="modal-content text-start">
                                                    <div class="modal-header bg-oxford text-white">
                                                        <h5 class="modal-title text-white">
                                                            <i class="bi bi-award me-2"></i> Assessment Score Card: <?php echo htmlspecialchars($r['name']); ?>
                                                        </h5>
                                                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                                                    </div>
                                                    <div class="modal-body p-4" id="printAssArea_<?php echo $sId; ?>">
                                                        <div class="row g-3 mb-3 p-3 bg-light rounded">
                                                            <div class="col-md-3"><strong>Roll No:</strong> <?php echo htmlspecialchars($r['roll_no']); ?></div>
                                                            <div class="col-md-4"><strong>ZPRN:</strong> <?php echo htmlspecialchars($r['prn']); ?></div>
                                                            <div class="col-md-5"><strong>Average Score:</strong> <span class="badge bg-primary fs-6"><?php echo $avgMarks; ?> / 25 (<?php echo $assPct; ?>%)</span></div>
                                                        </div>

                                                        <h6 class="fw-bold text-primary mb-3"><i class="bi bi-journal-check me-1"></i> Experiment Rubric Breakdown</h6>
                                                        <div class="table-responsive">
                                                            <table class="table table-sm table-bordered align-middle">
                                                                <thead class="table-light">
                                                                    <tr>
                                                                        <th>Exp #</th>
                                                                        <th>Experiment Title</th>
                                                                        <th>Regularity (5)</th>
                                                                        <th>Conduction (10)</th>
                                                                        <th>Output (5)</th>
                                                                        <th>Viva (5)</th>
                                                                        <th>Total (/25)</th>
                                                                    </tr>
                                                                </thead>
                                                                <tbody>
                                                                    <?php if (!empty($assDetails)): ?>
                                                                        <?php foreach ($assDetails as $ad): ?>
                                                                            <tr>
                                                                                <td><span class="badge bg-secondary">Exp <?php echo $ad['experiment_no']; ?></span></td>
                                                                                <td><?php echo htmlspecialchars($ad['experiment_title']); ?></td>
                                                                                <td class="text-center"><?php echo $ad['regularity_marks']; ?></td>
                                                                                <td class="text-center"><?php echo $ad['conduction_marks']; ?></td>
                                                                                <td class="text-center"><?php echo $ad['output_marks']; ?></td>
                                                                                <td class="text-center"><?php echo $ad['viva_marks']; ?></td>
                                                                                <td class="text-center fw-bold text-primary"><?php echo $ad['total_marks']; ?></td>
                                                                            </tr>
                                                                        <?php endforeach; ?>
                                                                    <?php else: ?>
                                                                        <tr><td colspan="7" class="text-center text-muted py-3">No evaluation scores recorded yet.</td></tr>
                                                                    <?php endif; ?>
                                                                </tbody>
                                                            </table>
                                                        </div>
                                                    </div>
                                                    <div class="modal-footer">
                                                        <button type="button" class="btn btn-oxford btn-sm" onclick="printElement('printAssArea_<?php echo $sId; ?>', 'Assessment Report - <?php echo htmlspecialchars(addslashes($r['name'])); ?>')">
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
                            <tr><td colspan="8" class="text-center text-muted py-3">No student assessment records found.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<script>
function updateGfmAssessmentReportExperiments(selectedExpId = 0) {
    var subjectSelect = document.getElementById('gfm_subject_id');
    var expSelect = document.getElementById('gfm_practical_id');
    if (!subjectSelect || !expSelect) return;
    
    var subjectId = subjectSelect.value;
    if (!subjectId || subjectId === '0') {
        expSelect.innerHTML = '<option value="0">All Experiments / Select Experiment</option>';
        return;
    }
    
    expSelect.innerHTML = '<option value="0">Loading Experiments...</option>';
    
    fetch('<?php echo BASE_URL; ?>api/get_options.php?action=get_experiments&subject_id=' + subjectId)
        .then(response => response.json())
        .then(data => {
            expSelect.innerHTML = '<option value="0">All Experiments / Select Experiment</option>';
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
            expSelect.innerHTML = '<option value="0">All Experiments / Select Experiment</option>';
        });
}

document.addEventListener('DOMContentLoaded', function() {
    var subjectSelect = document.getElementById('gfm_subject_id');
    if (subjectSelect) {
        if (subjectSelect.value && subjectSelect.value !== '0') {
            updateGfmAssessmentReportExperiments(<?php echo (int)$selectedPracId; ?>);
        } else if (subjectSelect.options.length === 2) {
            subjectSelect.selectedIndex = 1;
            updateGfmAssessmentReportExperiments(<?php echo (int)$selectedPracId; ?>);
        }
    }

    // Move all modals to document.body to ensure correct Bootstrap backdrop stacking
    document.querySelectorAll('.modal').forEach(function(modalElem) {
        document.body.appendChild(modalElem);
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
