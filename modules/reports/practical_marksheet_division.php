<?php
$pageTitle = "Practical Marksheet (Division Wise) - Practical Assessment ERP";
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
checkAuth();

$pdo = getDBConnection();
$userRole = $_SESSION['role_key'] ?? '';
$userId = $_SESSION['user_id'] ?? 0;

// Fetch Staff profile for current user
$userStmt = $pdo->prepare("SELECT name, emp_id FROM staff_profiles WHERE user_id = ?");
$userStmt->execute([$userId]);
$userProfile = $userStmt->fetch(PDO::FETCH_ASSOC);
$generatedByName = $userProfile['name'] ?? $_SESSION['username'] ?? 'Staff Member';
$generatedByEmpId = $userProfile['emp_id'] ?? ('USR-' . $userId);

// Reference Dropdowns Data
$years = $pdo->query("SELECT * FROM academic_years ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
$semesters = $pdo->query("SELECT * FROM semesters ORDER BY sem_number ASC")->fetchAll(PDO::FETCH_ASSOC);

// Selected Filters from GET request
$yearId = (int)($_GET['year_id'] ?? 0);
$classCode = sanitizeInput($_GET['class_code'] ?? 'FY');
$semId = (int)($_GET['sem_id'] ?? 0);
$division = sanitizeInput($_GET['division'] ?? 'A');
$subjectId = (int)($_GET['subject_id'] ?? 0);
$fetchMarksheet = isset($_GET['fetch_marksheet']) || $subjectId > 0;

$classSemMap = [
    'FY' => [1, 2],
    'SY' => [3, 4],
    'TY' => [5, 6],
    'BY' => [7, 8]
];

// Fetch Available Subjects based on Role and Filter Selection
if (in_array($userRole, ['faculty', 'gfm'])) {
    $subSql = "
        SELECT DISTINCT s.id, s.subject_code, s.subject_name, s.department_id, s.semester_id, ay.year_code, sem.sem_label 
        FROM subjects s 
        JOIN subject_faculty sf ON s.id = sf.subject_id 
        LEFT JOIN academic_years ay ON s.academic_year_id = ay.id 
        LEFT JOIN semesters sem ON s.semester_id = sem.id 
        WHERE sf.faculty_user_id = ?
    ";
    $subParams = [$userId];
    if ($yearId > 0) {
        $subSql .= " AND (s.academic_year_id = ? OR s.academic_year_id IS NULL OR s.academic_year_id = 0)";
        $subParams[] = $yearId;
    }
    if ($semId > 0) {
        $subSql .= " AND (s.semester_id = ? OR s.semester_id IS NULL OR s.semester_id = 0)";
        $subParams[] = $semId;
    } elseif (!empty($classCode) && isset($classSemMap[$classCode])) {
        $inClause = implode(',', $classSemMap[$classCode]);
        $subSql .= " AND (s.semester_id IN ($inClause) OR s.semester_id IS NULL OR s.semester_id = 0)";
    }
    $subSql .= " ORDER BY s.subject_name ASC";
    $subStmt = $pdo->prepare($subSql);
    $subStmt->execute($subParams);
    $subjects = $subStmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($subjects)) {
        $subStmtAll = $pdo->prepare("SELECT DISTINCT s.id, s.subject_code, s.subject_name FROM subjects s JOIN subject_faculty sf ON s.id = sf.subject_id WHERE sf.faculty_user_id = ? ORDER BY s.subject_name ASC");
        $subStmtAll->execute([$userId]);
        $subjects = $subStmtAll->fetchAll(PDO::FETCH_ASSOC);
    }
} else {
    // Admin, HOD, Class Teacher
    $subSql = "
        SELECT DISTINCT s.id, s.subject_code, s.subject_name, s.department_id, s.semester_id, ay.year_code, sem.sem_label 
        FROM subjects s 
        LEFT JOIN academic_years ay ON s.academic_year_id = ay.id 
        LEFT JOIN semesters sem ON s.semester_id = sem.id 
        WHERE 1=1
    ";
    $subParams = [];
    if ($semId > 0) {
        $subSql .= " AND (s.semester_id = ? OR s.semester_id IS NULL OR s.semester_id = 0)";
        $subParams[] = $semId;
    } elseif (!empty($classCode) && isset($classSemMap[$classCode])) {
        $inClause = implode(',', $classSemMap[$classCode]);
        $subSql .= " AND (s.semester_id IN ($inClause) OR s.semester_id IS NULL OR s.semester_id = 0)";
    }
    if ($yearId > 0) {
        $subSql .= " AND (s.academic_year_id = ? OR s.academic_year_id IS NULL OR s.academic_year_id = 0)";
        $subParams[] = $yearId;
    }
    $subSql .= " ORDER BY s.subject_name ASC";
    $subStmt = $pdo->prepare($subSql);
    $subStmt->execute($subParams);
    $subjects = $subStmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($subjects)) {
        $subjects = $pdo->query("SELECT id, subject_code, subject_name FROM subjects ORDER BY subject_name ASC")->fetchAll(PDO::FETCH_ASSOC);
    }
}

// Auto-fill selected subject if only 1 subject available or first access
if ($subjectId == 0 && !empty($subjects)) {
    $subjectId = (int)$subjects[0]['id'];
    $fetchMarksheet = true;
}

// Data structures for Marksheet Report
$currentSubject = null;
$subjectTeacherName = 'Assigned Faculty';
$allPracticals = [];
$studentsList = [];
$studentMatrixMap = [];
$studentAveragesMap = [];
$displayPracticals = [];
$totalExperimentsCount = 0;
$divisionSummary = [
    'total_students' => 0,
    'avg_marks' => 0,
    'highest_marks' => 0,
    'lowest_marks' => 0
];

if (!function_exists('getRomanNumeral')) {
    function getRomanNumeral($num) {
        $n = intval($num);
        $res = '';
        $romanMap = [
            'M' => 1000, 'CM' => 900, 'D' => 500, 'CD' => 400,
            'C' => 100,  'XC' => 90,  'L' => 50,  'XL' => 40,
            'X' => 10,   'IX' => 9,   'V' => 5,   'IV' => 4,  'I' => 1
        ];
        foreach ($romanMap as $roman => $value) {
            $matches = intval($n / $value);
            $res .= str_repeat($roman, $matches);
            $n = $n % $value;
        }
        return $res ?: $num;
    }
}

