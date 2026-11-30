<?php
$pageTitle = "View Assessment - Practical Assessment ERP";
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

// Check visibility for student/parent roles
if (in_array($userRole, ['student', 'parent']) && !isAssessmentVisibilityEnabled()) {
    echo '<div class="container-fluid p-4"><div class="alert alert-warning p-4 shadow-sm text-center card-custom"><i class="bi bi-lock-fill fs-1 text-warning d-block mb-2"></i><h4 class="fw-bold">Assessment &amp; Marksheet Access Disabled</h4><p class="mb-0 text-dark">Assessment and Marksheet access has not been enabled by the Admin/HOD.</p></div></div>';
    require_once __DIR__ . '/../../includes/footer.php';
    exit();
}

// -------------------------------------------------------------------------------------
// STUDENT & PARENT ROLE VIEW
// -------------------------------------------------------------------------------------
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
        $studentId = $student['id'] ?? 0;
    } else {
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
    }

    // Fetch assessment records per subject for student
    $assStmt = $pdo->prepare("
        SELECT a.regularity_marks, a.conduction_marks, a.output_marks, a.viva_marks, a.total_marks, a.remarks,
               p.experiment_no, p.experiment_title, p.practical_date, s.id AS subject_id, s.subject_code, s.subject_name
        FROM assessments a
        JOIN practicals p ON a.practical_id = p.id
        JOIN subjects s ON p.subject_id = s.id
        WHERE a.student_id = ?
        ORDER BY s.subject_code ASC, p.experiment_no ASC
    ");
    $assStmt->execute([$studentId]);
    $assRecords = $assStmt->fetchAll();

    // Fetch all enrolled subjects for student's academic year and semester
    $studentYearId = (int)($student['academic_year_id'] ?? 1);
    $studentSemId = (int)($student['semester_id'] ?? 1);

    $subStmt = $pdo->prepare("
        SELECT id AS subject_id, subject_code, subject_name 
        FROM subjects 
        WHERE academic_year_id = ? AND semester_id = ? 
        ORDER BY subject_code ASC
    ");
    $subStmt->execute([$studentYearId, $studentSemId]);
    $allStudentSubjects = $subStmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($allStudentSubjects)) {
        $allStudentSubjects = $pdo->query("SELECT id AS subject_id, subject_code, subject_name FROM subjects ORDER BY subject_code ASC")->fetchAll(PDO::FETCH_ASSOC);
    }

    // Initialize subject evaluation groups
    $assBySubject = [];
    foreach ($allStudentSubjects as $sItem) {
        $assBySubject[$sItem['subject_id']] = [
            'subject_code' => $sItem['subject_code'],
            'subject_name' => $sItem['subject_name'],
            'records' => []
        ];
    }

    // Populate with actual assessment records
    foreach ($assRecords as $rec) {
        $assBySubject[$rec['subject_id']]['subject_code'] = $rec['subject_code'];
        $assBySubject[$rec['subject_id']]['subject_name'] = $rec['subject_name'];
        $assBySubject[$rec['subject_id']]['records'][] = $rec;
    }
    ?>

    <div class="container-fluid p-4">
        <!-- Student Assessment Welcome Header -->
        <div class="card-custom p-4 mb-4 bg-primary text-white" style="background: linear-gradient(135deg, #002147 0%, #0f2c59 100%);">
            <div class="row align-items-center">
                <div class="col-md-8">
                    <h3 class="fw-bold mb-1"><i class="bi bi-award-fill me-2"></i> My Assessment Performance</h3>
                    <p class="mb-0 text-white-50 fs-6">
                        Student: <strong><?php echo htmlspecialchars($student['name'] ?? '-'); ?></strong> | ZPRN: <strong><?php echo htmlspecialchars($student['prn'] ?? '-'); ?></strong> | Roll No: <strong><?php echo htmlspecialchars($student['roll_no'] ?? '-'); ?></strong>
                    </p>
                </div>
                <div class="col-md-4 text-md-end mt-3 mt-md-0">
                    <button onclick="printReport()" class="btn btn-light text-primary fw-bold shadow-sm me-1"><i class="bi bi-printer me-1"></i> Print</button>
                    <button onclick="saveReportAsPDF('My_Assessment_Report')" class="btn btn-outline-light fw-bold"><i class="bi bi-file-earmark-pdf me-1"></i> Save PDF</button>
                </div>
            </div>
        </div>

        <!-- Subject Evaluation Cards Grid -->
        <div class="row g-4 mb-4">
            <?php if (!empty($assBySubject)): ?>
                <?php foreach ($assBySubject as $subId => $subData): 
                    $subCode = $subData['subject_code'];
                    $subName = $subData['subject_name'];
                    $recs = $subData['records'];
                    $expCount = count($recs);
                    $sumScore = 0;
                    foreach ($recs as $r) { $sumScore += (int)$r['total_marks']; }
                    $avgScore = ($expCount > 0) ? round($sumScore / $expCount, 1) : 0;
                    $pct = ($expCount > 0) ? round(($avgScore / 25) * 100, 1) : 0;
                ?>
                    <div class="col-md-6 col-xl-4">
                        <div class="card-custom p-4 h-100 d-flex flex-column justify-content-between">
                            <div>
                                <div class="d-flex justify-content-between align-items-start mb-3">
                                    <div>
                                        <span class="badge bg-primary px-3 py-2 fs-7 mb-2"><?php echo htmlspecialchars($subCode); ?></span>
                                        <h6 class="fw-bold text-dark mb-0"><?php echo htmlspecialchars($subName); ?></h6>
                                    </div>
                                    <?php if ($expCount > 0): ?>
                                        <span class="badge <?php echo ($pct >= 75) ? 'bg-success' : (($pct >= 60) ? 'bg-warning text-dark' : 'bg-danger'); ?> fs-6 px-3 py-2">
                                            <?php echo $pct; ?>%
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary-subtle text-secondary border px-2.5 py-1.5 fs-8">
                                            Pending Evaluation
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <div class="row text-center border-top border-bottom py-2 my-3 g-2">
                                    <div class="col-6 border-end">
                                        <small class="text-muted d-block">Evaluated Exps</small>
                                        <strong class="fs-6"><?php echo $expCount; ?> Exps</strong>
                                    </div>
                                    <div class="col-6">
                                        <small class="text-muted d-block">Avg Score (/25)</small>
                                        <strong class="fs-6 text-primary"><?php echo $avgScore; ?></strong>
                                    </div>
                                </div>
                            </div>
                            <button class="btn btn-oxford btn-sm w-100 fw-bold mt-2 shadow-sm" data-bs-toggle="modal" data-bs-target="#studentAssSubModal_<?php echo $subId; ?>">
                                <i class="bi bi-eye me-1"></i> View Details
                            </button>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="col-12">
                    <div class="card-custom p-4 text-center text-muted">
                        <i class="bi bi-journal-x display-4 d-block mb-2"></i>
                        <h5>No Enrolled Subjects Found</h5>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Modals rendered outside grid container to prevent Bootstrap backdrop stacking issues -->
    <?php if (!empty($assBySubject)): ?>
        <?php foreach ($assBySubject as $subId => $subData): 
            $subCode = $subData['subject_code'];
            $subName = $subData['subject_name'];
            $recs = $subData['records'];
        ?>
            <div class="modal fade" id="studentAssSubModal_<?php echo $subId; ?>" tabindex="-1" aria-hidden="true" style="z-index: 1060;">
                <div class="modal-dialog modal-lg modal-dialog-centered">
                    <div class="modal-content shadow-lg border-0">
                        <div class="modal-header bg-oxford text-white">
                            <div>
                                <h5 class="modal-title fw-bold mb-0 text-white">
                                    <i class="bi bi-file-earmark-text me-2"></i> <?php echo htmlspecialchars($subName); ?> (<?php echo htmlspecialchars($subCode); ?>)
                                </h5>
                                <small class="text-white-50 fs-8">Practical Experiment Evaluation Scores &amp; Feedback Details</small>
                            </div>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body p-3">
                            <?php if (!empty($recs)): ?>
                                <div class="table-responsive">
                                    <table class="table table-bordered table-hover align-middle text-center mb-0" style="font-size: 0.85rem;">
                                        <thead class="table-light text-uppercase fw-bold" style="font-size: 0.78rem;">
                                            <tr>
                                                <th style="width: 70px;">Exp #</th>
                                                <th class="text-start">Experiment Title</th>
                                                <th style="width: 65px;">Reg (5)</th>
                                                <th style="width: 75px;">Cond (10)</th>
                                                <th style="width: 65px;">Out (5)</th>
                                                <th style="width: 65px;">Viva (5)</th>
                                                <th style="width: 95px;">Total (/25)</th>
                                                <th class="text-start">Remarks</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($recs as $r): ?>
                                                <tr>
                                                    <td><span class="badge bg-secondary-subtle text-dark font-monospace">Exp <?php echo $r['experiment_no']; ?></span></td>
                                                    <td class="text-start fw-bold text-dark"><?php echo htmlspecialchars($r['experiment_title']); ?></td>
                                                    <td><?php echo (int)$r['regularity_marks']; ?></td>
                                                    <td><?php echo (int)$r['conduction_marks']; ?></td>
                                                    <td><?php echo (int)$r['output_marks']; ?></td>
                                                    <td><?php echo (int)$r['viva_marks']; ?></td>
                                                    <td>
                                                        <?php if ((int)$r['total_marks'] > 0): ?>
                                                            <strong class="text-primary fs-7"><?php echo (int)$r['total_marks']; ?> / 25</strong>
                                                        <?php else: ?>
                                                            <span class="badge bg-danger-subtle text-danger border border-danger-subtle px-2 py-1">0 / 25</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td class="text-start small text-muted"><?php echo htmlspecialchars($r['remarks'] ?? '-'); ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            <?php else: ?>
                                <div class="text-center py-4 text-muted">
                                    <i class="bi bi-journal-x fs-2 d-block mb-2"></i>
                                    No experiment evaluation scores logged for this subject yet.
                                </div>
                            <?php endif; ?>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        document.querySelectorAll('.modal').forEach(function(modalEl) {
            document.body.appendChild(modalEl);
        });
    });
    </script>

    <?php 
    require_once __DIR__ . '/../../includes/footer.php';
    return;
}

