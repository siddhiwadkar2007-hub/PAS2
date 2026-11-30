<?php
$pageTitle = "Manage Practicals - Practical Assessment ERP";
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
checkRole(['faculty', 'gfm', 'class_teacher', 'hod', 'admin']);

$pdo = getDBConnection();
$userId = $_SESSION['user_id'];
$message = '';
$messageType = '';

// Handle POST creation of practical experiment
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $expNo = (int)($_POST['experiment_no'] ?? 0);
    $expTitle = sanitizeInput($_POST['experiment_title'] ?? '');
    $subjectId = (int)($_POST['subject_id'] ?? 0);
    $pracDate = $_POST['practical_date'] ?? date('Y-m-d');
    $division = sanitizeInput($_POST['division'] ?? 'A');

    if ($expNo > 0 && !empty($expTitle) && $subjectId > 0) {
        try {
            $stmt = $pdo->prepare("INSERT INTO practicals (experiment_no, experiment_title, subject_id, division, faculty_id, practical_date, total_marks) VALUES (?, ?, ?, ?, ?, ?, 25)");
            $stmt->execute([$expNo, $expTitle, $subjectId, $division, $userId, $pracDate]);
            
            logAudit('CREATE_PRACTICAL', "Created Exp #{$expNo}: {$expTitle} for Subject ID {$subjectId} (Division {$division})");
            $message = "Practical experiment #{$expNo} created successfully for Division {$division}!";
            $messageType = "success";
        } catch (PDOException $e) {
            if ($e->getCode() == 23000) {
                $message = "Experiment #{$expNo} already exists for this subject!";
                $messageType = "warning";
            } else {
                $message = "Error creating experiment: " . $e->getMessage();
                $messageType = "danger";
            }
        }
    } else {
        $message = "Please fill in all required fields.";
        $messageType = "danger";
    }
}

