<?php
$pageTitle = "Final Practical Marksheet - Practical Assessment ERP";
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
checkAuth();

$pdo = getDBConnection();
$userRole = $_SESSION['role_key'] ?? '';
// Redirect staff roles to Division Practical Marksheet view (Search Bar + Complete Division Marksheet table below)
if (in_array($userRole, ['faculty', 'gfm', 'class_teacher', 'hod', 'admin'])) {
    $qStr = $_SERVER['QUERY_STRING'] ?? '';
    header("Location: " . BASE_URL . "modules/reports/practical_marksheet_division.php" . ($qStr ? "?$qStr" : ""));
    echo "<script>window.location.href='" . BASE_URL . "modules/reports/practical_marksheet_division.php" . ($qStr ? "?$qStr" : "") . "';</script>";
    exit;
}
$userId = $_SESSION['user_id'];

// Assessment visibility check for Student and Parent roles
$assessmentVisibility = isAssessmentVisibilityEnabled();

// Selected Filter Values
$searchPrn = sanitizeInput($_GET['prn'] ?? $_POST['prn'] ?? '');
$yearId = (int)($_GET['academic_year_id'] ?? $_POST['academic_year_id'] ?? 0);
$classCode = sanitizeInput($_GET['class_code'] ?? $_POST['class_code'] ?? 'ALL');
$semId = (int)($_GET['semester_id'] ?? $_POST['semester_id'] ?? 0);
$division = sanitizeInput($_GET['division'] ?? $_POST['division'] ?? 'ALL');
$subjectId = (int)($_GET['subject_id'] ?? $_POST['subject_id'] ?? 0);
$batchId = (int)($_GET['batch_id'] ?? $_POST['batch_id'] ?? 0);
$searchQ = sanitizeInput($_GET['q'] ?? '');

// Fetch Reference Dropdown Data
$years = $pdo->query("SELECT * FROM academic_years ORDER BY id DESC")->fetchAll();
$semesters = $pdo->query("SELECT * FROM semesters ORDER BY sem_number ASC")->fetchAll();

