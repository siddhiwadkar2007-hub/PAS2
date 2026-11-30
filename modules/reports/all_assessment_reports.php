<?php
$pageTitle = "All Assessment Reports - Practical Assessment ERP";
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
    ? "JOIN assessments ass ON s.id = ass.student_id JOIN practicals p ON ass.practical_id = p.id"
    : "LEFT JOIN assessments ass ON s.id = ass.student_id LEFT JOIN practicals p ON ass.practical_id = p.id";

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
           COUNT(ass.id) AS total_evaluations,
           AVG(ass.total_marks) AS avg_assessment_score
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
$rows = $stmt->fetchAll();

// Fetch detailed experiment-wise assessment scores per student for modal view
$detailedQuery = "
    SELECT ass.student_id, p.experiment_no, p.experiment_title, p.practical_date, s.subject_name,
           ass.regularity_marks, ass.conduction_marks, ass.output_marks, ass.viva_marks, ass.total_marks, ass.remarks
    FROM assessments ass
    JOIN practicals p ON ass.practical_id = p.id
    JOIN subjects s ON p.subject_id = s.id
";
if ($userRole === 'student') {
    $detailedQuery .= " WHERE ass.student_id = (SELECT id FROM students WHERE user_id = " . (int)$currentUserId . ")";
    if ($subjectId > 0) {
        $detailedQuery .= " AND p.subject_id = " . (int)$subjectId;
    }
} elseif ($userRole === 'parent') {
    $detailedQuery .= " WHERE ass.student_id IN (SELECT student_id FROM parents WHERE user_id = " . (int)$currentUserId . ")";
    if ($subjectId > 0) {
        $detailedQuery .= " AND p.subject_id = " . (int)$subjectId;
    }
} else {
    if ($subjectId > 0) {
        $detailedQuery .= " WHERE p.subject_id = " . (int)$subjectId;
    }
}
$detailedQuery .= " ORDER BY p.experiment_no ASC";

$studentAssRaw = $pdo->query($detailedQuery)->fetchAll();
$studentAssMap = [];
foreach ($studentAssRaw as $d) {
    $studentAssMap[$d['student_id']][] = $d;
}
?>

<div class="container-fluid p-4">
    <div class="d-flex justify-content-between align-items-center mb-4 no-print">
        <div>
            <h4 class="fw-bold text-primary mb-1"><i class="bi bi-file-earmark-bar-graph me-2"></i> All Assessment Reports</h4>
            <p class="text-muted small mb-0">Overall &amp; subject-wise rubric evaluation report directory</p>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <button onclick="printReport()" class="btn btn-oxford"><i class="bi bi-printer me-1"></i> Print Report</button>
            <button onclick="saveReportAsPDF('All_Assessment_Reports')" class="btn btn-outline-danger"><i class="bi bi-file-earmark-pdf me-1"></i> Save as PDF</button>
            <button onclick="exportTableToExcel('allAssReportTable', 'All_Assessment_Reports')" class="btn btn-outline-success"><i class="bi bi-file-earmark-excel me-1"></i> Save as Excel</button>
        </div>
    </div>

    <!-- Filter Bar Card -->
    <div class="card-custom p-4 mb-4 no-print">
        <form method="GET" action="all_assessment_reports.php" class="row g-3 align-items-end">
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
                <label class="form-label font-weight-bold">Semester</label>
                <select name="sem_id" class="form-select">
                    <option value="">-- All Semesters --</option>
                    <?php foreach ($semesters as $sm): ?>
                        <option value="<?php echo $sm['id']; ?>" <?php echo ($semId == $sm['id']) ? 'selected' : ''; ?>><?php echo htmlspecialchars($sm['sem_label']); ?></option>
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
                <a href="all_assessment_reports.php" class="btn btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>

    <!-- Summary Report Table Card -->
    <div class="card-custom p-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <div class="text-muted small">
                Showing <strong><?php echo min($offset + 1, $totalRecords); ?></strong> to <strong><?php echo min($offset + $limit, $totalRecords); ?></strong> of <strong><?php echo $totalRecords; ?></strong> assessment report records
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" id="allAssReportTable">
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
                                <td><span class="badge bg-info text-dark"><?php echo htmlspecialchars($r['batch_name'] ?? 'Batch C1'); ?></span></td>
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
                        <tr><td colspan="8" class="text-center text-muted py-4">No student assessment records found.</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <?php renderPagination($page, $totalPages, 'all_assessment_reports.php', $_GET); ?>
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
