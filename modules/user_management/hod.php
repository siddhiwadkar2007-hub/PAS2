<?php
$pageTitle = "HOD Department Statistics - Practical Assessment ERP";
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
checkRole(['hod', 'admin']);

$pdo = getDBConnection();

$totalStudents = (int)$pdo->query("SELECT COUNT(*) FROM students")->fetchColumn();
$totalFaculty = (int)$pdo->query("SELECT COUNT(*) FROM staff_profiles WHERE user_id IN (SELECT id FROM users WHERE role_key='faculty')")->fetchColumn();
$totalPracticals = (int)$pdo->query("SELECT COUNT(*) FROM practicals")->fetchColumn();
$avgDeptScore = round((float)$pdo->query("SELECT AVG(total_marks) FROM assessments")->fetchColumn(), 1);
?>

<div class="container-fluid p-4">
    <div class="card-custom p-4 mb-4 bg-primary text-white" style="background: linear-gradient(135deg, #002147 0%, #0f2c59 100%);">
        <h4 class="fw-bold mb-1"><i class="bi bi-building me-2"></i> HOD Department Statistics (Mahesh Navale)</h4>
        <p class="mb-0 text-white-50 fs-6">Department of Electronics & Computer Engineering</p>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="stat-card">
                <div class="icon-box blue"><i class="bi bi-people"></i></div>
                <div class="stat-info">
                    <h3><?php echo $totalStudents; ?></h3>
                    <p>Total Enrolled Students</p>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card">
                <div class="icon-box green"><i class="bi bi-person-badge"></i></div>
                <div class="stat-info">
                    <h3><?php echo $totalFaculty; ?></h3>
                    <p>Teaching Staff</p>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card">
                <div class="icon-box purple"><i class="bi bi-journal-check"></i></div>
                <div class="stat-info">
                    <h3><?php echo $totalPracticals; ?></h3>
                    <p>Practicals Conducted</p>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="stat-card">
                <div class="icon-box amber"><i class="bi bi-award"></i></div>
                <div class="stat-info">
                    <h3><?php echo $avgDeptScore; ?> / 25</h3>
                    <p>Dept Avg Score</p>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