// Auto-fill Assigned Subject for Faculty / Subject Teacher
$assignedSubName = 'All Subjects';
if ($userRole === 'faculty') {
    $facSubStmt = $pdo->prepare("
        SELECT s.id, s.subject_code, s.subject_name 
        FROM subjects s 
        JOIN subject_faculty sf ON s.id = sf.subject_id 
        WHERE sf.faculty_user_id = ? 
        ORDER BY s.subject_name ASC
    ");
    $facSubStmt->execute([$userId]);
    $subjects = $facSubStmt->fetchAll();

    if ($subjectId == 0 && !empty($subjects)) {
        $subjectId = (int)$subjects[0]['id'];
    }
    if ($subjectId > 0) {
        foreach ($subjects as $sb) {
            if ($sb['id'] == $subjectId) {
                $assignedSubName = $sb['subject_name'] . ' (' . $sb['subject_code'] . ')';
                break;
            }
        }
    }
} else {
    $subjects = $pdo->query("SELECT * FROM subjects ORDER BY subject_name ASC")->fetchAll();
}

// Fetch Assigned Batches for Faculty
$assignedBatches = [];
if ($userRole === 'faculty') {
    $batchQuery = "
        SELECT DISTINCT b.id, b.batch_name, b.division 
        FROM batches b 
        JOIN subject_faculty sf ON b.id = sf.batch_id 
        WHERE sf.faculty_user_id = ?
    ";
    $bParams = [$userId];
    if ($subjectId > 0) {
        $batchQuery .= " AND sf.subject_id = ?";
        $bParams[] = $subjectId;
    }
    if ($division !== 'ALL' && !empty($division)) {
        $batchQuery .= " AND (b.division = ? OR b.division IS NULL OR b.division = '')";
        $bParams[] = $division;
    }
    $batchQuery .= " ORDER BY b.batch_name ASC";
    $bStmt = $pdo->prepare($batchQuery);
    $bStmt->execute($bParams);
    $assignedBatches = $bStmt->fetchAll();
} else {
    $assignedBatches = $pdo->query("SELECT id, batch_name, division FROM batches ORDER BY batch_name ASC")->fetchAll();
}

// Determine target student ID for individual student view (Student / Parent role)
$targetStudentId = 0;
$studentDivision = 'B';

if ($userRole === 'student') {
    $stStmt = $pdo->prepare("SELECT s.id, s.prn, s.division, s.academic_year_id, s.semester_id, s.year_code FROM students s WHERE s.user_id = ?");
    $stStmt->execute([$userId]);
    $stRow = $stStmt->fetch();
    if ($stRow) {
        $targetStudentId = (int)$stRow['id'];
        $searchPrn = $stRow['prn'] ?? '';
        $studentDivision = $stRow['division'] ?: 'B';
        if ($yearId == 0) $yearId = (int)($stRow['academic_year_id'] ?? 1);
        if ($classCode === 'ALL') $classCode = $stRow['year_code'] ?: 'SY';
        if ($semId == 0) $semId = (int)($stRow['semester_id'] ?? 2);
    }
} elseif ($userRole === 'parent') {
    $pStmt = $pdo->prepare("SELECT s.id, s.prn, s.division, s.academic_year_id, s.semester_id, s.year_code FROM parents p JOIN students s ON p.student_id = s.id WHERE p.user_id = ?");
    $pStmt->execute([$userId]);
    $pRow = $pStmt->fetch();
    if ($pRow) {
        $targetStudentId = (int)$pRow['id'];
        $searchPrn = $pRow['prn'] ?? '';
        $studentDivision = $pRow['division'] ?: 'B';
        if ($yearId == 0) $yearId = (int)($pRow['academic_year_id'] ?? 1);
        if ($classCode === 'ALL') $classCode = $pRow['year_code'] ?: 'SY';
        if ($semId == 0) $semId = (int)($pRow['semester_id'] ?? 2);
    }
} else {
    if (!empty($searchPrn)) {
        $stFind = $pdo->prepare("SELECT id FROM students WHERE prn = ? OR roll_no = ? OR prn LIKE ? OR roll_no LIKE ? ORDER BY CAST(roll_no AS UNSIGNED) ASC, id ASC");
        $stFind->execute([$searchPrn, $searchPrn, "%{$searchPrn}%", "%{$searchPrn}%"]);
        $cands = $stFind->fetchAll(PDO::FETCH_COLUMN);
        if (!empty($cands)) {
            $targetStudentId = (int)$cands[0];
        }
    } elseif (isset($_GET['student_id'])) {
        $targetStudentId = (int)$_GET['student_id'];
    }
}

// Fetch Students List for Selected Batch (Faculty / Admin view)
$batchStudents = [];
if (in_array($userRole, ['faculty', 'gfm', 'class_teacher', 'hod', 'admin'])) {
    if ($batchId > 0) {
        $stSql = "
            SELECT s.*, d.dept_name, b.batch_name, ay.year_code, sem.sem_label 
            FROM students s 
            LEFT JOIN departments d ON s.department_id = d.id 
            LEFT JOIN batches b ON s.batch_id = b.id 
            LEFT JOIN academic_years ay ON s.academic_year_id = ay.id 
            LEFT JOIN semesters sem ON s.semester_id = sem.id 
            WHERE s.batch_id = ?
        ";
        $stParams = [$batchId];
        if (!empty($searchQ)) {
            $stSql .= " AND (s.name LIKE ? OR s.prn LIKE ? OR s.roll_no LIKE ?)";
            $stParams[] = "%{$searchQ}%";
            $stParams[] = "%{$searchQ}%";
            $stParams[] = "%{$searchQ}%";
        }
        $stSql .= " ORDER BY CAST(s.roll_no AS UNSIGNED) ASC, s.name ASC";
        $stStmt = $pdo->prepare($stSql);
        $stStmt->execute($stParams);
        $batchStudents = $stStmt->fetchAll();
    } elseif ($userRole === 'faculty' && !empty($assignedBatches)) {
        $assignedBatchIds = array_column($assignedBatches, 'id');
        if (!empty($assignedBatchIds)) {
            $inClause = implode(',', array_map('intval', $assignedBatchIds));
            $stSql = "
                SELECT s.*, d.dept_name, b.batch_name, ay.year_code, sem.sem_label 
                FROM students s 
                LEFT JOIN departments d ON s.department_id = d.id 
                LEFT JOIN batches b ON s.batch_id = b.id 
                LEFT JOIN academic_years ay ON s.academic_year_id = ay.id 
                LEFT JOIN semesters sem ON s.semester_id = sem.id 
                WHERE s.batch_id IN ($inClause)
            ";
            $stParams = [];
            if (!empty($searchQ)) {
                $stSql .= " AND (s.name LIKE ? OR s.prn LIKE ? OR s.roll_no LIKE ?)";
                $stParams[] = "%{$searchQ}%";
                $stParams[] = "%{$searchQ}%";
                $stParams[] = "%{$searchQ}%";
            }
            $stSql .= " ORDER BY CAST(s.roll_no AS UNSIGNED) ASC, s.name ASC";
            $stStmt = $pdo->prepare($stSql);
            $stStmt->execute($stParams);
            $batchStudents = $stStmt->fetchAll();
        }
    }

    if (empty($batchStudents) && ($classCode !== 'ALL' || $division !== 'ALL')) {
        $stSql = "
            SELECT s.*, d.dept_name, b.batch_name, ay.year_code, sem.sem_label 
            FROM students s 
            LEFT JOIN departments d ON s.department_id = d.id 
            LEFT JOIN batches b ON s.batch_id = b.id 
            LEFT JOIN academic_years ay ON s.academic_year_id = ay.id 
            LEFT JOIN semesters sem ON s.semester_id = sem.id 
            WHERE 1=1
        ";
        $stParams = [];
        if ($classCode !== 'ALL' && !empty($classCode)) {
            $stSql .= " AND (s.year_code = ? OR s.class = ? OR ? = '')";
            $stParams[] = $classCode;
            $stParams[] = $classCode;
            $stParams[] = $classCode;
        }
        if ($division !== 'ALL' && !empty($division)) {
            $stSql .= " AND (s.division = ? OR ? = '')";
            $stParams[] = $division;
            $stParams[] = $division;
        }
        if (!empty($searchQ)) {
            $stSql .= " AND (s.name LIKE ? OR s.prn LIKE ? OR s.roll_no LIKE ?)";
            $stParams[] = "%{$searchQ}%";
            $stParams[] = "%{$searchQ}%";
            $stParams[] = "%{$searchQ}%";
        }
        $stSql .= " ORDER BY CAST(s.roll_no AS UNSIGNED) ASC, s.name ASC";
        $stStmt = $pdo->prepare($stSql);
        $stStmt->execute($stParams);
        $batchStudents = $stStmt->fetchAll();
    }
}

// Fetch Practicals for assigned subject
$subjectPracticals = [];
if ($subjectId > 0) {
    $pracStmt = $pdo->prepare("SELECT id, experiment_no, experiment_title, practical_date FROM practicals WHERE subject_id = ? ORDER BY experiment_no ASC");
    $pracStmt->execute([$subjectId]);
    $subjectPracticals = $pracStmt->fetchAll();
}

// Map Assessment evaluation scores for batch students
$batchAssessments = [];
if (!empty($batchStudents) && !empty($subjectPracticals)) {
    $studentIds = array_column($batchStudents, 'id');
    $stInClause = implode(',', array_map('intval', $studentIds));
    $pracIds = array_column($subjectPracticals, 'id');
    $pracInClause = implode(',', array_map('intval', $pracIds));

    $assStmt = $pdo->query("
        SELECT a.student_id, a.practical_id, a.regularity_marks, a.conduction_marks, a.output_marks, a.viva_marks, a.total_marks 
        FROM assessments a 
        WHERE a.student_id IN ($stInClause) AND a.practical_id IN ($pracInClause)
    ");
    $rawAss = $assStmt->fetchAll();
    foreach ($rawAss as $r) {
        $batchAssessments[$r['student_id']][$r['practical_id']] = $r;
    }
}

// Single Student Marksheet details for Target Student (Student / Parent role or selected student)
$student = null;
$subjectSummaries = [];
$overallPct = 0;

if ($targetStudentId > 0) {
    $stInfoStmt = $pdo->prepare("
        SELECT s.*, d.dept_name, b.batch_name, ay.year_code, sem.sem_label 
        FROM students s 
        JOIN departments d ON s.department_id = d.id 
        LEFT JOIN batches b ON s.batch_id = b.id 
        LEFT JOIN academic_years ay ON s.academic_year_id = ay.id 
        LEFT JOIN semesters sem ON s.semester_id = sem.id 
        WHERE s.id = ?
    ");
    $stInfoStmt->execute([$targetStudentId]);
    $student = $stInfoStmt->fetch();

    $marksStmt = $pdo->prepare("
        SELECT p.id AS practical_id, p.experiment_no, p.experiment_title, p.practical_date,
               s.id AS subject_id, s.subject_code, s.subject_name,
               ass.regularity_marks, ass.conduction_marks, ass.output_marks, ass.viva_marks, ass.total_marks
        FROM practicals p
        JOIN subjects s ON p.subject_id = s.id
        LEFT JOIN assessments ass ON p.id = ass.practical_id AND ass.student_id = ?
        " . ($subjectId > 0 ? " WHERE p.subject_id = {$subjectId} " : "") . "
        ORDER BY s.subject_code ASC, p.experiment_no ASC
    ");
    $marksStmt->execute([$targetStudentId]);
    $marksData = $marksStmt->fetchAll();

    $marksBySubject = [];
    foreach ($marksData as $m) {
        $marksBySubject[$m['subject_id']][] = $m;
    }

    $grandTotalScored = 0;
    $grandTotalMax = 0;

    foreach ($marksBySubject as $subId => $recs) {
        $subCode = $recs[0]['subject_code'];
        $subName = $recs[0]['subject_name'];
        $expCount = count($recs);
        $totScored = 0;
        $evaluatedExps = 0;

        foreach ($recs as $r) {
            if ($r['total_marks'] !== null) {
                $totScored += (int)$r['total_marks'];
                $evaluatedExps++;
            }
        }

        $maxPossible = $expCount * 25;
        $avgScore = ($evaluatedExps > 0) ? round($totScored / $evaluatedExps, 2) : 0;
        $pct = ($maxPossible > 0) ? round(($totScored / $maxPossible) * 100, 1) : 0;

        $grandTotalScored += $totScored;
        $grandTotalMax += $maxPossible;

        $subjectSummaries[$subId] = [
            'subject_code' => $subCode,
            'subject_name' => $subName,
            'exp_count' => $expCount,
            'evaluated_exps' => $evaluatedExps,
            'tot_scored' => $totScored,
            'max_possible' => $maxPossible,
            'avg_score' => $avgScore,
            'pct' => $pct,
            'records' => $recs
        ];
    }

    $overallPct = ($grandTotalMax > 0) ? round(($grandTotalScored / $grandTotalMax) * 100, 1) : 0;
}

// -------------------------------------------------------------------------------------
// DEDICATED STUDENT & PARENT ROLE MARKSHEET VIEW
// -------------------------------------------------------------------------------------
if (in_array($userRole, ['student', 'parent'])) {
    if (!$assessmentVisibility) {
        echo '<div class="container-fluid p-4"><div class="alert alert-warning p-4 shadow-sm text-center card-custom"><i class="bi bi-lock-fill fs-1 text-warning d-block mb-2"></i><h4 class="fw-bold">Assessment &amp; Marksheet Access Disabled</h4><p class="mb-0 text-dark">Assessment and Marksheet access has not been enabled by the Admin/HOD.</p></div></div>';
        require_once __DIR__ . '/../../includes/footer.php';
        exit();
    }

    $student = null;
    $studentId = 0;
    if ($userRole === 'student') {
        $stStmt = $pdo->prepare("
            SELECT s.*, d.dept_name, b.batch_name, ay.year_code, sem.sem_label 
            FROM students s 
            JOIN departments d ON s.department_id = d.id 
            LEFT JOIN batches b ON s.batch_id = b.id 
            JOIN academic_years ay ON s.academic_year_id = ay.id 
            JOIN semesters sem ON s.semester_id = sem.id 
            WHERE s.user_id = ?
        ");
        $stStmt->execute([$userId]);
        $student = $stStmt->fetch();
        $studentId = (int)($student['id'] ?? 0);
    } else {
        $stStmt = $pdo->prepare("
            SELECT s.*, d.dept_name, b.batch_name, ay.year_code, sem.sem_label, p.name AS parent_name 
            FROM parents p 
            JOIN students s ON p.student_id = s.id 
            JOIN departments d ON s.department_id = d.id 
            LEFT JOIN batches b ON s.batch_id = b.id 
            JOIN academic_years ay ON s.academic_year_id = ay.id 
            JOIN semesters sem ON s.semester_id = sem.id 
            WHERE p.user_id = ?
        ");
        $stStmt->execute([$userId]);
        $student = $stStmt->fetch();
        $studentId = (int)($student['id'] ?? 0);
    }

    // Fetch subjects assigned to the student's Academic Year and Semester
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

    $expAssRecords = [];
    $facName = 'N/A';
    $selectedSubject = null;

    if ($studentId > 0 && $selectedSubjectId > 0) {
        $subInfoStmt = $pdo->prepare("SELECT * FROM subjects WHERE id = ?");
        $subInfoStmt->execute([$selectedSubjectId]);
        $selectedSubject = $subInfoStmt->fetch(PDO::FETCH_ASSOC);

        // Fetch Faculty Name assigned to this subject & batch
        $facStmt = $pdo->prepare("
            SELECT COALESCE(sp.name, u.username) AS faculty_name 
            FROM subject_faculty sf 
            JOIN users u ON sf.faculty_user_id = u.id 
            LEFT JOIN staff_profiles sp ON u.id = sp.user_id 
            WHERE sf.subject_id = ? AND (sf.batch_id = ? OR sf.batch_id = 0 OR sf.batch_id IS NULL)
            LIMIT 1
        ");
        $facStmt->execute([$selectedSubjectId, (int)($student['batch_id'] ?? 0)]);
        $facRow = $facStmt->fetch(PDO::FETCH_ASSOC);
        if ($facRow && !empty($facRow['faculty_name'])) {
            $facName = $facRow['faculty_name'];
        } else {
            $facAny = $pdo->prepare("
                SELECT COALESCE(sp.name, u.username) AS faculty_name 
                FROM subject_faculty sf 
                JOIN users u ON sf.faculty_user_id = u.id 
                LEFT JOIN staff_profiles sp ON u.id = sp.user_id 
                WHERE sf.subject_id = ? 
                LIMIT 1
            ");
            $facAny->execute([$selectedSubjectId]);
            $facAnyRow = $facAny->fetch(PDO::FETCH_ASSOC);
            if ($facAnyRow && !empty($facAnyRow['faculty_name'])) {
                $facName = $facAnyRow['faculty_name'];
            }
        }

        // Query practical experiments & assessment marks
        $assStmt = $pdo->prepare("
            SELECT 
                p.id AS practical_id,
                p.experiment_no,
                p.experiment_title,
                p.practical_date,
                a.id AS assessment_id,
                a.regularity_marks,
                a.conduction_marks,
                a.output_marks,
                a.viva_marks,
                a.total_marks,
                att.status AS attendance_status
            FROM practicals p
            LEFT JOIN assessments a ON a.practical_id = p.id AND a.student_id = ?
            LEFT JOIN attendance att ON att.practical_id = p.id AND att.student_id = ?
            WHERE p.subject_id = ?
            ORDER BY p.experiment_no ASC
        ");
        $assStmt->execute([$studentId, $studentId, $selectedSubjectId]);
        $expAssRecords = $assStmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Summary calculations
    $expCount = count($expAssRecords);
    $sumReg = 0; $sumCond = 0; $sumOut = 0; $sumViva = 0; $sumTotal = 0;
    $evaluatedCount = 0;
    $presentCount = 0;

    foreach ($expAssRecords as $r) {
        if (isset($r['assessment_id']) && $r['assessment_id'] > 0) {
            $evaluatedCount++;
            $sumReg += (float)$r['regularity_marks'];
            $sumCond += (float)$r['conduction_marks'];
            $sumOut += (float)$r['output_marks'];
            $sumViva += (float)$r['viva_marks'];
            $sumTotal += (float)$r['total_marks'];
        }
        if (($r['attendance_status'] ?? '') === 'Present') {
            $presentCount++;
        }
    }

    $avgReg = ($evaluatedCount > 0) ? round($sumReg / $evaluatedCount, 2) : 0;
    $avgCond = ($evaluatedCount > 0) ? round($sumCond / $evaluatedCount, 2) : 0;
    $avgOut = ($evaluatedCount > 0) ? round($sumOut / $evaluatedCount, 2) : 0;
    $avgViva = ($evaluatedCount > 0) ? round($sumViva / $evaluatedCount, 2) : 0;
    $avgTotal = ($evaluatedCount > 0) ? round($sumTotal / $evaluatedCount, 2) : 0;

    $attPct = ($expCount > 0) ? round(($presentCount / $expCount) * 100, 1) : 0;

    if ($evaluatedCount > 0) {
        $overallPct = round(($avgTotal / 25) * 100, 1);
        if ($overallPct >= 75) {
            $perfStatus = 'EXCELLENT (DISTINCTION)';
            $statusBadgeClass = 'bg-success';
        } elseif ($overallPct >= 60) {
            $perfStatus = 'GOOD (FIRST CLASS)';
            $statusBadgeClass = 'bg-primary';
        } elseif ($overallPct >= 40) {
            $perfStatus = 'PASS (SECOND CLASS)';
            $statusBadgeClass = 'bg-warning text-dark';
        } else {
            $perfStatus = 'NEEDS IMPROVEMENT';
            $statusBadgeClass = 'bg-danger';
        }
    } else {
        $perfStatus = 'EVALUATION PENDING';
        $statusBadgeClass = 'bg-secondary';
    }
?>

<div class="container-fluid p-4" id="studentMarksheetReportArea">
    <!-- Header Banner with Student Basic Information -->
    <div class="card-custom p-4 mb-4 text-white" style="background: linear-gradient(135deg, #002147 0%, #0f2c59 100%);">
        <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-3">
            <div>
                <h3 class="fw-bold mb-1"><i class="bi bi-award-fill me-2"></i> Practical Marksheet</h3>
                <p class="mb-0 text-white-50 fs-6">Official Laboratory Performance Statement | <?php echo INSTITUTE_NAME; ?></p>
            </div>
            <div class="d-flex gap-2 no-print ms-auto">
                <button type="button" onclick="window.print()" class="btn btn-light text-primary fw-bold shadow-sm">
                    <i class="bi bi-printer me-1"></i> Print Marksheet
                </button>
                <button type="button" onclick="saveReportAsPDF('Practical_Marksheet', 'studentMarksheetReportArea')" class="btn btn-outline-light fw-bold">
                    <i class="bi bi-file-earmark-pdf me-1"></i> Save PDF
                </button>
            </div>
        </div>
        <div class="row g-3 border-top border-white-50 pt-3 text-white" style="font-size: 0.95rem;">
            <div class="col-md-4">
                <span class="text-white-50 d-block small">Student Name:</span>
                <strong class="fs-6"><?php echo htmlspecialchars($student['name'] ?? '-'); ?></strong>
            </div>
            <div class="col-md-4">
                <span class="text-white-50 d-block small">PRN / ZPRN:</span>
                <strong class="fs-6"><?php echo htmlspecialchars($student['prn'] ?? '-'); ?></strong>
            </div>
            <div class="col-md-4">
                <span class="text-white-50 d-block small">Academic Year:</span>
                <strong class="fs-6"><?php echo htmlspecialchars($student['year_code'] ?? 'FY'); ?></strong>
            </div>
            <div class="col-md-4">
                <span class="text-white-50 d-block small">Class:</span>
                <strong class="fs-6"><?php echo htmlspecialchars($student['year_code'] ?? 'FY'); ?></strong>
            </div>
            <div class="col-md-4">
                <span class="text-white-50 d-block small">Semester:</span>
                <strong class="fs-6"><?php echo htmlspecialchars($student['sem_label'] ?? 'Semester 1'); ?></strong>
            </div>
            <div class="col-md-4">
                <span class="text-white-50 d-block small">Division &amp; Batch:</span>
                <strong class="fs-6">Division <?php echo htmlspecialchars($student['division'] ?? 'A'); ?> (<?php echo htmlspecialchars($student['batch_name'] ?? '-'); ?>)</strong>
            </div>
        </div>
    </div>

    <!-- Subject Selection Filter Card -->
    <div class="card-custom p-4 mb-4 shadow-sm border-start border-primary border-4 no-print">
        <form method="GET" action="" class="row g-3 align-items-end">
            <div class="col-md-8 col-lg-6">
                <label for="student_subject_id" class="form-label fw-bold text-dark mb-1">
                    <i class="bi bi-journal-bookmark me-1 text-primary"></i> Select Subject
                </label>
                <select name="subject_id" id="student_subject_id" class="form-select form-select-md shadow-sm border-primary" required>
                    <?php foreach ($studentSubjects as $sub): ?>
                        <option value="<?php echo $sub['id']; ?>" <?php echo ($selectedSubjectId == $sub['id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($sub['subject_code'] . ' - ' . $sub['subject_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-4 col-lg-3">
                <button type="submit" class="btn btn-primary btn-md w-100 fw-bold shadow-sm">
                    <i class="bi bi-search me-1"></i> Fetch
                </button>
            </div>
        </form>
    </div>

    <!-- Practical Marksheet Table -->
    <div class="card-custom p-4 mb-4 shadow-sm">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="fw-bold text-primary mb-0">
                <i class="bi bi-journal-check me-2"></i> Practical Marksheet Table - <?php echo htmlspecialchars($selectedSubject['subject_name'] ?? 'Selected Subject'); ?> (<?php echo htmlspecialchars($selectedSubject['subject_code'] ?? ''); ?>)
            </h5>
            <span class="badge bg-primary rounded-pill px-3 py-1.5 fs-8"><?php echo count($expAssRecords); ?> Experiments</span>
        </div>
        <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle text-center mb-0" id="studentMarksheetTable">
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
                            <td colspan="8" class="text-center text-muted py-4">No practical experiment marksheet records found for this subject.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Summary Section Below Table (Clean Text Form) -->
    <div class="card-custom p-4 mb-4 shadow-sm border-start border-primary border-4">
        <h5 class="fw-bold text-primary mb-3">
            <i class="bi bi-file-text me-2"></i> Performance Summary
        </h5>
        <div class="row g-3 fs-6">
            <div class="col-md-6 col-lg-3">
                <span class="text-muted d-block small fw-bold">Average Regularity:</span>
                <strong class="text-dark fs-6"><?php echo $avgReg; ?> / 5</strong>
            </div>
            <div class="col-md-6 col-lg-3">
                <span class="text-muted d-block small fw-bold">Average Practical Conduction:</span>
                <strong class="text-dark fs-6"><?php echo $avgCond; ?> / 10</strong>
            </div>
            <div class="col-md-6 col-lg-3">
                <span class="text-muted d-block small fw-bold">Average Output:</span>
                <strong class="text-dark fs-6"><?php echo $avgOut; ?> / 5</strong>
            </div>
            <div class="col-md-6 col-lg-3">
                <span class="text-muted d-block small fw-bold">Average Viva:</span>
                <strong class="text-dark fs-6"><?php echo $avgViva; ?> / 5</strong>
            </div>
            <div class="col-md-6 col-lg-3">
                <span class="text-muted d-block small fw-bold">Overall Average Marks:</span>
                <strong class="text-primary fs-6"><?php echo $avgTotal; ?> / 25</strong>
            </div>
            <div class="col-md-6 col-lg-3">
                <span class="text-muted d-block small fw-bold">Attendance Percentage:</span>
                <strong class="<?php echo ($attPct >= 75) ? 'text-success' : 'text-danger'; ?> fs-6"><?php echo $attPct; ?>%</strong>
            </div>
            <div class="col-md-6 col-lg-3">
                <span class="text-muted d-block small fw-bold">Faculty Name:</span>
                <strong class="text-dark fs-6"><?php echo htmlspecialchars($facName); ?></strong>
            </div>
            <div class="col-md-6 col-lg-3">
                <span class="text-muted d-block small fw-bold">Overall Performance/Status:</span>
                <span class="badge <?php echo $statusBadgeClass; ?> px-2.5 py-1 fs-7 fw-bold"><?php echo $perfStatus; ?></span>
            </div>
        </div>
    </div>
</div>

<?php 
require_once __DIR__ . '/../../includes/footer.php';
return;
}
?>

<div class="container-fluid p-4">
    <!-- Header Banner -->
    <div class="card-custom p-4 mb-4 text-white" style="background: linear-gradient(135deg, #002147 0%, #0f2c59 100%);">
        <div class="row align-items-center">
            <div class="col-md-7">
                <h3 class="fw-bold mb-1"><i class="bi bi-award-fill me-2"></i> Practical Assessment Marksheet</h3>
                <p class="mb-0 text-white-50 fs-6">
                    Official Laboratory Performance &amp; Evaluation Statement | <?php echo INSTITUTE_NAME; ?>
                </p>
            </div>
            <div class="col-md-5 text-md-end mt-3 mt-md-0 d-flex gap-2 justify-content-md-end flex-wrap no-print">
                <?php if (in_array($userRole, ['student', 'parent'])): ?>
                    <?php if ($assessmentVisibility): ?>
                        <button onclick="printElement('marksheetReportArea', 'Student_Marksheet')" class="btn btn-sm btn-light text-primary fw-bold shadow-sm">
                            <i class="bi bi-printer me-1"></i> Print Report
                        </button>
                        <button onclick="saveReportAsPDF('Student_Marksheet_Report', 'marksheetReportArea')" class="btn btn-sm btn-outline-light fw-bold">
                            <i class="bi bi-file-earmark-pdf me-1"></i> Save as PDF
                        </button>
                    <?php else: ?>
                        <button disabled class="btn btn-sm btn-secondary fw-bold shadow-sm">
                            <i class="bi bi-lock-fill me-1"></i> Print Disabled
                        </button>
                    <?php endif; ?>
                <?php else: ?>
                    <button onclick="printElement('marksheetReportArea', 'Student_Marksheet')" class="btn btn-sm btn-light text-primary fw-bold shadow-sm">
                        <i class="bi bi-printer me-1"></i> Print Report
                    </button>
                    <button onclick="saveReportAsPDF('Student_Marksheet_Report', 'marksheetReportArea')" class="btn btn-sm btn-outline-light fw-bold">
                        <i class="bi bi-file-earmark-pdf me-1"></i> Save as PDF
                    </button>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Filter Controls Card: Academic Year -> Class -> Semester -> Division -> Subject -> Batch -> Fetch -->
    <div class="card-custom p-4 mb-4 no-print">
        <form method="GET" action="final_marksheet.php" class="row g-3 align-items-end">
            <?php if (in_array($userRole, ['student', 'parent'])): ?>
                <!-- 1. Academic Year -->
                <div class="col-md-2">
                    <label class="form-label fw-bold small text-muted">Academic Year</label>
                    <select name="academic_year_id" id="fm_academic_year_id" class="form-select">
                        <option value="0" <?php echo ($yearId == 0) ? 'selected' : ''; ?>>All Academic Years</option>
                        <?php foreach ($years as $y): ?>
                            <option value="<?php echo $y['id']; ?>" <?php echo ($yearId == $y['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($y['year_code']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- 2. Class -->
                <div class="col-md-2">
                    <label class="form-label fw-bold small text-muted">Class</label>
                    <select name="class_code" id="fm_class_code" class="form-select">
                        <option value="ALL" <?php echo ($classCode === 'ALL') ? 'selected' : ''; ?>>All Classes</option>
                        <option value="FY" <?php echo ($classCode === 'FY') ? 'selected' : ''; ?>>FY</option>
                        <option value="SY" <?php echo ($classCode === 'SY') ? 'selected' : ''; ?>>SY</option>
                        <option value="TY" <?php echo ($classCode === 'TY') ? 'selected' : ''; ?>>TY</option>
                        <option value="BY" <?php echo ($classCode === 'BY') ? 'selected' : ''; ?>>BY</option>
                    </select>
                </div>

                <!-- 3. Semester -->
                <div class="col-md-2">
                    <label class="form-label fw-bold small text-muted">Semester</label>
                    <select name="semester_id" id="fm_semester_id" class="form-select">
                        <option value="0" <?php echo ($semId == 0) ? 'selected' : ''; ?>>All Semesters</option>
                        <?php foreach ($semesters as $sm): ?>
                            <option value="<?php echo $sm['id']; ?>" <?php echo ($semId == $sm['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($sm['sem_label']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- 4. Division (Auto-filled & Readonly for Student/Parent) -->
                <div class="col-md-2">
                    <label class="form-label fw-bold small text-muted"><i class="bi bi-lock-fill text-warning me-1"></i> Division (Assigned)</label>
                    <input type="text" class="form-control bg-light fw-bold text-primary small" value="Division <?php echo htmlspecialchars($studentDivision); ?>" readonly title="Division is automatically assigned to student and cannot be edited.">
                    <input type="hidden" name="division" id="fm_division" value="<?php echo htmlspecialchars($studentDivision); ?>">
                </div>

                <!-- 5. Subject -->
                <div class="col-md-2">
                    <label class="form-label fw-bold small text-muted">Subject</label>
                    <select name="subject_id" id="fm_subject_id" class="form-select fw-bold">
                        <option value="0" <?php echo ($subjectId == 0) ? 'selected' : ''; ?>>-- All Subjects --</option>
                        <?php foreach ($subjects as $sb): ?>
                            <option value="<?php echo $sb['id']; ?>" <?php echo ($subjectId == $sb['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($sb['subject_name'] . ' (' . $sb['subject_code'] . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- 6. Fetch Button -->
                <div class="col-md-2">
                    <button type="submit" name="fetch_students" value="1" class="btn btn-oxford w-100 fw-bold">
                        <i class="bi bi-funnel-fill me-1"></i> Fetch
                    </button>
                </div>
            <?php else: ?>
                <!-- Staff Filter Controls -->
                <div class="col-md-2">
                    <label class="form-label fw-bold small text-muted">Academic Year</label>
                    <select name="academic_year_id" id="fm_academic_year_id" class="form-select">
                        <option value="0" <?php echo ($yearId == 0) ? 'selected' : ''; ?>>All Academic Years</option>
                        <?php foreach ($years as $y): ?>
                            <option value="<?php echo $y['id']; ?>" <?php echo ($yearId == $y['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($y['year_code']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-1">
                    <label class="form-label fw-bold small text-muted">Class</label>
                    <select name="class_code" id="fm_class_code" class="form-select">
                        <option value="ALL" <?php echo ($classCode === 'ALL') ? 'selected' : ''; ?>>All</option>
                        <option value="FY" <?php echo ($classCode === 'FY') ? 'selected' : ''; ?>>FY</option>
                        <option value="SY" <?php echo ($classCode === 'SY') ? 'selected' : ''; ?>>SY</option>
                        <option value="TY" <?php echo ($classCode === 'TY') ? 'selected' : ''; ?>>TY</option>
                        <option value="BY" <?php echo ($classCode === 'BY') ? 'selected' : ''; ?>>BY</option>
                    </select>
                </div>

                <div class="col-md-2">
                    <label class="form-label fw-bold small text-muted">Semester</label>
                    <select name="semester_id" id="fm_semester_id" class="form-select">
                        <option value="0" <?php echo ($semId == 0) ? 'selected' : ''; ?>>All Semesters</option>
                        <?php foreach ($semesters as $sm): ?>
                            <option value="<?php echo $sm['id']; ?>" <?php echo ($semId == $sm['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($sm['sem_label']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-1">
                    <label class="form-label fw-bold small text-muted">Division</label>
                    <select name="division" id="fm_division" class="form-select">
                        <option value="ALL" <?php echo ($division === 'ALL') ? 'selected' : ''; ?>>All</option>
                        <option value="A" <?php echo ($division === 'A') ? 'selected' : ''; ?>>A</option>
                        <option value="B" <?php echo ($division === 'B') ? 'selected' : ''; ?>>B</option>
                        <option value="C" <?php echo ($division === 'C') ? 'selected' : ''; ?>>C</option>
                        <option value="D" <?php echo ($division === 'D') ? 'selected' : ''; ?>>D</option>
                    </select>
                </div>

                <div class="col-md-3">
                    <label class="form-label fw-bold small text-muted"><i class="bi bi-lock-fill text-warning me-1"></i> Subject (Assigned)</label>
                    <select name="subject_id" id="fm_subject_id" class="form-select fw-bold">
                        <option value="0" <?php echo ($subjectId == 0) ? 'selected' : ''; ?>>-- All Subjects --</option>
                        <?php foreach ($subjects as $sb): ?>
                            <option value="<?php echo $sb['id']; ?>" <?php echo ($subjectId == $sb['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($sb['subject_name'] . ' (' . $sb['subject_code'] . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <input type="text" id="fm_subject_display" class="form-control bg-light fw-bold text-primary small mt-1" value="<?php echo htmlspecialchars($assignedSubName ?? 'Loading...'); ?>" readonly style="display: none;">
                </div>

                <div class="col-md-2">
                    <label class="form-label fw-bold small text-muted">Batch</label>
                    <select name="batch_id" id="fm_batch_id" class="form-select fw-bold">
                        <option value="0">All Batches</option>
                        <?php foreach ($assignedBatches as $ab): ?>
                            <option value="<?php echo $ab['id']; ?>" <?php echo ($batchId == $ab['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($ab['batch_name'] . ($ab['division'] ? ' (' . $ab['division'] . ')' : '')); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-1">
                    <button type="submit" name="fetch_students" value="1" class="btn btn-oxford w-100 fw-bold">
                        <i class="bi bi-funnel-fill me-1"></i> Fetch
                    </button>
                </div>
            <?php endif; ?>
        </form>
    </div>

    <!-- Student / Parent Warning Notice if Visibility Locked -->
    <?php if (in_array($userRole, ['student', 'parent']) && !$assessmentVisibility): ?>
        <div class="alert alert-warning p-4 shadow-sm text-center mb-4 card-custom">
            <i class="bi bi-lock-fill fs-1 text-warning d-block mb-2"></i>
            <h4 class="fw-bold">Assessment &amp; Marksheet Access Disabled</h4>
            <p class="mb-0 text-dark">Assessment and Marksheet access has not been enabled by the Admin/HOD.</p>
        </div>
    <?php endif; ?>

    <!-- Display Marksheet Content for Faculty / Staff Roles -->
    <?php if (!in_array($userRole, ['student', 'parent'])): ?>
        <div id="marksheetReportArea">
            <!-- Header Action Bar Above Student Directory Table -->
            <div class="card-custom p-4 mb-4">
                <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                    <div>
                        <h5 class="fw-bold text-dark mb-1">
                            <i class="bi bi-people-fill me-2 text-primary"></i> Batch Enrolled Students List
                        </h5>
                        <p class="text-muted small mb-0">
                            Subject: <strong class="text-primary"><?php echo htmlspecialchars($assignedSubName); ?></strong> | 
                            Total Enrolled: <strong class="text-dark"><?php echo count($batchStudents); ?> Students</strong>
                        </p>
                    </div>

                    <div class="d-flex align-items-center gap-2">
                        <!-- Overall Batch Report Button -->
                        <button type="button" class="btn btn-oxford fw-bold shadow-sm" data-bs-toggle="modal" data-bs-target="#overallBatchReportModal">
                            <i class="bi bi-file-earmark-bar-graph-fill me-1 text-warning"></i> Overall Batch Report
                        </button>
                    </div>
                </div>

                <!-- Search Input for Student List -->
                <div class="mt-3">
                    <div class="input-group">
                        <span class="input-group-text bg-light text-muted"><i class="bi bi-search"></i></span>
                        <input type="text" id="marksheetStudentSearch" class="form-control" placeholder="Type Student Name, ZPRN, or Roll Number to filter list..." onkeyup="filterMarksheetStudentTable()">
                    </div>
                </div>
            </div>

            <!-- Student Directory Table -->
            <div class="card-custom p-4 mb-4">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0" id="marksheetStudentTable">
                        <thead class="table-dark">
                            <tr>
                                <th style="width: 120px;">Roll No.</th>
                                <th style="width: 160px;">ZPRN</th>
                                <th>Student Name</th>
                                <th style="width: 140px;" class="text-center">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($batchStudents)): ?>
                                <?php foreach ($batchStudents as $st): ?>
                                    <tr class="student-marksheet-row" data-search-match="true">
                                        <td><span class="badge bg-secondary fs-7 px-2 py-1"><?php echo htmlspecialchars($st['roll_no']); ?></span></td>
                                        <td><strong class="text-primary"><?php echo htmlspecialchars($st['prn']); ?></strong></td>
                                        <td class="fw-bold text-dark"><?php echo htmlspecialchars($st['name']); ?></td>
                                        <td class="text-center">
                                            <button type="button" class="btn btn-sm btn-oxford fw-bold px-3 shadow-sm" data-bs-toggle="modal" data-bs-target="#studentMarksheetModal_<?php echo $st['id']; ?>">
                                                <i class="bi bi-eye-fill me-1 text-warning"></i> View
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="4" class="text-center text-muted py-4">
                                        <i class="bi bi-person-x fs-2 d-block mb-1 text-muted"></i>
                                        No students found matching the selected batch and filter criteria.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination Footer -->
                <?php if (!empty($batchStudents)): ?>
                    <div class="d-flex justify-content-between align-items-center mt-3 pt-3 border-top">
                        <small class="text-muted fw-bold" id="marksheetPageInfo">Loading pagination...</small>
                        <div class="btn-group btn-group-sm">
                            <button type="button" class="btn btn-outline-secondary fw-bold" id="marksheetPrevBtn" onclick="changeMarksheetPage(-1)">
                                <i class="bi bi-chevron-left me-1"></i> Previous
                            </button>
                            <button type="button" class="btn btn-outline-secondary fw-bold" id="marksheetNextBtn" onclick="changeMarksheetPage(1)">
                                Next <i class="bi bi-chevron-right ms-1"></i>
                            </button>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- 1. OVERALL BATCH REPORT MODAL -->
        <div class="modal fade" id="overallBatchReportModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header bg-oxford text-white">
                        <h5 class="modal-title fw-bold text-white">
                            <i class="bi bi-file-earmark-bar-graph-fill me-2 text-warning"></i> Overall Batch Marksheet Report
                        </h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>

                    <div class="modal-body p-4" id="overallBatchReportArea">
                        <!-- Report Header Banner -->
                        <div class="text-center mb-4 pb-3 border-bottom border-2">
                            <h3 class="fw-bold text-primary mb-1"><?php echo INSTITUTE_NAME; ?></h3>
                            <h6 class="fw-bold text-dark text-uppercase mb-2">Department of Electronics &amp; Computer Engineering</h6>
                            <span class="badge bg-primary fs-6 px-3 py-2 text-white">CONSOLIDATED BATCH PRACTICAL MARKSHEET</span>
                        </div>

                        <!-- Report Summary Metadata Box -->
                        <div class="row g-3 mb-4 p-3 bg-light rounded border">
                            <div class="col-md-3">
                                <small class="text-muted d-block fw-bold uppercase">Assigned Subject</small>
                                <strong class="text-primary"><?php echo htmlspecialchars($assignedSubName); ?></strong>
                            </div>
                            <div class="col-md-3">
                                <small class="text-muted d-block fw-bold uppercase">Target Batch</small>
                                <strong class="text-dark"><?php echo (!empty($batchStudents) ? htmlspecialchars($batchStudents[0]['batch_name'] ?? 'Assigned Batch') : 'Selected Batch'); ?></strong>
                            </div>
                            <div class="col-md-3">
                                <small class="text-muted d-block fw-bold uppercase">Class / Semester / Div</small>
                                <strong class="text-dark"><?php echo htmlspecialchars($classCode); ?> — Div <?php echo htmlspecialchars($division); ?></strong>
                            </div>
                            <div class="col-md-3">
                                <small class="text-muted d-block fw-bold uppercase">Total Enrolled Students</small>
                                <strong class="text-success"><?php echo count($batchStudents); ?> Students</strong>
                            </div>
                        </div>

                        <!-- Full Batch Marksheet Matrix Table -->
                        <div class="table-responsive">
                            <table class="table table-bordered table-striped align-middle text-center mb-0">
                                <thead class="table-dark">
                                    <tr>
                                        <th style="width: 50px;">#</th>
                                        <th style="width: 90px;">Roll No.</th>
                                        <th style="width: 120px;">ZPRN</th>
                                        <th class="text-start">Student Name</th>
                                        <?php foreach ($subjectPracticals as $p): ?>
                                            <th style="width: 65px;" title="<?php echo htmlspecialchars($p['experiment_title']); ?>">Exp <?php echo $p['experiment_no']; ?></th>
                                        <?php endforeach; ?>
                                        <th style="width: 100px;">Total</th>
                                        <th style="width: 90px;">Pct %</th>
                                        <th style="width: 140px;">Grade Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (!empty($batchStudents)): ?>
                                        <?php $bIdx = 1; foreach ($batchStudents as $st): ?>
                                            <?php 
                                                $stId = $st['id'];
                                                $stScored = 0;
                                                $maxExpPossible = count($subjectPracticals) * 25;
                                            ?>
                                            <tr>
                                                <td class="fw-bold text-muted"><?php echo $bIdx++; ?></td>
                                                <td><span class="badge bg-secondary"><?php echo htmlspecialchars($st['roll_no']); ?></span></td>
                                                <td><strong class="text-primary small"><?php echo htmlspecialchars($st['prn']); ?></strong></td>
                                                <td class="text-start fw-bold text-dark"><?php echo htmlspecialchars($st['name']); ?></td>
                                                
                                                <?php foreach ($subjectPracticals as $p): ?>
                                                    <?php 
                                                        $evalRow = $batchAssessments[$stId][$p['id']] ?? null;
                                                        $expScore = $evalRow ? (int)$evalRow['total_marks'] : 0;
                                                        $stScored += $expScore;
                                                    ?>
                                                    <td>
                                                        <?php if ($evalRow): ?>
                                                            <strong class="text-dark"><?php echo $expScore; ?></strong>
                                                        <?php else: ?>
                                                            <span class="text-muted small">-</span>
                                                        <?php endif; ?>
                                                    </td>
                                                <?php endforeach; ?>

                                                <?php 
                                                    $stPct = ($maxExpPossible > 0) ? round(($stScored / $maxExpPossible) * 100, 1) : 0;
                                                ?>
                                                <td><strong class="text-primary"><?php echo $stScored; ?> / <?php echo $maxExpPossible; ?></strong></td>
                                                <td><strong class="text-dark"><?php echo $stPct; ?>%</strong></td>
                                                <td>
                                                    <span class="badge <?php echo ($stPct >= 75) ? 'bg-success' : (($stPct >= 60) ? 'bg-primary' : 'bg-danger'); ?> px-2 py-1">
                                                        <?php echo ($stPct >= 75) ? 'DISTINCTION' : (($stPct >= 60) ? 'FIRST CLASS' : 'NEEDS IMPR.'); ?>
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="<?php echo (5 + count($subjectPracticals)); ?>" class="text-muted py-3">No students found in batch.</td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="modal-footer bg-light no-print">
                        <button type="button" onclick="printElement('overallBatchReportArea', 'Overall_Batch_Marksheet_Report')" class="btn btn-oxford fw-bold btn-sm">
                            <i class="bi bi-printer me-1 text-warning"></i> Print Report
                        </button>
                        <button type="button" onclick="saveReportAsPDF('Overall_Batch_Marksheet_Report', 'overallBatchReportArea')" class="btn btn-outline-danger fw-bold btn-sm">
                            <i class="bi bi-file-earmark-pdf me-1"></i> Save as PDF
                        </button>
                        <button type="button" class="btn btn-secondary btn-sm fw-bold" data-bs-dismiss="modal">Close</button>
                    </div>
                </div>
            </div>
        </div>

        <!-- 2. INDIVIDUAL STUDENT MARKSHEET MODALS -->
        <?php foreach ($batchStudents as $st): ?>
            <?php 
                $stId = $st['id'];
                $stScored = 0;
                $maxExpPossible = count($subjectPracticals) * 25;
                foreach ($subjectPracticals as $p) {
                    $evalRow = $batchAssessments[$stId][$p['id']] ?? null;
                    if ($evalRow) {
                        $stScored += (int)$evalRow['total_marks'];
                    }
                }
                $stPct = ($maxExpPossible > 0) ? round(($stScored / $maxExpPossible) * 100, 1) : 0;
            ?>
            <div class="modal fade" id="studentMarksheetModal_<?php echo $stId; ?>" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
                    <div class="modal-content">
                        <div class="modal-header bg-oxford text-white">
                            <h5 class="modal-title fw-bold text-white">
                                <i class="bi bi-person-badge-fill me-2 text-warning"></i> Student Marksheet — <?php echo htmlspecialchars($st['name']); ?>
                            </h5>
                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>

                        <div class="modal-body p-4" id="studentMarksheetBody_<?php echo $stId; ?>">
                            <!-- Individual Header Card -->
                            <div class="p-3 mb-4 bg-light rounded border">
                                <div class="row align-items-center">
                                    <div class="col-md-8">
                                        <h5 class="fw-bold text-dark mb-1"><?php echo htmlspecialchars($st['name']); ?></h5>
                                        <div class="d-flex flex-wrap gap-3 text-muted small mt-1">
                                            <span>ZPRN: <strong class="text-primary"><?php echo htmlspecialchars($st['prn']); ?></strong></span>
                                            <span>Roll No: <strong><?php echo htmlspecialchars($st['roll_no']); ?></strong></span>
                                            <span>Batch: <strong><?php echo htmlspecialchars($st['batch_name'] ?? 'Batch C1'); ?></strong></span>
                                            <span>Class: <strong><?php echo htmlspecialchars($st['year_code']); ?> — Div <?php echo htmlspecialchars($st['division'] ?? 'C'); ?></strong></span>
                                        </div>
                                    </div>
                                    <div class="col-md-4 text-md-end mt-3 mt-md-0">
                                        <div class="p-2 bg-white rounded border border-primary text-center">
                                            <small class="text-muted d-block fw-bold uppercase">Overall Subject Score</small>
                                            <span class="fs-4 fw-bold text-primary"><?php echo $stPct; ?>%</span>
                                            <span class="badge <?php echo ($stPct >= 75) ? 'bg-success' : (($stPct >= 60) ? 'bg-primary' : 'bg-danger'); ?> d-block mx-auto mt-1">
                                                <?php echo ($stPct >= 75) ? 'FIRST CLASS WITH DISTINCTION' : (($stPct >= 60) ? 'FIRST CLASS' : 'NEEDS IMPROVEMENT'); ?>
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Experiment Marks Table -->
                            <h6 class="fw-bold text-primary mb-3">
                                <i class="bi bi-journal-check me-1"></i> Experiment-Wise Evaluation Statement (<?php echo htmlspecialchars($assignedSubName); ?>)
                            </h6>
                            <div class="table-responsive">
                                <table class="table table-bordered table-sm align-middle text-center mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th style="width: 60px;">Exp #</th>
                                            <th class="text-start">Experiment Title</th>
                                            <th style="width: 100px;">Date</th>
                                            <th style="width: 80px;">Reg (5)</th>
                                            <th style="width: 90px;">Cond (10)</th>
                                            <th style="width: 80px;">Out (5)</th>
                                            <th style="width: 80px;">Viva (5)</th>
                                            <th style="width: 100px;">Total (/25)</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php if (!empty($subjectPracticals)): ?>
                                            <?php foreach ($subjectPracticals as $p): ?>
                                                <?php $evalRow = $batchAssessments[$stId][$p['id']] ?? null; ?>
                                                <tr>
                                                    <td><span class="badge bg-secondary">Exp <?php echo $p['experiment_no']; ?></span></td>
                                                    <td class="text-start fw-bold text-dark"><?php echo htmlspecialchars($p['experiment_title']); ?></td>
                                                    <td><small class="text-muted"><?php echo htmlspecialchars($p['practical_date']); ?></small></td>
                                                    <td><?php echo (int)($evalRow['regularity_marks'] ?? 0); ?></td>
                                                    <td><?php echo (int)($evalRow['conduction_marks'] ?? 0); ?></td>
                                                    <td><?php echo (int)($evalRow['output_marks'] ?? 0); ?></td>
                                                    <td><?php echo (int)($evalRow['viva_marks'] ?? 0); ?></td>
                                                    <td><strong class="text-primary"><?php echo (int)($evalRow['total_marks'] ?? 0); ?> / 25</strong></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <tr>
                                                <td colspan="8" class="text-center text-muted py-3">No practical experiments scheduled for this subject.</td>
                                            </tr>
                                        <?php endif; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>

                        <div class="modal-footer bg-light no-print">
                            <button type="button" onclick="printElement('studentMarksheetBody_<?php echo $stId; ?>', 'Student_Practical_Marksheet')" class="btn btn-oxford fw-bold btn-sm">
                                <i class="bi bi-printer me-1 text-warning"></i> Print Report
                            </button>
                            <button type="button" onclick="saveReportAsPDF('Student_Marksheet_<?php echo htmlspecialchars($st['prn']); ?>', 'studentMarksheetBody_<?php echo $stId; ?>')" class="btn btn-outline-danger fw-bold btn-sm">
                                <i class="bi bi-file-earmark-pdf me-1"></i> Save as PDF
                            </button>
                            <button type="button" class="btn btn-secondary btn-sm fw-bold" data-bs-dismiss="modal">Close</button>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>

    <!-- Display Marksheet Content for Student / Parent Roles -->
    <?php if (in_array($userRole, ['student', 'parent']) && $assessmentVisibility): ?>
        <div id="marksheetReportArea">
            <?php if ($student): ?>
                <!-- Student Profile Card -->
                <div class="card-custom p-4 mb-4">
                    <div class="row align-items-center">
                        <div class="col-md-8">
                            <h4 class="fw-bold text-dark mb-1"><?php echo htmlspecialchars($student['name']); ?></h4>
                            <div class="d-flex flex-wrap gap-3 text-muted small mt-2">
                                <span>ZPRN: <strong class="text-primary"><?php echo htmlspecialchars($student['prn']); ?></strong></span>
                                <span>Roll No: <strong><?php echo htmlspecialchars($student['roll_no']); ?></strong></span>
                                <span>Batch: <strong><?php echo htmlspecialchars($student['batch_name'] ?? 'Batch C1'); ?></strong></span>
                                <span>Dept: <strong><?php echo htmlspecialchars($student['dept_name']); ?></strong></span>
                                <span>Class: <strong><?php echo htmlspecialchars($student['year_code']); ?> — <?php echo htmlspecialchars($student['sem_label']); ?></strong></span>
                            </div>
                        </div>
                        <div class="col-md-4 text-md-end mt-3 mt-md-0">
                            <div class="p-3 bg-light rounded border border-primary text-center">
                                <small class="text-muted d-block uppercase fw-bold">Overall Marksheet Score</small>
                                <span class="fs-2 fw-bold text-primary"><?php echo $overallPct; ?>%</span>
                                <span class="badge <?php echo ($overallPct >= 75) ? 'bg-success' : (($overallPct >= 60) ? 'bg-primary' : 'bg-danger'); ?> d-block mx-auto mt-1">
                                    <?php echo ($overallPct >= 75) ? 'FIRST CLASS WITH DISTINCTION' : (($overallPct >= 60) ? 'FIRST CLASS' : 'NEEDS IMPROVEMENT'); ?>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Detailed Experiment Breakdown Tables -->
                <?php if (!empty($subjectSummaries)): ?>
                    <?php foreach ($subjectSummaries as $subId => $sum): ?>
                        <div class="card-custom p-4 mb-4">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <div>
                                    <span class="badge bg-primary px-3 py-2 mb-1"><?php echo htmlspecialchars($sum['subject_code']); ?></span>
                                    <h5 class="fw-bold text-dark mb-0"><?php echo htmlspecialchars($sum['subject_name']); ?></h5>
                                </div>
                                <div>
                                    <span class="badge <?php echo ($sum['pct'] >= 75) ? 'bg-success' : (($sum['pct'] >= 60) ? 'bg-primary' : 'bg-danger'); ?> fs-6 px-3 py-2">
                                        Subject Score: <?php echo $sum['pct']; ?>%
                                    </span>
                                </div>
                            </div>

                            <div class="table-responsive">
                                <table class="table table-bordered table-sm align-middle text-center mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th style="width: 60px;">Exp #</th>
                                            <th class="text-start">Experiment Title</th>
                                            <th style="width: 100px;">Date</th>
                                            <th style="width: 80px;">Reg (5)</th>
                                            <th style="width: 90px;">Cond (10)</th>
                                            <th style="width: 80px;">Out (5)</th>
                                            <th style="width: 80px;">Viva (5)</th>
                                            <th style="width: 100px;">Total (/25)</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($sum['records'] as $r): ?>
                                            <tr>
                                                <td><span class="badge bg-secondary">Exp <?php echo $r['experiment_no']; ?></span></td>
                                                <td class="text-start fw-bold text-dark"><?php echo htmlspecialchars($r['experiment_title']); ?></td>
                                                <td><small class="text-muted"><?php echo htmlspecialchars($r['practical_date']); ?></small></td>
                                                <td><?php echo (int)($r['regularity_marks'] ?? 0); ?></td>
                                                <td><?php echo (int)($r['conduction_marks'] ?? 0); ?></td>
                                                <td><?php echo (int)($r['output_marks'] ?? 0); ?></td>
                                                <td><?php echo (int)($r['viva_marks'] ?? 0); ?></td>
                                                <td><strong class="text-primary"><?php echo (int)($r['total_marks'] ?? 0); ?> / 25</strong></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<script src="<?php echo BASE_URL; ?>assets/js/faculty_filter_chain.js"></script>
<script>
let currentMarksheetPage = 1;
const marksheetRowsPerPage = 10;

function filterMarksheetStudentTable() {
    const input = document.getElementById("marksheetStudentSearch");
    const filter = input ? input.value.toUpperCase() : "";
    const table = document.getElementById("marksheetStudentTable");
    if (!table) return;
    const tr = table.getElementsByClassName("student-marksheet-row");

    for (let i = 0; i < tr.length; i++) {
        const text = tr[i].textContent || tr[i].innerText;
        if (text.toUpperCase().indexOf(filter) > -1) {
            tr[i].setAttribute("data-search-match", "true");
        } else {
            tr[i].setAttribute("data-search-match", "false");
            tr[i].style.display = "none";
        }
    }
    currentMarksheetPage = 1;
    renderMarksheetPagination();
}

function renderMarksheetPagination() {
    const table = document.getElementById("marksheetStudentTable");
    if (!table) return;
    const rows = Array.from(table.getElementsByClassName("student-marksheet-row")).filter(
        row => row.getAttribute("data-search-match") !== "false"
    );

    const totalPages = Math.ceil(rows.length / marksheetRowsPerPage) || 1;
    if (currentMarksheetPage > totalPages) currentMarksheetPage = totalPages;
    if (currentMarksheetPage < 1) currentMarksheetPage = 1;

    const startIdx = (currentMarksheetPage - 1) * marksheetRowsPerPage;
    const endIdx = startIdx + marksheetRowsPerPage;

    rows.forEach((row, idx) => {
        if (idx >= startIdx && idx < endIdx) {
            row.style.display = "";
        } else {
            row.style.display = "none";
        }
    });

    const pageInfo = document.getElementById("marksheetPageInfo");
    if (pageInfo) {
        pageInfo.innerText = `Showing Page ${currentMarksheetPage} of ${totalPages} (${rows.length} Total Batch Students)`;
    }

    const prevBtn = document.getElementById("marksheetPrevBtn");
    const nextBtn = document.getElementById("marksheetNextBtn");
    if (prevBtn) prevBtn.disabled = (currentMarksheetPage === 1);
    if (nextBtn) nextBtn.disabled = (currentMarksheetPage === totalPages || totalPages === 0);
}

function changeMarksheetPage(delta) {
    currentMarksheetPage += delta;
    renderMarksheetPagination();
}

document.addEventListener('DOMContentLoaded', function() {
    initFacultyFilterChain({
        yearId: 'fm_academic_year_id',
        classCode: 'fm_class_code',
        semId: 'fm_semester_id',
        division: 'fm_division',
        subjectId: 'fm_subject_id',
        subjectDisplayId: 'fm_subject_display',
        batchId: 'fm_batch_id',
        baseUrl: '<?php echo BASE_URL; ?>'
    });
    filterMarksheetStudentTable();
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
