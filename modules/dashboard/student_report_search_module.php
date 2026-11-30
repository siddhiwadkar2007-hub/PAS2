<?php
// Practical Assessment System - Student Report Search Module
// Included in GFM and Class Teacher Dashboards

if (!isset($pdo)) {
    $pdo = getDBConnection();
}

// Fetch Filter Dropdown Data
$academicYears = $pdo->query("SELECT * FROM academic_years ORDER BY id ASC")->fetchAll();
$semestersList = $pdo->query("SELECT * FROM semesters ORDER BY sem_number ASC")->fetchAll();

// Handle Search Inputs
$searchYearId = isset($_GET['academic_year_id']) ? (int)$_GET['academic_year_id'] : 0;
$searchClassCode = isset($_GET['class_code']) ? sanitizeInput($_GET['class_code']) : '';
$searchSemId = isset($_GET['semester_id']) ? (int)$_GET['semester_id'] : 0;
$searchZprn = isset($_GET['zprn']) ? sanitizeInput($_GET['zprn']) : (isset($_GET['prn']) ? sanitizeInput($_GET['prn']) : (isset($_GET['q']) ? sanitizeInput($_GET['q']) : ''));
$searchRollNo = isset($_GET['roll_no']) ? sanitizeInput($_GET['roll_no']) : '';

// Check if search was initiated
$isSearched = ($searchYearId > 0 || !empty($searchClassCode) || $searchSemId > 0 || !empty($searchZprn) || !empty($searchRollNo));

// Resolve Target Student ONLY if user initiated a search
$targetStudent = null;
$isOutOfGfmScope = false;

if ($isSearched) {
    $whereConditions = [];
    $queryParams = [];

    $zprnClean = trim($searchZprn);
    $rollClean = trim($searchRollNo);

    preg_match('/\d+/', $rollClean, $rm);
    $rollDigits = $rm[0] ?? '';

    preg_match('/\d+/', $zprnClean, $zm);
    $zprnDigits = $zm[0] ?? '';

    if (!empty($zprnClean) && !empty($rollClean)) {
        $zCond = "(s.prn = ? OR s.prn LIKE ? OR s.name LIKE ?)";
        $queryParams[] = $zprnClean;
        $queryParams[] = "%{$zprnClean}%";
        $queryParams[] = "%{$zprnClean}%";

        $rSub = "(s.roll_no = ? OR s.roll_no LIKE ?";
        $queryParams[] = $rollClean;
        $queryParams[] = "%{$rollClean}%";
        if (!empty($rollDigits) && $rollDigits !== $rollClean) {
            $rSub .= " OR s.roll_no = ? OR s.roll_no LIKE ?";
            $queryParams[] = $rollDigits;
            $queryParams[] = "%{$rollDigits}%";
        }
        $rSub .= ")";

        $whereConditions[] = "({$zCond} OR {$rSub})";
    } elseif (!empty($zprnClean)) {
        $zCond = "(s.prn = ? OR s.prn LIKE ? OR s.name LIKE ? OR s.roll_no = ? OR s.roll_no LIKE ?";
        $queryParams[] = $zprnClean;
        $queryParams[] = "%{$zprnClean}%";
        $queryParams[] = "%{$zprnClean}%";
        $queryParams[] = $zprnClean;
        $queryParams[] = "%{$zprnClean}%";
        if (!empty($zprnDigits) && $zprnDigits !== $zprnClean) {
            $zCond .= " OR s.roll_no = ? OR s.roll_no LIKE ?";
            $queryParams[] = $zprnDigits;
            $queryParams[] = "%{$zprnDigits}%";
        }
        $zCond .= ")";
        $whereConditions[] = $zCond;
    } elseif (!empty($rollClean)) {
        $rCond = "(s.roll_no = ? OR s.roll_no LIKE ? OR s.name LIKE ?";
        $queryParams[] = $rollClean;
        $queryParams[] = "%{$rollClean}%";
        $queryParams[] = "%{$rollClean}%";
        if (!empty($rollDigits) && $rollDigits !== $rollClean) {
            $rCond .= " OR s.roll_no = ? OR s.roll_no LIKE ?";
            $queryParams[] = $rollDigits;
            $queryParams[] = "%{$rollDigits}%";
        }
        $rCond .= ")";
        $whereConditions[] = $rCond;
    }

    if ($searchYearId > 0) {
        $whereConditions[] = "s.academic_year_id = ?";
        $queryParams[] = $searchYearId;
    }

    if (!empty($searchClassCode)) {
        $whereConditions[] = "s.year_code = ?";
        $queryParams[] = $searchClassCode;
    }

    if ($searchSemId > 0) {
        $whereConditions[] = "s.semester_id = ?";
        $queryParams[] = $searchSemId;
    }

    $whereSql = !empty($whereConditions) ? " WHERE " . implode(" AND ", $whereConditions) : "";

    $studentQuery = "
        SELECT s.*, d.dept_name, b.batch_name, ay.year_code AS ay_code, sem.sem_label 
        FROM students s 
        LEFT JOIN departments d ON s.department_id = d.id 
        LEFT JOIN batches b ON s.batch_id = b.id 
        LEFT JOIN academic_years ay ON s.academic_year_id = ay.id 
        LEFT JOIN semesters sem ON s.semester_id = sem.id 
        {$whereSql} 
        ORDER BY CAST(s.roll_no AS UNSIGNED) ASC, s.id ASC
    ";

    $stStmt = $pdo->prepare($studentQuery);
    $stStmt->execute($queryParams);
    $candidates = $stStmt->fetchAll();

    // Fallback search without academic_year/class/sem filters if ZPRN or Roll No was explicitly provided
    if (empty($candidates) && (!empty($zprnClean) || !empty($rollClean))) {
        $fallbackConditions = [];
        $fallbackParams = [];

        if (!empty($zprnClean) && !empty($rollClean)) {
            $zCond = "(s.prn = ? OR s.prn LIKE ? OR s.name LIKE ?)";
            $fallbackParams[] = $zprnClean;
            $fallbackParams[] = "%{$zprnClean}%";
            $fallbackParams[] = "%{$zprnClean}%";

            $rSub = "(s.roll_no = ? OR s.roll_no LIKE ?";
            $fallbackParams[] = $rollClean;
            $fallbackParams[] = "%{$rollClean}%";
            if (!empty($rollDigits) && $rollDigits !== $rollClean) {
                $rSub .= " OR s.roll_no = ? OR s.roll_no LIKE ?";
                $fallbackParams[] = $rollDigits;
                $fallbackParams[] = "%{$rollDigits}%";
            }
            $rSub .= ")";
            $fallbackConditions[] = "({$zCond} OR {$rSub})";
        } elseif (!empty($zprnClean)) {
            $zCond = "(s.prn = ? OR s.prn LIKE ? OR s.name LIKE ? OR s.roll_no = ? OR s.roll_no LIKE ?";
            $fallbackParams[] = $zprnClean;
            $fallbackParams[] = "%{$zprnClean}%";
            $fallbackParams[] = "%{$zprnClean}%";
            $fallbackParams[] = $zprnClean;
            $fallbackParams[] = "%{$zprnClean}%";
            if (!empty($zprnDigits) && $zprnDigits !== $zprnClean) {
                $zCond .= " OR s.roll_no = ? OR s.roll_no LIKE ?";
                $fallbackParams[] = $zprnDigits;
                $fallbackParams[] = "%{$zprnDigits}%";
            }
            $zCond .= ")";
            $fallbackConditions[] = $zCond;
        } elseif (!empty($rollClean)) {
            $rCond = "(s.roll_no = ? OR s.roll_no LIKE ? OR s.name LIKE ?";
            $fallbackParams[] = $rollClean;
            $fallbackParams[] = "%{$rollClean}%";
            $fallbackParams[] = "%{$rollClean}%";
            if (!empty($rollDigits) && $rollDigits !== $rollClean) {
                $rCond .= " OR s.roll_no = ? OR s.roll_no LIKE ?";
                $fallbackParams[] = $rollDigits;
                $fallbackParams[] = "%{$rollDigits}%";
            }
            $rCond .= ")";
            $fallbackConditions[] = $rCond;
        }

        $fallbackSql = " WHERE " . implode(" AND ", $fallbackConditions);
        $fallbackQuery = "
            SELECT s.*, d.dept_name, b.batch_name, ay.year_code AS ay_code, sem.sem_label 
            FROM students s 
            LEFT JOIN departments d ON s.department_id = d.id 
            LEFT JOIN batches b ON s.batch_id = b.id 
            LEFT JOIN academic_years ay ON s.academic_year_id = ay.id 
            LEFT JOIN semesters sem ON s.semester_id = sem.id 
            {$fallbackSql} 
            ORDER BY CAST(s.roll_no AS UNSIGNED) ASC, s.id ASC
        ";
        $fbStmt = $pdo->prepare($fallbackQuery);
        $fbStmt->execute($fallbackParams);
        $candidates = $fbStmt->fetchAll();
    }

    if (!empty($candidates)) {
        $userRoleKey = $_SESSION['role_key'] ?? '';
        if (in_array($userRoleKey, ['gfm', 'faculty', 'class_teacher'])) {
            foreach ($candidates as $cand) {
                if (isStudentInScope($pdo, $_SESSION['user_id'], $userRoleKey, $cand['id'])) {
                    $targetStudent = $cand;
                    break;
                }
            }
            if (!$targetStudent) {
                $isOutOfGfmScope = true;
            }
        } else {
            $targetStudent = $candidates[0];
        }
    }
}

