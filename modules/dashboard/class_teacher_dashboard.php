<?php
$pageTitle = "Class Teacher Dashboard - Practical Assessment ERP";
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
checkRole(['class_teacher', 'faculty', 'gfm', 'hod', 'admin']);

$pdo = getDBConnection();
$userId = $_SESSION['user_id'];

// Fetch Class Teacher allocation for logged-in user
$allocStmt = $pdo->prepare("SELECT * FROM class_teacher_allocations WHERE faculty_user_id = ? ORDER BY id DESC LIMIT 1");
$allocStmt->execute([$userId]);
$allocation = $allocStmt->fetch();

if ($allocation) {
    $stCountStmt = $pdo->prepare("SELECT COUNT(*) FROM students WHERE (year_code = ? OR ? = '') AND (division = ? OR ? = '')");
    $stCountStmt->execute([$allocation['class_code'], $allocation['class_code'], $allocation['division'], $allocation['division']]);
    $totalClassStudents = (int)$stCountStmt->fetchColumn();
    if ($totalClassStudents === 0) {
        $totalClassStudents = (int)$pdo->query("SELECT COUNT(*) FROM students")->fetchColumn();
    }
} else {
    $totalClassStudents = (int)$pdo->query("SELECT COUNT(*) FROM students")->fetchColumn();
}

$totalPracticals = (int)$pdo->query("SELECT COUNT(*) FROM practicals")->fetchColumn();
$totalAttendance = (int)$pdo->query("SELECT COUNT(*) FROM attendance")->fetchColumn();
$totalAssessments = (int)$pdo->query("SELECT COUNT(*) FROM assessments")->fetchColumn();
?>

<div class="container-fluid p-4">
    <!-- Welcome Banner -->
    <div class="card-custom p-4 mb-4 bg-primary text-white" style="background: linear-gradient(135deg, #002147 0%, #0f2c59 100%);">
        <div class="row align-items-center">
            <div class="col-md-7">
                <h3 class="fw-bold mb-1"><i class="bi bi-easel-fill me-2"></i> Welcome, <?php echo htmlspecialchars($navbarInfo['name']); ?>!</h3>
                <p class="mb-0 text-white-50 fs-6">
                    Class Teacher Dashboard | Practical &amp; Academic Overview | <?php echo INSTITUTE_NAME; ?>
                </p>
            </div>
            <div class="col-md-5 text-md-end mt-3 mt-md-0 d-flex gap-2 justify-content-md-end">
                <a href="<?php echo BASE_URL; ?>modules/dashboard/class_teacher_students.php" class="btn btn-light text-primary fw-bold shadow-sm px-4 py-2">
                    <i class="bi bi-person-badge-fill me-1.5"></i> My Assigned Class
                </a>
            </div>
        </div>
    </div>

    <!-- Statistics Cards -->
    <div class="row g-3 mb-4">
        <div class="col-md-6">
            <a href="<?php echo BASE_URL; ?>modules/dashboard/class_teacher_students.php" class="text-decoration-none">
                <div class="stat-card">
                    <div class="icon-box blue"><i class="bi bi-people"></i></div>
                    <div class="stat-info">
                        <h3><?php echo $totalClassStudents; ?></h3>
                        <p>Class Students</p>
                    </div>
                </div>
            </a>
        </div>
        <div class="col-md-6">
            <div class="stat-card">
                <div class="icon-box green"><i class="bi bi-journal-check"></i></div>
                <div class="stat-info">
                    <h3><?php echo $totalPracticals; ?></h3>
                    <p>Scheduled Practicals</p>
                </div>
            </div>
        </div>
    </div>

    <!-- STUDENT REPORT SEARCH MODULE (Replaces Evaluation Workflow) -->
    <?php require_once __DIR__ . '/student_report_search_module.php'; ?>

</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