// Fetch Academic Years, Semesters, and Subjects using LEFT JOINs to prevent hiding valid subjects
$years = $pdo->query("SELECT * FROM academic_years ORDER BY id ASC")->fetchAll();
$semesters = $pdo->query("SELECT * FROM semesters ORDER BY sem_number ASC")->fetchAll();
if (in_array($_SESSION['role_key'] ?? '', ['faculty', 'gfm'])) {
    $subStmt = $pdo->prepare("
        SELECT DISTINCT s.*, ay.year_code, sem.sem_label 
        FROM subjects s 
        JOIN subject_faculty sf ON s.id = sf.subject_id 
        LEFT JOIN academic_years ay ON s.academic_year_id = ay.id 
        LEFT JOIN semesters sem ON s.semester_id = sem.id 
        WHERE sf.faculty_user_id = ?
        ORDER BY s.subject_name ASC
    ");
    $subStmt->execute([$userId]);
    $subjects = $subStmt->fetchAll();
} else {
    $subjects = $pdo->query("
        SELECT s.*, ay.year_code, sem.sem_label 
        FROM subjects s 
        LEFT JOIN academic_years ay ON s.academic_year_id = ay.id 
        LEFT JOIN semesters sem ON s.semester_id = sem.id 
        ORDER BY s.subject_name ASC
    ")->fetchAll();
}
?>

<div class="container-fluid p-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold text-primary mb-1"><i class="bi bi-journal-plus me-2"></i> Manage Practicals</h4>
            <p class="text-muted small mb-0">Define and schedule practical experiments for course subjects</p>
        </div>
        <div>
            <a href="<?php echo BASE_URL; ?>modules/practical_management/all_practicals.php" class="btn btn-outline-primary">
                <i class="bi bi-list-stars me-1"></i> View All Experiments
            </a>
        </div>
    </div>

    <?php if (!empty($message)): ?>
        <div class="alert alert-<?php echo $messageType; ?> alert-dismissible fade show" role="alert">
            <i class="bi bi-info-circle-fill me-2"></i> <?php echo htmlspecialchars($message); ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <div class="row justify-content-center mb-4">
        <div class="col-lg-8 col-xl-7">
            <div class="card-custom p-4 shadow-sm border">
                <h5 class="fw-bold text-primary mb-3"><i class="bi bi-plus-circle me-2"></i> Create Practical Experiment</h5>
                <form action="create_practical.php" method="POST">
                    <div class="row g-2 mb-3">
                        <div class="col-md-3">
                            <label for="academicYearSelect" class="form-label font-weight-bold">Academic Year</label>
                            <select id="academicYearSelect" class="form-select">
                                <option value="">-- All Years --</option>
                                <?php foreach ($years as $y): ?>
                                    <option value="<?php echo $y['id']; ?>"><?php echo htmlspecialchars($y['year_code']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label for="classCodeSelect" class="form-label font-weight-bold">Class</label>
                            <select id="classCodeSelect" class="form-select">
                                <option value="FY" selected>FY</option>
                                <option value="SY">SY</option>
                                <option value="TY">TY</option>
                                <option value="BY">BY</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label for="semesterSelect" class="form-label font-weight-bold">Semester</label>
                            <select id="semesterSelect" class="form-select">
                                <option value="">-- All Semesters --</option>
                                <?php foreach ($semesters as $sm): ?>
                                    <option value="<?php echo $sm['id']; ?>"><?php echo htmlspecialchars($sm['sem_label']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label for="divisionSelect" class="form-label font-weight-bold">Division <span class="text-danger">*</span></label>
                            <select name="division" id="divisionSelect" class="form-select" required>
                                <option value="A">Division A</option>
                                <option value="B" selected>Division B</option>
                                <option value="C">Division C</option>
                                <option value="D">Division D</option>
                            </select>
                        </div>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-md-6">
                            <label for="subject_id" class="form-label font-weight-bold">Assigned Subject <span class="text-danger">*</span></label>
                            <select name="subject_id" id="subject_id" class="form-select" required>
                                <option value="">-- Select Subject --</option>
                                <?php foreach ($subjects as $s): ?>
                                    <option value="<?php echo $s['id']; ?>">
                                        <?php echo htmlspecialchars($s['subject_name']); ?> (<?php echo htmlspecialchars($s['subject_code']); ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <input type="text" id="faculty_subject_display" class="form-control bg-light fw-bold text-dark mt-1" value="Loading assigned subject..." readonly style="display: none;">
                        </div>
                        <div class="col-md-6">
                            <label for="batchSelect" class="form-label font-weight-bold">Batch Assigned</label>
                            <select name="batch_id" id="batchSelect" class="form-select">
                                <option value="">-- Select Batch --</option>
                            </select>
                        </div>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-md-4">
                            <label for="experiment_no" class="form-label font-weight-bold">Experiment No. <span class="text-danger">*</span></label>
                            <input type="number" name="experiment_no" id="experiment_no" class="form-control" placeholder="e.g. 1" min="1" required>
                        </div>
                        <div class="col-md-8">
                            <label for="practical_date" class="form-label font-weight-bold">Practical Date <span class="text-danger">*</span></label>
                            <input type="date" name="practical_date" id="practical_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
                        </div>
                    </div>

                    <div class="mb-4">
                        <label for="experiment_title" class="form-label font-weight-bold">Experiment Title <span class="text-danger">*</span></label>
                        <input type="text" name="experiment_title" id="experiment_title" class="form-control" placeholder="e.g., Implementation of Stack & Queue using Linked List" required>
                    </div>

                    <button type="submit" class="btn btn-oxford w-100 py-2">
                        <i class="bi bi-save me-1"></i> Save &amp; Schedule Practical Experiment
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<script src="<?php echo BASE_URL; ?>assets/js/faculty_filter_chain.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    initFacultyFilterChain({
        yearId: 'academicYearSelect',
        classCode: 'classCodeSelect',
        semId: 'semesterSelect',
        division: 'divisionSelect',
        subjectId: 'subject_id',
        subjectDisplayId: 'faculty_subject_display',
        batchId: 'batchSelect',
        baseUrl: '<?php echo BASE_URL; ?>'
    });
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