if ($fetchMarksheet && $subjectId > 0) {
    // Fetch Subject Details
    $subInfoStmt = $pdo->prepare("
        SELECT s.*, ay.year_code, sem.sem_label 
        FROM subjects s 
        LEFT JOIN academic_years ay ON s.academic_year_id = ay.id 
        LEFT JOIN semesters sem ON s.semester_id = sem.id 
        WHERE s.id = ?
    ");
    $subInfoStmt->execute([$subjectId]);
    $currentSubject = $subInfoStmt->fetch(PDO::FETCH_ASSOC);

    if ($currentSubject) {
        // Fetch Subject Teacher Name
        $stNameStmt = $pdo->prepare("
            SELECT sp.name 
            FROM subject_faculty sf 
            JOIN staff_profiles sp ON sf.faculty_user_id = sp.user_id 
            WHERE sf.subject_id = ? 
            LIMIT 1
        ");
        $stNameStmt->execute([$subjectId]);
        $subjectTeacherName = $stNameStmt->fetchColumn();

        if (empty($subjectTeacherName)) {
            $uNameStmt = $pdo->prepare("
                SELECT u.username 
                FROM subject_faculty sf 
                JOIN users u ON sf.faculty_user_id = u.id 
                WHERE sf.subject_id = ? 
                LIMIT 1
            ");
            $uNameStmt->execute([$subjectId]);
            $subjectTeacherName = $uNameStmt->fetchColumn() ?: 'Assigned Faculty';
        }

        // Fetch all practical experiments created for this subject
        $pStmt = $pdo->prepare("SELECT id, experiment_no, experiment_title FROM practicals WHERE subject_id = ? ORDER BY experiment_no ASC");
        $pStmt->execute([$subjectId]);
        $allPracticals = $pStmt->fetchAll(PDO::FETCH_ASSOC);
        $totalExperimentsCount = count($allPracticals);
        $practicalIds = array_column($allPracticals, 'id');

        // Determine list of experiment columns to display (default 8 if none created yet)
        if (!empty($allPracticals)) {
            foreach ($allPracticals as $idx => $p) {
                $expNo = (int)($p['experiment_no'] ?? ($idx + 1));
                $displayPracticals[] = [
                    'id' => $p['id'],
                    'label' => 'Expt ' . getRomanNumeral($expNo),
                    'title' => $p['experiment_title'] ?? ''
                ];
            }
        } else {
            for ($i = 1; $i <= 8; $i++) {
                $displayPracticals[] = [
                    'id' => 0,
                    'label' => 'Expt ' . getRomanNumeral($i),
                    'title' => 'Experiment ' . $i
                ];
            }
        }
        $totalExpColsCount = count($displayPracticals);

        // Fetch all students in selected division & class
        $stSql = "SELECT s.id, s.roll_no, s.prn, s.name, s.division, s.year_code FROM students s WHERE 1=1";
        $stParams = [];

        if (!empty($division) && $division !== 'ALL') {
            $divClean = str_replace('Division ', '', trim($division));
            $divFull = 'Division ' . $divClean;
            $stSql .= " AND (s.division = ? OR s.division = ? OR s.division = ? OR s.division IS NULL OR s.division = '')";
            $stParams[] = $division;
            $stParams[] = $divClean;
            $stParams[] = $divFull;
        }
        if (!empty($classCode) && $classCode !== 'ALL') {
            $stSql .= " AND (s.year_code = ? OR s.class = ? OR s.year_code IS NULL OR s.year_code = '')";
            $stParams[] = $classCode;
            $stParams[] = $classCode;
        }

        $trySql = $stSql;
        $tryParams = $stParams;
        if ($yearId > 0) {
            $trySql .= " AND s.academic_year_id = ?";
            $tryParams[] = $yearId;
        }
        if ($semId > 0) {
            $trySql .= " AND s.semester_id = ?";
            $tryParams[] = $semId;
        }
        $trySql .= " ORDER BY CAST(s.roll_no AS UNSIGNED) ASC, s.roll_no ASC";
        $stStmt = $pdo->prepare($trySql);
        $stStmt->execute($tryParams);
        $studentsList = $stStmt->fetchAll(PDO::FETCH_ASSOC);

        if (empty($studentsList)) {
            $stSql .= " ORDER BY CAST(s.roll_no AS UNSIGNED) ASC, s.roll_no ASC";
            $stStmt = $pdo->prepare($stSql);
            $stStmt->execute($stParams);
            $studentsList = $stStmt->fetchAll(PDO::FETCH_ASSOC);
        }

        // Role-based scope restriction for GFM:
        if ($userRole === 'gfm') {
            $studentsList = array_values(array_filter($studentsList, function($st) use ($pdo, $userId) {
                return isStudentInGfmScope($pdo, $userId, $st['id']);
            }));
        }

        // Fetch evaluation records for all experiments of this subject
        if (!empty($practicalIds)) {
            $inPrac = implode(',', array_fill(0, count($practicalIds), '?'));
            $assStmt = $pdo->prepare("
                SELECT student_id, practical_id, regularity_marks, conduction_marks, output_marks, viva_marks, total_marks 
                FROM assessments 
                WHERE practical_id IN ($inPrac)
            ");
            $assStmt->execute($practicalIds);
            $rawAss = $assStmt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($rawAss as $ra) {
                $studentMatrixMap[$ra['student_id']][$ra['practical_id']] = $ra;
            }
        }

        // Compute Experiment-wise marks (5 Reg + 20 Performance), Total Marks & Out of 25 for each student
        $totalsList = [];
        foreach ($studentsList as $st) {
            $stId = $st['id'];
            $sumStudentMarks = 0;
            $expScores = [];

            foreach ($displayPracticals as $dp) {
                $pId = $dp['id'];
                $rec = ($pId > 0 && isset($studentMatrixMap[$stId][$pId])) ? $studentMatrixMap[$stId][$pId] : null;

                if ($rec) {
                    $reg = (int)($rec['regularity_marks'] ?? 0);
                    $perf = (int)($rec['conduction_marks'] ?? 0) + (int)($rec['output_marks'] ?? 0) + (int)($rec['viva_marks'] ?? 0);
                    $tot = (int)($rec['total_marks'] ?? ($reg + $perf));
                } else {
                    $reg = 0;
                    $perf = 0;
                    $tot = 0;
                }

                $sumStudentMarks += $tot;
                $expScores[] = [
                    'regularity' => $reg,
                    'performance' => $perf,
                    'total' => $tot
                ];
            }

            $outOf25 = ($totalExpColsCount > 0) ? (int)round($sumStudentMarks / $totalExpColsCount) : 0;
            $totalsList[] = $outOf25;

            $studentAveragesMap[$stId] = [
                'total_marks' => $sumStudentMarks,
                'out_of_25' => $outOf25,
                'exp_scores' => $expScores
            ];
        }

        $totalCount = count($totalsList);
        $divisionSummary['total_students'] = $totalCount;
        if ($totalCount > 0) {
            $divisionSummary['avg_marks'] = round(array_sum($totalsList) / $totalCount, 2);
            $divisionSummary['highest_marks'] = max($totalsList);
            $divisionSummary['lowest_marks'] = min($totalsList);
        }
    }
}
?>

<div class="container-fluid p-4">
    <!-- Page Header Bar -->
    <div class="d-flex justify-content-between align-items-center mb-4 no-print">
        <div>
            <h4 class="fw-bold text-primary mb-1">
                <i class="bi bi-file-earmark-spreadsheet me-2"></i> Practical Marksheet (Division Wise)
            </h4>
            <p class="text-muted small mb-0">Generate, view, print, and export complete consolidated division-wise practical marksheets across all experiments</p>
        </div>
        <?php if (!in_array($userRole, ['admin', 'hod', 'class_teacher'])): ?>
            <div>
                <a href="<?php echo BASE_URL; ?>modules/practical_management/create_practical.php" class="btn btn-outline-primary btn-sm fw-bold">
                    <i class="bi bi-journal-plus me-1"></i> Manage Practicals
                </a>
            </div>
        <?php endif; ?>
    </div>

    <!-- Search / Cascading Filter Section -->
    <div class="card-custom p-4 mb-4 no-print">
        <h5 class="fw-bold text-primary mb-3"><i class="bi bi-funnel me-2"></i> Division Overall Marksheet Workflow</h5>
        <form method="GET" action="practical_marksheet_division.php" id="divMarksheetForm" class="row g-3 align-items-end">
            <!-- 1. Academic Year -->
            <div class="col-md-2">
                <label for="div_year_id" class="form-label font-weight-bold small text-muted">Academic Year</label>
                <select name="year_id" id="div_year_id" class="form-select">
                    <option value="">-- Select Year --</option>
                    <?php foreach ($years as $y): ?>
                        <option value="<?php echo $y['id']; ?>" <?php echo ($yearId == $y['id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($y['year_code']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- 2. Class -->
            <div class="col-md-2">
                <label for="div_class_code" class="form-label font-weight-bold small text-muted">Class</label>
                <select name="class_code" id="div_class_code" class="form-select">
                    <option value="FY" <?php echo ($classCode === 'FY') ? 'selected' : ''; ?>>FY (First Year)</option>
                    <option value="SY" <?php echo ($classCode === 'SY') ? 'selected' : ''; ?>>SY (Second Year)</option>
                    <option value="TY" <?php echo ($classCode === 'TY') ? 'selected' : ''; ?>>TY (Third Year)</option>
                    <option value="BY" <?php echo ($classCode === 'BY') ? 'selected' : ''; ?>>BY (Final Year)</option>
                </select>
            </div>

            <!-- 3. Semester -->
            <div class="col-md-2">
                <label for="div_sem_id" class="form-label font-weight-bold small text-muted">Semester</label>
                <select name="sem_id" id="div_sem_id" class="form-select">
                    <option value="">-- Select Sem --</option>
                    <?php foreach ($semesters as $sm): ?>
                        <option value="<?php echo $sm['id']; ?>" <?php echo ($semId == $sm['id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($sm['sem_label']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- 4. Division -->
            <div class="col-md-2">
                <label for="div_division" class="form-label font-weight-bold small text-muted">Division</label>
                <select name="division" id="div_division" class="form-select fw-bold">
                    <option value="A" <?php echo ($division === 'A') ? 'selected' : ''; ?>>Div A</option>
                    <option value="B" <?php echo ($division === 'B') ? 'selected' : ''; ?>>Div B</option>
                    <option value="C" <?php echo ($division === 'C') ? 'selected' : ''; ?>>Div C</option>
                    <option value="D" <?php echo ($division === 'D') ? 'selected' : ''; ?>>Div D</option>
                </select>
            </div>

            <!-- 5. Subject -->
            <div class="col-md-3">
                <label for="div_subject_id" class="form-label font-weight-bold small text-muted">Subject</label>
                <select name="subject_id" id="div_subject_id" class="form-select fw-bold">
                    <option value="0">-- Select Subject --</option>
                    <?php foreach ($subjects as $sb): ?>
                        <option value="<?php echo $sb['id']; ?>" <?php echo ($subjectId == $sb['id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($sb['subject_name'] . ' (' . $sb['subject_code'] . ')'); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- 6. Fetch Button -->
            <div class="col-md-1">
                <button type="submit" name="fetch_marksheet" value="1" class="btn btn-oxford w-100 fw-bold">
                    <i class="bi bi-funnel-fill"></i> Fetch
                </button>
            </div>

            <!-- 7. Prominent Search Bar Input -->
            <div class="col-12 mt-3 pt-3 border-top">
                <label for="marksheetTopSearchInput" class="form-label font-weight-bold small text-muted"><i class="bi bi-search me-1"></i> Search Division Students</label>
                <div class="input-group">
                    <span class="input-group-text bg-white text-muted"><i class="bi bi-search"></i></span>
                    <input type="text" id="marksheetTopSearchInput" class="form-control" placeholder="Type Student Name, ZPRN, or Roll Number to filter division marksheet below..." onkeyup="syncAndFilterMarksheet(this.value)">
                </div>
            </div>
        </form>
    </div>

    <?php if ($fetchMarksheet && $currentSubject): ?>
        <!-- Action Buttons & Search Input Bar (Placed Above Header Card) -->
        <div class="card-custom p-3 mb-4 shadow-sm no-print">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
                <div class="d-flex gap-2 flex-wrap">
                    <button type="button" onclick="printDivisionReport()" class="btn btn-oxford px-3 fw-bold shadow-sm">
                        <i class="bi bi-printer me-1"></i> Print Report
                    </button>
                    <button type="button" onclick="saveDivisionPDF()" class="btn btn-outline-danger px-3 fw-bold shadow-sm">
                        <i class="bi bi-file-earmark-pdf me-1"></i> Save as PDF
                    </button>
                    <button type="button" onclick="exportDivisionExcel()" class="btn btn-outline-success px-3 fw-bold shadow-sm">
                        <i class="bi bi-file-earmark-excel me-1"></i> Export to Excel
                    </button>
                </div>

                <div class="d-flex align-items-center gap-2">
                    <label for="marksheetSearchInput" class="form-label small mb-0 fw-bold text-muted">Search Table:</label>
                    <input type="text" id="marksheetSearchInput" class="form-control form-control-sm" placeholder="Roll No, ZPRN, or Name..." style="width: 220px;" onkeyup="filterMarksheetTable()">
                </div>
            </div>
        </div>

        <!-- Official Zeal College Form Header Card (On-Screen View) -->
        <div class="card-custom p-0 mb-0 shadow-sm no-print" style="background-color: #ffffff; border: 2px solid #0f172a; border-bottom: none; font-family: 'Times New Roman', Times, serif; color: #000;">
            <table style="width: 100%; border-collapse: collapse; text-align: center;">
                <tr>
                    <td style="width: 110px; border-right: 2px solid #000; padding: 4px; vertical-align: middle; text-align: center;">
                        <img src="<?php echo BASE_URL; ?>assets/images/zeal_logo.png" style="height: 75px; width: auto; max-width: 100px; display: block; margin: 0 auto; object-fit: contain;" alt="Zeal Logo">
                    </td>
                    <td style="padding: 6px 12px; border-right: 2px solid #000; vertical-align: middle; text-align: center;">
                        <h4 style="margin: 0; font-weight: bold; font-size: 16px; font-family: 'Times New Roman', Times, serif; color: #000; letter-spacing: 0.5px; text-transform: uppercase;">ZEAL EDUCATION SOCIETY'S</h4>
                        <h2 style="margin: 3px 0; font-weight: bold; font-size: 20px; font-family: 'Times New Roman', Times, serif; color: #000; text-transform: uppercase;">ZEAL COLLEGE OF ENGINEERING AND RESEARCH</h2>
                        <h5 style="margin: 0; font-weight: bold; font-size: 14px; font-family: 'Times New Roman', Times, serif; color: #000; text-transform: uppercase;">NARHE | PUNE -41 | INDIA</h5>
                    </td>
                    <td style="width: 110px; padding: 4px; vertical-align: middle; text-align: center;">
                        <img src="<?php echo BASE_URL; ?>assets/images/zeal_25_logo.png" style="height: 75px; width: auto; max-width: 100px; display: block; margin: 0 auto; object-fit: contain;" alt="25th Anniversary Logo">
                    </td>
                </tr>
            </table>

            <table style="width: 100%; border-collapse: collapse; border-top: 2px solid #000; font-size: 12px; font-weight: bold; font-family: 'Times New Roman', Times, serif;">
                <tr>
                    <td style="width: 50%; border-right: 2px solid #000; padding: 4px 10px; text-align: left; color: #000;">
                        Record No.: ZCOER-ACAD/R/19C
                    </td>
                    <td style="width: 50%; padding: 4px 10px; text-align: left; color: #000;">
                        Revision: 00
                    </td>
                </tr>
            </table>

            <div style="border-top: 2px solid #000; border-bottom: 2px solid #000; background-color: #fef08a; font-weight: bold; font-size: 14px; font-family: 'Times New Roman', Times, serif; text-align: center; padding: 5px; color: #000;">
                Cumulative Continuous Assessment
            </div>

            <table style="width: 100%; border-collapse: collapse; font-size: 12px; font-weight: bold; font-family: 'Times New Roman', Times, serif; color: #000;">
                <tr>
                    <td style="width: 38%; padding: 4px 10px;"><strong>Department:</strong> Electronics and Computer</td>
                    <td style="width: 27%; padding: 4px 10px;"><strong>Semester:</strong> <?php echo htmlspecialchars($currentSubject['sem_label'] ?: 'Semester 3'); ?></td>
                    <td style="width: 35%; padding: 4px 10px;"><strong>Academic Year:</strong> <?php echo htmlspecialchars($currentSubject['year_code'] ?: '2026-27'); ?></td>
                </tr>
                <tr>
                    <td style="padding: 4px 10px;"><strong>Class:</strong> <?php echo htmlspecialchars($classCode); ?> BTech</td>
                    <td style="padding: 4px 10px;"><strong>Div:</strong> <?php echo htmlspecialchars($division); ?></td>
                    <td style="padding: 4px 10px;"><strong>Division:</strong> Division <?php echo htmlspecialchars($division); ?></td>
                </tr>
                <tr>
                    <td colspan="2" style="padding: 4px 10px;"><strong>Course:</strong> <?php echo htmlspecialchars($currentSubject['subject_name']); ?> (<?php echo htmlspecialchars($currentSubject['subject_code']); ?>)</td>
                    <td style="padding: 4px 10px;"><strong>Head / Subject Teacher:</strong> <?php echo htmlspecialchars($subjectTeacherName); ?></td>
                </tr>
            </table>
        </div>

        <!-- Interactive Paginated Web Table -->
        <div class="card-custom p-0 mb-4 shadow-sm no-print" style="border: 2px solid #0f172a; border-top: none;">
            <?php if (!empty($studentsList)): ?>
                <div class="table-responsive">
                    <table class="table table-bordered align-middle mb-0" id="divisionMarksheetTable" style="border-collapse: collapse; font-family: 'Times New Roman', Times, serif; width: 100%;">
                        <thead style="background-color: #ffffff; color: #000; font-size: 11px; font-weight: bold;">
                            <tr>
                                <th rowspan="2" class="align-middle text-center" style="width: 45px; border: 1px solid #000;">Sr. No.</th>
                                <th rowspan="2" class="align-middle text-center" style="width: 75px; border: 1px solid #000;">Roll No.</th>
                                <th rowspan="2" class="align-middle text-start" style="width: 230px; min-width: 210px; border: 1px solid #000; padding-left: 8px;">Name of Student</th>
                                <?php foreach ($displayPracticals as $dp): ?>
                                    <th colspan="2" class="text-center align-middle text-nowrap" style="border: 1px solid #000;"><?php echo htmlspecialchars($dp['label']); ?></th>
                                <?php endforeach; ?>
                                <th rowspan="2" class="align-middle text-center" style="width: 80px; border: 1px solid #000;">Total Marks</th>
                                <th rowspan="2" class="align-middle text-center" style="width: 70px; border: 1px solid #000;">Out of 25</th>
                            </tr>
                            <tr>
                                <?php foreach ($displayPracticals as $dp): ?>
                                    <th class="text-center py-1" style="font-size: 10px; width: 35px; border: 1px solid #000;">5</th>
                                    <th class="text-center py-1" style="font-size: 10px; width: 40px; border: 1px solid #000;">20</th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody id="marksheetTableBody" style="font-size: 11px; color: #000;">
                            <?php $srNo = 1; foreach ($studentsList as $st): ?>
                                <?php
                                    $stId = $st['id'];
                                    $stData = $studentAveragesMap[$stId] ?? [
                                        'total_marks' => 0,
                                        'out_of_25' => 0,
                                        'exp_scores' => []
                                    ];
                                ?>
                                <tr class="marksheet-row-item" data-search="<?php echo htmlspecialchars(strtolower($st['roll_no'] . ' ' . $st['prn'] . ' ' . $st['name'])); ?>">
                                    <td class="text-center" style="border: 1px solid #000; padding: 4px;"><?php echo $srNo++; ?></td>
                                    <td class="text-center fw-bold" style="border: 1px solid #000; padding: 4px; font-family: monospace;"><?php echo htmlspecialchars($st['roll_no']); ?></td>
                                    <td class="fw-bold text-start" style="border: 1px solid #000; padding: 4px 8px; width: 230px; min-width: 210px;"><?php echo htmlspecialchars($st['name']); ?></td>
                                    <?php foreach ($stData['exp_scores'] as $sc): ?>
                                        <td class="text-center" style="border: 1px solid #000; padding: 4px;"><?php echo $sc['regularity']; ?></td>
                                        <td class="text-center" style="border: 1px solid #000; padding: 4px;"><?php echo $sc['performance']; ?></td>
                                    <?php endforeach; ?>
                                    <td class="text-center fw-bold" style="border: 1px solid #000; padding: 4px;"><?php echo $stData['total_marks']; ?></td>
                                    <td class="text-center fw-bold text-primary fs-6" style="border: 1px solid #000; padding: 4px;"><?php echo $stData['out_of_25']; ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Web Page Table Pagination Controls -->
                <div class="d-flex justify-content-between align-items-center p-3 border-top flex-wrap gap-2">
                    <small class="text-muted" id="paginationSummaryText">Showing students</small>
                    <nav aria-label="Marksheet Pagination">
                        <ul class="pagination pagination-sm mb-0" id="marksheetPagination"></ul>
                    </nav>
                </div>
            <?php else: ?>
                <div class="alert alert-warning text-center m-3">
                    <i class="bi bi-exclamation-triangle me-2"></i> No students found for Class <?php echo htmlspecialchars($classCode); ?> Division <?php echo htmlspecialchars($division); ?>.
                </div>
            <?php endif; ?>
        </div>

        <!-- Hidden printable report container for full division print & PDF export (Zero White Gap) -->
        <div id="fullDivisionReportContainer" class="d-none">
            <div style="font-family: 'Times New Roman', Times, serif; padding: 0; color: #000; background-color: #fff;">
                <!-- Zeal Education Society Official Top Header (Outer Border) -->
                <div style="border: 2px solid #000; border-bottom: none; margin-bottom: 0;">
                    <table style="width: 100%; border-collapse: collapse; text-align: center;">
                        <tr>
                            <td style="width: 110px; border-right: 2px solid #000; padding: 4px; vertical-align: middle; text-align: center;">
                                <img src="<?php echo BASE_URL; ?>assets/images/zeal_logo.png" style="height: 70px; width: auto; max-width: 95px; display: block; margin: 0 auto; object-fit: contain;">
                            </td>
                            <td style="padding: 4px 10px; border-right: 2px solid #000; vertical-align: middle; text-align: center;">
                                <h4 style="margin: 0; font-weight: bold; font-size: 15px; font-family: 'Times New Roman', Times, serif; color: #000; letter-spacing: 0.5px; text-transform: uppercase;">ZEAL EDUCATION SOCIETY'S</h4>
                                <h2 style="margin: 2px 0; font-weight: bold; font-size: 19px; font-family: 'Times New Roman', Times, serif; color: #000; text-transform: uppercase;">ZEAL COLLEGE OF ENGINEERING AND RESEARCH</h2>
                                <h5 style="margin: 0; font-weight: bold; font-size: 13px; font-family: 'Times New Roman', Times, serif; color: #000; text-transform: uppercase;">NARHE | PUNE -41 | INDIA</h5>
                            </td>
                            <td style="width: 110px; padding: 4px; vertical-align: middle; text-align: center;">
                                <img src="<?php echo BASE_URL; ?>assets/images/zeal_25_logo.png" style="height: 70px; width: auto; max-width: 95px; display: block; margin: 0 auto; object-fit: contain;">
                            </td>
                        </tr>
                    </table>

                    <table style="width: 100%; border-collapse: collapse; border-top: 2px solid #000; font-size: 11px; font-weight: bold; font-family: 'Times New Roman', Times, serif;">
                        <tr>
                            <td style="width: 50%; border-right: 2px solid #000; padding: 3px 8px; text-align: left; color: #000;">
                                Record No.: ZCOER-ACAD/R/19C
                            </td>
                            <td style="width: 50%; padding: 3px 8px; text-align: left; color: #000;">
                                Revision: 00
                            </td>
                        </tr>
                    </table>

                    <div style="border-top: 2px solid #000; border-bottom: 2px solid #000; background-color: #fef08a; font-weight: bold; font-size: 13px; font-family: 'Times New Roman', Times, serif; text-align: center; padding: 4px; color: #000;">
                        Cumulative Continuous Assessment
                    </div>

                    <table style="width: 100%; border-collapse: collapse; font-size: 11px; font-weight: bold; font-family: 'Times New Roman', Times, serif; color: #000;">
                        <tr>
                            <td style="width: 38%; padding: 3px 8px;"><strong>Department:</strong> Electronics and Computer</td>
                            <td style="width: 27%; padding: 3px 8px;"><strong>Semester:</strong> <?php echo htmlspecialchars($currentSubject['sem_label'] ?: 'Semester 3'); ?></td>
                            <td style="width: 35%; padding: 3px 8px;"><strong>Academic Year:</strong> <?php echo htmlspecialchars($currentSubject['year_code'] ?: '2026-27'); ?></td>
                        </tr>
                        <tr>
                            <td style="padding: 3px 8px;"><strong>Class:</strong> <?php echo htmlspecialchars($classCode); ?> BTech</td>
                            <td style="padding: 3px 8px;"><strong>Div:</strong> <?php echo htmlspecialchars($division); ?></td>
                            <td style="padding: 3px 8px;"><strong>Division:</strong> Division <?php echo htmlspecialchars($division); ?></td>
                        </tr>
                        <tr>
                            <td colspan="2" style="padding: 3px 8px;"><strong>Course:</strong> <?php echo htmlspecialchars($currentSubject['subject_name']); ?> (<?php echo htmlspecialchars($currentSubject['subject_code']); ?>)</td>
                            <td style="padding: 3px 8px;"><strong>Head / Subject Teacher:</strong> <?php echo htmlspecialchars($subjectTeacherName); ?></td>
                        </tr>
                    </table>
                </div>

                    <table style="width: 100%; border-collapse: collapse; border-top: 2px solid #000; font-size: 11px; font-weight: bold; font-family: 'Times New Roman', Times, serif;">
                        <tr>
                            <td style="width: 50%; border-right: 2px solid #000; padding: 4px 8px; text-align: left; color: #000;">
                                Record No.: ZCOER-ACAD/R/19C
                            </td>
                            <td style="width: 50%; padding: 4px 8px; text-align: left; color: #000;">
                                Revision: 00
                            </td>
                        </tr>
                    </table>

                    <div style="border-top: 2px solid #000; border-bottom: 2px solid #000; background-color: #fef08a; font-weight: bold; font-size: 13px; font-family: 'Times New Roman', Times, serif; text-align: center; padding: 4px; color: #000;">
                        Cumulative Continuous Assessment
                    </div>

                    <table style="width: 100%; border-collapse: collapse; font-size: 11px; font-weight: bold; font-family: 'Times New Roman', Times, serif; color: #000;">
                        <tr>
                            <td style="width: 38%; padding: 3px 8px;"><strong>Department:</strong> Electronics and Computer</td>
                            <td style="width: 27%; padding: 3px 8px;"><strong>Semester:</strong> <?php echo htmlspecialchars($currentSubject['sem_label'] ?: 'Semester 3'); ?></td>
                            <td style="width: 35%; padding: 3px 8px;"><strong>Academic Year:</strong> <?php echo htmlspecialchars($currentSubject['year_code'] ?: '2026-27'); ?></td>
                        </tr>
                        <tr>
                            <td style="padding: 3px 8px;"><strong>Class:</strong> <?php echo htmlspecialchars($classCode); ?> BTech</td>
                            <td style="padding: 3px 8px;"><strong>Div:</strong> <?php echo htmlspecialchars($division); ?></td>
                            <td style="padding: 3px 8px;"><strong>Division:</strong> Division <?php echo htmlspecialchars($division); ?></td>
                        </tr>
                        <tr>
                            <td colspan="2" style="padding: 3px 8px;"><strong>Course:</strong> <?php echo htmlspecialchars($currentSubject['subject_name']); ?> (<?php echo htmlspecialchars($currentSubject['subject_code']); ?>)</td>
                            <td style="padding: 3px 8px;"><strong>Head / Subject Teacher:</strong> <?php echo htmlspecialchars($subjectTeacherName); ?></td>
                        </tr>
                    </table>
                </div>

                <!-- Full Division Student Marksheet Matrix Table (Unpaginated - Zero Top Margin) -->
                <table style="width: 100%; border-collapse: collapse; margin-top: 0; font-size: 10px; border: 2px solid #000; border-top: none;">
                    <thead>
                        <tr style="background-color: #ffffff; text-align: center; font-weight: bold;">
                            <th rowspan="2" style="border: 1px solid #000; padding: 4px; width: 35px;">Sr.</th>
                            <th rowspan="2" style="border: 1px solid #000; padding: 4px; width: 60px;">Roll No.</th>
                            <th rowspan="2" style="border: 1px solid #000; padding: 4px 8px; text-align: left; width: 220px;">Name of Student</th>
                            <?php foreach ($displayPracticals as $dp): ?>
                                <th colspan="2" style="border: 1px solid #000; padding: 4px; text-align: center;"><?php echo htmlspecialchars($dp['label']); ?></th>
                            <?php endforeach; ?>
                            <th rowspan="2" style="border: 1px solid #000; padding: 4px; width: 60px; text-align: center;">Total</th>
                            <th rowspan="2" style="border: 1px solid #000; padding: 4px; width: 50px; text-align: center;">Out of 25</th>
                        </tr>
                        <tr style="background-color: #ffffff; text-align: center; font-weight: bold;">
                            <?php foreach ($displayPracticals as $dp): ?>
                                <th style="border: 1px solid #000; padding: 2px; font-size: 9px; width: 26px;">5</th>
                                <th style="border: 1px solid #000; padding: 2px; font-size: 9px; width: 30px;">20</th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $snP = 1; foreach ($studentsList as $st): ?>
                            <?php
                                $stId = $st['id'];
                                $stData = $studentAveragesMap[$stId] ?? [
                                    'total_marks' => 0,
                                    'out_of_25' => 0,
                                    'exp_scores' => []
                                ];
                            ?>
                            <tr>
                                <td style="border: 1px solid #000; padding: 3px; text-align: center;"><?php echo $snP++; ?></td>
                                <td style="border: 1px solid #000; padding: 3px; text-align: center; font-weight: bold; font-family: monospace;"><?php echo htmlspecialchars($st['roll_no']); ?></td>
                                <td style="border: 1px solid #000; padding: 3px 8px; font-weight: bold; text-align: left; width: 220px;"><?php echo htmlspecialchars($st['name']); ?></td>
                                <?php foreach ($stData['exp_scores'] as $sc): ?>
                                    <td style="border: 1px solid #000; padding: 3px; text-align: center;"><?php echo $sc['regularity']; ?></td>
                                    <td style="border: 1px solid #000; padding: 3px; text-align: center;"><?php echo $sc['performance']; ?></td>
                                <?php endforeach; ?>
                                <td style="border: 1px solid #000; padding: 3px; text-align: center; font-weight: bold;"><?php echo $stData['total_marks']; ?></td>
                                <td style="border: 1px solid #000; padding: 3px; text-align: center; font-weight: bold;"><?php echo $stData['out_of_25']; ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <!-- Division Performance Summary Metrics Box at end of report -->
                <div style="border: 2px solid #000; border-top: none; padding: 8px 12px; margin-bottom: 25px;">
                    <h5 style="margin: 0 0 6px 0; color: #000; font-weight: bold; font-size: 11px;">Division Performance Statistics Summary:</h5>
                    <table style="width: 100%; border-collapse: collapse; font-size: 11px; font-weight: bold;">
                        <tr>
                            <td style="width: 25%;">Total Students: <?php echo $divisionSummary['total_students']; ?></td>
                            <td style="width: 25%;">Average Marks: <?php echo number_format($divisionSummary['avg_marks'], 2); ?> / 25</td>
                            <td style="width: 25%;">Highest Marks: <?php echo number_format($divisionSummary['highest_marks'], 2); ?> / 25</td>
                            <td style="width: 25%;">Lowest Marks: <?php echo number_format($divisionSummary['lowest_marks'], 2); ?> / 25</td>
                        </tr>
                    </table>
                </div>

                <!-- Signatures Footer with HoD Signature -->
                <div style="margin-top: 30px; display: flex; justify-content: space-between; text-align: center; font-size: 11px; font-weight: bold;">
                    <div style="width: 40%; border-top: 1px dashed #000; padding-top: 4px;">
                        <p style="margin: 2px 0 0 0;">Subject Teacher Signature</p>
                        <p style="margin: 0; color: #475569; font-size: 10px; font-weight: normal;"><?php echo htmlspecialchars($subjectTeacherName); ?></p>
                    </div>
                    <div style="width: 40%; border-top: 1px dashed #000; padding-top: 4px;">
                        <p style="margin: 2px 0 0 0;">Head of Department (HoD)</p>
                        <p style="margin: 0; color: #475569; font-size: 10px; font-weight: normal;">Department of Electronics &amp; Computer Engineering</p>
                    </div>
                </div>
            </div>
        </div>
    <?php elseif ($fetchMarksheet): ?>
        <div class="alert alert-warning text-center p-4 card-custom no-print">
            <i class="bi bi-exclamation-triangle-fill fs-2 text-warning d-block mb-2"></i>
            <h5 class="fw-bold">No Subject Selected</h5>
            <p class="mb-0">Please select a valid Subject to fetch the consolidated division marksheet.</p>
        </div>
    <?php endif; ?>
</div>

<script>
// Web Page Table Client-Side Pagination & Filter Logic
let currentPage = 1;
const rowsPerPage = 15;

function syncAndFilterMarksheet(val) {
    const bottomInput = document.getElementById("marksheetSearchInput");
    const topInput = document.getElementById("marksheetTopSearchInput");
    if (bottomInput && bottomInput.value !== val) bottomInput.value = val;
    if (topInput && topInput.value !== val) topInput.value = val;
    filterMarksheetTable();
}

function filterMarksheetTable() {
    const topInput = document.getElementById("marksheetTopSearchInput");
    const bottomInput = document.getElementById("marksheetSearchInput");
    const filter = (topInput && topInput.value.trim() !== '') ? topInput.value.toLowerCase().trim() : (bottomInput ? bottomInput.value.toLowerCase().trim() : '');
    const rows = document.querySelectorAll(".marksheet-row-item");

    let visibleCount = 0;
    rows.forEach(row => {
        const searchData = row.getAttribute("data-search") || '';
        if (searchData.includes(filter)) {
            row.setAttribute("data-match", "true");
            visibleCount++;
        } else {
            row.setAttribute("data-match", "false");
            row.style.display = "none";
        }
    });

    currentPage = 1;
    renderPagination(visibleCount);
}

function renderPagination(totalVisible) {
    const matchedRows = Array.from(document.querySelectorAll('.marksheet-row-item[data-match="true"]'));
    const totalPages = Math.ceil(matchedRows.length / rowsPerPage) || 1;

    // Display rows for currentPage
    matchedRows.forEach((row, idx) => {
        const startIdx = (currentPage - 1) * rowsPerPage;
        const endIdx = startIdx + rowsPerPage;
        if (idx >= startIdx && idx < endIdx) {
            row.style.display = "";
        } else {
            row.style.display = "none";
        }
    });

    const summaryText = document.getElementById("paginationSummaryText");
    if (summaryText) {
        const start = matchedRows.length > 0 ? (currentPage - 1) * rowsPerPage + 1 : 0;
        const end = Math.min(currentPage * rowsPerPage, matchedRows.length);
        summaryText.innerHTML = `Showing <strong>${start}</strong> to <strong>${end}</strong> of <strong>${matchedRows.length}</strong> students`;
    }

    const pagContainer = document.getElementById("marksheetPagination");
    if (!pagContainer) return;

    if (totalPages <= 1) {
        pagContainer.innerHTML = "";
        return;
    }

    let html = "";
    // Prev
    html += `<li class="page-item ${currentPage === 1 ? 'disabled' : ''}">
                <a class="page-link" href="#" onclick="changePage(${currentPage - 1}); return false;">Prev</a>
             </li>`;

    for (let p = 1; p <= totalPages; p++) {
        html += `<li class="page-item ${p === currentPage ? 'active' : ''}">
                    <a class="page-link" href="#" onclick="changePage(${p}); return false;">${p}</a>
                 </li>`;
    }

    // Next
    html += `<li class="page-item ${currentPage === totalPages ? 'disabled' : ''}">
                <a class="page-link" href="#" onclick="changePage(${currentPage + 1}); return false;">Next</a>
             </li>`;

    pagContainer.innerHTML = html;
}

function changePage(p) {
    currentPage = p;
    const matchedRows = document.querySelectorAll('.marksheet-row-item[data-match="true"]');
    const totalPages = Math.ceil(matchedRows.length / rowsPerPage) || 1;
    if (currentPage < 1) currentPage = 1;
    if (currentPage > totalPages) currentPage = totalPages;
    renderPagination(matchedRows.length);
}

document.addEventListener("DOMContentLoaded", function() {
    // Initial pagination setup
    const rows = document.querySelectorAll(".marksheet-row-item");
    rows.forEach(r => r.setAttribute("data-match", "true"));
    renderPagination(rows.length);

    // Dynamic Cascading Dropdown Handlers
    const yearElem = document.getElementById('div_year_id');
    const classElem = document.getElementById('div_class_code');
    const semElem = document.getElementById('div_sem_id');
    const divElem = document.getElementById('div_division');
    const subElem = document.getElementById('div_subject_id');

    function updateSemesters() {
        if (!semElem) return;
        const yearId = yearElem ? yearElem.value : 0;
        const classCode = classElem ? classElem.value : 'FY';

        fetch(`../../api/get_options.php?action=get_semesters&year_id=${yearId}&class_code=${classCode}`)
            .then(res => res.json())
            .then(data => {
                let html = '<option value="">-- Select Sem --</option>';
                if (Array.isArray(data)) {
                    data.forEach(s => {
                        html += `<option value="${s.id}">${s.sem_label}</option>`;
                    });
                }
                semElem.innerHTML = html;
                updateSubjects();
            });
    }

    function updateSubjects() {
        if (!subElem) return;
        const yearId = yearElem ? yearElem.value : 0;
        const classCode = classElem ? classElem.value : '';
        const semId = semElem ? semElem.value : 0;
        const division = divElem ? divElem.value : '';

        fetch(`../../api/get_options.php?action=get_subjects&year_id=${yearId}&sem_id=${semId}&class_code=${classCode}&division=${division}`)
            .then(res => res.json())
            .then(data => {
                const subjects = Array.isArray(data) ? data : [];
                let html = '<option value="0">-- Select Subject --</option>';
                if (subjects.length > 0) {
                    subjects.forEach(s => {
                        html += `<option value="${s.id}">${s.subject_name} (${s.subject_code})</option>`;
                    });
                } else {
                    html = '<option value="0">No Subjects Available</option>';
                }
                subElem.innerHTML = html;
            });
    }

    if (yearElem) yearElem.addEventListener('change', updateSemesters);
    if (classElem) classElem.addEventListener('change', updateSemesters);
    if (semElem) semElem.addEventListener('change', updateSubjects);
    if (divElem) divElem.addEventListener('change', updateSubjects);
});

// Print & PDF Report Actions
function printDivisionReport() {
    printElement('fullDivisionReportContainer', 'Division Cumulative Continuous Assessment Marksheet');
}

async function saveDivisionPDF() {
    const reportContainer = document.getElementById("fullDivisionReportContainer");
    if (!reportContainer) return;

    reportContainer.classList.remove('d-none');
    const filename = "Practical_Marksheet_Div_<?php echo htmlspecialchars($division); ?>_<?php echo htmlspecialchars($currentSubject['subject_code'] ?? 'Subject'); ?>.pdf";

    const pdfOptions = {
        margin:       [0.3, 0.3, 0.3, 0.3],
        filename:     filename,
        image:        { type: 'jpeg', quality: 0.98 },
        html2canvas:  { scale: 2, useCORS: true, logging: false },
        jsPDF:        { unit: 'in', format: 'a4', orientation: 'landscape' }
    };

    const doExport = async () => {
        try {
            if ('showSaveFilePicker' in window) {
                const handle = await window.showSaveFilePicker({
                    suggestedName: filename,
                    types: [{
                        description: 'PDF Document (*.pdf)',
                        accept: { 'application/pdf': ['.pdf'] }
                    }]
                });

                const pdfBlob = await html2pdf().set(pdfOptions).from(reportContainer).output('blob');
                const writable = await handle.createWritable();
                await writable.write(pdfBlob);
                await writable.close();
            } else {
                await html2pdf().set(pdfOptions).from(reportContainer).save();
            }
        } catch (err) {
            if (err && err.name !== 'AbortError') {
                console.error('PDF export error:', err);
                await html2pdf().set(pdfOptions).from(reportContainer).save();
            }
        } finally {
            reportContainer.classList.add('d-none');
        }
    };

    if (typeof html2pdf !== 'undefined') {
        await doExport();
    } else {
        const script = document.createElement('script');
        script.src = 'https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js';
        script.onload = doExport;
        document.head.appendChild(script);
    }
}

// Export Complete Division Marksheet to Excel (.csv file matching exact Zeal Excel Template)
async function exportDivisionExcel() {
    <?php if ($currentSubject && !empty($studentsList)): ?>
        const title = "Cumulative_Continuous_Assessment_Div_<?php echo htmlspecialchars($division); ?>_<?php echo htmlspecialchars($currentSubject['subject_code']); ?>";
        let csv = "";
        
        // Metadata Headers (Zeal College Template Header)
        csv += "ZEAL EDUCATION SOCIETY'S\n";
        csv += "ZEAL COLLEGE OF ENGINEERING AND RESEARCH, NARHE | PUNE -41 | INDIA\n";
        csv += "Record No.: ZCOER-ACAD/R/19C,Revision: 00\n";
        csv += "Cumulative Continuous Assessment\n\n";
        csv += "Department: Electronics and Computer,Semester: <?php echo htmlspecialchars($currentSubject['sem_label'] ?: 'I'); ?>,Academic Year: <?php echo htmlspecialchars($currentSubject['year_code'] ?: '2025-26'); ?>\n";
        csv += "Class: <?php echo htmlspecialchars($classCode); ?> BTech,Div: <?php echo htmlspecialchars($division); ?>,Division: Division <?php echo htmlspecialchars($division); ?>\n";
        csv += "Course: <?php echo str_replace('"', '""', $currentSubject['subject_name']); ?> (<?php echo htmlspecialchars($currentSubject['subject_code']); ?>),Head: <?php echo str_replace('"', '""', $subjectTeacherName); ?>\n\n";

        // Table Header Row 1
        csv += "Sr. No.,Roll No.,Name of Student,";
        <?php foreach ($displayPracticals as $dp): ?>
            csv += "<?php echo $dp['label']; ?>,,";
        <?php endforeach; ?>
        csv += "Total Marks,Out of 25\n";

        // Table Header Row 2
        csv += ",,,";
        <?php foreach ($displayPracticals as $dp): ?>
            csv += "5,20,";
        <?php endforeach; ?>
        csv += ",200,25\n";

        // Student Data Rows
        <?php $snExcel = 1; foreach ($studentsList as $st): ?>
            <?php
                $stId = $st['id'];
                $stData = $studentAveragesMap[$stId] ?? ['total_marks' => 0, 'out_of_25' => 0, 'exp_scores' => []];
            ?>
            csv += `"<?php echo $snExcel++; ?>","<?php echo htmlspecialchars($st['roll_no']); ?>","<?php echo str_replace('"', '""', $st['name']); ?>",`;
            <?php foreach ($stData['exp_scores'] as $sc): ?>
                csv += `"<?php echo $sc['regularity']; ?>","<?php echo $sc['performance']; ?>",`;
            <?php endforeach; ?>
            csv += `"<?php echo $stData['total_marks']; ?>","<?php echo $stData['out_of_25']; ?>"\n`;
        <?php endforeach; ?>

        // Summary Lines
        csv += "\nDivision Performance Statistics Summary:\n";
        csv += "Total Students,<?php echo $divisionSummary['total_students']; ?>\n";
        csv += "Average Marks,<?php echo number_format($divisionSummary['avg_marks'], 2); ?> / 25\n";
        csv += "Highest Marks,<?php echo number_format($divisionSummary['highest_marks'], 2); ?> / 25\n";
        csv += "Lowest Marks,<?php echo number_format($divisionSummary['lowest_marks'], 2); ?> / 25\n";

        const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });

        if ('showSaveFilePicker' in window) {
            try {
                const handle = await window.showSaveFilePicker({
                    suggestedName: `${title}.csv`,
                    types: [{
                        description: 'CSV File (*.csv)',
                        accept: { 'text/csv': ['.csv'] }
                    }]
                });
                const writable = await handle.createWritable();
                await writable.write(blob);
                await writable.close();
                return;
            } catch (err) {
                if (err && err.name === 'AbortError') return;
            }
        }

        const link = document.createElement("a");
        const url = URL.createObjectURL(blob);
        link.setAttribute("href", url);
        link.setAttribute("download", `${title}.csv`);
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
    <?php else: ?>
        alert("Please fetch a valid division marksheet first.");
    <?php endif; ?>
}

document.addEventListener('DOMContentLoaded', function() {
    const yearElem = document.getElementById('div_year_id');
    const classElem = document.getElementById('div_class_code');
    const semElem = document.getElementById('div_sem_id');
    const subjectElem = document.getElementById('div_subject_id');

    function updateSubjectsDropdown() {
        if (!subjectElem) return;
        const yearId = yearElem ? yearElem.value : 0;
        const classCode = classElem ? classElem.value : '';
        const semId = semElem ? semElem.value : 0;

        fetch(`<?php echo BASE_URL; ?>api/get_options.php?action=get_subjects&year_id=${yearId}&class_code=${encodeURIComponent(classCode)}&sem_id=${semId}`)
            .then(res => res.json())
            .then(data => {
                if (Array.isArray(data) && data.length > 0) {
                    let curVal = subjectElem.value;
                    subjectElem.innerHTML = '<option value="0">-- All Subjects / Select Subject --</option>';
                    data.forEach(sub => {
                        let opt = document.createElement('option');
                        opt.value = sub.id;
                        opt.textContent = `${sub.subject_name} (${sub.subject_code})`;
                        if (sub.id == curVal) opt.selected = true;
                        subjectElem.appendChild(opt);
                    });
                }
            })
            .catch(err => console.error('Error fetching subjects:', err));
    }

    if (yearElem) yearElem.addEventListener('change', updateSubjectsDropdown);
    if (classElem) classElem.addEventListener('change', updateSubjectsDropdown);
    if (semElem) semElem.addEventListener('change', updateSubjectsDropdown);
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
