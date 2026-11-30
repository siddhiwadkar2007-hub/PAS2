<?php
$pageTitle = "Faculty Management - Practical Assessment ERP";
require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/sidebar.php';
require_once __DIR__ . '/../../includes/navbar.php';
checkAuth();

$pdo = getDBConnection();
$search = sanitizeInput($_GET['search'] ?? '');

$query = "
    SELECT sp.*, u.email, u.role_key, d.dept_name 
    FROM staff_profiles sp 
    JOIN users u ON sp.user_id = u.id 
    JOIN departments d ON sp.department_id = d.id 
    WHERE u.role_key IN ('faculty', 'gfm', 'hod')
";

if (!empty($search)) {
    $query .= " AND (sp.name LIKE :s OR sp.emp_id LIKE :s OR u.email LIKE :s OR u.role_key LIKE :s)";
}

$query .= " ORDER BY sp.id DESC LIMIT 5";

$stmt = $pdo->prepare($query);
if (!empty($search)) {
    $stmt->execute(['s' => "%{$search}%"]);
} else {
    $stmt->execute();
}
$facultyList = $stmt->fetchAll();
?>

<div class="container-fluid p-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold text-primary mb-1"><i class="bi bi-person-badge-fill me-2"></i> Faculty Directory</h4>
            <p class="text-muted small mb-0">Department Teaching Staff &amp; Instructors</p>
        </div>
    </div>

    <!-- Search Column Card -->
    <div class="card-custom p-3 mb-4">
        <form method="GET" action="" class="row g-2 align-items-center">
            <div class="col-md-9">
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-search text-primary"></i></span>
                    <input type="text" name="search" class="form-control table-search-input" data-table="facultyTable" placeholder="Instant Search Faculty by Name, Emp ID, Email, Role..." value="<?php echo htmlspecialchars($search); ?>">
                </div>
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-oxford w-100">Search Faculty</button>
                <a href="faculty.php" class="btn btn-outline-secondary">Reset</a>
            </div>
        </form>
    </div>

    <!-- Faculty Table Card -->
    <div class="card-custom p-4">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h5 class="fw-bold text-primary mb-0"><i class="bi bi-person-badge me-2"></i> Recent Faculty Staff (Latest 5)</h5>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" id="facultyTable">
                <thead class="table-light">
                    <tr>
                        <th>Emp ID</th>
                        <th>Faculty Name</th>
                        <th>Role</th>
                        <th>Email Address</th>
                        <th>Phone</th>
                        <th>Department</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($facultyList)): ?>
                        <?php foreach ($facultyList as $f): ?>
                            <tr>
                                <td><span class="badge bg-primary"><?php echo htmlspecialchars($f['emp_id']); ?></span></td>
                                <td class="fw-bold"><?php echo htmlspecialchars($f['name']); ?></td>
                                <td><span class="badge bg-secondary text-uppercase"><?php echo htmlspecialchars($f['role_key']); ?></span></td>
                                <td><?php echo htmlspecialchars($f['email']); ?></td>
                                <td><?php echo htmlspecialchars($f['phone']); ?></td>
                                <td><?php echo htmlspecialchars($f['dept_name']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="6" class="text-center text-muted py-3">No faculty records found matching your search.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <div class="mt-3 pt-2 border-top text-center">
            <a href="<?php echo BASE_URL; ?>modules/user_management/all_faculty.php" class="btn btn-outline-primary w-100 fw-bold">
                <i class="bi bi-grid-3x3-gap-fill me-1"></i> View All Faculty <i class="bi bi-arrow-right ms-1"></i>
            </a>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
