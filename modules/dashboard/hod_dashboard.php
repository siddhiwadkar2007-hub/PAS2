<?php
$pageTitle = "HOD Dashboard - Practical Assessment ERP";
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
checkRole(['hod', 'admin']);

$pdo = getDBConnection();

// Fetch Counts
$totalStudents = (int)$pdo->query("SELECT COUNT(*) FROM students")->fetchColumn();
$totalFaculty = (int)$pdo->query("SELECT COUNT(*) FROM staff_profiles WHERE user_id IN (SELECT id FROM users WHERE role_key IN ('faculty', 'gfm', 'class_teacher'))")->fetchColumn();
$totalSubjects = (int)$pdo->query("SELECT COUNT(*) FROM subjects")->fetchColumn();
$totalBatches = (int)$pdo->query("SELECT COUNT(*) FROM batches")->fetchColumn();
$totalPracticals = (int)$pdo->query("SELECT COUNT(*) FROM practicals")->fetchColumn();
$totalAssessments = (int)$pdo->query("SELECT COUNT(*) FROM assessments")->fetchColumn();

$recentPracticals = $pdo->query("
    SELECT p.*, s.subject_name, u.username AS faculty_name 
    FROM practicals p 
    JOIN subjects s ON p.subject_id = s.id 
    JOIN users u ON p.faculty_id = u.id 
    ORDER BY p.id DESC LIMIT 5
")->fetchAll();
?>

<div class="container-fluid p-4">
    <!-- Welcome Banner -->
    <div class="card-custom p-4 mb-4 bg-primary text-white" style="background: linear-gradient(135deg, #002147 0%, #0f2c59 100%);">
        <div class="row align-items-center">
            <div class="col-md-7">
                <h3 class="fw-bold mb-1"><i class="bi bi-person-badge-fill me-2"></i> Welcome, <?php echo htmlspecialchars($navbarInfo['name']); ?>!</h3>
                <p class="mb-0 text-white-50 fs-6">
                    Head of Department (HOD) Overview Dashboard | <?php echo INSTITUTE_NAME; ?>
                </p>
            </div>
            <div class="col-md-5 text-md-end mt-3 mt-md-0 d-flex gap-2 justify-content-md-end align-items-center flex-wrap">
                <a href="<?php echo BASE_URL; ?>modules/admin/assessment_access.php" class="btn btn-success fw-bold shadow-sm d-inline-flex align-items-center justify-content-center px-3" style="min-width: 250px; height: 42px;">
                    <i class="bi bi-shield-lock-fill me-1"></i> Enable Assessment &amp; Marksheet
                </a>
                <a href="<?php echo BASE_URL; ?>modules/practical_management/create_practical.php" class="btn btn-light text-primary fw-bold shadow-sm d-inline-flex align-items-center justify-content-center px-3" style="min-width: 250px; height: 42px;">
                    <i class="bi bi-plus-circle me-1"></i> Create Practical
                </a>
            </div>
        </div>
    </div>

    <!-- Live Statistics Row -->
    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-md-4 col-xxl-2">
            <div class="stat-card">
                <div class="icon-box blue"><i class="bi bi-people"></i></div>
                <div class="stat-info">
                    <h3><?php echo $totalStudents; ?></h3>
                    <p>Total Students</p>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-md-4 col-xxl-2">
            <div class="stat-card">
                <div class="icon-box green"><i class="bi bi-person-badge"></i></div>
                <div class="stat-info">
                    <h3><?php echo $totalFaculty; ?></h3>
                    <p>Faculty &amp; Staff</p>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-md-4 col-xxl-2">
            <div class="stat-card">
                <div class="icon-box orange"><i class="bi bi-journal-bookmark"></i></div>
                <div class="stat-info">
                    <h3><?php echo $totalSubjects; ?></h3>
                    <p>Subjects</p>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-md-4 col-xxl-2">
            <div class="stat-card">
                <div class="icon-box red"><i class="bi bi-diagram-3"></i></div>
                <div class="stat-info">
                    <h3><?php echo $totalBatches; ?></h3>
                    <p>Batches</p>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-md-4 col-xxl-2">
            <div class="stat-card">
                <div class="icon-box purple"><i class="bi bi-journal-check"></i></div>
                <div class="stat-info">
                    <h3><?php echo $totalPracticals; ?></h3>
                    <p>Practicals</p>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-md-4 col-xxl-2">
            <div class="stat-card">
                <div class="icon-box info"><i class="bi bi-pencil-square"></i></div>
                <div class="stat-info">
                    <h3><?php echo $totalAssessments; ?></h3>
                    <p>Assessments</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Quick Navigation & Management Cards -->
    <div class="row g-4 mb-4">
        <div class="col-lg-6">
            <div class="card-custom p-4 h-100">
                <h5 class="fw-bold text-primary mb-3"><i class="bi bi-sliders me-2"></i> Department Control & Management</h5>
                <div class="list-group list-group-flush">
                    <a href="<?php echo BASE_URL; ?>modules/practical_management/manage_batches.php" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center py-3">
                        <div>
                            <strong class="d-block"><i class="bi bi-diagram-3 text-primary me-2"></i> Batch Creation & Allocation</strong>
                            <small class="text-muted">Create batches by Class (FY/SY/TY/BY) and assign students</small>
                        </div>
                        <i class="bi bi-chevron-right text-muted"></i>
                    </a>
                    <a href="<?php echo BASE_URL; ?>modules/user_management/staff_management.php" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center py-3">
                        <div>
                            <strong class="d-block"><i class="bi bi-person-gear text-success me-2"></i> Staff Allocation (Subject Teachers &amp; GFMs)</strong>
                            <small class="text-muted">Allocate faculty members to subjects, GFMs, and class teachers</small>
                        </div>
                        <i class="bi bi-chevron-right text-muted"></i>
                    </a>
                    <a href="<?php echo BASE_URL; ?>modules/syllabus/syllabus.php" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center py-3">
                        <div>
                            <strong class="d-block"><i class="bi bi-journal-code text-warning me-2"></i> Syllabus Management</strong>
                            <small class="text-muted">Upload and update curriculum syllabus documents for department subjects</small>
                        </div>
                        <i class="bi bi-chevron-right text-muted"></i>
                    </a>
                    <a href="<?php echo BASE_URL; ?>modules/reports/final_marksheet.php" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center py-3">
                        <div>
                            <strong class="d-block"><i class="bi bi-award text-info me-2"></i> Official Marksheet Portal</strong>
                            <small class="text-muted">Filter and generate final practical marksheets by Student ZPRN</small>
                        </div>
                        <i class="bi bi-chevron-right text-muted"></i>
                    </a>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card-custom p-4 h-100">
                <h5 class="fw-bold text-primary mb-3"><i class="bi bi-journal-text me-2"></i> Recent Department Practicals</h5>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Exp #</th>
                                <th>Subject</th>
                                <th>Faculty</th>
                                <th>Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($recentPracticals)): ?>
                                <?php foreach ($recentPracticals as $rp): ?>
                                    <tr>
                                        <td><span class="badge bg-primary">Exp <?php echo $rp['experiment_no']; ?></span></td>
                                        <td class="fw-bold text-dark"><?php echo htmlspecialchars($rp['subject_name']); ?></td>
                                        <td><small class="text-muted"><?php echo htmlspecialchars($rp['faculty_name']); ?></small></td>
                                        <td><small><?php echo htmlspecialchars($rp['practical_date']); ?></small></td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="4" class="text-center text-muted py-3">No recent practicals found.</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
