<?php
$pageTitle = "Faculty Dashboard - Practical Assessment ERP";
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
checkRole(['faculty', 'gfm', 'hod', 'admin']);

$pdo = getDBConnection();
$userId = $_SESSION['user_id'];
$userRole = $_SESSION['role_key'];

// Faculty details
$stmt = $pdo->prepare("SELECT sp.*, d.dept_name FROM staff_profiles sp JOIN departments d ON sp.department_id = d.id WHERE sp.user_id = ?");
$stmt->execute([$userId]);
$staff = $stmt->fetch();

// Count assigned subjects
$subStmt = $pdo->prepare("SELECT COUNT(DISTINCT subject_id) FROM subject_faculty WHERE faculty_user_id = ?");
$subStmt->execute([$userId]);
$assignedSubjectsCount = (int)$subStmt->fetchColumn();

// Count assigned batches
$batchCountStmt = $pdo->prepare("SELECT COUNT(DISTINCT batch_id) FROM subject_faculty WHERE faculty_user_id = ?");
$batchCountStmt->execute([$userId]);
$assignedBatchesCount = (int)$batchCountStmt->fetchColumn();

// Count attendance taken
$attStmt = $pdo->prepare("SELECT COUNT(DISTINCT practical_id) FROM attendance WHERE marked_by = ?");
$attStmt->execute([$userId]);
$attendanceTakenCount = (int)$attStmt->fetchColumn();

// Count assessments completed
$assStmt = $pdo->prepare("SELECT COUNT(*) FROM assessments WHERE assessed_by = ?");
$assStmt->execute([$userId]);
$assessmentsCompletedCount = (int)$assStmt->fetchColumn();