// -------------------------------------------------------------------------------------
// FACULTY ROLE: Dedicated Practical Assessment Verification & Editing Page
// -------------------------------------------------------------------------------------
if ($userRole === 'faculty') {
    // Handle POST: Edit Assessment
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit_assessment') {
        $stId = (int)($_POST['student_id'] ?? 0);
        $pracId = (int)($_POST['practical_id'] ?? 0);
        $reg = min(5, max(0, (int)($_POST['regularity_marks'] ?? 0)));
        $cond = min(10, max(0, (int)($_POST['conduction_marks'] ?? 0)));
        $out = min(5, max(0, (int)($_POST['output_marks'] ?? 0)));
        $viva = min(5, max(0, (int)($_POST['viva_marks'] ?? 0)));
        $rem = sanitizeInput($_POST['remarks'] ?? 'Evaluated');
        $tot = $reg + $cond + $out + $viva;

        // Verify permission: practical must belong to faculty's assigned subject
        $checkStmt = $pdo->prepare("
            SELECT p.id, s.subject_name, p.experiment_title, st.name AS student_name 
            FROM practicals p 
            JOIN subject_faculty sf ON p.subject_id = sf.subject_id 
            JOIN students st ON st.id = ?
            JOIN subjects s ON p.subject_id = s.id
            WHERE p.id = ? AND sf.faculty_user_id = ?
        ");
        $checkStmt->execute([$stId, $pracId, $userId]);
        $permCheck = $checkStmt->fetch();

        if ($permCheck) {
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
            $stmt->execute([$pracId, $stId, $reg, $cond, $out, $viva, $tot, $rem, $userId]);

            if (function_exists('logAudit')) {
                logAudit('EDIT_ASSESSMENT', "Updated assessment for {$permCheck['student_name']} to Total {$tot}/25 for experiment {$permCheck['experiment_title']}");
            }
            $alertMessage = "Assessment marks for <strong>" . htmlspecialchars($permCheck['student_name']) . "</strong> updated successfully (Total: <strong>{$tot}/25</strong>)!";
            $alertType = "success";
        } else {
            $alertMessage = "Access Denied: You can only edit assessment scores for your assigned subjects!";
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

    // Selected Filter Values
    $selectedYearId = isset($_GET['year_id']) ? (int)$_GET['year_id'] : 0;
    $selectedClassCode = isset($_GET['class_code']) ? trim($_GET['class_code']) : 'ALL';
    $selectedSemId = isset($_GET['sem_id']) ? (int)$_GET['sem_id'] : 0;
    $selectedSubjectId = isset($_GET['subject_id']) ? (int)$_GET['subject_id'] : (int)($facultySubIds[0] ?? 0);
    $selectedPracticalId = isset($_GET['practical_id']) ? (int)$_GET['practical_id'] : 0;
    $selectedBatchId = isset($_GET['batch_id']) ? (int)$_GET['batch_id'] : 0;
    $selectedDiv = isset($_GET['division']) ? trim($_GET['division']) : 'ALL';
    $searchQ = isset($_GET['q']) ? trim($_GET['q']) : '';

    if ($selectedSubjectId == 0 && !empty($facultySubIds)) {
        $selectedSubjectId = (int)$facultySubIds[0];
    }

    // Fetch subjects for dropdown
    $subjects = $facultySubjects;
    if (empty($subjects)) {
        $subjects = $pdo->query("SELECT * FROM subjects ORDER BY subject_name ASC")->fetchAll();
    }

    // Fetch Experiments for assigned subject
    $expQuery = "SELECT id, experiment_no, experiment_title, practical_date FROM practicals WHERE 1=1";
    $expParams = [];
    if ($selectedSubjectId > 0) {
        $expQuery .= " AND subject_id = ?";
        $expParams[] = $selectedSubjectId;
    }
    $expQuery .= " ORDER BY experiment_no ASC";
    $expStmt = $pdo->prepare($expQuery);
    $expStmt->execute($expParams);
    $practicals = $expStmt->fetchAll();

    if ($selectedPracticalId == 0 && !empty($practicals)) {
        $selectedPracticalId = (int)$practicals[0]['id'];
    }

    // Practical Info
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

    // Fetch Assessment Student Records for selected practical & batch
    $studentsList = [];
    if ($selectedPracticalId > 0) {
        $stWhere = " WHERE 1=1 ";
        $params = [];
        if ($selectedBatchId > 0) {
            $stWhere .= " AND st.batch_id = ? ";
            $params[] = $selectedBatchId;
        }
        if ($selectedDiv !== 'ALL') {
            $stWhere .= " AND st.division = ? ";
            $params[] = $selectedDiv;
        }
        if (!empty($searchQ)) {
            $stWhere .= " AND (st.name LIKE ? OR st.prn LIKE ? OR st.roll_no LIKE ?) ";
            $params[] = "%$searchQ%";
            $params[] = "%$searchQ%";
            $params[] = "%$searchQ%";
        }

        $stQuery = "
            SELECT st.id AS student_id, st.name AS student_name, st.prn, st.roll_no, b.batch_name, 
                   ass.id AS assessment_id, ass.regularity_marks, ass.conduction_marks, ass.output_marks, ass.viva_marks, ass.total_marks, ass.remarks 
            FROM students st 
            LEFT JOIN batches b ON st.batch_id = b.id 
            LEFT JOIN assessments ass ON ass.practical_id = {$selectedPracticalId} AND ass.student_id = st.id 
            {$stWhere} 
            ORDER BY CAST(st.roll_no AS UNSIGNED) ASC
        ";
        $stStmt = $pdo->prepare($stQuery);
        $stStmt->execute($params);
        $studentsList = $stStmt->fetchAll();
    }

    // Summary Statistics
    $totalStudents = count($studentsList);
    $evaluatedCount = 0;
    foreach ($studentsList as $st) {
        if ($st['total_marks'] !== null) $evaluatedCount++;
    }

    // Pagination
    $page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
    $perPage = 10;
    $totalItems = $totalStudents;
    $totalPages = max(1, ceil($totalItems / $perPage));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $perPage;

    $paginatedStudents = array_slice($studentsList, $offset, $perPage);
    ?>

    <div class="container-fluid p-4">
        <?php if (!empty($alertMessage)): ?>
            <div class="alert alert-<?php echo $alertType; ?> alert-dismissible fade show shadow-sm" role="alert">
                <i class="bi bi-info-circle-fill me-2"></i><?php echo $alertMessage; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>

        <!-- Welcome Banner -->
        <div class="card-custom p-4 mb-4 text-white" style="background: linear-gradient(135deg, #002147 0%, #0f2c59 100%);">
            <div class="row align-items-center">
                <div class="col-md-7">
                    <h3 class="fw-bold mb-1"><i class="bi bi-file-earmark-bar-graph-fill me-2"></i> Student Assessment Monitoring</h3>
                    <p class="mb-0 text-white-50 fs-6">
                        Experiment Rubric Evaluation Tracking &amp; Academic Performance Diagnostics | <?php echo INSTITUTE_NAME; ?>
                    </p>
                </div>
                <div class="col-md-5 text-md-end mt-3 mt-md-0 d-flex gap-2 justify-content-md-end flex-wrap no-print">
                    <button onclick="printReport()" class="btn btn-sm btn-light text-primary fw-bold shadow-sm">
                        <i class="bi bi-printer me-1"></i> Print Page
                    </button>
                    <button onclick="saveReportAsPDF('Faculty_Assessment_Report')" class="btn btn-sm btn-outline-light fw-bold">
                        <i class="bi bi-file-earmark-pdf me-1"></i> Save as PDF
                    </button>
                </div>
            </div>
        </div>

        <!-- Filter Controls Card: Academic Year -> Class -> Semester -> Division -> Subject -> Batch -> Experiment -> Fetch -->
        <div class="card-custom p-4 mb-4 no-print">
            <form method="GET" action="view_assessment.php" class="row g-3 align-items-end">
                <!-- 1. Academic Year -->
                <div class="col-md-2">
                    <label class="form-label fw-bold small text-muted">Academic Year</label>
                    <select name="year_id" id="vass_year_id" class="form-select">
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
                    <select name="class_code" id="vass_class_code" class="form-select">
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
                    <select name="sem_id" id="vass_sem_id" class="form-select">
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
                    <select name="division" id="vass_division" class="form-select">
                        <option value="ALL" <?php echo ($selectedDiv === 'ALL') ? 'selected' : ''; ?>>All</option>
                        <option value="A" <?php echo ($selectedDiv === 'A') ? 'selected' : ''; ?>>A</option>
                        <option value="B" <?php echo ($selectedDiv === 'B') ? 'selected' : ''; ?>>B</option>
                        <option value="C" <?php echo ($selectedDiv === 'C') ? 'selected' : ''; ?>>C</option>
                        <option value="D" <?php echo ($selectedDiv === 'D') ? 'selected' : ''; ?>>D</option>
                    </select>
                </div>

                <!-- 5. Subject (Auto-mapped / Locked for Faculty) -->
                <div class="col-md-2">
                    <label class="form-label fw-bold small text-muted"><i class="bi bi-lock-fill text-warning me-1"></i> Subject (Assigned)</label>
                    <select name="subject_id" id="vass_subject_id" class="form-select fw-bold">
                        <option value="0" <?php echo ($selectedSubjectId == 0) ? 'selected' : ''; ?>>-- Select Subject --</option>
                        <?php foreach ($subjects as $sb): ?>
                            <option value="<?php echo $sb['id']; ?>" <?php echo ($selectedSubjectId == $sb['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($sb['subject_name'] . ' (' . $sb['subject_code'] . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <input type="text" id="vass_subject_display" class="form-control bg-light fw-bold text-primary small mt-1" value="Loading..." readonly style="display: none;">
                </div>

                <!-- 6. Batch -->
                <div class="col-md-1">
                    <label class="form-label fw-bold small text-muted">Batch</label>
                    <select name="batch_id" id="vass_batch_id" class="form-select">
                        <option value="0" <?php echo ($selectedBatchId == 0) ? 'selected' : ''; ?>>All</option>
                        <?php foreach ($batches as $b): ?>
                            <option value="<?php echo $b['id']; ?>" <?php echo ($selectedBatchId == $b['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($b['batch_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- 7. Experiment -->
                <div class="col-md-2">
                    <label class="form-label fw-bold small text-muted">Experiment</label>
                    <select name="practical_id" id="vass_practical_id" class="form-select fw-bold">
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
                    <button type="submit" name="fetch_students" value="1" class="btn btn-oxford w-100 fw-bold">
                        <i class="bi bi-funnel-fill"></i> Fetch
                    </button>
                </div>
            </form>

            <!-- Search Bar Row -->
            <div class="row mt-3 pt-3 border-top align-items-center">
                <div class="col-md-8">
                    <form method="GET" action="view_assessment.php" class="d-flex gap-2">
                        <input type="hidden" name="year_id" value="<?php echo $selectedYearId; ?>">
                        <input type="hidden" name="sem_id" value="<?php echo $selectedSemId; ?>">
                        <input type="hidden" name="class_code" value="<?php echo htmlspecialchars($selectedClassCode); ?>">
                        <input type="hidden" name="division" value="<?php echo htmlspecialchars($selectedDiv); ?>">
                        <input type="hidden" name="subject_id" value="<?php echo $selectedSubjectId; ?>">
                        <input type="hidden" name="practical_id" value="<?php echo $selectedPracticalId; ?>">
                        <input type="hidden" name="batch_id" value="<?php echo $selectedBatchId; ?>">
                        
                        <div class="input-group">
                            <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
                            <input type="text" name="q" class="form-control" placeholder="Search by Student Name, ZPRN, or Roll No..." value="<?php echo htmlspecialchars($searchQ); ?>" id="facAssSearchInput" onkeyup="filterFacAssTable()">
                        </div>
                        <button type="submit" class="btn btn-primary px-3">Search</button>
                    </form>
                </div>
                <div class="col-md-4 text-end">
                    <span class="text-muted small">Showing <strong><?php echo count($paginatedStudents); ?></strong> of <strong><?php echo $totalStudents; ?></strong> students (Evaluated: <strong><?php echo $evaluatedCount; ?></strong>)</span>
                </div>
            </div>
        </div>

        <?php if ($pracInfo): ?>
            <!-- Practical Summary Header Card -->
            <div class="card-custom p-4 mb-4 bg-light border">
                <div class="row align-items-center g-3">
                    <div class="col-md-8">
                        <span class="badge bg-primary px-3 py-2 fs-7 mb-2"><?php echo htmlspecialchars($pracInfo['subject_code']); ?> — <?php echo htmlspecialchars($pracInfo['subject_name']); ?></span>
                        <h4 class="fw-bold text-dark mb-1">Exp #<?php echo $pracInfo['experiment_no']; ?>: <?php echo htmlspecialchars($pracInfo['experiment_title']); ?></h4>
                        <div class="d-flex flex-wrap gap-3 text-muted small mt-2">
                            <span>Batch: <strong class="text-dark"><?php echo ($selectedBatchId > 0) ? htmlspecialchars($batches[array_search($selectedBatchId, array_column($batches, 'id'))]['batch_name'] ?? 'Batch') : 'All Batches'; ?></strong></span>
                            <span>Division: <strong class="text-dark"><?php echo htmlspecialchars($selectedDiv); ?></strong></span>
                            <span>Date: <strong><?php echo htmlspecialchars($pracInfo['practical_date']); ?></strong></span>
                        </div>
                    </div>
                    <div class="col-md-4 text-md-end">
                        <div class="p-3 bg-white border rounded text-center shadow-sm">
                            <small class="text-muted d-block uppercase fw-bold">Evaluation Progress</small>
                            <span class="fs-4 fw-bold text-primary"><?php echo $evaluatedCount; ?> / <?php echo $totalStudents; ?></span>
                            <small class="d-block text-muted">Students Evaluated</small>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Rubric Evaluation Table: Roll No., ZPRN, Student Name, Regularity (5), Conduction (10), Output (5), Viva (5), Total (25), Action -->
            <div class="card-custom p-4 mb-4">
                <div class="table-responsive">
                    <table class="table table-bordered table-hover align-middle mb-0" id="facAssTable">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 80px;" class="text-center">Roll No</th>
                                <th style="width: 120px;">ZPRN</th>
                                <th>Student Name</th>
                                <th style="width: 110px;" class="text-center">Regularity (5)</th>
                                <th style="width: 130px;" class="text-center">Conduction (10)</th>
                                <th style="width: 110px;" class="text-center">Output (5)</th>
                                <th style="width: 100px;" class="text-center">Viva (5)</th>
                                <th style="width: 100px;" class="text-center">Total (25)</th>
                                <th style="width: 90px;" class="text-center">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($paginatedStudents)): ?>
                                <?php foreach ($paginatedStudents as $st): ?>
                                    <?php 
                                    $stId = $st['student_id'];
                                    $reg = (int)($st['regularity_marks'] ?? 0);
                                    $cond = (int)($st['conduction_marks'] ?? 0);
                                    $out = (int)($st['output_marks'] ?? 0);
                                    $viva = (int)($st['viva_marks'] ?? 0);
                                    $tot = ($st['total_marks'] !== null) ? (int)$st['total_marks'] : ($reg + $cond + $out + $viva);
                                    $isEvaluated = ($st['total_marks'] !== null);
                                    ?>
                                    <tr class="fac-ass-row">
                                        <td class="text-center fw-bold"><span class="badge bg-secondary"><?php echo htmlspecialchars($st['roll_no']); ?></span></td>
                                        <td><span class="badge bg-primary"><?php echo htmlspecialchars($st['prn']); ?></span></td>
                                        <td><strong class="text-dark"><?php echo htmlspecialchars($st['student_name']); ?></strong></td>
                                        <td class="text-center fw-bold text-dark"><?php echo $reg; ?> / 5</td>
                                        <td class="text-center fw-bold text-dark"><?php echo $cond; ?> / 10</td>
                                        <td class="text-center fw-bold text-dark"><?php echo $out; ?> / 5</td>
                                        <td class="text-center fw-bold text-dark"><?php echo $viva; ?> / 5</td>
                                        <td class="text-center fw-bold fs-6 <?php echo ($tot >= 19) ? 'text-success' : (($tot >= 15) ? 'text-warning text-dark' : 'text-danger'); ?>">
                                            <?php echo $tot; ?> / 25
                                        </td>
                                        <td class="text-center">
                                            <button type="button" class="btn btn-sm btn-outline-warning fw-bold px-3" data-bs-toggle="modal" data-bs-target="#facEditAssModal_<?php echo $stId; ?>">
                                                <i class="bi bi-pencil-square me-1"></i> Edit
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="9" class="text-center text-muted py-4">No student assessment records found.</td>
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

            <!-- Modals Section for Editing Assessment Scores -->
            <?php foreach ($paginatedStudents as $st): ?>
                <?php 
                $stId = $st['student_id'];
                $reg = (int)($st['regularity_marks'] ?? 0);
                $cond = (int)($st['conduction_marks'] ?? 0);
                $out = (int)($st['output_marks'] ?? 0);
                $viva = (int)($st['viva_marks'] ?? 0);
                $tot = ($st['total_marks'] !== null) ? (int)$st['total_marks'] : ($reg + $cond + $out + $viva);
                $remarks = $st['remarks'] ?? 'Evaluated';
                ?>
                <div class="modal fade" id="facEditAssModal_<?php echo $stId; ?>" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog modal-dialog-centered">
                        <div class="modal-content">
                            <form method="POST" action="view_assessment.php">
                                <input type="hidden" name="action" value="edit_assessment">
                                <input type="hidden" name="student_id" value="<?php echo $stId; ?>">
                                <input type="hidden" name="practical_id" value="<?php echo $selectedPracticalId; ?>">
                                <input type="hidden" name="year_id" value="<?php echo $selectedYearId; ?>">
                                <input type="hidden" name="sem_id" value="<?php echo $selectedSemId; ?>">
                                <input type="hidden" name="class_code" value="<?php echo htmlspecialchars($selectedClassCode); ?>">
                                <input type="hidden" name="division" value="<?php echo htmlspecialchars($selectedDiv); ?>">
                                <input type="hidden" name="subject_id" value="<?php echo $selectedSubjectId; ?>">
                                <input type="hidden" name="batch_id" value="<?php echo $selectedBatchId; ?>">

                                <div class="modal-header bg-warning text-dark">
                                    <h5 class="modal-title fw-bold">
                                        <i class="bi bi-pencil-square me-2"></i> Edit Student Assessment Scores
                                    </h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                </div>
                                <div class="modal-body">
                                    <div class="card-custom p-3 bg-light border mb-3">
                                        <div class="mb-1"><span class="text-muted small d-block">Student Name:</span><strong class="fs-6 text-dark"><?php echo htmlspecialchars($st['student_name']); ?></strong></div>
                                        <div class="mb-1"><span class="text-muted small d-block">ZPRN / Roll No:</span><strong class="text-primary"><?php echo htmlspecialchars($st['prn']); ?></strong> (Roll No: <?php echo htmlspecialchars($st['roll_no']); ?>)</div>
                                        <div><span class="text-muted small d-block">Subject &amp; Experiment:</span><strong><?php echo htmlspecialchars($pracInfo['subject_code'] ?? ''); ?> — Exp #<?php echo htmlspecialchars($pracInfo['experiment_no'] ?? ''); ?></strong></div>
                                    </div>
                                    
                                    <div class="row g-3">
                                        <!-- Regularity (5) Dropdown -->
                                        <div class="col-md-6">
                                            <label class="form-label fw-bold small text-muted">Regularity (5)</label>
                                            <select name="regularity_marks" class="form-select edit-score-reg-<?php echo $stId; ?>" onchange="updateEditTotal(<?php echo $stId; ?>)">
                                                <option value="5" <?php echo ($reg == 5) ? 'selected' : ''; ?>>Present (5)</option>
                                                <option value="0" <?php echo ($reg == 0) ? 'selected' : ''; ?>>Absent (0)</option>
                                            </select>
                                        </div>

                                        <!-- Conduction (10) Dropdown -->
                                        <div class="col-md-6">
                                            <label class="form-label fw-bold small text-muted">Conduction (10)</label>
                                            <select name="conduction_marks" class="form-select edit-score-cond-<?php echo $stId; ?>" onchange="updateEditTotal(<?php echo $stId; ?>)">
                                                <option value="10" <?php echo ($cond == 10) ? 'selected' : ''; ?>>Present &amp; Performed (10)</option>
                                                <option value="7" <?php echo ($cond == 7) ? 'selected' : ''; ?>>Present but Not Performed (7)</option>
                                                <option value="5" <?php echo ($cond == 5) ? 'selected' : ''; ?>>Absent but Performed Later (5)</option>
                                                <option value="0" <?php echo ($cond == 0) ? 'selected' : ''; ?>>Absent &amp; Not Performed (0)</option>
                                            </select>
                                        </div>

                                        <!-- Output (5) Dropdown -->
                                        <div class="col-md-6">
                                            <label class="form-label fw-bold small text-muted">Output (5)</label>
                                            <select name="output_marks" class="form-select edit-score-out-<?php echo $stId; ?>" onchange="updateEditTotal(<?php echo $stId; ?>)">
                                                <option value="5" <?php echo ($out == 5) ? 'selected' : ''; ?>>Present &amp; Output Obtained (5)</option>
                                                <option value="3" <?php echo ($out == 3) ? 'selected' : ''; ?>>Present but Output Not Obtained (3)</option>
                                                <option value="2" <?php echo ($out == 2) ? 'selected' : ''; ?>>Absent but Performed Later (2)</option>
                                                <option value="0" <?php echo ($out == 0) ? 'selected' : ''; ?>>Absent &amp; Not Performed (0)</option>
                                            </select>
                                        </div>

                                        <!-- Viva (5) Dropdown -->
                                        <div class="col-md-6">
                                            <label class="form-label fw-bold small text-muted">Viva (5)</label>
                                            <select name="viva_marks" class="form-select edit-score-viva-<?php echo $stId; ?>" onchange="updateEditTotal(<?php echo $stId; ?>)">
                                                <option value="5" <?php echo ($viva == 5) ? 'selected' : ''; ?>>Checked on Same Day (5)</option>
                                                <option value="4" <?php echo ($viva == 4) ? 'selected' : ''; ?>>Checked Within 7 Days (4)</option>
                                                <option value="3" <?php echo ($viva == 3) ? 'selected' : ''; ?>>Checked After 7 Days (3)</option>
                                                <option value="0" <?php echo ($viva == 0) ? 'selected' : ''; ?>>Not Checked / Absent (0)</option>
                                            </select>
                                        </div>

                                        <!-- Total Score Box -->
                                        <div class="col-12">
                                            <div class="p-3 bg-light rounded text-center border">
                                                <small class="text-muted d-block uppercase fw-bold">Total Marks Calculated</small>
                                                <span id="editTotalDisplay_<?php echo $stId; ?>" class="fs-4 fw-bold text-primary"><?php echo $tot; ?> / 25</span>
                                            </div>
                                        </div>

                                        <!-- Faculty Remarks -->
                                        <div class="col-12">
                                            <label class="form-label fw-bold small text-muted">Faculty Remarks</label>
                                            <input type="text" name="remarks" class="form-control" value="<?php echo htmlspecialchars($remarks); ?>" placeholder="Remarks...">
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
                <i class="bi bi-journal-x display-4 d-block mb-2"></i>
                <h5>No Practical Experiment Selected</h5>
                <p class="mb-0 small">Please select a practical experiment from the filter bar above and click <strong>Fetch</strong>.</p>
            </div>
        <?php endif; ?>
    </div>

    <script>
    function updateEditTotal(studentId) {
        const regElem = document.querySelector('.edit-score-reg-' + studentId);
        const condElem = document.querySelector('.edit-score-cond-' + studentId);
        const outElem = document.querySelector('.edit-score-out-' + studentId);
        const vivaElem = document.querySelector('.edit-score-viva-' + studentId);
        
        const reg = parseInt(regElem ? regElem.value : 0) || 0;
        const cond = parseInt(condElem ? condElem.value : 0) || 0;
        const out = parseInt(outElem ? outElem.value : 0) || 0;
        const viva = parseInt(vivaElem ? vivaElem.value : 0) || 0;
        
        const tot = reg + cond + out + viva;
        const dispElem = document.getElementById('editTotalDisplay_' + studentId);
        if (dispElem) {
            dispElem.textContent = tot + ' / 25';
        }
    }

    function filterFacAssTable() {
        const input = document.getElementById("facAssSearchInput");
        const filter = input.value.toUpperCase();
        const table = document.getElementById("facAssTable");
        if (!table) return;
        const tr = table.getElementsByClassName("fac-ass-row");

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
// STAFF ROLES: GFM, Class Teacher, Faculty, HOD, Admin -> Student Assessment Monitoring Page
// -------------------------------------------------------------------------------------

// Reference data for filters
// Reference data for filters
$years = $pdo->query("SELECT * FROM academic_years ORDER BY id DESC")->fetchAll();
$semesters = $pdo->query("SELECT * FROM semesters ORDER BY sem_number ASC")->fetchAll();
if ($userRole === 'faculty') {
    $facSubStmt = $pdo->prepare("SELECT s.* FROM subjects s JOIN subject_faculty sf ON s.id = sf.subject_id WHERE sf.faculty_user_id = ? ORDER BY s.subject_name ASC");
    $facSubStmt->execute([$userId]);
    $subjects = $facSubStmt->fetchAll();
} else {
    $subjects = $pdo->query("SELECT * FROM subjects ORDER BY subject_name ASC")->fetchAll();
}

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
$selectedPracticalId = isset($_GET['practical_id']) ? (int)$_GET['practical_id'] : 0;
$selectedBatchId = isset($_GET['batch_id']) ? (int)$_GET['batch_id'] : 0;
$selectedDivision = isset($_GET['division']) ? trim($_GET['division']) : 'ALL';
$searchQ = isset($_GET['q']) ? trim($_GET['q']) : '';

if (!in_array($userRole, ['gfm', 'class_teacher']) && $selectedSubjectId == 0 && !empty($subjects) && !isset($_GET['subject_id'])) {
    $selectedSubjectId = (int)($subjects[0]['id'] ?? 0);
}

// Calculate assigned subject display text for faculty
$assignedSubDisplay = 'Assigned Subject';
if ($selectedSubjectId > 0) {
    foreach ($subjects as $sb) {
        if ($sb['id'] == $selectedSubjectId) {
            $assignedSubDisplay = $sb['subject_name'] . ' (' . $sb['subject_code'] . ')';
            break;
        }
    }
} elseif (!empty($subjects)) {
    $assignedSubDisplay = $subjects[0]['subject_name'] . ' (' . $subjects[0]['subject_code'] . ')';
}

// Fetch Experiments for dropdown
if (in_array($userRole, ['gfm', 'class_teacher'])) {
    if ($selectedSubjectId > 0) {
        $expStmt = $pdo->prepare("SELECT id, experiment_no, experiment_title FROM practicals WHERE subject_id = ? ORDER BY experiment_no ASC");
        $expStmt->execute([$selectedSubjectId]);
        $experiments = $expStmt->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $experiments = [];
    }
} else {
    $expQuery = "SELECT id, experiment_no, experiment_title FROM practicals WHERE 1=1";
    $expParams = [];
    if ($selectedSubjectId > 0) {
        $expQuery .= " AND subject_id = ?";
        $expParams[] = $selectedSubjectId;
    }
    $expQuery .= " ORDER BY experiment_no ASC";
    $expStmt = $pdo->prepare($expQuery);
    $expStmt->execute($expParams);
    $experiments = $expStmt->fetchAll();
}

if ($selectedSubjectId > 0 && $selectedPracticalId > 0 && !empty($experiments)) {
    $validPracIds = array_column($experiments, 'id');
    if (!in_array($selectedPracticalId, $validPracIds)) {
        $selectedPracticalId = 0;
    }
}

// Fetch Batches for dropdown
$batchQuery = "SELECT id, batch_name, division FROM batches WHERE 1=1";
$batchParams = [];
if ($selectedSubjectId > 0) {
    $batchQuery .= " AND (subject_id = ? OR subject_id = 0 OR subject_id IS NULL)";
    $batchParams[] = $selectedSubjectId;
}
if (!empty($selectedDivision) && $selectedDivision !== 'ALL') {
    $batchQuery .= " AND (division = ? OR division = '' OR division IS NULL)";
    $batchParams[] = $selectedDivision;
}
$batchQuery .= " ORDER BY batch_name ASC";
$batchStmt = $pdo->prepare($batchQuery);
$batchStmt->execute($batchParams);
$batches = $batchStmt->fetchAll();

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
        isset($_GET['fetch']) ||
        (isset($_GET['q']) && !empty(trim($_GET['q']))) ||
        (isset($_GET['subject_id']) && (int)$_GET['subject_id'] > 0) ||
        (isset($_GET['practical_id']) && (int)$_GET['practical_id'] > 0) ||
        (isset($_GET['division']) && $_GET['division'] !== 'ALL' && !empty($_GET['division']))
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
                $fbParams[] = "%$fbParams%";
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

    // Include any student IDs with saved assessment evaluation records
    try {
        $assParams = [];
        $assSubjCond = "";
        if ($selectedSubjectId > 0) {
            $assSubjCond = " WHERE p.subject_id = ? ";
            $assParams[] = $selectedSubjectId;
        }

        $savedAssStudentIds = $pdo->prepare("
            SELECT DISTINCT a.student_id 
            FROM assessments a 
            JOIN practicals p ON a.practical_id = p.id 
            {$assSubjCond}
        ");
        $savedAssStudentIds->execute($assParams);
        $existingAssStIds = $savedAssStudentIds->fetchAll(PDO::FETCH_COLUMN);

        if (!empty($existingAssStIds)) {
            $alreadyFetchedIds = !empty($allStudents) ? array_column($allStudents, 'id') : [];
            $missingStIds = array_diff($existingAssStIds, $alreadyFetchedIds);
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

// 2. Fetch All Assessment Evaluation Records
$assWhereSql = "";
$assQueryParams = [];
if ($selectedSubjectId > 0) {
    $assWhereSql = " WHERE p.subject_id = ? ";
    $assQueryParams[] = $selectedSubjectId;
}

$allAssStmt = $pdo->prepare("
    SELECT a.student_id, a.practical_id, p.experiment_no, a.regularity_marks, a.conduction_marks, a.output_marks, a.viva_marks, a.total_marks, a.remarks, 
           p.practical_date, p.experiment_title, s.id AS subject_id, s.subject_code, s.subject_name 
    FROM assessments a 
    JOIN practicals p ON a.practical_id = p.id 
    JOIN subjects s ON p.subject_id = s.id 
    {$assWhereSql}
    ORDER BY p.experiment_no ASC
");
$allAssStmt->execute($assQueryParams);
$allAssRaw = $allAssStmt->fetchAll();

$studentAssMap = [];
foreach ($allAssRaw as $ar) {
    $studentAssMap[$ar['student_id']][] = $ar;
}

// 3. Process Student Scores & Categories
$totalStudentsCount = count($allStudents);
$excellentCount = 0;
$averageCount = 0;
$needsImprovementCount = 0;

$studentsData = [];
foreach ($allStudents as $st) {
    $stId = $st['id'];
    $recs = $studentAssMap[$stId] ?? [];

    // Filter by subject & experiment if selected
    if ($selectedSubjectId > 0) {
        $filtered = [];
        foreach ($recs as $r) {
            if ((int)$r['subject_id'] === $selectedSubjectId) {
                if ($selectedPracticalId > 0) {
                    if (isset($r['practical_id']) && (int)$r['practical_id'] === $selectedPracticalId) {
                        $filtered[] = $r;
                    }
                } else {
                    $filtered[] = $r;
                }
            }
        }
        $recs = $filtered;
    }

    $expCount = count($recs);
    $sumMarks = 0;
    foreach ($recs as $r) {
        $sumMarks += (int)$r['total_marks'];
    }

    $overallMarks = ($expCount > 0) ? round($sumMarks / $expCount, 2) : 0;
    $percentage = round(($overallMarks / 25) * 100, 1);

    // Performance Status Category
    if ($percentage >= 75) {
        $statusCategory = 'Excellent';
        $statusBadge = 'bg-success';
        $excellentCount++;
    } elseif ($percentage >= 60) {
        $statusCategory = 'Average';
        $statusBadge = 'bg-warning text-dark';
        $averageCount++;
    } else {
        $statusCategory = 'Needs Improvement';
        $statusBadge = 'bg-danger';
        $needsImprovementCount++;
    }

    $studentsData[] = array_merge($st, [
        'ass_records' => $recs,
        'exp_count' => $expCount,
        'overall_marks' => $overallMarks,
        'percentage' => $percentage,
        'status_category' => $statusCategory,
        'status_badge' => $statusBadge
    ]);
}

// 4. Pagination Setup
$page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
$perPage = 10;
$totalItems = count($studentsData);
$totalPages = max(1, ceil($totalItems / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$paginatedStudents = array_slice($studentsData, $offset, $perPage);
?>

<div class="container-fluid p-4">
    <!-- Welcome Banner for Student Assessment Monitoring -->
    <div class="card-custom p-4 mb-4 text-white" style="background: linear-gradient(135deg, #002147 0%, #0f2c59 100%);">
        <div class="row align-items-center">
            <div class="col-md-12">
                <h3 class="fw-bold mb-1"><i class="bi bi-file-earmark-bar-graph-fill me-2"></i> Student Assessment Monitoring</h3>
                <p class="mb-0 text-white-50 fs-6">
                    Experiment Rubric Evaluation Tracking &amp; Academic Performance Diagnostics | <?php echo INSTITUTE_NAME; ?>
                </p>
            </div>
        </div>
    </div>

    <!-- 4 Top Summary Statistics Cards -->
    <div class="row g-3 mb-4">
        <!-- 1. Total Students -->
        <div class="col-md-6 col-xl-3">
            <div class="stat-card border-start border-primary border-4">
                <div class="icon-box blue"><i class="bi bi-people-fill"></i></div>
                <div class="stat-info">
                    <h3 class="text-primary"><?php echo $totalStudentsCount; ?></h3>
                    <p class="mb-0">Total Students</p>
                </div>
            </div>
        </div>

        <!-- 2. Excellent -->
        <div class="col-md-6 col-xl-3">
            <div class="stat-card border-start border-success border-4">
                <div class="icon-box green"><i class="bi bi-trophy-fill"></i></div>
                <div class="stat-info">
                    <h3 class="text-success"><?php echo $excellentCount; ?></h3>
                    <p class="mb-0">Excellent (≥75%)</p>
                </div>
            </div>
        </div>

        <!-- 3. Average -->
        <div class="col-md-6 col-xl-3">
            <div class="stat-card border-start border-warning border-4">
                <div class="icon-box orange"><i class="bi bi-graph-up"></i></div>
                <div class="stat-info">
                    <h3 class="text-warning"><?php echo $averageCount; ?></h3>
                    <p class="mb-0">Average (60%–74%)</p>
                </div>
            </div>
        </div>

        <!-- 4. Needs Improvement -->
        <div class="col-md-6 col-xl-3">
            <div class="stat-card border-start border-danger border-4">
                <div class="icon-box red" style="background: rgba(220, 38, 38, 0.12); color: #dc2626;"><i class="bi bi-exclamation-triangle-fill"></i></div>
                <div class="stat-info">
                    <h3 class="text-danger"><?php echo $needsImprovementCount; ?></h3>
                    <p class="mb-0">Needs Improvement (&lt;60%)</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Filter Controls & Search Bar Card -->
    <?php if (in_array($userRole, ['gfm', 'class_teacher'])): ?>
        <!-- Simplified Search Section for GFM & Class Teacher: Subject -> Experiment -> Fetch -->
        <div class="card-custom p-4 mb-4 no-print border-start border-primary border-4">
            <form method="GET" action="view_assessment.php" class="row g-3 align-items-end">
                <!-- 1. Subject Dropdown (Assigned Subjects Only) -->
                <div class="col-md-5">
                    <label for="gfm_subject_id" class="form-label fw-bold small text-muted">Subject <span class="text-danger">*</span></label>
                    <select name="subject_id" id="gfm_subject_id" class="form-select fw-bold" onchange="updateGfmAssessmentExperiments()" required>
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
    <?php else: ?>
        <div class="card-custom p-4 mb-4 no-print">
            <form method="GET" action="view_assessment.php" class="row g-3 align-items-end">
                <!-- 1. Academic Year -->
                <div class="col-md-2">
                    <label class="form-label fw-bold small text-muted">Academic Year</label>
                    <select name="year_id" id="vass_year_id" class="form-select">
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
                    <select name="class_code" id="vass_class_code" class="form-select">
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
                    <select name="sem_id" id="vass_sem_id" class="form-select">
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
                        <input type="hidden" name="division" id="vass_division" value="<?php echo htmlspecialchars($studentDivision ?? 'B'); ?>">
                    <?php else: ?>
                        <select name="division" id="vass_division" class="form-select">
                            <option value="ALL" <?php echo ($selectedDivision === 'ALL' || empty($selectedDivision)) ? 'selected' : ''; ?>>All</option>
                            <option value="A" <?php echo ($selectedDivision === 'A') ? 'selected' : ''; ?>>A</option>
                            <option value="B" <?php echo ($selectedDivision === 'B') ? 'selected' : ''; ?>>B</option>
                            <option value="C" <?php echo ($selectedDivision === 'C') ? 'selected' : ''; ?>>C</option>
                            <option value="D" <?php echo ($selectedDivision === 'D') ? 'selected' : ''; ?>>D</option>
                        </select>
                    <?php endif; ?>
                </div>

                <!-- 5. Subject (Assigned) -->
                <div class="col-md-3">
                    <label class="form-label fw-bold small text-muted"><i class="bi bi-lock-fill text-warning me-1"></i> Subject (Assigned)</label>
                    <select name="subject_id" id="vass_subject_id" class="form-select fw-bold">
                        <option value="0" <?php echo ($selectedSubjectId == 0) ? 'selected' : ''; ?>>-- All Subjects --</option>
                        <?php foreach ($subjects as $sb): ?>
                            <option value="<?php echo $sb['id']; ?>" <?php echo ($selectedSubjectId == $sb['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($sb['subject_name'] . ' (' . $sb['subject_code'] . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <input type="text" id="vass_subject_display" class="form-control bg-light fw-bold text-primary small mt-1" value="<?php echo htmlspecialchars($assignedSubDisplay ?? 'Loading...'); ?>" readonly style="display: none;">
                </div>

                <!-- 6. Experiment -->
                <div class="col-md-2">
                    <label class="form-label fw-bold small text-muted">Experiment</label>
                    <select name="practical_id" id="vass_practical_id" class="form-select fw-bold">
                        <option value="0" <?php echo ($selectedPracticalId == 0) ? 'selected' : ''; ?>>All Experiments</option>
                        <?php foreach ($experiments as $exp): ?>
                            <option value="<?php echo $exp['id']; ?>" <?php echo ($selectedPracticalId == $exp['id']) ? 'selected' : ''; ?>>
                                Exp #<?php echo htmlspecialchars($exp['experiment_no']); ?>: <?php echo htmlspecialchars($exp['experiment_title']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- 7. Fetch Button -->
                <div class="col-md-1">
                    <button type="submit" name="fetch" value="1" class="btn btn-oxford w-100 fw-bold">
                        <i class="bi bi-funnel-fill"></i> Fetch
                    </button>
                </div>
            </form>

            <!-- Search Bar Row -->
            <div class="row mt-3 pt-3 border-top align-items-center">
                <div class="col-md-9">
                    <form method="GET" action="view_assessment.php" class="d-flex gap-2 align-items-center flex-wrap flex-md-nowrap">
                        <input type="hidden" name="year_id" value="<?php echo $selectedYearId; ?>">
                        <input type="hidden" name="class_code" value="<?php echo htmlspecialchars($selectedClassCode); ?>">
                        <input type="hidden" name="sem_id" value="<?php echo $selectedSemId; ?>">
                        <input type="hidden" name="division" value="<?php echo htmlspecialchars($selectedDivision); ?>">
                        <input type="hidden" name="subject_id" value="<?php echo $selectedSubjectId; ?>">
                        <input type="hidden" name="batch_id" value="<?php echo $selectedBatchId; ?>">

                        <div class="input-group" style="min-width: 220px; max-width: 280px;">
                            <span class="input-group-text bg-white small text-muted"><i class="bi bi-journal-text"></i> Exp</span>
                            <select name="practical_id" class="form-select form-select-sm fw-bold" onchange="this.form.submit()">
                                <option value="0" <?php echo ($selectedPracticalId == 0) ? 'selected' : ''; ?>>All Experiments</option>
                                <?php foreach ($experiments as $exp): ?>
                                    <option value="<?php echo $exp['id']; ?>" <?php echo ($selectedPracticalId == $exp['id']) ? 'selected' : ''; ?>>
                                        Exp #<?php echo htmlspecialchars($exp['experiment_no']); ?>: <?php echo htmlspecialchars($exp['experiment_title']); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="input-group flex-grow-1">
                            <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
                            <input type="text" name="q" class="form-control" placeholder="Search by Student Name, ZPRN, or Roll No..." value="<?php echo htmlspecialchars($searchQ); ?>" id="viewAssSearchInput" onkeyup="filterViewAssTable()">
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

    <!-- Student Assessment Monitoring Table -->
    <div class="card-custom p-4 mb-4">
        <?php if (in_array($userRole, ['gfm', 'class_teacher'])): ?>
            <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 pb-3 border-bottom gap-3">
                <div>
                    <h5 class="fw-bold text-primary mb-0"><i class="bi bi-journal-check me-2"></i> Assessment Records</h5>
                    <?php if ($selectedSubjectId > 0 && $selectedPracticalId > 0): ?>
                        <small class="text-muted">Showing evaluation records for selected subject and experiment</small>
                    <?php endif; ?>
                </div>
                <!-- Search Student Field immediately above assessment table -->
                <div class="input-group" style="max-width: 380px;">
                    <span class="input-group-text bg-white"><i class="bi bi-search text-muted"></i></span>
                    <input type="text" id="searchGfmStudentInput" class="form-control" placeholder="Search Student Name, Roll No, or PRN..." onkeyup="filterGfmAssessmentTable()">
                </div>
            </div>
        <?php endif; ?>
        <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle mb-0" id="viewAssMonitoringTable">
                <thead class="table-light">
                    <tr>
                        <th style="width: 60px;" class="text-center">#</th>
                        <th style="width: 100px;">Roll No</th>
                        <th style="width: 130px;">ZPRN</th>
                        <th>Student Name</th>
                        <th style="width: 140px;" class="text-center">Overall Marks</th>
                        <th style="width: 130px;" class="text-center">Percentage</th>
                        <th style="width: 170px;" class="text-center">Performance Status</th>
                        <?php if ($userRole !== 'class_teacher'): ?>
                            <th style="width: 110px;" class="text-center">Action</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($paginatedStudents)): ?>
                        <?php foreach ($paginatedStudents as $idx => $st): ?>
                            <?php 
                            $rowNum = $offset + $idx + 1;
                            $overallMarks = $st['overall_marks'];
                            $pct = $st['percentage'];
                            $category = $st['status_category'];
                            $badgeClass = $st['status_badge'];
                            ?>
                            <tr class="student-table-row">
                                <td class="text-center fw-bold text-muted"><?php echo $rowNum; ?></td>
                                <td><span class="badge bg-secondary"><?php echo htmlspecialchars($st['roll_no']); ?></span></td>
                                <td><span class="badge bg-primary"><?php echo htmlspecialchars($st['prn']); ?></span></td>
                                <td>
                                    <strong class="text-dark d-block"><?php echo htmlspecialchars($st['name']); ?></strong>
                                    <small class="text-muted"><?php echo htmlspecialchars($st['batch_name'] ?? 'Batch C1'); ?> | Division <?php echo htmlspecialchars($st['division'] ?? 'C'); ?></small>
                                </td>
                                <td class="text-center">
                                    <strong class="fs-6 text-primary"><?php echo number_format($overallMarks, 2); ?></strong>
                                    <small class="text-muted d-block">/ 25 Marks</small>
                                </td>
                                <td class="text-center">
                                    <strong class="fs-6 text-dark"><?php echo $pct; ?>%</strong>
                                </td>
                                <td class="text-center">
                                    <span class="badge <?php echo $badgeClass; ?> px-3 py-2 fs-7">
                                        <?php echo $category; ?>
                                    </span>
                                </td>
                                <?php if ($userRole !== 'class_teacher'): ?>
                                    <td class="text-center">
                                        <button type="button" class="btn btn-sm btn-outline-primary fw-bold" data-bs-toggle="modal" data-bs-target="#viewAssModal_<?php echo $st['id']; ?>">
                                            <i class="bi bi-eye-fill me-1"></i> View
                                        </button>
                                    </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="<?php echo ($userRole === 'class_teacher') ? '7' : '8'; ?>" class="text-center text-muted py-4">No assessment records found matching your filters.</td>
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
                    <a class="page-link" href="?year_id=<?php echo $selectedYearId; ?>&class_code=<?php echo urlencode($selectedClassCode); ?>&sem_id=<?php echo $selectedSemId; ?>&division=<?php echo urlencode($selectedDivision); ?>&subject_id=<?php echo $selectedSubjectId; ?>&q=<?php echo urlencode($searchQ); ?>&page=<?php echo ($page - 1); ?>"><i class="bi bi-chevron-left"></i> Previous</a>
                </li>
                <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                    <li class="page-item <?php echo ($p == $page) ? 'active' : ''; ?>">
                        <a class="page-link" href="?year_id=<?php echo $selectedYearId; ?>&class_code=<?php echo urlencode($selectedClassCode); ?>&sem_id=<?php echo $selectedSemId; ?>&division=<?php echo urlencode($selectedDivision); ?>&subject_id=<?php echo $selectedSubjectId; ?>&q=<?php echo urlencode($searchQ); ?>&page=<?php echo $p; ?>"><?php echo $p; ?></a>
                    </li>
                <?php endfor; ?>
                <li class="page-item <?php echo ($page >= $totalPages) ? 'disabled' : ''; ?>">
                    <a class="page-link" href="?year_id=<?php echo $selectedYearId; ?>&class_code=<?php echo urlencode($selectedClassCode); ?>&sem_id=<?php echo $selectedSemId; ?>&division=<?php echo urlencode($selectedDivision); ?>&subject_id=<?php echo $selectedSubjectId; ?>&q=<?php echo urlencode($searchQ); ?>&page=<?php echo ($page + 1); ?>">Next <i class="bi bi-chevron-right"></i></a>
                </li>
            </ul>
        </div>
    </div>
</div>

<!-- VIEW STUDENT ASSESSMENT MODAL SECTION -->
<?php foreach ($paginatedStudents as $st): ?>
    <?php 
    $stId = $st['id'];
    $parentMobile = !empty($st['father_phone']) ? $st['father_phone'] : ($st['phone'] ?? '-');
    $parentName = !empty($st['father_name']) ? $st['father_name'] : 'Parent';
    $recs = $st['ass_records'];
    $overallMarks = $st['overall_marks'];
    $pct = $st['percentage'];
    $category = $st['status_category'];
    $badgeClass = $st['status_badge'];
    $needsWarning = ($pct < 60);
    ?>

    <div class="modal fade" id="viewAssModal_<?php echo $stId; ?>" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header bg-oxford text-white">
                    <h5 class="modal-title fw-bold">
                        <i class="bi bi-person-bounding-box me-2"></i> Assessment Performance Record — <?php echo htmlspecialchars($st['name']); ?>
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>

                <div class="modal-body" id="studentAssModalBody_<?php echo $stId; ?>">
                    <!-- Student Info Header Profile Card -->
                    <div class="card-custom p-3 mb-3 bg-light border">
                        <div class="row align-items-center g-3">
                            <div class="col-auto">
                                <div class="bg-primary text-white rounded-circle d-flex align-items-center justify-content-center fw-bold fs-3 shadow-sm" style="width: 60px; height: 60px;">
                                    <?php echo strtoupper(substr($st['name'], 0, 1)); ?>
                                </div>
                            </div>
                            <div class="col">
                                <h5 class="fw-bold text-dark mb-1"><?php echo htmlspecialchars($st['name']); ?></h5>
                                <div class="d-flex flex-wrap gap-2 small text-muted">
                                    <span>ZPRN: <strong class="text-primary"><?php echo htmlspecialchars($st['prn']); ?></strong></span> |
                                    <span>Roll No: <strong><?php echo htmlspecialchars($st['roll_no']); ?></strong></span> |
                                    <span>Batch: <strong><?php echo htmlspecialchars($st['batch_name'] ?? 'Batch C1'); ?></strong></span> |
                                    <span>Dept: <strong><?php echo htmlspecialchars($st['dept_name'] ?? 'ECE'); ?></strong></span>
                                </div>
                                <div class="small mt-1 text-dark">
                                    <i class="bi bi-person-fill text-muted me-1"></i> Parent: <strong><?php echo htmlspecialchars($parentName); ?></strong> 
                                    (<i class="bi bi-telephone-fill text-success me-1"></i><a href="tel:<?php echo htmlspecialchars($parentMobile); ?>" class="text-decoration-none text-dark fw-bold"><?php echo htmlspecialchars($parentMobile); ?></a>)
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Needs Academic Attention Warning Alert (if <60%) -->
                    <?php if ($needsWarning): ?>
                        <div class="alert alert-danger p-3 mb-4 rounded shadow-sm border-start border-danger border-4">
                            <div class="d-flex align-items-center">
                                <i class="bi bi-exclamation-triangle-fill fs-3 text-danger me-3"></i>
                                <div>
                                    <h6 class="fw-bold text-danger mb-1">Needs Academic Attention</h6>
                                    <p class="mb-0 small text-dark">
                                        This student's overall assessment percentage (<strong><?php echo $pct; ?>%</strong>) is below the 60% academic benchmark. Mentorship and additional guidance recommended.
                                    </p>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <!-- Experiment-Wise Rubric Assessment Breakdown Table -->
                    <h6 class="fw-bold text-primary mb-2"><i class="bi bi-journal-check me-2"></i> Experiment-Wise Assessment Rubric Scores</h6>
                    <div class="table-responsive mb-4">
                        <table class="table table-bordered table-sm align-middle text-center mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th style="width: 60px;">Exp #</th>
                                    <th class="text-start">Subject &amp; Title</th>
                                    <th style="width: 75px;">Reg (5)</th>
                                    <th style="width: 80px;">Cond (10)</th>
                                    <th style="width: 75px;">Out (5)</th>
                                    <th style="width: 75px;">Viva (5)</th>
                                    <th style="width: 95px;">Total (/25)</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!empty($recs)): ?>
                                    <?php foreach ($recs as $r): ?>
                                        <tr>
                                            <td><span class="badge bg-secondary">Exp <?php echo $r['experiment_no']; ?></span></td>
                                            <td class="text-start">
                                                <span class="badge bg-primary me-1"><?php echo htmlspecialchars($r['subject_code']); ?></span>
                                                <strong class="text-dark"><?php echo htmlspecialchars($r['experiment_title']); ?></strong>
                                            </td>
                                            <td><?php echo (int)$r['regularity_marks']; ?></td>
                                            <td><?php echo (int)$r['conduction_marks']; ?></td>
                                            <td><?php echo (int)$r['output_marks']; ?></td>
                                            <td><?php echo (int)$r['viva_marks']; ?></td>
                                            <td><strong class="text-primary"><?php echo (int)$r['total_marks']; ?> / 25</strong></td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="7" class="text-muted py-3">No evaluation assessment records logged for this student.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Consolidated Score Summary Banner -->
                    <div class="p-3 mb-2 rounded text-white d-flex justify-content-between align-items-center" style="background: linear-gradient(135deg, #002147 0%, #0f2c59 100%);">
                        <div>
                            <h6 class="fw-bold mb-0 text-white"><i class="bi bi-award-fill me-2 text-warning"></i> CONSOLIDATED ASSESSMENT SCORE</h6>
                            <small class="text-white-50">Evaluated Experiments: <?php echo count($recs); ?> | Overall Score: <?php echo number_format($overallMarks, 2); ?> / 25 Marks</small>
                        </div>
                        <div class="text-end">
                            <span class="badge <?php echo $badgeClass; ?> fs-6 px-3 py-2 me-2"><?php echo $category; ?></span>
                            <span class="fs-3 fw-bold text-warning"><?php echo $pct; ?>%</span>
                        </div>
                    </div>
                </div>

                <div class="modal-footer no-print">
                    <button type="button" onclick="printElement('studentAssModalBody_<?php echo $stId; ?>', 'Student_Assessment_Report')" class="btn btn-oxford btn-sm">
                        <i class="bi bi-printer me-1"></i> Print Report
                    </button>
                    <button type="button" onclick="saveReportAsPDF('Student_Assessment_Report_<?php echo htmlspecialchars($st['prn']); ?>', 'studentAssModalBody_<?php echo $stId; ?>')" class="btn btn-outline-danger btn-sm">
                        <i class="bi bi-file-earmark-pdf me-1"></i> Save as PDF
                    </button>
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
<?php endforeach; ?>

<script>
function filterViewAssTable() {
    const input = document.getElementById("viewAssSearchInput");
    if (!input) return;
    const filter = input.value.toUpperCase();
    const table = document.getElementById("viewAssMonitoringTable");
    if (!table) return;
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

function filterGfmAssessmentTable() {
    const input = document.getElementById("searchGfmStudentInput") || document.getElementById("viewAssSearchInput");
    if (!input) return;
    const filter = input.value.toUpperCase();
    const table = document.getElementById("viewAssMonitoringTable");
    if (!table) return;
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

function updateGfmAssessmentExperiments(selectedExpId = 0) {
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
            updateGfmAssessmentExperiments(<?php echo (int)$selectedPracticalId; ?>);
        } else if (subjectSelect.options.length === 2) {
            subjectSelect.selectedIndex = 1;
            updateGfmAssessmentExperiments(<?php echo (int)$selectedPracticalId; ?>);
        }
    }
});
</script>
<script src="<?php echo BASE_URL; ?>assets/js/faculty_filter_chain.js"></script>
<script>
<?php if (!in_array($userRole, ['admin', 'hod', 'gfm', 'class_teacher'])): ?>
document.addEventListener('DOMContentLoaded', function() {
    initFacultyFilterChain({
        yearId: 'vass_year_id',
        classCode: 'vass_class_code',
        semId: 'vass_sem_id',
        division: 'vass_division',
        subjectId: 'vass_subject_id',
        subjectDisplayId: 'vass_subject_display',
        batchId: 'vass_batch_id',
        practicalId: 'vass_practical_id',
        baseUrl: '<?php echo BASE_URL; ?>'
    });
});
<?php endif; ?>
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
