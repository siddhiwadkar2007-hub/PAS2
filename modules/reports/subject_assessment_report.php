<?php
$pageTitle = "Subject-wise Assessment Report - Practical Assessment ERP";
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
checkAuth();

$pdo = getDBConnection();
$userRole = $_SESSION['role_key'] ?? '';
$currentUserId = $_SESSION['user_id'] ?? 0;

if (in_array($userRole, ['student', 'parent']) && !isAssessmentVisibilityEnabled()) {
    echo '<div class="container-fluid p-4"><div class="alert alert-warning p-4 shadow-sm text-center card-custom"><i class="bi bi-lock-fill fs-1 text-warning d-block mb-2"></i><h4 class="fw-bold">Assessment &amp; Marksheet Access Disabled</h4><p class="mb-0 text-dark">Assessment and Marksheet access has not been enabled by the Admin/HOD.</p></div></div>';
    require_once __DIR__ . '/../../includes/footer.php';
    exit();
}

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
    $studentId = (int)($student['id'] ?? 0);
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
    $studentId = (int)($student['id'] ?? 0);
} else {
    // Default to first student if staff/admin viewing
    $student = $pdo->query("SELECT * FROM students ORDER BY id ASC LIMIT 1")->fetch();
    $studentId = (int)($student['id'] ?? 0);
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
    $selectedExpId = (int)($_GET['experiment_id'] ?? 0);

    // Fetch practicals grouped by subject for dynamic JS filtering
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

// If no explicit subject selected, auto-default to a subject where the student has recorded evaluations
if (!isset($_GET['subject_id']) && $studentId > 0) {
    $hasAssSub = $pdo->prepare("
        SELECT DISTINCT p.subject_id 
        FROM assessments ass 
        JOIN practicals p ON ass.practical_id = p.id 
        WHERE ass.student_id = ? 
        LIMIT 1
    ");
    $hasAssSub->execute([$studentId]);
    $foundSubId = (int)$hasAssSub->fetchColumn();
    if ($foundSubId > 0) {
        $selectedSubjectId = $foundSubId;
        $subMeta = $pdo->prepare("SELECT academic_year_id, semester_id FROM subjects WHERE id = ?");
        $subMeta->execute([$selectedSubjectId]);
        $m = $subMeta->fetch();
        if ($m) {
            $selectedYearId = (int)$m['academic_year_id'];
            $selectedSemId = (int)$m['semester_id'];
            $subFetchStmt = $pdo->prepare("SELECT * FROM subjects WHERE academic_year_id = ? AND semester_id = ? ORDER BY subject_name ASC");
            $subFetchStmt->execute([$selectedYearId, $selectedSemId]);
            $availableSubjects = $subFetchStmt->fetchAll();
        }
    }
}

$validSubIds = array_column($availableSubjects, 'id');
if (!in_array($selectedSubjectId, $validSubIds) && !empty($validSubIds)) {
    $selectedSubjectId = $validSubIds[0];
}

// Fetch Assessment Data for the selected subject
$subAssSummary = null;
$subAssDetails = [];

if ($selectedSubjectId > 0 && $studentId > 0) {
    $subAssSumStmt = $pdo->prepare("
        SELECT s.id AS subject_id, s.subject_code, s.subject_name,
               COUNT(ass.id) AS total_evaluations,
               AVG(ass.total_marks) AS avg_marks
        FROM subjects s
        LEFT JOIN practicals p ON p.subject_id = s.id
        LEFT JOIN assessments ass ON ass.practical_id = p.id AND ass.student_id = ?
        WHERE s.id = ?
        GROUP BY s.id
    ");
    $subAssSumStmt->execute([$studentId, $selectedSubjectId]);
    $subAssSummary = $subAssSumStmt->fetch();

    $subAssDetStmt = $pdo->prepare("
        SELECT p.experiment_no, p.experiment_title, p.practical_date,
               ass.regularity_marks, ass.conduction_marks, ass.output_marks, ass.viva_marks, ass.total_marks, ass.remarks
        FROM practicals p
        LEFT JOIN assessments ass ON ass.practical_id = p.id AND ass.student_id = ?
        WHERE p.subject_id = ?
        ORDER BY p.experiment_no ASC
    ");
    $subAssDetStmt->execute([$studentId, $selectedSubjectId]);
    $subAssDetails = $subAssDetStmt->fetchAll();
}
?>

<div class="container-fluid p-4">
    <!-- Header Title Banner -->
    <div class="d-flex justify-content-between align-items-center mb-4 no-print">
        <div>
            <h4 class="fw-bold text-success mb-1"><i class="bi bi-pencil-square me-2"></i> Subject-wise Assessment Report</h4>
            <p class="text-muted small mb-0">Academic Year, Semester &amp; Subject Experiment Evaluation &amp; Rubric Scores</p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <button onclick="printReport()" class="btn btn-oxford"><i class="bi bi-printer me-1"></i> Print Report</button>
            <button onclick="saveReportAsPDF('Subject_Assessment_Report')" class="btn btn-outline-danger"><i class="bi bi-file-earmark-pdf me-1"></i> Save as PDF</button>
            <button onclick="exportTableToExcel('subjectAssessmentTable', 'Subject_Assessment_Report')" class="btn btn-outline-success"><i class="bi bi-file-earmark-excel me-1"></i> Save as Excel</button>
        </div>
    </div>

    <!-- Filter Controls Card: Academic Year -> Class -> Semester -> Division -> Subject -> Batch -> Experiment -> Fetch -->
    <div class="card-custom p-4 mb-4 no-print">
        <form method="GET" action="subject_assessment_report.php" class="row g-3 align-items-end">
            <!-- 1. Academic Year -->
            <div class="col-md-2">
                <label class="form-label font-weight-bold small text-muted">Academic Year</label>
                <select name="year_id" id="ass_year_id" class="form-select">
                    <?php foreach ($years as $y): ?>
                        <option value="<?php echo $y['id']; ?>" <?php echo ($selectedYearId == $y['id']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($y['year_code']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- 2. Class -->
            <div class="col-md-1">
                <label class="form-label font-weight-bold small text-muted">Class</label>
                <select name="class_code" id="ass_class_code" class="form-select">
                    <option value="FY" <?php echo (($_GET['class_code'] ?? 'FY') === 'FY') ? 'selected' : ''; ?>>FY</option>
                    <option value="SY" <?php echo (($_GET['class_code'] ?? '') === 'SY') ? 'selected' : ''; ?>>SY</option>
                    <option value="TY" <?php echo (($_GET['class_code'] ?? '') === 'TY') ? 'selected' : ''; ?>>TY</option>
                    <option value="BY" <?php echo (($_GET['class_code'] ?? '') === 'BY') ? 'selected' : ''; ?>>BY</option>
                </select>
            </div>

            <!-- 3. Semester -->
            <div class="col-md-2">
                <label class="form-label font-weight-bold small text-muted">Semester</label>
                <select name="sem_id" id="ass_sem_id" class="form-select">
                    <?php foreach ($semesters as $sm): ?>
                        <option value="<?php echo $sm['id']; ?>" <?php echo ($selectedSemId == $sm['id']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($sm['sem_label']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- 4. Division -->
            <div class="col-md-1">
                <label class="form-label font-weight-bold small text-muted">Division</label>
                <select name="division" id="ass_division" class="form-select">
                    <option value="ALL" <?php echo (($_GET['division'] ?? '') === 'ALL') ? 'selected' : ''; ?>>All Divs</option>
                    <option value="A" <?php echo (($_GET['division'] ?? '') === 'A') ? 'selected' : ''; ?>>A</option>
                    <option value="B" <?php echo (($_GET['division'] ?? 'B') === 'B') ? 'selected' : ''; ?>>B</option>
                    <option value="C" <?php echo (($_GET['division'] ?? '') === 'C') ? 'selected' : ''; ?>>C</option>
                    <option value="D" <?php echo (($_GET['division'] ?? '') === 'D') ? 'selected' : ''; ?>>D</option>
                </select>
            </div>

            <!-- 5. Subject (Assigned) -->
            <div class="col-md-2">
                <label class="form-label font-weight-bold small text-muted"><i class="bi bi-lock-fill text-warning me-1"></i> Subject (Assigned)</label>
                <select name="subject_id" id="ass_subject_id" class="form-select fw-bold">
                    <option value="">-- Select Subject --</option>
                    <?php foreach ($availableSubjects as $sub): ?>
                        <option value="<?php echo $sub['id']; ?>" <?php echo ($selectedSubjectId == $sub['id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($sub['subject_name'] . ' (' . $sub['subject_code'] . ')'); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <input type="text" id="ass_subject_display" class="form-control bg-light fw-bold text-primary small mt-1" value="Loading..." readonly style="display: none;">
            </div>

            <!-- 6. Batch -->
            <div class="col-md-1">
                <label class="form-label font-weight-bold small text-muted">Batch</label>
                <select name="batch_id" id="ass_batch_id" class="form-select">
                    <option value="0">All</option>
                </select>
            </div>

            <!-- 7. Experiment -->
            <div class="col-md-2">
                <label class="form-label font-weight-bold small text-muted">Experiment</label>
                <select name="practical_id" id="ass_practical_id" class="form-select fw-bold">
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

    <!-- Assessment Summary KPI Stats Row -->
    <?php if ($subAssSummary): 
        $subAvg = round((float)($subAssSummary['avg_marks'] ?? 0), 1);
        $subPct = round(($subAvg / 25) * 100, 1);
        $subAssEvaluated = (int)($subAssSummary['total_evaluations'] ?? 0);
        $subAssTotalExp = count($subAssDetails);
    ?>
        <div class="row g-3 mb-4">
            <div class="col-md-3">
                <div class="card-custom p-3 text-center">
                    <small class="text-muted d-block">Subject</small>
                    <span class="fw-bold text-success fs-6"><?php echo htmlspecialchars($subAssSummary['subject_name']); ?></span>
                    <small class="d-block text-muted">(<?php echo htmlspecialchars($subAssSummary['subject_code']); ?>)</small>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card-custom p-3 text-center">
                    <small class="text-muted d-block">Evaluated Practicals</small>
                    <span class="fw-bold fs-4 text-primary"><?php echo $subAssEvaluated; ?> / <?php echo $subAssTotalExp; ?></span>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card-custom p-3 text-center">
                    <small class="text-muted d-block">Average Marks</small>
                    <span class="fw-bold fs-4 text-primary"><?php echo $subAvg; ?> <small class="fs-6 text-muted">/ 25</small></span>
                </div>
            </div>
            <div class="col-md-3">
                <div class="card-custom p-3 text-center">
                    <small class="text-muted d-block">Performance Grade</small>
                    <span class="fw-bold fs-4 text-oxford"><?php echo $subPct; ?>%</span>
                </div>
            </div>
        </div>

        <!-- Rubric Breakdown Table Card -->
        <div class="card-custom p-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="fw-bold text-success mb-0"><i class="bi bi-award me-2"></i> Experiment Rubric Breakdown &amp; Evaluation Marks</h5>
                <span class="badge bg-secondary"><?php echo htmlspecialchars($student['name'] ?? 'Student'); ?> (Roll: <?php echo htmlspecialchars($student['roll_no'] ?? '-'); ?>)</span>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 90px;">Exp No.</th>
                            <th>Experiment Title</th>
                            <th class="text-center">Regularity (5)</th>
                            <th class="text-center">Conduction (10)</th>
                            <th class="text-center">Output (5)</th>
                            <th class="text-center">Viva (5)</th>
                            <th class="text-center">Total (25)</th>
                            <th>Faculty Remarks</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (!empty($subAssDetails)): ?>
                            <?php foreach ($subAssDetails as $exp): ?>
                                <tr>
                                    <td><span class="badge bg-primary">Exp #<?php echo htmlspecialchars($exp['experiment_no']); ?></span></td>
                                    <td class="fw-bold"><?php echo htmlspecialchars($exp['experiment_title']); ?></td>
                                    <td class="text-center"><?php echo htmlspecialchars($exp['regularity_marks'] ?? '-'); ?></td>
                                    <td class="text-center"><?php echo htmlspecialchars($exp['conduction_marks'] ?? '-'); ?></td>
                                    <td class="text-center"><?php echo htmlspecialchars($exp['output_marks'] ?? '-'); ?></td>
                                    <td class="text-center"><?php echo htmlspecialchars($exp['viva_marks'] ?? '-'); ?></td>
                                    <td class="text-center fw-bold text-primary">
                                        <?php echo isset($exp['total_marks']) ? htmlspecialchars($exp['total_marks']) . ' / 25' : '<span class="badge bg-light text-muted">Pending</span>'; ?>
                                    </td>
                                    <td class="small text-muted"><?php echo htmlspecialchars($exp['remarks'] ?? '-'); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="8" class="text-center text-muted py-4">No experiment evaluations found for this subject.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php else: ?>
        <div class="card-custom p-5 text-center text-muted">
            <i class="bi bi-info-circle fs-2 d-block mb-2 text-success"></i>
            Select Academic Year, Semester, and Subject above, then click <strong>Fetch Report</strong> to view experiment assessment rubrics.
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
</script>
<script src="<?php echo BASE_URL; ?>assets/js/faculty_filter_chain.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    initFacultyFilterChain({
        yearId: 'ass_year_id',
        classCode: 'ass_class_code',
        semId: 'ass_sem_id',
        division: 'ass_division',
        subjectId: 'ass_subject_id',
        subjectDisplayId: 'ass_subject_display',
        batchId: 'ass_batch_id',
        practicalId: 'ass_practical_id',
        baseUrl: '<?php echo BASE_URL; ?>'
    });
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