// Fetch assigned batches details for Assigned Batches card grid
$assignedBatchesCardsStmt = $pdo->prepare("
    SELECT 
        sf.id AS sf_id,
        b.id AS batch_id,
        b.batch_name,
        b.division,
        COALESCE(NULLIF(b.class_code, ''), 'FY') AS class_code,
        ay.year_code,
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
$assignedBatchesCardsStmt->execute([$userId]);
$assignedBatchesCards = $assignedBatchesCardsStmt->fetchAll();

// Fetch assigned subjects list with batch info for table directory
$assignedListStmt = $pdo->prepare("
    SELECT s.id AS subject_id, s.subject_code, s.subject_name, b.id AS batch_id, b.batch_name, ay.year_code, sem.sem_label 
    FROM subject_faculty sf 
    JOIN subjects s ON sf.subject_id = s.id 
    JOIN batches b ON sf.batch_id = b.id 
    JOIN academic_years ay ON s.academic_year_id = ay.id 
    JOIN semesters sem ON s.semester_id = sem.id 
    WHERE sf.faculty_user_id = ?
    ORDER BY s.subject_code ASC, b.batch_name ASC
");
$assignedListStmt->execute([$userId]);
$assignedSubjects = $assignedListStmt->fetchAll();

// Fetch reference data for search bar
$years = $pdo->query("SELECT * FROM academic_years ORDER BY id ASC")->fetchAll();
$semesters = $pdo->query("SELECT * FROM semesters ORDER BY sem_number ASC")->fetchAll();
?>

<div class="container-fluid p-4">
    <!-- Welcome Card -->
    <div class="card-custom p-4 mb-4 bg-primary text-white" style="background: linear-gradient(135deg, #002147 0%, #0f2c59 100%); border-radius: 16px;">
        <div class="row align-items-center">
            <div class="col-md-7">
                <h3 class="fw-bold mb-1"><i class="bi bi-person-workspace me-2"></i> Welcome, <?php echo htmlspecialchars($staff['name'] ?? 'Faculty Member'); ?></h3>
                <p class="mb-0 text-white-50 fs-6">
                    Department of Electronics &amp; Computer Engineering | Employee ID: <strong><?php echo htmlspecialchars($staff['emp_id'] ?? '-'); ?></strong>
                </p>
            </div>
            <div class="col-md-5 text-md-end mt-3 mt-md-0 d-flex justify-content-md-end">
                <a href="<?php echo BASE_URL; ?>modules/practical_management/create_practical.php" class="btn btn-sm btn-light text-primary fw-bold shadow-sm">
                    <i class="bi bi-plus-circle me-1"></i> Create Practical
                </a>
            </div>
        </div>
    </div>


    <!-- New Assigned Batches Cards Section -->
    <div class="card-custom p-4 mb-4" style="border-radius: 16px; background: var(--card-bg);">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="fw-bold text-primary mb-0">
                <i class="bi bi-layers-fill me-2"></i> Assigned Batches
            </h5>
            <span class="badge bg-primary px-3 py-2 fs-7"><?php echo count($assignedBatchesCards); ?> Active Batches</span>
        </div>

        <?php if (!empty($assignedBatchesCards)): ?>
            <div class="row g-3">
                <?php foreach ($assignedBatchesCards as $batch): ?>
                    <div class="col-12 col-md-6 col-xl-4">
                        <div class="stat-card" style="border-left: 4px solid #2563eb;">
                            <div class="icon-box blue flex-shrink-0">
                                <i class="bi bi-people-fill"></i>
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
                                <div class="pt-1.5 border-top d-flex justify-content-between align-items-center mb-2" style="font-size: 0.78rem;">
                                    <span class="text-secondary fw-semibold">Total Students</span>
                                    <span class="badge bg-primary text-white rounded-pill px-2.5 py-1">
                                        <i class="bi bi-people me-1"></i><?php echo (int)$batch['total_students']; ?> Students
                                    </span>
                                </div>
                                <a href="<?php echo BASE_URL; ?>modules/attendance/attendance_report.php?batch_id=<?php echo $batch['batch_id']; ?>&subject_id=<?php echo $batch['subject_id']; ?>" 
                                   class="btn btn-sm btn-outline-primary fw-bold w-100 mt-1">
                                    <i class="bi bi-clipboard-data me-1"></i> View Attendance Report
                                </a>
                            </div>
                        </div>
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

    <!-- Quick Action Workflows -->
    <div class="card-custom p-4 mb-4">
        <h5 class="fw-bold text-primary mb-3"><i class="bi bi-lightning-charge me-2"></i> Practical Evaluation Workflow</h5>
        <div class="row g-3">
            <div class="col-md-3">
                <a href="<?php echo BASE_URL; ?>modules/practical_management/create_practical.php" class="card text-decoration-none text-center p-3 h-100 border hover-shadow">
                    <i class="bi bi-journal-plus text-primary fs-1 mb-2"></i>
                    <h6 class="fw-bold text-dark mb-1">1. Create Experiment</h6>
                    <small class="text-muted">Define title, date, batch &amp; total marks</small>
                </a>
            </div>
            <div class="col-md-3">
                <a href="<?php echo BASE_URL; ?>modules/attendance/mark_attendance.php" class="card text-decoration-none text-center p-3 h-100 border hover-shadow">
                    <i class="bi bi-person-check text-success fs-1 mb-2"></i>
                    <h6 class="fw-bold text-dark mb-1">2. Mark Attendance</h6>
                    <small class="text-muted">Record Present / Absent per student</small>
                </a>
            </div>
            <div class="col-md-3">
                <a href="<?php echo BASE_URL; ?>modules/assessment/regularity.php" class="card text-decoration-none text-center p-3 h-100 border hover-shadow">
                    <i class="bi bi-pencil-square text-info fs-1 mb-2"></i>
                    <h6 class="fw-bold text-dark mb-1">3. Evaluate Marks</h6>
                    <small class="text-muted">Grade Regularity, Conduction, Output &amp; Viva</small>
                </a>
            </div>
            <div class="col-md-3">
                <a href="<?php echo BASE_URL; ?>modules/reports/practical_marksheet_division.php" class="card text-decoration-none text-center p-3 h-100 border hover-shadow">
                    <i class="bi bi-file-earmark-pdf text-warning fs-1 mb-2"></i>
                    <h6 class="fw-bold text-dark mb-1">4. Generate Marksheet</h6>
                    <small class="text-muted">View consolidated division score &amp; export PDF/Excel</small>
                </a>
            </div>
        </div>
    </div>

</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