// Fetch Reports & Subjects Data if student exists
$attendanceRecords = [];
$assessmentRecords = [];
$studentSubjects = [];

if ($targetStudent) {
    $studentId = $targetStudent['id'];

    // 1. Attendance Records
    $attStmt = $pdo->prepare("
        SELECT p.experiment_no, p.experiment_title, p.practical_date, 
               s.id AS subject_id, s.subject_code, s.subject_name,
               COALESCE(att.status, 'Absent') AS status,
               att.updated_at
        FROM practicals p
        JOIN subjects s ON p.subject_id = s.id
        LEFT JOIN attendance att ON p.id = att.practical_id AND att.student_id = ?
        ORDER BY s.subject_code ASC, p.experiment_no ASC
    ");
    $attStmt->execute([$studentId]);
    $attendanceRecords = $attStmt->fetchAll();

    // 2. Assessment Records
    $assStmt = $pdo->prepare("
        SELECT p.experiment_no, p.experiment_title, p.practical_date,
               s.id AS subject_id, s.subject_code, s.subject_name,
               COALESCE(ass.regularity_marks, 0) AS regularity_marks,
               COALESCE(ass.conduction_marks, 0) AS conduction_marks,
               COALESCE(ass.output_marks, 0) AS output_marks,
               COALESCE(ass.viva_marks, 0) AS viva_marks,
               COALESCE(ass.total_marks, 0) AS total_marks,
               ass.remarks
        FROM practicals p
        JOIN subjects s ON p.subject_id = s.id
        LEFT JOIN assessments ass ON p.id = ass.practical_id AND ass.student_id = ?
        ORDER BY s.subject_code ASC, p.experiment_no ASC
    ");
    $assStmt->execute([$studentId]);
    $assessmentRecords = $assStmt->fetchAll();

    // Distinct Subjects list for dropdown filter
    $subStmt = $pdo->prepare("
        SELECT DISTINCT s.id, s.subject_code, s.subject_name
        FROM practicals p
        JOIN subjects s ON p.subject_id = s.id
        ORDER BY s.subject_name ASC
    ");
    $subStmt->execute();
    $studentSubjects = $subStmt->fetchAll();
}
// Fetch Assigned Batches for GFM Dashboard
$gfmAssignedBatches = [];
if (($_SESSION['role_key'] ?? '') === 'gfm') {
    $currentGfmId = $_SESSION['user_id'] ?? 0;
    
    // 1. Check batches assigned in batches table
    $bStmt = $pdo->prepare("
        SELECT b.*, ay.year_code, sem.sem_label, s.subject_name, s.subject_code,
               (SELECT COUNT(DISTINCT st.id) FROM students st WHERE st.batch_id = b.id) AS student_count
        FROM batches b
        LEFT JOIN academic_years ay ON b.academic_year_id = ay.id
        LEFT JOIN semesters sem ON b.semester_id = sem.id
        LEFT JOIN subjects s ON b.subject_id = s.id
        WHERE b.gfm_user_id = ?
        ORDER BY b.batch_name ASC
    ");
    $bStmt->execute([$currentGfmId]);
    $gfmAssignedBatches = $bStmt->fetchAll(PDO::FETCH_ASSOC);

    // 2. Check gfm_allocations table
    if (empty($gfmAssignedBatches)) {
        try {
            $gaStmt = $pdo->prepare("
                SELECT b.*, ay.year_code, sem.sem_label, s.subject_name, s.subject_code,
                       (SELECT COUNT(DISTINCT st.id) FROM students st WHERE st.batch_id = b.id) AS student_count
                FROM gfm_allocations ga
                JOIN batches b ON ga.batch_id = b.id
                LEFT JOIN academic_years ay ON b.academic_year_id = ay.id
                LEFT JOIN semesters sem ON b.semester_id = sem.id
                LEFT JOIN subjects s ON b.subject_id = s.id
                WHERE ga.faculty_user_id = ?
                ORDER BY b.batch_name ASC
            ");
            $gaStmt->execute([$currentGfmId]);
            $gfmAssignedBatches = $gaStmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {}
    }

    // 3. Check gfm_roll_allocations table
    if (empty($gfmAssignedBatches)) {
        ensureGfmRollAllocationsTable($pdo);
        $graList = getGfmAllocatedRollRanges($pdo, $currentGfmId);
        foreach ($graList as $gra) {
            $divLabel = !empty($gra['division']) ? (strpos($gra['division'], 'Division') === false ? 'Division ' . $gra['division'] : $gra['division']) : 'Division A';
            $gfmAssignedBatches[] = [
                'batch_name' => 'Roll ' . $gra['roll_from'] . ' - ' . $gra['roll_to'],
                'division' => $divLabel,
                'class_code' => $gra['class_code'] ?? 'FY',
                'year_code' => '2025-26',
                'sem_label' => 'Semester ' . ($gra['semester_id'] ?? 1),
                'student_count' => max(0, ((int)$gra['roll_to'] - (int)$gra['roll_from'] + 1))
            ];
        }
    }
}

// Fetch Assigned Division for Class Teacher Dashboard
$ctAssignedDivisions = [];
if (($_SESSION['role_key'] ?? '') === 'class_teacher') {
    $currentCtId = $_SESSION['user_id'] ?? 0;
    ensureClassTeacherAllocationsTable($pdo);
    
    $ctStmt = $pdo->prepare("
        SELECT cta.*, ay.year_code, sem.sem_label,
               (SELECT COUNT(DISTINCT st.id) FROM students st WHERE (st.year_code = cta.class_code OR cta.class_code = '' OR cta.class_code IS NULL) AND (st.division = cta.division OR cta.division = '' OR cta.division IS NULL)) AS student_count
        FROM class_teacher_allocations cta
        LEFT JOIN academic_years ay ON cta.academic_year_id = ay.id
        LEFT JOIN semesters sem ON cta.semester_id = sem.id
        WHERE cta.faculty_user_id = ?
        ORDER BY cta.id DESC
    ");
    $ctStmt->execute([$currentCtId]);
    $ctAssignedDivisions = $ctStmt->fetchAll(PDO::FETCH_ASSOC);

    if (empty($ctAssignedDivisions)) {
        $totalStCount = (int)$pdo->query("SELECT COUNT(*) FROM students")->fetchColumn();
        $ctAssignedDivisions[] = [
            'division' => 'Division C',
            'class_code' => 'SY BTech',
            'year_code' => '2025-26',
            'sem_label' => 'Semester 3',
            'student_count' => $totalStCount
        ];
    }
}
?>

<!-- Student Report Search Module Container -->
<div class="student-report-module">
    <!-- Search Controls Card -->
    <div class="card-custom p-4 mb-4 no-print border-start border-primary border-4">
        <h5 class="fw-bold text-primary mb-3">
            <i class="bi bi-search me-2"></i> Student Report Search &amp; Filter
        </h5>
        <form method="GET" action="" class="row g-3 align-items-end">
            <?php if (in_array($_SESSION['role_key'] ?? '', ['student', 'parent'])): ?>
                <?php 
                    $stDiv = $targetStudent['division'] ?? 'B';
                    $stClass = $targetStudent['year_code'] ?? 'SY';
                    $stYearId = $targetStudent['academic_year_id'] ?? 1;
                    $stSemId = $targetStudent['semester_id'] ?? 2;
                    if ($searchYearId == 0) $searchYearId = $stYearId;
                    if (empty($searchClassCode)) $searchClassCode = $stClass;
                    if ($searchSemId == 0) $searchSemId = $stSemId;
                ?>
                <!-- 1. Academic Year -->
                <div class="col-md-2 col-sm-6">
                    <label class="form-label font-weight-bold text-dark fs-7">Academic Year</label>
                    <select name="academic_year_id" class="form-select">
                        <option value="0">-- All Years --</option>
                        <?php foreach ($academicYears as $ay): ?>
                            <option value="<?php echo $ay['id']; ?>" <?php echo ($searchYearId == $ay['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($ay['year_code']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- 2. Class -->
                <div class="col-md-2 col-sm-6">
                    <label class="form-label font-weight-bold text-dark fs-7">Class</label>
                    <select name="class_code" class="form-select">
                        <option value="ALL">-- All Classes --</option>
                        <option value="FY" <?php echo ($searchClassCode === 'FY') ? 'selected' : ''; ?>>FY</option>
                        <option value="SY" <?php echo ($searchClassCode === 'SY') ? 'selected' : ''; ?>>SY</option>
                        <option value="TY" <?php echo ($searchClassCode === 'TY') ? 'selected' : ''; ?>>TY</option>
                        <option value="BY" <?php echo ($searchClassCode === 'BY') ? 'selected' : ''; ?>>BY</option>
                    </select>
                </div>

                <!-- 3. Semester -->
                <div class="col-md-2 col-sm-6">
                    <label class="form-label font-weight-bold text-dark fs-7">Semester</label>
                    <select name="semester_id" class="form-select">
                        <option value="0">-- All Semesters --</option>
                        <?php foreach ($semestersList as $sem): ?>
                            <option value="<?php echo $sem['id']; ?>" <?php echo ($searchSemId == $sem['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($sem['sem_label']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- 4. Division (Auto-filled & Readonly for Student/Parent) -->
                <div class="col-md-2 col-sm-6">
                    <label class="form-label font-weight-bold text-dark fs-7"><i class="bi bi-lock-fill text-warning me-1"></i> Division (Assigned)</label>
                    <input type="text" class="form-control bg-light fw-bold text-primary" value="Division <?php echo htmlspecialchars($stDiv); ?>" readonly title="Division is automatically assigned to student and cannot be edited.">
                    <input type="hidden" name="division" value="<?php echo htmlspecialchars($stDiv); ?>">
                </div>

                <!-- 5. Subject -->
                <div class="col-md-2 col-sm-6">
                    <label class="form-label font-weight-bold text-dark fs-7">Subject</label>
                    <select name="subject_id" class="form-select">
                        <option value="0">-- All Subjects --</option>
                        <?php foreach ($studentSubjects as $sb): ?>
                            <option value="<?php echo $sb['id']; ?>" <?php echo (isset($_GET['subject_id']) && $_GET['subject_id'] == $sb['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($sb['subject_name'] . ' (' . $sb['subject_code'] . ')'); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- 6. Fetch Button -->
                <div class="col-md-2 col-sm-12">
                    <button type="submit" class="btn btn-oxford w-100 fw-bold">
                        <i class="bi bi-funnel-fill me-1"></i> Fetch
                    </button>
                </div>
            <?php else: ?>
                <!-- Staff / GFM / Class Teacher Search Form -->
                <div class="col-md-2 col-sm-6">
                    <label class="form-label font-weight-bold text-dark fs-7">Academic Year</label>
                    <select name="academic_year_id" class="form-select">
                        <option value="">-- All Years --</option>
                        <?php foreach ($academicYears as $ay): ?>
                            <option value="<?php echo $ay['id']; ?>" <?php echo ($searchYearId == $ay['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($ay['year_code']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-2 col-sm-6">
                    <label class="form-label font-weight-bold text-dark fs-7">Class</label>
                    <select name="class_code" class="form-select">
                        <option value="">-- All Classes --</option>
                        <option value="FY" <?php echo ($searchClassCode === 'FY') ? 'selected' : ''; ?>>FY</option>
                        <option value="SY" <?php echo ($searchClassCode === 'SY') ? 'selected' : ''; ?>>SY</option>
                        <option value="TY" <?php echo ($searchClassCode === 'TY') ? 'selected' : ''; ?>>TY</option>
                        <option value="BY" <?php echo ($searchClassCode === 'BY') ? 'selected' : ''; ?>>BY</option>
                    </select>
                </div>

                <div class="col-md-2 col-sm-6">
                    <label class="form-label font-weight-bold text-dark fs-7">Semester</label>
                    <select name="semester_id" class="form-select">
                        <option value="">-- All Semesters --</option>
                        <?php foreach ($semestersList as $sem): ?>
                            <option value="<?php echo $sem['id']; ?>" <?php echo ($searchSemId == $sem['id']) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($sem['sem_label']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-2 col-sm-6">
                    <label class="form-label font-weight-bold text-dark fs-7">ZPRN</label>
                    <input type="text" name="zprn" class="form-control" placeholder="Enter ZPRN" value="<?php echo htmlspecialchars($searchZprn); ?>">
                </div>

                <div class="col-md-2 col-sm-6">
                    <label class="form-label font-weight-bold text-dark fs-7">Roll No</label>
                    <input type="text" name="roll_no" class="form-control" placeholder="Enter Roll No" value="<?php echo htmlspecialchars($searchRollNo); ?>">
                </div>

                <div class="col-md-2 col-sm-12">
                    <button type="submit" class="btn btn-oxford w-100 fw-bold">
                        <i class="bi bi-search me-1"></i> Fetch Student
                    </button>
                </div>
            <?php endif; ?>
        </form>
    </div>

    <?php if ($targetStudent): ?>
        <!-- STUDENT REPORT PRINT CONTAINER -->
        <div id="completeStudentReportPrintArea">
            
            <!-- Student Information Card -->
            <div class="card-custom p-4 mb-4 bg-white border shadow-sm">
                <div class="row align-items-center">
                    <div class="col-md-2 text-center mb-3 mb-md-0">
                        <div class="student-avatar-box mx-auto d-flex align-items-center justify-content-center text-white rounded-circle shadow-sm" style="width: 100px; height: 100px; background: linear-gradient(135deg, #002147 0%, #0f2c59 100%); font-size: 2.8rem;">
                            <i class="bi bi-person-fill"></i>
                        </div>
                        <span class="badge bg-primary mt-2">Active Student</span>
                    </div>
                    <div class="col-md-10">
                        <div class="d-flex justify-content-between align-items-start border-bottom pb-2 mb-3">
                            <div>
                                <h3 class="fw-bold text-primary mb-0 text-uppercase"><?php echo htmlspecialchars($targetStudent['name']); ?></h3>
                                <p class="text-muted small mb-0"><?php echo htmlspecialchars($targetStudent['dept_name'] ?? 'Department of Electronics & Computer Engineering'); ?></p>
                            </div>
                            <div class="text-end">
                                <span class="fs-6 text-muted d-block">ZPRN Number</span>
                                <strong class="fs-5 text-primary tracking-wider"><?php echo htmlspecialchars($targetStudent['prn']); ?></strong>
                            </div>
                        </div>

                        <div class="row g-3 text-dark">
                            <div class="col-md-3 col-6">
                                <span class="text-muted d-block fs-7">Roll No</span>
                                <strong class="fs-6"><?php echo htmlspecialchars($targetStudent['roll_no']); ?></strong>
                            </div>
                            <div class="col-md-3 col-6">
                                <span class="text-muted d-block fs-7">Class</span>
                                <strong class="fs-6"><?php echo htmlspecialchars($targetStudent['year_code']); ?>-EC-<?php echo htmlspecialchars($targetStudent['division']); ?></strong>
                            </div>
                            <div class="col-md-3 col-6">
                                <span class="text-muted d-block fs-7">Batch</span>
                                <strong class="fs-6 text-success"><?php echo htmlspecialchars($targetStudent['batch_name'] ?? 'Batch C1'); ?></strong>
                            </div>
                            <div class="col-md-3 col-6">
                                <span class="text-muted d-block fs-7">Semester</span>
                                <strong class="fs-6"><?php echo htmlspecialchars($targetStudent['sem_label'] ?? 'Semester 2'); ?></strong>
                            </div>
                            <div class="col-md-3 col-6 mt-2">
                                <span class="text-muted d-block fs-7">Academic Year</span>
                                <strong class="fs-6"><?php echo htmlspecialchars($targetStudent['ay_code'] ?? '2025-26'); ?></strong>
                            </div>
                            <div class="col-md-3 col-6 mt-2">
                                <span class="text-muted d-block fs-7">Email</span>
                                <strong class="fs-7 text-truncate d-block"><?php echo htmlspecialchars($targetStudent['email']); ?></strong>
                            </div>
                            <div class="col-md-3 col-6 mt-2">
                                <span class="text-muted d-block fs-7">Phone</span>
                                <strong class="fs-7"><?php echo htmlspecialchars($targetStudent['phone'] ?? '-'); ?></strong>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- THREE REPORT SECTIONS -->
            
            <!-- 1. ATTENDANCE REPORT SECTION -->
            <div class="card-custom p-4 mb-4 report-section-card" id="attendanceReportSection">
                <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 border-bottom pb-3 mb-3">
                    <div>
                        <h5 class="fw-bold text-primary mb-1"><i class="bi bi-calendar-check-fill me-2"></i> Attendance Report</h5>
                        <p class="text-muted fs-7 mb-0">Practical laboratory attendance log for the selected session</p>
                    </div>
                    <div class="d-flex align-items-center gap-2 no-print flex-wrap">
                        <label class="form-label mb-0 fs-7 fw-bold text-muted">Subject Filter:</label>
                        <select class="form-select form-select-sm subject-report-filter" style="width: 200px;" onchange="filterReportTable(this, 'attendanceTableBody')">
                            <option value="ALL">All Subjects</option>
                            <?php foreach ($studentSubjects as $sub): ?>
                                <option value="<?php echo htmlspecialchars($sub['subject_code']); ?>"><?php echo htmlspecialchars($sub['subject_name']); ?> (<?php echo htmlspecialchars($sub['subject_code']); ?>)</option>
                            <?php endforeach; ?>
                        </select>
                        <button type="button" class="btn btn-sm btn-outline-primary" onclick="toggleReportView('attendanceTableContainer', this)">
                            <i class="bi bi-eye me-1"></i> View Report
                        </button>
                        <button type="button" class="btn btn-sm btn-oxford" onclick="printSingleReportSection('attendanceReportSection', 'Attendance Report')">
                            <i class="bi bi-printer me-1"></i> Print Report
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-danger" onclick="saveReportAsPDF('Attendance_Report', 'attendanceReportSection')">
                            <i class="bi bi-file-earmark-pdf me-1"></i> Save as PDF
                        </button>
                        <?php if (!in_array($_SESSION['role_key'] ?? '', ['student', 'parent'])): ?>
                            <button type="button" class="btn btn-sm btn-outline-success" onclick="exportElementToExcel('attendanceReportSection', 'Attendance_Report')">
                                <i class="bi bi-file-earmark-excel me-1"></i> Save as Excel
                            </button>
                        <?php endif; ?>
                    </div>
                </div>

                <div id="attendanceTableContainer" class="table-responsive">
                    <table class="table table-bordered table-hover align-middle mb-0" id="attendanceReportTable">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 70px;">Exp #</th>
                                <th>Subject Code</th>
                                <th>Experiment Title</th>
                                <th>Date</th>
                                <th class="text-center" style="width: 120px;">Attendance Status</th>
                            </tr>
                        </thead>
                        <tbody id="attendanceTableBody">
                            <?php if (!empty($attendanceRecords)): ?>
                                <?php foreach ($attendanceRecords as $att): ?>
                                    <tr data-subject="<?php echo htmlspecialchars($att['subject_code']); ?>">
                                        <td><span class="badge bg-secondary">Exp <?php echo $att['experiment_no']; ?></span></td>
                                        <td><span class="badge bg-primary"><?php echo htmlspecialchars($att['subject_code']); ?></span></td>
                                        <td class="fw-bold"><?php echo htmlspecialchars($att['experiment_title']); ?></td>
                                        <td><small class="text-muted"><?php echo htmlspecialchars($att['practical_date']); ?></small></td>
                                        <td class="text-center">
                                            <?php if ($att['status'] === 'Present'): ?>
                                                <span class="badge bg-success px-3 py-1"><i class="bi bi-check-circle me-1"></i> Present</span>
                                            <?php else: ?>
                                                <span class="badge bg-danger px-3 py-1"><i class="bi bi-x-circle me-1"></i> Absent</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="5" class="text-center text-muted py-3">No attendance records logged yet for this student.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- 2. ASSESSMENT REPORT SECTION -->
            <div class="card-custom p-4 mb-4 report-section-card" id="assessmentReportSection">
                <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 border-bottom pb-3 mb-3">
                    <div>
                        <h5 class="fw-bold text-primary mb-1"><i class="bi bi-file-earmark-bar-graph-fill me-2"></i> Assessment Report</h5>
                        <p class="text-muted fs-7 mb-0">Detailed experiment-wise grading (Regularity, Conduction, Output & Viva)</p>
                    </div>
                    <div class="d-flex align-items-center gap-2 no-print flex-wrap">
                        <label class="form-label mb-0 fs-7 fw-bold text-muted">Subject Filter:</label>
                        <select class="form-select form-select-sm subject-report-filter" style="width: 200px;" onchange="filterReportTable(this, 'assessmentTableBody')">
                            <option value="ALL">All Subjects</option>
                            <?php foreach ($studentSubjects as $sub): ?>
                                <option value="<?php echo htmlspecialchars($sub['subject_code']); ?>"><?php echo htmlspecialchars($sub['subject_name']); ?> (<?php echo htmlspecialchars($sub['subject_code']); ?>)</option>
                            <?php endforeach; ?>
                        </select>
                        <button type="button" class="btn btn-sm btn-outline-primary" onclick="toggleReportView('assessmentTableContainer', this)">
                            <i class="bi bi-eye me-1"></i> View Report
                        </button>
                        <button type="button" class="btn btn-sm btn-oxford" onclick="printSingleReportSection('assessmentReportSection', 'Assessment Report')">
                            <i class="bi bi-printer me-1"></i> Print Report
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-danger" onclick="saveReportAsPDF('Assessment_Report', 'assessmentReportSection')">
                            <i class="bi bi-file-earmark-pdf me-1"></i> Save as PDF
                        </button>
                        <?php if (!in_array($_SESSION['role_key'] ?? '', ['student', 'parent'])): ?>
                            <button type="button" class="btn btn-sm btn-outline-success" onclick="exportElementToExcel('assessmentReportSection', 'Assessment_Report')">
                                <i class="bi bi-file-earmark-excel me-1"></i> Save as Excel
                            </button>
                        <?php endif; ?>
                    </div>
                </div>

                <div id="assessmentTableContainer" class="table-responsive">
                    <table class="table table-bordered table-hover align-middle mb-0 text-center" id="assessmentReportTable">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 70px;">Exp #</th>
                                <th class="text-start">Subject &amp; Title</th>
                                <th style="width: 90px;">Reg (5)</th>
                                <th style="width: 100px;">Cond (10)</th>
                                <th style="width: 90px;">Out (5)</th>
                                <th style="width: 90px;">Viva (5)</th>
                                <th style="width: 110px;">Total (/25)</th>
                                <th class="text-start">Remarks</th>
                            </tr>
                        </thead>
                        <tbody id="assessmentTableBody">
                            <?php if (!empty($assessmentRecords)): ?>
                                <?php foreach ($assessmentRecords as $ass): ?>
                                    <tr data-subject="<?php echo htmlspecialchars($ass['subject_code']); ?>">
                                        <td><span class="badge bg-secondary">Exp <?php echo $ass['experiment_no']; ?></span></td>
                                        <td class="text-start">
                                            <span class="badge bg-primary me-1"><?php echo htmlspecialchars($ass['subject_code']); ?></span>
                                            <strong class="text-dark"><?php echo htmlspecialchars($ass['experiment_title']); ?></strong>
                                        </td>
                                        <td><?php echo (int)$ass['regularity_marks']; ?></td>
                                        <td><?php echo (int)$ass['conduction_marks']; ?></td>
                                        <td><?php echo (int)$ass['output_marks']; ?></td>
                                        <td><?php echo (int)$ass['viva_marks']; ?></td>
                                        <td><strong class="text-primary"><?php echo (int)$ass['total_marks']; ?> / 25</strong></td>
                                        <td class="text-start"><small class="text-muted"><?php echo htmlspecialchars($ass['remarks'] ?? '-'); ?></small></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="8" class="text-center text-muted py-3">No evaluation assessments recorded yet for this student.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- 3. MARKSHEET SECTION -->
            <div class="card-custom p-4 mb-4 report-section-card" id="marksheetReportSection">
                <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 border-bottom pb-3 mb-3">
                    <div>
                        <h5 class="fw-bold text-primary mb-1"><i class="bi bi-award-fill me-2"></i> Marksheet</h5>
                        <p class="text-muted fs-7 mb-0">Consolidated laboratory marksheet and normalized score</p>
                    </div>
                    <div class="d-flex align-items-center gap-2 no-print flex-wrap">
                        <label class="form-label mb-0 fs-7 fw-bold text-muted">Subject Filter:</label>
                        <select class="form-select form-select-sm subject-report-filter" style="width: 200px;" onchange="filterReportTable(this, 'marksheetTableBody')">
                            <option value="ALL">All Subjects</option>
                            <?php foreach ($studentSubjects as $sub): ?>
                                <option value="<?php echo htmlspecialchars($sub['subject_code']); ?>"><?php echo htmlspecialchars($sub['subject_name']); ?> (<?php echo htmlspecialchars($sub['subject_code']); ?>)</option>
                            <?php endforeach; ?>
                        </select>
                        <button type="button" class="btn btn-sm btn-outline-primary" onclick="toggleReportView('marksheetTableContainer', this)">
                            <i class="bi bi-eye me-1"></i> View Report
                        </button>
                        <button type="button" class="btn btn-sm btn-oxford" onclick="printSingleReportSection('marksheetReportSection', 'Practical Marksheet')">
                            <i class="bi bi-printer me-1"></i> Print Report
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-danger" onclick="saveReportAsPDF('Practical_Marksheet', 'marksheetReportSection')">
                            <i class="bi bi-file-earmark-pdf me-1"></i> Save as PDF
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-success" onclick="exportElementToExcel('marksheetReportSection', 'Practical_Marksheet')">
                            <i class="bi bi-file-earmark-excel me-1"></i> Save as Excel
                        </button>
                    </div>
                </div>

                <div id="marksheetTableContainer" class="table-responsive">
                    <table class="table table-bordered align-middle text-center mb-4" id="marksheetReportTable">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 70px;">Exp #</th>
                                <th class="text-start">Subject</th>
                                <th class="text-start">Experiment Title</th>
                                <th style="width: 100px;">Date</th>
                                <th style="width: 120px;">Score (/25)</th>
                                <th style="width: 120px;">Percentage</th>
                            </tr>
                        </thead>
                        <tbody id="marksheetTableBody">
                            <?php 
                            $totalExpCount = count($assessmentRecords);
                            $sumMarks = 0;
                            if (!empty($assessmentRecords)):
                                foreach ($assessmentRecords as $mk):
                                    $score = (int)$mk['total_marks'];
                                    $sumMarks += $score;
                                    $pct = round(($score / 25) * 100, 1);
                            ?>
                                    <tr data-subject="<?php echo htmlspecialchars($mk['subject_code']); ?>">
                                        <td><span class="badge bg-secondary">Exp <?php echo $mk['experiment_no']; ?></span></td>
                                        <td class="text-start"><span class="badge bg-primary"><?php echo htmlspecialchars($mk['subject_code']); ?></span></td>
                                        <td class="text-start fw-bold"><?php echo htmlspecialchars($mk['experiment_title']); ?></td>
                                        <td><small><?php echo htmlspecialchars($mk['practical_date']); ?></small></td>
                                        <td><strong class="text-primary"><?php echo $score; ?> / 25</strong></td>
                                        <td>
                                            <?php if ($pct >= 75): ?>
                                                <span class="badge bg-success"><?php echo $pct; ?>%</span>
                                            <?php elseif ($pct >= 50): ?>
                                                <span class="badge bg-warning text-dark"><?php echo $pct; ?>%</span>
                                            <?php else: ?>
                                                <span class="badge bg-danger"><?php echo $pct; ?>%</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="6" class="text-center text-muted py-3">No marksheet records available.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>

                    <?php 
                    $normalizedScore = ($totalExpCount > 0) ? round($sumMarks / $totalExpCount, 2) : 0;
                    ?>
                    <div class="p-3 rounded text-white d-flex justify-content-between align-items-center" style="background: linear-gradient(135deg, #002147 0%, #0f2c59 100%);">
                        <div>
                            <h6 class="fw-bold mb-0 text-white"><i class="bi bi-award me-2 text-warning"></i> CONSOLIDATED NORMALIZED PRACTICAL MARKSHEET SCORE</h6>
                            <small class="text-white-50">Aggregate across evaluated experiments</small>
                        </div>
                        <div class="text-end">
                            <span class="fs-3 fw-bold text-warning me-1"><?php echo number_format($normalizedScore, 2); ?></span>
                            <span class="fs-6 text-white-50">/ 25 Marks</span>
                        </div>
                    </div>
                </div>
            </div>

        </div> <!-- END PRINT AREA -->

        <!-- BOTTOM ACTION: PRINT COMPLETE STUDENT REPORT -->
        <div class="card-custom p-4 text-center no-print border-top border-4 border-oxford">
            <h5 class="fw-bold text-dark mb-2">Export Complete Student Performance Record</h5>
            <p class="text-muted small mb-3">Generates a unified performance record combining Student Information, Attendance Report, Assessment Report, and Official Marksheet.</p>
            <div class="d-flex justify-content-center gap-2 flex-wrap">
                <button type="button" onclick="printCompleteStudentReport()" class="btn btn-oxford btn-md px-4 shadow-sm fw-bold">
                    <i class="bi bi-printer-fill me-2"></i> Print Complete Report
                </button>
                <button type="button" onclick="saveReportAsPDF('Complete_Student_Report', 'completeStudentReportPrintArea')" class="btn btn-outline-danger btn-md px-4 shadow-sm fw-bold">
                    <i class="bi bi-file-earmark-pdf-fill me-2"></i> Save as PDF
                </button>
                <?php if (!in_array($_SESSION['role_key'] ?? '', ['student', 'parent'])): ?>
                    <button type="button" onclick="exportElementToExcel('completeStudentReportPrintArea', 'Complete_Student_Report')" class="btn btn-outline-success btn-md px-4 shadow-sm fw-bold">
                        <i class="bi bi-file-earmark-excel-fill me-2"></i> Save as Excel
                    </button>
                <?php endif; ?>
            </div>
        </div>

    <?php elseif ($isOutOfGfmScope): ?>
        <div class="alert alert-danger p-4 text-center card-custom shadow-sm border-start border-danger border-4">
            <i class="bi bi-person-x-fill fs-2 text-danger d-block mb-2"></i>
            <h5 class="fw-bold text-danger">User not found</h5>
            <p class="mb-0 text-dark">User not found or student is not assigned to your batch / scope.</p>
        </div>
    <?php elseif ($isSearched): ?>
        <div class="alert alert-danger p-4 text-center card-custom shadow-sm border-start border-danger border-4">
            <i class="bi bi-person-x-fill fs-2 text-danger d-block mb-2"></i>
            <h5 class="fw-bold text-danger">User not found</h5>
            <p class="mb-0 text-dark">User not found. No student record matched your search criteria.</p>
        </div>
    <?php else: ?>
        <div class="card-custom p-5 text-center bg-light border border-dashed shadow-sm">
            <div class="mb-3 text-primary">
                <i class="bi bi-search display-4"></i>
            </div>
            <h5 class="fw-bold text-dark mb-2">Student Report Search</h5>
            <p class="text-muted mb-0" style="max-width: 600px; margin: 0 auto;">
                Select Academic Year, Class, Semester, or enter a ZPRN / Roll No above and click <strong>Fetch Student</strong> to view detailed student attendance, assessment, and marksheet reports.
            </p>
        </div>
    <?php endif; ?>
</div>

<script>
// Filter Table Rows by Subject Code
function filterReportTable(selectElem, tableBodyId) {
    const selectedSub = selectElem.value;
    const tableBody = document.getElementById(tableBodyId);
    if (!tableBody) return;

    const rows = tableBody.querySelectorAll('tr[data-subject]');
    rows.forEach(row => {
        const rowSub = row.getAttribute('data-subject');
        if (selectedSub === 'ALL' || rowSub === selectedSub) {
            row.style.display = '';
        } else {
            row.style.display = 'none';
        }
    });
}

// Toggle View/Hide Report Table
function toggleReportView(containerId, btnElem) {
    const container = document.getElementById(containerId);
    if (!container) return;
    if (container.style.display === 'none') {
        container.style.display = 'block';
        btnElem.innerHTML = '<i class="bi bi-eye-slash me-1"></i> Hide Report';
    } else {
        container.style.display = 'none';
        btnElem.innerHTML = '<i class="bi bi-eye me-1"></i> View Report';
    }
}

// Print Single Report Section
function printSingleReportSection(sectionId, reportTitle) {
    const printContent = document.getElementById(sectionId);
    const studentCard = document.querySelector('.card-custom.bg-white.border.shadow-sm');
    if (!printContent) return;

    const win = window.open('', '', 'height=800,width=1000');
    win.document.write('<html><head><title>' + reportTitle + '</title>');
    win.document.write('<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">');
    win.document.write('<link rel="stylesheet" href="<?php echo BASE_URL; ?>assets/css/style.css">');
    win.document.write('<style>@media print { .no-print { display: none !important; } } body { padding: 20px; font-family: sans-serif; }</style>');
    win.document.write('</head><body>');
    win.document.write('<div class="text-center mb-4"><h3 style="color:#002147; font-weight:bold;"><?php echo INSTITUTE_NAME; ?></h3><h5>' + reportTitle + '</h5></div>');
    if (studentCard) {
        win.document.write(studentCard.outerHTML);
    }
    win.document.write('<div class="mt-4">' + printContent.outerHTML + '</div>');
    win.document.write('</body></html>');
    win.document.close();
    win.focus();
    setTimeout(function() {
        win.print();
        win.close();
    }, 500);
}

// Print Complete Student Report
function printCompleteStudentReport() {
    const printArea = document.getElementById('completeStudentReportPrintArea');
    if (!printArea) return;

    const win = window.open('', '', 'height=900,width=1100');
    win.document.write('<html><head><title>Complete Student Performance Report</title>');
    win.document.write('<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">');
    win.document.write('<link rel="stylesheet" href="<?php echo BASE_URL; ?>assets/css/style.css">');
    win.document.write('<style>@media print { .no-print { display: none !important; } } body { padding: 25px; font-family: sans-serif; }</style>');
    win.document.write('</head><body>');
    win.document.write('<div class="text-center mb-4"><h3 style="color:#002147; font-weight:bold;"><?php echo INSTITUTE_NAME; ?></h3><h5 class="text-muted">COMPLETE STUDENT PERFORMANCE &amp; EVALUATION REPORT</h5></div>');
    win.document.write(printArea.outerHTML);
    win.document.write('</body></html>');
    win.document.close();
    win.focus();
    setTimeout(function() {
        win.print();
        win.close();
    }, 600);
}
</script>
