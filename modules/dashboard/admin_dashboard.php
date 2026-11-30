<?php
$pageTitle = "Admin Dashboard - Practical Assessment ERP";
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
checkRole(['admin', 'hod']);

$pdo = getDBConnection();

// Fetch System Counts
$totalStudents = (int)$pdo->query("SELECT COUNT(*) FROM students")->fetchColumn();
$totalFaculty = (int)$pdo->query("SELECT COUNT(*) FROM staff_profiles WHERE user_id IN (SELECT id FROM users WHERE role_key IN ('faculty', 'class_teacher', 'gfm'))")->fetchColumn();
$totalSubjects = (int)$pdo->query("SELECT COUNT(*) FROM subjects")->fetchColumn();
$totalPracticals = (int)$pdo->query("SELECT COUNT(*) FROM practicals")->fetchColumn();

// Fetch Recent Audit Logs
$logs = $pdo->query("SELECT * FROM audit_logs ORDER BY id DESC LIMIT 5")->fetchAll();
?>

<div class="container-fluid p-4">
    <!-- Welcome Banner -->
    <div class="card-custom p-4 mb-4 bg-primary text-white" style="background: linear-gradient(135deg, #002147 0%, #0f2c59 100%);">
        <div class="row align-items-center">
            <div class="col-lg-6">
                <h3 class="fw-bold mb-1"><i class="bi bi-shield-lock me-2"></i> Welcome, <?php echo htmlspecialchars($navbarInfo['name']); ?>!</h3>
                <p class="mb-0 text-white-50 fs-6">
                    System Administrator Dashboard | <?php echo INSTITUTE_NAME; ?>
                </p>
            </div>
            <div class="col-lg-6 text-lg-end mt-3 mt-lg-0 d-flex gap-2 justify-content-lg-end align-items-center flex-wrap">
                <a href="<?php echo BASE_URL; ?>modules/admin/assessment_access.php" class="btn btn-success fw-bold shadow-sm d-inline-flex align-items-center justify-content-center px-3" style="height: 42px;">
                    <i class="bi bi-shield-lock-fill me-1"></i> Enable Assessment &amp; Marksheet
                </a>
                <a href="<?php echo BASE_URL; ?>modules/admin/add_user.php" class="btn btn-light text-primary fw-bold shadow-sm d-inline-flex align-items-center justify-content-center px-3" style="height: 42px;">
                    <i class="bi bi-person-plus-fill me-1"></i> Add User
                </a>
            </div>
        </div>
    </div>

    <!-- Live Statistics Row -->
    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-md-3">
            <div class="stat-card">
                <div class="icon-box blue"><i class="bi bi-people"></i></div>
                <div class="stat-info">
                    <h3><?php echo $totalStudents; ?></h3>
                    <p>Total Students</p>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-md-3">
            <div class="stat-card">
                <div class="icon-box green"><i class="bi bi-person-badge"></i></div>
                <div class="stat-info">
                    <h3><?php echo $totalFaculty; ?></h3>
                    <p>Faculty &amp; Staff</p>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-md-3">
            <div class="stat-card">
                <div class="icon-box orange"><i class="bi bi-journal-bookmark"></i></div>
                <div class="stat-info">
                    <h3><?php echo $totalSubjects; ?></h3>
                    <p>Total Subjects</p>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-md-3">
            <div class="stat-card">
                <div class="icon-box red"><i class="bi bi-card-checklist"></i></div>
                <div class="stat-info">
                    <h3><?php echo $totalPracticals; ?></h3>
                    <p>Total Practicals</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Management Controls -->
    <div class="row g-4 mb-4">
        <!-- User Management Card -->
        <div class="col-md-6 col-xl-3">
            <div class="card-custom p-4 h-100 d-flex flex-column justify-content-between">
                <div>
                    <div class="d-flex align-items-center gap-3 mb-3">
                        <div class="bg-primary text-white p-3 rounded flex-shrink-0">
                            <i class="bi bi-people-fill fs-3"></i>
                        </div>
                        <div class="min-w-0">
                            <h6 class="fw-bold mb-0">User Management</h6>
                            <small class="text-muted d-block">Students, Faculty &amp; Staff</small>
                        </div>
                    </div>
                    <p class="text-muted small mb-3">Manage accounts, roles, employee IDs, ZPRNs, and parent accounts.</p>
                </div>
                <a href="<?php echo BASE_URL; ?>modules/user_management/admin.php" class="btn btn-sm btn-oxford w-100 mt-auto">Manage Users</a>
            </div>
        </div>

        <!-- Subject & Batch Management -->
        <div class="col-md-6 col-xl-3">
            <div class="card-custom p-4 h-100 d-flex flex-column justify-content-between">
                <div>
                    <div class="d-flex align-items-center gap-3 mb-3">
                        <div class="bg-success text-white p-3 rounded flex-shrink-0">
                            <i class="bi bi-diagram-3-fill fs-3"></i>
                        </div>
                        <div class="min-w-0">
                            <h6 class="fw-bold mb-0">Create &amp; Edit Batches</h6>
                            <small class="text-muted d-block">Faculty &amp; Subject Mapping</small>
                        </div>
                    </div>
                    <p class="text-muted small mb-3">Create batches (Batch C1, C2, C3) and map 1 faculty per subject &amp; batch.</p>
                </div>
                <a href="<?php echo BASE_URL; ?>modules/practical_management/manage_batches.php" class="btn btn-sm btn-oxford w-100 mt-auto">Create &amp; Edit Batches</a>
            </div>
        </div>

        <!-- Staff Allocation Card -->
        <div class="col-md-6 col-xl-3">
            <div class="card-custom p-4 h-100 d-flex flex-column justify-content-between">
                <div>
                    <div class="d-flex align-items-center gap-3 mb-3">
                        <div class="bg-warning text-dark p-3 rounded flex-shrink-0">
                            <i class="bi bi-person-gear fs-3"></i>
                        </div>
                        <div class="min-w-0">
                            <h6 class="fw-bold mb-0">Staff Allocation</h6>
                            <small class="text-muted d-block">Subject Teacher &amp; Roles</small>
                        </div>
                    </div>
                    <p class="text-muted small mb-3">Allocate subject teachers, GFMs, and class teachers to divisions &amp; subjects.</p>
                </div>
                <a href="<?php echo BASE_URL; ?>modules/user_management/staff_management.php" class="btn btn-sm btn-oxford w-100 mt-auto">Manage Staff Allocation</a>
            </div>
        </div>

        <!-- Marksheet (Division Wise) Card -->
        <div class="col-md-6 col-xl-3">
            <div class="card-custom p-4 h-100 d-flex flex-column justify-content-between">
                <div>
                    <div class="d-flex align-items-center gap-3 mb-3">
                        <div class="bg-info text-white p-3 rounded flex-shrink-0">
                            <i class="bi bi-file-earmark-spreadsheet-fill fs-3"></i>
                        </div>
                        <div class="min-w-0">
                            <h6 class="fw-bold mb-0">Marksheet (Division Wise)</h6>
                            <small class="text-muted d-block">Practical Marksheets &amp; Grades</small>
                        </div>
                    </div>
                    <p class="text-muted small mb-3">Generate and view division-wise continuous assessment and practical marksheets.</p>
                </div>
                <a href="<?php echo BASE_URL; ?>modules/reports/practical_marksheet_division.php" class="btn btn-sm btn-oxford w-100 mt-auto">View Marksheets</a>
            </div>
        </div>
    </div>

    <!-- Audit Logs Table -->
    <div class="card-custom p-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="fw-bold text-primary mb-0"><i class="bi bi-shield-check me-2"></i> Recent System Audit Logs</h5>
            <a href="<?php echo BASE_URL; ?>modules/admin/audit_logs.php" class="btn btn-sm btn-outline-secondary">View All Logs</a>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>ID</th>
                        <th>User</th>
                        <th>Action</th>
                        <th>Description</th>
                        <th>IP Address</th>
                        <th>Timestamp</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($logs)): ?>
                        <?php foreach ($logs as $l): ?>
                            <tr>
                                <td>#<?php echo $l['id']; ?></td>
                                <td class="fw-bold"><?php echo htmlspecialchars($l['username'] ?? 'System'); ?></td>
                                <td><span class="badge bg-secondary"><?php echo htmlspecialchars($l['action']); ?></span></td>
                                <td><?php echo htmlspecialchars($l['description']); ?></td>
                                <td><code><?php echo htmlspecialchars($l['ip_address']); ?></code></td>
                                <td><small class="text-muted"><?php echo $l['created_at']; ?></small></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" class="text-center text-muted py-3">No activity logs recorded yet.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
